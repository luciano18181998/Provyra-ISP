@extends('layouts.app')

@section('title', 'Editar Plano')
@section('page-title', 'Editar Plano')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Editar Plano #{{ $plano->id }}</h3>
            <a href="{{ route('planos.index') }}" class="btn btn-primary">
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
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('planos.update', $plano->id) }}" method="POST">
            @csrf
            @method('PUT')

            <div class="form-row">
                <div class="form-group">
                    <label for="regiao_id">Região <span class="required">*</span></label>
                    <select name="regiao_id" id="regiao_id" class="form-control" required>
                        @foreach($regioes as $regiao)
                            <option value="{{ $regiao->id }}" {{ old('regiao_id', $plano->regiao_id) == $regiao->id ? 'selected' : '' }}>
                                {{ $regiao->nome }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="nome">Nome do Plano <span class="required">*</span></label>
                    <input type="text" name="nome" id="nome" class="form-control" value="{{ old('nome', $plano->nome) }}" placeholder="Ex: Banda Larga 100MB" required>
                </div>

                <div class="form-group">
                    <label for="valor">Valor (R$) <span class="required">*</span></label>
                    <input type="number" step="0.01" name="valor" id="valor" class="form-control" value="{{ old('valor', $plano->valor) }}" placeholder="99,90" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="sobre">Descrição / Sobre</label>
                    <textarea name="sobre" id="sobre" class="form-control" rows="4" placeholder="Descrição detalhada do plano...">{{ old('sobre', $plano->sobre) }}</textarea>
                </div>

                <div class="form-group">
                    <label>Status</label>
                    <div style="display: flex; gap: 20px; align-items: center; padding-top: 6px;">
                        <label style="display: flex; align-items: center; gap: 6px; cursor: pointer; font-weight: 400;">
                            <input type="checkbox" name="visivel" value="1" {{ old('visivel', $plano->visivel) ? 'checked' : '' }}>
                            <span>Visível</span>
                        </label>
                        <small style="color: #64748b; font-size: 12px;">Desmarque para ocultar o plano no site (/planos). Ele continua aparecendo no cadastro do cliente, para quem ainda usa esse plano</small>
                    </div>
                </div>

                <div class="form-group">
                    <!-- Campo vazio para alinhamento -->
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-save"></i> Atualizar
                </button>
                <a href="{{ route('planos.index') }}" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </div>
        </form>
    </div>
@endsection