@extends('segunda_via.layout')
@section('titulo', 'Minhas faturas')
@section('conteudo')
    <h1>Olá, {{ $nome }}!</h1>
    <p class="sub">Suas faturas em aberto. Por segurança, esta página fecha sozinha às {{ \Carbon\Carbon::createFromTimestamp($expira)->timezone('America/Sao_Paulo')->format('H:i') }}.</p>

    @if($errors->any())
        <div class="msg erro">{{ $errors->first() }}</div>
    @endif

    @forelse($abertas as $f)
        @php $vencida = $f['vencimento']->lt(today()); @endphp
        <div class="fatura">
            <div class="topo">
                <div>
                    <strong>R$ {{ number_format($f['valor'], 2, ',', '.') }}</strong><br>
                    <small>Vence {{ $f['vencimento']->format('d/m/Y') }} · parcela {{ $f['parcela'] }}</small>
                </div>
                <span class="tag {{ $vencida ? 'vencida' : 'aberta' }}">{{ $vencida ? 'Vencida' : 'Em aberto' }}</span>
            </div>

            @if($f['pix'])
                <button type="button" class="btn-green" onclick="copiar(this, @js($f['pix']))">Copiar Pix copia e cola</button>
            @endif
            @if($f['linha'])
                <div class="linha">{{ $f['linha'] }}</div>
                <button type="button" class="btn-light" onclick="copiar(this, @js($f['linha']))">Copiar código do boleto</button>
            @endif
            @if($f['link'])
                <a class="btn {{ $f['pix'] ? 'btn-light' : 'btn-green' }}" href="{{ $f['link'] }}" target="_blank" rel="noopener noreferrer">{{ $f['pix'] ? 'Abrir fatura (QR Code)' : 'Pagar com boleto ou Pix' }}</a>
            @endif
            @if($f['pdf'])
                <a class="btn btn-light" href="{{ route('segunda_via.pdf', $f['pdf']) }}" target="_blank" rel="noopener noreferrer">Baixar PDF do boleto</a>
            @endif
        </div>
    @empty
        <div class="msg info">Você não tem faturas em aberto. 🎉</div>
    @endforelse

    @if($pagas->isNotEmpty())
        <h3 style="margin: 22px 0 4px; font-size: 16px;">Últimos pagamentos</h3>
        @foreach($pagas as $p)
            <div class="fatura topo" style="display:flex; justify-content:space-between;">
                <span>{{ \Carbon\Carbon::parse($p->vencimento)->format('m/Y') }} — R$ {{ number_format($p->valor, 2, ',', '.') }}</span>
                <span class="tag paga">Paga</span>
            </div>
        @endforeach
    @endif

    <form method="POST" action="{{ route('segunda_via.sair') }}">
        @csrf
        <button type="submit" class="btn-light">Sair</button>
    </form>
@endsection
