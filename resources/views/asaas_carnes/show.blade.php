@extends('layouts.app')

@section('title', 'Detalhes do Carnê')
@section('page-title', 'Detalhes do Carnê')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Carnê #{{ $carne->id }}</h3>
            <a href="{{ route('carnes.index') }}" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Voltar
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

        {{-- Dados do Cliente --}}
        <div class="card" style="margin-bottom: 20px; border: 1px solid #e2e8f0;">
            <div class="card-header" style="background: #f8fafc; font-weight: 600; padding: 12px 20px; border-bottom: 1px solid #e2e8f0;">
                <i class="fas fa-user"></i> Cliente
            </div>
            <div class="card-body" style="padding: 20px; display: grid; grid-template-columns: 1fr 1fr; gap: 10px 30px;">
                <p><strong>Nome:</strong> {{ $carne->cliente->nome ?? '-' }}</p>
                <p><strong>CPF:</strong> {{ $carne->cliente->cpf ?? '-' }}</p>
                <p><strong>E-mail:</strong> {{ $carne->cliente->email ?? '-' }}</p>
                <p><strong>Telefone:</strong> {{ $carne->cliente->telefone ?? '-' }}</p>
            </div>
        </div>

        {{-- Dados do Carnê --}}
        <div class="card" style="margin-bottom: 20px; border: 1px solid #e2e8f0;">
            <div class="card-header" style="background: #f8fafc; font-weight: 600; padding: 12px 20px; border-bottom: 1px solid #e2e8f0;">
                <i class="fas fa-file-invoice"></i> Carnê
            </div>
            <div class="card-body" style="padding: 20px; display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px 30px;">
                <p><strong>Total de Parcelas:</strong> {{ $carne->quantidade_parcelas }}</p>
                <p><strong>Valor da Parcela:</strong> R$ {{ number_format($carne->valor, 2, ',', '.') }}</p>
                <p>
                    <strong>ID Parcelamento Asaas:</strong> 
                    {{ $carne->asaas_installment_id ?? '-' }}
                </p>
            </div>
            @if($carne->asaas_installment_id)
                <div style="padding: 0 20px 20px;">
                    <a href="{{ route('carnes.baixar', $carne->id) }}" target="_blank" class="btn btn-success">
                        <i class="fas fa-file-pdf"></i> Baixar Carnê Completo
                    </a>
                </div>
            @endif
        </div>

        {{-- Tabela de Parcelas --}}
        <div class="card" style="border: 1px solid #e2e8f0;">
            <div class="card-header" style="background: #f8fafc; font-weight: 600; padding: 12px 20px; border-bottom: 1px solid #e2e8f0;">
                <i class="fas fa-list"></i> Parcelas
            </div>
            <div class="card-body" style="padding: 20px;">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Parcela</th>
                                <th>Vencimento</th>
                                <th>Valor</th>
                                <th>Status</th>
                                <th>Confirmado por</th>
                                <th>Data Confirmação</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($parcelas as $parcela)
                                @php
                                    $statusMap = [
                                        'PENDING' => ['badge-warning', 'Pendente'],
                                        'RECEIVED' => ['badge-success', 'Pago'],
                                        'OVERDUE' => ['badge-danger', 'Vencido'],
                                        'CANCELED' => ['badge-secondary', 'Cancelado'],
                                    ];
                                    $statusData = $statusMap[$parcela->status] ?? ['badge-dark', $parcela->status];
                                @endphp
                                <tr>
                                    <td>{{ $parcela->parcela }} / {{ $parcela->quantidade_parcelas }}</td>
                                    <td>{{ \Carbon\Carbon::parse($parcela->vencimento)->format('d/m/Y') }}</td>
                                    <td>R$ {{ number_format($parcela->valor, 2, ',', '.') }}</td>
                                    <td><span class="badge {{ $statusData[0] }}">{{ $statusData[1] }}</span></td>
                                    <td>{{ $parcela->confirmado_por_nome ?? '-' }}</td>
                                    <td>
                                        @if($parcela->confirmado_em)
                                            {{ \Carbon\Carbon::parse($parcela->confirmado_em)->format('d/m/Y H:i') }}
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td>
                                        <div class="btn-group" style="display: flex; gap: 4px; flex-wrap: wrap;">
                                            @if($parcela->invoice_url)
                                                <a href="{{ $parcela->invoice_url }}" target="_blank" class="btn btn-sm btn-primary" title="Fatura">
                                                    <i class="fas fa-receipt"></i>
                                                </a>
                                            @endif

                                            <a href="{{ route('carnes.atualizar', $parcela->id) }}" class="btn btn-sm btn-warning" title="Atualizar status">
                                                <i class="fas fa-sync-alt"></i>
                                            </a>

                                            @if($parcela->status != 'RECEIVED' && $parcela->status != 'CANCELED' && \App\Support\Permissao::financeiro())
                                                <form action="{{ route('carnes.confirmar', $parcela->id) }}" method="POST" style="display:inline;">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-success" title="Confirmar pagamento" onclick="return confirm('Confirmar pagamento em dinheiro desta parcela?')">
                                                        <i class="fas fa-check-double"></i>
                                                    </button>
                                                </form>

                                                <form action="{{ route('carnes.cancelarParcela', $parcela->id) }}" method="POST" style="display:inline;">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-danger" title="Cancelar parcela" onclick="return confirm('Cancelar esta parcela?')">
                                                        <i class="fas fa-times-circle"></i>
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center">Nenhuma parcela encontrada.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection