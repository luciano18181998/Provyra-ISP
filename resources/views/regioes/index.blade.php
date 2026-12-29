@extends('layouts.app')

@section('title', 'Regiões')
@section('page-title', 'Regiões')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Lista de Regiões</h3>
            <a href="{{ route('regioes.create') }}" class="btn btn-success">
                <i class="fas fa-plus-circle"></i> Nova Região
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
            @include('partials.lista_busca', ['acao' => route('regioes.index'), 'busca' => $busca, 'p' => $regioes, 'total' => $total, 'nome' => 'região(ões)', 'dica' => 'Nome da região'])
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nome</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($regioes as $regiao)
                        <tr>
                            <td>{{ $regiao->id }}</td>
                            <td>{{ $regiao->nome }}</td>
                            <td>
                                <a href="{{ route('regioes.edit', $regiao->id) }}" class="btn btn-sm btn-primary">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <form action="{{ route('regioes.destroy', $regiao->id) }}" method="POST" style="display:inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Deseja excluir esta região?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="text-center">Nenhuma região cadastrada.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacao', ['p' => $regioes])
    </div>
@endsection