<?php

/*
|--------------------------------------------------------------------------
| Integração de boletos com bancos (Sicoob, Itaú, Bradesco)
|--------------------------------------------------------------------------
|
| Todas as três APIs exigem certificado digital (mTLS) emitido pelo próprio
| banco / ICP-Brasil. Coloque os arquivos .pem em storage/app/certificados
| e informe os caminhos no .env.
|
| *_AMBIENTE = sandbox | producao
|
*/

return [

    'asaas' => [
        'ativo' => env('ASAAS_ATIVO', true),
        'ambiente' => 'producao',
        'ambiente_definido' => false, // vira true quando o Administrador salva na tela
        'api_key' => env('ASAAS_API_KEY'),
        'url_env' => env('ASAAS_URL'),
        'urls' => [
            'producao' => 'https://api.asaas.com/v3',
            'sandbox' => 'https://api-sandbox.asaas.com/v3',
        ],
    ],

    'sicoob' => [
        'ativo' => env('SICOOB_ATIVO', false),
        'ambiente' => env('SICOOB_AMBIENTE', 'sandbox'),
        'client_id' => env('SICOOB_CLIENT_ID'),
        // Token fixo fornecido pelo portal developers.sicoob.com.br (somente sandbox)
        'sandbox_token' => env('SICOOB_SANDBOX_TOKEN'),
        'numero_cliente' => env('SICOOB_NUMERO_CLIENTE'),         // código do beneficiário
        'numero_conta_corrente' => env('SICOOB_CONTA_CORRENTE'),
        'codigo_modalidade' => env('SICOOB_CODIGO_MODALIDADE', 1), // 1 = simples com registro
        'certificado' => env('SICOOB_CERT_PATH'),                  // .pem
        'chave' => env('SICOOB_KEY_PATH'),                         // .key/.pem
        'senha_certificado' => env('SICOOB_CERT_SENHA'),
        'urls' => [
            'producao' => [
                'token' => 'https://auth.sicoob.com.br/auth/realms/cooperado/protocol/openid-connect/token',
                'api' => 'https://api.sicoob.com.br/cobranca-bancaria/v3',
            ],
            'sandbox' => [
                'token' => null,
                'api' => 'https://sandbox.sicoob.com.br/sicoob/sandbox/cobranca-bancaria/v3',
            ],
        ],
    ],

    'itau' => [
        'ativo' => env('ITAU_ATIVO', false),
        'ambiente' => env('ITAU_AMBIENTE', 'sandbox'),
        'client_id' => env('ITAU_CLIENT_ID'),
        'client_secret' => env('ITAU_CLIENT_SECRET'),
        'id_beneficiario' => env('ITAU_ID_BENEFICIARIO'), // agência(4) + conta(7) + dac(1)
        'carteira' => env('ITAU_CARTEIRA', '109'),
        'certificado' => env('ITAU_CERT_PATH'),
        'chave' => env('ITAU_KEY_PATH'),
        'senha_certificado' => env('ITAU_CERT_SENHA'),
        'urls' => [
            'producao' => [
                'token' => 'https://sts.itau.com.br/api/oauth/token',
                'registro' => 'https://api.itau.com.br/cash_management/v2',
                'consulta' => 'https://secure.api.cloud.itau.com.br/boletoscash/v2',
            ],
            'sandbox' => [
                'token' => 'https://sandbox.devportal.itau.com.br/api/oauth/jwt',
                'registro' => 'https://sandbox.devportal.itau.com.br/itau-ep9-gtw-cash-management-ext-v2/v2',
                'consulta' => 'https://sandbox.devportal.itau.com.br/itau-ep9-gtw-cash-management-ext-v2/v2',
            ],
        ],
    ],

    'bradesco' => [
        'ativo' => env('BRADESCO_ATIVO', false),
        'ambiente' => env('BRADESCO_AMBIENTE', 'sandbox'),
        'client_id' => env('BRADESCO_CLIENT_ID'),
        'client_secret' => env('BRADESCO_CLIENT_SECRET'),
        'cnpj_beneficiario' => env('BRADESCO_CNPJ'),      // CNPJ completo, só números
        'carteira' => env('BRADESCO_CARTEIRA', '09'),     // idProduto
        'agencia' => env('BRADESCO_AGENCIA'),             // sem dígito
        'conta' => env('BRADESCO_CONTA'),                 // sem dígito
        'certificado' => env('BRADESCO_CERT_PATH'),
        'chave' => env('BRADESCO_KEY_PATH'),
        'senha_certificado' => env('BRADESCO_CERT_SENHA'),
        'urls' => [
            'producao' => [
                'token' => 'https://openapi.bradesco.com.br/auth/server-mtls/v2/token',
                'api' => 'https://openapi.bradesco.com.br',
            ],
            'sandbox' => [
                'token' => 'https://openapisandbox.prebanco.com.br/auth/server-mtls/v2/token',
                'api' => 'https://openapisandbox.prebanco.com.br',
            ],
        ],
    ],

    // Usados em todos os bancos
    'multa_percentual' => env('BOLETO_MULTA_PERCENTUAL', 2),
    'juros_mes_percentual' => env('BOLETO_JUROS_MES_PERCENTUAL', 1),
    'cidade_padrao' => env('BOLETO_CIDADE_PADRAO', ''),
    'uf_padrao' => env('BOLETO_UF_PADRAO', ''),
];
