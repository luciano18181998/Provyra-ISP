<?php

namespace App\Http\Controllers;

use App\Support\Lista;
use App\Models\BloqueioHistorico;
use App\Models\Cliente;
use App\Services\BloqueioService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Throwable;

class BloqueioController extends Controller
{
    public function index(BloqueioService $service)
    {
        $busca = Lista::busca();
        $clientes = Lista::filtrar(Cliente::with('pppoe')->orderBy('nome')->get(), $busca, fn ($c) => [$c->pppoe->usuario ?? '']);

        $bloqueados = $clientes->where('bloqueado', true);
        $emConfianca = $clientes->filter(fn ($c) => !$c->bloqueado && $service->emConfianca($c));
        $aBloquear = $clientes->filter(fn ($c) => !$c->bloqueado && !$service->emConfianca($c) && $service->inadimplente($c));

        $vencidas = [];
        foreach ($bloqueados->concat($emConfianca)->concat($aBloquear) as $c) {
            $p = $service->parcelasVencidas($c);
            $vencidas[$c->id] = ['qtd' => $p->count(), 'total' => $p->sum('valor')];
        }

        $historicoTodo = BloqueioHistorico::with('cliente')->latest()->limit(1000)->get();
        $historico = Lista::paginar(Lista::filtrar($historicoTodo, $busca, fn ($h) => [$h->cliente->nome ?? '', $h->cliente->cpf ?? '']), 15, 'pagina_historico');
        $config = $service->config();
        $limite = $service->limiteConfianca();
        $diasConfianca = $service->diasConfianca();

        return view('bloqueios.index', compact(
            'bloqueados', 'emConfianca', 'aBloquear', 'vencidas', 'historico', 'config', 'limite', 'diasConfianca', 'busca'
        ));
    }

    public function confianca($id, BloqueioService $service)
    {
        $cliente = Cliente::with('pppoe.mikrotik')->findOrFail($id);

        try {
            $service->desbloqueioConfianca($cliente, auth()->user()->name ?? 'Sistema');
        } catch (Throwable $e) {
            return back()->with('error', $cliente->nome . ': ' . $e->getMessage());
        }

        return back()->with('success', $cliente->nome . ' liberado em confiança até ' . $cliente->confianca_ate->timezone('America/Sao_Paulo')->format('d/m/Y H:i') . '.');
    }

    public function desbloquear(Request $request, $id, BloqueioService $service)
    {
        $request->validate(['dias' => 'required|integer|min:1|max:60']);
        $cliente = Cliente::with('pppoe.mikrotik')->findOrFail($id);

        try {
            $service->desbloqueioManual($cliente, (int) $request->dias, auth()->user()->name ?? 'Sistema');
        } catch (Throwable $e) {
            return back()->with('error', $cliente->nome . ': ' . $e->getMessage());
        }

        return back()->with('success', $cliente->nome . ' desbloqueado por ' . $request->dias . ' dia(s).');
    }

    public function verificarAgora()
    {
        Artisan::call('clientes:bloqueio', ['--executar' => true]);
        $saida = trim(Artisan::output());

        return back()->with('success', 'Verificação concluída. ' . ($saida ? preg_replace('/\s*\n\s*/', ' | ', $saida) : 'Nenhuma alteração.'));
    }
}
