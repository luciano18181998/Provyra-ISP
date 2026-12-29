@php
    $nivelBarra = auth()->user()->nivel ?? '';
    $itensBarra = [['admin.dashboard', 'fas fa-chart-pie', 'Início', 'admin.dashboard']];
    if (in_array($nivelBarra, ['Administrador', 'Tecnico'])) {
        $itensBarra[] = ['clientes.index', 'fas fa-users', 'Clientes', 'clientes.*'];
    }
    if (in_array($nivelBarra, ['Administrador', 'Financeiro'])) {
        $itensBarra[] = ['carnes.index', 'fas fa-file-invoice-dollar', 'Carnês', 'carnes.*'];
    }
    if ($nivelBarra === 'Tecnico') {
        $itensBarra[] = ['pppoes.index', 'fas fa-network-wired', 'PPPoE', 'pppoes.*'];
    }
    if ($nivelBarra === 'Financeiro') {
        $itensBarra[] = ['boletos.index', 'fas fa-barcode', 'Boletos', 'boletos.*'];
    }
    if (\App\Support\Permissao::whatsapp()) {
        $itensBarra[] = ['whatsapp.chat', 'fab fa-whatsapp', 'WhatsApp', 'whatsapp.chat'];
    }
@endphp
<nav class="barra-inferior" aria-label="Atalhos">
    @foreach($itensBarra as [$rota, $icone, $texto, $padrao])
        <a href="{{ route($rota) }}" class="{{ request()->routeIs($padrao) ? 'ativo' : '' }}"><i class="{{ $icone }}"></i><span>{{ $texto }}</span></a>
    @endforeach
    <button type="button" id="barraMenu"><i class="fas fa-bars"></i><span>Menu</span></button>
</nav>
