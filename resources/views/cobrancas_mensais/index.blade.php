@extends('layouts.app')

@section('title', 'Cobrança Online')
@section('page-title', 'Cobrança Online (mensalidade do dia 1º)')

@section('content')
    @if(session('success'))
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
    @endif

    @php
        $nomesBanco = ['asaas' => 'Asaas'] + \App\Models\BancoBoleto::BANCOS;
        $statusTxt = [
            'PENDING' => ['Em aberto', '#f59e0b'], 'OVERDUE' => ['Vencida', '#dc3545'],
            'RECEIVED' => ['Paga', '#16a34a'], 'ERROR' => ['Erro', '#dc3545'],
        ];
        $mesNome = \Carbon\Carbon::createFromFormat('Ymd', $competencia . '01')->locale('pt_BR')->translatedFormat('F/Y');
        $ehAdmin = (auth()->user()->nivel ?? '') === 'Administrador';
    @endphp

    <div class="card" style="margin-bottom:20px;">
        <div class="card-header" style="display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:center;">
            <form method="GET" action="{{ route('cobrancas.index') }}" style="display:flex;gap:8px;align-items:center;">
                <label>Mês:</label>
                <input type="month" name="competencia" value="{{ $mesInput }}" class="form-control" style="width:auto;">
                <button class="btn btn-secondary" type="submit"><i class="fas fa-search"></i> Ver</button>
            </form>
            <form method="POST" action="{{ route('cobrancas.gerarTodas') }}"
                  onsubmit="return confirm('Gerar a cobrança de {{ $mesNome }} para TODOS os clientes Online que ainda não têm?')">
                @csrf
                <input type="hidden" name="competencia" value="{{ $competencia }}">
                <button class="btn btn-success" type="submit"><i class="fas fa-bolt"></i> Gerar as que faltam ({{ $mesNome }})</button>
            </form>
        </div>
        <div class="card-body" style="padding:16px 20px;">
            Geração automática todo <strong>dia 1º às 05:40</strong>:
            @if($automatica)
                <span class="badge" style="background:#16a34a;color:#fff;padding:3px 8px;border-radius:4px;">Ligada</span>
            @else
                <span class="badge" style="background:#64748b;color:#fff;padding:3px 8px;border-radius:4px;">Desligada</span>
            @endif
            @if($ehAdmin)
                <form method="POST" action="{{ route('cobrancas.automatica') }}" style="display:inline;margin-left:8px;"
                      onsubmit="return confirm('{{ $automatica ? 'Desligar' : 'Ligar' }} a geração automática no dia 1º?')">
                    @csrf
                    <input type="hidden" name="ligar" value="{{ $automatica ? 0 : 1 }}">
                    <button class="btn btn-sm {{ $automatica ? 'btn-secondary' : 'btn-primary' }}" type="submit">{{ $automatica ? 'Desligar' : 'Ligar' }}</button>
                </form>
            @endif
            <br><small style="color:#64748b;">
                Entram aqui os clientes com <strong>Forma de pagamento = Online</strong>. A cobrança sai pelo banco escolhido no cadastro do cliente
                (Sicoob/Itaú/Bradesco) ou, se nenhum banco estiver escolhido, pelo <strong>Asaas</strong>, onde o cliente paga por PIX, boleto ou cartão.
                Ela aparece na <a href="{{ route('segunda_via.index') }}" target="_blank">segunda via</a>, e a baixa é automática quando o cliente paga online.
                Se ele pagar <strong>em mãos</strong>, use o botão <strong>Recebi em dinheiro</strong>: o cliente é desbloqueado na hora.
            </small>
        </div>
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
        @foreach([
            ['Clientes Online', $resumo['clientes'], '#2563eb'],
            ['Cobranças geradas', $resumo['geradas'], '#7c3aed'],
            ['Pagas', $resumo['pagas'], '#16a34a'],
            ['Recebido', 'R$ ' . number_format($resumo['recebido'], 2, ',', '.'), '#16a34a'],
            ['Previsto no mês', 'R$ ' . number_format($resumo['previsto'], 2, ',', '.'), '#64748b'],
        ] as [$t, $v, $cor])
            <div class="card" style="flex:1 1 160px;padding:14px 18px;border-left:4px solid {{ $cor }};">
                <div style="font-size:13px;color:#64748b;">{{ $t }}</div>
                <div style="font-size:22px;font-weight:bold;">{{ $v }}</div>
            </div>
        @endforeach
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title">Clientes Online - {{ $mesNome }}</h3></div>
        <div style="padding:0 20px;">
            @include('partials.lista_busca', ['acao' => route('cobrancas.index'), 'busca' => $busca, 'situacao' => $situacao, 'p' => $linhas, 'total' => $total, 'nome' => 'cliente(s)',
                'manter' => ['competencia' => $mesInput],
                'situacoes' => ['' => 'Todos', 'sem' => 'Sem cobrança gerada', 'gerada' => 'Gerada, não paga', 'paga' => 'Paga']])
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Cliente</th><th>Venc.</th><th>Valor</th><th>Por onde</th><th>Cobrança do mês</th><th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($linhas as $l)
                    @php $c = $l['cliente']; $cob = $l['cobranca']; $ehBanco = $cob instanceof \App\Models\BancoBoleto; @endphp
                    <tr>
                        <td>
                            <a href="{{ route('clientes.edit', $c->id) }}">{{ $c->nome }}</a>
                            @if($c->bloqueado)<span class="badge" style="background:#dc3545;color:#fff;padding:2px 6px;border-radius:4px;font-size:11px;">Bloqueado</span>@endif
                        </td>
                        <td>{{ $c->vencimento ? 'Dia ' . (int) $c->vencimento : '-' }}</td>
                        <td>{{ $l['valor'] > 0 ? 'R$ ' . number_format($l['valor'], 2, ',', '.') : '-' }}</td>
                        <td>{{ $nomesBanco[$l['meio']] ?? $l['meio'] }}</td>
                        <td>
                            @if($cob)
                                @php [$txt, $cor] = $statusTxt[$cob->status] ?? [$cob->status, '#64748b']; @endphp
                                <span class="badge" style="background:{{ $cor }};color:#fff;padding:3px 8px;border-radius:4px;">{{ $txt }}</span>
                                vence {{ \Carbon\Carbon::parse($cob->vencimento)->format('d/m/Y') }}
                                @if($cob->status === 'RECEIVED')
                                    <br><small style="color:#64748b;">pago em {{ $cob->data_pagamento ? \Carbon\Carbon::parse($cob->data_pagamento)->format('d/m/Y') : '-' }}
                                    @if($cob->forma_confirmacao ?? null) ({{ $cob->forma_confirmacao }}{{ $cob->confirmado_por_nome ? ', por ' . $cob->confirmado_por_nome : '' }})@endif</small>
                                @elseif($cob->status === 'ERROR')
                                    <br><small style="color:#dc3545;">{{ \Illuminate\Support\Str::limit($cob->erro, 150) }}</small>
                                @endif
                            @elseif($l['pendencias'])
                                <span style="color:#dc3545;">Não gerada: {{ implode(', ', $l['pendencias']) }}</span>
                            @else
                                <span style="color:#64748b;">Ainda não gerada</span>
                            @endif
                        </td>
                        <td style="white-space:nowrap;">
                            @if(!$cob || $cob->status === 'ERROR')
                                <form method="POST" action="{{ route('cobrancas.gerar', $c->id) }}" style="display:inline;"
                                      onsubmit="return confirm('Gerar a cobrança de {{ $mesNome }} para {{ addslashes($c->nome) }}?')">
                                    @csrf
                                    <input type="hidden" name="competencia" value="{{ $competencia }}">
                                    <button class="btn btn-sm btn-success" type="submit" @disabled($l['pendencias'])><i class="fas fa-bolt"></i> Gerar</button>
                                </form>
                            @else
                                @if(in_array($cob->status, ['PENDING', 'OVERDUE']))
                                    <form method="POST" action="{{ $ehBanco ? route('boletos.confirmar', $cob->id) : route('carnes.confirmar', $cob->id) }}" style="display:inline;"
                                          onsubmit="return confirm('Confirmar que {{ addslashes($c->nome) }} pagou R$ {{ number_format($cob->valor, 2, ',', '.') }} em mãos?')">
                                        @csrf
                                        <button class="btn btn-sm btn-warning" type="submit"><i class="fas fa-hand-holding-usd"></i> Recebi em dinheiro</button>
                                    </form>
                                @endif
                                @if($ehBanco)
                                    <a class="btn btn-sm btn-secondary" href="{{ route('boletos.show', $cob->id) }}" title="Detalhes"><i class="fas fa-eye"></i></a>
                                @else
                                    <a class="btn btn-sm btn-secondary" href="{{ route('carnes.atualizar', $cob->id) }}" title="Atualizar status no Asaas"><i class="fas fa-sync-alt"></i></a>
                                    @if($cob->invoice_url)
                                        <a class="btn btn-sm btn-secondary" href="{{ $cob->invoice_url }}" target="_blank" rel="noopener" title="Fatura do cliente"><i class="fas fa-external-link-alt"></i></a>
                                    @endif
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center">
                        Nenhum cliente com forma de pagamento <strong>Online</strong>. Edite o cliente em
                        <a href="{{ route('clientes.index') }}">Clientes</a> e escolha "Online".
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('partials.paginacao', ['p' => $linhas])
    </div>
@endsection
