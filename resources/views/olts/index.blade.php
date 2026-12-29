@extends('layouts.app')

@section('title', 'OLTs')
@section('page-title', 'OLTs')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Lista de OLTs</h3>
            <a href="{{ route('olts.create') }}" class="btn btn-success"><i class="fas fa-plus-circle"></i> Nova OLT</a>
        </div>

        @if(session('success'))
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
        @endif

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>Marca</th>
                        <th>Endereço</th>
                        <th>Último teste</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($olts as $olt)
                        <tr>
                            <td>{{ $olt->nome }} @unless($olt->ativo)<small style="color:#94a3b8;">(desativada)</small>@endunless</td>
                            <td>{{ \App\Models\Olt::MARCAS[$olt->marca] ?? $olt->marca }}</td>
                            <td>{{ $olt->host }}
                                @if($olt->mikrotik)<span style="font-size:11px;background:#dcfce7;color:#166534;border-radius:10px;padding:1px 8px;margin-left:4px;"><i class="fas fa-lock"></i> pela {{ $olt->mikrotik->nome }}</span>@endif</td>
                            <td>
                                @if($olt->teste_em)
                                    @if($olt->teste_ok)<span style="color:#16a34a;"><i class="fas fa-check-circle"></i> respondeu</span>
                                    @else<span style="color:#dc2626;"><i class="fas fa-times-circle"></i> não respondeu</span>@endif
                                    <small style="color:#64748b;display:block;">{{ $olt->teste_em->timezone('America/Sao_Paulo')->format('d/m H:i') }}</small>
                                @else
                                    <small style="color:#94a3b8;">nunca testada</small>
                                @endif
                            </td>
                            <td>
                                @if(\App\Models\Olt::temLeitura($olt->marca))
                                    <a href="{{ route('olts.onus', $olt->id) }}" class="btn btn-sm btn-success" title="ONUs, sinal e clientes"><i class="fas fa-signal"></i> ONUs</a>
                                @endif
                                <a href="{{ route('olts.edit', $olt->id) }}" class="btn btn-sm btn-primary" title="Editar"><i class="fas fa-edit"></i></a>
                                <form action="{{ route('olts.destroy', $olt->id) }}" method="POST" style="display:inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Remover esta OLT do sistema? Nada é mexido na OLT.')"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center">Nenhuma OLT cadastrada.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
