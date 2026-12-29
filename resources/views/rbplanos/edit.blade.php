@extends('layouts.app')

@section('title', 'Editar RB Plano')
@section('page-title', 'Editar RB Plano')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Editar RB Plano #{{ $rbplano->id }}</h3>
            <a href="{{ route('rbplanos.index') }}" class="btn btn-primary">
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

        <form action="{{ route('rbplanos.update', $rbplano->id) }}" method="POST">
            @csrf
            @method('PUT')

            <div class="form-row">
                <div class="form-group">
                    <label for="nome">Nome <span class="required">*</span></label>
                    <input type="text" name="nome" id="nome" class="form-control" value="{{ old('nome', $rbplano->nome) }}" required>
                </div>

                <div class="form-group">
                    <label for="mikrotik_id">MikroTik (RB) <span class="required">*</span></label>
                    <select name="mikrotik_id" id="mikrotik_id" class="form-control" required>
                        <option value="">Selecione</option>
                        @foreach($mikrotiks as $mikrotik)
                            <option value="{{ $mikrotik->id }}" {{ old('mikrotik_id', $rbplano->mikrotik_id) == $mikrotik->id ? 'selected' : '' }}>
                                {{ $mikrotik->nome }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="plano_id">Plano <span class="required">*</span></label>
                    <select name="plano_id" id="plano_id" class="form-control" required>
                        <option value="">Selecione</option>
                        @foreach($planos as $plano)
                            <option value="{{ $plano->id }}" {{ old('plano_id', $rbplano->plano_id) == $plano->id ? 'selected' : '' }}>
                                {{ $plano->nome }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-save"></i> Atualizar
                </button>
                <a href="{{ route('rbplanos.index') }}" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </div>
        </form>
    </div>
@endsection