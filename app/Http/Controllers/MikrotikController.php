<?php

namespace App\Http\Controllers;

use App\Support\Lista;
use App\Models\Mikrotik;
use Illuminate\Http\Request;

class MikrotikController extends Controller
{
    // Listar MikroTiks
    public function index()
    {
        $busca = Lista::busca();
        $todos = Mikrotik::orderBy('nome')->get();
        $total = $todos->count();
        $mikrotiks = Lista::paginar(Lista::filtrar($todos, $busca));

        return view('mikrotiks.index', compact('mikrotiks', 'busca', 'total'));
    }

    // Formulário de cadastro
    public function create()
    {
        return view('mikrotiks.create');
    }

    // Salvar no banco
    public function store(Request $request)
    {
        $request->validate([
            'nome' => 'required',
            'ip' => 'required',
            'usuario' => 'required',
            'senha' => 'required',
        ]);

        Mikrotik::create([
            'nome' => $request->nome,
            'ip' => $request->ip,
            'usuario' => $request->usuario,
            'senha' => $request->senha,
            'porta' => $request->porta ?: 8728,
        ]);

        return redirect()
            ->route('mikrotiks.index')
            ->with('success', 'MikroTik cadastrado com sucesso!');
    }

    // Formulário de edição
    public function edit($id)
    {
        $mikrotik = Mikrotik::findOrFail($id);

        return view('mikrotiks.edit', compact('mikrotik'));
    }

    // Atualizar
    public function update(Request $request, $id)
    {
        $mikrotik = Mikrotik::findOrFail($id);

        $dados = [
            'nome' => $request->nome,
            'ip' => $request->ip,
            'usuario' => $request->usuario,
            'porta' => $request->porta ?: 8728,
        ];
        if ($request->filled('senha')) {
            $dados['senha'] = $request->senha; // em branco = mantém a senha atual
        }
        $mikrotik->update($dados);

        return redirect()
            ->route('mikrotiks.index')
            ->with('success', 'MikroTik atualizado com sucesso!');
    }

    // Excluir
    public function destroy($id)
    {
        $mikrotik = Mikrotik::findOrFail($id);
        $tinhaVpn = (bool) $mikrotik->vpn_tipo;

        // fecha as conexões que estavam abertas nesta RB (senão ficam "conectadas" para sempre)
        \App\Models\Conexao::where('mikrotik_id', $mikrotik->id)->whereNull('fim')
            ->update(['fim' => \DB::raw('COALESCE(ultima_vista, NOW())'), 'fim_motivo' => 'rb_removida']);

        $mikrotik->delete();

        if ($tinhaVpn) {
            try {
                app(\App\Services\Vpn\VpnService::class)->sincronizar(); // tira a RB apagada do servidor de VPN
            } catch (\Throwable $e) {
                return redirect()->route('mikrotiks.index')
                    ->with('success', 'MikroTik excluído, mas não consegui tirar a VPN dela do servidor: ' . $e->getMessage());
            }
        }

        return redirect()
            ->route('mikrotiks.index')
            ->with('success', 'MikroTik excluído com sucesso!');
    }
}