@extends('layouts.app')

@section('title', 'Conexões')
@section('page-title', 'Registro de conexões')

@section('content')
    @include('conexoes._abas')
    @php $tz = \App\Services\ConexaoService::TZ; $B = fn ($b) => \App\Services\ConexaoService::bytes($b); @endphp

    <div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:16px;">
        <div class="card" style="flex:1 1 160px;padding:12px 16px;border-left:4px solid #16a34a;"><div style="font-size:13px;color:#64748b;">Conectados agora</div><div style="font-size:22px;font-weight:bold;">{{ $online }}</div></div>
        @foreach($mikrotiks as $mk)
            @php $atrasada = !$mk->ultima_lista_em || \Carbon\Carbon::parse($mk->ultima_lista_em)->lt(now()->subMinutes(12)); @endphp
            <div class="card" style="flex:2 1 260px;padding:12px 16px;border-left:4px solid {{ $atrasada ? '#dc3545' : '#2563eb' }};">
                <div style="font-size:13px;color:#64748b;">RB {{ $mk->nome }}</div>
                <div style="font-size:13px;">Último aviso: <strong>{{ $mk->ultimo_evento_em ? \Carbon\Carbon::parse($mk->ultimo_evento_em)->timezone($tz)->format('d/m H:i:s') : 'nunca' }}</strong>
                    · Última lista: <strong style="color:{{ $atrasada ? '#dc3545' : 'inherit' }}">{{ $mk->ultima_lista_em ? \Carbon\Carbon::parse($mk->ultima_lista_em)->timezone($tz)->format('d/m H:i:s') : 'nunca' }}</strong></div>
                @if($atrasada)<small style="color:#dc3545;">O RB não está mandando a lista de 5 em 5 min. <a href="{{ route('conexoes.configuracao', ['mk' => $mk->id]) }}">Ver scripts</a></small>@endif
            </div>
        @endforeach
    </div>

    <div class="card">
        <div class="card-header">
            <form method="GET" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                <input class="form-control" name="busca" value="{{ $busca }}" placeholder="Cliente, CPF, login PPPoE, IP, MAC ou IPv6" style="flex:1 1 260px;">
                <label style="font-size:13px;">De <input type="date" class="form-control" name="de" value="{{ $de }}" style="display:inline-block;width:auto;"></label>
                <label style="font-size:13px;">Até <input type="date" class="form-control" name="ate" value="{{ $ate }}" style="display:inline-block;width:auto;"></label>
                <button class="btn btn-primary" type="submit"><i class="fas fa-search"></i></button>
                @if($busca !== '' || $de || $ate)<a class="btn btn-secondary" href="{{ route('conexoes.index') }}">Limpar</a>@endif
            </form>
        </div>
        <div class="card-body" style="overflow-x:auto;">
            <table class="table" style="font-size:13px;">
                <thead><tr><th>Cliente / login</th><th>IPv4</th><th>IPv6 (bloco)</th><th>MAC</th><th>Conectou</th><th>Desconectou</th><th>Tempo</th><th>Baixou / Enviou</th></tr></thead>
                <tbody>
                @forelse($conexoes as $c)
                    @php $fim = $c->fim ?? now(); $seg = (int) abs($c->inicio->diffInSeconds($fim)); @endphp
                    <tr>
                        <td>@if($c->cliente)<a href="{{ route('clientes.edit', $c->cliente_id) }}">{{ $c->cliente->nome }}</a><br>@endif<small style="color:#64748b;">{{ $c->login }}</small></td>
                        <td><code>{{ $c->ipv4 ?: '-' }}</code></td>
                        <td style="max-width:220px;word-break:break-all;"><code style="font-size:11px;">{{ $c->ipv6_prefixo ? str_replace(',', ' ', $c->ipv6_prefixo) : '-' }}</code></td>
                        <td><small>{{ $c->mac ?: '-' }}</small></td>
                        <td style="white-space:nowrap;">{{ $c->inicio->copy()->timezone($tz)->format('d/m/Y H:i:s') }}@if($c->origem === 'lista')<br><small style="color:#94a3b8;" title="Horário calculado pelo tempo de conexão informado na lista do RB">aprox.</small>@endif</td>
                        <td style="white-space:nowrap;">
                            @if($c->fim){{ $c->fim->copy()->timezone($tz)->format('d/m/Y H:i:s') }}<br><small style="color:#94a3b8;">{{ \App\Models\Conexao::MOTIVOS[$c->fim_motivo] ?? $c->fim_motivo }}</small>
                            @else<span style="color:#16a34a;font-weight:600;">● conectado</span>@endif
                        </td>
                        <td style="white-space:nowrap;">{{ intdiv($seg, 86400) ? intdiv($seg, 86400) . 'd ' : '' }}{{ gmdate('H:i', $seg % 86400) }}</td>
                        <td style="white-space:nowrap;">{{ $B($c->bytes_down) }} / {{ $B($c->bytes_up) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" style="text-align:center;color:#64748b;padding:24px;">Nenhuma conexão encontrada. O sistema lê o RB sozinho a cada minuto.</td></tr>
                @endforelse
                </tbody>
            </table>
            @include('partials.paginacao', ['p' => $conexoes])
        </div>
    </div>
@endsection
