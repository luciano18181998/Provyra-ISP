<?php

namespace App\Http\Controllers;

use App\Support\Lista;
use App\Models\Cliente;
use App\Models\Configuracao;
use App\Services\CobrancaMensalService;
use Illuminate\Http\Request;

class CobrancaMensalController extends Controller
{
    public function __construct(private CobrancaMensalService $service)
    {
    }

    public function index(Request $request)
    {
        $competencia = CobrancaMensalService::normalizarCompetencia($request->query('competencia'));

        $linhas = $this->service->clientesOnline()->map(fn (Cliente $c) => [
            'cliente' => $c,
            'meio' => $this->service->meio($c),
            'valor' => $this->service->valor($c),
            'cobranca' => $this->service->cobrancaDoMes($c, $competencia),
            'pendencias' => $this->service->pendencias($c, $competencia),
        ]);

        $resumo = [
            'clientes' => $linhas->count(),
            'geradas' => $linhas->filter(fn ($l) => $l['cobranca'] && $l['cobranca']->status !== 'ERROR')->count(),
            'pagas' => $linhas->filter(fn ($l) => $l['cobranca'] && $l['cobranca']->status === 'RECEIVED')->count(),
            'recebido' => $linhas->filter(fn ($l) => $l['cobranca'] && $l['cobranca']->status === 'RECEIVED')
                ->sum(fn ($l) => (float) ($l['cobranca']->valor_pago ?: $l['cobranca']->valor)),
            'previsto' => $linhas->sum('valor'),
        ];

        // Resumo vale para todos; a tabela mostra a busca, 15 por página
        $busca = Lista::busca();
        $situacao = (string) $request->query('situacao', '');
        $total = $linhas->count();
        $linhas = Lista::paginar($linhas->filter(function ($l) use ($busca, $situacao) {
            if (!Lista::clienteBate($l['cliente'], $busca)) {
                return false;
            }
            $cob = $l['cobranca'];

            return match ($situacao) {
                'sem' => !$cob || $cob->status === 'ERROR',
                'gerada' => $cob && !in_array($cob->status, ['ERROR', 'RECEIVED', 'RECEIVED_IN_CASH', 'CONFIRMED'], true),
                'paga' => $cob && in_array($cob->status, ['RECEIVED', 'RECEIVED_IN_CASH', 'CONFIRMED'], true),
                default => true,
            };
        })->values());

        $automatica = (bool) (Configuracao::first()->cobranca_mensal_automatica ?? false);
        $mesInput = substr($competencia, 0, 4) . '-' . substr($competencia, 4, 2);

        return view('cobrancas_mensais.index', compact('linhas', 'resumo', 'competencia', 'mesInput', 'automatica', 'busca', 'situacao', 'total'));
    }

    public function gerar(Request $request, $id)
    {
        $competencia = CobrancaMensalService::normalizarCompetencia($request->input('competencia'));
        $cliente = Cliente::where('forma_pagamento', CobrancaMensalService::FORMA)->findOrFail($id);
        $r = $this->service->gerar($cliente, $competencia);

        return back()->with($r['status'] === 'erro' ? 'error' : 'success', $cliente->nome . ': ' . $r['mensagem']);
    }

    public function gerarTodas(Request $request)
    {
        $competencia = CobrancaMensalService::normalizarCompetencia($request->input('competencia'));
        $r = $this->service->gerarTodos($competencia);

        $msg = "{$r['gerada']} cobrança(s) gerada(s), {$r['existente']} já existiam, {$r['erro']} com erro.";

        return back()
            ->with($r['erro'] ? 'error' : 'success', $msg . ($r['erros'] ? ' ' . implode(' | ', array_slice($r['erros'], 0, 5)) : ''));
    }

    public function automatica(Request $request)
    {
        abort_unless((auth()->user()->nivel ?? '') === 'Administrador', 403);

        $config = Configuracao::first();
        abort_unless($config, 404);

        $config->cobranca_mensal_automatica = $request->boolean('ligar');
        $config->save();

        return back()->with('success', 'Geração automática no dia 1º ' . ($config->cobranca_mensal_automatica ? 'LIGADA.' : 'desligada.'));
    }
}
