@extends('layouts.app')

@php $editando = $olt->exists; @endphp

@section('title', $editando ? 'Editar OLT' : 'Nova OLT')
@section('page-title', $editando ? 'Editar OLT' : 'Nova OLT')

@section('content')
    <style>
        .olt-dica { color: #64748b; font-size: 12px; display: block; margin-top: 3px; }
        .olt-secao { font-size: 14px; font-weight: 600; color: #334155; margin: 18px 0 8px; padding-bottom: 4px; border-bottom: 1px solid #e2e8f0; }
        .olt-teste { border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 16px; margin-bottom: 16px; background: #f8fafc; }
        .olt-teste table { width: 100%; font-size: 14px; }
        .olt-teste td { padding: 4px 6px; vertical-align: top; }
        .olt-teste td:first-child { width: 110px; font-weight: 600; color: #475569; }
        .olt-aviso { background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; border-radius: 10px; padding: 10px 14px; font-size: 13px; margin-bottom: 14px; }
    </style>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">{{ $editando ? 'OLT: ' . $olt->nome : 'Cadastrar OLT' }}</h3>
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                @if($editando && \App\Models\Olt::temLeitura($olt->marca))
                    <a href="{{ route('olts.onus', $olt->id) }}" class="btn btn-success"><i class="fas fa-signal"></i> ONUs e sinal</a>
                @endif
                @if($editando && $olt->urlWeb())
                    <a href="{{ $olt->urlWeb() }}" target="_blank" rel="noopener" class="btn btn-secondary" title="Abre no seu navegador: funciona se o seu computador chega nesse IP"><i class="fas fa-external-link-alt"></i> Página da OLT</a>
                @endif
                <a href="{{ route('olts.index') }}" class="btn btn-primary"><i class="fas fa-arrow-left"></i> Voltar</a>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">
                <ul style="margin:0;padding-left:20px;">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <div style="padding: 0 20px;">
            @if($editando)
                <div class="olt-teste">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:8px;">
                        <strong><i class="fas fa-plug"></i> Teste de conexão</strong>
                        <form action="{{ route('olts.testar', $olt->id) }}" method="POST" style="margin:0;">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-play"></i> Testar conexão</button>
                        </form>
                    </div>
                    <p class="olt-dica" style="margin:0 0 8px;">O teste só lê 3 informações pelo SNMP (descrição, nome e tempo ligada) e abre a página inicial da OLT. Não faz login e não muda nada.</p>
                    @if($olt->teste_em)
                        @php $r = $olt->teste_resultado ?? []; $icone = fn($ok) => $ok === null ? '<span style="color:#94a3b8;">—</span>' : ($ok ? '<span style="color:#16a34a;"><i class="fas fa-check-circle"></i></span>' : '<span style="color:#dc2626;"><i class="fas fa-times-circle"></i></span>'); @endphp
                        <table>
                            <tr><td>SNMP</td><td>{!! $icone($r['snmp']['ok'] ?? null) !!} {{ $r['snmp']['msg'] ?? '' }}
                                @if(!empty($r['snmp']['ok']))
                                    <br><small>Ligada há: <strong>{{ $r['snmp']['ligada_ha'] ?? '?' }}</strong>
                                    @if(!empty($r['snmp']['nome'])) · Nome: {{ $r['snmp']['nome'] }}@endif</small>
                                    @if(!empty($r['snmp']['descricao']))<br><small style="color:#64748b;">{{ \Illuminate\Support\Str::limit($r['snmp']['descricao'], 160) }}</small>@endif
                                @endif</td></tr>
                            <tr><td>Página web</td><td>{!! $icone($r['web']['ok'] ?? null) !!} {{ $r['web']['msg'] ?? '' }}</td></tr>
                            <tr><td>Telnet/SSH</td><td>{!! $icone($r['cli']['ok'] ?? null) !!} {{ $r['cli']['msg'] ?? '' }}</td></tr>
                        </table>
                        <small style="color:#64748b;">Testado em {{ $olt->teste_em->timezone('America/Sao_Paulo')->format('d/m/Y H:i:s') }}</small>
                    @else
                        <small style="color:#94a3b8;">Ainda não testada.</small>
                    @endif
                </div>
            @endif
        </div>

        <form action="{{ $editando ? route('olts.update', $olt->id) : route('olts.store') }}" method="POST" style="padding: 0 20px 20px;">
            @csrf
            @if($editando) @method('PUT') @endif

            <div class="olt-secao">OLT</div>
            <div class="form-row">
                <div class="form-group">
                    <label for="nome">Nome <span class="required">*</span></label>
                    <input type="text" name="nome" id="nome" class="form-control" value="{{ old('nome', $olt->nome) }}" placeholder="Ex: OLT Centro" required>
                </div>
                <div class="form-group">
                    <label for="marca">Marca <span class="required">*</span></label>
                    <select name="marca" id="marca" class="form-control">
                        @foreach(\App\Models\Olt::MARCAS as $k => $v)
                            <option value="{{ $k }}" @selected(old('marca', $olt->marca) === $k)>{{ $v }}{{ \App\Models\Olt::temLeitura($k) ? ' (leitura das ONUs pronta)' : ' (por enquanto só teste de conexão)' }}</option>
                        @endforeach
                    </select>
                    <span class="olt-dica">O teste de conexão funciona em todas. A leitura das ONUs (sinal, online/offline) é ligada marca por marca, depois de conferida numa OLT de verdade.</span>
                </div>
                <div class="form-group">
                    <label style="display:flex;align-items:center;gap:8px;margin-top:28px;">
                        <input type="checkbox" name="ativo" value="1" @checked(old('ativo', $olt->ativo))> OLT ativa
                    </label>
                </div>
            </div>

            <div class="olt-secao">Como o site chega na OLT</div>
            <div class="form-row">
                <div class="form-group">
                    <label for="host">IP da OLT <span class="required">*</span></label>
                    <input type="text" name="host" id="host" class="form-control" value="{{ old('host', $olt->host) }}" placeholder="Ex: 10.20.30.2" required>
                    <span class="olt-dica">Pela VPN ou na mesma rede: o IP interno (ex.: 10.20.30.2). Sem VPN: o IP público.</span>
                </div>
                <div class="form-group">
                    <label for="mikrotik_id">Passa pela VPN da RB</label>
                    <select name="mikrotik_id" id="mikrotik_id" class="form-control">
                        <option value="">Não (acesso direto)</option>
                        @foreach($rbs as $rb)
                            <option value="{{ $rb->id }}" @selected((string) old('mikrotik_id', $olt->mikrotik_id) === (string) $rb->id)>{{ $rb->nome }}{{ $rb->vpn_tipo ? ' (VPN ' . $rb->vpn_tipo . ')' : ' (sem VPN)' }}</option>
                        @endforeach
                    </select>
                    <span class="olt-dica">A rede da OLT precisa estar nas "redes pelo túnel" da VPN dessa RB.</span>
                </div>
                <div class="form-group">
                    <label for="web_porta">Porta da página web</label>
                    <input type="number" name="web_porta" id="web_porta" class="form-control" value="{{ old('web_porta', $olt->web_porta) }}" placeholder="80">
                    <span class="olt-dica">Para o botão "Página da OLT", o teste e o "Liberar na OLT".</span>
                </div>
                <div class="form-group">
                    <label for="web_usuario">Usuário do painel web</label>
                    <input type="text" name="web_usuario" id="web_usuario" class="form-control" value="{{ old('web_usuario', $olt->web_usuario) }}" placeholder="root" autocomplete="off">
                    <span class="olt-dica">O mesmo usuário com que você entra na página da OLT. Usado pelo botão "Liberar na OLT".</span>
                </div>
                <div class="form-group">
                    <label for="web_senha">Senha do painel web</label>
                    <input type="password" name="web_senha" id="web_senha" class="form-control" autocomplete="new-password"
                           placeholder="{{ $editando && $olt->getRawOriginal('web_senha') ? 'Salva. Deixe em branco para manter' : 'Em branco = usa a senha da linha de comando' }}">
                </div>
            </div>

            <div class="olt-secao">SNMP (leitura: ONUs, sinal, online/offline)</div>
            <div class="form-row">
                <div class="form-group">
                    <label for="snmp_community">Community (só leitura)</label>
                    <input type="password" name="snmp_community" id="snmp_community" class="form-control" autocomplete="new-password"
                           placeholder="{{ $editando && $olt->getRawOriginal('snmp_community') ? 'Salva. Deixe em branco para manter' : 'Ex: a community Read-only da OLT' }}">
                    <span class="olt-dica">Use uma community <strong>Read-only</strong>. Nunca a "private" ou outra Read-write. Fica guardada criptografada.</span>
                </div>
                <div class="form-group">
                    <label for="snmp_versao">Versão</label>
                    <select name="snmp_versao" id="snmp_versao" class="form-control">
                        <option value="2c" @selected(old('snmp_versao', $olt->snmp_versao) === '2c')>v2c (recomendado)</option>
                        <option value="1" @selected(old('snmp_versao', $olt->snmp_versao) === '1')>v1</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="snmp_porta">Porta SNMP</label>
                    <input type="number" name="snmp_porta" id="snmp_porta" class="form-control" value="{{ old('snmp_porta', $olt->snmp_porta) }}">
                </div>
            </div>

            <div class="olt-secao">Linha de comando (só para ações, como liberar ONU)</div>
            <div class="olt-aviso"><i class="fas fa-exclamation-triangle"></i> Na Cianet, um login por Telnet já derrubou a OLT uma vez. O site só entra por Telnet quando alguém clica em <strong>Buscar ONUs novas</strong>, na tela de ONUs. Para desligar, escolha "Não usar" em Tipo e salve.</div>
            <div class="form-row">
                <div class="form-group">
                    <label for="cli_tipo">Tipo</label>
                    <select name="cli_tipo" id="cli_tipo" class="form-control">
                        @foreach(\App\Models\Olt::CLI_TIPOS as $k => $v)
                            <option value="{{ $k }}" @selected(old('cli_tipo', $olt->cli_tipo) === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label for="cli_porta">Porta</label>
                    <input type="number" name="cli_porta" id="cli_porta" class="form-control" value="{{ old('cli_porta', $olt->cli_porta) }}" placeholder="23">
                </div>
                <div class="form-group"></div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="cli_usuario">Usuário</label>
                    <input type="text" name="cli_usuario" id="cli_usuario" class="form-control" value="{{ old('cli_usuario', $olt->cli_usuario) }}" autocomplete="off">
                </div>
                <div class="form-group">
                    <label for="cli_senha">Senha</label>
                    <input type="password" name="cli_senha" id="cli_senha" class="form-control" autocomplete="new-password"
                           placeholder="{{ $editando && $olt->getRawOriginal('cli_senha') ? 'Salva. Deixe em branco para manter' : '' }}">
                    <span class="olt-dica">Fica guardada criptografada.</span>
                </div>
                <div class="form-group"></div>
            </div>

            <div class="olt-secao">Regra de VLAN das PONs e limites do sinal</div>
            <div class="form-row">
                <div class="form-group">
                    <label for="vlan_base">Base da VLAN</label>
                    <input type="number" name="vlan_base" id="vlan_base" class="form-control" value="{{ old('vlan_base', $olt->vlan_base) }}">
                    <span class="olt-dica" id="vlanExemplo"></span>
                </div>
                <div class="form-group">
                    <label for="sinal_fraco">Sinal amarelo a partir de (dBm)</label>
                    <input type="number" step="0.01" name="sinal_fraco" id="sinal_fraco" class="form-control" value="{{ old('sinal_fraco', number_format($olt->sinal_fraco ?? -26, 2, '.', '')) }}">
                    <span class="olt-dica">Igual ou abaixo disso fica amarelo. Ex.: -26</span>
                </div>
                <div class="form-group">
                    <label for="sinal_ruim">Sinal vermelho a partir de (dBm)</label>
                    <input type="number" step="0.01" name="sinal_ruim" id="sinal_ruim" class="form-control" value="{{ old('sinal_ruim', number_format($olt->sinal_ruim ?? -26.3, 2, '.', '')) }}">
                    <span class="olt-dica">Igual ou abaixo disso fica vermelho. Ex.: -26.30</span>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group" style="flex:2;">
                    <label for="observacao">Observação</label>
                    <textarea name="observacao" id="observacao" class="form-control" rows="2">{{ old('observacao', $olt->observacao) }}</textarea>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> {{ $editando ? 'Salvar' : 'Cadastrar' }}</button>
                <a href="{{ route('olts.index') }}" class="btn btn-secondary"><i class="fas fa-times"></i> Cancelar</a>
            </div>
        </form>
    </div>

    <script>
        (function () {
            var campo = document.getElementById('vlan_base'), ex = document.getElementById('vlanExemplo');
            function mostrar() {
                var b = parseInt(campo.value, 10) || 0;
                ex.textContent = 'PON 1 = perfil vlan' + (b + 1) + ' · PON 2 = vlan' + (b + 2) + ' · PON 8 = vlan' + (b + 8);
            }
            campo.addEventListener('input', mostrar); mostrar();
        })();
    </script>
@endsection
