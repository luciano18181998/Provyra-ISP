@extends('layouts.app')

@section('title', 'Carnê Bancário')
@section('page-title', 'Carnê Bancário')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Carnê {{ $boleto->nome_banco }} - {{ $boleto->cliente->nome ?? '-' }}</h3>
            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                @if($parcelas->whereNotNull('linha_digitavel')->isNotEmpty())
                    <a href="{{ route('boletos.carne', $boleto->id) }}" target="_blank" class="btn btn-success" title="Todas as parcelas num PDF só, 3 por folha"><i class="fas fa-print"></i> Imprimir carnê (3 por folha)</a>
                    <a href="{{ route('boletos.carne', [$boleto->id, 'abertas' => 1]) }}" target="_blank" class="btn btn-secondary" title="Só as parcelas que ainda não foram pagas"><i class="fas fa-print"></i> Só em aberto</a>
                @endif
                <a href="{{ route('boletos.index') }}" class="btn btn-primary"><i class="fas fa-arrow-left"></i> Voltar</a>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger" style="word-break: break-all;"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
        @endif

        <div class="card" style="margin-bottom: 20px; border: 1px solid #e2e8f0;">
            <div class="card-body" style="padding: 20px; display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px 30px;">
                <p><strong>CPF:</strong> {{ $boleto->cliente->cpf ?? '-' }}</p>
                <p><strong>Banco:</strong> {{ $boleto->nome_banco }}</p>
                <p><strong>Parcelas:</strong> {{ $boleto->quantidade_parcelas }}</p>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Parcela</th>
                        <th>Vencimento</th>
                        <th>Valor</th>
                        <th>Nosso Nº</th>
                        <th>Linha Digitável / Pix</th>
                        <th>Status</th>
                        <th>Confirmado por</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($parcelas as $parcela)
                        @php
                            $statusMap = [
                                'PENDING' => ['badge-warning', 'Pendente'],
                                'RECEIVED' => ['badge-success', 'Pago'],
                                'OVERDUE' => ['badge-danger', 'Vencido'],
                                'CANCELED' => ['badge-secondary', 'Cancelado'],
                                'ERROR' => ['badge-dark', 'Erro no registro'],
                            ];
                            $st = $statusMap[$parcela->status_exibicao] ?? ['badge-dark', $parcela->status];
                        @endphp
                        <tr>
                            <td>{{ $parcela->parcela }} / {{ $parcela->quantidade_parcelas }}</td>
                            <td>{{ $parcela->vencimento->format('d/m/Y') }}</td>
                            <td>R$ {{ number_format($parcela->valor, 2, ',', '.') }}</td>
                            <td>{{ $parcela->nosso_numero ?? '-' }}</td>
                            <td style="max-width: 280px; font-size: 12px; word-break: break-all;">
                                @if($parcela->linha_digitavel)
                                    <span>{{ $parcela->linha_digitavel }}</span>
                                    <button type="button" class="btn btn-sm btn-secondary" onclick="navigator.clipboard.writeText('{{ $parcela->linha_digitavel }}')" title="Copiar linha digitável"><i class="fas fa-copy"></i></button>
                                @endif
                                @if($parcela->pix_copia_cola)
                                    <button type="button" class="btn btn-sm btn-success" onclick="navigator.clipboard.writeText(@js($parcela->pix_copia_cola))" title="Copiar Pix copia e cola"><i class="fas fa-qrcode"></i> Pix</button>
                                @endif
                                @if($parcela->status === 'ERROR')
                                    <small style="color:#dc2626;">{{ \Illuminate\Support\Str::limit($parcela->erro, 200) }}</small>
                                @endif
                            </td>
                            <td><span class="badge {{ $st[0] }}">{{ $st[1] }}</span></td>
                            <td>
                                {{ $parcela->confirmado_por_nome ?? '-' }}
                                @if($parcela->confirmado_em)<br><small>{{ \Carbon\Carbon::parse($parcela->confirmado_em)->format('d/m/Y H:i') }}</small>@endif
                            </td>
                            <td>
                                <div class="btn-group" style="display: flex; gap: 4px; flex-wrap: wrap;">
                                    @if($parcela->status === 'ERROR')
                                        <form action="{{ route('boletos.reenviar', $parcela->id) }}" method="POST" style="display:inline;">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-warning" title="Tentar registrar de novo"><i class="fas fa-redo"></i></button>
                                        </form>
                                    @endif

                                    @if($parcela->nosso_numero)
                                        @if($parcela->banco === 'sicoob')
                                            <a href="{{ route('boletos.pdf', $parcela->id) }}" target="_blank" class="btn btn-sm btn-primary" title="PDF"><i class="fas fa-file-pdf"></i></a>
                                        @endif
                                        <a href="{{ route('boletos.atualizar', $parcela->id) }}" class="btn btn-sm btn-warning" title="Consultar status no banco"><i class="fas fa-sync-alt"></i></a>
                                    @endif

                                    @if(in_array($parcela->status, ['PENDING', 'ERROR']))
                                        <form action="{{ route('boletos.confirmar', $parcela->id) }}" method="POST" style="display:inline;">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success" title="Confirmar pagamento em dinheiro" onclick="return confirm('Confirmar pagamento em dinheiro? O boleto será baixado no banco.')"><i class="fas fa-check-double"></i></button>
                                        </form>
                                        <form action="{{ route('boletos.cancelarParcela', $parcela->id) }}" method="POST" style="display:inline;">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-danger" title="Cancelar parcela" onclick="return confirm('Cancelar esta parcela?')"><i class="fas fa-times-circle"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
