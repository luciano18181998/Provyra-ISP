<?php

namespace App\Http\Controllers;

use App\Models\CgnatRegra;
use App\Models\Cliente;
use App\Models\Conexao;
use App\Models\ConexaoBusca;
use App\Models\Mikrotik;
use App\Models\NatExcecao;
use App\Services\ConexaoService;
use App\Services\NatService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use RuntimeException;

class ConexaoController extends Controller
{
    public function __construct(private ConexaoService $service)
    {
    }

    /** Histórico de conexões, com filtros. */
    public function index(Request $request)
    {
        $tz = ConexaoService::TZ;
        $busca = trim((string) $request->query('busca', ''));
        $de = $request->query('de');
        $ate = $request->query('ate');

        $q = Conexao::with('cliente')->orderByDesc('inicio');
        if ($busca !== '') {
            $clientes = Cliente::where('nome', 'like', "%{$busca}%")->orWhere('cpf', 'like', "%{$busca}%")->pluck('id');
            $q->where(fn ($x) => $x->where('login', 'like', "%{$busca}%")->orWhere('ipv4', $busca)->orWhere('mac', 'like', "%{$busca}%")
                ->orWhere('ipv6_prefixo', 'like', "%{$busca}%")->orWhereIn('cliente_id', $clientes));
        }
        if ($de) {
            $q->where(fn ($x) => $x->whereNull('fim')->orWhere('fim', '>=', Carbon::parse($de, $tz)->startOfDay()->utc()));
        }
        if ($ate) {
            $q->where('inicio', '<=', Carbon::parse($ate, $tz)->endOfDay()->utc());
        }

        $conexoes = $q->paginate(50)->withQueryString();
        $online = Conexao::whereNull('fim')->count();
        $mikrotiks = Mikrotik::orderBy('nome')->get();

        return view('conexoes.index', compact('conexoes', 'busca', 'de', 'ate', 'online', 'mikrotiks'));
    }

    /** "Quem era?" — IP (+ porta) + data/hora. */
    public function quemEra(Request $request)
    {
        $resultado = null;
        $erro = null;

        if ($request->isMethod('post')) {
            $dados = $request->validate([
                'ip' => 'required|string|max:60',
                'porta' => 'nullable|integer|min:1|max:65535',
                'quando' => 'required|date',
                'tolerancia' => 'nullable|integer|min:0|max:120',
            ]);

            try {
                $resultado = $this->service->quemEra($dados['ip'], isset($dados['porta']) ? (int) $dados['porta'] : null, $dados['quando'], (int) ($dados['tolerancia'] ?? 0));
                $resumo = $resultado['conexoes']->isEmpty() ? 'nenhuma conexão'
                    : $resultado['conexoes']->map(fn ($c) => $c->login . ' (cliente #' . ($c->cliente_id ?? '-') . ')')->implode(', ');
            } catch (RuntimeException $e) {
                $erro = $e->getMessage();
                $resumo = 'erro: ' . $erro;
            }

            ConexaoService::registrarBusca($request->user(), $request->ip(), $dados, ($resultado['privado'] ?? null ? 'privado ' . $resultado['privado'] . ' -> ' : '') . $resumo);
        }

        $buscas = ConexaoBusca::orderByDesc('id')->limit(15)->get();

        return view('conexoes.quem_era', compact('resultado', 'erro', 'buscas'));
    }

    /** Gráfico de consumo por cliente/login. */
    public function consumo(Request $request)
    {
        $login = trim((string) $request->query('login', '')) ?: null;
        $clienteId = $request->query('cliente_id') ? (int) $request->query('cliente_id') : null;
        $modo = $request->query('modo') === 'hora' ? 'hora' : 'dia';
        $dia = $request->query('dia') ?: now(ConexaoService::TZ)->toDateString();

        $barras = $this->service->consumo($login, $clienteId, $modo, $dia);
        $logins = Conexao::select('login')->distinct()->orderBy('login')->pluck('login');
        $clientes = Cliente::orderBy('nome')->get(['id', 'nome']);

        return view('conexoes.consumo', compact('barras', 'login', 'clienteId', 'modo', 'dia', 'logins', 'clientes'));
    }

