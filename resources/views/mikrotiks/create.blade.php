@extends('layouts.app')

@section('title', 'Novo MikroTik')
@section('page-title', 'Novo MikroTik')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Cadastrar Novo MikroTik</h3>
            <a href="{{ route('mikrotiks.index') }}" class="btn btn-primary">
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

        <form action="{{ route('mikrotiks.store') }}" method="POST">
            @csrf

            <div class="form-row">
                <div class="form-group">
                    <label for="nome">Nome <span class="required">*</span></label>
                    <input type="text" name="nome" id="nome" class="form-control" value="{{ old('nome') }}" required>
                </div>

                <div class="form-group">
                    <label for="ip">IP <span class="required">*</span></label>
                    <input type="text" name="ip" id="ip" class="form-control" placeholder="Ex: 192.168.1.1" value="{{ old('ip') }}" required>
                </div>

                <div class="form-group">
                    <label for="usuario">Usuário <span class="required">*</span></label>
                    <input type="text" name="usuario" id="usuario" class="form-control" value="{{ old('usuario') }}" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="senha">Senha <span class="required">*</span></label>
                    <input type="password" name="senha" id="senha" class="form-control" required>
                </div>

                <div class="form-group">
                    <label for="porta">Porta API</label>
                    <input type="number" name="porta" id="porta" class="form-control" value="{{ old('porta', 8728) }}">
                    <small style="color: #64748b; font-size: 12px;">Padrão: 8728 (HTTP) ou 8729 (HTTPS)</small>
                </div>

                <div class="form-group">
                    <!-- Campo vazio para manter o alinhamento do grid -->
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-save"></i> Salvar
                </button>
                <a href="{{ route('mikrotiks.index') }}" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </div>
        </form>
    </div>
@endsection