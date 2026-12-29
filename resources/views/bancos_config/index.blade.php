@extends('layouts.app')

@section('title', 'Bancos / APIs')
@section('page-title', 'Configuração das APIs Bancárias')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-university"></i> Bancos / APIs</h3>
        </div>

        @if(session('success'))
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger" style="word-break: break-all;"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">
                <ul style="margin:0; padding-left:20px;">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="alert alert-info" style="background:#eff6ff; color:#1e3a8a; border:1px solid #bfdbfe;">
            <i class="fas fa-lock"></i>
            As chaves ficam salvas <strong>criptografadas</strong> no banco de dados e os certificados fora da pasta pública.
            Campos secretos já salvos não são exibidos: deixe em branco para manter o valor atual.
        </div>

        @php $abaAtiva = session('aba', 'sicoob'); @endphp

        <div style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:16px;">
            @foreach($nomes as $chave => $nome)
                <button type="button" class="btn {{ $abaAtiva === $chave ? 'btn-primary' : 'btn-secondary' }} aba-btn" data-aba="{{ $chave }}">
                    {{ $nome }}
                    @if($chave !== 'geral')
                        <span class="badge {{ $configs[$chave]->ativo ? 'badge-success' : 'badge-secondary' }}" style="margin-left:4px;">
                            {{ $configs[$chave]->ativo ? 'Ativo' : 'Inativo' }}
                        </span>
                    @endif
                </button>
            @endforeach
        </div>

        @foreach($nomes as $chave => $nome)
            @php
                $conf = $configs[$chave];
                $cred = $conf->credenciais ?? [];
            @endphp
            <div class="aba-conteudo" id="aba-{{ $chave }}" style="{{ $abaAtiva === $chave ? '' : 'display:none;' }}">
                <form action="{{ route('bancos.config.salvar', $chave) }}" method="POST" enctype="multipart/form-data">
                    @csrf

                    @if($chave === 'asaas')
                        <p style="color:#64748b; font-size:13px;">
                            Usado pelo menu <strong>Carnês</strong>. O Asaas não usa certificado digital, só a chave de API.
                            @if(!$conf->exists)
                                <br><span class="badge badge-warning">Hoje usando a configuração do arquivo .env{{ $asaasChaveEnv ? '' : ' (sem chave!)' }}</span>
                                Ao salvar aqui, esta tela passa a valer.
                            @endif
                        </p>

                        <div style="background:#f1f5f9; border:1px solid #e2e8f0; border-radius:6px; padding:12px 14px; margin-bottom:14px;">
                            <strong><i class="fas fa-plug"></i> Webhook (baixa automática dos pagamentos)</strong>
                            @if(!empty($cred['webhook_token']))
                                <span class="badge badge-success" style="margin-left:6px;">Token configurado</span>
                            @else
                                <span class="badge badge-warning" style="margin-left:6px;">Sem token: o webhook recusa tudo</span>
                            @endif
                            <div style="display:flex; gap:8px; margin-top:8px; flex-wrap:wrap;">
                                <input type="text" readonly id="asaas_webhook_url" class="form-control" style="flex:1 1 320px;" value="{{ route('asaas.webhook') }}" onclick="this.select()">
                                <button type="button" class="btn btn-secondary" onclick="copiarCampo('asaas_webhook_url', this)"><i class="fas fa-copy"></i> Copiar endereço</button>
                                <button type="button" class="btn btn-primary" onclick="gerarTokenWebhook(this)"><i class="fas fa-key"></i> Gerar token</button>
                            </div>
                            <small style="color:#64748b; font-size:12px;">
                                No Asaas: Integrações → Webhooks → Adicionar. Cole este endereço em "URL do Webhook" e o token em "Token de autenticação".
                                "Gerar token" preenche o campo abaixo: copie para o Asaas e clique em <strong>Salvar</strong> aqui.
                            </small>
                        </div>

                        @php
                            $avisosSalvos = \App\Services\Bancos\AsaasAvisos::ler($cred['avisos'] ?? null);
                        @endphp
                        <div style="background:#fffbeb; border:1px solid #fde68a; border-radius:6px; padding:12px 14px; margin-bottom:14px;">
                            <strong><i class="fas fa-bell"></i> Avisos de cobrança que o Asaas manda para o cliente</strong>
                            <input type="hidden" name="avisos_form" value="1">
                            <div style="display:flex; gap:18px; flex-wrap:wrap; margin:8px 0;">
                                @foreach(\App\Services\Bancos\AsaasAvisos::CANAIS as $canal => [$rotuloCanal])
                                    <label style="display:flex; align-items:center; gap:6px; margin:0; cursor:pointer;">
                                        <input type="checkbox" name="avisos[]" value="{{ $canal }}" {{ $avisosSalvos === null || in_array($canal, $avisosSalvos, true) ? 'checked' : '' }}>
                                        {{ $rotuloCanal }}
                                    </label>
                                @endforeach
                            </div>
                            <small style="color:#64748b; font-size:12px;">
                                Desmarque o que não quer pagar: o Asaas cobra uma taxa por envio de SMS, WhatsApp e ligação
                                (veja os valores no Asaas em Minha conta → Taxas). Os avisos são: cobrança criada, lembrete antes do vencimento,
                                vencimento, atraso e pagamento confirmado.
                                Ao salvar uma mudança aqui, ela vale para os clientes novos e é aplicada na hora nos que já estão no Asaas.
                                @if($avisosSalvos === null)
                                    <br><span class="badge badge-secondary">Ainda não configurado: hoje vale o que está na sua conta do Asaas</span>
                                @elseif($avisosSalvos === [])
                                    <br><span class="badge badge-warning">Todos os avisos do Asaas desligados</span>
                                @endif
                            </small>
                        </div>
                    @endif

                    @if($chave === 'geral')
                        @php
                            $mEx = (float) str_replace(',', '.', $cred['multa_percentual'] ?? config('bancos.multa_percentual'));
                            $jEx = (float) str_replace(',', '.', $cred['juros_mes_percentual'] ?? config('bancos.juros_mes_percentual'));
                            $vEx = 100 + 100 * $mEx / 100 + 100 * $jEx / 100 / 30 * 10;
                        @endphp
                        <p style="color:#64748b; font-size:13px;">
                            Valem para todos os boletos novos (Sicoob, Itaú, Bradesco e Asaas). Boletos já registrados mantêm as taxas da época.<br>
                            <strong>Exemplo com as taxas atuais:</strong> boleto de R$ 100,00 pago com 10 dias de atraso ≈
                            <strong>R$ {{ number_format($vEx, 2, ',', '.') }}</strong>
                            (multa {{ rtrim(rtrim(number_format($mEx, 2, ',', ''), '0'), ',') }}% + juros {{ rtrim(rtrim(number_format($jEx, 2, ',', ''), '0'), ',') }}% ao mês proporcional).
                        </p>
                    @endif

                    @if($chave !== 'geral')
                        <div class="form-row">
                            <div class="form-group">
                                <label>
                                    <input type="checkbox" name="ativo" value="1" {{ $conf->ativo ? 'checked' : '' }}>
                                    Ativar {{ $nome }} para gerar boletos
                                </label>
                            </div>
                            <div class="form-group">
                                <label>Ambiente</label>
                                <select name="ambiente" class="form-control">
                                    <option value="sandbox" {{ $conf->ambiente === 'sandbox' ? 'selected' : '' }}>Sandbox (testes)</option>
                                    <option value="producao" {{ $conf->ambiente === 'producao' ? 'selected' : '' }}>Produção (boletos reais)</option>
                                </select>
                            </div>
                            <div class="form-group"></div>
                        </div>
                    @endif

                    <div class="form-row" style="flex-wrap: wrap;">
                        @foreach($campos[$chave] as $campo => [$rotulo, $secreto, $ajuda])
                            <div class="form-group" style="min-width: 280px;">
                                <label for="{{ $chave }}_{{ $campo }}">{{ $rotulo }}</label>
                                @if($secreto)
                                    <input type="password" autocomplete="new-password" id="{{ $chave }}_{{ $campo }}" name="{{ $campo }}" class="form-control"
                                           placeholder="{{ !empty($cred[$campo]) ? '•••••••• salvo — em branco mantém' : (($chave === 'asaas' && $asaasChaveEnv) ? 'Usando a chave do .env — em branco mantém' : 'Não configurado') }}">
                                @else
                                    <input type="text" id="{{ $chave }}_{{ $campo }}" name="{{ $campo }}" class="form-control" value="{{ $cred[$campo] ?? '' }}">
                                @endif
                                @if($ajuda)<small style="color:#64748b; font-size:12px;">{{ $ajuda }}</small>@endif
                            </div>
                        @endforeach
                    </div>

                    @if(!in_array($chave, ['geral', 'asaas']))
                        <h4 style="margin: 16px 0 8px;"><i class="fas fa-certificate"></i> Certificado digital (mTLS)</h4>
                        <p style="color:#64748b; font-size:13px;">
                            Status:
                            @if(!empty($cred['certificado']) && is_file($cred['certificado']))
                                <span class="badge badge-success">Certificado instalado</span>
                                @php $info = @openssl_x509_parse(@file_get_contents($cred['certificado'])); @endphp
                                @if($info && isset($info['validTo_time_t']))
                                    — válido até <strong>{{ date('d/m/Y', $info['validTo_time_t']) }}</strong>
                                    @if($info['validTo_time_t'] < time())<span class="badge badge-danger">VENCIDO</span>@endif
                                @endif
                            @else
                                <span class="badge badge-warning">Nenhum certificado</span>
                            @endif
                        </p>

                        <div class="form-row">
                            <div class="form-group">
                                <label>Certificado (.pfx, .p12, .pem ou .crt)</label>
                                <input type="file" name="certificado" class="form-control" accept=".pfx,.p12,.pem,.crt,.cer">
                            </div>
                            <div class="form-group">
                                <label>Chave privada (.key / .pem) — só se enviou .pem/.crt separado</label>
                                <input type="file" name="chave" class="form-control" accept=".key,.pem">
                            </div>
                            <div class="form-group">
                                <label>Senha do certificado</label>
                                <input type="password" autocomplete="new-password" name="senha_certificado" class="form-control" placeholder="Se houver">
                            </div>
                        </div>
                    @endif

                    <div class="form-actions" style="display:flex; gap:8px; flex-wrap:wrap;">
                        <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> Salvar</button>
                    </div>
                </form>

                @if($chave !== 'geral')
                    <div style="display:flex; gap:8px; margin-top:8px; flex-wrap:wrap;">
                        <form action="{{ route('bancos.config.testar', $chave) }}" method="POST">
                            @csrf
                            <button type="submit" class="btn btn-primary"><i class="fas fa-plug"></i> Testar conexão</button>
                        </form>
                        @if($chave !== 'asaas' && !empty($cred['certificado']))
                            <form action="{{ route('bancos.config.removerCertificado', $chave) }}" method="POST" onsubmit="return confirm('Remover o certificado de {{ $nome }}?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger"><i class="fas fa-trash"></i> Remover certificado</button>
                            </form>
                        @endif
                    </div>
                    @if($conf->updated_at)
                        <p style="color:#94a3b8; font-size:12px; margin-top:8px;">Última alteração: {{ $conf->updated_at->format('d/m/Y H:i') }}</p>
                    @endif
                @endif
            </div>
        @endforeach
    </div>

    @push('scripts')
        <script>
            document.querySelectorAll('.aba-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    document.querySelectorAll('.aba-conteudo').forEach(el => el.style.display = 'none');
                    document.querySelectorAll('.aba-btn').forEach(b => { b.classList.remove('btn-primary'); b.classList.add('btn-secondary'); });
                    document.getElementById('aba-' + this.dataset.aba).style.display = '';
                    this.classList.add('btn-primary'); this.classList.remove('btn-secondary');
                });
            });

            function copiarCampo(id, btn) {
                var el = document.getElementById(id);
                el.select();
                var feito = function () { var t = btn.innerHTML; btn.innerHTML = '<i class="fas fa-check"></i> Copiado'; setTimeout(function () { btn.innerHTML = t; }, 1500); };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(el.value).then(feito, function () { document.execCommand('copy'); feito(); });
                } else {
                    document.execCommand('copy'); feito();
                }
            }

            // Token aleatório (48 letras/números) gerado no navegador; só vale depois de Salvar
            function gerarTokenWebhook(btn) {
                var campo = document.getElementById('asaas_webhook_token');
                if (!campo) return;
                if (campo.placeholder.indexOf('salvo') !== -1 && !confirm('Já existe um token salvo. Gerar outro? Depois de salvar, atualize também no painel do Asaas.')) return;
                var abc = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789', bytes = new Uint32Array(48), t = '';
                window.crypto.getRandomValues(bytes);
                for (var i = 0; i < bytes.length; i++) t += abc[bytes[i] % abc.length];
                campo.type = 'text';
                campo.value = t;
                campo.focus(); campo.select();
                var aviso = document.getElementById('asaas_webhook_token_aviso');
                if (!aviso) {
                    aviso = document.createElement('small');
                    aviso.id = 'asaas_webhook_token_aviso';
                    aviso.style.cssText = 'display:block;color:#b45309;font-weight:bold;';
                    campo.parentNode.insertBefore(aviso, campo.nextSibling);
                }
                aviso.textContent = 'Token gerado: copie para o Asaas agora e clique em Salvar. Depois de salvo ele não é mais exibido.';
            }
        </script>
    @endpush
@endsection
