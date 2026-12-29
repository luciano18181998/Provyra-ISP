@php $R = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.'); @endphp
            <div class="item">
                <div class="lin">
                    <div><b>{{ $R($f['valor']) }}</b> <span class="muted">· vence {{ $f['vencimento']->format('d/m/Y') }} · parcela {{ $f['parcela'] }}</span></div>
                    <span class="tag {{ $f['vencida'] ? 't-red' : 't-yel' }}">{{ $f['vencida'] ? 'Vencida' : 'Em aberto' }}</span>
                </div>
                @if($f['linha'])<div class="codigo">{{ $f['linha'] }}</div>@endif
                @if($f['link'])<a class="btn btn-sm" href="{{ $f['link'] }}" target="_blank" rel="noopener noreferrer">Abrir fatura / Pix</a>@endif
                @if($f['linha'])<button type="button" class="btn btn-sm btn-light" onclick="copiar(this, @js($f['linha']))">Copiar código</button>@endif
                @if($f['pix'])<button type="button" class="btn btn-sm btn-green" onclick="copiar(this, @js($f['pix']))">Copiar Pix</button>@endif
                @if(!$f['link'] && !$f['linha'] && !$f['pix'] && !$f['pdf'])<div class="muted" style="margin-top:6px;">💵 Pagamento em dinheiro com a nossa equipe.</div>@endif
                @if($f['pdf'])<a class="btn btn-sm btn-light" href="{{ route('portal.boleto', $f['pdf']) }}" target="_blank" rel="noopener">Baixar boleto</a>@endif
            </div>
