<!DOCTYPE html>
<html>
<head>
    <title>Redefinir Senha</title>
</head>
<body>

<h2>Nova Senha</h2>

<form method="POST" action="{{ route('password.update') }}">
    @csrf

    <input type="hidden"
           name="token"
           value="{{ $token }}">

    <div>
        <label>E-mail</label>
        <input type="email"
               name="email"
               value="{{ $email }}"
               required>
    </div>

    <br>

    <div>
        <label>Nova Senha</label>
        <input type="password"
               name="password"
               required>
    </div>

    <br>

    <div>
        <label>Confirmar Senha</label>
        <input type="password"
               name="password_confirmation"
               required>
    </div>

    <br>

    <button type="submit">
        Alterar Senha
    </button>

</form>

</body>
</html>