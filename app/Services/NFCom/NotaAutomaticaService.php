<?php

namespace App\Services\NFCom;

use App\Mail\NotaFiscalCliente;
use App\Models\AsaasCarne;
use App\Models\BancoBoleto;
use App\Models\NfcomConfiguracao;
use App\Models\NotaAutomatica;
use App\Models\NotaFiscal;
use App\Services\WhatsApp\Driver;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Ajustes;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Throwable;

/**
 * Emissão automática da NFCom quando o cliente paga e envio ao cliente.
 *
 * 1) enfileirar(): chamado quando uma parcela (Asaas ou boleto) vira RECEIVED.
 *    Só grava na fila: nada de SEFAZ/e-mail dentro do pagamento.
 * 2) processar(): roda a cada minuto (notas:automaticas). Emite a nota e envia:
 *    e-mail (PDF + XML) se o cliente tiver e-mail; senão WhatsApp com o link do PDF;
 *    sem nenhum dos dois, fica "sem contato" na tela Notas automáticas.
 */
class NotaAutomaticaService
{
    /** Espera entre tentativas (minutos), por número de tentativas já feitas. */
    public const ESPERA = [5, 15, 60, 180, 360, 720, 1440];

    public const MAX_TENTATIVAS = 8;

    public function __construct(private NFComService $nfcom, private DanfePdf $pdf)
    {
    }

    /** Nota automática também para parcelas importadas? (padrão: não) */
    public static function notaParaImportados(): bool
    {
        $arq = storage_path('app/nota_importados.json');

        return is_file($arq) && (bool) (json_decode((string) file_get_contents($arq), true)['ativo'] ?? false);
    }

    public function ligada(): bool
    {
        if (!Ajustes::emiteNota()) {
            return false;
        }

        $cfg = NfcomConfiguracao::first();

        return $cfg && (bool) ($cfg->emissao_automatica ?? false);
    }

    /* ------------------------------------------------------------------ fila */

    /** Situações de parcela paga (RECEIVED_IN_CASH = baixa em dinheiro feita no Asaas). */
    public const PAGO = ['RECEIVED', 'RECEIVED_IN_CASH'];

    /**
     * Coloca a parcela paga na fila (uma vez só por parcela).
     * $manual = escolhida a dedo na tela "Quem pagou": entra mesmo sendo importada do sistema antigo.
     */
    public function enfileirar(Model $parcela, bool $manual = false): ?NotaAutomatica
    {
        if (!Ajustes::emiteNota() || !Schema::hasTable('notas_automaticas') || (!$manual && !$this->ligada()) || !in_array($parcela->status, self::PAGO, true) || !$parcela->cliente_id) {
            return null;
        }

        // Parcela trazida do sistema antigo e JÁ PAGA quando foi importada: o sistema antigo pode ter emitido a nota.
        // Essas só entram se o Administrador liberar (storage/app/nota_importados.json) ou escolher na tela "Quem pagou".
        // Pagamento feito depois da importação é deste sistema: gera a nota normalmente.
        if (!$manual && !empty($parcela->importado_em) && !self::notaParaImportados()) {
            $pagoRaw = $parcela->getAttributes()['data_pagamento'] ?? null;
            $importado = Carbon::parse($parcela->getAttributes()['importado_em'] ?? $parcela->importado_em);
            if (!$pagoRaw || Carbon::parse($pagoRaw)->lte($importado)) {
                return null;
            }
        }

        $tipo = $parcela instanceof AsaasCarne ? 'asaas' : ($parcela instanceof BancoBoleto ? 'banco' : null);
        if (!$tipo) {
            return null;
        }

        // getAttributes(): no evento "saved" o original ainda não foi sincronizado
        $vencRaw = $parcela->getAttributes()['vencimento'] ?? null;
        $venc = $vencRaw ? Carbon::parse($vencRaw) : null;
        $competencia = preg_match('/^\d{6}$/', (string) $parcela->competencia_mensal)
            ? $parcela->competencia_mensal
            : ($venc ?? now('America/Sao_Paulo'))->format('Ym');

        $item = NotaAutomatica::firstOrCreate(
            ['origem_tipo' => $tipo, 'origem_id' => $parcela->id],
            [
                'cliente_id' => $parcela->cliente_id,
                'valor' => $parcela->valor,
                'competencia' => $competencia,
                'vencimento' => $venc?->format('Y-m-d'),
                'pago_em' => $parcela->getRawOriginal('data_pagamento') ?: now('America/Sao_Paulo')->format('Y-m-d H:i:s'),
                'status' => 'aguardando',
                'proxima_tentativa_em' => now(),
            ]
        );

        if ($item->wasRecentlyCreated) {
            Log::info('Nota automática: parcela paga na fila', ['item' => $item->id, 'origem' => $tipo . '#' . $parcela->id, 'cliente' => $parcela->cliente_id]);
        }

        return $item;
    }

