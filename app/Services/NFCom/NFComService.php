<?php

namespace App\Services\NFCom;

use App\Http\Controllers\DesbloqueioPublicoController;
use App\Models\Cliente;
use App\Models\NfcomConfiguracao;
use App\Models\NotaFiscal;
use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Emissão da NFCom (modelo 62) direto na SEFAZ (autorizador SVRS).
 * Layout: PL_NFCOM_1.00 (NT 2026.005) - schemas em resources/nfcom/schemas.
 */
class NFComService
{
    public const NS = 'http://www.portalfiscal.inf.br/nfcom';
    public const VERSAO = '1.00';
    private const QRCODE_URL = 'https://dfe-portal.svrs.rs.gov.br/NFCom/QRCode';
    private const VER_PROC = 'Provyra 1.0';

    private const UF_IBGE = [
        'RO' => 11, 'AC' => 12, 'AM' => 13, 'RR' => 14, 'PA' => 15, 'AP' => 16, 'TO' => 17,
        'MA' => 21, 'PI' => 22, 'CE' => 23, 'RN' => 24, 'PB' => 25, 'PE' => 26, 'AL' => 27,
        'SE' => 28, 'BA' => 29, 'MG' => 31, 'ES' => 32, 'RJ' => 33, 'SP' => 35, 'PR' => 41,
        'SC' => 42, 'RS' => 43, 'MS' => 50, 'MT' => 51, 'GO' => 52, 'DF' => 53,
    ];

    private NfcomConfiguracao $cfg;

    public function __construct()
    {
        $this->cfg = NfcomConfiguracao::atual();
    }

    public function config(): NfcomConfiguracao
    {
        return $this->cfg;
    }

    /* ------------------------------------------------------------------ */
    /* Criação / numeração                                                 */
    /* ------------------------------------------------------------------ */

    /** Cria a nota reservando o próximo número de forma atômica (sem repetir). */
    public function criarNota(Cliente $cliente, array $dados, string $usuario): NotaFiscal
    {
        $this->validarCliente($cliente);

        return DB::transaction(function () use ($cliente, $dados, $usuario) {
            $cfg = NfcomConfiguracao::lockForUpdate()->find($this->cfg->id);
            $campo = $cfg->ambiente == 1 ? 'proximo_numero_producao' : 'proximo_numero_homologacao';
            $numero = (int) $cfg->$campo;

            // Garante que o número não existe (ex.: alguém baixou o "próximo número")
            while (NotaFiscal::where('ambiente', $cfg->ambiente)->where('serie', $cfg->serie)->where('numero', $numero)->exists()) {
                $numero++;
            }

            $cfg->$campo = $numero + 1;
            $cfg->save();
            $this->cfg = $cfg;

            return NotaFiscal::create([
                'cliente_id' => $cliente->id,
                'ambiente' => $cfg->ambiente,
                'serie' => $cfg->serie,
                'numero' => $numero,
                'status' => 'pendente',
                'competencia' => $dados['competencia'],
                'vencimento' => $dados['vencimento'],
                'periodo_inicio' => $dados['periodo_inicio'],
                'periodo_fim' => $dados['periodo_fim'],
                'descricao' => mb_substr($dados['descricao'] ?: $cfg->descricao_item, 0, 120),
                'valor' => round((float) $dados['valor'], 2),
                'cod_barras' => $dados['cod_barras'] ?? null,
                'emitida_por' => $usuario,
            ]);
        });
    }

    public function validarCliente(Cliente $cliente): void
    {
        $doc = preg_replace('/\D/', '', (string) $cliente->cpf);
        $erros = [];

        if (!DesbloqueioPublicoController::documentoValido($doc)) {
            $erros[] = 'CPF/CNPJ inválido';
        }
        if (!$cliente->rua) {
            $erros[] = 'rua';
        }
        if (!$cliente->bairro) {
            $erros[] = 'bairro';
        }
        if (strlen(preg_replace('/\D/', '', (string) $cliente->cep)) !== 8) {
            $erros[] = 'CEP';
        }

        if ($erros) {
            throw new RuntimeException("Cliente {$cliente->nome}: corrija no cadastro: " . implode(', ', $erros) . '.');
        }
    }

