@extends('layouts.app')

@section('title', 'MikroTiks')
@section('page-title', 'MikroTiks')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Lista de MikroTiks</h3>
            <a href="{{ route('pppoe_backups.index') }}" class="btn btn-primary">
                <i class="fas fa-hdd"></i> Backup PPPoE
            </a>
            <a href="{{ route('mikrotiks.create') }}" class="btn btn-success">
                <i class="fas fa-plus-circle"></i> Novo MikroTik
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
            @include('partials.lista_busca', ['acao' => route('mikrotiks.index'), 'busca' => $busca, 'p' => $mikrotiks, 'total' => $total, 'nome' => 'RB(s)', 'dica' => 'Nome, IP ou usuário'])
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>IP</th>
                        <th>Usuário</th>
                        <th>Porta</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($mikrotiks as $mikrotik)
                        <tr>
                            <td>{{ $mikrotik->nome }}</td>
                            <td>{{ $mikrotik->ip }}
                                @if($mikrotik->vpn_conectada_em && $mikrotik->ip === $mikrotik->vpn_ip)<span style="font-size:11px;background:#dcfce7;color:#166534;border-radius:10px;padding:1px 8px;margin-left:4px;"><i class="fas fa-lock"></i> VPN</span>@endif</td>
                            <td>{{ $mikrotik->usuario }}</td>
                            <td>{{ $mikrotik->porta }}</td>
                            <td>
                                <a href="{{ route('mikrotiks.edit', $mikrotik->id) }}" class="btn btn-sm btn-primary">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <a href="{{ route('mikrotiks.vpn', $mikrotik->id) }}" class="btn btn-sm btn-secondary" title="Conectar por VPN">
                                    <i class="fas fa-shield-alt"></i> VPN
                                </a>
                                <form action="{{ route('mikrotiks.destroy', $mikrotik->id) }}" method="POST" style="display:inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Deseja excluir este MikroTik?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center">Nenhum MikroTik cadastrado.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacao', ['p' => $mikrotiks])
    </div>
@endsection