<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>@yield('titulo'){{ $config->nome_empresa ? ' - ' . $config->nome_empresa : '' }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f1f5f9; color: #0f172a; }
        .wrap { max-width: 520px; margin: 0 auto; padding: 24px 14px 40px; }
        @media (max-width: 480px) { .card { padding: 18px 15px; } h1 { font-size: 20px; } }
        .card { background: #fff; border-radius: 14px; padding: 24px; box-shadow: 0 2px 10px rgba(15,23,42,.08); }
        h1 { font-size: 22px; margin: 0 0 4px; }
        .sub { color: #64748b; font-size: 14px; margin: 0 0 20px; line-height: 1.45; }
        label { display: block; font-weight: 600; font-size: 14px; margin: 14px 0 6px; }
        input[type=text], input[type=tel] { width: 100%; padding: 14px; font-size: 17px; border: 1px solid #cbd5e1; border-radius: 10px; }
        input:focus { outline: 2px solid var(--accent-color, #2563eb); border-color: var(--accent-color, #2563eb); }
        button, .btn { display: block; width: 100%; margin-top: 12px; padding: 13px; font-size: 16px; font-weight: 600; border: 0; border-radius: 10px; background: var(--accent-color, #2563eb); color: #fff; cursor: pointer; text-align: center; text-decoration: none; }
        .btn-green { background: #16a34a; }
        .btn-light { background: #e2e8f0; color: #0f172a; }
        .msg { border-radius: 10px; padding: 14px; margin-bottom: 16px; font-size: 15px; line-height: 1.45; }
        .erro { background: #fee2e2; color: #7f1d1d; }
        .info { background: #dbeafe; color: var(--secondary-color, #1e3a8a); }
        .fatura { border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px; margin-top: 12px; font-size: 15px; }
        .fatura .topo { display: flex; justify-content: space-between; align-items: center; }
        .linha { font-family: monospace; font-size: 12px; word-break: break-all; color: #334155; margin-top: 8px; background: #f8fafc; padding: 8px; border-radius: 8px; }
        .tag { font-size: 12px; font-weight: 700; padding: 3px 8px; border-radius: 99px; }
        .vencida { background: #fee2e2; color: #b91c1c; }
        .aberta { background: #fef3c7; color: #92400e; }
        .paga { background: #dcfce7; color: #166534; }
        .footer { text-align: center; color: #94a3b8; font-size: 12px; margin-top: 18px; }
        .links { display: flex; gap: 8px; } .links a { flex: 1; }
    </style>
@include('partials.site_icone')
</head>
<body>
@include('partials.site_menu')
<div class="wrap">
    <div class="card">
        @yield('conteudo')

        @if($config->whatsapp)
            <a class="btn btn-light" href="https://wa.me/55{{ preg_replace('/\D/', '', preg_replace('/^\+?55/', '', $config->whatsapp)) }}" target="_blank" rel="noopener noreferrer">💬 Falar no WhatsApp</a>
        @endif
    </div>
    <div class="footer">🔒 Conexão segura · {{ $config->nome_empresa }}</div>
</div>
<script>
    function copiar(btn, texto) {
        function avisar(ok) {
            var t = btn.dataset.texto || (btn.dataset.texto = btn.textContent);
            btn.textContent = ok ? '✅ Copiado! Cole no app do banco' : 'Não consegui copiar';
            setTimeout(function () { btn.textContent = t; }, 3000);
        }
        // Celular antigo ou navegador dentro de outro app: copia do jeito antigo
        function antigo() {
            var c = document.createElement('textarea'), ok = false;
            c.value = texto; c.readOnly = true; c.style.position = 'fixed'; c.style.opacity = '0';
            document.body.appendChild(c); c.select(); c.setSelectionRange(0, texto.length);
            try { ok = document.execCommand('copy'); } catch (e) {}
            c.remove(); avisar(ok);
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(texto).then(function () { avisar(true); }, antigo);
        } else {
            antigo();
        }
    }
</script>
</body>
</html>
