<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Regiao;
use App\Models\Plano;
use Illuminate\Http\Request;

class ClienteController extends Controller
{
    public function index(Request $request)
    {
        $busca = trim((string) $request->query('busca', ''));
        $dia = (int) $request->query('dia', 0);
        $situacao = (string) $request->query('situacao', '');

        $query = Cliente::with(['regiao', 'plano', 'pppoe']);

        if ($busca !== '') {
            $busca = mb_substr($busca, 0, 100);
            $digitos = preg_replace('/\D/', '', $busca);
            $like = '%' . addcslashes($busca, '%_\\') . '%';

            $query->where(function ($q) use ($like, $digitos) {
                $q->where('nome', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhereHas('pppoe', fn ($p) => $p->where('usuario', 'like', $like));

                // CPF e telefone podem estar gravados com ou sem pontuação:
                // compara só os números.
                if (strlen($digitos) >= 3) {
                    $d = '%' . $digitos . '%';
                    $limpa = fn ($col) => "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE($col,''),'.',''),'-',''),'/',''),'(',''),')',''),' ','')";
                    $q->orWhereRaw($limpa('cpf') . ' LIKE ?', [$d])
                        ->orWhereRaw($limpa('telefone') . ' LIKE ?', [$d]);
                }
            });
        }

        if ($dia >= 1 && $dia <= 31) {
            $query->where('vencimento', $dia);
        }

        if ($situacao === 'bloqueado') {
            $query->where('bloqueado', true);
        } elseif ($situacao === 'ativo') {
            $query->where(fn ($q) => $q->where('bloqueado', false)->orWhereNull('bloqueado'));
        }

        $total = Cliente::count();
        $clientes = $query->orderBy('nome')->paginate(15)->withQueryString();

        return view('clientes.index', compact('clientes', 'busca', 'dia', 'situacao', 'total'));
    }

    /** Área do Cliente: apaga a senha criada; o cliente volta a entrar com o CPF. */
    public function portalSenhaReset($id)
    {
        $cliente = Cliente::findOrFail($id);
        $cliente->forceFill(['portal_senha' => null, 'portal_senha_em' => null])->saveQuietly();

        return back()->with('success', 'Senha da Área do Cliente zerada: o cliente entra com o CPF e cria uma nova.');
    }

    public function create()
    {
        $regioes = Regiao::all();
        // Todos os planos: os ocultos (fora do site) continuam valendo para clientes antigos
        $planos = Plano::orderByDesc('visivel')->orderBy('nome')->get();

        return view(
            'clientes.create',
            compact('regioes', 'planos')
        );
    }

    public function store(Request $request)
    {
        $request->validate($this->regrasCobranca());

        Cliente::create([
            'nome' => $request->nome,
            'cpf' => $request->cpf,
            'telefone' => $request->telefone,
            'email' => $request->email,
            'rg' => $request->rg,
            'inscricao_estadual' => $request->inscricao_estadual,
            'rua' => $request->rua,
            'cep' => $request->cep,
            'bairro' => $request->bairro,
            'numero_casa' => $request->numero_casa,
            'complemento' => $request->complemento,
            'cidade' => $request->cidade,
            'uf' => $request->uf ? strtoupper($request->uf) : null,
            'codigo_municipio' => $request->codigo_municipio,

            'localizacao' => $request->localizacao,
            'forma_pagamento' => $request->forma_pagamento,
            'vencimento' => $request->vencimento,
            'banco_cobranca' => $request->banco_cobranca ?: null,
            'dias_bloqueio' => $request->filled('dias_bloqueio') ? (int) $request->dias_bloqueio : null,

            'regiao_id' => $request->regiao_id,
            'plano_id' => $request->plano_id,
            'valor_plano' => $request->valor_plano,
        ]);

        return redirect('/clientes')
            ->with('success', 'Cliente cadastrado com sucesso!');
    }

    public function edit($id)
    {
        $cliente = Cliente::findOrFail($id);

        $regioes = Regiao::all();
        // Todos os planos: os ocultos (fora do site) continuam valendo para clientes antigos
        $planos = Plano::orderByDesc('visivel')->orderBy('nome')->get();

        return view(
            'clientes.edit',
            compact(
                'cliente',
                'regioes',
                'planos'
            )
        );
    }

    public function update(Request $request, $id)
    {
        $cliente = Cliente::findOrFail($id);

        $request->validate($this->regrasCobranca());

        $dados = $request->all();
        $dados['banco_cobranca'] = $request->banco_cobranca ?: null;
        $dados['dias_bloqueio'] = $request->filled('dias_bloqueio') ? (int) $request->dias_bloqueio : null;

        $cliente->update($dados);

        return redirect('/clientes')
            ->with('success', 'Cliente atualizado com sucesso!');
    }

    public function destroy($id)
    {
        Cliente::findOrFail($id)->delete();

        return redirect('/clientes')
            ->with('success', 'Cliente excluído com sucesso!');
    }

    private function regrasCobranca(): array
    {
        return [
            'banco_cobranca' => 'nullable|in:asaas,sicoob,itau,bradesco',
            'dias_bloqueio' => 'nullable|integer|min:0|max:365',
            'uf' => 'nullable|alpha|size:2',
            'codigo_municipio' => 'nullable|digits:7',
        ];
    }
}
