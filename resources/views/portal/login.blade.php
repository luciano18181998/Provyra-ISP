@extends('portal.layout')
@section('titulo', 'Entrar')
@section('conteudo')
    <div class="card">
        <img class="logo-app" src="{{ \App\Support\Aparencia::logo() ?? '/app/icone-192.png' }}" alt="" style="object-fit:contain;">
        <h1 style="text-align:center;">Área do Cliente</h1>
        <p class="sub" style="text-align:center;">Veja suas faturas, {{ \App\Support\Ajustes::emiteNota() ? 'notas fiscais, ' : '' }}o consumo da sua internet e o seu Wi-Fi.</p>
        <form method="POST" action="{{ route('portal.entrar') }}" autocomplete="on">
            @csrf
            <label for="login">E-mail ou usuário PPPoE</label>
            <input type="text" id="login" name="login" value="{{ old('login') }}" required maxlength="120" autocapitalize="none" autocomplete="username" autofocus>
            <label for="senha">Senha</label>
            <input type="password" id="senha" name="senha" required maxlength="100" autocomplete="current-password">
            <label class="lembrar"><input type="checkbox" name="lembrar" value="1" id="lembrar"> Manter conectado neste aparelho</label>
            <p class="muted" style="margin:8px 0 0;">Primeiro acesso? A senha é o seu <b>CPF</b> (só os números). Depois você cria a sua.</p>
            @include('partials.turnstile', ['turnstilePagina' => 'portal'])
            <button type="submit" class="btn">Entrar</button>
        </form>
        <a href="{{ route('segunda_via.index') }}" class="btn btn-light">Só quero a 2ª via do boleto</a>
        @if(\App\Support\Marca::apkCliente())<a href="{{ \App\Support\Marca::apkCliente() }}" class="btn btn-light so-navegador" download>📲 Baixar o app para Android</a>@endif
    </div>
    <script>
        // No app instalado já vem marcado; no navegador (pode ser computador de outra pessoa) fica desmarcado
        if (window.matchMedia('(display-mode: standalone)').matches || navigator.standalone) {
            document.getElementById('lembrar').checked = true;
        }
    </script>
@endsection