    /** Processa os itens vencidos da fila. Devolve um resumo. */
    public function processarFila(int $limite = 20): array
    {
        $res = ['processados' => 0, 'enviadas' => 0, 'pendentes' => 0];

        if (!$this->ligada()) {
            return $res + ['aviso' => 'Emissão automática desligada.'];
        }

        // Em homologação a nota não tem valor fiscal: não emite nem manda nota de teste para o cliente.
        // Os pagamentos ficam aguardando e saem sozinhos quando o ambiente mudar para produção.
        if ((int) (NfcomConfiguracao::first()->ambiente ?? 2) !== 1) {
            return $res + ['aviso' => 'Nota fiscal em homologação (teste): a fila espera até mudar para produção.'];
        }

        $ids = NotaAutomatica::whereIn('status', ['aguardando', 'erro_emissao', 'emitida', 'erro_envio'])
            ->whereNotNull('proxima_tentativa_em')
            ->where('proxima_tentativa_em', '<=', now())
            ->orderBy('proxima_tentativa_em')
            ->limit($limite)
            ->pluck('id');

        foreach ($ids as $id) {
            $item = $this->processar($id);
            $res['processados']++;
            $item && $item->status === 'enviada' ? $res['enviadas']++ : $res['pendentes']++;
        }

        return $res;
    }

    /** Um item: emite (se precisar) e envia. Nunca lança erro. */
    public function processar(int $id, bool $forcarEnvio = false): ?NotaAutomatica
    {
        // Trava curta só para "pegar" o item; SEFAZ/e-mail acontecem fora da transação
        $item = DB::transaction(function () use ($id) {
            $i = NotaAutomatica::lockForUpdate()->find($id);
            if (!$i || !in_array($i->status, ['aguardando', 'erro_emissao', 'emitida', 'erro_envio'], true)) {
                return null;
            }
            $i->proxima_tentativa_em = now()->addMinutes(10); // outro processo não pega enquanto este trabalha
            $i->save();

            return $i;
        });

        if (!$item) {
            return null;
        }

        try {
            if (in_array($item->status, ['aguardando', 'erro_emissao'], true)) {
                $this->emitir($item);
            }

            if (in_array($item->status, ['emitida', 'erro_envio'], true)) {
                $this->enviar($item, $forcarEnvio);
            }
        } catch (Throwable $e) {
            report($e);
            $this->falhou($item, $item->status === 'emitida' ? 'erro_envio' : 'erro_emissao', $e->getMessage());
        }

        return $item->fresh();
    }

    /* ------------------------------------------------------------------ emissão */

