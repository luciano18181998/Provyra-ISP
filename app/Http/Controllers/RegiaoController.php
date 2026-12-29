<?php

namespace App\Http\Controllers;

use App\Support\Lista;
use App\Models\Regiao;
use Illuminate\Http\Request;

class RegiaoController extends Controller
{
    public function index()
    {
        $busca = Lista::busca();
        $todos = Regiao::orderBy('nome')->get();
        $total = $todos->count();
        $regioes = Lista::paginar(Lista::filtrar($todos, $busca));

        return view('regioes.index', compact('regioes', 'busca', 'total'));
    }

    public function create()
    {
        return view('regioes.create');
    }

    public function store(Request $request)
    {
        Regiao::create([
            'nome' => $request->nome
        ]);

        return redirect('/regioes');
    }

    public function edit($id)
    {
        $regiao = Regiao::findOrFail($id);
        return view('regioes.edit', compact('regiao'));
    }

    public function update(Request $request, $id)
    {
        $regiao = Regiao::findOrFail($id);

        $regiao->update([
            'nome' => $request->nome
        ]);

        return redirect('/regioes');
    }

    public function destroy($id)
    {
        Regiao::findOrFail($id)->delete();

        return redirect('/regioes');
    }
}