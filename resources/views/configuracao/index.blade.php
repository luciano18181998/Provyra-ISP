@extends('layouts.app')

@section('content')

<div class="container">

    <h2>Configurações do Sistema</h2>

    @if(session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
    @endif
    @if(session('erro_telegram'))
        <div class="alert alert-danger">{{ session('erro_telegram') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    @php $corAtual = \App\Support\Aparencia::cor(); $logoAtual = \App\Support\Aparencia::logo(); @endphp
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin:16px 0 24px;">
        <form method="POST" action="{{ route('configuracao.aparencia') }}" enctype="multipart/form-data" class="card" style="padding:18px 20px;margin:0;">
            @csrf
            <h4 style="margin:0 0 12px;"><i class="fas fa-palette"></i> Logo e cor do sistema</h4>
            <div style="display:flex;align-items:center;gap:12px;background:#0f172a;border-radius:10px;padding:14px 16px;margin-bottom:12px;">
                <span id="previaLogo">
                    @if($logoAtual)<img src="{{ $logoAtual }}" alt="" style="height:36px;max-width:150px;object-fit:contain;">
                    @else<i class="fas fa-tower-broadcast" id="previaIcone" style="font-size:26px;color:{{ $corAtual }};"></i>@endif
                </span>
                <strong style="color:#fff;font-size:18px;">{{ \App\Support\Aparencia::nome() }}</strong>
                <span id="previaBotao" style="margin-left:auto;background:{{ $corAtual }};color:#fff;border-radius:8px;padding:6px 12px;font-size:13px;font-weight:600;">Menu ativo</span>
            </div>
            <label>Logo (PNG, JPG ou WEBP, até 1 MB; de preferência com fundo transparente)</label>
            <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="form-control" onchange="previaArquivo(this)">
            <div style="margin-top:10px;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;background:#f8fafc;">
                <strong style="font-size:14px;">Onde mostrar a logo</strong>
                @foreach(['menu_painel' => 'No menu do painel (no lugar do ícone)', 'menu_site' => 'No menu do site (canto de cima, à esquerda)', 'destaque' => 'No círculo grande da página inicial do site', 'aba' => 'Na aba do navegador (ícone pequeno do site)'] as $onde => $txtOnde)
                    <label style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:8px;font-weight:normal;cursor:pointer;">
                        <span>{{ $txtOnde }}</span>
                        <span class="chave-wa"><input type="checkbox" name="logo_{{ $onde }}" value="1" @checked(\App\Support\Aparencia::usarLogo($onde))></span>
                    </label>
                @endforeach
                <label style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:8px;padding-top:8px;border-top:1px dashed #cbd5e1;font-weight:normal;cursor:pointer;">
                    <span>Mostrar o nome "{{ \App\Support\Aparencia::nome() }}" ao lado da logo nos menus</span>
                    <span class="chave-wa"><input type="checkbox" name="nome_com_logo" value="1" @checked(\App\Support\Aparencia::nomeComLogo())></span>
                </label>
                <small style="color:#64748b;display:block;margin-top:6px;">Desligado = fica o padrão (ícone e nome no menu; a imagem original no círculo da página inicial).</small>
            </div>
            @if($logoAtual)<label style="display:block;margin-top:6px;font-weight:normal;"><input type="checkbox" name="remover_logo" value="1"> Apagar a logo enviada</label>@endif
            <label style="margin-top:12px;display:block;">Cor principal</label>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <input type="color" name="cor" id="corSistema" value="{{ $corAtual }}" oninput="previaCor(this.value)" style="width:56px;height:38px;border:1px solid #cbd5e1;border-radius:8px;padding:2px;cursor:pointer;">
                @foreach(['#22c55e' => 'Verde', '#2563eb' => 'Azul', '#7c3aed' => 'Roxo', '#ea580c' => 'Laranja', '#dc2626' => 'Vermelho', '#0891b2' => 'Ciano'] as $hex => $nomeCor)
                    <button type="button" title="{{ $nomeCor }}" onclick="document.getElementById('corSistema').value='{{ $hex }}';previaCor('{{ $hex }}')" style="width:28px;height:28px;border-radius:50%;border:2px solid #fff;box-shadow:0 0 0 1px #cbd5e1;background:{{ $hex }};cursor:pointer;"></button>
                @endforeach
            </div>
            @php $corSite = \App\Support\Aparencia::corSite(); @endphp
            <label style="margin-top:14px;display:block;">Cor do site (página que os clientes acessam: menu, botões, Área do Cliente)</label>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <input type="color" name="cor_site" id="corSite" value="{{ $corSite }}" oninput="previaSite(this.value)" style="width:56px;height:38px;border:1px solid #cbd5e1;border-radius:8px;padding:2px;cursor:pointer;">
                @foreach(['#2563eb' => 'Azul', '#16a34a' => 'Verde', '#7c3aed' => 'Roxo', '#ea580c' => 'Laranja', '#dc2626' => 'Vermelho', '#0891b2' => 'Ciano'] as $hex => $nomeCor)
                    <button type="button" title="{{ $nomeCor }}" onclick="document.getElementById('corSite').value='{{ $hex }}';previaSite('{{ $hex }}')" style="width:28px;height:28px;border-radius:50%;border:2px solid #fff;box-shadow:0 0 0 1px #cbd5e1;background:{{ $hex }};cursor:pointer;"></button>
                @endforeach
                <a href="{{ url('/') }}" target="_blank" style="font-size:13px;">ver o site <i class="fas fa-external-link-alt"></i></a>
            </div>
            <div id="previaSite" style="margin-top:8px;border-radius:8px;padding:10px 14px;display:flex;align-items:center;gap:10px;color:#fff;font-weight:700;background:{{ $corSite }};">
                <span style="opacity:.9;">Menu do site</span><span id="previaSiteBotao" style="margin-left:auto;border-radius:6px;padding:4px 10px;font-size:12px;background:rgba(255,255,255,.25);">Área do Cliente</span>
            </div>
            <p style="color:#64748b;font-size:13px;margin:6px 0 0;">A logo aparece no painel e no site. No site, o menu usa um tom mais escuro da cor escolhida.</p>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;">
                <button class="btn btn-success" type="submit"><i class="fas fa-save"></i> Salvar aparência</button>
                <button class="btn btn-secondary" type="submit" name="acao" value="padrao" formnovalidate onclick="return confirm('Voltar ao visual padrão? Cores originais e ícone com o nome no menu. A logo enviada fica guardada.')"><i class="fas fa-undo"></i> Voltar ao padrão</button>
            </div>
        </form>

        <form method="POST" action="{{ route('configuracao.permissoes') }}" class="card" style="padding:18px 20px;margin:0;">
            @csrf
            <h4 style="margin:0 0 6px;"><i class="fab fa-whatsapp"></i> Quem pode usar o WhatsApp</h4>
            <p style="color:#64748b;margin:0 0 12px;font-size:14px;">O Administrador sempre pode. Desligue para esconder o WhatsApp (conversas com os clientes) do cargo.</p>
            <div style="display:flex;justify-content:space-between;align-items:center;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;margin-bottom:8px;background:#f8fafc;">
                <span><strong>Administrador</strong></span><span style="color:#16a34a;font-weight:600;"><i class="fas fa-check"></i> Sempre liberado</span>
            </div>
            @foreach(\App\Support\Permissao::CARGOS as $cargo => $nomeCargo)
                @php $lib = \App\Support\Permissao::whatsappLiberado($cargo); $qtd = \App\Models\User::where('nivel', $cargo)->count(); @endphp
                <label style="display:flex;justify-content:space-between;align-items:center;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;margin-bottom:8px;cursor:pointer;font-weight:normal;">
                    <span><strong>{{ $nomeCargo }}</strong> <small style="color:#64748b;">({{ $qtd }} usuário{{ $qtd == 1 ? '' : 's' }})</small></span>
                    <span class="chave-wa"><input type="checkbox" name="whatsapp_{{ $cargo }}" value="1" @checked($lib) onchange="this.nextElementSibling.textContent=this.checked?'Liberado':'Bloqueado'"><span>{{ $lib ? 'Liberado' : 'Bloqueado' }}</span></span>
                </label>
            @endforeach
            <button class="btn btn-success" type="submit" style="margin-top:6px;"><i class="fas fa-save"></i> Salvar acesso</button>
        </form>
    </div>
    <style>
        .chave-wa { display:inline-flex; align-items:center; gap:8px; font-weight:600; color:#64748b; }
        .chave-wa input { appearance:none; width:44px; height:24px; border-radius:12px; background:#cbd5e1; position:relative; cursor:pointer; transition:background .2s; margin:0; }
        .chave-wa input::after { content:''; position:absolute; top:3px; left:3px; width:18px; height:18px; border-radius:50%; background:#fff; transition:left .2s; }
        .chave-wa input:checked { background:#16a34a; }
        .chave-wa input:checked::after { left:23px; }
        .chave-wa input:checked + span { color:#16a34a; }
    </style>
    <script>
        function previaCor(c) {
            document.getElementById('previaBotao').style.background = c;
            var i = document.getElementById('previaIcone'); if (i) i.style.color = c;
        }
        function previaSite(c) { document.getElementById('previaSite').style.background = c; }
        function previaArquivo(inp) {
            if (!inp.files || !inp.files[0]) return;
            var r = new FileReader();
            r.onload = function (e) { document.getElementById('previaLogo').innerHTML = '<img src="' + e.target.result + '" style="height:36px;max-width:150px;object-fit:contain;">'; };
            r.readAsDataURL(inp.files[0]);
        }
    </script>

    @php $podem = $carneLista->whereNull('motivo'); $naoPodem = $carneLista->whereNotNull('motivo'); @endphp
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin:0 0 24px;align-items:start;">
        <form method="POST" action="{{ route('configuracao.carne_auto') }}" class="card" id="carne-auto" style="padding:18px 20px;margin:0;"
              @if(!$carneAuto['ativo']) onsubmit="return !this.ativo.checked || confirm('Ligar o carnê automático?\n\nTodo dia às 07:50 o site vai criar carnês de verdade no Asaas/banco para quem está com o carnê acabando.');" @endif>
            @csrf
            <h4 style="margin:0 0 6px;"><i class="fas fa-file-invoice-dollar"></i> Carnê automático</h4>
            <p style="color:#64748b;font-size:13px;margin:0 0 12px;">Quando o carnê do cliente está acabando, o site cria o próximo sozinho, no mesmo lugar (Asaas ou banco), começando um mês depois da última parcela.</p>
            <label style="display:flex;justify-content:space-between;align-items:center;gap:10px;cursor:pointer;">
                <strong>Criar carnê automático</strong>
                <span class="chave-wa"><input type="checkbox" name="ativo" value="1" @checked($carneAuto['ativo'])></span>
            </label>
            <label style="display:block;margin-top:12px;">Quantidade de parcelas</label>
            <input type="number" name="parcelas" min="2" max="24" required class="form-control" value="{{ old('parcelas', $carneAuto['parcelas']) }}">
            <label style="display:block;margin-top:12px;">Criar quantos dias antes da última parcela vencer</label>
            <input type="number" name="dias" min="1" max="60" required class="form-control" value="{{ old('dias', $carneAuto['dias']) }}">
            <label style="display:block;margin-top:12px;">Valor da parcela</label>
            <select name="valor" class="form-control">
                <option value="ultimo" @selected($carneAuto['valor'] === 'ultimo')>O mesmo do último carnê</option>
                <option value="cadastro" @selected($carneAuto['valor'] === 'cadastro')>O valor do plano no cadastro do cliente</option>
            </select>
            <small style="color:#64748b;display:block;margin-top:10px;">Não cria para quem está bloqueado, tem parcela vencida, paga em dinheiro ou está na Cobrança Online. Carnê que acabou há mais de 10 dias fica para você criar à mão.</small>
            <details style="margin-top:12px;font-size:13px;">
                <summary style="cursor:pointer;font-weight:600;">Hoje: {{ $podem->count() }} na vez{{ $naoPodem->count() ? ' e ' . $naoPodem->count() . ' que não dá' : '' }} (com as opções salvas)</summary>
                @foreach($podem as $i)
                    <div style="padding:6px 0;border-top:1px solid #e2e8f0;"><strong>{{ $i->cliente->nome }}</strong><br>{{ $i->parcelas }}x de R$ {{ number_format($i->valor, 2, ',', '.') }}, 1ª em {{ $i->primeiro->format('d/m/Y') }} ({{ ucfirst($i->meio) }})</div>
                @endforeach
                @foreach($naoPodem as $i)
                    <div style="padding:6px 0;border-top:1px solid #e2e8f0;"><strong>{{ $i->cliente->nome }}</strong><br><span style="color:#dc3545;">Não cria: {{ $i->motivo }}</span></div>
                @endforeach
            </details>
            <button type="submit" class="btn btn-success" style="margin-top:14px;"><i class="fas fa-save"></i> Salvar carnê automático</button>
        </form>

        <div class="card" style="padding:18px 20px;margin:0;">
            <h4 style="margin:0 0 6px;"><i class="fas fa-user-lock"></i> Página de bloqueio</h4>
            <p style="color:#64748b;font-size:13px;margin:0 0 12px;">O que o cliente bloqueado vê. Mude o texto ou cole o seu HTML.</p>
            <a class="btn btn-success" href="{{ route('configuracao.pagina_bloqueio') }}"><i class="fas fa-pen"></i> Editar a página</a>
        </div>

        @php $emiteNota = \App\Support\Ajustes::emiteNota(); @endphp
        <form method="POST" action="{{ route('configuracao.nota') }}" class="card" id="nota" style="padding:18px 20px;margin:0;"
              @if($emiteNota) onsubmit="return this.emite.checked || confirm('Desligar a nota fiscal?\n\nNenhuma nota será emitida para os pagamentos a partir de agora, e as telas de nota somem do menu.');" @endif>
            @csrf
            <h4 style="margin:0 0 6px;"><i class="fas fa-receipt"></i> Nota fiscal</h4>
            <p style="color:#64748b;font-size:13px;margin:0 0 12px;">Desligue se o provedor não emite nota (por exemplo, ainda não tem CNPJ). As telas de nota somem do menu e o resto do sistema continua igual.</p>
            <label style="display:flex;justify-content:space-between;align-items:center;gap:10px;cursor:pointer;">
                <strong>Este provedor emite nota fiscal</strong>
                <span class="chave-wa"><input type="checkbox" name="emite" value="1" @checked($emiteNota)></span>
            </label>
            <button type="submit" class="btn btn-success" style="margin-top:14px;"><i class="fas fa-save"></i> Salvar nota fiscal</button>
        </form>

        <form method="POST" action="{{ route('configuracao.avisos') }}" class="card" id="avisos" style="padding:18px 20px;margin:0;">
            @csrf
            <h4 style="margin:0 0 6px;"><i class="fas fa-bell"></i> Avisos para a empresa</h4>
            <p style="color:#64748b;font-size:13px;margin:0 0 12px;">São os avisos que <b>você</b> recebe. As mensagens para o cliente ficam em WhatsApp (config.).</p>
            <div style="display:flex;padding:8px 0;font-weight:600;">
                <span style="flex:1;">Ligar ou desligar tudo</span>
                @foreach(\App\Support\Avisos::CANAIS as $canal => $nomeCanal)
                    <label style="width:82px;text-align:center;font-size:12px;cursor:pointer;">{{ $nomeCanal }}<br><span class="chave-wa" style="margin-top:4px;"><input type="checkbox" name="canal[{{ $canal }}]" value="1" aria-label="{{ $nomeCanal }}: todos os avisos" @checked(\App\Support\Avisos::canal($canal))></span></label>
                @endforeach
            </div>
            @foreach(\App\Support\Avisos::TIPOS as $tipo => [$nomeTipo])
                <div style="display:flex;align-items:center;padding:9px 0;border-top:1px solid #e2e8f0;">
                    <span style="flex:1;">{{ $nomeTipo }}</span>
                    @foreach(\App\Support\Avisos::CANAIS as $canal => $nomeCanal)
                        <label style="width:82px;text-align:center;cursor:pointer;"><input type="checkbox" name="aviso[{{ $tipo }}_{{ $canal }}]" value="1" style="width:20px;height:20px;" aria-label="{{ $nomeTipo }} por {{ $nomeCanal }}" @checked(\App\Support\Avisos::marcado($tipo, $canal))></label>
                    @endforeach
                </div>
            @endforeach
            <label style="display:block;margin-top:12px;">E-mail que recebe os avisos</label>
            <input type="text" name="emails" class="form-control" maxlength="300" placeholder="Pode pôr mais de um, separado por vírgula" value="{{ old('emails', $avisosEmails) }}">
            <small style="color:#64748b;display:block;margin-top:4px;">O pedido de contato do site usa o e-mail próprio dele, mais abaixo.
                @unless(\App\Services\Telegram::configurado())<br><span style="color:#dc3545;">O bot do Telegram ainda não está configurado (mais abaixo).</span>@endunless</small>
            <button type="submit" class="btn btn-success" style="margin-top:14px;"><i class="fas fa-save"></i> Salvar avisos</button>
        </form>
    </div>

    <form method="POST" action="{{ route('configuracao.salvar') }}">
        @csrf

        <div class="mb-3">
            <label>Nome da Empresa</label>
            <input type="text" name="nome_empresa" class="form-control"
                   value="{{ $config->nome_empresa ?? '' }}">
        </div>

        <div class="mb-3">
            <label>WhatsApp</label>
            <input type="text" name="whatsapp" class="form-control"
                   value="{{ $config->whatsapp ?? '' }}">
            <br>
            <input type="checkbox" name="mostrar_whatsapp"
                   {{ !empty($config->mostrar_whatsapp) ? 'checked' : '' }}>
            Mostrar no site
        </div>

        <div class="mb-3">
            <label>Telefone</label>
            <input type="text" name="telefone" class="form-control"
                   value="{{ $config->telefone ?? '' }}">
            <br>
            <input type="checkbox" name="mostrar_telefone"
                   {{ !empty($config->mostrar_telefone) ? 'checked' : '' }}>
            Mostrar no site
        </div>

        <div class="mb-3">
            <label>E-mail</label>
            <input type="email" name="email" class="form-control"
                   value="{{ $config->email ?? '' }}">
            <br>
            <input type="checkbox" name="mostrar_email"
                   {{ !empty($config->mostrar_email) ? 'checked' : '' }}>
            Mostrar no site
        </div>

        <div class="mb-3">
            <label>Instagram</label>
            <input type="text" name="instagram" class="form-control"
                   value="{{ $config->instagram ?? '' }}">
            <br>
            <input type="checkbox" name="mostrar_instagram"
                   {{ !empty($config->mostrar_instagram) ? 'checked' : '' }}>
            Mostrar no site
        </div>

        <hr>

        <h4>Telegram e contato do site</h4>
        <p style="color:#64748b;font-size:13px;">Para ligar ou desligar cada aviso, use o quadro <a href="#avisos">Avisos para a empresa</a>, mais acima.</p>

        <div class="mb-3">
            <label>E-mail que recebe o "Fale com a gente" do site</label>
            <input type="text" name="email_contato" class="form-control" maxlength="300"
                   placeholder="Ex: contato@seudominio.com.br (pode pôr mais de um, separado por vírgula)"
                   value="{{ old('email_contato', $avisos['email_contato']) }}">
            <small style="color:#64748b; font-size:12px;">Quando alguém preenche o formulário em <a href="{{ url('/contato') }}" target="_blank">/contato</a>, chega neste e-mail. Vazio e sem Telegram = o formulário abre o WhatsApp da empresa.</small>
        </div>

        <div class="mb-3">
            <label>Telegram: token do bot</label>
            <input type="password" name="telegram_token" class="form-control" autocomplete="new-password" maxlength="100"
                   placeholder="{{ $avisos['tem_token'] ? '•••••••• token salvo (deixe vazio para manter)' : 'Cole aqui o token do @BotFather (ex.: 123456789:AAH...)' }}">
            <small style="color:#64748b; font-size:12px;">
                @if($avisos['origem_token'] === 'site')
                    ✅ Token salvo aqui no sistema (guardado criptografado). Por segurança ele não aparece na tela.
                    <label style="margin-left:8px;"><input type="checkbox" name="telegram_remover_token" value="1"> apagar token salvo</label>
                @elseif($avisos['origem_token'] === 'arquivo')
                    ⚠️ Hoje o token está vindo do arquivo do servidor (.env). Cole o token aqui para passar a usar o do sistema.
                @else
                    Nenhum token configurado: os avisos de carnê e de PPPoE caído não vão para o Telegram.
                @endif
            </small>
        </div>

        <div class="mb-3">
            <label>Telegram: ID do grupo (chat_id)</label>
            <input type="text" name="telegram_chat_id" class="form-control" maxlength="40"
                   placeholder="Ex: -1001234567890"
                   value="{{ old('telegram_chat_id', $avisos['chat_id']) }}">
            <small style="color:#64748b; font-size:12px;">Grupo onde o bot manda os avisos (carnês acabando, PPPoE caiu/voltou, contato do site). Grupo começa com "-".</small>
        </div>

        @if($avisos['tem_token'] && $avisos['chat_id'])
            <div class="mb-3">
                <button type="submit" form="formTesteTelegram" class="btn btn-outline-primary btn-sm">📨 Enviar mensagem de teste no Telegram</button>
                <small style="color:#64748b;">(salve antes se mudou algo)</small>
            </div>
        @endif

        <hr>

        <h4 id="seguranca">Segurança do login (“Não sou um robô” – Cloudflare Turnstile)</h4>
        <p style="color:#64748b; font-size:13px;">
            Coloca a caixinha “não sou um robô” no login da equipe, no “Esqueci minha senha” e nas páginas dos clientes que você marcar abaixo. É grátis: crie em
            <b>dash.cloudflare.com → Turnstile → Add widget</b>, com o domínio <b>{{ request()->getHost() }}</b>, e cole as duas chaves aqui.
            Não precisa mudar DNS nem passar o site para a Cloudflare.
            Situação:
            @if($avisos['ts_ativo'])
                <span class="badge" style="background:#16a34a;color:#fff;padding:2px 8px;border-radius:4px;">Ligado</span>
            @elseif($avisos['ts_tem_chaves'])
                <span class="badge" style="background:#f59e0b;color:#fff;padding:2px 8px;border-radius:4px;">Chaves salvas – falta testar e ativar (abaixo)</span>
            @else
                <span class="badge" style="background:#64748b;color:#fff;padding:2px 8px;border-radius:4px;">Desligado</span>
            @endif
        </p>

        <div class="mb-3">
            <label>Chave do site (Site Key)</label>
            <input type="text" name="turnstile_site" class="form-control" maxlength="100" placeholder="0x4AAAA..." autocomplete="off"
                   value="{{ old('turnstile_site', $avisos['ts_site']) }}">
        </div>

        <div class="mb-3">
            <label>Chave secreta (Secret Key)</label>
            <input type="password" name="turnstile_secret" class="form-control" maxlength="120" autocomplete="new-password"
                   placeholder="{{ $avisos['ts_tem_chaves'] ? '•••••••• chave salva (deixe vazio para manter)' : '0x4AAAA...' }}">
            <small style="color:#64748b; font-size:12px;">Guardada criptografada; não aparece na tela.
                @if($avisos['ts_tem_chaves'])<label style="margin-left:8px;"><input type="checkbox" name="turnstile_apagar" value="1"> apagar as chaves</label>@endif
            </small>
        </div>

        <div class="mb-3">
            <label>Mostrar a caixinha também nas páginas dos clientes:</label>
            <input type="hidden" name="ts_paginas_form" value="1">
            <div style="display:flex; flex-wrap:wrap; gap:6px 18px; margin-top:4px;">
                @foreach($avisos['ts_paginas'] as $pg => $info)
                    <label style="font-weight:normal;"><input type="checkbox" name="ts_pg_{{ $pg }}" value="1" {{ $info['ligada'] ? 'checked' : '' }}> {{ $info['nome'] }}</label>
                @endforeach
            </div>
            <small style="color:#64748b; font-size:12px;">O login da equipe sempre tem a caixinha quando o Turnstile está ligado. Para o cliente quase sempre marca ✓ sozinha. Se a Cloudflare cair, as páginas continuam funcionando.</small>
        </div>

        <hr>

        <h4>Bloqueio e Monitoramento da RB</h4>

        <div class="mb-3">
            <label>Perfil (profile) de bloqueio na RB</label>
            <input type="text" name="plano_bloqueio" class="form-control"
                   placeholder="Ex: BLOQUEADO"
                   value="{{ $config->plano_bloqueio ?? '' }}">
            <small style="color:#64748b; font-size:12px;">Nome exato do profile PPPoE da RB para onde o cliente vai quando é bloqueado (ex.: BLOQUEADO). Sem ele o bloqueio não funciona.</small>
        </div>

        <div class="mb-3">
            <label>Dias de atraso padrão (só para cliente sem dia próprio)</label>
            <input type="number" name="dias_bloqueio" class="form-control" min="0" max="365"
                   placeholder="Vazio = cliente sem dia próprio nunca é bloqueado"
                   value="{{ $config->dias_bloqueio ?? '' }}">
            <small style="color:#64748b; font-size:12px;">O dia de bloqueio de cada cliente fica no cadastro dele ("Bloquear após"). Este número só vale para quem está com esse campo vazio. Deixe vazio se não quiser padrão.</small>
        </div>

        <div class="mb-3">
            <label>
                <input type="checkbox" name="bloqueio_automatico" value="1" {{ !empty($config->bloqueio_automatico) ? 'checked' : '' }}>
                Bloqueio automático (00:00, 06:00, 12:00 e 18:00)
            </label>
            <br><small style="color:#64748b;">Antes de bloquear o sistema confere no Asaas/banco se o boleto foi pago.</small>
        </div>

        <div class="mb-3">
            <label>
                <input type="checkbox" name="bloquear_dinheiro" value="1" {{ $avisos['bloquear_dinheiro'] ? 'checked' : '' }}>
                Bloquear também os clientes que pagam em <strong>dinheiro</strong>
            </label>
            <br><small style="color:#64748b;">Desmarcado: quem tem "Forma de pagamento = Dinheiro" no cadastro nunca é bloqueado automaticamente, mesmo com mensalidade em atraso.
                Marcado: bloqueia igual aos outros quando a mensalidade não é confirmada em <a href="{{ route('dinheiro.index') }}">Mensalidades em dinheiro</a> até o dia de bloqueio do cliente.</small>
        </div>

        <div class="mb-3">
            <label>Desbloqueio de confiança: liberar por quantos dias</label>
            <input type="number" min="1" max="60" name="dias_desbloqueio_confianca" class="form-control"
                   value="{{ $config->dias_desbloqueio_confianca ?? 5 }}">
        </div>

        <div class="mb-3">
            <label>Desbloqueio de confiança: quantas vezes até o cliente pagar</label>
            <input type="number" min="0" max="20" name="limite_desbloqueio_confianca" class="form-control"
                   value="{{ $config->limite_desbloqueio_confianca ?? 1 }}">
            <small style="color:#64748b;">0 = não permite. O contador zera quando o cliente fica em dia.</small>
        </div>

        <div class="mb-3">
            <label>
                <input type="checkbox" name="desbloqueio_site" value="1" {{ ($config->desbloqueio_site ?? true) ? 'checked' : '' }}>
                Permitir que o cliente se desbloqueie pelo site (CPF ou usuário PPPoE)
            </label>
            <br><small style="color:#64748b;">Endereço para enviar ao cliente: <a href="{{ route('desbloqueio.publico') }}" target="_blank">{{ route('desbloqueio.publico') }}</a></small>
        </div>

        <div class="mb-3">
            <label>RB MikroTik para monitorar interface</label>
            <select name="mikrotik_id" class="form-control">
                <option value="">Selecione</option>

                @foreach($mikrotiks ?? [] as $mikrotik)
                    <option value="{{ $mikrotik->id }}"
                        {{ ($config->mikrotik_id ?? '') == $mikrotik->id ? 'selected' : '' }}>
                        {{ $mikrotik->nome }} - {{ $mikrotik->ip }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="mb-3">
            <label>Nome da Interface da RB</label>
            <input type="text" name="interface_rb" class="form-control"
                   placeholder="Ex: ether1, sfp1, bridge"
                   value="{{ $config->interface_rb ?? '' }}">
        </div>

        <button type="submit" class="btn btn-success">
            Salvar
        </button>

    </form>

    <form id="formTesteTelegram" method="POST" action="{{ route('configuracao.telegram.teste') }}">@csrf</form>

    @if($avisos['ts_tem_chaves'])
        <div class="card" style="margin-top:20px; padding:16px;">
            @if($avisos['ts_ativo'])
                <b>“Não sou um robô” ligado.</b>
                <form method="POST" action="{{ route('configuracao.turnstile.desativar') }}" style="display:inline; margin-left:8px;" onsubmit="return confirm('Desligar o \'não sou um robô\' do login?')">
                    @csrf <button class="btn btn-sm btn-secondary" type="submit">Desligar</button>
                </form>
            @else
                <b>Teste das chaves do Turnstile</b>
                <p style="color:#64748b; font-size:13px; margin:6px 0;">Se a caixinha abaixo aparecer e ficar ✔, clique em <b>Testar e ativar</b>. Se der erro, as chaves ou o domínio estão errados, e o login continua sem a caixinha (você não fica trancado para fora).</p>
                <form method="POST" action="{{ route('configuracao.turnstile.ativar') }}">
                    @csrf
                    @include('partials.turnstile', ['turnstileTeste' => true])
                    <button class="btn btn-primary" type="submit" style="margin-top:10px;">Testar e ativar</button>
                </form>
            @endif
        </div>
    @endif

</div>

@endsection