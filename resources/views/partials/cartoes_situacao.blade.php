{{--
  Cartões de situação clicáveis (Todos / Em dia / Em atraso / Quitados).
  @include('partials.cartoes_situacao', ['acao' => route(...), 'cartoes' => $cartoes, 'situacao' => $situacao, 'busca' => $busca, 'manter' => [...]])
  Clicar filtra a tabela; a busca digitada continua valendo.
--}}
<div class="cartoes-situacao">
    @foreach($cartoes as $valor => $c)
        @php
            $q = array_filter(array_merge($manter ?? [], ['busca' => $busca, 'situacao' => (string) $valor]), fn ($v) => $v !== '' && $v !== null);
            $ativo = ($situacao ?? '') === (string) $valor;
        @endphp
        <a href="{{ $acao . ($q ? '?' . http_build_query($q) : '') }}" class="cartao-situacao {{ $ativo ? 'ativo' : '' }}" style="--cor: {{ $c['cor'] }};">
            <span class="cartao-rotulo"><span class="cartao-ponto"></span>{{ $c['rotulo'] }}</span>
            <strong class="cartao-qtd">{{ $c['qtd'] }}</strong>
            <span class="cartao-dica">{{ $c['dica'] }}</span>
        </a>
    @endforeach
</div>
