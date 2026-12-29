<?php

namespace App\Http\Controllers;

use App\Support\Lista;
use Illuminate\Http\Request;

use App\Models\Pppoe;
use App\Models\Cliente;
use App\Models\Mikrotik;
use App\Models\RBPlano;
use App\Models\Vlan;
use App\Models\Cto;
use App\Models\Configuracao;
use App\Services\PppoeRbService;

use RouterOS\Client;
use RouterOS\Query;

class PppoeController extends Controller
{
    public function index()
    {
        $busca = Lista::busca();
        $todos = Pppoe::with(['cliente', 'mikrotik', 'rbplano', 'vlan', 'cto'])->orderBy('usuario')->get();
        $total = $todos->count();
        $pppoes = Lista::paginar(Lista::filtrar($todos, $busca, fn ($x) => [$x->cliente->nome ?? '', $x->cliente->cpf ?? '', $x->cliente->telefone ?? '', $x->mikrotik->nome ?? '', $x->rbplano->nome ?? '', $x->vlan->nome ?? '', $x->cto->nome ?? '']));

        return view('pppoes.index', compact('pppoes', 'busca', 'total'));
    }

    public function create(Request $request)
    {
        // Por padrão só quem ainda não tem PPPoE; "todos" serve para o segundo ponto do mesmo cliente
        $todos = $request->boolean('todos');
        $escolhido = old('cliente_id');

        return view('pppoes.create', [
            'todos' => $todos,
            'clientes' => Cliente::select('id', 'nome', 'cpf')->withCount('pppoe')
                ->when(!$todos, fn ($q) => $q->where(fn ($w) => $w->doesntHave('pppoe')->when($escolhido, fn ($e) => $e->orWhere('id', $escolhido))))
                ->orderBy('nome')->get(),
            'mikrotiks' => Mikrotik::all(),
            'rbplanos' => RBPlano::all(),
            'vlans' => Vlan::all(),
            'ctos' => Cto::all(),
            'ocupadas' => $this->portasOcupadas(),
        ]);
    }

    /** [cto_id => [portas já usadas]], sem contar o PPPoE $ignorar (o que está sendo editado). */
    private function portasOcupadas(?int $ignorar = null): array
    {
        return Pppoe::whereNotNull('cto_id')->whereNotNull('porta_cto')
            ->when($ignorar, fn ($q) => $q->where('id', '!=', $ignorar))
            ->get(['cto_id', 'porta_cto'])
            ->groupBy('cto_id')
            ->map(fn ($l) => $l->pluck('porta_cto')->map(fn ($p) => (int) $p)->unique()->values()->all())
            ->all();
    }

    private function portaOcupada(Request $request, ?int $ignorar = null): bool
    {
        return $request->filled('cto_id') && $request->filled('porta_cto')
            && in_array((int) $request->porta_cto, $this->portasOcupadas($ignorar)[(int) $request->cto_id] ?? [], true);
    }

    /** O mesmo login em dois cadastros faria um mexer no outro dentro da RB. */
    private function loginRepetido(Request $request, ?int $ignorar = null): ?string
    {
        $outro = Pppoe::with('cliente')->where('usuario', $request->usuario)->where('mikrotik_id', $request->mikrotik_id)
            ->when($ignorar, fn ($q) => $q->where('id', '!=', $ignorar))->first();

        return $outro ? 'O login ' . $request->usuario . ' já está cadastrado no site para ' . ($outro->cliente->nome ?? 'outro cliente') . '.' : null;
    }

    private function gravarNaRb(Request $request, string $loginAtual): array
    {
        $plano = RBPlano::findOrFail($request->rb_plano_id);
        $cliente = Cliente::find($request->cliente_id);

        $r = app(PppoeRbService::class)->gravar(
            Mikrotik::findOrFail($request->mikrotik_id),
            $loginAtual,
            (string) $request->usuario,
            (string) $request->senha,
            (string) $plano->nome,
            $cliente?->bloqueado ? (Configuracao::first()->plano_bloqueio ?? null) : null,
            $request->boolean('reconectar')
        );
        if ($r['bloqueado']) {
            $cliente->update(['perfil_anterior' => $plano->nome]); // ao desbloquear, já volta no plano novo
        }

        return $r;
    }

    private function avisoRb(array $r, Request $request): string
    {
        $plano = RBPlano::find($request->rb_plano_id)->nome ?? '';
        $aviso = $r['desativado'] ? ' Atenção: este login está desativado na RB.' : '';
        if ($r['bloqueado']) {
            return $aviso . ' O cliente está bloqueado: o plano novo entra quando ele for desbloqueado.';
        }
        if ($r['reconectado']) {
            return $aviso . ' A conexão foi derrubada para entrar com os dados novos.';
        }

        return $aviso . (!$r['criado'] && $r['perfil_antes'] !== $plano ? ' O plano novo vale quando o cliente reconectar.' : '');
    }

