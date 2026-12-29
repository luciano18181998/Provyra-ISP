<?php

namespace App\Http\Middleware;

use App\Support\Ajustes;
use Closure;
use Illuminate\Http\Request;

/** Fecha as telas de nota fiscal quando o provedor não emite nota (Configurações → Nota fiscal). */
class NotaFiscalLigada
{
    public function handle(Request $request, Closure $next)
    {
        if (!Ajustes::emiteNota()) {
            $msg = 'A nota fiscal está desligada. O administrador pode ligar em Configurações → Nota fiscal.';
            if ($request->expectsJson()) {
                return response()->json(['erro' => $msg], 403);
            }
            abort(403, $msg);
        }

        return $next($request);
    }
}
