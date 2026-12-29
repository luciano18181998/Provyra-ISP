<?php

namespace App\Http\Controllers;

use App\Support\Lista;
use App\Models\Vlan;
use Illuminate\Http\Request;

class VlanController extends Controller
{
    // Listar VLANs
    public function index()
    {
        $busca = Lista::busca();
        $todos = Vlan::orderBy('numero')->get();
        $total = $todos->count();
        $vlans = Lista::paginar(Lista::filtrar($todos, $busca));

        return view('vlans.index', compact('vlans', 'busca', 'total'));
    }

    // Formulário de cadastro
    public function create()
    {
        return view('vlans.create');
    }

    // Salvar VLAN
    public function store(Request $request)
    {
        $request->validate([
            'nome' => 'required|max:255',
            'numero' => 'required|integer',
        ]);

        Vlan::create([
            'nome' => $request->nome,
            'numero' => $request->numero,
        ]);

        return redirect()
            ->route('vlans.index')
            ->with('success', 'VLAN cadastrada com sucesso!');
    }

    // Formulário de edição
    public function edit($id)
    {
        $vlan = Vlan::findOrFail($id);

        return view('vlans.edit', compact('vlan'));
    }

    // Atualizar VLAN
    public function update(Request $request, $id)
    {
        $request->validate([
            'nome' => 'required|max:255',
            'numero' => 'required|integer',
        ]);

        $vlan = Vlan::findOrFail($id);

        $vlan->update([
            'nome' => $request->nome,
            'numero' => $request->numero,
        ]);

        return redirect()
            ->route('vlans.index')
            ->with('success', 'VLAN atualizada com sucesso!');
    }

    // Excluir VLAN
    public function destroy($id)
    {
        $vlan = Vlan::findOrFail($id);

        $vlan->delete();

        return redirect()
            ->route('vlans.index')
            ->with('success', 'VLAN excluída com sucesso!');
    }
}