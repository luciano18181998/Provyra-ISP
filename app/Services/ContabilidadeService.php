<?php

namespace App\Services;

use App\Models\AsaasCarne;
use App\Models\BancoBoleto;
use App\Models\ContabilidadeExportacao;
use App\Models\NfcomConfiguracao;
use App\Models\NotaFiscal;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Exportação para a contabilidade, por período (De/Até, as duas datas incluídas).
 *
 * Datas: emitida_em e data_pagamento são gravados no horário de São Paulo
 * (o sistema monta com now('America/Sao_Paulo') e o Eloquent grava a hora
 * local sem converter), então o período é filtrado direto pelo valor da coluna.
 *
 * Recebimentos: não existe tabela de caixa. Todo pagamento é a baixa de uma
 * parcela em asaas_carnes ou banco_boletos (status RECEIVED). Quando a baixa
 * foi feita pelo botão "Recebi em dinheiro", forma_confirmacao = 'Dinheiro'.
 *
 * Envio automático por e-mail: configuração em storage/app/contabilidade.json.
 */
class ContabilidadeService
{
    /** Somente produção (tpAmb 1). Homologação não tem valor fiscal. */
    public const AMBIENTE_PRODUCAO = 1;

    public const SITUACOES = ['autorizada', 'cancelada'];

    public const MAX_DIAS = 366;

    /** Arquivo da configuração do envio (o teste troca para não mexer na configuração real). */
    public static string $arquivoEnvio = 'contabilidade.json';

    /* ------------------------------------------------------------------ período */

    /**
     * Período [de, até] (datas, horário de São Paulo) a partir do que veio da tela.
     * Sem datas válidas: mês atual. Aceita também "competencia" AAAAMM (mês inteiro).
     */
    public static function periodo(?string $de = null, ?string $ate = null, ?string $competencia = null): array
    {
        $tz = 'America/Sao_Paulo';
        $data = function (?string $s) use ($tz) {
            if (!$s || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
                return null;
            }
            try {
                $d = Carbon::createFromFormat('!Y-m-d', $s, $tz);

                return $d && $d->format('Y-m-d') === $s ? $d : null;
            } catch (Throwable) {
                return null;
            }
        };

        $d1 = $data($de);
        $d2 = $data($ate);

        if (!$d1 && !$d2 && $competencia && preg_match('/^(\d{4})(\d{2})$/', preg_replace('/\D/', '', $competencia), $m) && $m[2] >= 1 && $m[2] <= 12) {
            $d1 = Carbon::create((int) $m[1], (int) $m[2], 1, 0, 0, 0, $tz);
            $d2 = $d1->copy()->endOfMonth()->startOfDay();
        }

        $d1 ??= ($d2 ? $d2->copy()->startOfMonth() : now($tz)->startOfMonth());
        $d2 ??= $d1->copy()->endOfMonth()->startOfDay();

        if ($d2->lt($d1)) {
            [$d1, $d2] = [$d2, $d1];
        }

        if ((int) abs($d1->diffInDays($d2)) + 1 > self::MAX_DIAS) {
            throw new RuntimeException('Escolha um período de até ' . self::MAX_DIAS . ' dias.');
        }

        return [$d1->startOfDay(), $d2->startOfDay()];
    }

    /** Mês anterior completo (usado no envio automático). */
    public static function mesAnterior(?Carbon $hoje = null): array
    {
        $ini = ($hoje ?? now('America/Sao_Paulo'))->copy()->startOfMonth()->subMonthNoOverflow();

        return [$ini, $ini->copy()->endOfMonth()->startOfDay()];
    }

    public static function rotulo(array $p): string
    {
        return $p[0]->format('d/m/Y') . ' a ' . $p[1]->format('d/m/Y');
    }

    /** É exatamente um mês inteiro (dia 1º ao último)? */
    public static function mesInteiro(array $p): bool
    {
        return $p[0]->day === 1 && $p[1]->isSameDay($p[0]->copy()->endOfMonth()) ;
    }

