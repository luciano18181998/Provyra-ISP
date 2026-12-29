<?php

namespace App\Http\Controllers;

use App\Services\ConexaoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** Avisos do RB (conectou / desconectou / IPv6 / lista de 5 min). Autenticado pelo cabeçalho X-Token. */
class MkEventoController extends Controller
{
    /** O RB baixa o script de NAT (com o mesmo token) e roda /import. */
    public function nat(Request $request, ConexaoService $service, \App\Services\NatService $nat)
    {
        if (!$service->mikrotikPorToken($request->header('X-Token'))) {
            return response('# token invalido', 401)->header('Content-Type', 'text/plain');
        }

        return response($nat->script(), 200)->header('Content-Type', 'text/plain; charset=utf-8');
    }

    public function receber(Request $request, ConexaoService $service)
    {
        $mk = $service->mikrotikPorToken($request->header('X-Token'));
        if (!$mk) {
            return response('token invalido', 401)->header('Content-Type', 'text/plain');
        }

        $corpo = (string) $request->getContent();
        if (strlen($corpo) > 2_000_000) {
            return response('corpo grande demais', 413)->header('Content-Type', 'text/plain');
        }

        [$dados, $lista] = ConexaoService::lerCorpo($corpo);
        $acao = strtolower((string) ($request->query('acao') ?? ($dados['acao'] ?? '')));

        try {
            return response('ok: ' . $service->receber($mk, $acao, $dados, $lista), 200)->header('Content-Type', 'text/plain');
        } catch (RuntimeException $e) {
            return response('erro: ' . $e->getMessage(), 422)->header('Content-Type', 'text/plain');
        } catch (Throwable $e) {
            Log::error('Aviso do RB falhou', ['mikrotik' => $mk->id, 'acao' => $acao, 'erro' => $e->getMessage()]);

            return response('erro interno', 500)->header('Content-Type', 'text/plain');
        }
    }
}
