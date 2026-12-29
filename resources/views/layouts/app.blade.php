<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Painel Administrativo')</title>
@include('partials.gestao_pwa_head')

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400;14..32,500;14..32,600;14..32,700&display=swap" rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">

    <!-- Seu CSS personalizado -->
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/escuro.css') }}?v={{ @filemtime(public_path('css/escuro.css')) }}">
    {{-- Antes de desenhar a página, para não piscar branco --}}
    <script>try { if (localStorage.getItem('tema') === 'escuro') { document.documentElement.classList.add('escuro'); } } catch (e) {}</script>

    <style>
        /* O painel ocupa sempre a janela inteira. Antes era 100dvh, que em alguns navegadores
           fica menor que a janela depois de redimensionar e deixava uma faixa cinza embaixo. */
        html, body { height: 100%; overflow: hidden; }
        .app-container, .app-container > .main-content, .app-container > .sidebar { height: 100%; }
        {!! \App\Support\Aparencia::css() !!}
        .sidebar-brand .logo-empresa { height: 38px; max-width: 170px; object-fit: contain; flex: none; }
    </style>

    @stack('styles')
</head>
<body>
    <div class="app-container">
        <!-- Sidebar -->
        @include('partials.sidebar')

        <!-- Conteúdo principal -->
        <div class="main-content">
            <!-- Topbar -->
            @include('partials.topbar')

            <!-- Página -->
            <main class="page-content">
                @include('partials.gestao_pwa_instalar')
                @yield('content')
            </main>
        </div>
    </div>

    @include('partials.barra_inferior')

    <!-- Scripts -->
    <script src="{{ asset('js/admin.js') }}?v={{ @filemtime(public_path('js/admin.js')) }}"></script>
    @stack('scripts')
</body>
</html>