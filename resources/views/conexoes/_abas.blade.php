<div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:16px;">
    @foreach([['conexoes.index', 'fa-list', 'Histórico de conexões'], ['conexoes.quem_era', 'fa-search', 'Quem era? (IP + hora)'], ['conexoes.consumo', 'fa-chart-bar', 'Consumo'], ['conexoes.configuracao', 'fa-cog', 'Configurar RB']] as [$r, $i, $t])
        <a href="{{ route($r) }}" class="btn {{ request()->routeIs($r) ? 'btn-primary' : 'btn-secondary' }}"><i class="fas {{ $i }}"></i> {{ $t }}</a>
    @endforeach
</div>
@if(session('success'))<div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>@endif
