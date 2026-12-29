{{-- Paginação da Área do Cliente: @include('portal.paginacao', ['p' => $paginador]) --}}
@if($p->lastPage() > 1)
    @php
        $atualPg = $p->currentPage(); $ultimaPg = $p->lastPage();
        $paginasPg = collect([1, $ultimaPg])->merge(range(max(1, $atualPg - 1), min($ultimaPg, $atualPg + 1)))->unique()->sort()->values();
        $anteriorPg = 0;
    @endphp
    <div class="paginas">
        @if($p->onFirstPage())<span class="pg off">‹</span>@else<a class="pg" href="{{ $p->previousPageUrl() }}" aria-label="Anterior">‹</a>@endif
        @foreach($paginasPg as $pg)
            @if($pg - $anteriorPg > 1)<span class="pg reti">…</span>@endif
            @if($pg == $atualPg)<span class="pg atual">{{ $pg }}</span>@else<a class="pg" href="{{ $p->url($pg) }}">{{ $pg }}</a>@endif
            @php $anteriorPg = $pg; @endphp
        @endforeach
        @if($p->hasMorePages())<a class="pg" href="{{ $p->nextPageUrl() }}" aria-label="Próxima">›</a>@else<span class="pg off">›</span>@endif
    </div>
    <div class="muted" style="text-align:center;">Mostrando {{ $p->firstItem() }}–{{ $p->lastItem() }} de {{ $p->total() }}</div>
@endif
