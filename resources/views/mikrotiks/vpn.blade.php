@extends('layouts.app')

@section('title', 'VPN - ' . $rb->nome)
@section('page-title', 'VPN da MikroTik ' . $rb->nome)

@section('content')
    <style>
        .vpn-passo { border:1px solid #e2e8f0; border-radius:10px; padding:16px 18px; margin-bottom:14px; background:#fff; }
        .vpn-passo h4 { margin:0 0 10px; display:flex; align-items:center; gap:10px; }
        .vpn-num { display:inline-flex; width:28px; height:28px; border-radius:50%; background:#16a34a; color:#fff; align-items:center; justify-content:center; font-size:14px; flex:0 0 auto; }
        .vpn-op { display:flex; gap:10px; align-items:flex-start; border:1px solid #e2e8f0; border-radius:8px; padding:10px 12px; cursor:pointer; margin-bottom:8px; }
        .vpn-op:has(input:checked) { border-color:#16a34a; background:#f0fdf4; }
        .vpn-script { width:100%; min-height:220px; font-family:monospace; font-size:12px; background:#0f172a; color:#e2e8f0; border-radius:8px; padding:12px; border:0; white-space:pre; }
        .vpn-estado { border-radius:8px; padding:12px 14px; font-weight:600; display:flex; gap:10px; align-items:center; }
        .vpn-estado.aguardando { background:#fef9c3; color:#854d0e; }
        .vpn-estado.conectada { background:#dcfce7; color:#166534; }
        .vpn-estado.erro, .vpn-estado.tunel_sem_api { background:#fee2e2; color:#991b1b; }
        .vpn-dica { color:#64748b; font-size:13px; }
        .vpn-tipos { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:8px; }
        .vpn-tipo { border:1px solid #e2e8f0; border-radius:8px; padding:10px 12px; }
        .vpn-tipo.ativo { border-color:#16a34a; background:#f0fdf4; }
        .vpn-tipo.breve { opacity:.6; }
    </style>

    @if(session('success'))<div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $e){{ $e }}<br>@endforeach</div>@endif

    <p style="display:flex;gap:6px;">
        <a href="{{ route('mikrotiks.index') }}" class="btn btn-sm btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a>
    </p>

    @if(!$instalado)
        <div class="vpn-passo">
            <h4><i class="fas fa-info-circle"></i> Servidor de VPN não instalado</h4>
            <p>O servidor de VPN ainda não foi instalado nesta máquina. Ele só é necessário quando o sistema roda numa <strong>VPS</strong> (fora da rede do provedor).
               Se o sistema está num servidor dentro da rede do provedor, que já alcança a RB e as ONTs, não precisa de VPN.</p>
        </div>
    @else
        <div class="vpn-passo">
            <h4><i class="fas fa-shield-alt"></i> Para que serve</h4>
            <p style="margin:0;">Liga esta VPS à RB por um túnel seguro. O sistema passa a falar com a RB pelo túnel (a API não precisa ficar aberta na internet)
               e alcança as ONTs atrás do CGNAT: <strong>ler dados, reiniciar e trocar Wi-Fi passam a valer na hora</strong>.</p>
        </div>

        @if($rb->vpn_conectada_em && $rb->ip === $rb->vpn_ip && !$script)
            <div class="vpn-passo">
                <h4><i class="fas fa-lock" style="color:#16a34a;"></i> Esta RB já está na VPN {{ $tipos[$rb->vpn_tipo][0] ?? '' }}</h4>
                <p>IP na VPN: <strong>{{ $rb->vpn_ip }}</strong> · conectada em {{ $rb->vpn_conectada_em->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}
                    @if($rb->vpn_redes)<br>Redes pelo túnel: {{ $rb->vpn_redes }}@endif</p>
                <div class="vpn-estado aguardando" id="vpnEstado"><i class="fas fa-spinner fa-spin"></i> Conferindo o túnel...</div>
                <p class="vpn-dica" style="margin-top:10px;">Para refazer (trocar usuário ou redes), use o formulário abaixo e cole o script novo na RB.</p>
            </div>
        @endif

        <form method="POST" action="{{ route('mikrotiks.vpn.gerar', $rb->id) }}" class="vpn-passo">
            @csrf
            @php $tipoSel = old('tipo', $rb->vpn_tipo ?? 'wireguard'); @endphp
            <h4><span class="vpn-num">1</span> Tipo de VPN</h4>
            <div class="vpn-tipos" style="margin-bottom:18px;">
                @foreach($tipos as $chave => $t)
                    <label class="vpn-op" style="margin:0;"><input type="radio" name="tipo" value="{{ $chave }}" @checked($tipoSel === $chave) onchange="vpnModo()">
                        <span><strong>{{ $t[0] }}</strong> <small style="color:#0369a1;">{{ $t[1] }}</small><br><span class="vpn-dica">{{ $t[3] }}</span></span></label>
                @endforeach
            </div>
            <p class="vpn-dica" style="margin-top:-8px;">Para saber a versão da RB: no Winbox, veja o título da janela ou System &gt; Resources. Na dúvida, use L2TP/IPsec.</p>

            <h4><span class="vpn-num">2</span> Usuário que o sistema vai usar na RB</h4>
            @php $modo = old('modo', 'novo'); @endphp
            <label class="vpn-op"><input type="radio" name="modo" value="novo" @checked($modo === 'novo') onchange="vpnModo()">
                <span><strong>Criar um usuário novo na RB</strong> (recomendado)<br>
                <span class="vpn-dica">O script cria o usuário com senha forte gerada aqui, que só funciona pela VPN. O cadastro é preenchido sozinho.</span></span></label>
            <label class="vpn-op"><input type="radio" name="modo" value="existente" @checked($modo === 'existente') onchange="vpnModo()">
                <span><strong>Usar um usuário que já existe na RB</strong><br>
                <span class="vpn-dica">O script não mexe nos usuários. Informe usuário e senha.</span></span></label>

            <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:8px;">
                <div style="flex:1 1 200px;"><label>Usuário</label>
                    <input class="form-control" name="usuario" id="vpnUsuario" maxlength="40" required
                           value="{{ old('usuario', $modo === 'existente' ? $rb->usuario : ($tipoSel === 'wireguard' ? 'provyra-api' : 'provyra-' . $tipoSel)) }}"
                           data-existente="{{ $rb->usuario }}"></div>
                <div style="flex:1 1 200px;" id="vpnSenhaBox"><label>Senha</label>
                    <input class="form-control" type="password" name="senha" autocomplete="new-password" placeholder="Em branco = a senha que já está no cadastro"></div>
            </div>

            <div style="margin-top:12px;"><label>Redes atrás da RB que vão pelo túnel (ONTs / CGNAT)</label>
                <input class="form-control" name="redes" value="{{ old('redes', $rb->vpn_redes ?? $redesPadrao) }}" placeholder="10.64.0.0/10, 100.64.0.0/10">
                <span class="vpn-dica">Separe por vírgula. São as faixas de IP que os clientes recebem (onde ficam as ONTs). Cada rede só pode estar em uma RB:
                    para <strong>testar</strong> outra VPN numa RB que já tem VPN, deixe este campo vazio.</span></div>

            <button class="btn btn-success" type="submit" style="margin-top:12px;"><i class="fas fa-magic"></i> Gerar script da RB</button>
        </form>

        @if($script)
            <div class="vpn-passo">
                <h4><span class="vpn-num">3</span> Cole o script na RB ({{ $tipos[$rb->vpn_tipo][0] ?? '' }})</h4>
                <ol style="margin:0 0 10px;padding-left:20px;line-height:1.7;">
                    <li>Clique em <strong>Copiar script</strong>.</li>
                    <li>Abra o <strong>Winbox</strong> na RB e clique em <strong>New Terminal</strong> (no menu da esquerda).</li>
                    <li>Clique com o botão direito dentro do terminal, escolha <strong>Paste</strong> e aperte <strong>Enter</strong>.</li>
                    <li>Quando aparecer <em>"Provyra: VPN configurada"</em>, volte aqui. A confirmação abaixo é automática.</li>
                </ol>
                <button type="button" class="btn btn-primary" onclick="vpnCopiar('vpnScript', this)"><i class="fas fa-copy"></i> Copiar script</button>
                <textarea class="vpn-script" id="vpnScript" readonly style="margin-top:10px;">{{ $script }}</textarea>
                <p class="vpn-dica">O script tem a chave da VPN e a senha do usuário: não mande por grupo nem deixe salvo em lugar público.</p>
            </div>

            <div class="vpn-passo">
                <h4><span class="vpn-num">4</span> Confirmação</h4>
                <div class="vpn-estado aguardando" id="vpnEstado"><i class="fas fa-spinner fa-spin"></i> Aguardando a RB conectar...</div>
                <p class="vpn-dica" style="margin-top:10px;">Quando o túnel sobe, o sistema testa a API da RB pelo IP <strong>{{ $rb->vpn_ip }}</strong> e troca o cadastro sozinho para usar a VPN.</p>
            </div>
        @endif

        @if($scriptRemover)
            <details class="vpn-passo">
                <summary style="cursor:pointer;color:#dc3545;">Remover a VPN desta RB</summary>
                <p style="margin-top:10px;">1. Cole este script no terminal da RB para tirar a VPN de lá:</p>
                <button type="button" class="btn btn-sm btn-secondary" onclick="vpnCopiar('vpnRemover', this)"><i class="fas fa-copy"></i> Copiar</button>
                <textarea class="vpn-script" id="vpnRemover" readonly style="min-height:120px;margin-top:8px;">{{ $scriptRemover }}</textarea>
                <form method="POST" action="{{ route('mikrotiks.vpn.remover', $rb->id) }}" onsubmit="return confirm('Remover a VPN no servidor e voltar o cadastro para o IP antigo{{ $rb->vpn_ip_antigo ? ' (' . $rb->vpn_ip_antigo . ')' : '' }}?')">
                    @csrf
                    <p>2. Tire do servidor e volte o cadastro para o IP antigo{{ $rb->vpn_ip_antigo ? ' (' . $rb->vpn_ip_antigo . ')' : '' }}. Depois confira usuário e senha no cadastro da RB.</p>
                    <button class="btn btn-danger" type="submit">Remover VPN no servidor</button>
                </form>
            </details>
        @endif

        <p class="vpn-dica">Servidor: {{ $endpoint }} · WireGuard UDP {{ $servidor['tipos']['wireguard']['porta'] }} · L2TP/IPsec UDP 500/4500/1701 · SSTP TCP {{ $servidor['tipos']['sstp']['porta'] }} · OpenVPN TCP {{ $servidor['tipos']['openvpn']['porta'] }}</p>
    @endif

    <script>
    function vpnModo() {
        var m = document.querySelector('input[name=modo]:checked').value, u = document.getElementById('vpnUsuario');
        var t = (document.querySelector('input[name=tipo]:checked') || {}).value || 'wireguard';
        document.getElementById('vpnSenhaBox').style.display = m === 'novo' ? 'none' : '';
        u.value = m === 'novo' ? (t === 'wireguard' ? 'provyra-api' : 'provyra-' + t) : (u.dataset.existente || u.value);
    }
    function vpnCopiar(id, btn) {
        var t = document.getElementById(id);
        var ok = function () { var h = btn.innerHTML; btn.innerHTML = '<i class="fas fa-check"></i> Copiado!'; setTimeout(function () { btn.innerHTML = h; }, 2000); };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t.value).then(ok); }
        else { t.select(); document.execCommand('copy'); ok(); }
    }
    (function () {
        if (document.querySelector('input[name=modo]')) {
            document.getElementById('vpnSenhaBox').style.display = document.querySelector('input[name=modo]:checked').value === 'novo' ? 'none' : '';
        }
        var el = document.getElementById('vpnEstado');
        if (!el) return;
        var icone = { aguardando: 'fa-spinner fa-spin', conectada: 'fa-check-circle', tunel_sem_api: 'fa-exclamation-triangle', erro: 'fa-exclamation-triangle', sem_vpn: 'fa-info-circle' };
        function conferir() {
            fetch('{{ route('mikrotiks.vpn.status', $rb->id) }}', { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    el.className = 'vpn-estado ' + d.estado;
                    el.innerHTML = '<i class="fas ' + (icone[d.estado] || 'fa-info-circle') + '"></i> ';
                    el.appendChild(document.createTextNode(d.mensagem));
                    if (d.estado !== 'conectada') setTimeout(conferir, 5000);
                })
                .catch(function () { setTimeout(conferir, 8000); });
        }
        conferir();
    })();
    </script>
@endsection
