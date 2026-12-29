@extends('layouts.app')

@section('title', 'Nova VLAN')
@section('page-title', 'Nova VLAN')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Cadastrar Nova VLAN</h3>
            <a href="{{ route('vlans.index') }}" class="btn btn-primary">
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

        <form action="{{ route('vlans.store') }}" method="POST">
            @csrf

            <div class="form-row">
                <div class="form-group">
                    <label for="nome">Nome da VLAN <span class="required">*</span></label>
                    <input type="text" name="nome" id="nome" class="form-control" value="{{ old('nome') }}" placeholder="Ex: VLAN Clientes" required>
                </div>

                <div class="form-group">
                    <label for="numero">Número da VLAN <span class="required">*</span></label>
                    <input type="number" name="numero" id="numero" class="form-control" value="{{ old('numero') }}" placeholder="Ex: 100" required>
                </div>

                <div class="form-group">
                    <!-- Campo vazio para alinhamento -->
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-save"></i> Salvar
                </button>
                <a href="{{ route('vlans.index') }}" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </div>
        </form>
    </div>
@endsection