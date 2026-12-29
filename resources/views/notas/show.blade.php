@extends('layouts.app')

@section('title', 'Nota ' . $nota->numero)
@section('page-title', 'NFCom nº ' . $nota->numero)

@section('content')
    @if(session('success'))
        <div class="alert alert-success" style="word-break: break-word;">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger" style="word-break: break-word;">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    @php $st = \App\Models\NotaFiscal::STATUS[$nota->status] ?? ['badge-dark', $nota->status]; @endphp
    <div class="card" style="margin-bottom: 20px;">
        <div class="card-header">
            <h3 class="card-title">Nota {{ $nota->numero }} — série {{ $nota->serie }} <span class="badge {{ $st[0] }}">{{ $st[1] }}</span>
                @if($nota->ambiente == 2)<span class="badge badge-warning">HOMOLOGAÇÃO</span>@endif</h3>
            <a href="{{ route('notas.index', ['competencia' => $nota->competencia]) }}" class="btn btn-primary"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>
        <div class="card-body" style="padding: 20px; display:grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px 24px;">
            <p><strong>Cliente:</strong> {{ $nota->cliente->nome ?? '-' }}</p>
            <p><strong>Valor:</strong> R$ {{ number_format($nota->valor, 2, ',', '.') }}</p>
            <p><strong>Competência:</strong> {{ substr($nota->competencia, 4, 2) }}/{{ substr($nota->competencia, 0, 4) }}</p>
            <p><strong>Vencimento:</strong> {{ $nota->vencimento->format('d/m/Y') }}</p>
            <p><strong>Período:</strong> {{ $nota->periodo_inicio->format('d/m/Y') }} a {{ $nota->periodo_fim->format('d/m/Y') }}</p>
            <p><strong>Emitida por:</strong> {{ $nota->emitida_por }}</p>
            <p style="grid-column: span 3;"><strong>Chave:</strong> {{ $nota->chaveFormatada() ?: '-' }}</p>
            <p><strong>Protocolo:</strong> {{ $nota->protocolo ?? '-' }}</p>
            <p><strong>Autorizada em:</strong> {{ optional($nota->autorizada_em)->format('d/m/Y H:i') ?? '-' }}</p>
            <p><strong>Retorno SEFAZ:</strong> {{ $nota->cstat }} {{ $nota->motivo }}</p>
            @if($nota->status === 'cancelada')
                <p style="grid-column: span 3;"><strong>Cancelada:</strong> {{ optional($nota->cancelada_em)->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }} — protocolo {{ $nota->cancel_protocolo }} — {{ $nota->cancel_justificativa }}</p>
            @endif
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap; padding: 0 20px 20px;">
            @if(in_array($nota->status, ['autorizada', 'cancelada']))
                <a href="{{ route('notas.danfe', $nota->id) }}" target="_blank" class="btn btn-success"><i class="fas fa-print"></i> DANFE-COM</a>
            @endif
            @if($nota->status === 'autorizada')
                @php $jaFoi = \App\Services\NFCom\NotaAutomaticaService::jaFoiPeloWhatsapp($nota); @endphp
                <form action="{{ route('notas.enviar_cliente', $nota->id) }}" method="POST" @if($jaFoi) onsubmit="return confirm('Esta nota já foi pelo WhatsApp. Mandar de novo?')" @endif>@csrf
                    <button class="btn {{ $jaFoi ? 'btn-secondary' : 'btn-success' }}"><i class="fab fa-whatsapp"></i> {{ $jaFoi ? 'Enviar de novo ao cliente' : 'Enviar ao cliente' }}</button></form>
            @endif
            @if($nota->xml)
                <a href="{{ route('notas.xml', $nota->id) }}" class="btn btn-secondary"><i class="fas fa-file-code"></i> Baixar XML</a>
            @endif
            @if($nota->chave)
                <form action="{{ route('notas.consultar', $nota->id) }}" method="POST">@csrf<button class="btn btn-primary"><i class="fas fa-search"></i> Consultar na SEFAZ</button></form>
            @endif
            @if(in_array($nota->status, ['pendente', 'rejeitada', 'erro']))
                <form action="{{ route('notas.reenviar', $nota->id) }}" method="POST" onsubmit="return confirm('Reenviar esta nota para a SEFAZ (mesmo número)?')">@csrf<button class="btn btn-warning"><i class="fas fa-redo"></i> Corrigi, reenviar</button></form>
                <form action="{{ route('notas.destroy', $nota->id) }}" method="POST" onsubmit="return confirm('Excluir esta nota não autorizada?')">@csrf @method('DELETE')<button class="btn btn-danger"><i class="fas fa-trash"></i> Excluir</button></form>
            @endif
        </div>
    </div>

    @if($nota->podeCancelar())
        <div class="card">
            <div class="card-header"><h3 class="card-title" style="color:#b91c1c;"><i class="fas fa-ban"></i> Cancelar nota</h3></div>
            <div class="card-body" style="padding: 16px 20px;">
                <form action="{{ route('notas.cancelar', $nota->id) }}" method="POST" onsubmit="return confirm('Cancelar a nota {{ $nota->numero }} na SEFAZ? Não dá para desfazer.')">
                    @csrf
                    <label>Justificativa (mínimo 15 caracteres)</label>
                    <input type="text" name="justificativa" minlength="15" maxlength="255" class="form-control" required>
                    <button type="submit" class="btn btn-danger" style="margin-top: 10px;"><i class="fas fa-ban"></i> Cancelar na SEFAZ</button>
                </form>
            </div>
        </div>
    @endif
@endsection
