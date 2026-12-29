<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class NivelAcesso
{
    public function handle(Request $request, Closure $next, ...$niveis)
    {
        if (!auth()->check()) {
            return redirect('/login');
        }

        $nivelUsuario = strtolower(trim(auth()->user()->nivel));

        $niveisPermitidos = array_map(function ($nivel) {
            return strtolower(trim($nivel));
        }, $niveis);

        if (!in_array($nivelUsuario, $niveisPermitidos)) {
            abort(403, 'Acesso negado.');
        }

        return $next($request);
    }
}