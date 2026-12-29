<?php

namespace App\Http\Controllers;

use App\Models\AsaasCarne;
use App\Models\Cliente;
use App\Models\NotaAutomatica;
use App\Services\CobrancaMensalService;
use App\Services\MensalidadeDinheiroService;
use App\Support\Lista;
use Illuminate\Http\Request;
use Throwable;

class MensalidadeDinheiroController extends Controller
{
    public function __construct(private MensalidadeDinheiroService $service, private CobrancaMensalService $mensal)
    {
    }

    public function index(Request $request)
    {
        $competencia = CobrancaMensalService::normalizarCompetencia($request->query('competencia'));

        $linhas = $this->service->clientes()->map(function (Cliente $c) use ($competencia) {
            $p = $this->service->doMes($c, $competencia);

            return [
                'cliente' => $c,
                'valor' => $this->mensal->valor($c),
                'parcela' => $p,
                'impedimento' => $p ? null : $this->service->impedimento($c, $competencia),
                'nota' => $p && $p->status === 'RECEIVED' && class_exists(NotaAutomatica::class)
                    ? NotaAutomatica::where('origem_tipo', 'asaas')->where('origem_id', $p->id)->value('status') : null,
            ];
        });

        $pagas = $linhas->filter(fn ($l) => $l['parcela'] && $l['parcela']->status === 'RECEIVED');
        $resumo = [
            'clientes' => $linhas->count(),
            'aguardando' => $linhas->filter(fn ($l) => $l['parcela'] && $l['parcela']->status !== 'RECEIVED')->count(),
            'pagas' => $pagas->count(),
            'recebido' => $pagas->sum(fn ($l) => (float) ($l['parcela']->valor_pago ?: $l['parcela']->valor)),
            'previsto' => $linhas->sum('valor'),
            'sem' => $linhas->filter(fn ($l) => !$l['parcela'])->count(),
        ];

        $busca = Lista::busca();
        $situacao = (string) $request->query('situacao', '');
        $total = $linhas->count();
        $linhas = Lista::paginar($linhas->filter(function ($l) use ($busca, $situacao) {
            if (!Lista::clienteBate($l['cliente'], $busca)) {
                return false;
            }
            $p = $l['parcela'];

            return match ($situacao) {
                'aguardando' => $p && $p->status !== 'RECEIVED',
                'paga' => $p && $p->status === 'RECEIVED',
                'sem' => !$p,
                default => true,
            };
        })->values());

        $mesInput = substr($competencia, 0, 4) . '-' . substr($competencia, 4, 2);
        $bloquear = MensalidadeDinheiroService::bloquear();

        return view('mensalidades_dinheiro.index', compact('linhas', 'resumo', 'competencia', 'mesInput', 'busca', 'situacao', 'total', 'bloquear'));
    }

    public function gerarTodas(Request $request)
    {
        $comp = CobrancaMensalService::normalizarCompetencia($request->input('competencia'));
        [$g, $p] = $this->service->gerarTodos($comp);

        return back()->with('success', "{$g} mensalidade(s) criada(s)." . ($p ? " {$p} cliente(s) sem dia de vencimento ou valor do plano: complete o cadastro." : ''));
    }

    public function gerar(Request $request, $id)
    {
        $c = Cliente::where('forma_pagamento', MensalidadeDinheiroService::FORMA)->findOrFail($id);
        $comp = CobrancaMensalService::normalizarCompetencia($request->input('competencia'));

        return $this->service->gerar($c, $comp)
            ? back()->with('success', 'Mensalidade criada para ' . $c->nome . '.')
            : back()->with('error', 'Não deu para criar: ' . ($this->service->impedimento($c, $comp) ?? 'verifique o cadastro') . '.');
    }

    public function receber(Request $request, $id)
    {
        // Aceita "99,90" e "1.234,56"
        if ($request->filled('valor')) {
            $v = trim((string) $request->valor);
            $request->merge(['valor' => str_contains($v, ',') ? str_replace(',', '.', str_replace('.', '', $v)) : $v]);
        }
        $request->validate(['valor' => 'nullable|numeric|min:0.01|max:100000'], ['valor.numeric' => 'Valor recebido inválido.']);
        $p = AsaasCarne::whereNull('asaas_payment_id')->whereNotNull('competencia_mensal')->findOrFail($id);

        try {
            $msg = $this->service->receber($p, auth()->id(), auth()->user()->name ?? 'Sistema', $request->filled('valor') ? (float) $request->valor : null);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pagamento em dinheiro confirmado: ' . optional($p->cliente)->nome . '. A nota fiscal vai para a fila de emissão.' . ($msg ? ' ' . $msg : ''));
    }

    public function excluir($id)
    {
        $p = AsaasCarne::whereNull('asaas_payment_id')->whereNotNull('competencia_mensal')->findOrFail($id);
        if ($p->status === 'RECEIVED') {
            return back()->with('error', 'Mensalidade já paga não pode ser excluída.');
        }
        $p->delete();

        return back()->with('success', 'Mensalidade excluída (ex.: cliente não vai pagar este mês).');
    }
}
