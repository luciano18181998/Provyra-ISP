@extends('layouts.app')

@section('title', 'Editar VLAN')
@section('page-title', 'Editar VLAN')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Editar VLAN #{{ $vlan->id }}</h3>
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

        <form action="{{ route('vlans.update', $vlan->id) }}" method="POST">
            @csrf
            @method('PUT')

            <div class="form-row">
                <div class="form-group">
                    <label for="nome">Nome da VLAN <span class="required">*</span></label>
                    <input type="text" name="nome" id="nome" class="form-control" value="{{ old('nome', $vlan->nome) }}" placeholder="Ex: VLAN Clientes" required>
                </div>

                <div class="form-group">
                    <label for="numero">Número da VLAN <span class="required">*</span></label>
                    <input type="number" name="numero" id="numero" class="form-control" value="{{ old('numero', $vlan->numero) }}" placeholder="Ex: 100" required>
                </div>

                <div class="form-group">
                    <!-- Campo vazio para alinhamento -->
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-save"></i> Atualizar
                </button>
                <a href="{{ route('vlans.index') }}" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </div>
        </form>
    </div>
@endsection