    /** "2026-11" para mês inteiro; senão "2026-11-05_a_2026-12-04". */
    public static function sufixoArquivo(array $p): string
    {
        return self::mesInteiro($p) ? $p[0]->format('Y-m') : $p[0]->format('Y-m-d') . '_a_' . $p[1]->format('Y-m-d');
    }

    public static function nomeArquivo(array $p, string $tipo): string
    {
        return ($tipo === 'planilha' ? 'recebimentos_' : 'contabilidade_') . self::sufixoArquivo($p) . ($tipo === 'planilha' ? '.csv' : '.zip');
    }

    /** Limites para a consulta: [início, fim) como texto de data/hora local. */
    private function limites(array $p): array
    {
        return [$p[0]->format('Y-m-d 00:00:00'), $p[1]->copy()->addDay()->format('Y-m-d 00:00:00')];
    }

    /* ------------------------------------------------------------------ dados */

    /** Notas de produção emitidas no período, autorizadas ou canceladas (sem o XML). */
    public function notas(array $p): Collection
    {
        [$ini, $fim] = $this->limites($p);

        return NotaFiscal::with('cliente:id,nome,cpf')
            ->select(['id', 'cliente_id', 'ambiente', 'serie', 'numero', 'chave', 'status', 'valor', 'emitida_em', 'cancelada_em'])
            ->where('ambiente', self::AMBIENTE_PRODUCAO)
            ->whereIn('status', self::SITUACOES)
            ->where('emitida_em', '>=', $ini)
            ->where('emitida_em', '<', $fim)
            ->orderBy('serie')->orderBy('numero')
            ->get();
    }

    /**
     * Pagamentos recebidos no período (data do pagamento), de todas as origens.
     * Cada item: cliente, documento, data, vencimento, valor_parcela (bruto),
     * valor (recebido), origem, forma, detalhe.
     */
    public function recebimentos(array $p): Collection
    {
        [$ini, $fim] = $this->limites($p);

        $mapear = function ($x, string $origemOnline, string $tipo) {
            $forma = trim((string) $x->forma_confirmacao);
            $dinheiro = mb_strtolower($forma) === 'dinheiro';

            return [
                'cliente' => $x->cliente->nome ?? ('Cliente #' . $x->cliente_id . ' (excluído)'),
                'documento' => $x->cliente->cpf ?? '',
                'data' => Carbon::parse($x->getRawOriginal('data_pagamento')),
                'vencimento' => $x->getRawOriginal('vencimento') ? Carbon::parse($x->getRawOriginal('vencimento')) : null,
                'valor_parcela' => (float) $x->valor,
                'valor' => (float) ($x->valor_pago ?: $x->valor),
                'origem' => $dinheiro ? 'Dinheiro' : $origemOnline,
                'forma' => $forma !== '' ? $forma : $origemOnline,
                'detalhe' => $tipo . ' #' . $x->id . ' parcela ' . $x->parcela . '/' . $x->quantidade_parcelas,
            ];
        };

        $asaas = AsaasCarne::with('cliente:id,nome,cpf')
            ->where('status', 'RECEIVED')
            ->where('data_pagamento', '>=', $ini)->where('data_pagamento', '<', $fim)
            ->get()
            ->map(fn ($x) => $mapear($x, 'Asaas', 'Carnê Asaas'));

        $bancos = BancoBoleto::with('cliente:id,nome,cpf')
            ->where('status', 'RECEIVED')
            ->where('data_pagamento', '>=', $ini)->where('data_pagamento', '<', $fim)
            ->get()
            ->map(fn ($x) => $mapear($x, 'Banco (' . (BancoBoleto::BANCOS[$x->banco] ?? $x->banco) . ')', 'Boleto ' . (BancoBoleto::BANCOS[$x->banco] ?? $x->banco)));

        return $asaas->concat($bancos)->sortBy([['data', 'asc'], ['cliente', 'asc']])->values();
    }

