@extends('layouts.app')

@section('title', 'Quem pagou')
@section('page-title', 'Quem pagou (para a nota fiscal)')

@section('content')
    @if(session('success'))
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger" style="word-break: break-word;"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <style>
        .qp-res{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:16px}
        .qp-res a{display:block;background:#fff;border:1px solid #e2e8f0;border-left:4px solid var(--c);border-radius:10px;padding:12px 14px;color:#0f172a;text-decoration:none}
        .qp-res a.on{box-shadow:0 0 0 2px var(--c)}
        .qp-res small{display:block;color:#64748b;font-size:13px}
        .qp-res b{font-size:22px}
        .qp-tab{width:100%;border-collapse:collapse;font-size:14px}
        .qp-tab th{background:#f8fafc;text-align:left;padding:9px 10px;font-size:12px;color:#475569;text-transform:uppercase;letter-spacing:.3px;border-bottom:1px solid #e2e8f0}
        .qp-tab td{padding:10px;border-bottom:1px solid #f1f5f9;vertical-align:middle}
        .qp-tab tr.sem td{background:#fffbeb}
        .qp-tag{display:inline-block;font-size:12px;font-weight:600;padding:3px 9px;border-radius:99px;white-space:nowrap}
        .t-ok{background:#dcfce7;color:#166534}.t-fila{background:#e0f2fe;color:#075985}.t-sem{background:#fef3c7;color:#92400e}.t-err{background:#fee2e2;color:#991b1b}
        .qp-so-m{display:none}
        .qp-barra{position:sticky;bottom:0;background:#0f172a;color:#fff;padding:12px 16px;border-radius:10px;display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap;margin-top:12px;z-index:5}
        @media (max-width: 768px){
            .qp-tab thead{display:none}
            .qp-tab tr{display:grid;grid-template-columns:28px 1fr auto;gap:2px 10px;padding:10px 6px;border-bottom:1px solid #e2e8f0}
            .qp-tab td{border:0;padding:0}
            .qp-tab td.ck{grid-row:span 3;align-self:center}
            .qp-tab td.cli{grid-column:2}.qp-tab td.val{grid-column:3;text-align:right;font-weight:700}
            .qp-tab td.det{grid-column:2 / span 2;font-size:13px;color:#475569}
            .qp-tab td.nf{grid-column:2 / span 2}
            .qp-tab td.hide-m{display:none}
            .qp-so-m{display:inline !important}
        }
    </style>

    @php
        $q = fn ($extra) => route('notas.pagamentos', array_merge(['mes' => $mes, 'situacao' => $situacao, 'busca' => $busca ?: null], $extra));
        $mesTxt = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $mes . '-01')->locale('pt_BR')->translatedFormat('F \d\e Y');
    @endphp

    <div class="card" style="margin-bottom:16px;">
        <div class="card-body" style="padding:14px 18px;">
            <form method="GET" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;">
                <div>
                    <label style="font-size:13px;color:#64748b;display:block;">Mês do pagamento</label>
                    <input type="month" name="mes" value="{{ $mes }}" class="form-control" style="min-width:170px;">
                </div>
                <div style="flex:1;min-width:200px;">
                    <label style="font-size:13px;color:#64748b;display:block;">Cliente</label>
                    <input type="text" name="busca" value="{{ $busca }}" class="form-control" placeholder="Nome ou CPF">
                </div>
                <input type="hidden" name="situacao" value="{{ $situacao }}">
                <button class="btn btn-primary" type="submit"><i class="fas fa-search"></i> Ver</button>
                <a href="{{ route('notas.automaticas.index') }}" class="btn btn-secondary"><i class="fas fa-robot"></i> Fila de notas</a>
            </form>
            <div style="margin-top:10px;font-size:13px;color:#475569;">
                Emissão automática:
                @if($ligada)<span class="qp-tag t-ok">Ligada</span>@else<span class="qp-tag t-sem">Desligada</span>@endif
                · Ambiente:
                @if($ambiente === 1)<span class="qp-tag t-ok">Produção</span>@else<span class="qp-tag t-sem">Homologação (teste, sem valor fiscal)</span>@endif
                @if($pendencias)<br><span style="color:#b91c1c;">Configuração da nota incompleta. Falta: {{ implode(', ', $pendencias) }}.</span>@endif
            </div>
        </div>
    </div>

    <div class="qp-res">
        <a href="{{ $q(['situacao' => 'todas']) }}" class="{{ $situacao === 'todas' ? 'on' : '' }}" style="--c:#3b82f6"><small>Pagaram em {{ $mesTxt }}</small><b>{{ $resumo['pagamentos'] }}</b> <small>R$ {{ number_format($resumo['total'], 2, ',', '.') }}</small></a>
        <a href="{{ $q(['situacao' => 'com_nota']) }}" class="{{ $situacao === 'com_nota' ? 'on' : '' }}" style="--c:#22c55e"><small>Já têm nota</small><b>{{ $resumo['com_nota'] }}</b></a>
        <a href="{{ $q(['situacao' => 'na_fila']) }}" class="{{ $situacao === 'na_fila' ? 'on' : '' }}" style="--c:#0ea5e9"><small>Na fila da nota</small><b>{{ $resumo['na_fila'] }}</b></a>
        <a href="{{ $q(['situacao' => 'sem_nota']) }}" class="{{ $situacao === 'sem_nota' ? 'on' : '' }}" style="--c:#f59e0b"><small>Sem nota</small><b>{{ $resumo['sem_nota'] }}</b></a>
    </div>

    <form method="POST" action="{{ route('notas.pagamentos.fila') }}" id="form-fila"
          onsubmit="return confirm('Mandar os pagamentos marcados para a emissão da nota fiscal?{{ $ambiente === 1 ? '' : '\n\nO ambiente está em HOMOLOGAÇÃO: as notas saem como teste, sem valor fiscal.' }}')">
        @csrf
        <div class="card">
            <div class="card-body" style="padding:0;overflow-x:auto;">
                <table class="qp-tab">
                    <thead>
                        <tr>
                            <th style="width:34px;"><input type="checkbox" id="todos" title="Marcar todos sem nota"></th>
                            <th>Cliente</th>
                            <th>Pago em</th>
                            <th>Referente a</th>
                            <th>Forma</th>
                            <th style="text-align:right;">Valor</th>
                            <th>Nota fiscal</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse($linhas as $l)
                        @php $livre = !$l['tem_nota'] && !$l['item']; @endphp
                        <tr class="{{ $livre ? 'sem' : '' }}">
                            <td class="ck">@if($livre)<input type="checkbox" name="itens[]" value="{{ $l['chave'] }}" class="ck-item">@endif</td>
                            <td class="cli">
                                @if($l['cliente'])<a href="{{ route('clientes.edit', $l['cliente']->id) }}" style="font-weight:600;color:#0f172a;">{{ $l['cliente']->nome }}</a>@else <em>cliente removido</em> @endif
                            </td>
                            <td class="det">
                                {{ $l['pago_em']->format('d/m/Y') }}
                                <span class="qp-so-m"> · ref. {{ $l['competencia'] }} · {{ $l['forma'] }}</span>
                            </td>
                            <td class="hide-m">{{ $l['competencia'] }} <small style="color:#94a3b8;">(parc. {{ $l['parcela'] }})</small></td>
                            <td class="hide-m">{{ $l['forma'] }}</td>
                            <td class="val" style="text-align:right;white-space:nowrap;">R$ {{ number_format($l['valor'], 2, ',', '.') }}</td>
                            <td class="nf">
                                @if($l['nota'])
                                    <a href="{{ route('notas.show', $l['nota']->id) }}" class="qp-tag {{ $l['nota']->status === 'autorizada' ? 't-ok' : 't-err' }}">
                                        Nota nº {{ $l['nota']->numero }} · {{ $l['nota']->status }}{{ (int) $l['nota']->ambiente === 2 ? ' (teste)' : '' }}
                                    </a>
                                @elseif($l['item'])
                                    @php [$cls, $txt] = \App\Models\NotaAutomatica::STATUS[$l['item']->status] ?? ['', $l['item']->status]; @endphp
                                    <span class="qp-tag {{ str_contains($l['item']->status, 'erro') ? 't-err' : 't-fila' }}" title="{{ $l['item']->ultimo_erro }}">{{ $txt }}</span>
                                @else
                                    <span class="qp-tag t-sem">Sem nota</span>
                                    @if($l['importado'])<small style="color:#92400e;display:block;margin-top:2px;">Importada do sistema antigo (confira se já não tem nota lá)</small>@endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" style="text-align:center;padding:30px;color:#64748b;">Nenhum pagamento encontrado em {{ $mesTxt }}.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($linhas->contains(fn ($l) => !$l['tem_nota'] && !$l['item']))
            <div class="qp-barra">
                <span><b id="qtd">0</b> marcado(s) · <span id="soma">R$ 0,00</span></span>
                <button type="submit" class="btn btn-success" id="btn-fila" disabled><i class="fas fa-file-invoice"></i> Emitir nota dos marcados</button>
            </div>
        @endif
    </form>

    <script>
        (function () {
            var itens = [].slice.call(document.querySelectorAll('.ck-item')), todos = document.getElementById('todos');
            var valores = @json($linhas->mapWithKeys(fn ($l) => [$l['chave'] => $l['valor']]));
            function atualizar() {
                var marcados = itens.filter(function (c) { return c.checked; }), soma = 0;
                marcados.forEach(function (c) { soma += valores[c.value] || 0; });
                var q = document.getElementById('qtd'); if (!q) return;
                q.textContent = marcados.length;
                document.getElementById('soma').textContent = soma.toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'});
                document.getElementById('btn-fila').disabled = !marcados.length;
            }
            itens.forEach(function (c) { c.addEventListener('change', atualizar); });
            if (todos) todos.addEventListener('change', function () { itens.forEach(function (c) { c.checked = todos.checked; }); atualizar(); });
        })();
    </script>
@endsection
