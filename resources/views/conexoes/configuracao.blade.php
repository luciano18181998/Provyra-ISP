@extends('layouts.app')

@section('title', 'Configurar RB')
@section('page-title', 'Registro de conexões — configurar o RB')

@section('content')
    @include('conexoes._abas')
    @php $tz = \App\Services\ConexaoService::TZ; $pre = 'background:#0f172a;color:#e2e8f0;padding:12px;border-radius:6px;font-size:12px;white-space:pre-wrap;word-break:break-all;max-height:320px;overflow:auto;'; @endphp

    @if($mikrotiks->isEmpty())
        <div class="alert alert-warning">Cadastre o RB em <a href="{{ route('mikrotiks.index') }}">MikroTiks</a> primeiro.</div>
    @else
        <div class="card"><div class="card-body" style="padding:16px 20px;">
            <form method="GET" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <strong>RB:</strong>
                <select class="form-control" name="mk" onchange="this.form.submit()" style="width:auto;">
                    @foreach($mikrotiks as $m)<option value="{{ $m->id }}" @selected($mk && $mk->id === $m->id)>{{ $m->nome }}</option>@endforeach
                </select>
                <span style="font-size:13px;color:#64748b;">Último aviso: {{ $mk->ultimo_evento_em ? \Carbon\Carbon::parse($mk->ultimo_evento_em)->timezone($tz)->format('d/m/Y H:i:s') : 'nunca' }} · Última lista: {{ $mk->ultima_lista_em ? \Carbon\Carbon::parse($mk->ultima_lista_em)->timezone($tz)->format('d/m/Y H:i:s') : 'nunca' }}</span>
            </form>
            <form method="POST" action="{{ route('conexoes.token', $mk->id) }}" style="margin-top:10px;" onsubmit="return {{ $token ? "confirm('Gerar um token novo? O atual para de funcionar e você precisa trocar nos 3 scripts do RB.')" : 'true' }}">
                @csrf
                <button class="btn {{ $token ? 'btn-secondary' : 'btn-primary' }}" type="submit"><i class="fas fa-key"></i> {{ $token ? 'Gerar token novo' : 'Gerar token deste RB' }}</button>
                <small style="color:#64748b;">O token identifica o RB. Ele vai dentro dos scripts (não compartilhe).</small>
            </form>
        </div></div>

        @if($token)
            @php $s = \App\Services\ConexaoService::scriptsRb($url, $token); @endphp
            <div class="card" style="margin-top:16px;"><div class="card-body" style="padding:16px 20px;">
                <h4 style="margin-top:0;">1. Perfil PPP → aba Scripts → <em>On Up</em></h4>
                <p style="font-size:13px;color:#64748b;margin:0 0 6px;">Em <strong>PPP → Profiles</strong>, abra o perfil usado pelos clientes (faça em todos os perfis de plano). Substitui o script atual (já inclui os mesmos <code>:log</code> de PPPOE-UP e IPV6-PD). Se quiser manter o aviso para o outro sistema, deixe a linha dele no final.</p>
                <pre style="{{ $pre }}">{{ $s['up'] }}</pre>
                <h4>2. Mesmo perfil → <em>On Down</em></h4>
                <pre style="{{ $pre }}">{{ $s['down'] }}</pre>
                <h4>3. System → Scripts → novo script com o nome <code>provyra-lista</code></h4>
                <p style="font-size:13px;color:#64748b;margin:0 0 6px;">Marque as permissões read, write, policy e test. Cole o texto abaixo em <em>Source</em>.</p>
                <pre style="{{ $pre }}">{{ $s['lista'] }}</pre>
                <h4>4. Agendar de 5 em 5 minutos (cole no Terminal)</h4>
                <pre style="{{ $pre }}">{{ $s['agendador'] }}</pre>
                <p style="font-size:13px;margin:8px 0 0;">Para testar na hora: <code>/system script run provyra-lista</code> e veja se "Última lista" acima mudou (atualize a página).</p>
            </div></div>
        @endif
    @endif

    @php
        $tzv = \App\Services\ConexaoService::TZ;
        $lbl = 'font-size:12px;color:#475569;display:flex;flex-direction:column;gap:2px;';
        $vig = fn ($d) => $d ? $d->copy()->timezone($tzv)->format('d/m/Y H:i') : 'desde o início';
    @endphp
    <div id="secao-nat"></div>

    {{-- ===================== Aplicar no RB ===================== --}}
    <div class="card" style="margin-top:16px;"><div class="card-body" style="padding:16px 20px;">
        <h4 style="margin-top:0;"><i class="fas fa-network-wired"></i> NAT no RB (CGNAT + IP fixo + portas)</h4>
        <p style="font-size:13px;margin:0 0 8px;">Monte as regras abaixo e depois aplique no RB. O script apaga só as regras com comentário <code>provyra</code> e cria de novo, então suas outras regras não são tocadas.</p>
        <div class="alert alert-warning" style="font-size:13px;padding:8px 12px;">
            <strong>Antes da 1ª vez:</strong> faça backup (<code>/export file=antes-provyra</code>) e <strong>desative suas regras antigas de CGNAT/masquerade</strong> dos clientes. Senão elas pegam o tráfego antes e o "Quem era?" fica errado.
            Aplique fora do horário de pico: as conexões novas ficam alguns segundos sem NAT enquanto as regras são recriadas.
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:8px;">
            <a class="btn btn-primary" href="{{ route('conexoes.nat.script') }}"><i class="fas fa-download"></i> Baixar script (.rsc)</a>
            <button class="btn btn-secondary" type="button" onclick="var d=document.getElementById('nat-previa');d.style.display=d.style.display==='none'?'block':'none';"><i class="fas fa-eye"></i> Ver script</button>
        </div>
        <pre id="nat-previa" style="{{ $pre }}display:none;margin-top:10px;max-height:420px;">{{ $nat->script() }}</pre>
        @if($token)
            <p style="font-size:13px;margin:12px 0 4px;"><strong>Ou rode no Terminal do RB</strong> (ele baixa do site e aplica):</p>
            <pre style="{{ $pre }}">/tool fetch url="{{ $urlNat }}" http-header-field="X-Token: {{ $token }}" dst-path=provyra-nat.rsc
