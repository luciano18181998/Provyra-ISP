<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Ont;
use App\Models\Pppoe;
use App\Services\Tr069\OntService;
use Illuminate\Http\Request;
use Throwable;

class OntController extends Controller
{
    public function __construct(private OntService $service)
    {
    }

    public function index(Request $request)
    {
        $config = $this->service->config();
        $busca = trim((string) $request->query('busca', ''));
        $filtro = (string) $request->query('filtro', '');
        $limite = now()->subSeconds((int) ($config->intervalo_inform * 2.5));

        $q = Ont::with('cliente:id,nome');

        if ($busca !== '') {
            $like = '%' . addcslashes(mb_substr($busca, 0, 80), '%_\\') . '%';
            $q->where(fn ($w) => $w->where('serial', 'like', $like)->orWhere('pppoe_usuario', 'like', $like)
                ->orWhere('ip_wan', 'like', $like)->orWhere('modelo', 'like', $like)->orWhere('ssids', 'like', $like)
                ->orWhereHas('cliente', fn ($c) => $c->where('nome', 'like', $like)));
        }

        match ($filtro) {
            'online' => $q->where('ultimo_inform', '>=', $limite),
            'offline' => $q->where(fn ($w) => $w->whereNull('ultimo_inform')->orWhere('ultimo_inform', '<', $limite)),
            'sinal_ruim' => $q->where('sinal_rx', '<', -27),
            'sem_cliente' => $q->whereNull('cliente_id'),
            default => null,
        };

        $onts = $q->orderBy('sinal_rx')->paginate(30)->withQueryString();

        $resumo = [
            'total' => Ont::count(),
            'online' => Ont::where('ultimo_inform', '>=', $limite)->count(),
            'ruim' => Ont::where('sinal_rx', '<', -27)->count(),
            'sem_cliente' => Ont::whereNull('cliente_id')->count(),
        ];

        return view('onts.index', compact('onts', 'config', 'busca', 'filtro', 'resumo'));
    }

    public function show($id)
    {
        $ont = Ont::with(['cliente', 'acoes' => fn ($q) => $q->limit(30)])->findOrFail($id);
        $redes = [];
        $erro = null;

        try {
            $ont = $this->service->sincronizarUma($ont)->load(['cliente', 'acoes' => fn ($q) => $q->limit(30)]);
            $redes = OntService::redesWifi($this->service->documento($ont));
        } catch (Throwable $e) {
            $erro = 'Não consegui ler a ONT no GenieACS agora (mostrando os últimos dados salvos): ' . $e->getMessage();
        }

        $pppoeCliente = $ont->cliente_id ? Pppoe::where('cliente_id', $ont->cliente_id)->first() : null;
        $clientes = Cliente::with('pppoe:id,cliente_id,usuario')->orderBy('nome')->get(['id', 'nome', 'cpf']);

        return view('onts.show', compact('ont', 'redes', 'erro', 'pppoeCliente', 'clientes'));
    }

    private function acao(callable $fn)
    {
        try {
            return back()->with('success', $fn());
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    private function usuario(): ?string
    {
        return auth()->user()->name ?? null;
    }

    public function sincronizar()
    {
        return $this->acao(function () {
            $r = $this->service->sincronizar();

            return "{$r['total']} ONT(s) lidas do GenieACS, {$r['vinculadas']} ligadas a clientes.";
        });
    }

    public function reiniciar($id)
    {
        $ont = Ont::findOrFail($id);

        return $this->acao(fn () => 'Reiniciar: ' . $this->service->reiniciar($ont, $this->usuario()));
    }

    public function resetar(Request $request, $id)
    {
        $ont = Ont::findOrFail($id);

        if (strtoupper(trim((string) $request->confirmacao)) !== 'RESETAR') {
            return back()->with('error', 'Para restaurar o padrão de fábrica digite RESETAR.');
        }

        return $this->acao(fn () => 'Padrão de fábrica: ' . $this->service->resetar($ont, $this->usuario()));
    }

    public function atualizar($id)
    {
        $ont = Ont::findOrFail($id);

        return $this->acao(fn () => 'Leitura completa: ' . $this->service->atualizar($ont, $this->usuario()));
    }

    public function wifi(Request $request, $id)
    {
        $request->validate([
            'base' => 'required|string|max:120',
            'ssid' => 'nullable|string|min:1|max:32',
            'senha' => 'nullable|string|min:8|max:63',
        ], ['senha.min' => 'A senha do Wi-Fi precisa ter pelo menos 8 caracteres.']);

        $ont = Ont::findOrFail($id);

        return $this->acao(fn () => 'Wi-Fi: ' . $this->service->wifi($ont, $request->base, $request->ssid, $request->senha, $this->usuario()));
    }

    public function pppoe(Request $request, $id)
    {
        $ont = Ont::findOrFail($id);

        if ($request->boolean('do_cadastro')) {
            $p = $ont->cliente_id ? Pppoe::where('cliente_id', $ont->cliente_id)->first() : null;
            if (!$p || !$p->usuario) {
                return back()->with('error', 'O cliente desta ONT não tem PPPoE cadastrado.');
            }
            $user = $p->usuario;
            $senha = (string) $p->senha;
        } else {
            $request->validate(['usuario' => 'required|string|max:64', 'senha' => 'required|string|max:64']);
            $user = $request->usuario;
            $senha = $request->senha;
        }

        return $this->acao(fn () => 'PPPoE: ' . $this->service->pppoe($ont, $user, $senha, $this->usuario()));
    }

    public function vincular(Request $request, $id)
    {
        $request->validate(['cliente_id' => 'nullable|exists:clientes,id']);
        $ont = Ont::findOrFail($id);

        $ont->update(['cliente_id' => $request->cliente_id ?: null, 'vinculo_manual' => (bool) $request->cliente_id]);

        return back()->with('success', $request->cliente_id ? 'ONT ligada ao cliente.' : 'Ligação removida (volta a ligar automaticamente pelo PPPoE).');
    }
}
