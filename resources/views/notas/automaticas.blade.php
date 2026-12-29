@extends('layouts.app')

@section('title', 'Notas automáticas')
@section('page-title', 'Notas automáticas (emitidas quando o cliente paga)')

@section('content')
    @if(session('success'))
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger" style="word-break: break-word;"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
    @endif

    @php $ehAdmin = (auth()->user()->nivel ?? '') === 'Administrador'; @endphp

    <div class="card" style="margin-bottom:20px;">
        <div class="card-body" style="padding:16px 20px;">
            <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;">
                <div>
                    Emissão automática:
                    @if($ligada)
                        <span class="badge badge-success" style="font-size:13px;">Ligada</span>
                    @else
                        <span class="badge badge-secondary" style="font-size:13px;">Desligada</span>
                    @endif
                    · Ambiente:
                    @if($ambiente === 1)
                        <span class="badge badge-success">Produção</span>
                    @else
                        <span class="badge badge-warning">Homologação (teste, sem valor fiscal)</span>
                    @endif
                </div>
                <div style="display:flex;gap:8px;">
                    <a href="{{ route('notas.index') }}" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Notas Fiscais</a>
                    @if($ehAdmin)
                        <form method="POST" action="{{ route('notas.automaticas.alternar') }}"
                              onsubmit="return confirm('{{ $ligada ? 'Desligar' : 'Ligar' }} a emissão automática?')">
                            @csrf
                            <input type="hidden" name="ligar" value="{{ $ligada ? 0 : 1 }}">
                            <button class="btn {{ $ligada ? 'btn-secondary' : 'btn-primary' }}" type="submit">{{ $ligada ? 'Desligar' : 'Ligar' }}</button>
                        </form>
                    @endif
                </div>
            </div>

            @if($pendencias)
                <div class="alert alert-warning" style="margin:12px 0 0;">
                    <i class="fas fa-exclamation-triangle"></i>
                    <strong>A configuração da nota fiscal está incompleta</strong>: os pagamentos ficam na fila e as notas saem
                    assim que completar. Falta: {{ implode(', ', $pendencias) }}.
                    @if($ehAdmin) <a href="{{ route('nfcom.config.index') }}">Configurar agora</a>@endif
                </div>
            @endif

            <small style="color:#64748b;display:block;margin-top:10px;">
                Quando um pagamento é confirmado (Asaas, boleto do banco ou "Recebi em dinheiro"), o sistema emite a NFCom daquela parcela
                e envia ao cliente: <strong>por e-mail</strong> (PDF + XML) se ele tiver e-mail cadastrado;
                <strong>senão por WhatsApp</strong> (link do PDF). Sem nenhum dos dois, aparece aqui como <em>sem contato</em>:
                cadastre o e-mail ou celular do cliente e clique em <i class="fas fa-paper-plane"></i>.
                Se o cliente já tem nota daquele mês (ex.: do lote), ela é usada em vez de emitir outra.
            </small>
        </div>
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px;">
        <a href="{{ route('notas.automaticas.index') }}" class="btn btn-sm {{ !$status ? 'btn-primary' : 'btn-light' }}">Todas ({{ $contagem->sum() }})</a>
        @foreach(\App\Models\NotaAutomatica::STATUS as $k => [$cls, $txt])
            <a href="{{ route('notas.automaticas.index', ['status' => $k]) }}" class="btn btn-sm {{ $status === $k ? 'btn-primary' : 'btn-light' }}">
                {{ $txt }} ({{ $contagem[$k] ?? 0 }})
            </a>
        @endforeach
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr><th>#</th><th>Pago em</th><th>Cliente</th><th>Ref.</th><th style="text-align:right;">Valor</th><th>Nota</th>
                        <th>Situação</th><th>Enviada por</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse($itens as $i)
                        @php [$cls, $txt] = \App\Models\NotaAutomatica::STATUS[$i->status] ?? ['badge-secondary', $i->status]; @endphp
                        <tr>
                            <td>{{ $i->id }}</td>
                            <td>{{ optional($i->pago_em)->format('d/m/Y') }}</td>
                            <td>{{ $i->cliente->nome ?? 'Cliente #' . $i->cliente_id }}</td>
                            <td>{{ substr($i->competencia, 4, 2) }}/{{ substr($i->competencia, 0, 4) }}</td>
                            <td style="text-align:right;">R$ {{ number_format((float) $i->valor, 2, ',', '.') }}</td>
                            <td>
                                @if($i->nota)
                                    <a href="{{ route('notas.show', $i->nota->id) }}">{{ $i->nota->numero }}</a>
                                    @if($i->nota->ambiente != 1)<small class="badge badge-warning">homolog.</small>@endif
                                @else
                                    -
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $cls }}">{{ $txt }}</span>
                                @if($i->ultimo_erro)<br><small style="color:{{ $i->status === 'enviada' ? '#64748b' : '#dc2626' }};">{{ \Illuminate\Support\Str::limit($i->ultimo_erro, 160) }}</small>@endif
                                @if($i->proxima_tentativa_em && $i->status !== 'enviada')<br><small style="color:#64748b;">próxima tentativa {{ $i->proxima_tentativa_em->copy()->setTimezone('America/Sao_Paulo')->format('d/m H:i') }}</small>@endif
                            </td>
                            <td>
                                @if($i->canal === 'email')<i class="fas fa-envelope"></i> {{ $i->destino }}@endif
                                @if($i->canal === 'whatsapp')<i class="fab fa-whatsapp"></i> {{ $i->destino }}@endif
                                @if($i->canal === 'ambos')<i class="fab fa-whatsapp"></i> <i class="fas fa-envelope"></i> {{ $i->destino }}@endif
                                @if($i->enviado_em)<br><small style="color:#64748b;">{{ $i->enviado_em->copy()->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</small>@endif
                            </td>
                            <td style="white-space:nowrap;">
                                @if($i->nota && $i->nota->status === 'autorizada')
                                    <a href="{{ route('notas.automaticas.pdf', $i->id) }}" target="_blank" class="btn btn-sm btn-light" title="Ver o PDF"><i class="fas fa-file-pdf"></i></a>
                                @endif
                                <form method="POST" action="{{ route('notas.automaticas.tentar', $i->id) }}" style="display:inline;"
                                      onsubmit="return confirm('{{ in_array($i->status, ['enviada', 'sem_contato']) ? 'Reenviar a nota ao cliente agora?' : 'Tentar emitir/enviar agora?' }}')">
                                    @csrf
                                    <button class="btn btn-sm btn-primary" type="submit"
                                            title="{{ in_array($i->status, ['enviada', 'sem_contato']) ? 'Reenviar ao cliente' : 'Tentar de novo agora' }}">
                                        <i class="fas {{ in_array($i->status, ['enviada', 'sem_contato']) ? 'fa-paper-plane' : 'fa-redo' }}"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" style="text-align:center;color:#64748b;">Nenhum pagamento na fila ainda.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div style="padding:10px 16px;">@include('partials.paginacao', ['p' => $itens])</div>
    </div>
@endsection
