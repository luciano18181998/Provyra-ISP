<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Entrar - {{ \App\Support\Marca::gestao() }}</title>
@include('partials.gestao_pwa_head')
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #0f172a; color: #0f172a;
               min-height: 100vh; min-height: 100dvh; display: flex; justify-content: center; align-items: center; padding: 20px; }
        .card { background: #fff; width: 100%; max-width: 400px; padding: 28px 24px; border-radius: 16px; box-shadow: 0 10px 30px rgba(0,0,0,.3); }
        .logo { display: block; width: 88px; height: 88px; margin: 0 auto 6px; }
        h2 { text-align: center; margin: 0 0 4px; font-size: 22px; }
        .sub { text-align: center; color: #64748b; font-size: 14px; margin: 0 0 18px; }
        label { display: block; margin-top: 14px; font-weight: 600; font-size: 14px; }
        input[type=email], input[type=password] { width: 100%; padding: 13px; margin-top: 6px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 16px; }
        input:focus { outline: 2px solid #3b82f6; border-color: #3b82f6; }
        .lembrar { display: flex; align-items: center; gap: 8px; font-weight: 500; }
        .lembrar input { width: 20px; height: 20px; margin: 0; }
        button { width: 100%; padding: 14px; margin-top: 20px; background: #2563eb; color: #fff; border: 0; border-radius: 10px; font-size: 16px; font-weight: 700; cursor: pointer; }
        button:hover { background: #1d4ed8; }
        .erro { background: #fee2e2; color: #7f1d1d; padding: 12px; border-radius: 10px; margin-bottom: 12px; font-size: 14px; }
        .sucesso { background: #dcfce7; color: #14532d; padding: 12px; border-radius: 10px; margin-bottom: 12px; font-size: 14px; }
        a { display: block; text-align: center; margin-top: 16px; color: #2563eb; text-decoration: none; font-size: 14px; }
    </style>
</head>
<body>
<div class="card">
    <img class="logo" src="/app/gestao-192.png" alt="">
    <h2>{{ \App\Support\Marca::gestao() }}</h2>
    <p class="sub">Acesso da equipe</p>

    @if(session('error'))<div class="erro">{{ session('error') }}</div>@endif
    @if(session('success'))<div class="sucesso">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="erro">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('login.post') }}">
        @csrf
        <label for="email">E-mail</label>
        <input type="email" id="email" name="email" value="{{ old('email') }}" required autocomplete="username" autocapitalize="none">

        <label for="password">Senha</label>
        <input type="password" id="password" name="password" required autocomplete="current-password">

        <label class="lembrar"><input type="checkbox" name="lembrar" value="1" id="lembrar"> Manter conectado neste aparelho</label>

        @include('partials.turnstile')

        <button type="submit">Entrar</button>
    </form>

    <a href="{{ route('password.request') }}">Esqueci minha senha</a>
</div>
<script>
    if ('serviceWorker' in navigator) { navigator.serviceWorker.register('/sw-gestao.js').catch(function () {}); }
    // Dentro do app instalado já vem marcado; no navegador fica desmarcado (pode ser computador de outra pessoa)
    if (window.matchMedia('(display-mode: standalone)').matches || navigator.standalone || document.referrer.indexOf('android-app://') === 0) {
        document.getElementById('lembrar').checked = true;
    }
</script>
</body>
</html>