    /* ------------------------------------------------------------------ */
    /* Emissão                                                             */
    /* ------------------------------------------------------------------ */

    public function emitir(NotaFiscal $nota): NotaFiscal
    {
        if (in_array($nota->status, ['autorizada', 'cancelada'], true)) {
            throw new RuntimeException('Esta nota já foi autorizada.');
        }

        if ($p = $this->cfg->pendencias()) {
            throw new RuntimeException('Configure a nota fiscal antes de emitir. Falta: ' . implode(', ', $p));
        }

        $cliente = $nota->cliente;
        $this->validarCliente($cliente);

        $dhEmi = now('America/Sao_Paulo');
        $xml = $this->montarXml($nota, $cliente, $dhEmi);

        [$cert, $key] = $this->certificado();
        $assinado = (new Assinador($cert, $key))->assinar($xml, 'infNFCom', 'NFCom');

        $erros = $this->validarXsd($assinado, 'nfcom_v1.00.xsd');

        $nota->fill(['xml' => $assinado, 'emitida_em' => $dhEmi]);

        if ($erros) {
            $nota->fill(['status' => 'erro', 'cstat' => null, 'motivo' => 'XML não passou na validação do schema: ' . implode(' | ', $erros)])->save();

            return $nota;
        }

        try {
            $retorno = $this->sefaz()->enviar('recepcao', $assinado);
        } catch (Throwable $e) {
            // Sem resposta: a nota pode ter sido autorizada. Use "Consultar" antes de reenviar.
            $nota->fill(['status' => 'erro', 'motivo' => 'Falha de comunicação: ' . $e->getMessage() . ' — use Consultar na SEFAZ antes de reenviar.'])->save();

            return $nota;
        }

        $this->processarRetorno($nota, $assinado, $retorno);

        return $nota;
    }

    private function processarRetorno(NotaFiscal $nota, string $assinado, string $retorno): void
    {
        $r = $this->dom($retorno);
        $prot = $r->getElementsByTagName('protNFCom')->item(0);
        $infProt = $prot ? $prot->getElementsByTagName('infProt')->item(0) : null;

        $cStat = $this->tag($infProt ?? $r, 'cStat') ?? $this->tag($r, 'cStat');
        $motivo = $this->tag($infProt ?? $r, 'xMotivo') ?? $this->tag($r, 'xMotivo');

        if ($cStat === '100' && $prot) {
            $nota->fill([
                'status' => 'autorizada',
                'cstat' => $cStat,
                'motivo' => $motivo,
                'protocolo' => $this->tag($infProt, 'nProt'),
                'autorizada_em' => Carbon::parse($this->tag($infProt, 'dhRecbto')),
                'xml' => $this->montarProc($assinado, $r->saveXML($prot)),
            ])->save();

            return;
        }

        $nota->fill(['status' => 'rejeitada', 'cstat' => $cStat, 'motivo' => $motivo])->save();
    }

    /** Consulta a situação na SEFAZ (útil após falha de comunicação). */
    public function consultar(NotaFiscal $nota): string
    {
        if (!$nota->chave) {
            throw new RuntimeException('Nota ainda sem chave de acesso.');
        }

        $xml = '<consSitNFCom xmlns="' . self::NS . '" versao="' . self::VERSAO . '"><tpAmb>' . $nota->ambiente
            . '</tpAmb><xServ>CONSULTAR</xServ><chNFCom>' . $nota->chave . '</chNFCom></consSitNFCom>';

        $r = $this->dom($this->sefaz($nota->ambiente)->enviar('consulta', $xml));
        $cStat = $this->tag($r, 'cStat');
        $motivo = $this->tag($r, 'xMotivo');
        $prot = $r->getElementsByTagName('protNFCom')->item(0);

        if ($prot && $nota->status !== 'autorizada' && $this->tag($prot, 'cStat') === '100' && $nota->xml) {
            $this->processarRetorno($nota, $this->somenteNFCom($nota->xml), '<retNFCom xmlns="' . self::NS . '">' . $r->saveXML($prot) . '</retNFCom>');
        }

        if ($cStat === '101' && $nota->status !== 'cancelada') {
            $nota->fill(['status' => 'cancelada', 'cancelada_em' => $nota->cancelada_em ?? now()])->save();
        }

        return "{$cStat} - {$motivo}";
    }

