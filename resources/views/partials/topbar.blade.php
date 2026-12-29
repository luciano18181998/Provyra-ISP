<header class="topbar">
    <div class="topbar-left">
        <button class="sidebar-toggle" id="sidebarToggle">
            <i class="fas fa-bars"></i>
        </button>
        <span class="page-title">@yield('page-title', 'Painel')</span>
    </div>

    <div class="topbar-right">
        <button type="button" class="botao-tema" id="botaoTema" title="Tema escuro" aria-label="Tema escuro"><i class="fas fa-moon"></i></button>
        <div class="user-info">
            <i class="fas fa-user-circle"></i>
            <span>{{ auth()->user()->name }}</span>
            <span class="badge-role">{{ auth()->user()->nivel ?? 'Usuário' }}</span>
        </div>
    </div>
</header>