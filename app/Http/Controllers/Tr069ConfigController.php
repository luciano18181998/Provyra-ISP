<?php

namespace App\Http\Controllers;

use App\Models\Tr069Configuracao;
use App\Services\Tr069\GenieAcs;
use Illuminate\Http\Request;
use Throwable;

class Tr069ConfigController extends Controller
{
    public function index()
    {
        return view('tr069.config', ['config' => Tr069Configuracao::atual()]);
    }

    public function salvar(Request $request)
    {
        $request->validate([
            'nbi_url' => 'nullable|url|max:255',
            'acs_url' => 'nullable|url|max:255',
            'usuario' => 'nullable|string|max:100',
            'senha' => 'nullable|string|max:200',
            'intervalo_inform' => 'required|integer|min:60|max:86400',
        ]);

        $config = Tr069Configuracao::atual();
        $cred = $config->credenciais ?? [];
        $cred['usuario'] = trim((string) $request->usuario);
        if ($request->filled('senha')) {
            $cred['senha'] = $request->senha;
        }
        if ($cred['usuario'] === '') {
            // Só o acesso da API sai; o login que vai na ONT (acs_*) continua guardado
            unset($cred['usuario'], $cred['senha']);
        }

        $config->fill([
            'ativo' => $request->boolean('ativo'),
            'nbi_url' => $request->nbi_url,
            'acs_url' => $request->acs_url,
            'intervalo_inform' => (int) $request->intervalo_inform,
            'credenciais' => $cred,
        ])->save();

        return back()->with('success', 'Configuração do TR-069 salva.');
    }

    public function testar()
    {
        try {
            return back()->with('success', 'Conectado ao GenieACS: ' . (new GenieAcs(Tr069Configuracao::atual()))->testar() . '.');
        } catch (Throwable $e) {
            return back()->with('error', 'Falhou: ' . $e->getMessage());
        }
    }
}
