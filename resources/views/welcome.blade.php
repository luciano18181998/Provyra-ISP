@extends('layouts.site')

@section('conteudo')
    <!-- Hero Section -->
    <section class="hero">
        <div class="container">
            <div class="hero-content">
                <div class="hero-text">
                    <h1>CONECTANDO VOCÊ AO MUNDO COM <span>QUALIDADE</span> E CONFIANÇA</h1>
                    <p>Internet rápida, suporte eficiente e planos que cabem no seu bolso. Venha fazer parte da {{ $config->nome_empresa ?? 'Provedor' }}!</p>
                    <div class="hero-buttons">
                        <a href="{{ url('/planos') }}" class="btn-primary">
                            <i class="fas fa-list"></i> Ver Planos
                        </a>
                        <a href="{{ url('/contato') }}" class="btn-secondary">
                            <i class="fas fa-paper-plane"></i> Entre em contato
                        </a>
                    </div>
                </div>
                <div class="hero-image">
                    <img src="{{ \App\Support\Aparencia::imagemDestaque() }}" alt="Logo da {{ $config->nome_empresa ?? 'Provedor' }}" class="logo-img" onerror="this.style.display='none'; document.getElementById('logoFallback').style.display='flex';">
                    <div class="logo-fallback" id="logoFallback">
                        <i class="fas fa-wifi"></i>
                        <span>{{ $config->nome_empresa ?? 'Provedor' }}</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Atalhos do cliente -->
    <section class="atalhos">
        <div class="container atalhos-grade">
            <a href="{{ url('/area-do-cliente') }}" class="atalho">
                <i class="fas fa-user-circle"></i>
                <div><b>Área do Cliente</b><span>Faturas, notas, consumo e Wi-Fi</span></div>
            </a>
            <a href="{{ url('/segunda-via') }}" class="atalho">
                <i class="fas fa-barcode"></i>
                <div><b>2ª via do boleto</b><span>Pague com boleto ou Pix</span></div>
            </a>
            @if($config->desbloqueio_site)
                <a href="{{ url('/desbloquear') }}" class="atalho">
                    <i class="fas fa-unlock-alt"></i>
                    <div><b>Desbloquear internet</b><span>Liberação de confiança</span></div>
                </a>
            @endif
            <a href="{{ url('/planos') }}" class="atalho">
                <i class="fas fa-rocket"></i>
                <div><b>Planos</b><span>Escolha a velocidade ideal</span></div>
            </a>
        </div>
    </section>

    <!-- Features Section -->
    <section class="features">
        <div class="container">
            <div class="section-title">
                <h2>Por que escolher a {{ $config->nome_empresa ?? 'Provedor' }}?</h2>
                <p>Oferecemos os melhores serviços de internet com qualidade e suporte excepcional</p>
            </div>

            <div class="features-grid">
                <div class="feature-card">
                    <div class="feature-icon"><i class="fas fa-bolt"></i></div>
                    <h3>Internet Rápida</h3>
                    <p>Velocidade de conexão que atende todas as suas necessidades, de trabalho a entretenimento.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon"><i class="fas fa-headset"></i></div>
                    <h3>Suporte 24/7</h3>
                    <p>Nossa equipe de suporte está disponível a qualquer hora para resolver seus problemas.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon"><i class="fas fa-hand-holding-usd"></i></div>
                    <h3>Preços Acessíveis</h3>
                    <p>Planos que cabem no seu bolso sem abrir mão da qualidade do serviço.</p>
                </div>
            </div>
        </div>
    </section>
@endsection
