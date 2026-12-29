<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        'webhook/whatsapp/*', // chamadas da Meta / Evolution (validadas por assinatura ou segredo)
        'webhook/asaas',      // chamadas do Asaas (validadas pelo cabeçalho asaas-access-token)
        'mk/evento',          // avisos do RB (validados pelo cabeçalho X-Token)
    ];
}
