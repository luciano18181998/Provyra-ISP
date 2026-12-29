<?php

namespace App\Services\Bancos;

use App\Models\BancoBoleto;
use App\Models\Cliente;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;

/**
 * Bradesco - API Cobrança (registro, consulta e baixa de títulos)
 * https://developers.bradesco.com.br
 *
 * Autenticação: OAuth2 client_credentials com certificado (server-mtls/v2).
 */
class BradescoService extends BancoService
{
    public function __construct()
    {
        parent::__construct('bradesco');
    }

    protected function token(): string
    {
        $this->exigir(['client_id', 'client_secret', 'certificado']);

        return Cache::remember('bancos.bradesco.token.' . $this->ambiente(), 240, function () {
            $response = $this->http()->asForm()->post($this->url('token'), [
                'grant_type' => 'client_credentials',
                'client_id' => $this->config['client_id'],
                'client_secret' => $this->config['client_secret'],
            ]);

            if (!$response->successful()) {
                throw $this->falha('obter token', $response);
            }

            return $response->json('access_token');
        });
    }

    protected function api(): PendingRequest
    {
        return $this->http()->withToken($this->token());
    }

    /** Raiz, filial e controle do CNPJ do beneficiário. */
    protected function cnpj(): array
    {
        $cnpj = str_pad(self::digitos($this->config['cnpj_beneficiario']), 14, '0', STR_PAD_LEFT);

        return [
            'raiz' => (int) substr($cnpj, 0, 8),
            'filial' => (int) substr($cnpj, 8, 4),
            'controle' => (int) substr($cnpj, 12, 2),
        ];
    }

    /** nuNegociacao: agência (4) + zeros + conta (7) = 18 dígitos. */
    protected function negociacao(): string
    {
        $agencia = str_pad(self::digitos($this->config['agencia']), 4, '0', STR_PAD_LEFT);
        $conta = str_pad(self::digitos($this->config['conta']), 14, '0', STR_PAD_LEFT);

        return $agencia . $conta;
    }

    protected function identificacao(BancoBoleto $boleto): array
    {
        $c = $this->cnpj();

        return [
            'cpfCnpj' => [
                'cpfCnpj' => $c['raiz'],
                'filial' => $c['filial'],
                'controle' => $c['controle'],
            ],
            'produto' => (int) $this->config['carteira'],
            'negociacao' => (int) $this->negociacao(),
            'nossoNumero' => (int) $boleto->nosso_numero,
            'sequencia' => 0,
        ];
    }

