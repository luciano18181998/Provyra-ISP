@extends('layouts.app')

@section('title', 'Planos')
@section('page-title', 'Planos')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Lista de Planos</h3>
            <a href="{{ route('planos.create') }}" class="btn btn-success">
                <i class="fas fa-plus-circle"></i> Novo Plano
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
            @include('partials.lista_busca', ['acao' => route('planos.index'), 'busca' => $busca, 'p' => $planos, 'total' => $total, 'nome' => 'plano(s)', 'dica' => 'Nome, valor ou região'])
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Região</th>
                        <th>Nome</th>
                        <th>Valor</th>
                        <th>Status</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($planos as $plano)
                        <tr>
                            <td>{{ $plano->regiao->nome ?? '-' }}</td>
                            <td>{{ $plano->nome }}</td>
                            <td>R$ {{ number_format($plano->valor, 2, ',', '.') }}</td>
                            <td>
                                @if($plano->visivel)
                                    <span class="badge badge-success">Visível</span>
                                @else
                                    <span class="badge badge-secondary">Invisível</span>
                                @endif
                            </td>
                            <td>
                                <a href="{{ route('planos.edit', $plano->id) }}" class="btn btn-sm btn-primary">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <form action="{{ route('planos.destroy', $plano->id) }}" method="POST" style="display:inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Deseja excluir este plano?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center">Nenhum plano cadastrado.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacao', ['p' => $planos])
    </div>
@endsection