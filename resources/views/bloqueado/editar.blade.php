@extends('layouts.app')

@section('title', 'Página de bloqueio')
@section('page-title', 'Página de bloqueio')

@section('content')
    @php $p = \App\Support\PaginaBloqueio::class; $usar = old('_token') ? (bool) old('usar_html') : $p::usarHtml(); @endphp
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $e){{ $e }}<br>@endforeach</div>@endif

    <form method="POST" action="{{ route('configuracao.pagina_bloqueio.salvar') }}" class="card" style="padding:18px 20px;max-width:760px;">
        @csrf
        <p style="color:#64748b;margin:0 0 14px;">É a página que o cliente bloqueado vê. Endereço: <a href="{{ route('bloqueado') }}" target="_blank" rel="noopener">{{ route('bloqueado') }}</a></p>

        <label for="titulo">Título</label>
        <input class="form-control" id="titulo" name="titulo" maxlength="120" value="{{ old('titulo', $p::titulo()) }}">

        <label for="mensagem" style="display:block;margin-top:12px;">Mensagem</label>
        <textarea class="form-control" id="mensagem" name="mensagem" rows="4" maxlength="1000">{{ old('mensagem', $p::mensagem()) }}</textarea>
        <small style="color:#64748b;">Os botões da fatura, do desbloqueio de confiança e do WhatsApp já aparecem sozinhos.</small>

        <label style="display:flex;align-items:center;gap:10px;margin:20px 0 8px;cursor:pointer;font-weight:600;">
            <input type="checkbox" name="usar_html" value="1" style="width:20px;height:20px;" @checked($usar)> Usar meu HTML no lugar da página pronta
        </label>
        <textarea class="form-control" name="html" rows="14" spellcheck="false" aria-label="HTML da página" placeholder="Cole aqui o HTML completo da página" style="font-family:monospace;font-size:13px;">{{ old('html', $p::html()) }}</textarea>
        <div style="color:#64748b;font-size:13px;line-height:1.6;margin-top:6px;">
            Atalhos para usar nos links do HTML: <code>{faturas}</code> <code>{desbloquear}</code> <code>{whatsapp}</code> <code>{empresa}</code><br>
            Exemplo: <code>&lt;a href="{faturas}"&gt;Pagar&lt;/a&gt;</code><br>
            Imagens e letras de outros sites não carregam para quem está bloqueado.
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:16px;">
            <button class="btn btn-success" type="submit"><i class="fas fa-save"></i> Salvar</button>
            <a class="btn btn-secondary" href="{{ route('bloqueado') }}" target="_blank" rel="noopener"><i class="fas fa-eye"></i> Ver a página</a>
            <a class="btn btn-secondary" href="{{ route('configuracao.index') }}">Voltar</a>
        </div>
    </form>
@endsection
