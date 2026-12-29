@extends('segunda_via.layout')
@section('titulo', 'Segunda via')
@section('conteudo')
    <h1>🧾 Segunda via</h1>
    <p class="sub">Consulte e pague suas faturas. Para sua segurança, confirmamos dois dados do seu cadastro.</p>

    @if($errors->any())
        <div class="msg erro">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('segunda_via.entrar') }}" autocomplete="off">
        @csrf
        <label for="identificacao">CPF/CNPJ ou usuário PPPoE</label>
        <input type="text" id="identificacao" name="identificacao" value="{{ old('identificacao') }}" placeholder="Ex: 000.000.000-00" required maxlength="60" autofocus>

        <label for="telefone_final">4 últimos dígitos do telefone cadastrado</label>
        <input type="tel" id="telefone_final" name="telefone_final" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" placeholder="Ex: 1234" required>

        @include('partials.turnstile', ['turnstilePagina' => 'segunda_via'])
        <button type="submit">Ver minhas faturas</button>
    </form>

    <div class="links">
        <a class="btn btn-light" href="{{ route('desbloqueio.publico') }}">🔓 Desbloquear internet</a>
    </div>
@endsection
