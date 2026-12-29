<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>@yield('titulo') - Área do Cliente{{ $config->nome_empresa ? ' - ' . $config->nome_empresa : '' }}</title>
    <link rel="manifest" href="{{ route('portal.manifesto') }}">
    <meta name="theme-color" content="var(--secondary-color, #1e3a8a)">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ \Illuminate\Support\Str::limit(trim((string) $config->nome_empresa) ?: 'Cliente', 12, '') }}">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <link rel="icon" href="{{ \App\Support\Aparencia::iconeAba() }}">
    <link rel="apple-touch-icon" href="/app/apple-touch-icon.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f1f5f9; color: #0f172a; }
        .wrap { max-width: 760px; margin: 0 auto; padding: 20px 14px 40px; }
        .topo { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 14px; }
        .topo .marca { font-weight: 800; font-size: 18px; }
        .abas { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 14px; }
        .abas a, .abas button { flex: 1 1 auto; text-align: center; padding: 10px 12px; border-radius: 10px; background: #e2e8f0; color: #0f172a; text-decoration: none; font-weight: 600; font-size: 14px; border: 0; cursor: pointer; font-family: inherit; }
        .abas a.ativa { background: var(--accent-color, #2563eb); color: #fff; }
        .card { background: #fff; border-radius: 14px; padding: 18px; box-shadow: 0 2px 10px rgba(15,23,42,.08); margin-bottom: 14px; }
        h1 { font-size: 22px; margin: 0 0 4px; } h2 { font-size: 17px; margin: 0 0 12px; }
        .sub { color: #64748b; font-size: 14px; margin: 0 0 14px; line-height: 1.45; }
        label { display: block; font-weight: 600; font-size: 14px; margin: 12px 0 6px; }
        input[type=text], input[type=password], input[type=email], select { width: 100%; padding: 13px; font-size: 16px; border: 1px solid #cbd5e1; border-radius: 10px; font-family: inherit; }
        input:focus { outline: 2px solid var(--accent-color, #2563eb); border-color: var(--accent-color, #2563eb); }
        .btn { display: block; width: 100%; margin-top: 12px; padding: 12px; font-size: 15px; font-weight: 600; border: 0; border-radius: 10px; background: var(--accent-color, #2563eb); color: #fff; cursor: pointer; text-align: center; text-decoration: none; font-family: inherit; }
        .btn-sm { display: inline-block; width: auto; margin: 6px 6px 0 0; padding: 8px 12px; font-size: 13px; }
        .btn-green { background: #16a34a; } .btn-light { background: #e2e8f0; color: #0f172a; }
        .msg { border-radius: 10px; padding: 12px 14px; margin-bottom: 14px; font-size: 15px; line-height: 1.45; }
        .erro { background: #fee2e2; color: #7f1d1d; } .ok { background: #dcfce7; color: #14532d; } .info { background: #dbeafe; color: var(--secondary-color, #1e3a8a); }
        .item { border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px 14px; margin-top: 10px; font-size: 15px; }
        .item .lin { display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; }
        .codigo { font-family: monospace; font-size: 12px; word-break: break-all; color: #334155; margin-top: 8px; background: #f8fafc; padding: 8px; border-radius: 8px; }
        .tag { font-size: 12px; font-weight: 700; padding: 3px 9px; border-radius: 99px; white-space: nowrap; }
        .t-red { background: #fee2e2; color: #b91c1c; } .t-yel { background: #fef3c7; color: #92400e; } .t-grn { background: #dcfce7; color: #166534; } .t-gry { background: #e2e8f0; color: #334155; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { text-align: left; padding: 8px 6px; border-bottom: 1px solid #f1f5f9; } th { color: #64748b; font-weight: 600; font-size: 12px; }
        .grade { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; }
        .box { background: #f8fafc; border-radius: 12px; padding: 12px; } .box small { color: #64748b; display: block; font-size: 12px; } .box b { font-size: 18px; }
        .barras { display: flex; align-items: flex-end; gap: 2px; height: 150px; border-bottom: 1px solid #cbd5e1; padding-top: 6px; }
        .barras .b { flex: 1; display: flex; flex-direction: column; justify-content: flex-end; height: 100%; min-width: 3px; }
        .barras .d { background: var(--accent-color, #2563eb); border-radius: 3px 3px 0 0; } .barras .u { background: #93c5fd; }
        .rotulos { display: flex; gap: 2px; font-size: 9px; color: #94a3b8; } .rotulos span { flex: 1; text-align: center; overflow: hidden; }
        .rodape { text-align: center; color: #94a3b8; font-size: 12px; margin-top: 18px; }
        .muted { color: #64748b; font-size: 13px; }
        .instalar { display: none; align-items: center; gap: 12px; background: var(--secondary-color, #1e3a8a); color: #fff; border-radius: 14px; padding: 12px 14px; margin-bottom: 14px; }
        .instalar img { width: 44px; height: 44px; flex: none; }
        .instalar .txt { flex: 1; font-size: 14px; line-height: 1.35; } .instalar .txt b { display: block; font-size: 15px; }
        .instalar button { border: 0; border-radius: 10px; padding: 10px 14px; font-weight: 700; font-size: 14px; cursor: pointer; font-family: inherit; background: #fff; color: var(--secondary-color, #1e3a8a); }
        .instalar .fechar { background: transparent; color: #c7d2fe; padding: 6px; font-size: 20px; line-height: 1; }
        .paginas { display: flex; justify-content: center; align-items: center; gap: 6px; flex-wrap: wrap; margin: 14px 0 6px; }
        .paginas .pg { min-width: 40px; height: 40px; padding: 0 10px; display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; background: #e2e8f0; color: #0f172a; text-decoration: none; font-weight: 700; font-size: 15px; }
        .paginas .atual { background: var(--accent-color, #2563eb); color: #fff; } .paginas .off { opacity: .35; } .paginas .reti { background: none; min-width: auto; padding: 0 2px; }
        details.mais { margin-top: 12px; } details.mais summary { cursor: pointer; list-style: none; text-align: center; padding: 11px; border-radius: 10px; background: #e2e8f0; font-weight: 600; font-size: 14px; }
        details.mais summary::-webkit-details-marker { display: none; } details.mais[open] summary { margin-bottom: 4px; }
        .lembrar { display: flex; align-items: center; gap: 8px; font-weight: 500; margin-top: 12px; }
        .lembrar input { width: 20px; height: 20px; }
        .logo-app { display: block; width: 84px; height: 84px; margin: 0 auto 8px; }
        /* Dentro do app instalado: sem o menu do site, com espaço para a barra do celular */
        @media (display-mode: standalone) {
            .sm-nav { display: none; }
            .wrap { padding-top: max(14px, env(safe-area-inset-top)); }
            .so-navegador { display: none !important; }
        }
        @media (max-width: 520px) {
            .esconde-cel { display: none; }
            .wrap { padding: 14px 10px 40px; }
            .card { padding: 15px 13px; }
            .abas a, .abas button { flex: 1 1 45%; padding: 10px 6px; font-size: 13px; }
            table { display: block; overflow-x: auto; -webkit-overflow-scrolling: touch; }
            th, td { white-space: nowrap; }
            .grade { grid-template-columns: 1fr 1fr; }
            .box b { font-size: 16px; }
        }
    </style>
</head>
<body>
@include('partials.site_menu')
<div class="wrap">
    @isset($cliente)
        <div class="topo">
            <div class="marca">Área do Cliente</div>
            <div class="muted">Olá, {{ explode(' ', trim($cliente->nome))[0] }}</div>
        </div>
    @endisset

    @isset($cliente)
        <div class="abas">
            <a href="{{ route('portal.inicio') }}" class="{{ request()->routeIs('portal.inicio') ? 'ativa' : '' }}">💳 {{ \App\Support\Ajustes::emiteNota() ? 'Faturas e notas' : 'Faturas' }}</a>
            <a href="{{ route('portal.internet') }}" class="{{ request()->routeIs('portal.internet') ? 'ativa' : '' }}">📶 Minha internet</a>
            <a href="{{ route('portal.senha') }}" class="{{ request()->routeIs('portal.senha') ? 'ativa' : '' }}">🔑 Senha</a>
            <form method="POST" action="{{ route('portal.sair') }}" style="flex:1 1 auto; display:flex;">@csrf<button type="submit" style="flex:1;">Sair</button></form>
        </div>
    @endisset

    <div class="instalar so-navegador" id="instalarApp">
        <img src="/app/icone-192.png" alt="">
        <div class="txt"><b>Instale o app no seu celular</b><span id="instalarTexto">Acesse suas faturas e o Wi-Fi com um toque.</span></div>
        <button type="button" id="instalarBtn">Instalar</button>
        <button type="button" class="fechar" id="instalarFechar" aria-label="Fechar">×</button>
    </div>

    @if(session('ok'))<div class="msg ok">{{ session('ok') }}</div>@endif
    @if(session('erro'))<div class="msg erro">{{ session('erro') }}</div>@endif
    @if(session('info'))<div class="msg info">{{ session('info') }}</div>@endif
    @if($errors->any())<div class="msg erro">{{ $errors->first() }}</div>@endif

    @yield('conteudo')

    @if($config->whatsapp)
        <a class="btn btn-light" href="https://wa.me/55{{ preg_replace('/\D/', '', preg_replace('/^\+?55/', '', $config->whatsapp)) }}" target="_blank" rel="noopener noreferrer">💬 Falar com o suporte no WhatsApp</a>
    @endif
    <div class="rodape">🔒 Conexão segura · {{ $config->nome_empresa }}</div>
</div>
<script>
    // App instalável (Android: botão Instalar; iPhone: instrução do Safari)
    (function () {
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('{{ route('portal.sw', [], false) }}', { scope: '/area-do-cliente' }).catch(function () {});
        }
        var caixa = document.getElementById('instalarApp'), btn = document.getElementById('instalarBtn'), pedido = null;
        var instalado = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;
        var fechou = false;
        try { fechou = (Date.now() - (+localStorage.getItem('instalarFechado') || 0)) < 7 * 864e5; } catch (e) {}
        if (instalado || fechou) { return; }
        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault(); pedido = e; caixa.style.display = 'flex';
        });
        var ios = /iphone|ipad|ipod/i.test(navigator.userAgent);
        if (ios) {
            document.getElementById('instalarTexto').innerHTML = 'No Safari, toque em <b style="display:inline">Compartilhar</b> e depois em <b style="display:inline">Adicionar à Tela de Início</b>.';
            btn.style.display = 'none'; caixa.style.display = 'flex';
        }
        btn.addEventListener('click', function () {
            if (!pedido) { return; }
            pedido.prompt();
            pedido.userChoice.finally(function () { pedido = null; caixa.style.display = 'none'; });
        });
        document.getElementById('instalarFechar').addEventListener('click', function () {
            caixa.style.display = 'none';
            try { localStorage.setItem('instalarFechado', Date.now()); } catch (e) {}
        });
        window.addEventListener('appinstalled', function () { caixa.style.display = 'none'; });
    })();

    function copiar(btn, texto) {
        navigator.clipboard.writeText(texto).then(function () {
            var t = btn.textContent; btn.textContent = 'Copiado!';
            setTimeout(function () { btn.textContent = t; }, 2000);
        });
    }
</script>
</body>
</html>
