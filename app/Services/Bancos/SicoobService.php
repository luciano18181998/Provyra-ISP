<?php

namespace App\Services\Bancos;

use App\Models\BancoBoleto;
use App\Models\Cliente;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;

/**
 * Sicoob - API Cobrança Bancária v3
 * https://developers.sicoob.com.br
 *
 * Autenticação: OAuth2 client_credentials + certificado (mTLS).
 * No sandbox usa-se o token fixo exibido no portal do desenvolvedor.
 */
class SicoobService extends BancoService
{
    public function __construct()
    {
        parent::__construct('sicoob');
    }

    protected function token(): string
    {
        if ($this->ambiente() === 'sandbox') {
            $this->exigir(['client_id', 'sandbox_token']);

            return $this->config['sandbox_token'];
        }

        $this->exigir(['client_id', 'certificado']);

        return Cache::remember('bancos.sicoob.token', 240, function () {
            $response = $this->http()->asForm()->post($this->url('token'), [
                'grant_type' => 'client_credentials',
                'client_id' => $this->config['client_id'],
                'scope' => 'boletos_inclusao boletos_consulta boletos_alteracao',
            ]);

            if (!$response->successful()) {
                throw $this->falha('obter token', $response);
            }

            return $response->json('access_token');
        });
    }

    protected function api(): PendingRequest
    {
        return $this->http()
            ->withToken($this->token())
            ->withHeaders(['client_id' => $this->config['client_id']]);
    }

    public function registrar(BancoBoleto $boleto, Cliente $cliente): array
    {
        $this->exigir(['numero_cliente', 'numero_conta_corrente']);

        $p = $this->pagador($cliente);

        $payload = [
            'numeroCliente' => (int) $this->config['numero_cliente'],
            'codigoModalidade' => (int) $this->config['codigo_modalidade'],
            'numeroContaCorrente' => (int) $this->config['numero_conta_corrente'],
            'codigoEspecieDocumento' => 'DM',
            'dataEmissao' => now()->format('Y-m-d'),
            'seuNumero' => $boleto->seu_numero,
            'identificacaoBoletoEmpresa' => $boleto->seu_numero,
            'identificacaoEmissaoBoleto' => 2, // 2 = emitido pelo cliente (sistema)
            'identificacaoDistribuicaoBoleto' => 2,
            'valor' => (float) $boleto->valor,
            'dataVencimento' => $boleto->vencimento->format('Y-m-d'),
            'dataLimitePagamento' => $boleto->vencimento->copy()->addDays(self::diasLimite())->format('Y-m-d'),
            'tipoDesconto' => 0,
            'tipoMulta' => 2, // percentual
            'dataMulta' => $boleto->vencimento->copy()->addDay()->format('Y-m-d'),
            'valorMulta' => (float) config('bancos.multa_percentual'),
            'tipoJurosMora' => 2, // taxa mensal
            'dataJurosMora' => $boleto->vencimento->copy()->addDay()->format('Y-m-d'),
            'valorJurosMora' => (float) config('bancos.juros_mes_percentual'),
            'numeroParcela' => $boleto->parcela,
            'aceite' => true,
            'pagador' => [
                'numeroCpfCnpj' => $p['documento'],
                'nome' => $p['nome'],
                'endereco' => $p['endereco'],
                'bairro' => $p['bairro'],
                'cidade' => $p['cidade'],
                'cep' => $p['cep'],
                'uf' => $p['uf'],
                'email' => $p['email'],
            ],
            'mensagensInstrucao' => [
                'Internet - parcela ' . $boleto->parcela . '/' . $boleto->quantidade_parcelas,
            ],
            'gerarPdf' => false,
            'codigoCadastrarPIX' => 1, // 1 = boleto híbrido (com QR Code Pix)
        ];

        $response = $this->api()->post($this->url('api') . '/boletos', $payload);

        if (!$response->successful()) {
            throw $this->falha('registrar boleto', $response);
        }

        $r = $response->json('resultado') ?? [];

        return [
            'nosso_numero' => isset($r['nossoNumero']) ? (string) $r['nossoNumero'] : null,
            'id_externo' => isset($r['nossoNumero']) ? (string) $r['nossoNumero'] : null,
            'linha_digitavel' => $r['linhaDigitavel'] ?? null,
            'codigo_barras' => $r['codigoBarras'] ?? null,
            'pix_copia_cola' => $r['qrCode'] ?? null,
            'resposta' => $response->json() ?? [],
        ];
    }

    public function consultar(BancoBoleto $boleto): array
    {
        $response = $this->api()->get($this->url('api') . '/boletos', [
            'numeroCliente' => $this->config['numero_cliente'],
            'codigoModalidade' => $this->config['codigo_modalidade'],
            'nossoNumero' => $boleto->nosso_numero,
        ]);

        if (!$response->successful()) {
            throw $this->falha('consultar boleto', $response);
        }

        $r = $response->json('resultado') ?? [];
        $situacao = mb_strtolower($r['situacaoBoleto'] ?? '');

        $status = match (true) {
            str_contains($situacao, 'liquidado') => 'RECEIVED',
            str_contains($situacao, 'baixado') => 'CANCELED',
            default => 'PENDING',
        };

        $liquidacao = collect($r['listaHistorico'] ?? [])
            ->first(fn ($h) => str_contains(mb_strtolower($h['descricaoHistorico'] ?? ''), 'liquida'));

        return [
            'status' => $status,
            'data_pagamento' => $liquidacao['dataHistorico'] ?? null,
            'valor_pago' => isset($r['valorPago']) ? (float) $r['valorPago'] : null,
            'resposta' => $response->json() ?? [],
        ];
    }

    public function baixar(BancoBoleto $boleto): void
    {
        $response = $this->api()->post($this->url('api') . '/boletos/' . $boleto->nosso_numero . '/baixar', [
            'numeroCliente' => (int) $this->config['numero_cliente'],
            'codigoModalidade' => (int) $this->config['codigo_modalidade'],
        ]);

        if (!$response->successful()) {
            throw $this->falha('baixar boleto', $response);
        }
    }

    public function pdf(BancoBoleto $boleto): ?string
    {
        $response = $this->api()->get($this->url('api') . '/boletos/segunda-via', [
            'numeroCliente' => $this->config['numero_cliente'],
            'codigoModalidade' => $this->config['codigo_modalidade'],
            'nossoNumero' => $boleto->nosso_numero,
            'gerarPdf' => 'true',
        ]);

        if (!$response->successful()) {
            throw $this->falha('gerar PDF', $response);
        }

        $base64 = $response->json('resultado.pdfBoleto');

        return $base64 ? base64_decode($base64) : null;
    }
}