    public function store(Request $request)
    {
        if ($this->portaOcupada($request)) {
            return back()->withInput()->with(
                'error',
                'Esta porta da CTO já está ocupada. Escolha outra.'
            );
        }

        if ($erro = $this->loginRepetido($request)) {
            return back()->withInput()->with('error', $erro);
        }

        try {
            $r = $this->gravarNaRb($request, (string) $request->usuario);
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'PPPoE não foi salvo. Erro MikroTik: ' . $e->getMessage());
        }

        Pppoe::create([
            'cliente_id' => $request->cliente_id,
            'usuario' => $request->usuario,
            'senha' => $request->senha,
            'mikrotik_id' => $request->mikrotik_id,
            'rb_plano_id' => $request->rb_plano_id,
            'vlan_id' => $request->vlan_id,
            'cto_id' => $request->cto_id,
            'porta_cto' => $request->porta_cto,
            'status' => 'Offline'
        ]);

        return redirect()
            ->route('pppoes.index')
            ->with(
                'success',
                ($r['criado'] ? 'PPPoE criado no site e na RB.' : 'Este login já existia na RB: senha e plano foram atualizados lá, e ele foi salvo no site.') . $this->avisoRb($r, $request)
            );
    }

    public function edit($id)
    {
        $pppoe = Pppoe::findOrFail($id);

        return view('pppoes.edit', [
            'pppoe' => $pppoe,
            'clientes' => Cliente::all(),
            'mikrotiks' => Mikrotik::all(),
            'rbplanos' => RBPlano::all(),
            'vlans' => Vlan::all(),
            'ctos' => Cto::all(),
            'ocupadas' => $this->portasOcupadas($pppoe->id),
        ]);
    }

    /** Liga/desliga a troca de Wi-Fi pelo cliente na Área do Cliente. */
    public function portalWifi(Request $request, $id)
    {
        $pppoe = Pppoe::findOrFail($id);
        $pppoe->portal_wifi = $request->boolean('liberar');
        $pppoe->save();

        return back()->with('success', $pppoe->portal_wifi
            ? 'Cliente liberado para trocar nome e senha do Wi-Fi na Área do Cliente.'
            : 'Troca de Wi-Fi pela Área do Cliente bloqueada.');
    }

    public function update(Request $request, $id)
    {
    $pppoe = Pppoe::findOrFail($id);

    if ($this->portaOcupada($request, $pppoe->id)) {
        return back()->withInput()->with('error', 'Esta porta da CTO já está ocupada. Escolha outra.');
    }

    if ($erro = $this->loginRepetido($request, $pppoe->id)) {
        return back()->withInput()->with('error', $erro);
    }

    try {
        $r = $this->gravarNaRb($request, (string) $pppoe->usuario);
    } catch (\Exception $e) {
        return back()->withInput()->with('error', 'Nada foi alterado. Erro MikroTik: ' . $e->getMessage());
    }

    $pppoe->update([
        'cliente_id' => $request->cliente_id,
        'usuario' => $request->usuario,
        'senha' => $request->senha,
        'mikrotik_id' => $request->mikrotik_id,
        'rb_plano_id' => $request->rb_plano_id,
        'vlan_id' => $request->vlan_id,
        'cto_id' => $request->cto_id,
        'porta_cto' => $request->porta_cto
    ]);

    return redirect()
        ->route('pppoes.index')
        ->with(
            'success',
            ($r['criado'] ? 'PPPoE não estava na RB: foi criado lá e atualizado no site.' : 'PPPoE atualizado na RB e no site.') . $this->avisoRb($r, $request)
        );


    }


    public function destroy($id)
    {
    $pppoe = Pppoe::findOrFail($id);

    try {

        $mikrotik = Mikrotik::findOrFail(
            $pppoe->mikrotik_id
        );

        $client = new Client([
            'host' => $mikrotik->ip,
            'user' => $mikrotik->usuario,
            'pass' => $mikrotik->senha,
            'port' => $mikrotik->porta,
        ]);

        // Busca o usuário PPPoE na MikroTik
        $query = new Query('/ppp/secret/print');
        $query->where('name', $pppoe->usuario);

        $secret = $client->query($query)->read();

        // Se encontrou, remove
        if (!empty($secret)) {

            $remove = new Query('/ppp/secret/remove');

            $remove->equal(
                '.id',
                $secret[0]['.id']
            );

            PppoeRbService::ler($client, $remove);
        }

    } catch (\Exception $e) {

        return redirect()
            ->route('pppoes.index')
            ->with(
                'error',
                'Erro MikroTik: ' .
                $e->getMessage()
            );
    }

    // Remove do banco
    $pppoe->delete();

    return redirect()
        ->route('pppoes.index')
        ->with(
            'success',
            'PPPoE excluído com sucesso.'
        );

    }
}