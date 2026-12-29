@extends('layouts.app')

@section('title', 'Carnês')
@section('page-title', 'Carnês')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Resumo de Carnês</h3>
            <a href="{{ route('carnes.create') }}" class="btn btn-success">
                <i class="fas fa-plus-circle"></i> Novo Carnê
            </a>
        </div>

        {{-- Mensagens flash --}}
        @if(session('success'))
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> {{ session('error') }}
            </div>
        @endif

        <div style="padding:0 20px;">
            @include('partials.cartoes_situacao', ['acao' => route('carnes.index'), 'cartoes' => $cartoes, 'situacao' => $situacao, 'busca' => $busca])
            @include('partials.lista_busca', ['acao' => route('carnes.index'), 'busca' => $busca, 'situacao' => $situacao, 'p' => $carnes, 'total' => $total, 'nome' => 'carnê(s)',
                'situacoes' => ['' => 'Todos', 'em_dia' => 'Em dia (nada vencido)', 'vencidas' => 'Em atraso (parcela vencida)', 'quitado' => 'Quitados (tudo pago)', 'aberto' => 'Com parcela em aberto']])
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Cliente</th>
                        <th>Parcelas</th>
                        <th>Pagas</th>
                        <th>Pendentes</th>
                        <th>Vencidas</th>
                        <th>Valor Parcela</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($carnes as $carne)
                        @php
                            $parcelas = $carne->parcelasDoCarne;
                            $pagas = $parcelas->whereIn('status', ['RECEIVED', 'RECEIVED_IN_CASH', 'CONFIRMED'])->count();
                            $pendentes = $parcelas->where('status', 'PENDING')->count();
                            $vencidas = $parcelas->where('status', 'OVERDUE')->count();
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('carnes.show', $carne->id) }}" class="link-primary">
                                    {{ $carne->cliente->nome ?? '-' }}
                                </a>
                            </td>
                            <td>{{ $parcelas->count() }}</td>
                            <td><span class="badge badge-success">{{ $pagas }}</span></td>
                            <td><span class="badge badge-warning">{{ $pendentes }}</span></td>
                            <td><span class="badge badge-danger">{{ $vencidas }}</span></td>
                            <td>R$ {{ number_format($carne->valor, 2, ',', '.') }}</td>
                            <td>
                                <div class="btn-group" style="display: flex; gap: 4px; flex-wrap: wrap;">
                                    <a href="{{ route('carnes.show', $carne->id) }}" class="btn btn-sm btn-primary" title="Ver carnê">
                                        <i class="fas fa-eye"></i>
                                    </a>

                                    @if($carne->asaas_installment_id)
                                        <a href="{{ route('carnes.baixar', $carne->id) }}" target="_blank" class="btn btn-sm btn-success" title="Baixar PDF">
                                            <i class="fas fa-file-pdf"></i>
                                        </a>
                                    @endif

                                    @if(\App\Support\Permissao::financeiro())
                                    <form action="{{ route('carnes.destroy', $carne->id) }}" method="POST" style="display:inline;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger" title="Excluir" onclick="return confirm('Excluir o carnê inteiro?')">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center">Nenhum carnê encontrado.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacao', ['p' => $carnes])
    </div>
@endsection