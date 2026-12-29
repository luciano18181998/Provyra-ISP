@extends('portal.layout')
@section('titulo', 'Minha internet')
@section('conteudo')
    @php
        $B = fn ($b) => \App\Services\ConexaoService::bytes((int) $b);
        $tz = 'America/Sao_Paulo';
        $hora = fn ($d) => $d ? $d->copy()->timezone($tz)->format('d/m/Y H:i') : '-';
    @endphp

    {{-- ============ Aparelho (ONT) ============ --}}
    <div class="card">
        <h2>📡 Seu aparelho</h2>
        @if(!$ont)
            <p class="muted">Não encontramos o aparelho (ONT) da sua conexão no sistema.</p>
        @else
            @php
                $q = $ont->qualidadeSinal();
                $cls = ['bom' => 't-grn', 'atencao' => 't-yel', 'ruim' => 't-red'][$q] ?? 't-gry';
                $txt = ['bom' => 'Sinal bom', 'atencao' => 'Sinal no limite', 'ruim' => 'Sinal ruim: chame o suporte'][$q] ?? 'Sem leitura';
                $totalConectados = \App\Services\Tr069\OntService::totalConectados($redes);
            @endphp
            <div class="grade">
                <div class="box"><small>Sinal da fibra</small>
                    <b>{{ $ont->sinal_rx !== null ? number_format($ont->sinal_rx, 2, ',', '.') . ' dBm' : '-' }}</b><br>
                    <span class="tag {{ $cls }}">{{ $txt }}</span>
                </div>
                <div class="box"><small>Aparelhos no Wi-Fi</small><b>{{ $ontErro ? '-' : $totalConectados }}</b></div>
                <div class="box"><small>Ligado há</small><b>{{ $ont->uptimeTexto() ?? '-' }}</b></div>
            </div>
            <p class="muted" style="margin-top:8px;">
                Sinal ideal: de -8 a -25 dBm. Última leitura: {{ $ont->ultimo_inform ? \Illuminate\Support\Carbon::parse($ont->ultimo_inform)->timezone($tz)->format('d/m/Y H:i') : '-' }}.
            </p>
            @if($ontErro)<div class="msg erro">{{ $ontErro }}</div>@endif

            @foreach($redes as $base => $r)
                <div class="item">
                    <div class="lin">
                        <div><b>📶 {{ $r['ssid'] }}</b> <span class="muted">· {{ $r['banda'] }}</span></div>
                        <span class="tag t-gry">{{ $r['total'] }} conectado(s)</span>
                    </div>
                    @if(!empty($r['conectados']))
                        <div style="margin-top:8px;display:flex;flex-direction:column;gap:6px;">
                            @foreach($r['conectados'] as $a)
                                <div style="display:flex;align-items:center;gap:10px;background:#f8fafc;border-radius:10px;padding:9px 12px;font-size:16px;color:#1e293b;">
                                    <span style="font-size:20px;">📱</span>
                                    <span style="font-weight:600;overflow-wrap:anywhere;">{{ $a['nome'] ?: 'Aparelho sem nome' }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if($podeWifi)
                        <details style="margin-top:8px;">
                            <summary style="cursor:pointer; font-weight:600; color:#2563eb;">Trocar nome ou senha desta rede</summary>
                            <form method="POST" action="{{ route('portal.wifi') }}" onsubmit="return confirm('Confirmar? Os aparelhos conectados vão cair e precisar entrar de novo com a nova senha.')">
                                @csrf
                                <input type="hidden" name="base" value="{{ $base }}">
                                <label>Nome da rede (deixe em branco para manter)</label>
                                <input type="text" name="ssid" maxlength="32" placeholder="{{ $r['ssid'] }}">
                                <label>Senha nova (mín. 8; deixe em branco para manter)</label>
                                <input type="text" name="senha" minlength="8" maxlength="63" autocomplete="off">
                                <button type="submit" class="btn btn-green">Salvar Wi-Fi</button>
                            </form>
                        </details>
                    @endif
                </div>
            @endforeach
            @if(!$podeWifi && $redes)
                <p class="muted" style="margin-top:8px;">Para trocar o nome ou a senha do Wi-Fi, fale com o suporte.</p>
            @endif
        @endif
    </div>

    {{-- ============ Conexão ============ --}}
    <div class="card">
        <h2>🌐 Conexão</h2>
        @if($atual)
            <div class="grade">
                <div class="box"><small>Situação</small><span class="tag t-grn">Conectado</span></div>
                <div class="box"><small>Conectado desde</small><b style="font-size:15px;">{{ $hora($atual->inicio) }}</b></div>
                <div class="box"><small>IP</small><b style="font-size:15px;">{{ $atual->ipv4 ?: '-' }}</b>
                    @if($atual->ipv6_prefixo)<br><span class="muted" style="word-break:break-all;">{{ $atual->ipv6_prefixo }}</span>@endif
                </div>
                <div class="box"><small>Usado nesta conexão</small><b style="font-size:15px;">⬇ {{ $B($atual->bytes_down) }}</b><br><span class="muted">⬆ {{ $B($atual->bytes_up) }}</span></div>
            </div>
        @else
            <p class="muted">{{ $pppoe ? 'Sem conexão registrada no momento.' : 'Sua conexão ainda não está cadastrada no sistema.' }}</p>
        @endif

        @if($historico->isNotEmpty())
            <details style="margin-top:12px;">
                <summary style="cursor:pointer; font-weight:600; color:#2563eb;">Últimas conexões (IP e horário)</summary>
                <table style="margin-top:8px;">
                    <thead><tr><th>Início</th><th>Fim</th><th>IP</th><th class="esconde-cel">Uso</th></tr></thead>
                    <tbody>
                    @foreach($historico as $h)
                        <tr>
                            <td>{{ $hora($h->inicio) }}</td>
                            <td>{{ $h->fim ? $hora($h->fim) : 'agora' }}</td>
                            <td style="word-break:break-all;">{{ $h->ipv4 ?: '-' }}</td>
                            <td class="esconde-cel">{{ $B($h->bytes_down + $h->bytes_up) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </details>
        @endif
    </div>

    {{-- ============ Consumo ============ --}}
    @php
        $graf = function (array $barras) {
            $somas = array_values(array_map(fn ($x) => $x[0] + $x[1], $barras));
            $max = max(1, $somas ? max($somas) : 0);
            return [$max, array_sum(array_map(fn ($x) => $x[0], $barras)), array_sum(array_map(fn ($x) => $x[1], $barras))];
        };
        [$maxD, $totDown, $totUp] = $graf($porDia);
        [$maxH, $hDown, $hUp] = $graf($porHora);
        $nDia = count($porDia);
    @endphp
    <div class="card">
        <h2>📊 Consumo dos últimos 30 dias</h2>
        <p class="muted">Total: ⬇ {{ $B($totDown) }} baixados · ⬆ {{ $B($totUp) }} enviados</p>
        <div class="barras">
            @foreach($porDia as $rot => [$d, $u])
                <div class="b" title="{{ $rot }}: ⬇ {{ $B($d) }} ⬆ {{ $B($u) }}">
                    <div class="u" style="height: {{ round($u / $maxD * 100, 2) }}%"></div>
                    <div class="d" style="height: {{ round($d / $maxD * 100, 2) }}%"></div>
                </div>
            @endforeach
        </div>
        <div class="rotulos">
            @foreach(array_keys($porDia) as $i => $rot)<span>{{ $i % 5 === 0 || $i === $nDia - 1 ? $rot : '' }}</span>@endforeach
        </div>
        <p class="muted"><span style="color:#2563eb;">■</span> baixado &nbsp; <span style="color:#93c5fd;">■</span> enviado · toque/passe o dedo nas barras para ver o dia</p>
    </div>

    <div class="card">
        <h2>🕐 Consumo por hora</h2>
        <form method="GET" action="{{ route('portal.internet') }}" style="display:flex; gap:8px; align-items:center;">
            <input type="date" name="dia" value="{{ $dia }}" max="{{ now('America/Sao_Paulo')->toDateString() }}" style="padding:10px; border:1px solid #cbd5e1; border-radius:10px; font-size:15px;">
            <button type="submit" class="btn btn-sm" style="margin:0;">Ver</button>
        </form>
        <p class="muted">{{ \Illuminate\Support\Carbon::parse($dia)->format('d/m/Y') }}: ⬇ {{ $B($hDown) }} · ⬆ {{ $B($hUp) }}</p>
        <div class="barras">
            @foreach($porHora as $rot => [$d, $u])
                <div class="b" title="{{ $rot }}: ⬇ {{ $B($d) }} ⬆ {{ $B($u) }}">
                    <div class="u" style="height: {{ round($u / $maxH * 100, 2) }}%"></div>
                    <div class="d" style="height: {{ round($d / $maxH * 100, 2) }}%"></div>
                </div>
            @endforeach
        </div>
        <div class="rotulos">
            @foreach(array_keys($porHora) as $i => $rot)<span>{{ $i % 3 === 0 ? $rot : '' }}</span>@endforeach
        </div>
    </div>
@endsection
