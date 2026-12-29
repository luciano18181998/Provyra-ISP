{{--
  Caixa de busca das listas.
  @include('partials.lista_busca', ['acao' => route(...), 'busca' => $busca, 'situacao' => $situacao,
           'situacoes' => ['' => 'Todos', ...], 'manter' => ['competencia' => ...], 'p' => $paginador, 'total' => $total, 'nome' => 'carnê(s)'])
--}}
<form method="GET" action="{{ $acao }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin:12px 0;">
    @foreach(($manter ?? []) as $k => $v)
        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
    @endforeach
    <div style="flex:1 1 280px;">
        <label style="display:block;font-size:13px;">Buscar</label>
        <input type="text" name="busca" value="{{ $busca }}" class="form-control" maxlength="100"
               placeholder="{{ $dica ?? 'Nome, CPF/CNPJ, telefone, e-mail ou usuário PPPoE' }}">
    </div>
    @if(!empty($situacoes))
        <div>
            <label style="display:block;font-size:13px;">Situação</label>
            <select name="situacao" class="form-control">
                @foreach($situacoes as $valor => $rotulo)
                    <option value="{{ $valor }}" @selected(($situacao ?? '') === (string) $valor)>{{ $rotulo }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div>
        <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Buscar</button>
        @if($busca !== '' || ($situacao ?? '') !== '')
            <a href="{{ $acao . (!empty($manter) ? '?' . http_build_query($manter) : '') }}" class="btn btn-secondary">Limpar</a>
        @endif
    </div>
</form>
<p style="font-size:13px;color:#666;margin:0 0 8px;">
    Mostrando {{ $p->total() }} de {{ $total }} {{ $nome }}.@if($p->total() > $p->perPage()) ({{ $p->perPage() }} por página)@endif
    @if($p->lastPage() > 1) Página {{ $p->currentPage() }} de {{ $p->lastPage() }}. @endif
</p>
