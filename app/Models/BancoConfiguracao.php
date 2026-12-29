<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Credenciais das APIs bancárias, editadas pelo Administrador na tela
 * Bancos / APIs. O campo "credenciais" é criptografado com a APP_KEY.
 * Os valores daqui têm prioridade sobre o .env / config/bancos.php.
 */
class BancoConfiguracao extends Model
{
    protected $table = 'banco_configuracoes';

    protected $fillable = ['banco', 'ativo', 'ambiente', 'credenciais', 'atualizado_por'];

    protected $casts = [
        'ativo' => 'boolean',
        'credenciais' => 'encrypted:array',
    ];

    /**
     * Campos editáveis por banco: chave => [rótulo, secreto?, ajuda]
     */
    public const CAMPOS = [
        'asaas' => [
            'api_key' => ['Chave de API (access_token)', true, 'Asaas → Integrações → Chave de API. Em branco mantém a atual (ou a do .env).'],
            'webhook_token' => ['Token de autenticação do webhook', true, 'O mesmo "Token de autenticação" cadastrado no webhook do Asaas. Use o botão Gerar token. Em branco mantém o atual.'],
        ],
        'sicoob' => [
            'client_id' => ['Client ID', false, 'Portal developers.sicoob.com.br → Minhas aplicações'],
            'sandbox_token' => ['Token do Sandbox', true, 'Somente para testes (ambiente sandbox)'],
            'numero_cliente' => ['Número do Cliente (beneficiário)', false, 'Código do cooperado/beneficiário'],
            'numero_conta_corrente' => ['Conta Corrente', false, 'Somente números'],
            'codigo_modalidade' => ['Código da Modalidade', false, '1 = Simples com registro'],
        ],
        'itau' => [
            'client_id' => ['Client ID', false, 'devportal.itau.com.br'],
            'client_secret' => ['Client Secret', true, ''],
            'id_beneficiario' => ['ID do Beneficiário', false, 'Agência (4) + Conta (7) + DAC (1)'],
            'carteira' => ['Carteira', false, 'Normalmente 109'],
        ],
        'bradesco' => [
            'client_id' => ['Client ID', false, 'developers.bradesco.com.br'],
            'client_secret' => ['Client Secret', true, ''],
            'cnpj_beneficiario' => ['CNPJ do Beneficiário', false, 'Somente números'],
            'carteira' => ['Carteira', false, 'Normalmente 09'],
            'agencia' => ['Agência', false, 'Sem dígito'],
            'conta' => ['Conta', false, 'Sem dígito'],
        ],
        'geral' => [
            'multa_percentual' => ['Multa após vencimento (%)', false, 'Cobrada uma vez, no dia seguinte ao vencimento. Máximo 2% (Código de Defesa do Consumidor). 0 = sem multa'],
            'juros_mes_percentual' => ['Juros ao mês (%)', false, 'Cobrado por dia de atraso, proporcional (1% ao mês ≈ 0,033% ao dia). 0 = sem juros'],
            'dias_limite_pagamento' => ['Aceitar pagamento até quantos dias após o vencimento', false, 'Depois disso o banco recusa o boleto (Sicoob/Itaú). Padrão: 59'],
            'cidade_padrao' => ['Cidade padrão do pagador', false, 'Usada porque o cadastro do cliente não tem cidade'],
            'uf_padrao' => ['UF padrão do pagador', false, 'Ex: SP'],
        ],
    ];

    private static bool $aplicado = false;

    public static function para(string $banco): self
    {
        $padrao = ['ativo' => false, 'ambiente' => 'sandbox', 'credenciais' => []];

        if ($banco === 'asaas') {
            // Asaas já funcionava pelo .env: começa ativo e no ambiente que o .env usa
            $padrao['ativo'] = (bool) config('bancos.asaas.ativo', true);
            $padrao['ambiente'] = str_contains((string) config('bancos.asaas.url_env'), 'sandbox') ? 'sandbox' : 'producao';
        }

        return self::firstOrNew(['banco' => $banco], $padrao);
    }

    /** Sobrescreve config('bancos.*') com o que foi salvo pelo Administrador. */
    public static function aplicarNoConfig(bool $forcar = false): void
    {
        if (self::$aplicado && !$forcar) {
            return;
        }

        self::$aplicado = true;

        try {
            if (!Schema::hasTable('banco_configuracoes')) {
                return;
            }

            foreach (self::all() as $conf) {
                $cred = array_filter($conf->credenciais ?? [], fn ($v) => $v !== null && $v !== '');

                if ($conf->banco === 'geral') {
                    foreach ($cred as $k => $v) {
                        config(['bancos.' . $k => $v]);
                    }

                    continue;
                }

                config([
                    'bancos.' . $conf->banco . '.ativo' => $conf->ativo,
                    'bancos.' . $conf->banco . '.ambiente' => $conf->ambiente,
                    'bancos.' . $conf->banco . '.ambiente_definido' => true,
                ]);

                foreach ($cred as $k => $v) {
                    config(['bancos.' . $conf->banco . '.' . $k => $v]);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
