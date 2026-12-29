@extends('layouts.app')

@section('title', 'Mensalidades em dinheiro')
@section('page-title', 'Mensalidades em dinheiro')

@section('content')
    @if(session('success'))
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    @php
        $R = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
        $mesNome = \Carbon\Carbon::createFromFormat('Ymd', $competencia . '01')->locale('pt_BR')->translatedFormat('F/Y');
        $notaTxt = ['aguardando' => ['Nota na fila', '#f59e0b'], 'processando' => ['Emitindo nota', '#f59e0b'], 'emitida' => ['Nota emitida', '#16a34a'],
                    'erro' => ['Nota com erro', '#dc3545'], 'pausada' => ['Nota pausada', '#64748b']];
        $hoje = today()->format('Y-m-d');
    @endphp

    <div class="card" style="margin-bottom:20px;">
        <div class="card-header" style="display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:center;">
            <form method="GET" action="{{ route('dinheiro.index') }}" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <label>Mês:</label>
                <input type="month" name="competencia" value="{{ $mesInput }}" class="form-control" style="width:auto;">
                <button class="btn btn-secondary" type="submit"><i class="fas fa-search"></i> Ver</button>
            </form>
            @if($resumo['sem'])
                <form method="POST" action="{{ route('dinheiro.gerarTodas') }}" onsubmit="return confirm('Criar a mensalidade de {{ $mesNome }} para os clientes em dinheiro que ainda não têm?')">
                    @csrf
                    <input type="hidden" name="competencia" value="{{ $competencia }}">
                    <button class="btn btn-success" type="submit"><i class="fas fa-plus"></i> Criar as que faltam ({{ $resumo['sem'] }})</button>
                </form>
            @endif
        </div>
        <div class="card-body" style="padding:14px 20px;">
            <small style="color:#64748b;">
                Entram aqui os clientes com <strong>Forma de pagamento = Dinheiro</strong>. Todo mês o sistema cria a mensalidade sozinho (só aqui, sem banco).
                Quando o cliente pagar, clique em <strong>Recebi em dinheiro</strong>{!! \App\Support\Ajustes::emiteNota() ? ': a <strong>nota fiscal</strong> vai para a emissão automática e,' : ' e,' !!}
                se ele estiver bloqueado, é desbloqueado na hora.
                Bloquear quem paga em dinheiro e atrasa:
                @if($bloquear)
                    <span class="badge" style="background:#dc3545;color:#fff;padding:2px 8px;border-radius:4px;">Sim</span>
                @else
                    <span class="badge" style="background:#64748b;color:#fff;padding:2px 8px;border-radius:4px;">Não</span>
                @endif
                @if((auth()->user()->nivel ?? '') === 'Administrador')(muda em <a href="{{ route('configuracao.index') }}">Configurações</a>)@endif
            </small>
        </div>
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
        @foreach([
            ['Clientes em dinheiro', $resumo['clientes'], '#2563eb'],
            ['Aguardando pagamento', $resumo['aguardando'], '#f59e0b'],
            ['Recebidas', $resumo['pagas'], '#16a34a'],
            ['Recebido', $R($resumo['recebido']), '#16a34a'],
            ['Previsto no mês', $R($resumo['previsto']), '#64748b'],
        ] as [$t, $v, $cor])
            <div class="card" style="flex:1 1 150px;padding:14px 18px;border-left:4px solid {{ $cor }};">
                <div style="font-size:13px;color:#64748b;">{{ $t }}</div>
                <div style="font-size:22px;font-weight:bold;">{{ $v }}</div>
            </div>
        @endforeach
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title">Mensalidades de {{ $mesNome }}</h3></div>
        <div style="padding:0 20px;">
            @include('partials.lista_busca', ['acao' => route('dinheiro.index'), 'busca' => $busca, 'situacao' => $situacao, 'p' => $linhas, 'total' => $total, 'nome' => 'cliente(s)',
                'manter' => ['competencia' => $mesInput],
                'situacoes' => ['' => 'Todos', 'aguardando' => 'Aguardando pagamento', 'paga' => 'Recebida', 'sem' => 'Sem mensalidade criada']])
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Cliente</th><th>Vencimento</th><th>Valor</th><th>Situação</th><th>Ações</th></tr></thead>
                <tbody>
                @forelse($linhas as $l)
                    @php $c = $l['cliente']; $p = $l['parcela']; @endphp
                    <tr>
                        <td>
                            <a href="{{ route('clientes.edit', $c->id) }}">{{ $c->nome }}</a>
                            @if($c->bloqueado)<span class="badge" style="background:#dc3545;color:#fff;padding:2px 6px;border-radius:4px;font-size:11px;">Bloqueado</span>@endif
                        </td>
                        <td>{{ $p ? \Carbon\Carbon::parse($p->vencimento)->format('d/m/Y') : ($c->vencimento ? 'Dia ' . (int) $c->vencimento : '-') }}</td>
                        <td>{{ $p ? $R($p->valor) : ($l['valor'] > 0 ? $R($l['valor']) : '-') }}</td>
                        <td>
                            @if(!$p)
                                @if($l['impedimento'])
                                    <span style="color:#dc3545;">Não dá para criar: {{ $l['impedimento'] }}</span>
                                @else
                                    <span style="color:#64748b;">Ainda não criada</span>
                                @endif
                            @elseif($p->status === 'RECEIVED')
                                <span class="badge" style="background:#16a34a;color:#fff;padding:3px 8px;border-radius:4px;">Recebida</span>
                                {{ $R($p->valor_pago ?: $p->valor) }}
                                <br><small style="color:#64748b;">em {{ $p->data_pagamento ? \Carbon\Carbon::parse($p->data_pagamento)->format('d/m/Y H:i') : '-' }}{{ $p->confirmado_por_nome ? ', por ' . $p->confirmado_por_nome : '' }}</small>
                                @if($l['nota'])
                                    @php [$nt, $nc] = $notaTxt[$l['nota']] ?? [$l['nota'], '#64748b']; @endphp
                                    <br><span class="badge" style="background:{{ $nc }};color:#fff;padding:2px 7px;border-radius:4px;font-size:11px;">{{ $nt }}</span>
                                @endif
                            @else
                                @php $vencida = substr((string) $p->vencimento, 0, 10) < $hoje; @endphp
                                <span class="badge" style="background:{{ $vencida ? '#dc3545' : '#f59e0b' }};color:#fff;padding:3px 8px;border-radius:4px;">{{ $vencida ? 'Vencida' : 'Aguardando' }}</span>
                            @endif
                        </td>
                        <td style="white-space:nowrap;">
                            @if(!$p)
                                <form method="POST" action="{{ route('dinheiro.gerar', $c->id) }}" style="display:inline;">
                                    @csrf
                                    <input type="hidden" name="competencia" value="{{ $competencia }}">
                                    <button class="btn btn-sm btn-success" type="submit" @disabled($l['impedimento'])><i class="fas fa-plus"></i> Criar</button>
                                </form>
                            @elseif($p->status !== 'RECEIVED')
                                <form method="POST" action="{{ route('dinheiro.receber', $p->id) }}" style="display:inline-flex;gap:4px;align-items:center;"
                                      onsubmit="return confirm('Confirmar que {{ addslashes($c->nome) }} pagou em dinheiro?{{ \App\Support\Ajustes::emiteNota() ? ' A nota fiscal será emitida.' : '' }}')">
                                    @csrf
                                    <input type="text" name="valor" inputmode="decimal" class="form-control" style="width:90px;padding:6px 8px;" placeholder="{{ number_format($p->valor, 2, ',', '') }}" title="Valor recebido (vazio = valor da mensalidade)">
                                    <button class="btn btn-sm btn-warning" type="submit"><i class="fas fa-hand-holding-usd"></i> Recebi em dinheiro</button>
                                </form>
                                <form method="POST" action="{{ route('dinheiro.excluir', $p->id) }}" style="display:inline;"
                                      onsubmit="return confirm('Excluir a mensalidade de {{ $mesNome }} de {{ addslashes($c->nome) }}? (ex.: não vai cobrar este mês)')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-secondary" type="submit" title="Excluir esta mensalidade"><i class="fas fa-trash"></i></button>
                                </form>
                            @else
                                <span style="color:#16a34a;"><i class="fas fa-check"></i></span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" style="text-align:center;color:#64748b;padding:20px;">
                        Nenhum cliente com forma de pagamento "Dinheiro"{{ $busca ? ' nessa busca' : '' }}. A forma de pagamento fica no cadastro do cliente.
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div style="padding:0 20px 10px;">@include('partials.paginacao', ['p' => $linhas])</div>
    </div>
@endsection
