@extends('layouts.app')

@section('title', 'TR-069 - Configuração')
@section('page-title', 'TR-069 (GenieACS) - Configuração')

@section('content')
    @if(session('success'))<div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $e){{ $e }}<br>@endforeach</div>@endif

    @if($config->credencial('acs_senha'))
    <div class="card" style="margin-bottom:16px;">
        <div class="card-header"><h3 class="card-title"><i class="fas fa-key"></i> Dados para colocar na ONT</h3></div>
        <div class="card-body" style="padding:16px 20px;">
            @foreach([
                ['acsUrl', 'URL do ACS', $config->acs_url],
                ['acsUsuario', 'Nome de usuário do ACS', $config->credencial('acs_usuario')],
                ['acsSenha', 'Senha do ACS', $config->credencial('acs_senha')],
                ['acsIntervalo', 'Intervalo de informe', $config->intervalo_inform],
            ] as [$id, $nome, $valor])
                <div style="margin-bottom:12px;">
                    <label for="{{ $id }}">{{ $nome }}</label>
                    <div style="display:flex;gap:6px;">
                        <input class="form-control" id="{{ $id }}" type="{{ $id === 'acsSenha' ? 'password' : 'text' }}" value="{{ $valor }}" readonly autocomplete="off" style="flex:1;min-width:0;">
                        @if($id === 'acsSenha')
                            <button type="button" class="btn btn-secondary" id="acsVer" aria-label="Mostrar a senha"><i class="fas fa-eye"></i></button>
                        @endif
                        <button type="button" class="btn btn-primary" data-copiar="{{ $id }}" style="white-space:nowrap;"><i class="fas fa-copy"></i> Copiar</button>
                    </div>
                </div>
            @endforeach
            <small style="color:#64748b;">É o mesmo login para todas as ONTs. Só o administrador vê esta tela.</small>
        </div>
    </div>
    <script>
        document.getElementById('acsVer').addEventListener('click', function () {
            var c = document.getElementById('acsSenha'), ver = c.type === 'password';
            c.type = ver ? 'text' : 'password';
            this.innerHTML = '<i class="fas fa-eye' + (ver ? '-slash' : '') + '"></i>';
            this.setAttribute('aria-label', ver ? 'Esconder a senha' : 'Mostrar a senha');
        });
        document.querySelectorAll('[data-copiar]').forEach(function (b) {
            var original = b.innerHTML;
            b.addEventListener('click', function () {
                var valor = document.getElementById(b.dataset.copiar).value;
                function aviso(ok) {
                    b.innerHTML = ok ? '<i class="fas fa-check"></i> Copiado' : 'Não copiou';
                    setTimeout(function () { b.innerHTML = original; }, 1500);
                }
                function antigo() { // navegador sem área de transferência (ou site sem HTTPS)
                    var t = document.createElement('textarea');
                    t.value = valor; t.style.position = 'fixed'; t.style.opacity = '0';
                    document.body.appendChild(t); t.select();
                    var ok = false;
                    try { ok = document.execCommand('copy'); } catch (e) {}
                    t.remove(); aviso(ok);
                }
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(valor).then(function () { aviso(true); }, antigo);
                } else { antigo(); }
            });
        });
    </script>
    @endif

    <div class="card" style="margin-bottom:16px;">
        <div class="card-header"><h3 class="card-title">Conexão com o GenieACS</h3></div>
        <div class="card-body" style="padding:16px 20px;">
            <form method="POST" action="{{ route('tr069.config.salvar') }}">
                @csrf
                <label style="font-weight:bold;"><input type="checkbox" name="ativo" value="1" @checked(old('ativo', $config->ativo))> TR-069 ligado</label>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:10px;margin-top:10px;">
                    <div><label>Endereço da API (NBI) do GenieACS</label>
                        <input class="form-control" name="nbi_url" value="{{ old('nbi_url', $config->nbi_url) }}" placeholder="http://10.0.0.5:7557"></div>
                    <div><label>Usuário (se a API estiver atrás de senha)</label>
                        <input class="form-control" name="usuario" value="{{ old('usuario', $config->credencial('usuario')) }}" autocomplete="off"></div>
                    <div><label>Senha {!! $config->credencial('senha') ? '<small style="color:#16a34a;">(salva)</small>' : '' !!}</label>
                        <input class="form-control" type="password" name="senha" autocomplete="new-password" placeholder="{{ $config->credencial('senha') ? 'deixe em branco para manter' : '' }}"></div>
                    <div><label>Endereço do ACS que vai na ONT (anotação)</label>
                        <input class="form-control" name="acs_url" value="{{ old('acs_url', $config->acs_url) }}" placeholder="http://acs.seudominio.com.br:7547"></div>
                    <div><label>Intervalo de inform da ONT (segundos)</label>
                        <input class="form-control" type="number" name="intervalo_inform" min="60" max="86400" value="{{ old('intervalo_inform', $config->intervalo_inform) }}"></div>
                </div>
                <button class="btn btn-success" type="submit" style="margin-top:12px;"><i class="fas fa-save"></i> Salvar</button>
            </form>
            <form method="POST" action="{{ route('tr069.config.testar') }}" style="margin-top:8px;">@csrf
                <button class="btn btn-primary" type="submit"><i class="fas fa-plug"></i> Testar conexão</button></form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title">Como configurar</h3></div>
        <div class="card-body" style="padding:16px 20px;line-height:1.6;">
            <ol>
                <li>Instale o <strong>GenieACS</strong> (gratuito) num servidor com pelo menos <strong>2 GB de memória</strong>. Ele usa as portas <code>7547</code> (as ONTs falam com ele) e <code>7557</code> (API que este sistema usa).</li>
                <li><strong>Segurança:</strong> a porta <code>7557</code> não tem senha. Libere-a no firewall <strong>somente para o IP deste servidor</strong> (ou use VPN). A <code>7547</code> fica aberta só para a rede das ONTs.</li>
                <li>Em cada ONT (ou na OLT, por perfil), em <em>TR-069 / Gerenciamento remoto</em>: URL do ACS = <code>{{ $config->acs_url ?: 'http://IP-DO-GENIEACS:7547' }}</code>, inform periódico ligado, intervalo de <code>{{ $config->intervalo_inform }}</code> segundos.</li>
                <li>Preencha o endereço da API acima, marque "TR-069 ligado", salve e clique em <strong>Testar conexão</strong>.</li>
                <li>As ONTs aparecem em <a href="{{ route('onts.index') }}">ONTs (TR-069)</a> e são lidas a cada 5 minutos. Cada uma é ligada ao cliente pelo usuário PPPoE.</li>
            </ol>
            <small style="color:#64748b;">Sinal óptico: o sistema procura nos campos de Huawei, ZTE, Intelbras, FiberHome e TR-181. Se algum modelo não mostrar o sinal, dá para criar no GenieACS um "Virtual Parameter" chamado <code>RXPower</code> e ele passa a aparecer aqui.</small>
        </div>
    </div>
@endsection
