@extends('portal.layout')
@section('titulo', 'Faturas e notas')
@section('conteudo')
    @php $R = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.'); @endphp

    <div class="card">
        <div class="grade">
            <div class="box"><small>Plano</small><b>{{ $cliente->plano->nome ?? ($cliente->valor_plano ? $R($cliente->valor_plano) : '-') }}</b></div>
            <div class="box"><small>Situação</small>
                @if($cliente->bloqueado)<span class="tag t-red">Bloqueado</span>@else<span class="tag t-grn">Ativo</span>@endif
            </div>
            <div class="box"><small>Em aberto</small><b>{{ count($abertas) }}</b></div>
        </div>
        @if($cliente->bloqueado)
            @if($desbloqueio['ligado'] && $desbloqueio['pode'])
                <form method="POST" action="{{ route('portal.desbloquear') }}" onsubmit="this.querySelector('button').disabled=true; this.querySelector('button').textContent='Liberando...';">
                    @csrf
                    <button type="submit" class="btn btn-green">🔓 Desbloquear minha internet agora</button>
                </form>
                <p class="muted" style="margin:8px 0 0;">Libera por {{ $desbloqueio['dias'] }} dias, uma vez, enquanto você paga a fatura vencida abaixo.</p>
            @elseif($desbloqueio['ligado'])
                <div class="msg erro" style="margin:12px 0 0;">Você já usou o desbloqueio de confiança. Pague a fatura vencida abaixo: depois de pago, a internet volta sozinha.</div>
            @else
                <div class="msg info" style="margin:12px 0 0;">Para liberar a internet, pague a fatura vencida abaixo ou fale com o suporte.</div>
            @endif
        @elseif($desbloqueio['ate'])
            <div class="msg info" style="margin:12px 0 0;">🔓 Internet liberada em confiança até <b>{{ $desbloqueio['ate'] }}</b>. Pague até lá para não ser bloqueado de novo.</div>
        @endif
    </div>

    <div class="card">
        <h2>Faturas em aberto</h2>
        @php
            // Mostra as vencidas e as 2 próximas; o resto do carnê fica em "Ver as próximas parcelas"
            $abertasCol = collect($abertas);
            $vencidas = $abertasCol->where('vencida', true);
            $aVencer = $abertasCol->where('vencida', false)->values();
            $primeiras = $vencidas->concat($aVencer->take(2));
            $depois = $aVencer->slice(2);
        @endphp
        @if($abertasCol->isEmpty())
            <p class="muted">Nenhuma fatura em aberto. 🎉</p>
        @endif
        @foreach($primeiras as $f)
            @include('portal.fatura_item', ['f' => $f])
        @endforeach
        @if($depois->count())
            <details class="mais">
                <summary>Ver as próximas {{ $depois->count() }} parcelas ▾</summary>
                @foreach($depois as $f)
                    @include('portal.fatura_item', ['f' => $f])
                @endforeach
            </details>
        @endif
    </div>

    <div class="card" id="pagamentos">
        <h2>Pagamentos <span class="muted" style="font-weight:400;">({{ $pagas->total() }})</span></h2>
        @if($pagas->isEmpty())
            <p class="muted">Nenhum pagamento registrado ainda.</p>
        @else
            <table>
                <thead><tr><th>Vencimento</th><th>Parcela</th><th>Valor</th><th class="esconde-cel">Pago em</th></tr></thead>
                <tbody>
                @foreach($pagas as $p)
                    <tr>
                        <td>{{ \Carbon\Carbon::parse($p->vencimento)->format('d/m/Y') }}</td>
                        <td>{{ $p->parcela }}/{{ $p->quantidade_parcelas }}</td>
                        <td>{{ $R($p->valor_pago ?: $p->valor) }}</td>
                        <td class="esconde-cel">{{ $p->data_pagamento ? \Carbon\Carbon::parse($p->data_pagamento)->format('d/m/Y') : '-' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @include('portal.paginacao', ['p' => $pagas])
        @endif
    </div>

    @if(\App\Support\Ajustes::emiteNota() || $notas->total())
    <div class="card" id="notas">
        <h2>Notas fiscais <span class="muted" style="font-weight:400;">({{ $notas->total() }})</span></h2>
        @forelse($notas as $n)
            <div class="item"><div class="lin">
                <div><b>Nº {{ $n->numero }}</b> <span class="muted">· {{ preg_match('/^(\d{4})-?(\d{2})$/', (string) $n->competencia, $cm) ? $cm[2] . '/' . $cm[1] : ($n->competencia ?: optional($n->emitida_em)->format('m/Y')) }} · {{ $R($n->valor) }}</span></div>
                <a class="btn btn-sm" href="{{ route('portal.nota', $n->id) }}" target="_blank" rel="noopener">Ver nota (PDF)</a>
            </div></div>
        @empty
            <p class="muted">Nenhuma nota fiscal emitida ainda.</p>
        @endforelse
        @include('portal.paginacao', ['p' => $notas])
    </div>
    @endif
@endsection