    public function cancelar(NotaFiscal $nota, string $justificativa): NotaFiscal
    {
        if (!$nota->podeCancelar()) {
            throw new RuntimeException('Só notas autorizadas podem ser canceladas.');
        }

        $justificativa = trim(preg_replace('/\s+/', ' ', $justificativa));

        if (mb_strlen($justificativa) < 15) {
            throw new RuntimeException('A justificativa precisa ter pelo menos 15 caracteres.');
        }

        $tpEvento = '110111';
        $nSeq = '1';
        $id = 'ID' . $tpEvento . $nota->chave . str_pad($nSeq, 3, '0', STR_PAD_LEFT);

        $xml = '<eventoNFCom xmlns="' . self::NS . '" versao="' . self::VERSAO . '"><infEvento Id="' . $id . '">'
            . '<cOrgao>' . self::UF_IBGE[$this->cfg->uf] . '</cOrgao>'
            . '<tpAmb>' . $nota->ambiente . '</tpAmb>'
            . '<CNPJ>' . $this->cfg->cnpj . '</CNPJ>'
            . '<chNFCom>' . $nota->chave . '</chNFCom>'
            . '<dhEvento>' . now('America/Sao_Paulo')->format('Y-m-d\TH:i:sP') . '</dhEvento>'
            . '<tpEvento>' . $tpEvento . '</tpEvento>'
            . '<nSeqEvento>' . $nSeq . '</nSeqEvento>'
            . '<detEvento versaoEvento="' . self::VERSAO . '"><evCancNFCom>'
            . '<descEvento>Cancelamento</descEvento>'
            . '<nProt>' . $nota->protocolo . '</nProt>'
            . '<xJust>' . htmlspecialchars($this->ascii($justificativa, 255), ENT_XML1) . '</xJust>'
            . '</evCancNFCom></detEvento></infEvento></eventoNFCom>';

        [$cert, $key] = $this->certificado();
        $assinado = (new Assinador($cert, $key))->assinar($xml, 'infEvento', 'eventoNFCom');

        if ($erros = $this->validarXsd($assinado, 'eventoNFCom_v1.00.xsd')) {
            throw new RuntimeException('Evento inválido: ' . implode(' | ', $erros));
        }

        $r = $this->dom($this->sefaz($nota->ambiente)->enviar('evento', $assinado));
        $cStat = $this->tag($r, 'cStat');
        $motivo = $this->tag($r, 'xMotivo');

        // 135 = evento registrado e vinculado; 155 = cancelamento fora de prazo homologado
        if (!in_array($cStat, ['135', '136', '155'], true)) {
            throw new RuntimeException("SEFAZ recusou o cancelamento: {$cStat} - {$motivo}");
        }

        $nota->fill([
            'status' => 'cancelada',
            'cancel_protocolo' => $this->tag($r, 'nProt'),
            'cancelada_em' => now(),
            'cancel_justificativa' => $justificativa,
            'cancel_xml' => '<procEventoNFCom xmlns="' . self::NS . '" versao="' . self::VERSAO . '">'
                . preg_replace('/^<\?xml[^>]*>/', '', $assinado) . preg_replace('/^<\?xml[^>]*>/', '', $r->saveXML($r->documentElement))
                . '</procEventoNFCom>',
        ])->save();

        return $nota;
    }

    /** Teste de conexão: status do serviço na SEFAZ. */
    public function statusServico(): string
    {
        $xml = '<consStatServNFCom xmlns="' . self::NS . '" versao="' . self::VERSAO . '"><tpAmb>' . $this->cfg->ambiente
            . '</tpAmb><xServ>STATUS</xServ></consStatServNFCom>';

        $r = $this->dom($this->sefaz()->enviar('status', $xml));

        return $this->tag($r, 'cStat') . ' - ' . $this->tag($r, 'xMotivo');
    }

