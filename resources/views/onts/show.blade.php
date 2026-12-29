@extends('layouts.app')

@section('title', 'ONT ' . $ont->serial)
@section('page-title', 'ONT ' . $ont->serial)

@section('content')
    <style>.ont-grade > .card { min-width: 0; } #selectClienteOnt { overflow: hidden; }</style>
    @if(session('success'))<div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $e){{ $e }}<br>@endforeach</div>@endif
    @if($erro)<div class="alert alert-danger">{{ $erro }}</div>@endif

    @php
        $on = $ont->online(); $q = $ont->qualidadeSinal();
        $cor = ['bom' => '#16a34a', 'atencao' => '#f59e0b', 'ruim' => '#dc3545'];
        $box = 'border:1px solid #e2e8f0;border-radius:8px;padding:14px;margin-bottom:12px;';
    @endphp

    <p><a href="{{ route('onts.index') }}" class="btn btn-sm btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a></p>

    <div class="ont-grade" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;">
        <div class="card"><div class="card-body" style="padding:16px 20px;">
            <h3 style="margin-top:0;">
                <span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:{{ $on ? '#16a34a' : '#94a3b8' }};"></span>
                {{ $on ? 'Online' : 'Offline' }}
            </h3>
            <table class="table" style="margin:0;">
                <tr><th>Sinal RX</th><td>@if($q)<strong style="color:{{ $cor[$q] }};font-size:18px;">{{ number_format($ont->sinalMostrado(), 2, ',', '.') }} dBm</strong>@if($onu = $ont->onuDoSinal())<br><small style="color:#64748b;">lido pela OLT, na ONU {{ $onu->serial }} (PON {{ $onu->pon }}, posição {{ $onu->onu }}). Este aparelho não informa sinal próprio.</small>@endif @else não informado pela ONT @endif</td></tr>
                <tr><th>Sinal TX</th><td>{{ ($tx = $ont->sinal_tx ?? $ont->onuDoSinal()?->sinal_tx) !== null ? number_format($tx, 2, ',', '.') . ' dBm' : '-' }}</td></tr>
                <tr><th>Equipamento</th><td>{{ $ont->fabricante }} {{ $ont->modelo }}</td></tr>
                <tr><th>Serial</th><td>{{ $ont->serial }}</td></tr>
                <tr><th>Firmware</th><td>{{ $ont->firmware ?? '-' }}</td></tr>
                <tr><th>PPPoE</th><td>{{ $ont->pppoe_usuario ?? '-' }}</td></tr>
                <tr><th>IP WAN</th><td>{{ $ont->ip_wan ?? '-' }}</td></tr>
                <tr><th>Ligada há</th><td>{{ $ont->uptimeTexto() ?? '-' }}</td></tr>
                <tr><th>Último contato</th><td>{{ $ont->ultimo_inform ? $ont->ultimo_inform->timezone('America/Sao_Paulo')->format('d/m/Y H:i:s') : '-' }}</td></tr>
            </table>
        </div></div>

        <div class="card"><div class="card-body" style="padding:16px 20px;">
            <h4 style="margin-top:0;">Cliente</h4>
            @if($ont->cliente)
                <p><a href="{{ route('clientes.edit', $ont->cliente->id) }}"><strong>{{ $ont->cliente->nome }}</strong></a>
                    <small style="color:#64748b;">({{ $ont->vinculo_manual ? 'ligada manualmente' : 'ligada pelo usuário PPPoE' }})</small></p>
            @else
                <p style="color:#f59e0b;">Sem cliente. A ligação é automática quando o usuário PPPoE da ONT existe no cadastro.</p>
            @endif
            @php
                $fmtDoc = function ($d) {
                    $n = preg_replace('/\D/', '', (string) $d);
                    if (strlen($n) === 11) return substr($n,0,3).'.'.substr($n,3,3).'.'.substr($n,6,3).'-'.substr($n,9);
                    if (strlen($n) === 14) return substr($n,0,2).'.'.substr($n,2,3).'.'.substr($n,5,3).'/'.substr($n,8,4).'-'.substr($n,12);
                    return $n;
                };
            @endphp
            <input type="search" id="buscaClienteOnt" class="form-control" style="margin-bottom:6px;" autocomplete="off"
                   placeholder="Buscar por nome, CPF/CNPJ ou usuário PPPoE (ex.: {{ $ont->pppoe_usuario ?: 'joao' }})">
            <form method="POST" action="{{ route('onts.vincular', $ont->id) }}" style="display:flex;gap:6px;max-width:100%;">
                @csrf
                <select name="cliente_id" id="selectClienteOnt" class="form-control" style="flex:1 1 auto;min-width:0;width:100%;text-overflow:ellipsis;">
                    <option value="">— automático pelo PPPoE —</option>
                    @foreach($clientes as $c)
                        @php $doc = $fmtDoc($c->cpf); $pu = optional($c->pppoe)->usuario; @endphp
                        <option value="{{ $c->id }}" @selected($ont->vinculo_manual && $ont->cliente_id == $c->id)
                                data-busca="{{ \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($c->nome.' '.$pu)) }} {{ preg_replace('/\D/', '', (string) $c->cpf) }}">{{ $c->nome }}@if($doc) — {{ $doc }}@endif @if($pu) — PPPoE: {{ $pu }}@endif</option>
                    @endforeach
                </select>
                <button class="btn btn-secondary" type="submit" style="flex:0 0 auto;">Ligar</button>
            </form>
            <small id="buscaClienteOntInfo" style="color:#64748b;"></small>
            <script>
            (function () {
                var busca = document.getElementById('buscaClienteOnt'), sel = document.getElementById('selectClienteOnt'), info = document.getElementById('buscaClienteOntInfo');
                if (!busca || !sel) return;
                var norm = function (t) { return (t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
                busca.addEventListener('input', function () {
                    var q = norm(busca.value.trim()), dig = q.replace(/\D/g, ''), primeira = null, n = 0;
                    Array.prototype.forEach.call(sel.options, function (o) {
                        if (!o.value) return;
                        var b = o.getAttribute('data-busca') || '';
                        var ok = !q || b.indexOf(q) !== -1 || (dig.length >= 3 && dig === q.replace(/[.\-\/\s]/g, '') && b.replace(/\D/g, ' ').indexOf(dig) !== -1);
                        o.hidden = !ok; if (ok) { n++; if (!primeira) primeira = o; }
                    });
                    if (q && primeira) sel.value = primeira.value;
                    info.textContent = q ? (n ? n + ' cliente(s) encontrado(s). Confira o selecionado e clique em Ligar.' : 'Nenhum cliente encontrado.') : '';
                });
            })();
            </script>

            <h4>Ações</h4>
            <div style="display:flex;flex-wrap:wrap;gap:8px;">
                <form method="POST" action="{{ route('onts.reiniciar', $ont->id) }}" onsubmit="return confirm('Reiniciar a ONT? O cliente fica sem internet por 1 a 2 minutos.')">@csrf
                    <button class="btn btn-warning" type="submit"><i class="fas fa-power-off"></i> Reiniciar</button></form>
                <form method="POST" action="{{ route('onts.atualizar', $ont->id) }}">@csrf
                    <button class="btn btn-secondary" type="submit"><i class="fas fa-sync-alt"></i> Ler todos os dados</button></form>
            </div>
            <details style="margin-top:12px;">
                <summary style="cursor:pointer;color:#dc3545;">Restaurar padrão de fábrica</summary>
                <form method="POST" action="{{ route('onts.resetar', $ont->id) }}" style="margin-top:8px;" onsubmit="return confirm('Apagar TODA a configuração da ONT? Ela volta ao padrão de fábrica e o cliente fica sem internet até reconfigurar.')">
                    @csrf
                    <small>Apaga toda a configuração. Digite <strong>RESETAR</strong>:</small>
                    <div style="display:flex;gap:6px;"><input class="form-control" name="confirmacao" autocomplete="off" required>
                        <button class="btn btn-danger" type="submit">Restaurar</button></div>
                </form>
            </details>
        </div></div>
    </div>

    <div class="ont-grade" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin-top:16px;">
        <div class="card"><div class="card-body" style="padding:16px 20px;">
            @php $redesAtivas = array_filter($redes, fn ($r) => $r['ativa']); $totalConectados = \App\Services\Tr069\OntService::totalConectados($redes); @endphp
            <h4 style="margin-top:0;"><i class="fas fa-wifi"></i> Wi-Fi
                @if($redesAtivas)<span style="font-size:13px;font-weight:600;background:#e0f2fe;color:#0369a1;border-radius:12px;padding:2px 10px;margin-left:6px;">{{ $totalConectados }} aparelho{{ $totalConectados == 1 ? '' : 's' }} conectado{{ $totalConectados == 1 ? '' : 's' }}</span>@endif
            </h4>
            @forelse($redesAtivas as $base => $r)
                <form method="POST" action="{{ route('onts.wifi', $ont->id) }}" style="{{ $box }}" onsubmit="return confirm('Alterar o Wi-Fi? Os aparelhos do cliente vão desconectar e precisar da senha nova.')">
                    @csrf
                    <input type="hidden" name="base" value="{{ $base }}">
                    <strong>{{ $r['banda'] }}</strong> <small style="color:#64748b;">atual: {{ \App\Services\Tr069\OntService::textoOnt($r['ssid']) ?: '(vazio)' }} · {{ $r['total'] }} conectado{{ $r['total'] == 1 ? '' : 's' }}</small>
                    @if($r['conectados'])
                        <div style="margin-top:8px;display:flex;flex-direction:column;gap:6px;">
                            @foreach($r['conectados'] as $c)
                                <div style="display:flex;align-items:center;gap:10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:8px 10px;font-size:15px;color:#1e293b;">
                                    <i class="fas fa-mobile-alt" style="font-size:18px;color:#64748b;width:18px;text-align:center;"></i>
                                    <div style="flex:1;min-width:0;line-height:1.3;">
                                        <div style="font-weight:600;overflow-wrap:anywhere;">{{ $c['nome'] ?: 'Aparelho sem nome' }}</div>
                                        <div style="font-size:13px;color:#64748b;font-family:monospace;">{{ $c['mac'] }}</div>
                                    </div>
                                    @if($c['sinal'] !== null)<span style="font-size:14px;font-weight:600;white-space:nowrap;color:{{ $c['sinal'] >= -67 ? '#16a34a' : ($c['sinal'] >= -75 ? '#ca8a04' : '#dc2626') }};">{{ $c['sinal'] }} dBm</span>@endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;">
                        <input class="form-control" name="ssid" maxlength="32" placeholder="Novo nome (deixe vazio para manter)" style="flex:1 1 180px;">
                        <input class="form-control" name="senha" minlength="8" maxlength="63" autocomplete="new-password" placeholder="Nova senha (mín. 8)" style="flex:1 1 150px;">
                        <button class="btn btn-primary" type="submit">Salvar</button>
                    </div>
                </form>
            @empty
                <p style="color:#64748b;">Nenhuma rede Wi-Fi lida desta ONT. Clique em "Ler todos os dados" e aguarde alguns minutos.</p>
            @endforelse
            @if($redesAtivas)
                <small style="color:#94a3b8;">Aparelhos conectados conforme a última leitura da ONT. Para ver agora, clique em "Ler todos os dados" e aguarde até 1 minuto.</small>
            @endif
        </div></div>

        <div class="card"><div class="card-body" style="padding:16px 20px;">
            <h4 style="margin-top:0;"><i class="fas fa-key"></i> PPPoE</h4>
            @if($pppoeCliente)
                <form method="POST" action="{{ route('onts.pppoe', $ont->id) }}" style="{{ $box }}" onsubmit="return confirm('Gravar na ONT o PPPoE do cadastro ({{ addslashes($pppoeCliente->usuario) }})?')">
                    @csrf <input type="hidden" name="do_cadastro" value="1">
                    Usar o PPPoE do cadastro do cliente: <strong>{{ $pppoeCliente->usuario }}</strong>
                    <button class="btn btn-success btn-sm" type="submit" style="margin-left:6px;">Aplicar na ONT</button>
                </form>
            @endif
            <form method="POST" action="{{ route('onts.pppoe', $ont->id) }}" style="{{ $box }}" onsubmit="return confirm('Gravar este usuário e senha PPPoE na ONT?')">
                @csrf
                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                    <input class="form-control" name="usuario" maxlength="64" placeholder="Usuário" required style="flex:1 1 140px;">
                    <input class="form-control" name="senha" maxlength="64" placeholder="Senha" autocomplete="new-password" required style="flex:1 1 140px;">
                    <button class="btn btn-primary" type="submit">Gravar</button>
                </div>
            </form>
        </div></div>
    </div>

    <div class="card" style="margin-top:16px;">
        <div class="card-header"><h3 class="card-title">Histórico de ações</h3></div>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Quando</th><th>Ação</th><th>Resultado</th><th>Por</th></tr></thead>
            <tbody>
            @forelse($ont->acoes as $a)
                <tr>
                    <td>{{ $a->created_at->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</td>
                    <td>{{ $a->detalhe }}</td>
                    <td>@if($a->resultado === 'erro')<span style="color:#dc3545;">Erro: {{ \Illuminate\Support\Str::limit($a->erro, 120) }}</span>
                        @elseif($a->resultado === 'na_fila') Na fila (executa no próximo contato) @else Executada @endif</td>
                    <td>{{ $a->usuario }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center">Nenhuma ação ainda.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
@endsection
