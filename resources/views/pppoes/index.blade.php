@extends('layouts.app')

@section('title', 'PPPoEs')
@section('page-title', 'PPPoEs')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Lista de PPPoEs</h3>
            <a href="{{ route('pppoes.create') }}" class="btn btn-success">
                <i class="fas fa-plus"></i> Novo PPPoE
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
            @include('partials.lista_busca', ['acao' => route('pppoes.index'), 'busca' => $busca, 'p' => $pppoes, 'total' => $total, 'nome' => 'PPPoE(s)', 'dica' => 'Usuário PPPoE, nome/CPF do cliente, RB, plano, VLAN ou CTO'])
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Cliente</th>
                        <th>CPF</th>
                        <th>Usuário</th>
                        <th>Plano</th>
                        <th>RB</th>
                        <th>VLAN</th>
                        <th>CTO</th>
                        <th>Porta CTO</th>
                        <th>Status</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($pppoes as $pppoe)
                        <tr>
                            <td>{{ $pppoe->id }}</td>
                            <td>{{ $pppoe->cliente->nome ?? '-' }}</td>
                            <td>{{ $pppoe->cliente->cpf ?? '-' }}</td>
                            <td>{{ $pppoe->usuario }}</td>
                            <td>{{ $pppoe->rbplano->nome ?? '-' }}</td>
                            <td>{{ $pppoe->mikrotik->nome ?? '-' }}</td>
                            <td>{{ $pppoe->vlan->nome ?? 'Sem VLAN' }}</td>
                            <td>{{ $pppoe->cto->nome ?? '-' }}</td>
                            <td>{{ $pppoe->porta_cto ?? '-' }}</td>
                            <td>
                                @if($pppoe->status == 'Online')
                                    <span class="badge badge-success">Online</span>
                                @else
                                    <span class="badge badge-danger">Offline</span>
                                @endif
                            </td>
                            <td>
                                <a href="{{ route('pppoes.edit', $pppoe->id) }}" class="btn btn-sm btn-primary">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <form action="{{ route('pppoes.destroy', $pppoe->id) }}" method="POST" style="display:inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Deseja excluir este PPPoE?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="text-center">Nenhum PPPoE cadastrado.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacao', ['p' => $pppoes])
    </div>
@endsection