@extends('layouts.app')

@section('title', 'Bloqueios')
@section('page-title', 'Bloqueio por Falta de Pagamento')

@section('content')
    @if(session('success'))
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">@foreach($errors->all() as $e){{ $e }}<br>@endforeach</div>
    @endif

    <div class="card" style="margin-bottom: 20px;">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-clock"></i> Verificação automática</h3>
            <form action="{{ route('bloqueios.verificar') }}" method="POST" onsubmit="return confirm('Conferir pagamentos e aplicar bloqueios/desbloqueios agora?')">
                @csrf
                <button type="submit" class="btn btn-primary"><i class="fas fa-sync-alt"></i> Verificar agora</button>
            </form>
        </div>
        <div class="card-body" style="padding: 16px 20px;">
            Status:
            @if($config->bloqueio_automatico)
                <span class="badge badge-success">Ligado</span> às <strong>00:00, 06:00, 12:00 e 18:00</strong>.
            @else
                <span class="badge badge-secondary">Desligado</span>
            @endif
            &nbsp;|&nbsp; Desbloqueio de confiança: <strong>{{ $diasConfianca }} dias</strong>, até <strong>{{ $limite }}x</strong> até pagar.
            &nbsp;|&nbsp; Perfil de bloqueio: <strong>{{ $config->plano_bloqueio ?: 'NÃO DEFINIDO' }}</strong>
            @if((auth()->user()->nivel ?? '') === 'Administrador')
                &nbsp;<a href="{{ route('configuracao.index') }}">Alterar em Configurações</a>
            @endif
            <br>Link de autoatendimento para o cliente: <a href="{{ route('desbloqueio.publico') }}" target="_blank">{{ route('desbloqueio.publico') }}</a>
            @if(!($config->desbloqueio_site ?? true))<span class="badge badge-secondary">desativado</span>@endif
            <br><small style="color:#64748b;">Antes de bloquear, o sistema confere no Asaas/banco se o boleto já foi pago.
            Pagamento em dinheiro: confirme na parcela do carnê e o cliente é desbloqueado na hora.</small>
        </div>
    </div>

    <div class="card" style="margin-bottom: 20px; padding: 0 20px;">
        <form method="GET" action="{{ route('bloqueios.index') }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin:12px 0;">
            <div style="flex:1 1 280px;">
                <label style="display:block;font-size:13px;">Buscar</label>
                <input type="text" name="busca" value="{{ $busca }}" class="form-control" maxlength="100" placeholder="Nome, CPF/CNPJ, telefone ou usuário PPPoE (filtra todas as listas abaixo)">
            </div>
            <div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Buscar</button>
                @if($busca !== '')<a href="{{ route('bloqueios.index') }}" class="btn btn-secondary">Limpar</a>@endif
            </div>
        </form>
    </div>

    {{-- Bloqueados --}}
    <div class="card" style="margin-bottom: 20px;">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-ban" style="color:#dc2626;"></i> Bloqueados ({{ $bloqueados->count() }})</h3>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr><th>Cliente</th><th>PPPoE</th><th>Bloqueado em</th><th>Em atraso</th><th>Confiança usada</th><th>Ações</th></tr>
                </thead>
                <tbody>
                    @forelse($bloqueados as $c)
                        <tr>
                            <td>{{ $c->nome }}<br><small>{{ $c->telefone }}</small></td>
                            <td>{{ $c->pppoe->usuario ?? '-' }}</td>
                            <td>{{ $c->bloqueado_em ? $c->bloqueado_em->timezone('America/Sao_Paulo')->format('d/m/Y H:i') : '-' }}</td>
                            <td>{{ $vencidas[$c->id]['qtd'] ?? 0 }} parcela(s)<br><strong>R$ {{ number_format($vencidas[$c->id]['total'] ?? 0, 2, ',', '.') }}</strong></td>
                            <td>
                                <span class="badge {{ $c->confianca_usos >= $limite ? 'badge-danger' : 'badge-warning' }}">{{ $c->confianca_usos }} / {{ $limite }}</span>
                            </td>
                            <td>
                                <div style="display:flex; gap:4px; flex-wrap:wrap; align-items:center;">
                                    @if($c->confianca_usos < $limite)
                                        <form action="{{ route('bloqueios.confianca', $c->id) }}" method="POST" onsubmit="return confirm('Liberar {{ $c->nome }} por {{ $diasConfianca }} dias (confiança {{ $c->confianca_usos + 1 }}/{{ $limite }})?')">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-handshake"></i> Confiança ({{ $diasConfianca }}d)</button>
                                        </form>
                                    @endif
                                    <form action="{{ route('bloqueios.desbloquear', $c->id) }}" method="POST" style="display:flex; gap:4px;" onsubmit="return confirm('Desbloquear {{ $c->nome }} manualmente (não conta no limite)?')">
                                        @csrf
                                        <input type="number" name="dias" value="{{ $diasConfianca }}" min="1" max="60" class="form-control" style="width:70px; padding:2px 6px;" title="Dias liberado">
                                        <button type="submit" class="btn btn-sm btn-warning"><i class="fas fa-unlock"></i> Desbloquear</button>
                                    </form>
                                    <a href="{{ route('carnes.index') }}" class="btn btn-sm btn-primary" title="Confirmar pagamento em dinheiro nos carnês"><i class="fas fa-money-bill"></i></a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center">Nenhum cliente bloqueado.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Em confiança --}}
    <div class="card" style="margin-bottom: 20px;">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-handshake" style="color:#16a34a;"></i> Liberados em confiança ({{ $emConfianca->count() }})</h3>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Cliente</th><th>Liberado até</th><th>Em atraso</th><th>Confiança usada</th></tr></thead>
                <tbody>
                    @forelse($emConfianca as $c)
                        <tr>
                            <td>{{ $c->nome }}</td>
                            <td>{{ $c->confianca_ate->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</td>
                            <td>{{ $vencidas[$c->id]['qtd'] ?? 0 }} — R$ {{ number_format($vencidas[$c->id]['total'] ?? 0, 2, ',', '.') }}</td>
                            <td>{{ $c->confianca_usos }} / {{ $limite }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center">Nenhum cliente em confiança.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Próximos --}}
    <div class="card" style="margin-bottom: 20px;">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-exclamation-triangle" style="color:#d97706;"></i> Serão bloqueados na próxima verificação ({{ $aBloquear->count() }})</h3>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Cliente</th><th>Prazo de bloqueio</th><th>Em atraso</th></tr></thead>
                <tbody>
                    @forelse($aBloquear as $c)
                        <tr>
                            <td>{{ $c->nome }}</td>
                            <td>{{ $c->diasParaBloqueio() }} dia(s)</td>
                            <td>{{ $vencidas[$c->id]['qtd'] ?? 0 }} — R$ {{ number_format($vencidas[$c->id]['total'] ?? 0, 2, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center">Ninguém.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Histórico --}}
    <div class="card">
        <div class="card-header"><h3 class="card-title"><i class="fas fa-history"></i> Últimas ações ({{ $historico->total() }})</h3></div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Data</th><th>Cliente</th><th>Ação</th><th>Detalhe</th><th>Por</th></tr></thead>
                <tbody>
                    @forelse($historico as $h)
                        <tr>
                            <td>{{ $h->created_at->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</td>
                            <td>{{ $h->cliente->nome ?? '-' }}</td>
                            <td>{{ \App\Models\BloqueioHistorico::ACOES[$h->acao] ?? $h->acao }}</td>
                            <td>{{ $h->detalhe }}</td>
                            <td>{{ $h->usuario_nome }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center">Sem histórico.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('partials.paginacao', ['p' => $historico])
    </div>
@endsection