    /** Agrupa a origem para os totais: Asaas, Banco ou Dinheiro. */
    public static function grupoOrigem(string $origem): string
    {
        return str_starts_with($origem, 'Banco') ? 'Banco' : $origem;
    }

    public function resumo(array $p, ?Collection $notas = null, ?Collection $receb = null): array
    {
        $notas ??= $this->notas($p);
        $receb ??= $this->recebimentos($p);

        $aut = $notas->where('status', 'autorizada');
        $can = $notas->where('status', 'cancelada');

        $porOrigem = ['Asaas' => 0.0, 'Banco' => 0.0, 'Dinheiro' => 0.0];
        $qtdOrigem = ['Asaas' => 0, 'Banco' => 0, 'Dinheiro' => 0];
        foreach ($receb as $r) {
            $g = self::grupoOrigem($r['origem']);
            $porOrigem[$g] = ($porOrigem[$g] ?? 0) + $r['valor'];
            $qtdOrigem[$g] = ($qtdOrigem[$g] ?? 0) + 1;
        }

        return [
            'notas_emitidas' => $notas->count(),
            'notas_autorizadas' => $aut->count(),
            'notas_canceladas' => $can->count(),
            'valor_autorizadas' => round((float) $aut->sum('valor'), 2),
            'valor_canceladas' => round((float) $can->sum('valor'), 2),
            'recebido_por_origem' => array_map(fn ($v) => round($v, 2), $porOrigem),
            'qtd_por_origem' => $qtdOrigem,
            'recebido_total' => round(array_sum($porOrigem), 2),
            'valor_parcelas_total' => round((float) $receb->sum('valor_parcela'), 2),
            'qtd_recebimentos' => $receb->count(),
        ];
    }

    /* ------------------------------------------------------------------ arquivos */

    /** Gera o .zip num arquivo temporário e devolve o caminho. Quem chama apaga. */
    public function gerarZip(array $p): string
    {
        $notas = $this->notas($p);
        $receb = $this->recebimentos($p);
        $resumo = $this->resumo($p, $notas, $receb);

        $path = tempnam(sys_get_temp_dir(), 'contab_');
        $zip = new ZipArchive();

        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível criar o arquivo .zip.');
        }

        try {
            $semXml = $this->adicionarXmls($zip, $notas);
            $zip->addFromString('notas.csv', $this->csvNotas($notas));
            $zip->addFromString('recebimentos.csv', $this->csvRecebimentos($receb));
            $zip->addFromString('resumo.txt', $this->resumoTxt($p, $resumo, $semXml));
        } catch (Throwable $e) {
            $zip->close();
            @unlink($path);
            throw $e;
        }

        $zip->close();