    /* ------------------------------------------------------------------ */
    /* XML                                                                 */
    /* ------------------------------------------------------------------ */

    public function montarXml(NotaFiscal $nota, Cliente $cli, Carbon $dhEmi): string
    {
        $c = $this->cfg;
        $cUF = self::UF_IBGE[$c->uf] ?? throw new RuntimeException('UF do emitente inválida.');
        $doc = preg_replace('/\D/', '', (string) $cli->cpf);

        // Chave de acesso (44): cUF AAMM CNPJ mod serie nNF tpEmis nSiteAutoriz cNF cDV
        do {
            $cNF = str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
        } while ((int) $cNF === (int) $nota->numero);

        $base = sprintf('%02d', $cUF) . $dhEmi->format('ym') . $c->cnpj . '62'
            . str_pad((string) $nota->serie, 3, '0', STR_PAD_LEFT)
            . str_pad((string) $nota->numero, 9, '0', STR_PAD_LEFT) . '1' . '0' . $cNF;
        $cDV = self::dv($base);
        $chave = $base . $cDV;
        $nota->chave = $chave;

        $ufDest = strtoupper($cli->uf ?: $c->uf);
        $cMunDest = $cli->codigo_municipio ?: $c->codigo_municipio;
        $xMunDest = $cli->cidade ?: $c->municipio;
        $cfop = ($ufDest === $c->uf ? '5' : '6') . substr($c->cfop, 1);

        $valor = (float) $nota->valor;
        $imp = $this->impostos($valor);

        $d = new DOMDocument('1.0', 'UTF-8');
        $nf = $d->createElementNS(self::NS, 'NFCom');
        $d->appendChild($nf);
        $inf = $this->el($d, $nf, 'infNFCom');
        $inf->setAttribute('versao', self::VERSAO);
        $inf->setAttribute('Id', 'NFCom' . $chave);

        $ide = $this->el($d, $inf, 'ide');
        $this->add($d, $ide, [
            'cUF' => $cUF, 'tpAmb' => $nota->ambiente, 'mod' => '62', 'serie' => $nota->serie, 'nNF' => $nota->numero,
            'cNF' => $cNF, 'cDV' => $cDV, 'dhEmi' => $dhEmi->format('Y-m-d\TH:i:sP'), 'tpEmis' => 1, 'nSiteAutoriz' => 0,
            'cMunFG' => $c->codigo_municipio, 'finNFCom' => 0, 'tpFat' => 0, 'verProc' => self::VER_PROC,
        ]);

        $emit = $this->el($d, $inf, 'emit');
        $this->add($d, $emit, [
            'CNPJ' => $c->cnpj, 'IE' => $c->ie, 'CRT' => $c->crt,
            'xNome' => $this->ascii($c->razao_social, 60), 'xFant' => $this->ascii($c->nome_fantasia, 60),
        ]);
        $this->endereco($d, $this->el($d, $emit, 'enderEmit'), [
            'xLgr' => $c->logradouro, 'nro' => $c->numero, 'xCpl' => $c->complemento, 'xBairro' => $c->bairro,
            'cMun' => $c->codigo_municipio, 'xMun' => $c->municipio, 'CEP' => $c->cep, 'UF' => $c->uf,
            'fone' => $c->telefone, 'email' => $c->email,
        ]);

        $dest = $this->el($d, $inf, 'dest');
        $this->add($d, $dest, ['xNome' => $this->ascii($cli->nome, 60)]);
        // indIEDest: 1 = contribuinte (com IE), 2 = isento, 9 = não contribuinte
        $ie = strtoupper(trim((string) $cli->inscricao_estadual));
        $ieNum = preg_replace('/\D/', '', $ie);
        if (strlen($doc) === 14 && $ieNum !== '') {
            $this->add($d, $dest, ['CNPJ' => $doc, 'indIEDest' => 1, 'IE' => $ieNum]);
        } elseif (strlen($doc) === 14 && str_starts_with($ie, 'ISENT')) {
            $this->add($d, $dest, ['CNPJ' => $doc, 'indIEDest' => 2, 'IE' => 'ISENTO']);
        } else {
            $this->add($d, $dest, [strlen($doc) === 14 ? 'CNPJ' : 'CPF' => $doc, 'indIEDest' => 9]);
        }
        $this->endereco($d, $this->el($d, $dest, 'enderDest'), [
            'xLgr' => $cli->rua, 'nro' => $cli->numero_casa ?: 'SN', 'xCpl' => $cli->complemento, 'xBairro' => $cli->bairro,
            'cMun' => $cMunDest, 'xMun' => $xMunDest, 'CEP' => preg_replace('/\D/', '', $cli->cep), 'UF' => $ufDest,
            'fone' => preg_replace('/\D/', '', (string) $cli->telefone) ?: null,
            'email' => filter_var($cli->email, FILTER_VALIDATE_EMAIL) ? $cli->email : null,
        ]);

        $ass = $this->el($d, $inf, 'assinante');
        $this->add($d, $ass, [
            'iCodAssinante' => $cli->id,
            'tpAssinante' => strlen($doc) === 14 ? 1 : 3, // 1 = comercial, 3 = residencial/pessoa física
            'tpServUtil' => $c->tp_serv_util,
            'nContrato' => $cli->id,
            'dContratoIni' => optional($cli->created_at)->format('Y-m-d'),
        ]);

        $det = $this->el($d, $inf, 'det');
        $det->setAttribute('nItem', '1');
        $prod = $this->el($d, $det, 'prod');
        $this->add($d, $prod, [
            'cProd' => 'INTERNET', 'xProd' => $this->ascii($nota->descricao, 120), 'cClass' => $c->cclass, 'CFOP' => $cfop,
            'uMed' => 4, 'qFaturada' => '1', 'vItem' => self::f($valor), 'vProd' => self::f($valor),
        ]);
        $impEl = $this->el($d, $det, 'imposto');
        $this->icms($d, $impEl, $imp);

        foreach (['PIS' => 'pis', 'COFINS' => 'cofins'] as $grupo => $k) {
            if ($imp[$k] > 0 || $imp['p' . $k] > 0) {
                $g = $this->el($d, $impEl, $grupo);
                $this->add($d, $g, ['CST' => '01', 'vBC' => self::f($valor), 'p' . $grupo => self::p($imp['p' . $k]), 'v' . $grupo => self::f($imp[$k])]);
            }
        }

        foreach (['FUST' => 'fust', 'FUNTTEL' => 'funttel'] as $grupo => $k) {
            if ($imp['p' . $k] > 0) {
                $g = $this->el($d, $impEl, $grupo);
                $this->add($d, $g, ['vBC' => self::f($valor), 'p' . $grupo => self::p($imp['p' . $k]), 'v' . $grupo => self::f($imp[$k])]);
            }
        }

        $tot = $this->el($d, $inf, 'total');
        $this->add($d, $tot, ['vProd' => self::f($valor)]);
        $this->add($d, $this->el($d, $tot, 'ICMSTot'), [
            'vBC' => self::f($imp['vBC']), 'vICMS' => self::f($imp['icms']), 'vICMSDeson' => '0.00', 'vFCP' => '0.00',
        ]);
        $this->add($d, $tot, [
            'vCOFINS' => self::f($imp['cofins']), 'vPIS' => self::f($imp['pis']),
            'vFUNTTEL' => self::f($imp['funttel']), 'vFUST' => self::f($imp['fust']),
        ]);
        $this->add($d, $this->el($d, $tot, 'vRetTribTot'), ['vRetPIS' => '0.00', 'vRetCofins' => '0.00', 'vRetCSLL' => '0.00', 'vIRRF' => '0.00']);
        $this->add($d, $tot, ['vDesc' => '0.00', 'vOutro' => '0.00', 'vNF' => self::f($valor)]);

        $fat = $this->el($d, $inf, 'gFat');
        $this->add($d, $fat, [
            'CompetFat' => $nota->competencia,
            'dVencFat' => $nota->vencimento->format('Y-m-d'),
            'dPerUsoIni' => $nota->periodo_inicio->format('Y-m-d'),
            'dPerUsoFim' => $nota->periodo_fim->format('Y-m-d'),
            'codBarras' => preg_replace('/\D/', '', (string) $nota->cod_barras) ?: '0',
        ]);

        if ($c->info_complementar) {
            $this->add($d, $this->el($d, $inf, 'infAdic'), ['infCpl' => $this->ascii($c->info_complementar, 5000)]);
        }

        $supl = $d->createElementNS(self::NS, 'infNFComSupl');
        $nf->appendChild($supl);
        $this->add($d, $supl, ['qrCodNFCom' => $this->qrCode($chave, $nota->ambiente)]);

        return $d->saveXML($d->documentElement);
    }

