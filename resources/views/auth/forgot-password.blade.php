<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Recuperar senha - {{ \App\Support\Marca::gestao() }}</title>
@include('partials.gestao_pwa_head')
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #0f172a; color: #0f172a;
               min-height: 100vh; min-height: 100dvh; display: flex; justify-content: center; align-items: center; padding: 20px; }
        .card { background: #fff; width: 100%; max-width: 400px; padding: 28px 24px; border-radius: 16px; box-shadow: 0 10px 30px rgba(0,0,0,.3); }
        .logo { display: block; width: 72px; height: 72px; margin: 0 auto 6px; }
        h2 { text-align: center; margin: 0 0 4px; font-size: 21px; }
        .sub { text-align: center; color: #64748b; font-size: 14px; margin: 0 0 16px; }
        label { display: block; margin-top: 12px; font-weight: 600; font-size: 14px; }
        input[type=email] { width: 100%; padding: 13px; margin-top: 6px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 16px; }
        button { width: 100%; padding: 14px; margin-top: 18px; background: #2563eb; color: #fff; border: 0; border-radius: 10px; font-size: 16px; font-weight: 700; cursor: pointer; }
        .erro { background: #fee2e2; color: #7f1d1d; padding: 12px; border-radius: 10px; margin-bottom: 12px; font-size: 14px; }
        .sucesso { background: #dcfce7; color: #14532d; padding: 12px; border-radius: 10px; margin-bottom: 12px; font-size: 14px; }
        a { display: block; text-align: center; margin-top: 16px; color: #2563eb; text-decoration: none; font-size: 14px; }
    </style>
</head>
<body>
<div class="card">
    <img class="logo" src="/app/gestao-192.png" alt="">
    <h2>Recuperar senha</h2>
    <p class="sub">Enviamos um link para o seu e-mail.</p>

    @if(session('success'))<div class="sucesso">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="erro">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="erro">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('password.email') }}">
        @csrf
        <label for="email">E-mail</label>
        <input type="email" id="email" name="email" value="{{ old('email') }}" required autocomplete="username" autocapitalize="none">
        @include('partials.turnstile')
        <button type="submit">Enviar link</button>
    </form>

    <a href="{{ route('login') }}">Voltar para o login</a>
</div>
</body>
</html>
