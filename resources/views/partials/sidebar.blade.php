<aside class="sidebar">
    <div class="sidebar-brand">
        @if($logoEmpresa = \App\Support\Aparencia::logoEm('menu_painel'))
            <img src="{{ $logoEmpresa }}" alt="{{ \App\Support\Aparencia::nome() }}" class="logo-empresa">
            @if(\App\Support\Aparencia::nomeComLogo())<span>{{ \App\Support\Aparencia::nome() }}</span>@endif
        @else
            <i class="fas fa-tower-broadcast"></i>
            <span>{{ \App\Support\Aparencia::nome() }}</span>
        @endif
    </div>

    <nav class="sidebar-nav">
        <ul>
            @php
                $nivel = auth()->user()->nivel ?? '';
            @endphp

            <!-- Dashboard (todos autenticados) -->
            <li class="nav-item {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                <a href="{{ route('admin.dashboard') }}">
                    <i class="fas fa-chart-pie"></i>
                    <span>Dashboard</span>
                </a>
            </li>

            @if(\App\Support\Permissao::whatsapp())
            <li class="nav-item {{ request()->routeIs('whatsapp.chat') ? 'active' : '' }}">
                <a href="{{ route('whatsapp.chat') }}">
                    <i class="fab fa-whatsapp"></i>
                    <span>WhatsApp</span>
                    @php $waNaoLidas = \App\Models\WhatsappConversa::sum('nao_lidas'); @endphp
                    @if($waNaoLidas)<span style="background:#16a34a;color:#fff;border-radius:10px;padding:0 7px;font-size:11px;margin-left:6px;">{{ $waNaoLidas }}</span>@endif
                </a>
            </li>
            @endif

            <!-- Módulo Clientes (Admin e Técnico) -->
            @if(in_array($nivel, ['Administrador', 'Tecnico']))
                <li class="nav-section">GESTÃO DE CLIENTES</li>
                <li class="nav-item {{ request()->routeIs('clientes.*') ? 'active' : '' }}">
                    <a href="{{ route('clientes.index') }}">
                        <i class="fas fa-users"></i>
                        <span>Clientes</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('pppoes.*') ? 'active' : '' }}">
                    <a href="{{ route('pppoes.index') }}">
                        <i class="fas fa-wifi"></i>
                        <span>PPPoE</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('onts.*') ? 'active' : '' }}">
                    <a href="{{ route('onts.index') }}">
                        <i class="fas fa-satellite-dish"></i>
                        <span>ONTs (TR-069)</span>
                    </a>
                </li>
                @if($nivel === 'Administrador' && ($oltMenu = \App\Models\Olt::where('marca', 'cianet')->orderBy('id')->value('id')))
                {{-- Só abre a tela: quem conecta na OLT é o botão "Buscar" de lá --}}
                <li class="nav-item {{ request()->routeIs('olts.onus') && request('liberar') ? 'active' : '' }}">
                    <a href="{{ route('olts.onus', ['id' => $oltMenu, 'liberar' => 1]) }}">
                        <i class="fas fa-bolt"></i>
                        <span>Liberar ONT</span>
                    </a>
                </li>
                @endif
                @if($nivel === 'Administrador')
                <li class="nav-item {{ request()->routeIs('conexoes.*') ? 'active' : '' }}">
                    <a href="{{ route('conexoes.index') }}">
                        <i class="fas fa-history"></i>
                        <span>Conexões (IP / consumo)</span>
                    </a>
                </li>
                @endif
                <li class="nav-item {{ request()->routeIs('mapa.index') ? 'active' : '' }}">
                    <a href="{{ route('mapa.index') }}">
                        <i class="fas fa-map-marked-alt"></i>
                        <span>Mapa</span>
                    </a>
                </li>
            @endif

            <!-- NOVO: Módulo Financeiro (Admin e Financeiro) -->
            @if(in_array($nivel, ['Administrador', 'Financeiro']))
                <li class="nav-section">FINANCEIRO</li>
                <li class="nav-item {{ request()->routeIs('carnes.*') ? 'active' : '' }}">
                    <a href="{{ route('carnes.index') }}">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span>Carnês</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('boletos.*') ? 'active' : '' }}">
                    <a href="{{ route('boletos.index') }}">
                        <i class="fas fa-university"></i>
                        <span>Boletos Bancos</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('cobrancas.*') ? 'active' : '' }}">
                    <a href="{{ route('cobrancas.index') }}">
                        <i class="fas fa-globe"></i>
                        <span>Cobrança Online</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('dinheiro.*') ? 'active' : '' }}">
                    <a href="{{ route('dinheiro.index') }}">
                        <i class="fas fa-money-bill-wave"></i>
                        <span>Mensalidades em dinheiro</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('bloqueios.*') ? 'active' : '' }}">
                    <a href="{{ route('bloqueios.index') }}">
                        <i class="fas fa-user-lock"></i>
                        <span>Bloqueios</span>
                    </a>
                </li>
                @if(\App\Support\Ajustes::emiteNota())
                <li class="nav-item {{ request()->routeIs('notas.*') && !request()->routeIs('notas.pagamentos*') ? 'active' : '' }}">
                    <a href="{{ route('notas.index') }}">
                        <i class="fas fa-file-invoice"></i>
                        <span>Notas Fiscais (NFCom)</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('notas.pagamentos*') ? 'active' : '' }}">
                    <a href="{{ route('notas.pagamentos') }}">
                        <i class="fas fa-hand-holding-usd"></i>
                        <span>Quem pagou (nota)</span>
                    </a>
                </li>
                @endif
                <li class="nav-item {{ request()->routeIs('contabilidade.*') ? 'active' : '' }}">
                    <a href="{{ route('contabilidade.index') }}">
                        <i class="fas fa-calculator"></i>
                        <span>Contabilidade</span>
                    </a>
                </li>
            @endif

            <!-- Módulos exclusivos do Administrador -->
            @if($nivel === 'Administrador')
                <li class="nav-section">ADMINISTRAÇÃO</li>
                <li class="nav-item {{ request()->routeIs('configuracao.pagina_bloqueio*') ? 'active' : '' }}">
                    <a href="{{ route('configuracao.pagina_bloqueio') }}">
                        <i class="fas fa-ban"></i>
                        <span>Página de bloqueio</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('tr069.config.*') ? 'active' : '' }}">
                    <a href="{{ route('tr069.config.index') }}">
                        <i class="fas fa-network-wired"></i>
                        <span>TR-069 (config.)</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('whatsapp.config.*') ? 'active' : '' }}">
                    <a href="{{ route('whatsapp.config.index') }}">
                        <i class="fab fa-whatsapp-square"></i>
                        <span>WhatsApp (config.)</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('users.*') ? 'active' : '' }}">
                    <a href="{{ route('users.index') }}">
                        <i class="fas fa-user-cog"></i>
                        <span>Usuários</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('regioes.*') ? 'active' : '' }}">
                    <a href="{{ route('regioes.index') }}">
                        <i class="fas fa-map-pin"></i>
                        <span>Regiões</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('planos.*') ? 'active' : '' }}">
                    <a href="{{ route('planos.index') }}">
                        <i class="fas fa-tags"></i>
                        <span>Planos</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('ctos.*') ? 'active' : '' }}">
                    <a href="{{ route('ctos.index') }}">
                        <i class="fas fa-server"></i>
                        <span>CTOs</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('vlans.*') ? 'active' : '' }}">
                    <a href="{{ route('vlans.index') }}">
                        <i class="fas fa-layer-group"></i>
                        <span>VLANs</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('mikrotiks.*') ? 'active' : '' }}">
                    <a href="{{ route('mikrotiks.index') }}">
                        <i class="fas fa-network-wired"></i>
                        <span>MikroTiks</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('olts.*') && !request('liberar') ? 'active' : '' }}">
                    <a href="{{ route('olts.index') }}">
                        <i class="fas fa-project-diagram"></i>
                        <span>OLTs</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('pppoe_backups.*') ? 'active' : '' }}">
                    <a href="{{ route('pppoe_backups.index') }}">
                        <i class="fas fa-hdd"></i>
                        <span>Backup PPPoE</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('rbplanos.*') ? 'active' : '' }}">
                    <a href="{{ route('rbplanos.index') }}">
                        <i class="fas fa-satellite-dish"></i>
                        <span>RBPlanos</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('configuracao.index') ? 'active' : '' }}">
                    <a href="{{ route('configuracao.index') }}">
                        <i class="fas fa-cog"></i>
                        <span>Configurações</span>
                    </a>
                </li>
                <li class="nav-item {{ request()->routeIs('bancos.config.*') ? 'active' : '' }}">
                    <a href="{{ route('bancos.config.index') }}">
                        <i class="fas fa-university"></i>
                        <span>Bancos / APIs</span>
                    </a>
                </li>
                @if(\App\Support\Ajustes::emiteNota())
                <li class="nav-item {{ request()->routeIs('nfcom.config.*') ? 'active' : '' }}">
                    <a href="{{ route('nfcom.config.index') }}">
                        <i class="fas fa-receipt"></i>
                        <span>Nota Fiscal (config.)</span>
                    </a>
                </li>
                @endif
            @endif

            <!-- Logout -->
            <li class="nav-item logout">
                <a href="#" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Sair</span>
                </a>
                <form id="logout-form" action="{{ route('logout') }}" method="POST" style="display:none;">
                    @csrf
                </form>
            </li>
        </ul>
    </nav>
</aside>