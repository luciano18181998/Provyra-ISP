<?php

namespace App\Http\Controllers;

use App\Support\Lista;
use App\Models\Cto;
use Illuminate\Http\Request;

class CtoController extends Controller
{
    public function index()
    {
        $busca = Lista::busca();
        $todos = Cto::orderBy('nome')->get();
        $total = $todos->count();
        $ctos = Lista::paginar(Lista::filtrar($todos, $busca));

        return view('ctos.index', compact('ctos', 'busca', 'total'));
    }

    public function create()
    {
        return view('ctos.create');
    }

    public function store(Request $request)
    {
        Cto::create($request->all());

        return redirect('/cto');
    }

    public function edit($id)
    {
        $cto = Cto::findOrFail($id);

        return view('ctos.edit', compact('cto'));
    }

    public function update(Request $request, $id)
    {
        $cto = Cto::findOrFail($id);

        $cto->update($request->all());

        return redirect('/cto');
    }

    public function destroy($id)
    {
        Cto::findOrFail($id)->delete();

        return redirect('/cto');
    }
}