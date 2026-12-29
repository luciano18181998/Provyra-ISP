@extends('layouts.app')

@section('title', 'Nota avulsa')
@section('page-title', 'Emitir NFCom avulsa')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Nova nota {{ $cfg->ambiente == 2 ? '(HOMOLOGAÇÃO - sem valor fiscal)' : '' }}</h3>
            <a href="{{ route('notas.index') }}" class="btn btn-primary"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>
        @if(session('error'))
            <div class="alert alert-danger" style="word-break: break-word;">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger"><ul style="margin:0; padding-left:18px;">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif

        @php $mes = now(); @endphp
        <form action="{{ route('notas.store') }}" method="POST" onsubmit="return confirm('Emitir a nota agora na SEFAZ?')">
            @csrf
            <div class="form-row">
                <div class="form-group">
                    <label>Cliente *</label>
                    <select name="cliente_id" id="cliente_id" class="form-control" required>
                        <option value="">Selecione</option>
                        @foreach($clientes as $c)
                            <option value="{{ $c->id }}" data-valor="{{ $c->valor_plano }}" data-dia="{{ $c->vencimento }}" {{ old('cliente_id') == $c->id ? 'selected' : '' }}>{{ $c->nome }} - {{ $c->cpf }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label>Valor (R$) *</label>
                    <input type="number" step="0.01" min="0.01" name="valor" id="valor" class="form-control" value="{{ old('valor') }}" required>
                </div>
                <div class="form-group">
                    <label>Competência *</label>
                    <input type="month" name="competencia" class="form-control" value="{{ old('competencia', $mes->format('Y-m')) }}" required>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group"><label>Vencimento *</label><input type="date" name="vencimento" id="vencimento" class="form-control" value="{{ old('vencimento', $mes->copy()->day(10)->format('Y-m-d')) }}" required></div>
                <div class="form-group"><label>Período de uso - início *</label><input type="date" name="periodo_inicio" class="form-control" value="{{ old('periodo_inicio', $mes->copy()->startOfMonth()->format('Y-m-d')) }}" required></div>
                <div class="form-group"><label>Período de uso - fim *</label><input type="date" name="periodo_fim" class="form-control" value="{{ old('periodo_fim', $mes->copy()->endOfMonth()->format('Y-m-d')) }}" required></div>
            </div>
            <div class="form-group">
                <label>Descrição do item</label>
                <input type="text" name="descricao" maxlength="120" class="form-control" value="{{ old('descricao') }}" placeholder="{{ $cfg->descricao_item }}">
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-success"><i class="fas fa-paper-plane"></i> Emitir na SEFAZ</button>
            </div>
        </form>
    </div>

    @push('scripts')
        <script>
            document.getElementById('cliente_id').addEventListener('change', function () {
                var o = this.options[this.selectedIndex], v = document.getElementById('valor');
                if (o.dataset.valor && !v.value) v.value = o.dataset.valor;
            });
        </script>
    @endpush
@endsection
