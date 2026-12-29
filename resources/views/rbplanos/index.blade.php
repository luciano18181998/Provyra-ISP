@extends('layouts.app')

@section('title', 'RB Planos')
@section('page-title', 'RB Planos')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Lista de RB Planos</h3>
            <a href="{{ route('rbplanos.create') }}" class="btn btn-success">
                <i class="fas fa-plus-circle"></i> Novo RB Plano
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
            @include('partials.lista_busca', ['acao' => route('rbplanos.index'), 'busca' => $busca, 'p' => $rbplanos, 'total' => $total, 'nome' => 'plano(s) da RB', 'dica' => 'Nome do perfil, RB ou plano'])
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nome</th>
                        <th>MikroTik</th>
                        <th>Plano</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rbplanos as $rbplano)
                        <tr>
                            <td>{{ $rbplano->id }}</td>
                            <td>{{ $rbplano->nome }}</td>
                            <td>{{ $rbplano->mikrotik->nome ?? '-' }}</td>
                            <td>{{ $rbplano->plano->nome ?? '-' }}</td>
                            <td>
                                <a href="{{ route('rbplanos.edit', $rbplano->id) }}" class="btn btn-sm btn-primary">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <form action="{{ route('rbplanos.destroy', $rbplano->id) }}" method="POST" style="display:inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Deseja excluir este RB Plano?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center">Nenhum RB Plano cadastrado.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacao', ['p' => $rbplanos])
    </div>
@endsection