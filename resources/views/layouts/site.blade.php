@php
    $config = $config ?? \App\Models\Configuracao::first() ?? new \App\Models\Configuracao();
    $nomeEmpresa = $config->nome_empresa ?: 'Provedor';
    $zap = preg_replace('/\D/', '', preg_replace('/^\+?55/', '', (string) $config->whatsapp));
    $insta = trim((string) $config->instagram);
    if ($insta !== '' && !\Illuminate\Support\Str::startsWith($insta, ['http://', 'https://'])) {
        $insta = 'https://' . ltrim($insta, '@/');
    }
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@hasSection('titulo')@yield('titulo') - @endif{{ $nomeEmpresa }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ @filemtime(public_path('css/style.css')) }}">
@include('partials.site_icone')
</head>
<body>
    @include('partials.site_menu')

    <main>
        @yield('conteudo')
    </main>

    <footer class="site-rodape">
        <div class="container rodape-grade">
            <div>
                <div class="rodape-marca"><i class="fas fa-wifi"></i> {{ $nomeEmpresa }}</div>
                <p>Internet rápida e suporte de verdade, perto de você.</p>
            </div>
            <div>
                <h4>Atendimento</h4>
                <ul>
                    @if($config->mostrar_whatsapp && $zap)
                        <li><a href="https://wa.me/55{{ $zap }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> {{ $config->whatsapp }}</a></li>
                    @endif
                    @if($config->mostrar_telefone && $config->telefone)
                        <li><a href="tel:{{ preg_replace('/\D/', '', $config->telefone) }}"><i class="fas fa-phone"></i> {{ $config->telefone }}</a></li>
                    @endif
                    @if($config->mostrar_email && $config->email)
                        <li><a href="mailto:{{ $config->email }}"><i class="fas fa-envelope"></i> {{ $config->email }}</a></li>
                    @endif
                    @if($config->mostrar_instagram && $insta)
                        <li><a href="{{ $insta }}" target="_blank" rel="noopener"><i class="fab fa-instagram"></i> Instagram</a></li>
                    @endif
                </ul>
            </div>
            <div>
                <h4>Para o cliente</h4>
                <ul>
                    <li><a href="{{ url('/area-do-cliente') }}"><i class="fas fa-user"></i> Área do Cliente</a></li>
                    @if(\App\Support\Marca::apkCliente())<li><a href="{{ \App\Support\Marca::apkCliente() }}" download><i class="fab fa-android"></i> Baixar o app (Android)</a></li>@endif
                    <li><a href="{{ url('/segunda-via') }}"><i class="fas fa-barcode"></i> 2ª via do boleto</a></li>
                    @if($config->desbloqueio_site)
                        <li><a href="{{ url('/desbloquear') }}"><i class="fas fa-unlock"></i> Desbloquear internet</a></li>
                    @endif
                    <li><a href="{{ url('/planos') }}"><i class="fas fa-list"></i> Planos</a></li>
                </ul>
            </div>
        </div>
        <div class="rodape-copy">© {{ date('Y') }} {{ $nomeEmpresa }}</div>
    </footer>

    <div class="floating-icons">
        @if($zap)
            <a href="https://wa.me/55{{ $zap }}" target="_blank" rel="noopener" class="whatsapp-btn" aria-label="WhatsApp"><i class="fab fa-whatsapp"></i></a>
        @endif
        @if($config->mostrar_instagram && $insta)
            <a href="{{ $insta }}" target="_blank" rel="noopener" class="instagram-btn" aria-label="Instagram"><i class="fab fa-instagram"></i></a>
        @endif
    </div>
</body>
</html>