    public function registrar(BancoBoleto $boleto, Cliente $cliente): array
    {
        $this->exigir(['cnpj_beneficiario', 'carteira', 'agencia', 'conta']);

        $p = $this->pagador($cliente);
        $c = $this->cnpj();

        $payload = [
            'nuCPFCNPJ' => $c['raiz'],
            'filialCPFCNPJ' => $c['filial'],
            'ctrlCPFCNPJ' => $c['controle'],
            'idProduto' => (int) $this->config['carteira'],
            'nuNegociacao' => $this->negociacao(),
            'nuTitulo' => 0, // 0 = banco gera o nosso número
            'nuCliente' => $boleto->seu_numero,
            'dtEmissaoTitulo' => now()->format('d.m.Y'),
            'dtVencimentoTitulo' => $boleto->vencimento->format('d.m.Y'),
            'tpVencimento' => 0,
            'vlNominalTitulo' => (int) round($boleto->valor * 100),
            'cdEspecieTitulo' => 2, // DM
            'tpProtestoAutomaticoNegativacao' => 0,
            'prazoProtestoAutomaticoNegativacao' => 0,
            'controleParticipante' => $boleto->seu_numero,
            'cdPagamentoParcial' => 'N',
            'qtdePagamentoParcial' => 0,
            'percentualJuros' => 0,
            'vlJuros' => 0,
            'qtdeDiasJuros' => 0,
            'percentualMulta' => (int) round(config('bancos.multa_percentual') * 100000),
            'vlMulta' => 0,
            'qtdeDiasMulta' => 1,
            'nomePagador' => $p['nome'],
            'logradouroPagador' => $p['rua'],
            'nuLogradouroPagador' => $p['numero'],
            'complementoLogradouroPagador' => '',
            'cepPagador' => (int) substr($p['cep'], 0, 5),
            'complementoCepPagador' => (int) substr($p['cep'], 5, 3),
            'bairroPagador' => $p['bairro'],
            'municipioPagador' => $p['cidade'],
            'ufPagador' => $p['uf'],
            'cdIndCpfcnpjPagador' => $p['tipo'] === 'J' ? 2 : 1,
            'nuCpfcnpjPagador' => (int) $p['documento'],
            'endEletronicoPagador' => (string) $p['email'],
            'nomeSacadorAvalista' => '',
            'logradouroSacadorAvalista' => '',
            'nuLogradouroSacadorAvalista' => '0',
            'complementoLogradouroSacadorAvalista' => '',
            'cepSacadorAvalista' => 0,
            'complementoCepSacadorAvalista' => 0,
            'bairroSacadorAvalista' => '',
            'municipioSacadorAvalista' => '',
            'ufSacadorAvalista' => '',
            'cdIndCpfcnpjSacadorAvalista' => 0,
            'nuCpfcnpjSacadorAvalista' => 0,
        ];

        $response = $this->api()->post($this->url('api') . '/boleto/cobranca-registro/v1/cobranca', $payload);

        if (!$response->successful()) {
            throw $this->falha('registrar boleto', $response);
        }

        $r = $response->json() ?? [];

        if (isset($r['codigo']) && (int) $r['codigo'] !== 0 && empty($r['linhaDig'])) {
            throw new \RuntimeException('Bradesco: ' . ($r['mensagem'] ?? json_encode($r)));
        }

        return [
            'nosso_numero' => isset($r['nuTituloGerado']) ? (string) $r['nuTituloGerado'] : null,
            'id_externo' => isset($r['nuTituloGerado']) ? (string) $r['nuTituloGerado'] : null,
            'linha_digitavel' => $r['linhaDig'] ?? null,
            'codigo_barras' => $r['cdBarras'] ?? null,
            'pix_copia_cola' => $r['wqrcdPdraoMercd'] ?? null,
            'resposta' => $r,
        ];
    }

    public function consultar(BancoBoleto $boleto): array
    {
        $payload = $this->identificacao($boleto) + ['status' => 0];

        $response = $this->api()->post($this->url('api') . '/boleto/cobranca-consulta-titulo/v1/consultar', $payload);

        if (!$response->successful()) {
            throw $this->falha('consultar boleto', $response);
        }

        $t = $response->json('titulo') ?? [];
        $situacao = mb_strtolower(($t['descrStatus'] ?? '') . ' ' . ($t['status'] ?? ''));

        $status = match (true) {
            str_contains($situacao, 'pag') || str_contains($situacao, 'liquid') => 'RECEIVED',
            str_contains($situacao, 'baix') => 'CANCELED',
            default => 'PENDING',
        };

        return [
            'status' => $status,
            'data_pagamento' => !empty($t['dataPagto']) && preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $t['dataPagto'])
                ? \Carbon\Carbon::createFromFormat('d.m.Y', $t['dataPagto'])->format('Y-m-d')
                : null,
            'valor_pago' => isset($t['valorPagto']) ? ((float) $t['valorPagto']) / 100 : null,
            'resposta' => $response->json() ?? [],
        ];
    }

    public function baixar(BancoBoleto $boleto): void
    {
        $payload = $this->identificacao($boleto) + ['codigoBaixa' => 57]; // 57 = baixa a pedido do cedente

        $response = $this->api()->post($this->url('api') . '/boleto/cobranca-baixa/v1/baixar', $payload);

        if (!$response->successful()) {
            throw $this->falha('baixar boleto', $response);
        }
    }
}
