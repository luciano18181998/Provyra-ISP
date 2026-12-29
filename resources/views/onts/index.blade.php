@extends('layouts.app')

@section('title', 'ONTs (TR-069)')
@section('page-title', 'ONTs (TR-069)')

@section('content')
    @if(session('success'))<div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>@endif

    @if(!$config->ativo)
        <div class="alert alert-danger">
            TR-069 desligado.
            @if((auth()->user()->nivel ?? '') === 'Administrador')<a href="{{ route('tr069.config.index') }}">Configurar o GenieACS</a>.@else Peça ao Administrador para configurar.@endif
        </div>
    @elseif($config->ultimo_erro)
        <div class="alert alert-danger">Última leitura do GenieACS falhou: {{ $config->ultimo_erro }}</div>
    @endif

    @php
        $cor = ['bom' => '#16a34a', 'atencao' => '#f59e0b', 'ruim' => '#dc3545'];
        $intervalo = (int) $config->intervalo_inform;
    @endphp

    <div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:16px;">
        @foreach([['Total', $resumo['total'], '#2563eb', ''], ['Online', $resumo['online'], '#16a34a', 'online'],
                  ['Offline', $resumo['total'] - $resumo['online'], '#64748b', 'offline'], ['Sinal ruim (< -27 dBm)', $resumo['ruim'], '#dc3545', 'sinal_ruim'],
                  ['Sem cliente', $resumo['sem_cliente'], '#f59e0b', 'sem_cliente']] as [$t, $v, $c, $f])
            <a href="{{ route('onts.index', $f ? ['filtro' => $f] : []) }}" class="card" style="flex:1 1 150px;padding:12px 16px;border-left:4px solid {{ $c }};text-decoration:none;color:inherit;{{ $filtro === $f ? 'background:#f8fafc;' : '' }}">
                <div style="font-size:13px;color:#64748b;">{{ $t }}</div><div style="font-size:22px;font-weight:bold;">{{ $v }}</div>
            </a>
        @endforeach
    </div>

    <div class="card">
        <div class="card-header" style="display:flex;flex-wrap:wrap;gap:8px;justify-content:space-between;align-items:center;">
            <form method="GET" style="display:flex;gap:8px;flex:1 1 300px;">
                <input type="hidden" name="filtro" value="{{ $filtro }}">
                <input class="form-control" name="busca" value="{{ $busca }}" placeholder="Cliente, serial, usuário PPPoE, IP, modelo ou Wi-Fi">
                <button class="btn btn-primary" type="submit"><i class="fas fa-search"></i></button>
                @if($busca !== '' || $filtro !== '')<a class="btn btn-secondary" href="{{ route('onts.index') }}">Limpar</a>@endif
            </form>
            <div style="font-size:13px;color:#64748b;">
                @if($config->sincronizado_em) Atualizado {{ $config->sincronizado_em->timezone('America/Sao_Paulo')->format('d/m H:i') }} (automático a cada 5 min) @endif
                <form method="POST" action="{{ route('onts.sincronizar') }}" style="display:inline;">@csrf
                    <button class="btn btn-sm btn-secondary" type="submit" @disabled(!$config->ativo)><i class="fas fa-sync-alt"></i> Ler agora</button>
                </form>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Status</th><th>Cliente</th><th>ONT</th><th>PPPoE / IP</th><th>Sinal RX</th><th>Wi-Fi</th><th>Último contato</th><th></th></tr></thead>
                <tbody>
                @forelse($onts as $o)
                    @php $on = $o->online($intervalo); $q = $o->qualidadeSinal(); @endphp
                    <tr>
                        <td><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:{{ $on ? '#16a34a' : '#94a3b8' }};"></span> {{ $on ? 'Online' : 'Offline' }}</td>
                        <td>{!! $o->cliente ? e($o->cliente->nome) : '<span style="color:#f59e0b;">sem cliente</span>' !!}</td>
                        <td>{{ $o->fabricante }} {{ $o->modelo }}<br><small style="color:#64748b;">{{ $o->serial }}</small></td>
                        <td>{{ $o->pppoe_usuario ?? '-' }}<br><small style="color:#64748b;">{{ $o->ip_wan }}</small></td>
                        <td>@if($q)<strong style="color:{{ $cor[$q] }};">{{ number_format($o->sinalMostrado(), 2, ',', '.') }} dBm</strong>@if($onu = $o->onuDoSinal())<br><small style="color:#64748b;">pela OLT · PON {{ $onu->pon }}/{{ $onu->onu }}</small>@endif @else - @endif</td>
                        <td><small>{{ \Illuminate\Support\Str::limit($o->ssids, 40) ?: '-' }}</small></td>
                        <td>{{ $o->ultimo_inform ? $o->ultimo_inform->timezone('America/Sao_Paulo')->format('d/m H:i') : '-' }}</td>
                        <td><a class="btn btn-sm btn-primary" href="{{ route('onts.show', $o->id) }}"><i class="fas fa-cog"></i> Gerenciar</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center">Nenhuma ONT {{ $busca || $filtro ? 'encontrada' : 'lida do GenieACS ainda' }}.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($onts->lastPage() > 1)
            <div style="display:flex;gap:6px;justify-content:center;flex-wrap:wrap;margin:12px 0;">
                @for($pg = 1; $pg <= $onts->lastPage(); $pg++)
                    <a class="btn btn-sm {{ $pg == $onts->currentPage() ? 'btn-primary' : 'btn-secondary' }}" href="{{ $onts->url($pg) }}">{{ $pg }}</a>
                @endfor
            </div>
        @endif
    </div>
    <p style="font-size:12px;color:#64748b;margin-top:8px;">Sinal: verde ≥ -25 dBm (bom), amarelo -25 a -27 (atenção), vermelho &lt; -27 (ruim).</p>
@endsection
