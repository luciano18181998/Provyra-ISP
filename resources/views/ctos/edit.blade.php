@extends('layouts.app')

@section('title', 'Editar CTO')
@section('page-title', 'Editar CTO')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Editar CTO #{{ $cto->id }}</h3>
            <a href="{{ route('ctos.index') }}" class="btn btn-primary">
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

        <form action="{{ route('ctos.update', $cto->id) }}" method="POST">
            @csrf
            @method('PUT')

            <div class="form-row">
                <div class="form-group">
                    <label for="nome">Nome da CTO <span class="required">*</span></label>
                    <input type="text" name="nome" id="nome" class="form-control" value="{{ old('nome', $cto->nome) }}" placeholder="Ex: CTO Centro" required>
                </div>

                <div class="form-group">
                    <label for="portas">Quantidade de Portas <span class="required">*</span></label>
                    <input type="number" name="portas" id="portas" class="form-control" value="{{ old('portas', $cto->portas) }}" placeholder="Ex: 8" required>
                </div>

                <div class="form-group">
                    <label for="latitude">Latitude</label>
                    <input type="text" name="latitude" id="latitude" class="form-control" value="{{ old('latitude', $cto->latitude) }}" placeholder="Ex: -23.5505">
                    <small style="color: #64748b; font-size: 12px;">Opcional, usado no mapa</small>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="longitude">Longitude</label>
                    <input type="text" name="longitude" id="longitude" class="form-control" value="{{ old('longitude', $cto->longitude) }}" placeholder="Ex: -46.6333">
                    <small style="color: #64748b; font-size: 12px;">Opcional, usado no mapa</small>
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
                <a href="{{ route('ctos.index') }}" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </div>
        </form>
    </div>
@endsection