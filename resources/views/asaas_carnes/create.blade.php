@extends('layouts.app')

@section('title', 'Gerar Carnê')
@section('page-title', 'Gerar Carnê Asaas')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Gerar Novo Carnê</h3>
            <a href="{{ route('carnes.index') }}" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>

        {{-- Mensagem de erro --}}
        @if(session('error'))
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> {{ session('error') }}
            </div>
        @endif

        {{-- Erros de validação --}}
        @if($errors->any())
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i>
                <ul style="margin: 0; padding-left: 20px;">
                    @foreach($errors->all() as $erro)
                        <li>{{ $erro }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('carnes.store') }}" method="POST">
            @csrf

            <div class="form-row">
                <div class="form-group">
                    <label for="cliente_id">Cliente <span class="required">*</span></label>
                    <select name="cliente_id" id="cliente_id" class="form-control" required>
                        <option value="">Selecione</option>
                        @foreach($clientes as $cliente)
                            <option value="{{ $cliente->id }}" data-valor="{{ $cliente->valor_plano }}" data-dia="{{ $cliente->vencimento }}" {{ old('cliente_id') == $cliente->id ? 'selected' : '' }}>
                                {{ $cliente->nome }} - CPF: {{ $cliente->cpf }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="valor">Valor da Parcela</label>
                    <input type="number" step="0.01" min="0" name="valor" id="valor" class="form-control" value="{{ old('valor') }}" placeholder="Ex: 99.90">
                    <small style="color: #64748b; font-size: 12px;">Se deixar vazio, será usado o valor do plano do cliente</small>
                </div>

                <div class="form-group">
                    <label for="parcelas">Quantidade de Parcelas <span class="required">*</span></label>
                    <input type="number" name="parcelas" id="parcelas" min="1" max="120" class="form-control" value="{{ old('parcelas', 12) }}" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="primeiro_vencimento">Primeiro Vencimento <span class="required">*</span></label>
                    <input type="date" name="primeiro_vencimento" id="primeiro_vencimento" class="form-control" value="{{ old('primeiro_vencimento', date('Y-m-d')) }}" required>
                </div>

                <div class="form-group">
                    <label for="billingType">Tipo de Cobrança <span class="required">*</span></label>
                    <select name="billingType" id="billingType" class="form-control" required>
                        <option value="BOLETO" {{ old('billingType') == 'BOLETO' ? 'selected' : '' }}>Boleto</option>
                        <option value="PIX" {{ old('billingType') == 'PIX' ? 'selected' : '' }}>PIX</option>
                        <option value="UNDEFINED" {{ old('billingType') == 'UNDEFINED' ? 'selected' : '' }}>Boleto + PIX</option>
                    </select>
                </div>

                <div class="form-group">
                    <!-- Campo vazio para alinhamento -->
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-file-invoice"></i> Gerar Carnê
                </button>
                <a href="{{ route('carnes.index') }}" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </div>
        </form>
    </div>

    {{-- Script para preencher valor automaticamente --}}
    @push('scripts')
        @include('partials.vencimento_cliente')
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const clienteSelect = document.getElementById('cliente_id');
                const valorInput = document.getElementById('valor');

                clienteSelect.addEventListener('change', function() {
                    const selectedOption = this.options[this.selectedIndex];
                    const valorPlano = selectedOption.getAttribute('data-valor');

                    if (valorPlano && !valorInput.value) {
                        valorInput.value = valorPlano;
                    }
                });

                // Se houver um valor antigo para cliente, preencher o valor automaticamente
                @if(old('cliente_id'))
                    const selectedOption = clienteSelect.options[clienteSelect.selectedIndex];
                    const valorPlano = selectedOption ? selectedOption.getAttribute('data-valor') : null;
                    if (valorPlano && !valorInput.value) {
                        valorInput.value = valorPlano;
                    }
                @endif
            });
        </script>
    @endpush
@endsection