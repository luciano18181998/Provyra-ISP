@extends('layouts.app')

@section('title', 'Notas Fiscais')
@section('page-title', 'Notas Fiscais (NFCom)')

@section('content')
    @if(session('success'))
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger" style="word-break: break-word;"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
    @endif

    @if($cfg->ambiente == 2)
        <div class="alert alert-warning"><i class="fas fa-flask"></i> Ambiente de <strong>HOMOLOGAÇÃO</strong>: notas de teste, sem valor fiscal.</div>
    @endif
    @if($p = $cfg->pendencias())
        <div class="alert alert-danger">
            Configuração incompleta: {{ implode(', ', $p) }}.
            @if((auth()->user()->nivel ?? '') === 'Administrador')<a href="{{ route('nfcom.config.index') }}">Configurar</a>@endif
        </div>
    @endif

    <div class="card" style="margin-bottom: 20px;">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-layer-group"></i> Emitir notas do mês (todos os clientes com plano)</h3>
            <a href="{{ route('notas.create') }}" class="btn btn-success"><i class="fas fa-plus-circle"></i> Nota avulsa</a>
            <a href="{{ route('notas.pagamentos') }}" class="btn btn-success"><i class="fas fa-hand-holding-usd"></i> Quem pagou</a>
            <a href="{{ route('notas.automaticas.index') }}" class="btn btn-info"><i class="fas fa-robot"></i> Notas automáticas (pagamentos)</a>
        </div>
        <div class="card-body" style="padding: 16px 20px;">
            <form action="{{ route('notas.lote') }}" method="POST" style="display:flex; gap:8px; align-items:flex-end; flex-wrap:wrap;"
                  onsubmit="return confirm('Emitir as notas do mês para todos os clientes com valor de plano? Quem já tem nota no mês é pulado.')">
                @csrf
                <div><label>Competência</label><input type="month" name="competencia" class="form-control" value="{{ substr($competencia, 0, 4) . '-' . substr($competencia, 4, 2) }}" required></div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-file-invoice"></i> Emitir notas do mês</button>
                <small style="color:#64748b;">Usa o valor do plano e o dia de vencimento de cada cliente.</small>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Notas da competência</h3>
            <form method="GET" style="display:flex; gap:6px;">
                <input type="month" name="competencia" class="form-control" value="{{ substr($competencia, 0, 4) . '-' . substr($competencia, 4, 2) }}">
                <select name="status" class="form-control">
                    <option value="">Todas</option>
                    @foreach(\App\Models\NotaFiscal::STATUS as $k => $s)
                        <option value="{{ $k }}" {{ request('status') === $k ? 'selected' : '' }}>{{ $s[1] }}</option>
                    @endforeach
                </select>
                @if($busca !== '')<input type="hidden" name="busca" value="{{ $busca }}">@endif
                <button class="btn btn-secondary" type="submit">Filtrar</button>
            </form>
        </div>
        <div style="padding:0 20px;">
            @include('partials.lista_busca', ['acao' => route('notas.index'), 'busca' => $busca, 'p' => $notas, 'total' => $total, 'nome' => 'nota(s) nesta competência',
                'dica' => 'Número da nota, chave, nome ou CPF do cliente',
                'manter' => array_filter(['competencia' => substr($competencia, 0, 4) . '-' . substr($competencia, 4, 2), 'status' => request('status')])])
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Nº</th><th>Cliente</th><th>Vencimento</th><th>Valor</th><th>Status</th><th>Ações</th></tr></thead>
                <tbody>
                    @forelse($notas as $n)
                        @php $st = \App\Models\NotaFiscal::STATUS[$n->status] ?? ['badge-dark', $n->status]; @endphp
                        <tr>
                            <td>{{ $n->numero }}</td>
                            <td>{{ $n->cliente->nome ?? '-' }}</td>
                            <td>{{ $n->vencimento->format('d/m/Y') }}</td>
                            <td>R$ {{ number_format($n->valor, 2, ',', '.') }}</td>
                            <td><span class="badge {{ $st[0] }}">{{ $st[1] }}</span>
                                @if(in_array($n->status, ['rejeitada', 'erro']))<br><small style="color:#b91c1c;">{{ \Illuminate\Support\Str::limit($n->motivo, 90) }}</small>@endif
                            </td>
                            <td>
                                <div style="display:flex; gap:4px;">
                                    <a href="{{ route('notas.show', $n->id) }}" class="btn btn-sm btn-primary" title="Detalhes"><i class="fas fa-eye"></i></a>
                                    @if(in_array($n->status, ['autorizada', 'cancelada']))
                                        <a href="{{ route('notas.danfe', $n->id) }}" target="_blank" class="btn btn-sm btn-success" title="DANFE-COM"><i class="fas fa-print"></i></a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center">Nenhuma nota nesta competência.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('partials.paginacao', ['p' => $notas])
    </div>
@endsection
