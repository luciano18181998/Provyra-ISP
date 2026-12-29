@extends('layouts.app')

@section('title', 'Gerar Carnê no Banco')
@section('page-title', 'Gerar Carnê - Sicoob / Itaú / Bradesco')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Novo Carnê Bancário</h3>
            <a href="{{ route('boletos.index') }}" class="btn btn-primary"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>

        @if(session('error'))
            <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger">
                <ul style="margin: 0; padding-left: 20px;">
                    @foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach
                </ul>
            </div>
        @endif

        @if(empty($bancos))
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle"></i>
                Nenhum banco ativo.
                @if((auth()->user()->nivel ?? '') === 'Administrador')
                    Ative e configure em <a href="{{ route('bancos.config.index') }}">Configurações → Bancos / APIs</a>.
                @else
                    Peça ao Administrador para ativar um banco em Bancos / APIs.
                @endif
            </div>
        @endif

        <form action="{{ route('boletos.store') }}" method="POST">
            @csrf

            <div class="form-row">
                <div class="form-group">
                    <label for="banco">Banco <span class="required">*</span></label>
                    <select name="banco" id="banco" class="form-control" required>
                        <option value="">Selecione</option>
                        @foreach($bancos as $chave => $nome)
                            <option value="{{ $chave }}" {{ old('banco') == $chave ? 'selected' : '' }}>{{ $nome }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="cliente_id">Cliente <span class="required">*</span></label>
                    <select name="cliente_id" id="cliente_id" class="form-control" required>
                        <option value="">Selecione</option>
                        @foreach($clientes as $cliente)
                            <option value="{{ $cliente->id }}" data-valor="{{ $cliente->valor_plano }}" data-dia="{{ $cliente->vencimento }}" data-banco="{{ $cliente->banco_cobranca }}" {{ old('cliente_id') == $cliente->id ? 'selected' : '' }}>
                                {{ $cliente->nome }} - CPF: {{ $cliente->cpf }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="valor">Valor da Parcela</label>
                    <input type="number" step="0.01" min="0" name="valor" id="valor" class="form-control" value="{{ old('valor') }}" placeholder="Ex: 99.90">
                    <small style="color: #64748b; font-size: 12px;">Vazio = valor do plano do cliente</small>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="parcelas">Quantidade de Parcelas <span class="required">*</span></label>
                    <input type="number" name="parcelas" id="parcelas" min="1" max="60" class="form-control" value="{{ old('parcelas', 12) }}" required>
                </div>
                <div class="form-group">
                    <label for="primeiro_vencimento">Primeiro Vencimento <span class="required">*</span></label>
                    <input type="date" name="primeiro_vencimento" id="primeiro_vencimento" class="form-control" value="{{ old('primeiro_vencimento', date('Y-m-d')) }}" required>
                </div>
                <div class="form-group"></div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success"><i class="fas fa-file-invoice"></i> Registrar no Banco</button>
                <a href="{{ route('boletos.index') }}" class="btn btn-secondary"><i class="fas fa-times"></i> Cancelar</a>
            </div>
        </form>
    </div>

    @push('scripts')
        @include('partials.vencimento_cliente')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const cliente = document.getElementById('cliente_id');
                const valor = document.getElementById('valor');
                const banco = document.getElementById('banco');
                cliente.addEventListener('change', function () {
                    const opt = this.options[this.selectedIndex];
                    if (opt.dataset.valor && !valor.value) valor.value = opt.dataset.valor;
                    if (opt.dataset.banco && banco.querySelector('option[value="' + opt.dataset.banco + '"]')) banco.value = opt.dataset.banco;
                });
            });
        </script>
    @endpush
@endsection
