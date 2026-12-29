<?php

namespace App\Http\Controllers;

use App\Support\Lista;
use App\Models\Plano;
use App\Models\Regiao;
use Illuminate\Http\Request;

class PlanoController extends Controller
{
    // Lista para administração
    public function index()
    {
        $busca = Lista::busca();
        $todos = Plano::with('regiao')->orderBy('nome')->get();
        $total = $todos->count();
        $planos = Lista::paginar(Lista::filtrar($todos, $busca, fn ($x) => [$x->regiao->nome ?? '']));

        return view('planos.index', compact('planos', 'busca', 'total'));
    }

    // Formulário de cadastro
    public function create()
    {
        $regioes = Regiao::all();

        return view('planos.create', compact('regioes'));
    }

    // Salvar plano
    public function store(Request $request)
    {
        $request->validate([
            'regiao_id' => 'required',
            'nome' => 'required',
            'valor' => 'required'
        ]);

        Plano::create([
            'regiao_id' => $request->regiao_id,
            'nome' => $request->nome,
            'valor' => $request->valor,
            'sobre' => $request->sobre,
            'visivel' => $request->has('visivel')
        ]);

        return redirect('/ad/plano')
            ->with('success', 'Plano cadastrado com sucesso!');
    }

    // Formulário de edição
    public function edit($id)
    {
        $plano = Plano::findOrFail($id);
        $regioes = Regiao::all();

        return view('planos.edit', compact('plano', 'regioes'));
    }

    // Atualizar plano
    public function update(Request $request, $id)
    {
        $plano = Plano::findOrFail($id);

        $plano->update([
            'regiao_id' => $request->regiao_id,
            'nome' => $request->nome,
            'valor' => $request->valor,
            'sobre' => $request->sobre,
            'visivel' => $request->has('visivel')
        ]);

        return redirect('/ad/plano')
            ->with('success', 'Plano atualizado com sucesso!');
    }

    // Excluir plano
    public function destroy($id)
    {
        Plano::findOrFail($id)->delete();

        return redirect('/ad/plano')
            ->with('success', 'Plano excluído com sucesso!');
    }

    // Página pública
    public function publico(Request $request)
    {
        // Página pública: todos os planos visíveis; o filtro por região é feito na própria página
        $planos = \App\Models\Plano::with('regiao')
            ->where('visivel', 1)
            ->orderBy('valor')
            ->get();

        $regioes = \App\Models\Regiao::whereIn('id', $planos->pluck('regiao_id')->filter()->unique())
            ->orderBy('nome')
            ->get();

        $config = \App\Models\Configuracao::first() ?? new \App\Models\Configuracao();

        return view('planos.publico', compact('regioes', 'planos', 'config'));
    }
}