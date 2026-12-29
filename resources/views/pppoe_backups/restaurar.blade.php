@extends('layouts.app')

@section('title', 'Restaurar PPPoE')
@section('page-title', 'Restaurar usuários PPPoE em uma MikroTik')

@section('content')
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger" style="word-break: break-word;">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="card" style="margin-bottom: 20px;">
        <div class="card-header">
            <h3 class="card-title">Backup de {{ $backup->mikrotik_nome }} — {{ $backup->created_at->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</h3>
            <a href="{{ route('pppoe_backups.index') }}" class="btn btn-primary"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>
        <div class="card-body" style="padding: 16px 20px;">
            <p>{{ $backup->qtd_secrets }} usuários PPPoE e {{ $backup->qtd_perfis }} perfis.</p>

            <form method="GET" action="{{ route('pppoe_backups.restaurar', $backup->id) }}">
                <div class="form-row">
                    <div class="form-group">
                        <label>MikroTik de destino</label>
                        <select name="destino" class="form-control" required>
                            <option value="">Selecione</option>
                            @foreach($mikrotiks as $rb)
                                <option value="{{ $rb->id }}" {{ (int) request('destino') === $rb->id ? 'selected' : '' }}>{{ $rb->nome }} — {{ $rb->ip }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label style="margin-top: 28px;">
                            <input type="checkbox" name="sobrescrever" value="1" {{ request('sobrescrever') ? 'checked' : '' }}>
                            Atualizar usuários que já existem no destino (senha/perfil)
                        </label>
                    </div>
                    <div class="form-group"></div>
                </div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Ver prévia (não altera nada)</button>
            </form>
        </div>
    </div>

    @if($plano)
        <div class="card">
            <div class="card-header"><h3 class="card-title"><i class="fas fa-clipboard-check"></i> Prévia na RB {{ $destino->nome }}</h3></div>
            <div class="card-body" style="padding: 16px 20px;">
                <p>
                    <span class="badge badge-primary">{{ count($plano['perfis_criar']) }} perfis a criar</span>
                    <span class="badge badge-success">{{ count($plano['criar']) }} usuários a criar</span>
                    <span class="badge badge-warning">{{ count($plano['atualizar']) }} a atualizar</span>
                    <span class="badge badge-secondary">{{ count($plano['ignorar']) }} já existem (não mexe)</span>
                </p>

                @if($plano['avisos'])
                    <div class="alert alert-warning" style="max-height: 160px; overflow:auto;">
                        @foreach($plano['avisos'] as $a)<div>{{ $a }}</div>@endforeach
                    </div>
                @endif

                <details style="margin-bottom: 12px;">
                    <summary>Ver lista de usuários</summary>
                    <div style="max-height: 260px; overflow:auto; font-size: 13px;">
                        @foreach($plano['criar'] as $s)<div>➕ {{ $s['name'] }} <small>({{ $s['profile'] ?? 'default' }})</small></div>@endforeach
                        @foreach($plano['atualizar'] as $s)<div>✏️ {{ $s['name'] }} <small>({{ $s['profile'] ?? 'default' }})</small></div>@endforeach
                        @foreach($plano['ignorar'] as $n)<div style="color:#94a3b8;">= {{ $n }}</div>@endforeach
                    </div>
                </details>

                @if(count($plano['criar']) + count($plano['atualizar']) + count($plano['perfis_criar']) > 0 || request('atualizar_sistema'))
                    <form method="POST" action="{{ route('pppoe_backups.executar', $backup->id) }}">
                        @csrf
                        <input type="hidden" name="destino" value="{{ $destino->id }}">
                        <input type="hidden" name="sobrescrever" value="{{ request('sobrescrever') ? 1 : 0 }}">

                        <label style="display:block; margin-bottom: 10px;">
                            <input type="checkbox" name="atualizar_sistema" value="1">
                            Também atualizar no sistema: os clientes destes usuários PPPoE passam a ser da RB <strong>{{ $destino->nome }}</strong>
                        </label>

                        <div class="form-group" style="max-width: 320px;">
                            <label>Digite <strong>RESTAURAR</strong> para confirmar</label>
                            <input type="text" name="confirmacao" class="form-control" autocomplete="off" required>
                        </div>
                        <p style="color:#64748b; font-size: 13px;">Antes de aplicar, é feito automaticamente um backup da RB de destino.</p>
                        <button type="submit" class="btn btn-danger"><i class="fas fa-play"></i> Executar na RB {{ $destino->nome }}</button>
                    </form>
                @else
                    <div class="alert alert-info">Nada a fazer: todos os usuários já existem no destino.</div>
                @endif
            </div>
        </div>
    @endif
@endsection
