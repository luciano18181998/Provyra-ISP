@extends('layouts.app')

@section('title', 'Consumo')
@section('page-title', 'Consumo de internet')

@section('content')
    @include('conexoes._abas')
    @php
        $B = fn ($b) => \App\Services\ConexaoService::bytes($b);
        $max = max(1, collect($barras)->map(fn ($v) => max($v[0], $v[1]))->max());
        $totDown = collect($barras)->sum(fn ($v) => $v[0]);
        $totUp = collect($barras)->sum(fn ($v) => $v[1]);
    @endphp

    <div class="card">
        <div class="card-header">
            <form method="GET" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                <select class="form-control" name="cliente_id" style="flex:1 1 220px;">
                    <option value="">Todos os clientes</option>
                    @foreach($clientes as $c)<option value="{{ $c->id }}" @selected($clienteId === $c->id)>{{ $c->nome }}</option>@endforeach
                </select>
                <select class="form-control" name="login" style="flex:1 1 160px;">
                    <option value="">Todos os logins</option>
                    @foreach($logins as $l)<option value="{{ $l }}" @selected($login === $l)>{{ $l }}</option>@endforeach
                </select>
                <select class="form-control" name="modo" style="flex:0 1 170px;">
                    <option value="dia" @selected($modo === 'dia')>Por dia (30 dias)</option>
                    <option value="hora" @selected($modo === 'hora')>Por hora (num dia)</option>
                </select>
                <input type="date" class="form-control" name="dia" value="{{ $dia }}" style="flex:0 1 160px;" title="Dia (para o modo por hora)">
                <button class="btn btn-primary" type="submit">Ver</button>
            </form>
        </div>
        <div class="card-body" style="padding:16px 20px;">
            <div style="display:flex;gap:20px;flex-wrap:wrap;margin-bottom:12px;font-size:14px;">
                <div><span style="display:inline-block;width:12px;height:12px;background:#2563eb;border-radius:2px;"></span> Baixou (download): <strong>{{ $B($totDown) }}</strong></div>
                <div><span style="display:inline-block;width:12px;height:12px;background:#f59e0b;border-radius:2px;"></span> Enviou (upload): <strong>{{ $B($totUp) }}</strong></div>
                <div style="color:#64748b;">{{ $modo === 'hora' ? 'Dia ' . \Carbon\Carbon::parse($dia)->format('d/m/Y') . ', hora a hora (Brasília)' : 'Últimos 30 dias' }}</div>
            </div>
            <div style="display:flex;align-items:flex-end;gap:3px;height:240px;border-bottom:1px solid #cbd5e1;padding-top:10px;overflow-x:auto;">
                @foreach($barras as $rot => [$d, $u])
                    <div style="flex:1 0 18px;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%;" title="{{ $rot }} — baixou {{ $B($d) }}, enviou {{ $B($u) }}">
                        <div style="display:flex;align-items:flex-end;gap:1px;height:100%;width:100%;justify-content:center;">
                            <div style="width:45%;background:#2563eb;border-radius:2px 2px 0 0;height:{{ round($d / $max * 100, 1) }}%;min-height:{{ $d ? 2 : 0 }}px;"></div>
                            <div style="width:45%;background:#f59e0b;border-radius:2px 2px 0 0;height:{{ round($u / $max * 100, 1) }}%;min-height:{{ $u ? 2 : 0 }}px;"></div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div style="display:flex;gap:3px;overflow-x:auto;">
                @foreach($barras as $rot => $v)<div style="flex:1 0 18px;font-size:10px;color:#64748b;text-align:center;">{{ $rot }}</div>@endforeach
            </div>
            <small style="color:#64748b;display:block;margin-top:10px;">Passe o mouse sobre a barra para ver os valores. O consumo é somado a cada 5 minutos pela lista que o RB manda.</small>
        </div>
    </div>
@endsection
