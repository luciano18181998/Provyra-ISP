@extends('layouts.app')

@section('title', 'Quem era?')
@section('page-title', 'Quem era? (IP + data/hora)')

@section('content')
    @include('conexoes._abas')
    @php $tz = \App\Services\ConexaoService::TZ; @endphp

    <div class="card">
        <div class="card-body" style="padding:16px 20px;">
            <form method="POST" action="{{ route('conexoes.quem_era') }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
                @csrf
                <label style="flex:2 1 240px;">IP (público, privado ou IPv6)
                    <input class="form-control" name="ip" required maxlength="60" value="{{ old('ip', request('ip')) }}" placeholder="203.0.113.10 ou 2804:...">
                </label>
                <label style="flex:1 1 110px;">Porta de origem
                    <input class="form-control" type="number" name="porta" min="1" max="65535" value="{{ old('porta') }}" placeholder="ex.: 5000">
                </label>
                <label style="flex:1 1 200px;">Data e hora (Brasília)
                    <input class="form-control" type="datetime-local" step="1" name="quando" required value="{{ old('quando') }}">
                </label>
                <label style="flex:1 1 120px;">Margem (min)
                    <input class="form-control" type="number" name="tolerancia" min="0" max="120" value="{{ old('tolerancia', 0) }}">
                </label>
                <button class="btn btn-primary" type="submit"><i class="fas fa-search"></i> Procurar</button>
            </form>
            <small style="color:#64748b;display:block;margin-top:8px;">
                IP público do CGNAT precisa da <strong>porta</strong> (o ofício costuma trazer "IP:porta"). Atenção ao fuso: se o pedido vier em UTC/GMT, subtraia 3 horas.
                Toda busca fica registrada com o nome de quem buscou.
            </small>
        </div>
    </div>

    @if($erro)
        <div class="alert alert-danger" style="margin-top:16px;">{{ $erro }}</div>
    @endif

    @if($resultado)
        <div class="card" style="margin-top:16px;">
            <div class="card-body" style="padding:16px 20px;">
                <h4 style="margin-top:0;">Resultado</h4>
                <p style="margin:0 0 8px;">
                    <strong>{{ $resultado['tipo'] }}</strong> {{ $resultado['ip'] }}@if($resultado['porta']):{{ $resultado['porta'] }}@endif
                    em <strong>{{ $resultado['quando']->copy()->timezone($tz)->format('d/m/Y H:i:s') }}</strong> (Brasília)
                    @if($resultado['regra'])
                        <br>→ CGNAT: a porta {{ $resultado['porta'] }} pertence ao IP privado <strong>{{ $resultado['privado'] }}</strong> (portas {{ $resultado['portas'][0] }}–{{ $resultado['portas'][1] }})
                    @endif
                </p>
                @foreach($resultado['avisos'] as $a)<div class="alert alert-warning" style="padding:6px 10px;margin:6px 0;">{{ $a }}</div>@endforeach

                @forelse($resultado['conexoes'] as $c)
                    <div style="border:1px solid #e2e8f0;border-radius:8px;padding:10px 14px;margin-top:8px;">
                        <div style="font-size:16px;font-weight:600;">{{ $c->cliente->nome ?? 'Cliente não cadastrado' }}</div>
                        <div style="font-size:13px;line-height:1.7;">
                            @if($c->cliente)CPF/CNPJ: {{ $c->cliente->cpf ?: '-' }} · Telefone: {{ $c->cliente->telefone ?: '-' }}<br>
                                Endereço: {{ trim(($c->cliente->rua ?? '') . ', ' . ($c->cliente->numero_casa ?? '') . ' - ' . ($c->cliente->bairro ?? '') . ' - ' . ($c->cliente->cidade ?? '') . '/' . ($c->cliente->uf ?? ''), ' ,-/') ?: '-' }}<br>@endif
                            Login PPPoE: <strong>{{ $c->login }}</strong> · IPv4: {{ $c->ipv4 ?: '-' }} · MAC: {{ $c->mac ?: '-' }}<br>
                            @if($c->ipv6_prefixo)IPv6: <code>{{ str_replace(',', ' ', $c->ipv6_prefixo) }}</code><br>@endif
                            Conexão: de <strong>{{ $c->inicio->copy()->timezone($tz)->format('d/m/Y H:i:s') }}</strong>
                            até <strong>{{ $c->fim ? $c->fim->copy()->timezone($tz)->format('d/m/Y H:i:s') : 'agora (ainda conectado)' }}</strong>
                        </div>
                    </div>
                @empty
                    <div class="alert alert-secondary" style="margin-top:8px;">Nenhuma conexão encontrada com esse endereço nesse horário{{ $resultado['privado'] && $resultado['regra'] ? ' (IP privado ' . $resultado['privado'] . ')' : '' }}.</div>
                @endforelse
                <button class="btn btn-secondary btn-sm" style="margin-top:10px;" onclick="window.print()"><i class="fas fa-print"></i> Imprimir</button>
            </div>
        </div>
    @endif

    <div class="card" style="margin-top:16px;">
        <div class="card-body" style="padding:16px 20px;overflow-x:auto;">
            <h4 style="margin-top:0;">Últimas buscas</h4>
            <table class="table" style="font-size:12px;">
                <thead><tr><th>Quando</th><th>Quem buscou</th><th>Consulta</th><th>Resultado</th></tr></thead>
                <tbody>
                @forelse($buscas as $b)
                    @php $q = json_decode($b->consulta, true) ?: []; @endphp
                    <tr><td style="white-space:nowrap;">{{ $b->created_at?->timezone($tz)->format('d/m/Y H:i') }}</td><td>{{ $b->user_nome }}</td>
                        <td>{{ $q['ip'] ?? '' }}{{ !empty($q['porta']) ? ':' . $q['porta'] : '' }} @ {{ $q['quando'] ?? '' }}</td><td>{{ $b->resultado }}</td></tr>
                @empty
                    <tr><td colspan="4" style="color:#64748b;">Nenhuma busca ainda.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
