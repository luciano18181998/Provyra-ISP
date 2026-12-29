@extends('layouts.app')

@section('title', 'Backup PPPoE')
@section('page-title', 'Backup dos usuários PPPoE das MikroTiks')

@section('content')
    @if(session('success'))
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger" style="word-break: break-word;"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="card" style="margin-bottom: 20px;">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-server"></i> MikroTiks cadastradas</h3>
            <form action="{{ route('pppoe_backups.todas') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> Backup de todas agora</button>
            </form>
        </div>
        <div class="card-body" style="padding: 8px 20px; color:#64748b; font-size: 13px;">
            Backup automático de todas as RBs todo dia às <strong>03:10</strong> (guarda os 30 últimos de cada).
            Os arquivos ficam <strong>criptografados</strong> no servidor, pois contêm as senhas PPPoE.
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Nome</th><th>IP</th><th>Último backup</th><th>Ações</th></tr></thead>
                <tbody>
                    @forelse($mikrotiks as $rb)
                        @php $ultimo = $backups->firstWhere('mikrotik_id', $rb->id); @endphp
                        <tr>
                            <td>{{ $rb->nome }}</td>
                            <td>{{ $rb->ip }}</td>
                            <td>
                                @if($ultimo)
                                    {{ $ultimo->created_at->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }} — {{ $ultimo->qtd_secrets }} usuários
                                @else
                                    <span class="badge badge-warning">Nunca</span>
                                @endif
                            </td>
                            <td>
                                <form action="{{ route('pppoe_backups.backup', $rb->id) }}" method="POST" style="display:inline;">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-download"></i> Fazer backup</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center">Nenhuma MikroTik cadastrada.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card" style="margin-bottom: 20px;">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-upload"></i> Restaurar a partir de arquivo</h3>
        </div>
        <div class="card-body" style="padding: 16px 20px;">
            <form action="{{ route('pppoe_backups.upload') }}" method="POST" enctype="multipart/form-data" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                @csrf
                <input type="file" name="arquivo" accept=".json" class="form-control" style="max-width: 360px;" required>
                <button type="submit" class="btn btn-warning"><i class="fas fa-file-upload"></i> Enviar .json</button>
                <small style="color:#64748b;">Use um .json baixado desta tela. Depois você escolhe a RB e vê a prévia antes de aplicar.</small>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title"><i class="fas fa-archive"></i> Backups guardados</h3></div>
        <div style="padding:0 20px;">
            @include('partials.lista_busca', ['acao' => route('pppoe_backups.index'), 'busca' => $busca, 'p' => $lista, 'total' => $total, 'nome' => 'backup(s)', 'dica' => 'RB, data (ex.: 16/12/2026), tipo ou quem fez'])
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Data</th><th>RB de origem</th><th>Tipo</th><th>Usuários</th><th>Perfis</th><th>Feito por</th><th>Ações</th></tr></thead>
                <tbody>
                    @forelse($lista as $b)
                        <tr>
                            <td>{{ $b->created_at->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</td>
                            <td>{{ $b->mikrotik_nome }}</td>
                            <td>
                                <span class="badge {{ ['manual' => 'badge-primary', 'automatico' => 'badge-secondary', 'upload' => 'badge-warning'][$b->origem] ?? 'badge-dark' }}">
                                    {{ ['manual' => 'Manual', 'automatico' => 'Automático', 'upload' => 'Arquivo enviado'][$b->origem] ?? $b->origem }}
                                </span>
                            </td>
                            <td>{{ $b->qtd_secrets }}</td>
                            <td>{{ $b->qtd_perfis }}</td>
                            <td>{{ $b->criado_por }}</td>
                            <td>
                                <div style="display:flex; gap:4px; flex-wrap:wrap;">
                                    <a href="{{ route('pppoe_backups.download', [$b->id, 'rsc']) }}" class="btn btn-sm btn-primary" title="Script para importar no Winbox/terminal"><i class="fas fa-file-code"></i> .rsc</a>
                                    <a href="{{ route('pppoe_backups.download', [$b->id, 'json']) }}" class="btn btn-sm btn-secondary" title="Arquivo para restaurar por este sistema"><i class="fas fa-file-alt"></i> .json</a>
                                    <a href="{{ route('pppoe_backups.restaurar', $b->id) }}" class="btn btn-sm btn-warning"><i class="fas fa-upload"></i> Restaurar em RB</a>
                                    <form action="{{ route('pppoe_backups.destroy', $b->id) }}" method="POST" onsubmit="return confirm('Excluir este backup?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger"><i class="fas fa-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center">Nenhum backup ainda.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('partials.paginacao', ['p' => $lista])
        <div class="card-body" style="padding: 8px 20px; color:#b45309; font-size: 13px;">
            <i class="fas fa-exclamation-triangle"></i> Os arquivos baixados (.rsc/.json) contêm as senhas PPPoE dos clientes em texto. Guarde em local seguro.
            Para importar o .rsc na RB: envie em <em>Files</em> e rode <code>/import file-name=arquivo.rsc</code>.
        </div>
    </div>
@endsection
