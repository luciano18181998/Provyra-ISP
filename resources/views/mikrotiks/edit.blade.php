@extends('layouts.app')

@section('title', 'Editar MikroTik')
@section('page-title', 'Editar MikroTik')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Editar MikroTik #{{ $mikrotik->id }}</h3>
            <div style="display:flex;gap:6px;">
                <a href="{{ route('mikrotiks.vpn', $mikrotik->id) }}" class="btn btn-secondary"><i class="fas fa-shield-alt"></i> Conectar por VPN</a>
                <a href="{{ route('mikrotiks.index') }}" class="btn btn-primary"><i class="fas fa-arrow-left"></i> Voltar</a>
            </div>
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

        <form action="{{ route('mikrotiks.update', $mikrotik->id) }}" method="POST">
            @csrf
            @method('PUT')

            <div class="form-row">
                <div class="form-group">
                    <label for="nome">Nome <span class="required">*</span></label>
                    <input type="text" name="nome" id="nome" class="form-control" value="{{ old('nome', $mikrotik->nome) }}" required>
                </div>

                <div class="form-group">
                    <label for="ip">IP <span class="required">*</span></label>
                    <input type="text" name="ip" id="ip" class="form-control" placeholder="Ex: 192.168.1.1" value="{{ old('ip', $mikrotik->ip) }}" required>
                </div>

                <div class="form-group">
                    <label for="usuario">Usuário <span class="required">*</span></label>
                    <input type="text" name="usuario" id="usuario" class="form-control" value="{{ old('usuario', $mikrotik->usuario) }}" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="senha">Senha</label>
                    <input type="password" name="senha" id="senha" class="form-control" placeholder="Deixe em branco para manter a senha atual">
                    <small style="color: #64748b; font-size: 12px;">Deixe em branco para manter a senha atual</small>
                </div>

                <div class="form-group">
                    <label for="porta">Porta API</label>
                    <input type="number" name="porta" id="porta" class="form-control" value="{{ old('porta', $mikrotik->porta) }}">
                    <small style="color: #64748b; font-size: 12px;">Padrão: 8728 (HTTP) ou 8729 (HTTPS)</small>
                </div>

                <div class="form-group">
                    <!-- Campo vazio para manter o alinhamento do grid -->
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-save"></i> Atualizar
                </button>
                <a href="{{ route('mikrotiks.index') }}" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </div>
        </form>
    </div>
@endsection