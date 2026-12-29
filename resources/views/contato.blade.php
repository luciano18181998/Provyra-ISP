@extends('layouts.site')
@section('titulo', 'Contato')

@php
    $zapC = preg_replace('/\D/', '', preg_replace('/^\+?55/', '', (string) $config->whatsapp));
@endphp

@section('conteudo')
    <section class="pagina-topo">
        <div class="container">
            <h1>Fale com a gente</h1>
            <p>Quer contratar, tirar uma dúvida ou precisa de suporte? Estamos aqui.</p>
        </div>
    </section>

    <section class="pagina-corpo">
        <div class="container contato-grade">
            <div class="caixa">
                <h2>Envie seus dados</h2>
                <p class="caixa-sub">Retornamos o contato o mais rápido possível.</p>

                @if(session('success'))
                    <div class="alerta alerta-ok"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
                @endif
                @if(session('erro'))
                    <div class="alerta alerta-erro"><i class="fas fa-exclamation-circle"></i> {{ session('erro') }}</div>
                @endif
                @if($errors->any())
                    <div class="alerta alerta-erro"><i class="fas fa-exclamation-circle"></i> {{ $errors->first() }}</div>
                @endif

                <form action="{{ route('contato.enviar') }}" method="POST" class="form-site">
                    @csrf
                    <label for="nome">Nome</label>
                    <input type="text" id="nome" name="nome" value="{{ old('nome') }}" required maxlength="120" autocomplete="name">

                    <div class="form-linha">
                        <div>
                            <label for="telefone">Telefone / WhatsApp</label>
                            <input type="tel" id="telefone" name="telefone" value="{{ old('telefone') }}" required maxlength="30" inputmode="tel" autocomplete="tel" placeholder="(00) 00000-0000">
                        </div>
                        <div>
                            <label for="cpf">CPF <small>(opcional)</small></label>
                            <input type="text" id="cpf" name="cpf" value="{{ old('cpf') }}" maxlength="20" inputmode="numeric" placeholder="000.000.000-00">
                        </div>
                    </div>

                    <label for="mensagem">Mensagem <small>(opcional)</small></label>
                    <textarea id="mensagem" name="mensagem" rows="4" maxlength="1000" placeholder="Ex: quero contratar o plano de 300 Mega">{{ old('mensagem') }}</textarea>

                    @include('partials.turnstile', ['turnstilePagina' => 'contato'])
                    <button type="submit" class="btn-primary"><i class="fas fa-paper-plane"></i> Enviar</button>
                </form>
            </div>

            <div class="caixa contato-info">
                <h2>Outros canais</h2>
                @if($zapC)
                    <a class="canal canal-zap" href="https://wa.me/55{{ $zapC }}" target="_blank" rel="noopener">
                        <i class="fab fa-whatsapp"></i><div><b>WhatsApp</b><span>{{ $config->whatsapp }}</span></div>
                    </a>
                @endif
                @if($config->mostrar_telefone && $config->telefone)
                    <a class="canal" href="tel:{{ preg_replace('/\D/', '', $config->telefone) }}">
                        <i class="fas fa-phone"></i><div><b>Telefone</b><span>{{ $config->telefone }}</span></div>
                    </a>
                @endif
                @if($config->mostrar_email && $config->email)
                    <a class="canal" href="mailto:{{ $config->email }}">
                        <i class="fas fa-envelope"></i><div><b>E-mail</b><span>{{ $config->email }}</span></div>
                    </a>
                @endif
                <hr>
                <a class="canal" href="{{ url('/area-do-cliente') }}">
                    <i class="fas fa-user-circle"></i><div><b>Já é cliente?</b><span>Entre na Área do Cliente</span></div>
                </a>
                <a class="canal" href="{{ url('/segunda-via') }}">
                    <i class="fas fa-barcode"></i><div><b>2ª via do boleto</b><span>Sem precisar de senha</span></div>
                </a>
            </div>
        </div>
    </section>
@endsection
