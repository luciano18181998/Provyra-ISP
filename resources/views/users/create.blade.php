@extends('layouts.app')

@section('title', 'Novo Usuário')
@section('page-title', 'Novo Usuário')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Cadastrar Novo Usuário</h3>
            <a href="{{ route('users.index') }}" class="btn btn-primary">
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

        <form action="{{ route('users.store') }}" method="POST">
            @csrf

            <div class="form-row">
                <div class="form-group">
                    <label for="name">Nome <span class="required">*</span></label>
                    <input type="text" name="name" id="name" class="form-control" value="{{ old('name') }}" placeholder="Nome completo" required>
                </div>

                <div class="form-group">
                    <label for="email">E-mail <span class="required">*</span></label>
                    <input type="email" name="email" id="email" class="form-control" value="{{ old('email') }}" placeholder="usuario@exemplo.com" required>
                </div>

                <div class="form-group">
                    <label for="password">Senha <span class="required">*</span></label>
                    <input type="password" name="password" id="password" class="form-control" placeholder="8 ou mais, com letra e número" minlength="8" autocomplete="new-password" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="nivel">Nível <span class="required">*</span></label>
                    <select name="nivel" id="nivel" class="form-control" required>
                        <option value="">Selecione</option>
                        <option value="Administrador" {{ old('nivel') == 'Administrador' ? 'selected' : '' }}>Administrador</option>
                        <option value="Financeiro" {{ old('nivel') == 'Financeiro' ? 'selected' : '' }}>Financeiro</option>
                        <option value="Tecnico" {{ old('nivel') == 'Tecnico' ? 'selected' : '' }}>Técnico</option>
                    </select>
                    <small style="color: #64748b; font-size: 12px;">Nível define as permissões de acesso ao sistema</small>
                </div>

                <div class="form-group">
                    <!-- Campo vazio para alinhamento -->
                </div>

                <div class="form-group">
                    <!-- Campo vazio para alinhamento -->
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-save"></i> Salvar
                </button>
                <a href="{{ route('users.index') }}" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </div>
        </form>
    </div>
@endsection