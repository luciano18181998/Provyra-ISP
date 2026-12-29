@php $zap = preg_replace('/\D/', '', preg_replace('/^\+?55/', '', (string) $config->whatsapp)); @endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1e3a8a">
    <title>Sem conexão</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f1f5f9; color: #0f172a; display: flex; min-height: 100vh; align-items: center; justify-content: center; padding: 20px; box-sizing: border-box; }
        .card { background: #fff; border-radius: 16px; padding: 26px 22px; max-width: 380px; width: 100%; text-align: center; box-shadow: 0 2px 10px rgba(15,23,42,.08); }
        img { width: 96px; height: 96px; }
        h1 { font-size: 21px; margin: 12px 0 6px; }
        p { color: #475569; font-size: 15px; line-height: 1.5; margin: 0 0 8px; }
        a, button { display: block; width: 100%; box-sizing: border-box; margin-top: 12px; padding: 13px; border: 0; border-radius: 10px; font-size: 16px; font-weight: 600; text-decoration: none; cursor: pointer; font-family: inherit; }
        button { background: #2563eb; color: #fff; }
        a { background: #16a34a; color: #fff; }
    </style>
</head>
<body>
<div class="card">
    <img src="/app/icone-192.png" alt="">
    <h1>Sem conexão com a internet</h1>
    <p>Não conseguimos abrir a Área do Cliente agora.</p>
    <p>Se a sua internet {{ $config->nome_empresa }} parou, tente pelos dados móveis do celular ou fale com o suporte.</p>
    <button type="button" onclick="location.reload()">Tentar de novo</button>
    @if($zap)
        <a href="https://wa.me/55{{ $zap }}">Falar com o suporte no WhatsApp</a>
    @endif
</div>
</body>
</html>
