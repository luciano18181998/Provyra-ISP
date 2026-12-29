{{-- Paginação 1 2 3 ... : @include('partials.paginacao', ['p' => $paginador]) --}}
@if($p->lastPage() > 1)
    <div style="display:flex;gap:6px;justify-content:center;align-items:center;flex-wrap:wrap;margin:12px 0;">
        @if($p->onFirstPage())
            <span class="btn btn-sm btn-secondary disabled">&laquo; Anterior</span>
        @else
            <a class="btn btn-sm btn-secondary" href="{{ $p->previousPageUrl() }}">&laquo; Anterior</a>
        @endif
        @php
            $atualPg = $p->currentPage(); $ultimaPg = $p->lastPage();
            $paginasPg = collect([1, $ultimaPg])->merge(range(max(1, $atualPg - 2), min($ultimaPg, $atualPg + 2)))->unique()->sort()->values();
            $anteriorPg = 0;
        @endphp
        @foreach($paginasPg as $pg)
            @if($pg - $anteriorPg > 1)<span>…</span>@endif
            @if($pg == $atualPg)
                <span class="btn btn-sm btn-primary">{{ $pg }}</span>
            @else
                <a class="btn btn-sm btn-secondary" href="{{ $p->url($pg) }}">{{ $pg }}</a>
            @endif
            @php $anteriorPg = $pg; @endphp
        @endforeach
        @if($p->hasMorePages())
            <a class="btn btn-sm btn-secondary" href="{{ $p->nextPageUrl() }}">Próxima &raquo;</a>
        @else
            <span class="btn btn-sm btn-secondary disabled">Próxima &raquo;</span>
        @endif
    </div>
@endif
