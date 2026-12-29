<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Desbloquear internet{{ $config->nome_empresa ? ' - ' . $config->nome_empresa : '' }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f1f5f9; color: #0f172a; }
        .wrap { max-width: 440px; margin: 0 auto; padding: 32px 16px; }
        .card { background: #fff; border-radius: 14px; padding: 24px; box-shadow: 0 2px 10px rgba(15,23,42,.08); }
        h1 { font-size: 22px; margin: 0 0 4px; }
        .sub { color: #64748b; font-size: 14px; margin: 0 0 20px; }
        label { display: block; font-weight: 600; font-size: 14px; margin-bottom: 6px; }
        input[type=text] { width: 100%; padding: 14px; font-size: 17px; border: 1px solid #cbd5e1; border-radius: 10px; }
        input[type=text]:focus { outline: 2px solid var(--accent-color, #2563eb); border-color: var(--accent-color, #2563eb); }
        button, .btn { display: block; width: 100%; margin-top: 14px; padding: 14px; font-size: 16px; font-weight: 600; border: 0; border-radius: 10px; background: var(--accent-color, #2563eb); color: #fff; cursor: pointer; text-align: center; text-decoration: none; }
        .btn-green { background: #16a34a; }
        .btn-light { background: #e2e8f0; color: #0f172a; }
        .msg { border-radius: 10px; padding: 14px; margin-bottom: 18px; font-size: 15px; line-height: 1.45; }
        .sucesso { background: #dcfce7; color: #14532d; }
        .erro { background: #fee2e2; color: #7f1d1d; }
        .info { background: #dbeafe; color: var(--secondary-color, #1e3a8a); }
        .fatura { border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; margin-top: 10px; font-size: 14px; }
        .fatura .linha { font-family: monospace; font-size: 12px; word-break: break-all; color: #334155; margin-top: 6px; }
        .venc { color: #dc2626; font-weight: 600; }
        .footer { text-align: center; color: #94a3b8; font-size: 12px; margin-top: 18px; }
    </style>
@include('partials.site_icone')
</head>
<body>
@include('partials.site_menu')
<div class="wrap">
    <div class="card">
        <h1>🔓 Desbloquear internet</h1>
        <p class="sub">{{ $config->nome_empresa ?: 'Autoatendimento' }} — desbloqueio de confiança</p>

        @if($errors->any())
            <div class="msg erro">{{ $errors->first() }}</div>
        @endif

        @if($resultado)
            <div class="msg {{ $resultado['tipo'] }}">{{ $resultado['msg'] }}</div>

            <a class="btn btn-green" href="{{ route('segunda_via.index') }}">🧾 Ver e pagar minhas faturas (2ª via)</a>
            <a class="btn btn-light" href="{{ route('desbloqueio.publico') }}">Voltar</a>
        @else
            <form method="POST" action="{{ route('desbloqueio.publico.enviar') }}">
                @csrf
                <label for="identificacao">CPF ou usuário PPPoE</label>
                <input type="text" id="identificacao" name="identificacao" value="{{ old('identificacao') }}"
                       placeholder="Ex: 000.000.000-00" autocomplete="off" required autofocus>
                @include('partials.turnstile', ['turnstilePagina' => 'desbloqueio'])
                <button type="submit">Desbloquear</button>
            </form>
            <p class="sub" style="margin:16px 0 0;">
                Libera sua internet por {{ $config->dias_desbloqueio_confianca ?? 5 }} dias enquanto você faz o pagamento.
                Pode ser usado {{ ($config->limite_desbloqueio_confianca ?? 1) == 1 ? '1 vez' : ($config->limite_desbloqueio_confianca . ' vezes') }} até a fatura ser paga.
            </p>
            <a class="btn btn-light" href="{{ route('segunda_via.index') }}">🧾 Segunda via de fatura</a>
        @endif

        @if($config->whatsapp)
            <a class="btn btn-light" href="https://wa.me/55{{ preg_replace('/\D/', '', preg_replace('/^\+?55/', '', $config->whatsapp)) }}" target="_blank" rel="noopener">💬 Falar no WhatsApp</a>
        @endif
    </div>
    <div class="footer">{{ $config->nome_empresa }}</div>
</div>
<script>
    function copiar(btn, texto) {
        navigator.clipboard.writeText(texto).then(function () {
            var t = btn.textContent; btn.textContent = 'Copiado!';
            setTimeout(function () { btn.textContent = t; }, 2000);
        });
    }
</script>
</body>
</html>
