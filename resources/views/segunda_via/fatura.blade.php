@extends('segunda_via.layout')
@section('titulo', 'Fatura')
@section('conteudo')
    @php $vencida = $situacao === 'aberta' && $vencimento->lt(now('America/Sao_Paulo')->startOfDay()->shiftTimezone($vencimento->timezone)); @endphp
    <h1>Olá, {{ $nome }}!</h1>
    <p class="sub">Fatura da sua internet · parcela {{ $parcela }}</p>

    <div class="fatura topo" style="display:flex; justify-content:space-between; align-items:center;">
        <div>
            <strong style="font-size:24px;">R$ {{ number_format($valor, 2, ',', '.') }}</strong><br>
            <small>{{ $vencida ? 'Venceu' : 'Vencimento' }} {{ $vencimento->format('d/m/Y') }}</small>
        </div>
        @if($situacao === 'paga')<span class="tag paga">Paga</span>
        @elseif($situacao === 'aberta')<span class="tag {{ $vencida ? 'vencida' : 'aberta' }}">{{ $vencida ? 'Vencida' : 'Em aberto' }}</span>@endif
    </div>

    @if($situacao === 'paga')
        <div class="msg info" style="margin-top:16px;">Esta fatura já está paga. Obrigado! 🎉</div>
    @elseif($situacao === 'indisponivel')
        <div class="msg info" style="margin-top:16px;">Esta fatura não está mais disponível. Veja as suas faturas em aberto na segunda via.</div>
        <a class="btn" href="{{ route('segunda_via.index') }}">Segunda via</a>
    @else
        @if($vencida)<p class="sub" style="margin:10px 0 0;">Fatura vencida pode ter multa e juros. O valor certo aparece no app do banco.</p>@endif

        @if($pix)
            <div style="text-align:center; margin-top:18px;">
                <strong>Pague com Pix</strong>
                <p class="sub" style="margin:2px 0 8px;">Aponte a câmera do app do banco ou copie o código</p>
                <img src="{{ $qr }}" alt="QR Code do Pix" style="width:230px; max-width:100%; image-rendering:pixelated;">
            </div>
            <button type="button" class="btn-green" onclick="copiar(this, @js($pix))">Copiar código Pix</button>
        @endif

        @if($linha)
            <div style="text-align:center; margin-top:26px;">
                <strong>Ou pague com o boleto</strong>
                @if($barras)<img src="{{ $barras }}" alt="Código de barras do boleto" style="display:block; width:100%; height:70px; margin-top:10px;">@endif
            </div>
            <button type="button" onclick="copiar(this, @js(preg_replace('/\D/', '', $linha)))">Copiar código de barras</button>
        @endif

        @if(!$pix && !$linha)
            <div class="msg info" style="margin-top:16px;">Não consegui carregar os códigos agora. Tente de novo em alguns minutos ou fale com a gente.</div>
        @endif
    @endif
@endsection