:delay 2s
/import file-name=provyra-nat.rsc</pre>
        @else
            <p style="font-size:13px;color:#64748b;margin-top:8px;">Gere o token do RB (acima) para aparecer o comando que baixa e aplica direto no RB.</p>
        @endif
    </div></div>

    {{-- ===================== CGNAT ===================== --}}
    <div class="card" style="margin-top:16px;"><div class="card-body" style="padding:16px 20px;overflow-x:auto;">
        <h4 style="margin-top:0;">Regras de CGNAT (em uso)</h4>
        <table class="table" style="font-size:13px;">
            <thead><tr><th>IP público</th><th>IPs privados</th><th>Portas por IP</th><th>Faixa de portas</th><th>Vale desde</th><th></th></tr></thead>
            <tbody>
            @forelse($regras as $r)
                @php $ult = long2ip(ip2long($r->privado_inicio) + ($r->quantidade - 1) * $r->passo); @endphp
                <tr><td><strong>{{ $r->ip_publico }}</strong>@if($r->observacao)<br><small style="color:#64748b;">{{ $r->observacao }}</small>@endif</td>
                    <td>{{ $r->quantidade }} IP{{ $r->quantidade > 1 ? 's' : '' }}: {{ $r->privado_inicio }}{{ $r->quantidade > 1 ? ' até ' . $ult : '' }}{{ $r->passo > 1 ? ' (de ' . $r->passo . ' em ' . $r->passo . ')' : '' }}</td>
                    <td>{{ $r->portas_por_ip }}</td><td>{{ $r->porta_inicio }} – {{ $r->portaFim() }}</td>
                    <td style="white-space:nowrap;">{{ $vig($r->vigente_de) }}</td>
                    <td style="white-space:nowrap;">
                        <a class="btn btn-secondary btn-sm" href="{{ route('conexoes.configuracao', ['editar_regra' => $r->id, 'secao' => 'nat']) }}">Editar</a>
                        <form method="POST" action="{{ route('conexoes.nat.regra.encerrar', $r->id) }}" style="display:inline;" onsubmit="return confirm('Encerrar a regra do {{ $r->ip_publico }}? Ela fica no histórico para o Quem era?.')">@csrf<button class="btn btn-danger btn-sm" type="submit">Encerrar</button></form>
                    </td></tr>
            @empty
                <tr><td colspan="6" style="color:#64748b;">Nenhuma regra de CGNAT em uso.</td></tr>
            @endforelse
            </tbody>
        </table>

        @php $f = $editarRegra; @endphp
        <form method="POST" action="{{ route('conexoes.nat.regra') }}" style="border:1px solid {{ $f ? '#2563eb' : '#e2e8f0' }};border-radius:8px;padding:12px;">
            @csrf
            @if($f)<input type="hidden" name="id" value="{{ $f->id }}">@endif
            <strong>{{ $f ? 'Editar regra do ' . $f->ip_publico . ' (a antiga é encerrada agora e fica no histórico)' : 'Nova regra de CGNAT' }}</strong>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px;margin-top:8px;">
                <label style="{{ $lbl }}">IP público<input class="form-control" name="ip_publico" required value="{{ old('ip_publico', $f->ip_publico ?? '') }}" placeholder="203.0.113.10"></label>
                <label style="{{ $lbl }}">1º IP privado<input class="form-control" name="privado_inicio" required value="{{ old('privado_inicio', $f->privado_inicio ?? '') }}" placeholder="100.64.1.0"></label>
                <label style="{{ $lbl }}">Quantidade de IPs<input class="form-control nat-calc" type="number" min="1" max="4096" name="quantidade" required value="{{ old('quantidade', $f->quantidade ?? 64) }}"></label>
                <label style="{{ $lbl }}">De quanto em quanto<input class="form-control" type="number" min="1" max="256" name="passo" required value="{{ old('passo', $f->passo ?? 1) }}" title="1 = seguidos (.0, .1, .2...); 4 = .0, .4, .8..."></label>
                <label style="{{ $lbl }}">Porta inicial<input class="form-control nat-calc" type="number" min="1" max="65535" name="porta_inicio" required value="{{ old('porta_inicio', $f->porta_inicio ?? 1024) }}"></label>
                <label style="{{ $lbl }}">Portas por IP<input class="form-control nat-calc" type="number" min="1" max="64512" name="portas_por_ip" required value="{{ old('portas_por_ip', $f->portas_por_ip ?? 1008) }}"></label>
                <label style="{{ $lbl }}grid-column:span 2;">Observação<input class="form-control" name="observacao" maxlength="200" value="{{ old('observacao', $f->observacao ?? '') }}"></label>
            </div>
            <small id="nat-dica" style="color:#64748b;display:block;margin-top:6px;"></small>
            <div style="margin-top:8px;"><button class="btn btn-primary" type="submit">{{ $f ? 'Salvar alteração' : 'Adicionar regra' }}</button>
                @if($f)<a class="btn btn-secondary" href="{{ route('conexoes.configuracao', ['secao' => 'nat']) }}">Cancelar</a>@endif</div>
        </form>
    </div></div>

    {{-- ===================== IP fixo / portas ===================== --}}
    <div class="card" style="margin-top:16px;"><div class="card-body" style="padding:16px 20px;overflow-x:auto;">
        <h4 style="margin-top:0;">IP fixo e redirecionamento de portas (empresas / comércio)</h4>
        <table class="table" style="font-size:13px;">
            <thead><tr><th>Tipo</th><th>Cliente / login</th><th>Regra</th><th>Vale desde</th><th></th></tr></thead>
            <tbody>
            @forelse($excecoes as $e)
                <tr><td>{{ $e->tipo === 'fixo' ? 'IP fixo' : 'Porta' }}</td>
                    <td>{{ $e->cliente->nome ?? '-' }}<br><small style="color:#64748b;">{{ $e->login ?: '-' }}</small></td>
                    <td>{{ $nat->rotulo($e) }}@if($e->observacao)<br><small style="color:#64748b;">{{ $e->observacao }}</small>@endif</td>
                    <td style="white-space:nowrap;">{{ $vig($e->vigente_de) }}</td>
                    <td><form method="POST" action="{{ route('conexoes.nat.excecao.encerrar', $e->id) }}" onsubmit="return confirm('Encerrar? Fica no histórico para o Quem era?.')">@csrf<button class="btn btn-danger btn-sm" type="submit">Encerrar</button></form></td></tr>
            @empty
                <tr><td colspan="5" style="color:#64748b;">Nenhum IP fixo ou porta redirecionada.</td></tr>
            @endforelse
            </tbody>
        </table>

        <form method="POST" action="{{ route('conexoes.nat.excecao') }}" style="border:1px solid #e2e8f0;border-radius:8px;padding:12px;">
            @csrf
            <strong>Adicionar</strong>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px;margin-top:8px;">
                <label style="{{ $lbl }}">Tipo
                    <select class="form-control" name="tipo" id="exc-tipo" onchange="natTipo()">
                        <option value="fixo" @selected(old('tipo') !== 'porta')>IP público fixo</option>
                        <option value="porta" @selected(old('tipo') === 'porta')>Redirecionar porta</option>
                    </select></label>
                <label style="{{ $lbl }}">Login PPPoE<input class="form-control" name="login" list="lista-logins" value="{{ old('login') }}" placeholder="login do cliente"></label>
                <label style="{{ $lbl }}">IP público<input class="form-control" name="ip_publico" required value="{{ old('ip_publico') }}" placeholder="203.0.113.10"></label>
                <label style="{{ $lbl }}">IP privado do cliente<input class="form-control" name="ip_privado" value="{{ old('ip_privado') }}" placeholder="ex.: 10.99.0.10"></label>
                <label style="{{ $lbl }}" class="so-porta">Protocolo
                    <select class="form-control" name="protocolo"><option value="tcp+udp">TCP e UDP</option><option value="tcp" @selected(old('protocolo') === 'tcp')>TCP</option><option value="udp" @selected(old('protocolo') === 'udp')>UDP</option></select></label>
                <label style="{{ $lbl }}" class="so-porta">Porta (ou inicial)<input class="form-control" type="number" min="1" max="65535" name="porta_ini" value="{{ old('porta_ini') }}"></label>
                <label style="{{ $lbl }}" class="so-porta">Porta final (faixa)<input class="form-control" type="number" min="1" max="65535" name="porta_fim" value="{{ old('porta_fim') }}"></label>
                <label style="{{ $lbl }}" class="so-porta">Porta no cliente (se diferente)<input class="form-control" type="number" min="1" max="65535" name="porta_interna" value="{{ old('porta_interna') }}"></label>
                <label style="{{ $lbl }}grid-column:span 2;">Observação<input class="form-control" name="observacao" maxlength="200" value="{{ old('observacao') }}" placeholder="ex.: câmeras do mercado"></label>
            </div>
            <small style="color:#64748b;display:block;margin-top:6px;" id="exc-dica"></small>
            <button class="btn btn-primary" type="submit" style="margin-top:8px;">Adicionar</button>
        </form>
        <datalist id="lista-logins">@foreach($logins as $lg)<option value="{{ $lg }}">@endforeach</datalist>
    </div></div>

    {{-- ===================== Histórico ===================== --}}
    @if($encerradas->isNotEmpty() || $excEncerradas->isNotEmpty())
        <div class="card" style="margin-top:16px;"><div class="card-body" style="padding:16px 20px;overflow-x:auto;">
            <details><summary style="cursor:pointer;font-weight:600;">Histórico de regras encerradas (usado pelo "Quem era?" para datas antigas)</summary>
                <table class="table" style="font-size:12px;margin-top:8px;">
                    <thead><tr><th>Regra</th><th>Valeu de</th><th>até</th><th>Por</th></tr></thead>
                    <tbody>
                    @foreach($encerradas as $r)
                        <tr><td>CGNAT {{ $r->ip_publico }}: {{ $r->quantidade }} IPs a partir de {{ $r->privado_inicio }} (passo {{ $r->passo }}), {{ $r->portas_por_ip }} portas desde {{ $r->porta_inicio }}</td><td>{{ $vig($r->vigente_de) }}</td><td>{{ $r->vigente_ate->copy()->timezone($tzv)->format('d/m/Y H:i') }}</td><td>{{ $r->alterado_por }}</td></tr>
                    @endforeach
                    @foreach($excEncerradas as $e)
                        <tr><td>{{ $nat->rotulo($e) }}</td><td>{{ $vig($e->vigente_de) }}</td><td>{{ $e->vigente_ate->copy()->timezone($tzv)->format('d/m/Y H:i') }}</td><td>{{ $e->alterado_por }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </details>
        </div></div>
    @endif

    <script>
    function natTipo() {
        var porta = document.getElementById('exc-tipo').value === 'porta';
        document.querySelectorAll('.so-porta').forEach(function (el) { el.style.display = porta ? '' : 'none'; });
        document.getElementById('exc-dica').textContent = porta
            ? 'O cliente precisa de IP privado fixo: o script coloca esse IP no /ppp secret dele. Em IP do CGNAT, use portas abaixo da porta inicial do CGNAT (ex.: abaixo de 1024) ou um IP público livre.'
            : 'IP fixo: com IP privado = NAT 1:1 (todas as portas do IP público vão para o cliente). Sem IP privado = o cliente recebe o IP público direto no PPPoE. O script coloca o IP no /ppp secret (vale quando o cliente reconectar).';
    }
    function natCalc() {
        var q = +document.querySelector('[name=quantidade]').value || 0, pi = +document.querySelector('[name=porta_inicio]').value || 0, pp = +document.querySelector('[name=portas_por_ip]').value || 0;
        var fim = pi + q * pp - 1, el = document.getElementById('nat-dica');
        if (!q || !pi) { el.textContent = ''; return; }
        el.textContent = 'Faixa usada: ' + pi + ' a ' + fim + (fim > 65535 ? ' — passa de 65535! ' : ' · ') + 'Máximo de portas por IP com ' + q + ' IPs: ' + Math.floor((65536 - pi) / q) + '.';
        el.style.color = fim > 65535 ? '#dc3545' : '#64748b';
    }
    document.querySelectorAll('.nat-calc').forEach(function (el) { el.addEventListener('input', natCalc); });
    natTipo(); natCalc();
    @if(request('secao') === 'nat')
        (function () { var alvo = document.getElementById('secao-nat'), pc = document.querySelector('.page-content'); if (alvo && pc) { pc.scrollTop = alvo.getBoundingClientRect().top - pc.getBoundingClientRect().top + pc.scrollTop - 10; } })();
    @endif
    </script>
@endsection
