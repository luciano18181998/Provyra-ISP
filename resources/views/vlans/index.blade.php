@extends('layouts.app')

@section('title', 'VLANs')
@section('page-title', 'VLANs')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Lista de VLANs</h3>
            <a href="{{ route('vlans.create') }}" class="btn btn-success">
                <i class="fas fa-plus-circle"></i> Nova VLAN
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
            @include('partials.lista_busca', ['acao' => route('vlans.index'), 'busca' => $busca, 'p' => $vlans, 'total' => $total, 'nome' => 'VLAN(s)', 'dica' => 'Nome ou número'])
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nome</th>
                        <th>Número</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($vlans as $vlan)
                        <tr>
                            <td>{{ $vlan->id }}</td>
                            <td>{{ $vlan->nome }}</td>
                            <td>{{ $vlan->numero }}</td>
                            <td>
                                <a href="{{ route('vlans.edit', $vlan->id) }}" class="btn btn-sm btn-primary">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <form action="{{ route('vlans.destroy', $vlan->id) }}" method="POST" style="display:inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Deseja excluir esta VLAN?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center">Nenhuma VLAN cadastrada.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacao', ['p' => $vlans])
    </div>
@endsection