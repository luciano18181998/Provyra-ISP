@extends('layouts.app')

@section('title', 'ONUs - ' . $olt->nome)
@section('page-title', 'ONUs da ' . $olt->nome)

@section('content')
    <style>
        .onu-pons { display: grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap: 8px; margin-bottom: 14px; }
        .onu-pon { border: 1px solid #e2e8f0; border-radius: 10px; padding: 8px 10px; text-decoration: none; color: #0f172a; background: #fff; }
        .onu-pon:hover { border-color: #94a3b8; }
        .onu-pon.ativo { border-color: #2563eb; background: #eff6ff; }
        .onu-pon b { display: block; font-size: 14px; }
        .onu-pon small { font-size: 12px; color: #475569; }
        .onu-filtros { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; margin-bottom: 12px; }
        .onu-filtros a { padding: 5px 12px; border-radius: 16px; border: 1px solid #cbd5e1; font-size: 13px; text-decoration: none; color: #334155; }
        .onu-filtros a.ativo { background: #0f172a; color: #fff; border-color: #0f172a; }
        .sinal { font-weight: 700; white-space: nowrap; }
        .sinal.bom { color: #16a34a; } .sinal.fraco { color: #d97706; } .sinal.ruim { color: #dc2626; }
        .st-on { color: #16a34a; font-weight: 600; } .st-off { color: #dc2626; font-weight: 600; }
        .onu-rep { font-size: 11px; background: #fef3c7; color: #92400e; border-radius: 8px; padding: 1px 6px; display: inline-block; margin-top: 2px; }
        .onu-vinc { display: flex; gap: 4px; min-width: 230px; }
        .onu-vinc input { flex: 1; min-width: 0; padding: 4px 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; }
        .onu-tabela td { vertical-align: middle; font-size: 14px; }
        #onuJanela { position: fixed; inset: 0; margin: auto; height: fit-content; max-height: 90vh; border: none; border-radius: 12px; padding: 0;
                     width: 92%; max-width: 440px; box-shadow: 0 20px 50px rgba(0,0,0,.25); z-index: 9999; }
        #onuExcluir { position: fixed; inset: 0; margin: auto; height: fit-content; max-height: 90vh; border: none; border-radius: 12px; padding: 0; width: 92%; max-width: 440px; z-index: 9999; }
        #onuExcluir::backdrop { background: rgba(15, 23, 42, .45); }
        #onuJanela::backdrop { background: rgba(15, 23, 42, .45); }
        .onu-legenda { font-size: 12px; color: #64748b; margin: 6px 0 12px; }
    </style>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-project-diagram"></i> {{ $olt->nome }}</h3>
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                <form action="{{ route('olts.onus.atualizar', $olt->id) }}" method="POST" style="margin:0;"
                      onsubmit="var b=this.querySelector('button');b.disabled=true;b.innerHTML='<i class=&quot;fas fa-spinner fa-spin&quot;></i> Lendo a OLT (uns 20 s)…';">
                    @csrf
                    <button type="submit" class="btn btn-success" title="A leitura já acontece sozinha a cada 5 min"><i class="fas fa-sync"></i> Ler agora</button>
                </form>
                @if($olt->marca === 'cianet')
                <form action="{{ route('olts.telnet.buscar', $olt->id) }}" method="POST" id="formBuscarOnu" style="margin:0;"
                      onsubmit="if(!confirm('Buscar ONUs novas por Telnet?\n\nATENÇÃO: em 19/12 um login por Telnet travou a OLT e derrubou quase todos os clientes por cerca de 1 minuto. Faça só de madrugada.')) return false; var b=this.querySelector('button');b.disabled=true;b.innerHTML='<i class=&quot;fas fa-spinner fa-spin&quot;></i> Buscando na OLT…';">
                    @csrf
                    <button type="submit" class="btn btn-primary" @disabled(!$olt->telnetLigado()) title="{{ $olt->telnetLigado() ? 'Busca por Telnet as ONUs esperando na OLT' : 'Telnet desligado no cadastro da OLT' }}"><i class="fas fa-search-plus"></i> Buscar ONUs novas</button>
                </form>
                @endif
                <a href="{{ route('olts.edit', $olt->id) }}" class="btn btn-secondary"><i class="fas fa-cog"></i> Cadastro</a>
                <a href="{{ route('olts.index') }}" class="btn btn-primary"><i class="fas fa-arrow-left"></i> Voltar</a>
            </div>
        </div>

        @if(session('success'))<div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>@endif
        @if(session('error'))<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>@endif

        <div style="padding: 0 20px 20px;">
            @php
                $on = $todas->where('status', 'online')->count();
                $ultima = $todas->max('lida_em');
                $qs = fn (array $m) => route('olts.onus', $olt->id) . '?' . http_build_query(array_filter(array_merge(['pon' => $pon, 'filtro' => $filtro, 'busca' => $busca], $m)));
            @endphp
            <p class="onu-legenda">
                <strong>{{ $todas->count() }}</strong> ONUs cadastradas na OLT · <span class="st-on">{{ $on }} online</span> · <span class="st-off">{{ $todas->count() - $on }} offline</span>
                · lido pelo SNMP a cada 5 min (só leitura){{ $ultima ? ' · última leitura ' . \Illuminate\Support\Carbon::parse($ultima)->timezone('America/Sao_Paulo')->format('d/m H:i') : '' }}
            </p>

            @if(request('liberar') && $olt->marca === 'cianet' && !session('telnet_onus'))
                <div style="border:2px solid #2563eb;background:#eff6ff;border-radius:12px;padding:14px 16px;margin-bottom:14px;">
                    <strong style="font-size:16px;"><i class="fas fa-bolt"></i> Liberar ONT nova</strong>
                    <div style="font-size:13px;margin:6px 0 12px;">1. Ligue a ONT na fibra. &nbsp;2. Toque em <b>Buscar ONTs novas</b>. &nbsp;3. Confira o serial e toque em <b>Liberar</b>.</div>
                    <button type="submit" form="formBuscarOnu" class="btn btn-success" @disabled(!$olt->telnetLigado())><i class="fas fa-search-plus"></i> Buscar ONTs novas</button>
                    @unless($olt->telnetLigado())<div style="font-size:12px;margin-top:8px;">O Telnet está desligado no cadastro da OLT.</div>@endunless
                </div>
            @endif

            @php $esperando = $todas->filter->esperandoLiberar(); @endphp
            @if($esperando->isNotEmpty())
                <div style="border:2px solid #f59e0b;background:#fffbeb;border-radius:12px;padding:12px 14px;margin-bottom:14px;">
                    <strong style="color:#92400e;"><i class="fas fa-bell"></i> {{ $esperando->count() }} ONU(s) nova(s): confira se já foram liberadas na VLAN da PON</strong>
                    <div style="font-size:12px;color:#92400e;margin:2px 0 8px;"><b>Liberar na OLT</b>: o site troca para o perfil abaixo (Apply + Save Config) pelo painel web e confere. Se já fez à mão na OLT, clique em "Já liberei".</div>
                    @foreach($esperando as $n)
                        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:6px 0;border-top:1px solid #fde68a;">
                            <span><strong>PON {{ $n->pon }} · ONU {{ $n->onu }}</strong> <code>{{ $n->serial }}</code> <small>{{ $n->modelo }}</small></span>
                            <span>perfil <strong>{{ $olt->perfilDaPon($n->pon) }}</strong></span>
                            @if($n->sinal_rx !== null)<span class="sinal {{ $n->qualidade() }}">{{ number_format($n->sinal_rx, 2, ',', '') }} dBm</span>@else<span class="st-off">offline</span>@endif
                            <small style="color:#64748b;">apareceu {{ $n->nova_em->timezone('America/Sao_Paulo')->format('d/m H:i') }}</small>
                            @if($olt->marca === 'cianet')
                            <form action="{{ route('olts.onus.liberar', [$olt->id, $n->id]) }}" method="POST" style="margin:0 0 0 auto;"
                                  onsubmit="if(!confirm('Liberar a ONU {{ $n->serial }} (PON {{ $n->pon }} · ONU {{ $n->onu }}) em {{ $olt->perfilDaPon($n->pon) }} na OLT?')) return false; this.querySelector('button').disabled=true; this.querySelector('button').innerHTML='Liberando…';">
                                @csrf
                                <button class="btn btn-sm btn-primary" type="submit"><i class="fas fa-bolt"></i> Liberar na OLT</button>
                            </form>
                            @endif
                            <form action="{{ route('olts.onus.liberada', [$olt->id, $n->id]) }}" method="POST" style="margin:0 {{ $olt->marca === 'cianet' ? '' : '0 0 auto' }};">
                                @csrf
                                <button class="btn btn-sm btn-secondary" type="submit" title="Já liberei à mão na OLT"><i class="fas fa-check"></i> Já liberei</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif

            @if(session('telnet_onus'))
                <div style="border:2px solid #2563eb;background:#eff6ff;border-radius:12px;padding:12px 14px;margin-bottom:14px;">
                    <strong><i class="fas fa-search-plus"></i> ONUs esperando na OLT (busca por Telnet)</strong>
                    @unless(config('olt.liberar'))<div style="font-size:12px;color:#475569;">Só consulta: o Liberar fica travado até conferirmos a primeira resposta da OLT.</div>@endunless
                    @foreach(session('telnet_onus') as $n)
                        <form action="{{ route('olts.telnet.liberar', $olt->id) }}" method="POST"
                              style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:0;padding:6px 0;border-top:1px solid #bfdbfe;"
                              onsubmit="if(!confirm('Cadastrar a ONU {{ $n['serial'] }} na PON {{ $n['pon'] }} em {{ $olt->perfilDaPon($n['pon']) }} e salvar na OLT?\n\nIsso faz um novo login por Telnet, que já travou a OLT em 19/12.')) return false; var b=this.querySelector('button');b.disabled=true;b.innerHTML='Liberando…';">
                            @csrf
                            <input type="hidden" name="pon" value="{{ $n['pon'] }}">
                            <input type="hidden" name="serial" value="{{ $n['serial'] }}">
                            <span><strong>PON {{ $n['pon'] }}</strong> <code>{{ $n['serial'] }}</code></span>
                            <span>{{ $n['posicao'] ? 'próxima posição livre ' . $n['posicao'] : 'posição livre: não consegui ler' }}</span>
                            <span>perfil <strong>{{ $olt->perfilDaPon($n['pon']) }}</strong></span>
                            @if($n['outras'])<span class="onu-rep">também na {{ implode(', ', $n['outras']) }}</span>@endif
                            @if(config('olt.liberar'))
                                <input type="text" name="cliente" list="listaClientes" class="form-control" style="width:240px;margin-left:auto;" placeholder="Cliente (opcional)" autocomplete="off">
                                <button class="btn btn-sm btn-primary" type="submit"><i class="fas fa-bolt"></i> Liberar</button>
                            @endif
                        </form>
                    @endforeach
                </div>
            @endif
            @if(session('telnet_resposta'))
                <details style="margin-bottom:14px;" @if(session('error')) open @endif>
                    <summary style="cursor:pointer;font-size:13px;">Resposta da OLT</summary>
                    <pre style="max-height:320px;overflow:auto;background:#0f172a;color:#e2e8f0;padding:10px;border-radius:8px;font-size:12px;">{{ session('telnet_resposta') }}</pre>
                </details>
            @endif

            <div class="onu-pons">
                <a href="{{ $qs(['pon' => null]) }}" class="onu-pon {{ !$pon ? 'ativo' : '' }}"><b>Todas as PONs</b><small>{{ $on }} on / {{ $todas->count() - $on }} off</small></a>
                @foreach($todas->groupBy('pon')->sortKeys() as $n => $g)
                    @php $gOn = $g->where('status', 'online')->count(); $gRuim = $g->filter(fn ($o) => in_array($o->qualidade(), ['fraco', 'ruim']))->count(); @endphp
                    <a href="{{ $qs(['pon' => $n]) }}" class="onu-pon {{ $pon === $n ? 'ativo' : '' }}">
                        <b>PON {{ $n }} <small style="font-weight:400;">· {{ $olt->perfilDaPon($n) }}</small></b>
                        <small><span class="st-on">{{ $gOn }} on</span> / <span class="st-off">{{ $g->count() - $gOn }} off</span>@if($gRuim) · <span style="color:#d97706;">{{ $gRuim }} sinal fraco</span>@endif</small>
                    </a>
                @endforeach
            </div>

            <div class="onu-filtros">
                @foreach(['todas' => 'Todas', 'novas' => 'Novas', 'online' => 'Online', 'offline' => 'Offline', 'sinal' => 'Sinal fraco/ruim', 'sem_cliente' => 'Sem cliente'] as $k => $v)
                    <a href="{{ $qs(['filtro' => $k === 'todas' ? null : $k]) }}" class="{{ $filtro === $k ? 'ativo' : '' }}">{{ $v }}</a>
                @endforeach
                <form method="GET" action="{{ route('olts.onus', $olt->id) }}" style="display:flex;gap:4px;margin-left:auto;">
                    @if($pon)<input type="hidden" name="pon" value="{{ $pon }}">@endif
                    @if($filtro !== 'todas')<input type="hidden" name="filtro" value="{{ $filtro }}">@endif
                    <input type="text" name="busca" value="{{ $busca }}" class="form-control" placeholder="Serial, cliente ou modelo" style="width:220px;">
                    <button class="btn btn-primary btn-sm" type="submit"><i class="fas fa-search"></i></button>
                </form>
            </div>

            <p class="onu-legenda">Sinal recebido pela ONU: <span class="sinal bom">melhor que {{ number_format($olt->sinal_fraco, 2, ',', '') }} bom</span> · <span class="sinal fraco">{{ number_format($olt->sinal_fraco, 2, ',', '') }} fraco</span> · <span class="sinal ruim">{{ number_format($olt->sinal_ruim, 2, ',', '') }} ou pior ruim</span> (<a href="{{ route('olts.edit', $olt->id) }}">mudar limites</a>).
                <span class="onu-rep">também na PON…</span> = o mesmo serial está autorizado em outra PON (cadastro antigo que ficou na OLT).
                @if($olt->telnetLigado())<b>Excluir da OLT</b> só aparece em ONU offline.@endif</p>



            <div class="table-responsive">
                <table class="table onu-tabela">
                    <thead>
                        <tr>
                            <th>PON / ONU</th>
                            <th>Serial</th>
                            <th>Modelo</th>
                            <th>Status</th>
                            <th>Sinal</th>
                            <th>Distância</th>
                            <th>Cliente</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($lista as $o)
                            @php $q = $o->qualidade(); @endphp
                            <tr>
                                <td><strong>PON {{ $o->pon }}</strong> · {{ $o->onu }}</td>
                                <td><code>{{ $o->serial }}</code>
                                    @if(isset($repetidos[$o->serial]))
                                        <br><span class="onu-rep" title="{{ implode(', ', $repetidos[$o->serial]) }}">também na {{ implode(', ', array_diff($repetidos[$o->serial], ['PON ' . $o->pon . ' ONU ' . $o->onu])) }}</span>
                                    @endif</td>
                                <td><small>{{ $o->modelo }}</small></td>
                                <td>
                                    @if($o->status === 'online')
                                        <span class="st-on"><i class="fas fa-circle" style="font-size:9px;"></i> online</span>
                                        @if($o->online_em)<br><small style="color:#64748b;">desde {{ $o->online_em->timezone('America/Sao_Paulo')->format('d/m H:i') }}</small>@endif
                                    @else
                                        <span class="st-off"><i class="fas fa-circle" style="font-size:9px;"></i> offline</span>
                                        @if($o->offline_em)<br><small style="color:#64748b;">caiu {{ $o->offline_em->timezone('America/Sao_Paulo')->format('d/m H:i') }}</small>@endif
                                    @endif
                                </td>
                                <td>
                                    @if($o->sinal_rx !== null)
                                        <span class="sinal {{ $q }}">{{ number_format($o->sinal_rx, 2, ',', '') }} dBm</span>
                                        @if($o->sinal_tx !== null)<br><small style="color:#64748b;">envio {{ number_format($o->sinal_tx, 2, ',', '') }}</small>@endif
                                    @else
                                        <span style="color:#94a3b8;">—</span>
                                    @endif
                                </td>
                                <td>{{ $o->distancia_m ? number_format($o->distancia_m, 0, ',', '.') . ' m' : '—' }}</td>
                                <td>
                                    @if($o->cliente)
                                        <a href="{{ route('clientes.edit', $o->cliente->id) }}">{{ $o->cliente->nome }}</a>
                                        <small style="color:#64748b;">{{ $o->vinculo_manual ? '(manual)' : '(pelo TR-069)' }}</small>
                                    @endif
                                    <button type="button" class="btn btn-sm {{ $o->cliente ? 'btn-secondary' : 'btn-primary' }} onu-ligar" style="{{ $o->cliente ? 'margin-top:4px;' : '' }}"
                                            data-url="{{ route('olts.onus.vincular', [$olt->id, $o->id]) }}" data-serial="{{ $o->serial }}" data-local="PON {{ $o->pon }} · ONU {{ $o->onu }}">
                                        <i class="fas fa-link"></i> {{ $o->cliente ? 'Trocar' : 'Ligar ao cliente' }}
                                    </button>
                                    @if($o->status === 'offline' && $olt->telnetLigado())
                                        <button type="button" class="btn btn-sm btn-danger onu-excluir" style="margin-top:4px;"
                                                data-url="{{ route('olts.onus.excluir', [$olt->id, $o->id]) }}" data-serial="{{ $o->serial }}" data-local="PON {{ $o->pon }} · posição {{ $o->onu }}" data-cliente="{{ $o->cliente->nome ?? '' }}">
                                            <i class="fas fa-trash"></i> Excluir da OLT
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center">Nenhuma ONU com esse filtro.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <dialog id="onuJanela">
        <form method="POST" id="onuJanelaForm" style="padding:18px 20px;">
            @csrf
            <h4 style="margin:0 0 4px;font-size:16px;"><i class="fas fa-link"></i> Ligar ONU ao cliente</h4>
            <p id="onuJanelaInfo" style="margin:0 0 12px;color:#64748b;font-size:13px;"></p>
            <input type="text" name="cliente" id="onuJanelaCliente" list="listaClientes" class="form-control" style="width:100%;box-sizing:border-box;" placeholder="Digite o nome do cliente" autocomplete="off">
            <datalist id="listaClientes">
                @foreach($clientes as $c)<option value="{{ $c->id }} - {{ $c->nome }}"></option>@endforeach
            </datalist>
            <small style="color:#64748b;display:block;margin-top:4px;">Escolha da lista. Em branco = tirar o cliente. Só no site: nada muda na OLT.</small>
            <div style="display:flex;gap:6px;justify-content:flex-end;margin-top:14px;">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('onuJanela').close()">Cancelar</button>
                <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> Salvar</button>
            </div>
        </form>
    </dialog>
    <dialog id="onuExcluir">
        <form method="POST" id="onuExcluirForm" style="padding:18px 20px;"
              onsubmit="var b=this.querySelector('[type=submit]');b.disabled=true;b.textContent='Excluindo e salvando…';">
            @csrf
            <input type="hidden" name="serial" id="onuExcluirSerial">
            <h4 style="margin:0 0 6px;font-size:16px;"><i class="fas fa-trash"></i> Excluir ONU da OLT</h4>
            <p style="margin:0 0 4px;"><strong id="onuExcluirInfo"></strong></p>
            <p id="onuExcluirCliente" style="margin:0 0 8px;color:#dc2626;font-weight:600;"></p>
            <p style="margin:0 0 10px;font-size:13px;">Apaga o cadastro dela na OLT e <b>salva na OLT</b>. Para voltar, precisa liberar de novo.
                Faz um login por Telnet, que em 19/12 travou a OLT e derrubou quase todos os clientes por cerca de 1 minuto. Prefira de madrugada.</p>
            <label for="onuExcluirConfirma" style="font-size:13px;font-weight:600;">Para confirmar, digite os 4 últimos do serial:</label>
            <input type="text" name="confirma" id="onuExcluirConfirma" class="form-control" style="width:100%;box-sizing:border-box;text-transform:uppercase;" minlength="4" maxlength="4" required autocomplete="off">
            <div style="display:flex;gap:6px;justify-content:flex-end;margin-top:14px;">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('onuExcluir').close()">Cancelar</button>
                <button type="submit" class="btn btn-danger">Excluir e salvar</button>
            </div>
        </form>
    </dialog>
    <script>
        document.addEventListener('click', function (e) {
            var b = e.target.closest('.onu-excluir');
            if (!b) return;
            document.getElementById('onuExcluirForm').action = b.dataset.url;
            document.getElementById('onuExcluirSerial').value = b.dataset.serial;
            document.getElementById('onuExcluirInfo').textContent = b.dataset.serial + ' · ' + b.dataset.local;
            document.getElementById('onuExcluirCliente').textContent = b.dataset.cliente ? 'Está ligada ao cliente ' + b.dataset.cliente : '';
            document.getElementById('onuExcluirConfirma').value = '';
            document.getElementById('onuExcluir').showModal();
            document.getElementById('onuExcluirConfirma').focus();
        });
        (function () {
            var j = document.getElementById('onuJanela'), f = document.getElementById('onuJanelaForm');
            document.addEventListener('click', function (e) {
                var b = e.target.closest('.onu-ligar');
                if (!b) return;
                f.action = b.dataset.url;
                document.getElementById('onuJanelaInfo').textContent = b.dataset.serial + ' · ' + b.dataset.local;
                document.getElementById('onuJanelaCliente').value = '';
                j.showModal();
                document.getElementById('onuJanelaCliente').focus();
            });
        })();
    </script>
@endsection