    private function emitir(NotaAutomatica $item): void
    {
        $cfg = $this->nfcom->config();

        // Configuração incompleta: espera sem gastar tentativa nem número de nota
        if ($p = $cfg->pendencias()) {
            $item->fill([
                'status' => 'aguardando',
                'ultimo_erro' => 'Configuração da nota fiscal incompleta. Falta: ' . implode(', ', $p),
                'proxima_tentativa_em' => now()->addHour(),
            ])->save();

            return;
        }

        $cliente = $item->cliente;
        if (!$cliente) {
            $this->falhou($item, 'erro_emissao', 'Cliente #' . $item->cliente_id . ' não existe mais.', true);

            return;
        }

        $nota = $item->nota;

        // Rejeitada por número já usado (539) ou de outro ambiente/série: tentar de novo nunca passa; faz uma nota nova
        if ($nota && $nota->status === 'rejeitada' && ($nota->cstat === '539' || (int) $nota->serie !== (int) $cfg->serie || (int) $nota->ambiente !== (int) $cfg->ambiente)) {
            $nota = null;
        }

        // Já existe nota do cliente nesse mês (ex.: emitida pelo lote)? Usa ela.
        if (!$nota) {
            $nota = NotaFiscal::where('cliente_id', $cliente->id)
                ->where('ambiente', $cfg->ambiente)
                ->where('competencia', $item->competencia)
                ->whereNotIn('status', ['cancelada'])
                ->where(fn ($q) => $q->where('status', '!=', 'rejeitada')->orWhere(fn ($w) => $w->where('serie', $cfg->serie)->where(fn ($c) => $c->whereNull('cstat')->orWhere('cstat', '!=', '539'))))
                ->whereNotIn('id', NotaAutomatica::whereNotNull('nota_fiscal_id')->select('nota_fiscal_id'))
                ->orderByRaw("status = 'autorizada' desc")
                ->first();
        }

        if (!$nota) {
            $mes = Carbon::createFromFormat('!Ym', $item->competencia, 'America/Sao_Paulo');
            $venc = $item->vencimento ? $item->vencimento->format('Y-m-d') : $mes->copy()->day(min(max((int) $cliente->vencimento, 1), $mes->daysInMonth))->format('Y-m-d');
            $codBarras = null;
            if ($item->origem_tipo === 'banco' && $bol = BancoBoleto::find($item->origem_id, ['codigo_barras', 'linha_digitavel'])) {
                // Só dígitos (máx. 48): código de barras, ou a linha digitável se não tiver
                $codBarras = substr(preg_replace('/\D/', '', (string) ($bol->codigo_barras ?: $bol->linha_digitavel)), 0, 48) ?: null;
            }

            // Valida o cadastro antes: erro aqui não gasta número de nota
            $nota = $this->nfcom->criarNota($cliente, [
                'competencia' => $item->competencia,
                'vencimento' => $venc,
                'periodo_inicio' => $mes->format('Y-m-d'),
                'periodo_fim' => $mes->copy()->endOfMonth()->format('Y-m-d'),
                'descricao' => '',
                'valor' => $item->valor,
                'cod_barras' => $codBarras,
            ], 'Automático (pagamento)');
        }

        $item->nota_fiscal_id = $nota->id;
        $item->save();
        $item->setRelation('nota', $nota);

        // Falha de comunicação antes: confere na SEFAZ se já autorizou, para não duplicar
        if ($nota->status === 'erro' && $nota->chave) {
            try {
                $this->nfcom->consultar($nota);
                $nota->refresh();
            } catch (Throwable) {
            }
        }

        if ($nota->status !== 'autorizada') {
            $this->nfcom->emitir($nota);
            $nota->refresh();
        }

        if ($nota->status === 'autorizada') {
            $item->fill(['status' => 'emitida', 'ultimo_erro' => null, 'tentativas' => 0, 'proxima_tentativa_em' => now()])->save();
            Log::info('Nota automática: NFCom autorizada', ['item' => $item->id, 'nota' => $nota->numero]);

            return;
        }

        $this->falhou($item, 'erro_emissao', 'SEFAZ: ' . trim(($nota->cstat ? $nota->cstat . ' - ' : '') . ($nota->motivo ?: $nota->status)));
    }

    /* ------------------------------------------------------------------ envio */

