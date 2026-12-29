@extends('layouts.app')

@section('title', 'Usuários')
@section('page-title', 'Usuários')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Lista de Usuários</h3>
            <a href="{{ route('users.create') }}" class="btn btn-success">
                <i class="fas fa-user-plus"></i> Novo Usuário
            </a>
        </div>

        {{-- Mensagens flash --}}
        @if(session('success'))
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> {{ session('error') }}
            </div>
        @endif

        <div style="padding:0 20px;">
            @include('partials.lista_busca', ['acao' => route('users.index'), 'busca' => $busca, 'p' => $users, 'total' => $total, 'nome' => 'usuário(s)', 'dica' => 'Nome, e-mail ou nível'])
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nome</th>
                        <th>E-mail</th>
                        <th>Nível</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $user)
                        <tr>
                            <td>{{ $user->id }}</td>
                            <td>{{ $user->name }}</td>
                            <td>{{ $user->email }}</td>
                            <td>
                                @php
                                    $nivelCores = [
                                        'Administrador' => 'badge-danger',
                                        'Tecnico' => 'badge-warning',
                                        'Financeiro' => 'badge-info',
                                    ];
                                @endphp
                                <span class="badge {{ $nivelCores[$user->nivel] ?? 'badge-secondary' }}">
                                    {{ $user->nivel ?? 'Sem nível' }}
                                </span>
                            </td>
                            <td>
                                <a href="{{ route('users.edit', $user->id) }}" class="btn btn-sm btn-primary">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <form action="{{ route('users.destroy', $user->id) }}" method="POST" style="display:inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Deseja excluir este usuário?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center">Nenhum usuário cadastrado.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacao', ['p' => $users])
    </div>
@endsection