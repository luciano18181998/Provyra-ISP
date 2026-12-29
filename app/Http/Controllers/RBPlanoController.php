<?php

namespace App\Http\Controllers;

use App\Support\Lista;
use App\Models\RBPlano;
use App\Models\Mikrotik;
use App\Models\Plano;
use Illuminate\Http\Request;

class RBPlanoController extends Controller
{
    public function index()
    {
        $busca = Lista::busca();
        $todos = RBPlano::with(['mikrotik', 'plano'])->get();
        $total = $todos->count();
        $rbplanos = Lista::paginar(Lista::filtrar($todos, $busca, fn ($x) => [$x->mikrotik->nome ?? '', $x->plano->nome ?? '']));

        return view('rbplanos.index', compact('rbplanos', 'busca', 'total'));
    }

    public function create()
    {
        $mikrotiks = Mikrotik::all();
        $planos = Plano::all();

        return view('rbplanos.create', compact('mikrotiks', 'planos'));
    }

    public function store(Request $request)
    {
        RBPlano::create([
            'nome' => $request->nome,
            'mikrotik_id' => $request->mikrotik_id,
            'plano_id' => $request->plano_id,
        ]);

        return redirect()->route('rbplanos.index');
    }

    public function edit($id)
    {
        $rbplano = RBPlano::findOrFail($id);

        $mikrotiks = Mikrotik::all();
        $planos = Plano::all();

        return view('rbplanos.edit', compact(
            'rbplano',
            'mikrotiks',
            'planos'
        ));
    }

    public function update(Request $request, $id)
    {
        $rbplano = RBPlano::findOrFail($id);

        $rbplano->update([
            'nome' => $request->nome,
            'mikrotik_id' => $request->mikrotik_id,
            'plano_id' => $request->plano_id,
        ]);

        return redirect()->route('rbplanos.index');
    }

    public function destroy($id)
    {
        RBPlano::findOrFail($id)->delete();

        return redirect()->route('rbplanos.index');
    }
}