@extends('layouts.app')

@section('title', 'CTOs')
@section('page-title', 'CTOs')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Lista de CTOs</h3>
            <a href="{{ route('ctos.create') }}" class="btn btn-success">
                <i class="fas fa-plus-circle"></i> Nova CTO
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
            @include('partials.lista_busca', ['acao' => route('ctos.index'), 'busca' => $busca, 'p' => $ctos, 'total' => $total, 'nome' => 'CTO(s)', 'dica' => 'Nome, localização...'])
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>Portas</th>
                        <th>Latitude</th>
                        <th>Longitude</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($ctos as $cto)
                        <tr>
                            <td>{{ $cto->nome }}</td>
                            <td>{{ $cto->portas }}</td>
                            <td>{{ $cto->latitude ?? '-' }}</td>
                            <td>{{ $cto->longitude ?? '-' }}</td>
                            <td>
                                <a href="{{ route('ctos.edit', $cto->id) }}" class="btn btn-sm btn-primary">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <form action="{{ route('ctos.destroy', $cto->id) }}" method="POST" style="display:inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Deseja excluir esta CTO?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center">Nenhuma CTO cadastrada.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacao', ['p' => $ctos])
    </div>
@endsection