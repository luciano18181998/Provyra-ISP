<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Nova senha - {{ \App\Support\Marca::gestao() }}</title>
@include('partials.gestao_pwa_head')
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #0f172a; color: #0f172a;
               min-height: 100vh; min-height: 100dvh; display: flex; justify-content: center; align-items: center; padding: 20px; }
        .card { background: #fff; width: 100%; max-width: 400px; padding: 28px 24px; border-radius: 16px; box-shadow: 0 10px 30px rgba(0,0,0,.3); }
        .logo { display: block; width: 72px; height: 72px; margin: 0 auto 6px; }
        h2 { text-align: center; margin: 0 0 4px; font-size: 22px; }
        .sub { text-align: center; color: #64748b; font-size: 14px; margin: 0 0 18px; }
        label { display: block; margin-top: 14px; font-weight: 600; font-size: 14px; }
        input[type=email], input[type=password] { width: 100%; padding: 13px; margin-top: 6px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 16px; }
        input:focus { outline: 2px solid #3b82f6; border-color: #3b82f6; }
        button { width: 100%; padding: 14px; margin-top: 20px; background: #2563eb; color: #fff; border: 0; border-radius: 10px; font-size: 16px; font-weight: 700; cursor: pointer; }
        button:hover { background: #1d4ed8; }
        .erro { background: #fee2e2; color: #7f1d1d; padding: 12px; border-radius: 10px; margin-bottom: 12px; font-size: 14px; }
        .sucesso { background: #dcfce7; color: #14532d; padding: 12px; border-radius: 10px; margin-bottom: 12px; font-size: 14px; }
        input[readonly] { background: #f1f5f9; color: #475569; }
        .dica { color: #64748b; font-size: 13px; margin: 6px 0 0; }
        a { display: block; text-align: center; margin-top: 16px; color: #2563eb; text-decoration: none; font-size: 14px; }
    </style>
</head>
<body>
<div class="card">
    <img class="logo" src="/app/gestao-192.png" alt="">
    <h2>Criar nova senha</h2>
    <p class="sub">Digite a mesma senha nos dois campos.</p>

    @if($errors->any())<div class="erro">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <label for="email">E-mail</label>
        <input type="email" id="email" name="email" value="{{ old('email', $email) }}" required autocomplete="username" autocapitalize="none" @if($email) readonly @endif>

        <label for="password">Nova senha</label>
        <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
        <p class="dica">Pelo menos 8 caracteres, com letra e número.</p>

        <label for="password_confirmation">Repita a nova senha</label>
        <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" autocomplete="new-password">

        <button type="submit">Salvar nova senha</button>
    </form>

    <a href="{{ route('password.request') }}">Pedir outro link</a>
    <a href="{{ route('login') }}">Voltar para o login</a>
</div>
</body>
</html>
