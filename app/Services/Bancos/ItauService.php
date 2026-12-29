<?php

namespace App\Services\Bancos;

use App\Models\BancoBoleto;
use App\Models\Cliente;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Itaú - API de Boletos (Cash Management v2)
 * https://devportal.itau.com.br
 *
 * Autenticação: OAuth2 client_credentials + certificado (mTLS).
 * O "nosso número" (8 dígitos) é gerado pelo sistema a partir do ID local.
 */
class ItauService extends BancoService
{
    public function __construct()
    {
        parent::__construct('itau');
    }

    protected function token(): string
    {
        $this->exigir(['client_id', 'client_secret']);

        return Cache::remember('bancos.itau.token.' . $this->ambiente(), 240, function () {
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
        return $this->http()
            ->withToken($this->token())
            ->withHeaders([
                'x-itau-apikey' => $this->config['client_id'],
                'x-itau-correlationID' => (string) Str::uuid(),
                'x-itau-flowID' => (string) Str::uuid(),
            ]);
    }

    /** Valor no formato do Itaú: 17 dígitos, 2 decimais, sem separador. */
    protected static function valor(float $valor): string
    {
        return str_pad((string) round($valor * 100), 17, '0', STR_PAD_LEFT);
    }

    protected function idBoleto(BancoBoleto $boleto): string
    {
        return $this->config['id_beneficiario'] . $this->config['carteira'] . $boleto->nosso_numero;
    }

    public function registrar(BancoBoleto $boleto, Cliente $cliente): array
    {
        $this->exigir(['id_beneficiario', 'carteira']);

        $p = $this->pagador($cliente);
        $nossoNumero = str_pad((string) $boleto->id, 8, '0', STR_PAD_LEFT);

        $pessoa = ['nome_pessoa' => $p['nome']];
        $pessoa['tipo_pessoa'] = $p['tipo'] === 'J'
            ? ['codigo_tipo_pessoa' => 'J', 'numero_cadastro_nacional_pessoa_juridica' => $p['documento']]
            : ['codigo_tipo_pessoa' => 'F', 'numero_cadastro_pessoa_fisica' => $p['documento']];

        $payload = [
            'etapa_processo_boleto' => $this->ambiente() === 'sandbox' ? 'simulacao' : 'efetivacao',
            'beneficiario' => [
                'id_beneficiario' => $this->config['id_beneficiario'],
            ],
            'dado_boleto' => [
                'descricao_instrumento_cobranca' => 'boleto',
                'tipo_boleto' => 'a vista',
                'codigo_carteira' => $this->config['carteira'],
                'valor_total_titulo' => self::valor((float) $boleto->valor),
                'codigo_especie' => '01', // DM
                'data_emissao' => now()->format('Y-m-d'),
                'pagador' => [
                    'pessoa' => $pessoa,
                    'endereco' => [
                        'nome_logradouro' => $p['endereco'],
                        'nome_bairro' => $p['bairro'],
                        'nome_cidade' => $p['cidade'],
                        'sigla_UF' => $p['uf'],
                        'numero_CEP' => $p['cep'],
                    ],
                ],
                'dados_individuais_boleto' => [[
                    'numero_nosso_numero' => $nossoNumero,
                    'data_vencimento' => $boleto->vencimento->format('Y-m-d'),
                    'valor_titulo' => self::valor((float) $boleto->valor),
                    'texto_seu_numero' => $boleto->seu_numero,
                    'data_limite_pagamento' => $boleto->vencimento->copy()->addDays(self::diasLimite())->format('Y-m-d'),
                ]],
                'multa' => [
                    'codigo_tipo_multa' => '02', // percentual
                    'quantidade_dias_multa' => 1,
                    'percentual_multa' => str_pad((string) round(config('bancos.multa_percentual') * 100000), 12, '0', STR_PAD_LEFT),
                ],
                'juros' => [
                    'codigo_tipo_juros' => '90', // percentual mensal
                    'quantidade_dias_juros' => 1,
                    'percentual_juros' => str_pad((string) round(config('bancos.juros_mes_percentual') * 100000), 12, '0', STR_PAD_LEFT),
                ],
                'recebimento_divergente' => [
                    'codigo_tipo_autorizacao' => '03', // não aceita valor divergente
                ],
                'desconto_expresso' => false,
            ],
        ];

        $response = $this->api()->post($this->url('registro') . '/boletos', $payload);

        if (!$response->successful()) {
            throw $this->falha('registrar boleto', $response);
        }

        $ind = $response->json('data.dado_boleto.dados_individuais_boleto.0') ?? [];

        return [
            'nosso_numero' => $ind['numero_nosso_numero'] ?? $nossoNumero,
            'id_externo' => $this->config['id_beneficiario'] . $this->config['carteira'] . ($ind['numero_nosso_numero'] ?? $nossoNumero),
            'linha_digitavel' => $ind['numero_linha_digitavel'] ?? null,
            'codigo_barras' => $ind['codigo_barras'] ?? null,
            'pix_copia_cola' => $response->json('data.dados_qrcode.emv'),
            'resposta' => $response->json() ?? [],
        ];
    }

    public function consultar(BancoBoleto $boleto): array
    {
        $response = $this->api()->get($this->url('consulta') . '/boletos', [
            'id_beneficiario' => $this->config['id_beneficiario'],
            'codigo_carteira' => $this->config['carteira'],
            'nosso_numero' => $boleto->nosso_numero,
        ]);

        if (!$response->successful()) {
            throw $this->falha('consultar boleto', $response);
        }

        $ind = $response->json('data.0.dado_boleto.dados_individuais_boleto.0') ?? [];
        $situacao = mb_strtolower($ind['situacao_geral_boleto'] ?? '');

        $status = match (true) {
            str_contains($situacao, 'paga') => 'RECEIVED',
            str_contains($situacao, 'baixad') => 'CANCELED',
            default => 'PENDING',
        };

        $pagamento = $response->json('data.0.dado_boleto.pagamentos_cobranca.0') ?? [];

        return [
            'status' => $status,
            'data_pagamento' => $pagamento['data_inclusao_pagamento'] ?? null,
            'valor_pago' => isset($pagamento['valor_pago_total_cobranca']) ? (float) $pagamento['valor_pago_total_cobranca'] : null,
            'resposta' => $response->json() ?? [],
        ];
    }

    public function baixar(BancoBoleto $boleto): void
    {
        $response = $this->api()->patch($this->url('consulta') . '/boletos/' . $this->idBoleto($boleto) . '/baixa', (object) []);

        if (!$response->successful()) {
            throw $this->falha('baixar boleto', $response);
        }
    }
}
