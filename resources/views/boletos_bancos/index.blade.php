@extends('layouts.app')

@section('title', 'Boletos Bancários')
@section('page-title', 'Boletos Bancários (Sicoob / Itaú / Bradesco)')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Carnês nos bancos</h3>
            <a href="{{ route('boletos.create') }}" class="btn btn-success">
                <i class="fas fa-plus-circle"></i> Novo Carnê
            </a>
        </div>

        @if(session('success'))
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
        @endif

        <div style="padding:0 20px;">
            @include('partials.cartoes_situacao', ['acao' => route('boletos.index'), 'cartoes' => $cartoes, 'situacao' => $situacao, 'busca' => $busca, 'manter' => ['banco' => $banco]])
            @include('partials.lista_busca', ['acao' => route('boletos.index'), 'busca' => $busca, 'situacao' => $situacao, 'p' => $carnes, 'total' => $total, 'nome' => 'carnê(s)',
                'manter' => array_filter(['banco' => $banco]),
                'situacoes' => ['' => 'Todos', 'em_dia' => 'Em dia (nada vencido)', 'vencidas' => 'Em atraso (parcela vencida)', 'quitado' => 'Quitados (tudo pago)', 'aberto' => 'Com parcela em aberto']])
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Cliente</th>
                        <th>Banco</th>
                        <th>Parcelas</th>
                        <th>Pagas</th>
                        <th>Pendentes</th>
                        <th>Vencidas</th>
                        <th>Erro</th>
                        <th>Valor Parcela</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($carnes as $uuid => $parcelas)
                        @php $p = $parcelas->sortBy('parcela')->first(); @endphp
                        <tr>
                            <td><a href="{{ route('boletos.show', $p->id) }}" class="link-primary">{{ $p->cliente->nome ?? '-' }}</a></td>
                            <td>{{ $p->nome_banco }}</td>
                            <td>{{ $parcelas->count() }}</td>
                            <td><span class="badge badge-success">{{ $parcelas->whereIn('status', ['RECEIVED', 'RECEIVED_IN_CASH', 'CONFIRMED'])->count() }}</span></td>
                            <td><span class="badge badge-warning">{{ $parcelas->filter(fn($x) => $x->status_exibicao === 'PENDING')->count() }}</span></td>
                            <td><span class="badge badge-danger">{{ $parcelas->filter(fn($x) => $x->status_exibicao === 'OVERDUE')->count() }}</span></td>
                            <td><span class="badge badge-dark">{{ $parcelas->where('status', 'ERROR')->count() }}</span></td>
                            <td>R$ {{ number_format($p->valor, 2, ',', '.') }}</td>
                            <td>
                                <div class="btn-group" style="display: flex; gap: 4px; flex-wrap: wrap;">
                                    <a href="{{ route('boletos.show', $p->id) }}" class="btn btn-sm btn-primary" title="Ver carnê"><i class="fas fa-eye"></i></a>
                                    @if($parcelas->whereNotNull('linha_digitavel')->isNotEmpty())
                                        <a href="{{ route('boletos.carne', $p->id) }}" target="_blank" class="btn btn-sm btn-success" title="Imprimir carnê (3 por folha)"><i class="fas fa-print"></i></a>
                                    @endif
                                    <form action="{{ route('boletos.destroy', $p->id) }}" method="POST" style="display:inline;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger" title="Excluir" onclick="return confirm('Excluir o carnê e baixar os boletos pendentes no banco?')"><i class="fas fa-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center">Nenhum carnê encontrado.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacao', ['p' => $carnes])
    </div>
@endsection