    /** WhatsApp (se tiver celular) e e-mail (se tiver); sem nenhum dos dois, "sem contato". */
    public function enviar(NotaAutomatica $item, bool $forcar = false): void
    {
        $nota = $item->nota;
        $cliente = $item->cliente;

        if (!$nota || $nota->status !== 'autorizada' || !$cliente) {
            throw new RuntimeException('Nota não autorizada ou cliente inexistente.');
        }

        // A mesma nota já foi pelo WhatsApp (ex.: emitida na mão e depois o pagamento entrou): não repete
        if (!$forcar && self::jaFoiPeloWhatsapp($nota)) {
            $this->enviado($item, 'whatsapp', 'já enviada antes', null);

            return;
        }

        ['foi' => $foi, 'erros' => $erros, 'numero' => $numero] = $this->entregar($nota, $cliente);

        if ($foi) {
            // canal: "whatsapp", "email" ou "ambos" (coluna de 10 caracteres)
            $this->enviado($item, count($foi) > 1 ? 'ambos' : array_key_first($foi), mb_substr(implode(' / ', $foi), 0, 250), $erros ? implode(' | ', $erros) : null);

            return;
        }

        if ($erros) {
            // Tinha por onde mandar, mas falhou: tenta de novo depois
            $this->falhou($item, 'erro_envio', implode(' | ', $erros));

            return;
        }

        $item->fill([
            'status' => 'sem_contato',
            'ultimo_erro' => ($numero ? 'WhatsApp desligado' : 'Cliente sem celular') . ' e sem e-mail. Cadastre e clique em "Reenviar ao cliente".',
            'proxima_tentativa_em' => null,
        ])->save();
    }

