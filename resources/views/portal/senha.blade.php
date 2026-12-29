@extends('portal.layout')
@section('titulo', 'Senha')
@section('conteudo')
    <div class="card">
        <h2>{{ $primeiro ? 'Crie a sua senha' : 'Trocar a senha' }}</h2>
        <p class="sub">Mínimo de 8 caracteres. Não use o seu CPF.</p>
        <form method="POST" action="{{ route('portal.senha.salvar') }}">
            @csrf
            @unless($primeiro)
                <label for="atual">Senha atual</label>
                <input type="password" id="atual" name="atual" required autocomplete="current-password">
            @endunless
            <label for="nova">Senha nova</label>
            <input type="password" id="nova" name="nova" required minlength="8" maxlength="100" autocomplete="new-password">
            <label for="nova_confirmation">Repita a senha nova</label>
            <input type="password" id="nova_confirmation" name="nova_confirmation" required minlength="8" maxlength="100" autocomplete="new-password">
            <button type="submit" class="btn btn-green">Salvar senha</button>
        </form>
    </div>
@endsection