    public function qrCode(string $chave, int $ambiente): string
    {
        return self::QRCODE_URL . '?chNFCom=' . $chave . '&tpAmb=' . $ambiente;
    }

    private function impostos(float $valor): array
    {
        $c = $this->cfg;
        $calc = fn ($aliq) => round($valor * (float) $aliq / 100, 2);
        $tributaIcms = in_array($c->icms_modo, ['00', '90'], true);

        return [
            'vBC' => $tributaIcms ? $valor : 0,
            'picms' => (float) $c->icms_aliquota,
            'icms' => $tributaIcms ? $calc($c->icms_aliquota) : 0,
            'ppis' => (float) $c->pis_aliquota, 'pis' => $calc($c->pis_aliquota),
            'pcofins' => (float) $c->cofins_aliquota, 'cofins' => $calc($c->cofins_aliquota),
            'pfust' => (float) $c->fust_aliquota, 'fust' => $calc($c->fust_aliquota),
            'pfunttel' => (float) $c->funttel_aliquota, 'funttel' => $calc($c->funttel_aliquota),
        ];
    }

    private function icms(DOMDocument $d, DOMElement $imp, array $v): void
    {
        switch ($this->cfg->icms_modo) {
            case '00':
                $g = $this->el($d, $imp, 'ICMS00');
                $this->add($d, $g, ['CST' => '00', 'vBC' => self::f($v['vBC']), 'pICMS' => self::p2($v['picms']), 'vICMS' => self::f($v['icms'])]);
                break;
            case '90':
                $g = $this->el($d, $imp, 'ICMS90');
                $this->add($d, $g, ['CST' => '90', 'vBC' => self::f($v['vBC']), 'pICMS' => self::p2($v['picms']), 'vICMS' => self::f($v['icms'])]);
                break;
            case '40':
            case '41':
                $g = $this->el($d, $imp, 'ICMS40');
                $this->add($d, $g, ['CST' => $this->cfg->icms_modo]);
                if ($this->cfg->icms_cbenef) {
                    $this->add($d, $g, ['vICMSDeson' => '0.00', 'cBenef' => $this->cfg->icms_cbenef]);
                }
                break;
            default: // Simples Nacional
                $g = $this->el($d, $imp, 'ICMSSN');
                $this->add($d, $g, ['CST' => '90', 'indSN' => '1']);
        }
    }

