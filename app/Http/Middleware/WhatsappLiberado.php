<?php

namespace App\Http\Middleware;

use App\Support\Permissao;
use Closure;
use Illuminate\Http\Request;

/** Bloqueia o WhatsApp para os cargos que o Administrador não liberou. */
class WhatsappLiberado
{
    public function handle(Request $request, Closure $next)
    {
        if (!Permissao::whatsapp($request->user())) {
            if ($request->expectsJson()) {
                return response()->json(['erro' => 'O WhatsApp não está liberado para o seu cargo.'], 403);
            }
            abort(403, 'O WhatsApp não está liberado para o seu cargo. Fale com o administrador.');
        }

        return $next($request);
    }
}
