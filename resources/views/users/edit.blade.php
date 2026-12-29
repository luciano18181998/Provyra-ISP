@extends('layouts.app')

@section('title', 'Editar Usuário')
@section('page-title', 'Editar Usuário')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Editar Usuário #{{ $user->id }}</h3>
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

        <form action="{{ route('users.update', $user->id) }}" method="POST">
            @csrf
            @method('PUT')

            <div class="form-row">
                <div class="form-group">
                    <label for="name">Nome <span class="required">*</span></label>
                    <input type="text" name="name" id="name" class="form-control" value="{{ old('name', $user->name) }}" placeholder="Nome completo" required>
                </div>

                <div class="form-group">
                    <label for="email">E-mail <span class="required">*</span></label>
                    <input type="email" name="email" id="email" class="form-control" value="{{ old('email', $user->email) }}" placeholder="usuario@exemplo.com" required>
                </div>

                <div class="form-group">
                    <label for="password">Nova Senha</label>
                    <input type="password" name="password" id="password" class="form-control" placeholder="Deixe em branco para não alterar" minlength="8" autocomplete="new-password">
                    <small style="color: #64748b; font-size: 12px;">Deixe em branco para manter a senha atual</small>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="nivel">Nível <span class="required">*</span></label>
                    <select name="nivel" id="nivel" class="form-control" required>
                        <option value="Administrador" {{ old('nivel', $user->nivel) == 'Administrador' ? 'selected' : '' }}>Administrador</option>
                        <option value="Financeiro" {{ old('nivel', $user->nivel) == 'Financeiro' ? 'selected' : '' }}>Financeiro</option>
                        <option value="Tecnico" {{ old('nivel', $user->nivel) == 'Tecnico' ? 'selected' : '' }}>Técnico</option>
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
                    <i class="fas fa-save"></i> Atualizar
                </button>
                <a href="{{ route('users.index') }}" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </div>
        </form>
    </div>
@endsection