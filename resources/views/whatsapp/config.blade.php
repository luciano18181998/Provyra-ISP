@extends('layouts.app')

@section('title', 'WhatsApp - Configuração')
@section('page-title', 'WhatsApp - Configuração')

@section('content')
    @if(session('success'))<div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $e){{ $e }}<br>@endforeach</div>@endif

    @php
        $c = fn($k) => old($k, $config->credencial($k));
        $temSegredo = fn($k) => filled($config->credencial($k));
        $box = 'border:1px solid #e2e8f0;border-radius:8px;padding:16px;margin-bottom:16px;';
    @endphp

    <div class="card" style="margin-bottom:16px;">
        <div class="card-body" style="padding:16px 20px;display:flex;flex-wrap:wrap;gap:12px;align-items:center;">
            <strong>Situação:</strong> <span id="wa-status">{{ $config->ligado() ? 'consultando...' : 'Desligado' }}</span>
            <a href="{{ route('whatsapp.chat') }}" class="btn btn-sm btn-success" style="margin-left:auto;"><i class="fab fa-whatsapp"></i> Abrir conversas</a>
        </div>
    </div>

    <form method="POST" action="{{ route('whatsapp.config.salvar') }}">
        @csrf
        <div class="card" style="margin-bottom:16px;">
            <div class="card-header"><h3 class="card-title">1. Como conectar</h3></div>
            <div class="card-body" style="padding:16px 20px;">
                @foreach(\App\Models\WhatsappConfiguracao::PROVEDORES as $k => $nome)
                    <label style="display:block;margin-bottom:6px;">
                        <input type="radio" name="provedor" value="{{ $k }}" @checked(old('provedor', $config->provedor) === $k) onchange="mostrarProvedor()"> {{ $nome }}
                    </label>
                @endforeach

                <div id="box-oficial" style="{{ $box }}margin-top:12px;">
                    <strong>API Oficial (Meta)</strong> - estável, sem risco de banimento. Precisa de um número só para a API e de conta no Meta Business.
                    <small style="display:block;color:#64748b;margin:6px 0 12px;">
                        Em developers.facebook.com → seu app → WhatsApp → Configuração da API copie o <em>Phone Number ID</em> e gere um token permanente (Usuário do sistema).
                        O <em>App Secret</em> fica em Configurações do app → Básico. Avisos automáticos fora da janela de 24h precisam de <strong>modelos aprovados</strong> (campo abaixo).
                    </small>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px;">
                        <div><label>Phone Number ID</label><input class="form-control" name="phone_number_id" value="{{ $c('phone_number_id') }}"></div>
                        <div><label>WhatsApp Business Account ID</label><input class="form-control" name="waba_id" value="{{ $c('waba_id') }}"></div>
                        <div><label>Token de acesso {!! $temSegredo('token') ? '<small style="color:#16a34a;">(salvo)</small>' : '' !!}</label>
                            <input class="form-control" type="password" name="token" autocomplete="new-password" placeholder="{{ $temSegredo('token') ? 'deixe em branco para manter' : '' }}"></div>
                        <div><label>App Secret {!! $temSegredo('app_secret') ? '<small style="color:#16a34a;">(salvo)</small>' : '' !!}</label>
                            <input class="form-control" type="password" name="app_secret" autocomplete="new-password" placeholder="{{ $temSegredo('app_secret') ? 'deixe em branco para manter' : '' }}"></div>
                        <div><label>Idioma dos modelos</label><input class="form-control" name="idioma" value="{{ $c('idioma') ?: 'pt_BR' }}"></div>
                    </div>
                    <div style="margin-top:12px;font-size:13px;">
                        Webhook (cole no painel da Meta → WhatsApp → Configuração, e marque o campo <em>messages</em>):<br>
                        URL de retorno: <code>{{ $webhookOficial }}</code><br>
                        Token de verificação: <code>{{ $config->credencial('verify_token') ?: '(será gerado ao salvar)' }}</code>
                        <input type="hidden" name="verify_token" value="{{ $config->credencial('verify_token') }}">
                    </div>
                </div>

                <div id="box-qrcode" style="{{ $box }}margin-top:12px;">
                    <strong>QR Code (Evolution API)</strong> - grátis, usa o seu número atual lendo o QR code como no WhatsApp Web.
                    <small style="display:block;color:#dc3545;margin:6px 0 12px;">Atenção: não é oficial. O WhatsApp pode banir o número, principalmente com muitas mensagens automáticas.
                        Precisa de um servidor Evolution API instalado (pode ser em outra máquina).</small>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px;">
                        <div><label>Endereço do servidor Evolution</label><input class="form-control" name="evolution_url" value="{{ $c('evolution_url') }}" placeholder="https://evolution.seudominio.com.br"></div>
                        <div><label>API Key global {!! $temSegredo('evolution_apikey') ? '<small style="color:#16a34a;">(salva)</small>' : '' !!}</label>
                            <input class="form-control" type="password" name="evolution_apikey" autocomplete="new-password" placeholder="{{ $temSegredo('evolution_apikey') ? 'deixe em branco para manter' : '' }}"></div>
                        <div><label>Nome da instância</label><input class="form-control" name="evolution_instancia" value="{{ $c('evolution_instancia') ?: (\Illuminate\Support\Str::slug(\App\Support\Marca::nome(), '') ?: 'provyra') }}"></div>
                    </div>
                    <div style="margin-top:12px;">
                        <button type="button" class="btn btn-primary" onclick="gerarQr()"><i class="fas fa-qrcode"></i> Gerar QR code</button>
                        <span id="qr-msg" style="margin-left:8px;font-size:13px;"></span>
                        <div id="qr-area" style="margin-top:10px;"></div>
                        <small style="color:#64748b;">Salve a configuração antes de gerar o QR code. No celular: WhatsApp → Aparelhos conectados → Conectar aparelho.</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:16px;">
            <div class="card-header"><h3 class="card-title">2. Avisos automáticos</h3></div>
            <div class="card-body" style="padding:16px 20px;">
                <small style="display:block;color:#64748b;margin-bottom:10px;">
                    Pode usar no texto: <code>{nome}</code> <code>{valor}</code> <code>{vencimento}</code> <code>{link}</code> (fatura/segunda via) <code>{desbloqueio}</code>.
                    Na API oficial, informe o nome do modelo aprovado na Meta; as variáveis do modelo são, nesta ordem: <code>@{{1}}</code> nome, <code>@{{2}}</code> valor, <code>@{{3}}</code> vencimento, <code>@{{4}}</code> link.
                </small>
                @php
                    $avisos = [
                        'cobranca' => ['enviar_cobranca', 'Quando a cobrança do mês for gerada (Cobrança Online)'],
                        'lembrete' => ['enviar_lembrete', 'Lembrete antes do vencimento'],
                        'vencido' => ['enviar_vencido', 'Fatura vencida (1 dia depois)'],
                        'bloqueio' => ['avisar_bloqueio', 'Quando o cliente for bloqueado'],
                        'desbloqueio' => ['avisar_desbloqueio', 'Quando o cliente for desbloqueado'],
                    ];
                @endphp
                @foreach($avisos as $tipo => [$campo, $rotulo])
                    <div style="{{ $box }}">
                        <label style="font-weight:bold;"><input type="checkbox" name="{{ $campo }}" value="1" @checked(old($campo, $config->$campo))> {{ $rotulo }}</label>
                        @if($tipo === 'lembrete')
                            &nbsp; <input type="number" name="lembrete_dias" min="1" max="15" value="{{ old('lembrete_dias', $config->lembrete_dias) }}" style="width:70px;"> dia(s) antes
                        @endif
                        <textarea class="form-control" name="textos[{{ $tipo }}]" rows="2" style="margin-top:6px;">{{ old("textos.$tipo", $config->texto($tipo)) }}</textarea>
                        <div class="so-oficial" style="margin-top:6px;">
                            <label style="font-size:13px;">Modelo aprovado na Meta (API oficial):</label>
                            <input class="form-control" name="modelo_{{ $tipo }}" value="{{ $c('modelo_' . $tipo) }}" placeholder="ex.: aviso_{{ $tipo }}" style="max-width:320px;display:inline-block;">
                        </div>
                    </div>
                @endforeach
                <small style="color:#64748b;">Lembrete e fatura vencida são enviados todo dia às 09:10. Cada aviso é mandado uma vez só por fatura.</small>
            </div>
        </div>

        <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> Salvar configuração</button>
    </form>

    <div class="card" style="margin-top:16px;">
        <div class="card-header"><h3 class="card-title">3. Testar</h3></div>
        <div class="card-body" style="padding:16px 20px;display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
            <form method="POST" action="{{ route('whatsapp.config.testar') }}" style="display:flex;gap:8px;">
                @csrf
                <input class="form-control" name="telefone" placeholder="(73) 99999-9999" required style="width:200px;">
                <button class="btn btn-primary" type="submit"><i class="fas fa-paper-plane"></i> Enviar teste</button>
            </form>
            @if($config->provedor === 'qrcode')
                <form method="POST" action="{{ route('whatsapp.config.desconectar') }}" onsubmit="return confirm('Desconectar o WhatsApp do sistema?')">
                    @csrf <button class="btn btn-secondary" type="submit">Desconectar QR code</button>
                </form>
                <form method="POST" action="{{ route('whatsapp.config.novoToken') }}" onsubmit="return confirm('Gerar novo endereço de webhook?')">
                    @csrf <button class="btn btn-secondary" type="submit">Trocar segredo do webhook</button>
                </form>
            @endif
        </div>
    </div>

    <script>
        function mostrarProvedor() {
            var p = (document.querySelector('input[name=provedor]:checked') || {}).value;
            document.getElementById('box-oficial').style.display = p === 'oficial' ? '' : 'none';
            document.getElementById('box-qrcode').style.display = p === 'qrcode' ? '' : 'none';
            document.querySelectorAll('.so-oficial').forEach(function (e) { e.style.display = p === 'oficial' ? '' : 'none'; });
        }
        mostrarProvedor();

        function atualizarStatus() {
            fetch(@json(route('whatsapp.config.status')), {headers: {'Accept': 'application/json'}})
                .then(r => r.json()).then(d => {
                    var s = document.getElementById('wa-status');
                    s.textContent = d.texto;
                    s.style.color = d.conectado ? '#16a34a' : '#dc3545';
                }).catch(() => {});
        }
        @if($config->ligado()) atualizarStatus(); setInterval(atualizarStatus, 15000); @endif

        function gerarQr() {
            var msg = document.getElementById('qr-msg'), area = document.getElementById('qr-area');
            msg.textContent = 'Gerando...'; area.innerHTML = '';
            fetch(@json(route('whatsapp.config.qrcode')), {
                method: 'POST',
                headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())}
            }).then(r => r.json()).then(d => {
                if (!d.ok) { msg.textContent = d.erro; msg.style.color = '#dc3545'; return; }
                msg.textContent = 'Leia o QR code com o celular. Ele expira em cerca de 40 segundos.'; msg.style.color = '';
                if (d.qrcode && /^data:image\/png;base64,[A-Za-z0-9+\/=]+$/.test(d.qrcode)) {
                    var img = document.createElement('img'); img.src = d.qrcode; img.style.width = '260px'; area.appendChild(img);
                }
                if (d.codigo) { var p = document.createElement('p'); p.textContent = 'Ou use o código: ' + d.codigo; area.appendChild(p); }
                setTimeout(atualizarStatus, 20000);
            }).catch(e => { msg.textContent = 'Erro: ' + e; });
        }
    </script>
@endsection
