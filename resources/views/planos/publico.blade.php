@extends('layouts.site')
@section('titulo', 'Planos')

@php
    $zapPlano = preg_replace('/\D/', '', preg_replace('/^\+?55/', '', (string) $config->whatsapp));
@endphp

@section('conteudo')
    <section class="pagina-topo">
        <div class="container">
            <h1>Nossos planos</h1>
            <p>Escolha sua região e veja os planos disponíveis para você.</p>
        </div>
    </section>

    <section class="pagina-corpo">
        <div class="container">
            @if($regioes->count() > 1)
                <div class="filtro-regioes" role="tablist">
                    <button type="button" class="chip ativo" data-regiao="">Todas as regiões</button>
                    @foreach($regioes as $regiao)
                        <button type="button" class="chip" data-regiao="{{ $regiao->id }}">{{ $regiao->nome }}</button>
                    @endforeach
                </div>
            @endif

            @if($planos->isEmpty())
                <div class="aviso-vazio">
                    <i class="fas fa-info-circle"></i>
                    Ainda não há planos publicados. Fale com a gente para saber o que atende o seu endereço.
                    <div><a href="{{ url('/contato') }}" class="btn-primary"><i class="fas fa-paper-plane"></i> Entrar em contato</a></div>
                </div>
            @else
                <div class="planos-grade" id="lista-planos">
                    @foreach($planos as $plano)
                        @php
                            $valor = number_format((float) $plano->valor, 2, ',', '.');
                            [$reais, $centavos] = explode(',', $valor);
                            $msg = 'Olá! Tenho interesse no plano ' . $plano->nome . ($plano->regiao ? ' (' . $plano->regiao->nome . ')' : '') . '.';
                        @endphp
                        <div class="plano-card" data-regiao="{{ $plano->regiao_id }}">
                            @if($plano->regiao)
                                <span class="plano-regiao"><i class="fas fa-map-marker-alt"></i> {{ $plano->regiao->nome }}</span>
                            @endif
                            <h3>{{ $plano->nome }}</h3>
                            <div class="plano-preco">
                                <small>R$</small><b>{{ $reais }}</b><small>,{{ $centavos }}<br>/mês</small>
                            </div>
                            @if($plano->sobre)
                                <p class="plano-sobre">{!! nl2br(e($plano->sobre)) !!}</p>
                            @endif
                            @if($zapPlano)
                                <a class="btn-primary" target="_blank" rel="noopener"
                                   href="https://wa.me/55{{ $zapPlano }}?text={{ rawurlencode($msg) }}">
                                    <i class="fab fa-whatsapp"></i> Quero este plano
                                </a>
                            @else
                                <a class="btn-primary" href="{{ url('/contato') }}"><i class="fas fa-paper-plane"></i> Quero este plano</a>
                            @endif
                        </div>
                    @endforeach
                </div>
                <p class="aviso-vazio" id="semPlanos" style="display:none;">Nenhum plano nessa região por enquanto.</p>
            @endif
        </div>
    </section>

    <script>
        document.querySelectorAll('.filtro-regioes .chip').forEach(function (chip) {
            chip.addEventListener('click', function () {
                var r = this.dataset.regiao, vis = 0;
                document.querySelectorAll('.filtro-regioes .chip').forEach(function (c) { c.classList.toggle('ativo', c === chip); });
                document.querySelectorAll('#lista-planos .plano-card').forEach(function (card) {
                    var mostra = !r || card.dataset.regiao === r;
                    card.style.display = mostra ? '' : 'none';
                    if (mostra) vis++;
                });
                document.getElementById('semPlanos').style.display = vis ? 'none' : '';
            });
        });
    </script>
@endsection
