{{-- Quem abre está sem internet: nada aqui pode depender de outro site (fontes, ícones, scripts) --}}
@php $p = \App\Support\PaginaBloqueio::class; $logo = \App\Support\Aparencia::logo(); $zap = $p::whatsapp(); @endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $p::titulo() }}{{ $config->nome_empresa ? ' - ' . $config->nome_empresa : '' }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f1f5f9; color: #0f172a; }
        .wrap { max-width: 460px; margin: 0 auto; padding: 32px 16px; }
        .card { background: #fff; border-radius: 14px; padding: 28px 22px; box-shadow: 0 2px 10px rgba(15,23,42,.08); text-align: center; }
        .logo { max-width: 200px; max-height: 80px; margin-bottom: 14px; }
        h1 { font-size: 23px; margin: 0 0 10px; }
        p { color: #475569; font-size: 16px; line-height: 1.5; margin: 0 0 20px; }
        .btn { display: block; margin-top: 12px; padding: 15px; font-size: 17px; font-weight: 600; border-radius: 10px; background: #16a34a; color: #fff; text-decoration: none; }
        .btn-light { background: #e2e8f0; color: #0f172a; }
        small { display: block; color: #64748b; margin-top: 18px; line-height: 1.45; }
        .footer { text-align: center; color: #64748b; font-size: 12px; margin-top: 18px; }
    </style>
    @include('partials.site_icone')
</head>
<body>
<div class="wrap">
    <div class="card">
        @if($logo)<img class="logo" src="{{ $logo }}" alt="{{ $config->nome_empresa }}">@endif
        <h1>{{ $p::titulo() }}</h1>
        <p>{!! nl2br(e($p::mensagem())) !!}</p>
        <a class="btn" href="{{ route('segunda_via.index') }}">Ver e pagar minha fatura</a>
        @if($config->desbloqueio_site)
            <a class="btn btn-light" href="{{ route('desbloqueio.publico') }}">Já vou pagar: liberar por confiança</a>
        @endif
        @if($zap)
            <a class="btn btn-light" href="{{ $zap }}">Falar no WhatsApp</a>
        @endif
        <small>Para abrir o aplicativo do banco{{ $zap ? ' ou o WhatsApp' : '' }}, use a internet do celular (4G/5G).</small>
    </div>
    <div class="footer">{{ $config->nome_empresa }}</div>
</div>
</body>
</html>