    /** Scripts do RB e tabela de CGNAT. */
    public function configuracao(Request $request)
    {
        $mikrotiks = Mikrotik::orderBy('nome')->get();
        $mk = $mikrotiks->firstWhere('id', (int) $request->query('mk')) ?? $mikrotiks->first();
        $token = $mk ? ConexaoService::tokenDe($mk) : null;
        $regras = CgnatRegra::vigente()->orderBy('ip_publico')->orderBy('porta_inicio')->get();
        $excecoes = NatExcecao::vigente()->with('cliente')->orderBy('tipo')->orderBy('ip_publico')->get();
        $encerradas = CgnatRegra::whereNotNull('vigente_ate')->orderByDesc('vigente_ate')->limit(30)->get();
        $excEncerradas = NatExcecao::whereNotNull('vigente_ate')->orderByDesc('vigente_ate')->limit(30)->get();
        $editarRegra = $request->query('editar_regra') ? CgnatRegra::vigente()->find($request->query('editar_regra')) : null;
        $url = route('mk.evento');
        $urlNat = route('mk.nat');
        $logins = \App\Models\Pppoe::orderBy('usuario')->pluck('usuario');
        $nat = app(NatService::class);

        return view('conexoes.configuracao', compact('mikrotiks', 'mk', 'token', 'regras', 'excecoes', 'encerradas', 'excEncerradas', 'editarRegra', 'url', 'urlNat', 'logins', 'nat'));
    }

    // ------------------------------------------------------------ NAT (CGNAT, IP fixo, portas)

    public function salvarRegra(Request $request, NatService $nat)
    {
        $antiga = $request->input('id') ? CgnatRegra::vigente()->findOrFail($request->input('id')) : null;

        try {
            $r = $nat->salvarRegra($request->all(), $antiga, $this->usuario());
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('conexoes.configuracao', ['secao' => 'nat'])->with('success', ($antiga ? 'Regra alterada' : 'Regra criada') . ": {$r->ip_publico} ({$r->quantidade} IPs, {$r->portas_por_ip} portas cada). Gere o script e aplique no RB.");
    }

    public function encerrarRegra(Request $request, NatService $nat, $id)
    {
        $nat->encerrarRegra(CgnatRegra::vigente()->findOrFail($id), $this->usuario());

        return redirect()->route('conexoes.configuracao', ['secao' => 'nat'])->with('success', 'Regra encerrada (continua no histórico para o "Quem era?"). Gere o script e aplique no RB.');
    }

    public function salvarExcecao(Request $request, NatService $nat)
    {
        $antiga = $request->input('id') ? NatExcecao::vigente()->findOrFail($request->input('id')) : null;

        try {
            $e = $nat->salvarExcecao($request->all(), $antiga, $this->usuario());
        } catch (RuntimeException $ex) {
            return back()->withInput()->with('error', $ex->getMessage());
        }

        return redirect()->route('conexoes.configuracao', ['secao' => 'nat'])->with('success', 'Salvo: ' . $nat->rotulo($e) . '. Gere o script e aplique no RB.');
    }

    public function encerrarExcecao(Request $request, NatService $nat, $id)
    {
        $nat->encerrarExcecao(NatExcecao::vigente()->findOrFail($id), $this->usuario());

        return redirect()->route('conexoes.configuracao', ['secao' => 'nat'])->with('success', 'Encerrado (continua no histórico). Gere o script e aplique no RB.');
    }

    public function natScript(NatService $nat)
    {
        return response($nat->script(), 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="provyra-nat.rsc"',
        ]);
    }

    private function usuario(): ?string
    {
        $u = auth()->user();

        return $u ? ($u->name ?? $u->nome ?? ('#' . $u->id)) : null;
    }

    public function gerarToken(Request $request, $id)
    {
        $mk = Mikrotik::findOrFail($id);
        ConexaoService::gerarToken($mk);

        return redirect()->route('conexoes.configuracao', ['mk' => $mk->id])
            ->with('success', 'Token novo gerado para ' . $mk->nome . '. Atualize os 3 scripts no RB (o token antigo parou de funcionar).');
    }
}