        return $path;
    }

    /** Adiciona os XMLs (lidos um a um para não carregar tudo na memória). Retorna as notas sem XML. */
    private function adicionarXmls(ZipArchive $zip, Collection $notas): array
    {
        $semXml = [];

        foreach ($notas as $n) {
            $x = NotaFiscal::whereKey($n->id)->first(['id', 'xml', 'cancel_xml']);
            $base = $n->chave ?: sprintf('serie%s-numero%s', $n->serie, $n->numero);
            $pasta = $n->status === 'cancelada' ? 'xml/canceladas/' : 'xml/autorizadas/';

            if ($x && trim((string) $x->xml) !== '') {
                $zip->addFromString($pasta . 'NFCom-' . $base . '.xml', $this->comCabecalho($x->xml));
            } else {
                $semXml[] = 'Nota ' . $n->numero . ' série ' . $n->serie . ' sem XML da nota';
            }

            if ($n->status === 'cancelada') {
                if ($x && trim((string) $x->cancel_xml) !== '') {
                    $zip->addFromString($pasta . 'NFCom-' . $base . '-cancelamento.xml', $this->comCabecalho($x->cancel_xml));
                } else {
                    $semXml[] = 'Nota ' . $n->numero . ' série ' . $n->serie . ' cancelada sem XML do evento de cancelamento';
                }
            }
        }

        return $semXml;
    }

    private function comCabecalho(string $xml): string
    {
        $xml = ltrim($xml);

        return str_starts_with($xml, '<?xml') ? $xml : '<?xml version="1.0" encoding="UTF-8"?>' . $xml;
    }

    public function csvNotas(Collection $notas): string
    {
        $linhas = [['Número', 'Série', 'Chave', 'Data de emissão', 'Cliente', 'CPF/CNPJ', 'Valor', 'Situação']];

        foreach ($notas as $n) {
            $linhas[] = [
                $n->numero,
                $n->serie,
                (string) $n->chave,
                $n->emitida_em ? $n->emitida_em->format('d/m/Y') : '',
                $this->texto($n->cliente->nome ?? ('Cliente #' . $n->cliente_id . ' (excluído)')),
                $this->texto($n->cliente->cpf ?? ''),
                self::dinheiro($n->valor, ''),
                NotaFiscal::STATUS[$n->status][1] ?? $n->status,
            ];
        }

        return $this->csv($linhas);
    }

    /** Tabela dos pagamentos do período, com linha de TOTAL no fim. */
    public function csvRecebimentos(Collection $receb): string
    {
        $linhas = [['Data do pagamento', 'Cliente', 'CPF/CNPJ', 'Vencimento', 'Valor da parcela', 'Valor recebido', 'Origem', 'Forma', 'Referência']];

        foreach ($receb as $r) {
            $linhas[] = [
                $r['data']->format('d/m/Y'),
                $this->texto($r['cliente']),
                $this->texto($r['documento']),
                $r['vencimento'] ? $r['vencimento']->format('d/m/Y') : '',
                self::dinheiro($r['valor_parcela'], ''),
                self::dinheiro($r['valor'], ''),
                $r['origem'],
                $this->texto($r['forma']),
                $r['detalhe'],
            ];
        }

        $linhas[] = [
            '', 'TOTAL (' . $receb->count() . ' pagamento' . ($receb->count() === 1 ? '' : 's') . ')', '', '',
            self::dinheiro($receb->sum('valor_parcela'), ''),
            self::dinheiro($receb->sum('valor'), ''),
            '', '', '',
        ];

        return $this->csv($linhas);
    }

    public function resumoTxt(array $p, array $r, array $semXml = []): string
    {
        $emit = null;
        try {
            $emit = NfcomConfiguracao::first();
        } catch (Throwable) {
        }

        $t = [];
        $t[] = 'Provyra-ISP - Exportação para a contabilidade';
        $t[] = 'Período: ' . self::rotulo($p);
        if ($emit && ($emit->razao_social || $emit->cnpj)) {
            $t[] = 'Emitente: ' . trim(($emit->razao_social ?? '') . ' - CNPJ ' . ($emit->cnpj ?? ''), ' -');
        }
        $t[] = 'Gerado em: ' . now('America/Sao_Paulo')->format('d/m/Y H:i') . ' (horário de Brasília)';
        $t[] = '';
        $t[] = 'RECEBIMENTOS NO PERÍODO (pela data do pagamento)';
        foreach (['Asaas', 'Banco', 'Dinheiro'] as $o) {
            $t[] = sprintf('  %-9s %3d pagamento(s)  R$ %s', $o . ':', $r['qtd_por_origem'][$o] ?? 0, self::dinheiro($r['recebido_por_origem'][$o] ?? 0));
        }
        $t[] = sprintf('  %-9s %3d pagamento(s)  R$ %s', 'Total:', $r['qtd_recebimentos'], self::dinheiro($r['recebido_total']));
        $t[] = '  Valor das parcelas pagas (bruto, antes de taxas): R$ ' . self::dinheiro($r['valor_parcelas_total']);
        $t[] = '';
        $t[] = 'NOTAS FISCAIS (NFCom modelo 62, ambiente de produção, emitidas no período)';
        $t[] = '  Emitidas (autorizadas + canceladas): ' . $r['notas_emitidas'];
        $t[] = '  Autorizadas: ' . $r['notas_autorizadas'] . '  -  valor R$ ' . self::dinheiro($r['valor_autorizadas']);
        $t[] = '  Canceladas:  ' . $r['notas_canceladas'] . '  -  valor R$ ' . self::dinheiro($r['valor_canceladas']);
        $t[] = '  Valor das notas válidas (autorizadas): R$ ' . self::dinheiro($r['valor_autorizadas']);
        $t[] = '';
        $t[] = 'Arquivos:';
        $t[] = '  recebimentos.csv  tabela dos pagamentos do período, com TOTAL no fim';
        $t[] = '  notas.csv         lista das notas';
        $t[] = '  xml/autorizadas/  XML (nfcomProc) de cada nota autorizada';
        $t[] = '  xml/canceladas/   XML da nota e do evento de cancelamento (-cancelamento.xml)';
        $t[] = '';
        $t[] = 'Observações:';
        $t[] = '  - Valor da parcela = valor cobrado do cliente (bruto). Valor recebido = valor registrado na baixa';
        $t[] = '    (no Asaas é o líquido, já sem a taxa do Asaas).';
        $t[] = '  - "Dinheiro" = parcela baixada pelo botão "Recebi em dinheiro". Pagamentos em dinheiro sem parcela no sistema não aparecem.';
        $t[] = '  - CSV separado por ponto e vírgula, UTF-8, decimal com vírgula, datas dd/mm/aaaa.';

        if ($semXml) {
            $t[] = '';
            $t[] = 'ATENÇÃO - XML ausente:';
            foreach ($semXml as $s) {
                $t[] = '  - ' . $s;
            }
        }

        return implode("\r\n", $t) . "\r\n";
    }

    /* ------------------------------------------------------------------ envio por e-mail */

    public function configEnvio(): array
    {
        $padrao = ['ativo' => false, 'emails' => '', 'copia' => '', 'dia' => 5, 'ultimo_periodo' => null, 'ultimo_envio_em' => null, 'ultimo_erro' => null];

        try {
            if (Storage::disk('local')->exists(self::$arquivoEnvio)) {
                return array_merge($padrao, (array) json_decode(Storage::disk('local')->get(self::$arquivoEnvio), true));
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $padrao;
    }

    public function salvarConfigEnvio(array $dados): array
    {
        $c = array_merge($this->configEnvio(), $dados);
        Storage::disk('local')->put(self::$arquivoEnvio, json_encode($c, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @chmod(Storage::disk('local')->path(self::$arquivoEnvio), 0640);

        return $c;
    }

    /** Lista de e-mails válidos a partir de um texto separado por vírgula, ponto e vírgula ou espaço. */
    public static function listaEmails(?string $s): array
    {
        $lista = array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $s)));

        return array_values(array_unique(array_filter($lista, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
    }

    /**
     * Gera o .zip do período, guarda no histórico e manda por e-mail.
     * Erro de envio também fica no histórico (status "erro") e é relançado.
     */
    public function enviarPorEmail(array $p, array $para, array $copia = [], string $tipo = 'email', ?array $usuario = null): ContabilidadeExportacao
    {
        if (!$para) {
            throw new RuntimeException('Informe o e-mail da contabilidade.');
        }

        $resumo = $this->resumo($p);
        $zip = $this->gerarZip($p);
        $nome = self::nomeArquivo($p, 'zip');
        $dest = 'Para: ' . implode(', ', $para) . ($copia ? ' | Cc: ' . implode(', ', $copia) : '');

        try {
            $mail = \Illuminate\Support\Facades\Mail::to($para);
            if ($copia) {
                $mail->cc($copia);
            }
            $mail->send(new \App\Mail\ContabilidadePeriodo(self::rotulo($p), $this->resumoTxt($p, $resumo), $zip, $nome));
        } catch (Throwable $e) {
            $this->registrar($p, $tipo, $zip, $nome, $resumo, $usuario, $dest, $e->getMessage());
            @unlink($zip);
            throw $e;
        }

        $reg = $this->registrar($p, $tipo, $zip, $nome, $resumo, $usuario, $dest);
        @unlink($zip);

        return $reg;
    }

    /* ------------------------------------------------------------------ histórico */

    /**
     * Guarda uma cópia do arquivo em storage/app/contabilidade/AAAA/ e registra no histórico.
     * $usuario = ['id' => ..., 'nome' => ...] (null = Sistema).
     */
    public function registrar(array $p, string $tipo, ?string $arquivoTemp, ?string $nome, array $resumo, ?array $usuario = null, ?string $destinatarios = null, ?string $erro = null): ContabilidadeExportacao
    {
        $rel = null;
        $tamanho = null;
        $hash = null;

        if ($arquivoTemp && is_file($arquivoTemp)) {
            $rel = 'contabilidade/' . now('America/Sao_Paulo')->format('Y') . '/'
                . now('America/Sao_Paulo')->format('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_' . $nome;
            Storage::disk('local')->put($rel, file_get_contents($arquivoTemp));
            @chmod(Storage::disk('local')->path($rel), 0640);
            $tamanho = filesize($arquivoTemp);
            $hash = hash_file('sha256', $arquivoTemp);
        }

        return ContabilidadeExportacao::create([
            'periodo_de' => $p[0]->format('Y-m-d'),
            'periodo_ate' => $p[1]->format('Y-m-d'),
            'tipo' => $tipo,
            'status' => $erro ? 'erro' : 'ok',
            'usuario_id' => $usuario['id'] ?? null,
            'usuario_nome' => $usuario['nome'] ?? 'Sistema',
            'destinatarios' => $destinatarios,
            'arquivo' => $rel,
            'arquivo_nome' => $nome,
            'arquivo_tamanho' => $tamanho,
            'arquivo_sha256' => $hash,
            'qtd_recebimentos' => $resumo['qtd_recebimentos'],
            'total_recebido' => $resumo['recebido_total'],
            'total_parcelas' => $resumo['valor_parcelas_total'],
            'qtd_notas' => $resumo['notas_autorizadas'],
            'total_notas' => $resumo['valor_autorizadas'],
            'resumo' => $resumo,
            'erro' => $erro ? mb_substr($erro, 0, 2000) : null,
        ]);
    }

    /** Arquivo temporário com a planilha de recebimentos (quem chama apaga). */
    public function gerarPlanilha(array $p): string
    {
        $path = tempnam(sys_get_temp_dir(), 'contab_csv_');
        file_put_contents($path, $this->csvRecebimentos($this->recebimentos($p)));

        return $path;
    }

    /* ------------------------------------------------------------------ utilidades */

    public static function dinheiro($v, string $milhar = '.'): string
    {
        return number_format((float) $v, 2, ',', $milhar);
    }

    /** Evita que planilhas interpretem um texto como fórmula. */
    private function texto(?string $s): string
    {
        $s = (string) $s;

        return preg_match('/^[=+\-@\t\r]/', $s) ? "'" . $s : $s;
    }

    private function csv(array $linhas): string
    {
        $h = fopen('php://temp', 'r+');
        foreach ($linhas as $l) {
            fputcsv($h, $l, ';', '"', '\\', "\r\n");
        }
        rewind($h);
        $conteudo = stream_get_contents($h);
        fclose($h);

        return "\xEF\xBB\xBF" . $conteudo;
    }
}
