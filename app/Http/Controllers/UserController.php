<?php

namespace App\Http\Controllers;

use App\Support\Lista;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        $busca = Lista::busca();
        $todos = User::orderBy('name')->get();
        $total = $todos->count();
        $users = Lista::paginar(Lista::filtrar($todos, $busca));

        return view('users.index', compact('users', 'busca', 'total'));
    }

    public function create()
    {
        return view('users.create');
    }

    private function validar(Request $request, ?int $id = null): void
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($id)],
            'nivel' => ['required', Rule::in(['Administrador', 'Financeiro', 'Tecnico'])],
            'password' => [$id ? 'nullable' : 'required', User::regraSenha()],
        ], [
            'name.*' => 'Informe o nome.',
            'email.unique' => 'Este e-mail já é de outro usuário.',
            'email.*' => 'Informe um e-mail válido.',
            'nivel.*' => 'Escolha o nível.',
            'password.required' => 'Crie uma senha.',
        ] + User::MSG_SENHA);
    }

    public function store(Request $request)
    {
        $this->validar($request);

        User::create([
            'name' => $request->name,
            'email' => $request->email,
            'nivel' => $request->nivel,
            'password' => Hash::make($request->password),
        ]);

        return redirect('/usuarios')
            ->with('success', 'Usuário criado com sucesso.');
    }

    public function edit($id)
    {
        $user = User::findOrFail($id);

        return view('users.edit', compact('user'));
    }

    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $this->validar($request, $user->id);

        $dados = [
            'name' => $request->name,
            'email' => $request->email,
            'nivel' => $request->nivel,
        ];

        if (!empty($request->password)) {
            $dados['password'] = Hash::make($request->password);
        }

        $user->update($dados);

        return redirect('/usuarios')
            ->with('success', 'Usuário atualizado.');
    }

    public function destroy($id)
    {
        User::findOrFail($id)->delete();

        return redirect('/usuarios')
            ->with('success', 'Usuário removido.');
    }
}