    private function montarProc(string $nfcomAssinada, string $protXml): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><nfcomProc xmlns="' . self::NS . '" versao="' . self::VERSAO . '">'
            . preg_replace('/^<\?xml[^>]*>/', '', $nfcomAssinada)
            . preg_replace('/^<\?xml[^>]*>/', '', $protXml)
            . '</nfcomProc>';
    }

    private function somenteNFCom(string $xml): string
    {
        $d = $this->dom($xml);
        $n = $d->getElementsByTagName('NFCom')->item(0);

        return $d->saveXML($n);
    }

    /** Valida contra o XSD oficial. Retorna a lista de erros (vazia = válido). */
    public function validarXsd(string $xml, string $schema): array
    {
        $d = new DOMDocument();
        $d->loadXML($xml);
        libxml_use_internal_errors(true);
        libxml_clear_errors();
        $ok = $d->schemaValidate(resource_path('nfcom/schemas/' . $schema));
        $erros = $ok ? [] : array_map(fn ($e) => trim($e->message), libxml_get_errors());
        libxml_clear_errors();

        return array_values(array_unique($erros));
    }

    /* ------------------------------------------------------------------ */
    /* Certificado / infraestrutura                                        */
    /* ------------------------------------------------------------------ */

    private function certificado(): array
    {
        $cert = @file_get_contents((string) $this->cfg->certificado);
        $key = @file_get_contents((string) $this->cfg->chave);

        if (!$cert || !$key) {
            throw new RuntimeException('Certificado A1 não encontrado. Envie o arquivo .pfx na configuração da nota fiscal.');
        }

        if ($this->cfg->certificado_validade && $this->cfg->certificado_validade->lt(today())) {
            throw new RuntimeException('O certificado A1 venceu em ' . $this->cfg->certificado_validade->format('d/m/Y') . '.');
        }

        return [$cert, $key];
    }

    private function sefaz(?int $ambiente = null): Sefaz
    {
        $this->certificado();

        return new Sefaz($ambiente ?? (int) $this->cfg->ambiente, $this->cfg->certificado, $this->cfg->chave);
    }

    public static function dv(string $base): int
    {
        $soma = 0;
        $peso = 2;

        for ($i = strlen($base) - 1; $i >= 0; $i--) {
            $soma += (int) $base[$i] * $peso;
            $peso = $peso === 9 ? 2 : $peso + 1;
        }

        $dv = 11 - ($soma % 11);

        return $dv >= 10 ? 0 : $dv;
    }

    private function dom(string $xml): DOMDocument
    {
        $d = new DOMDocument();

        if (!@$d->loadXML($xml)) {
            throw new RuntimeException('Retorno inválido da SEFAZ: ' . mb_substr($xml, 0, 300));
        }

        return $d;
    }

    private function tag($no, string $nome): ?string
    {
        $el = $no?->getElementsByTagName($nome)->item(0);

        return $el ? trim($el->textContent) : null;
    }

    private function el(DOMDocument $d, DOMElement $pai, string $nome): DOMElement
    {
        $el = $d->createElementNS(self::NS, $nome);
        $pai->appendChild($el);

        return $el;
    }

    /** Adiciona filhos na ordem dada, pulando valores vazios. */
    private function add(DOMDocument $d, DOMElement $pai, array $campos): void
    {
        foreach ($campos as $nome => $valor) {
            if ($valor === null || $valor === '') {
                continue;
            }

            $el = $d->createElementNS(self::NS, $nome);
            $el->appendChild($d->createTextNode((string) $valor));
            $pai->appendChild($el);
        }
    }

    private function endereco(DOMDocument $d, DOMElement $pai, array $e): void
    {
        $e['xLgr'] = $this->ascii($e['xLgr'], 60);
        $e['nro'] = $this->ascii($e['nro'], 60);
        $e['xCpl'] = $e['xCpl'] ? $this->ascii($e['xCpl'], 60) : null;
        $e['xBairro'] = $this->ascii($e['xBairro'], 60);
        $e['xMun'] = $this->ascii($e['xMun'], 60);
        $e['CEP'] = str_pad(preg_replace('/\D/', '', (string) $e['CEP']), 8, '0', STR_PAD_LEFT);
        $e['fone'] = $e['fone'] ? substr(preg_replace('/\D/', '', $e['fone']), 0, 12) : null;

        $this->add($d, $pai, $e);
    }

    /** Texto sem quebras e sem espaços duplos (os schemas proíbem). Mantém acentos. */
    private function ascii(?string $texto, int $max): ?string
    {
        if ($texto === null || trim($texto) === '') {
            return null;
        }

        return mb_substr(trim(preg_replace('/\s+/', ' ', $texto)), 0, $max);
    }

    public static function f($v): string
    {
        return number_format((float) $v, 2, '.', '');
    }

    private static function p2($v): string
    {
        return number_format((float) $v, 2, '.', '');
    }

    private static function p($v): string
    {
        return number_format((float) $v, 4, '.', '');
    }
}
