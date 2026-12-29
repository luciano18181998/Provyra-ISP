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

    public function create()
    {
        return view('pppoes.create', [
            'clientes' => Cliente::all(),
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

    public function store(Request $request)
    {
        if ($this->portaOcupada($request)) {
            return back()->withInput()->with(
                'error',
                'Esta porta da CTO já está ocupada. Escolha outra.'
            );
        }

        $mikrotik = Mikrotik::findOrFail(
            $request->mikrotik_id
        );

        $plano = RBPlano::findOrFail(
            $request->rb_plano_id
        );

        try {

            $client = new Client([
                'host' => $mikrotik->ip,
                'user' => $mikrotik->usuario,
                'pass' => $mikrotik->senha,
                'port' => $mikrotik->porta,
            ]);

            $query = new Query('/ppp/secret/add');

            $query->equal(
                'name',
                $request->usuario
            );

            $query->equal(
                'password',
                $request->senha
            );

            $query->equal(
                'service',
                'pppoe'
            );

            $query->equal(
                'profile',
                $plano->nome
            );

            $client->query($query)->read();

        } catch (\Exception $e) {

            return back()->with(
                'error',
                'Erro MikroTik: ' .
                $e->getMessage()
            );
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
                'PPPoE criado com sucesso.'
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

    try {

        $mikrotik = Mikrotik::findOrFail(
            $request->mikrotik_id
        );

        $plano = RBPlano::findOrFail(
            $request->rb_plano_id
        );

        $client = new Client([
            'host' => $mikrotik->ip,
            'user' => $mikrotik->usuario,
            'pass' => $mikrotik->senha,
            'port' => $mikrotik->porta,
        ]);

        $query = new Query('/ppp/secret/print');
        $query->where('name', $pppoe->usuario);

        $secret = $client->query($query)->read();

        if (!empty($secret)) {

            $updateSecret = new Query('/ppp/secret/set');

            $updateSecret->equal(
                '.id',
                $secret[0]['.id']
            );

            $updateSecret->equal(
                'name',
                $request->usuario
            );

            $updateSecret->equal(
                'password',
                $request->senha
            );

            $updateSecret->equal(
                'profile',
                $plano->nome
            );

            $client->query($updateSecret)->read();
        }

    } catch (\Exception $e) {

        return redirect()
            ->route('pppoes.index')
            ->with(
                'error',
                'Erro MikroTik: ' . $e->getMessage()
            );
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
            'PPPoE atualizado na MikroTik e no banco.'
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

            $client->query($remove)->read();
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