    /**
     * Manda a nota autorizada ao cliente: WhatsApp (se tiver celular e o WhatsApp estiver ligado) e e-mail (se tiver).
     * Usado pela fila automática e pelas notas emitidas na mão (Notas Fiscais → Nova / lote / reenviar).
     *
     * @return array{foi: array<string,string>, erros: string[], numero: ?string}
     */
    public function entregar(NotaFiscal $nota, \App\Models\Cliente $cliente): array
    {
        $erros = [];
        $foi = [];
        $email = trim((string) $cliente->email);

        // WhatsApp primeiro: é por onde o cliente costuma ver
        $wa = app(WhatsAppService::class);
        $config = $wa->config();
        $numero = WhatsAppService::numero($cliente->telefone);

        if ($config->ligado() && $numero) {
            $valores = [
                '{nome}' => trim(explode(' ', (string) $cliente->nome)[0]),
                '{valor}' => 'R$ ' . number_format((float) $nota->valor, 2, ',', '.'),
                '{numero}' => (string) $nota->numero,
                '{link}' => $this->linkPdf($nota),
            ];
            $texto = strtr($config->texto('nota'), $valores);
            $parametros = [$valores['{nome}'], $valores['{valor}'], $valores['{numero}'], $valores['{link}']];

            $msg = $this->enviarWhatsapp($wa, $cliente, $nota, $texto, $parametros);

            $msg->status !== 'erro' ? $foi['whatsapp'] = $numero : $erros[] = 'WhatsApp: ' . $msg->erro;
        }

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                $pdf = $this->pdf->gerar($nota);
                $nome = DanfePdf::nomeArquivo($nota);
                Mail::to($email)->send(new NotaFiscalCliente($nota, $cliente, $pdf, $nome, $this->linkPdf($nota)));
                $foi['email'] = $email;
            } catch (Throwable $e) {
                $erros[] = 'E-mail: ' . $e->getMessage();
            }
        } elseif ($email !== '') {
            $erros[] = 'E-mail inválido no cadastro (' . $email . ')';
        }

        return ['foi' => $foi, 'erros' => $erros, 'numero' => $numero];
    }

    /** Já foi o aviso desta nota pelo WhatsApp? (para não mandar duas vezes) */
    public static function jaFoiPeloWhatsapp(NotaFiscal $nota): bool
    {
        return \App\Models\WhatsappMensagem::where('origem', 'nota:' . $nota->id)->where('status', '!=', 'erro')->exists();
    }

    /**
     * Nota pelo WhatsApp: na conexão por QR code vai o PDF como arquivo, com o texto na legenda.
     * Na API oficial (modelo aprovado), ou se o arquivo falhar, vai o texto com o link do PDF.
     */
    public function enviarWhatsapp(WhatsAppService $wa, \App\Models\Cliente $cliente, NotaFiscal $nota, string $texto, array $parametros): \App\Models\WhatsappMensagem
    {
        $conversa = $wa->conversaDoCliente($cliente);

        if ($wa->driver() instanceof \App\Services\WhatsApp\QrCodeDriver) {
            try {
                $pdf = $this->pdf->gerar($nota);
                $nome = DanfePdf::nomeArquivo($nota) . '.pdf';
                $msg = $wa->enviar($conversa, $texto, 'nota:' . $nota->id, 'Automático',
                    fn (Driver $d, string $n) => $d->enviarDocumento($n, $pdf, $nome, $texto));

                if ($msg->status !== 'erro') {
                    // Guarda a cópia para o PDF aparecer no bate-papo do sistema
                    $arquivo = 'whatsapp-midia/' . $conversa->id . '/' . $msg->id;
                    \Illuminate\Support\Facades\Storage::disk('local')->put($arquivo, $pdf);
                    $msg->forceFill(['tipo' => 'document', 'midia' => ['mime' => 'application/pdf', 'nome' => $nome, 'arquivo' => $arquivo]])->save();

                    return $msg;
                }
                Log::warning('Nota automática: PDF não foi pelo WhatsApp, mandando o link', ['nota' => $nota->id, 'erro' => $msg->erro]);
                $msg->forceFill(['origem' => 'nota-arquivo:' . $nota->id])->save(); // não conta como o aviso da nota
            } catch (Throwable $e) {
                Log::warning('Nota automática: falha ao gerar/enviar o PDF pelo WhatsApp: ' . $e->getMessage(), ['nota' => $nota->id]);
            }
        }

        return $wa->enviar($conversa, $texto, 'nota:' . $nota->id, 'Automático',
            fn (Driver $d, string $n) => $d->enviarAviso($n, 'nota', $texto, $parametros));
    }

    private function enviado(NotaAutomatica $item, string $canal, string $destino, ?string $obs = null): void
    {
        $item->fill([
            'status' => 'enviada',
            'canal' => $canal,
            'destino' => $destino,
            'enviado_em' => now(),
            'ultimo_erro' => $obs,
            'proxima_tentativa_em' => null,
            'tentativas' => 0,
        ])->save();

        Log::info('Nota automática: enviada ao cliente', ['item' => $item->id, 'nota' => $item->nota_fiscal_id, 'canal' => $canal]);
    }

    private function falhou(NotaAutomatica $item, string $status, string $erro, bool $definitivo = false): void
    {
        $t = $item->tentativas + 1;
        $item->fill([
            'status' => $status,
            'tentativas' => $t,
            'ultimo_erro' => mb_substr($erro, 0, 2000),
            'proxima_tentativa_em' => ($definitivo || $t >= self::MAX_TENTATIVAS) ? null : now()->addMinutes(self::ESPERA[min($t - 1, count(self::ESPERA) - 1)]),
        ])->save();

        Log::warning('Nota automática: ' . $status, ['item' => $item->id, 'tentativa' => $t, 'erro' => mb_substr($erro, 0, 300)]);
    }

    /** Volta o item para a fila agora (botões da tela). */
    public function tentarDeNovo(NotaAutomatica $item): void
    {
        $status = $item->status;
        if (in_array($status, ['enviada', 'sem_contato'], true)) {
            $status = 'emitida'; // reenviar ao cliente
        }

        $item->fill(['status' => $status, 'tentativas' => 0, 'proxima_tentativa_em' => now()])->save();
    }

    /**
     * O provedor desligou a nota fiscal: tira da fila o que ainda não foi emitido.
     * Assim, se religar um dia, os meses antigos não saem sozinhos (dá para emitir um a um na tela Notas automáticas).
     */
    public function pausarFila(): int
    {
        return NotaAutomatica::whereIn('status', ['aguardando', 'erro_emissao'])
            ->whereNotNull('proxima_tentativa_em')
            ->update(['proxima_tentativa_em' => null]);
    }

    /* ------------------------------------------------------------------ links públicos */

    /** Link para o cliente abrir o PDF sem login (assinado; não dá para trocar o número). */
    public function linkPdf(NotaFiscal $nota): string
    {
        return URL::signedRoute('nota.publica.pdf', ['id' => $nota->id]);
    }

    public function linkXml(NotaFiscal $nota): string
    {
        return URL::signedRoute('nota.publica.xml', ['id' => $nota->id]);
    }
}
