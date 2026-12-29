@extends('layouts.app')

@section('title', 'Clientes')
@section('page-title', 'Clientes')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Lista de Clientes</h3>
            <a href="{{ route('clientes.create') }}" class="btn btn-success">
                <i class="fas fa-user-plus"></i> Novo Cliente
            </a>
        </div>

        {{-- Mensagens flash --}}
        @if(session('success'))
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> {{ session('error') }}
            </div>
        @endif

        @php
            $hoje = \Carbon\Carbon::now('America/Sao_Paulo')->startOfDay();
            $proximoVenc = function ($dia) use ($hoje) {
                $dia = (int) $dia;
                if ($dia < 1 || $dia > 31) return null;
                $d = $hoje->copy()->day(min($dia, $hoje->daysInMonth));
                if ($d->lt($hoje)) {
                    $m = $hoje->copy()->startOfMonth()->addMonthNoOverflow();
                    $d = $m->day(min($dia, $m->daysInMonth));
                }
                return $d;
            };
        @endphp

        <form method="GET" action="{{ route('clientes.index') }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin:12px 0;">
            <div style="flex:1 1 280px;">
                <label style="display:block;font-size:13px;">Buscar</label>
                <input type="text" name="busca" value="{{ $busca }}" class="form-control" maxlength="100" autofocus
                       placeholder="Nome, CPF/CNPJ, telefone, e-mail ou usuário PPPoE">
            </div>
            <div>
                <label style="display:block;font-size:13px;">Dia de vencimento</label>
                <select name="dia" class="form-control">
                    <option value="">Todos</option>
                    @for($i = 1; $i <= 31; $i++)
                        <option value="{{ $i }}" @selected($dia === $i)>Dia {{ $i }}</option>
                    @endfor
                </select>
            </div>
            <div>
                <label style="display:block;font-size:13px;">Situação</label>
                <select name="situacao" class="form-control">
                    <option value="">Todos</option>
                    <option value="ativo" @selected($situacao === 'ativo')>Ativos</option>
                    <option value="bloqueado" @selected($situacao === 'bloqueado')>Bloqueados</option>
                </select>
            </div>
            <div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Buscar</button>
                @if($busca !== '' || $dia || $situacao !== '')
                    <a href="{{ route('clientes.index') }}" class="btn btn-secondary">Limpar</a>
                @endif
            </div>
        </form>

        <p style="font-size:13px;color:#666;margin:0 0 8px;">
            Mostrando {{ $clientes->total() }} de {{ $total }} cliente(s).
        </p>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>CPF</th>
                        <th>Telefone</th>
                        <th>Região</th>
                        <th>Plano</th>
                        <th>Valor</th>
                        <th>Pagamento</th>
                        <th>Vencimento</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($clientes as $cliente)
                        <tr>
                            <td>
                                {{ $cliente->nome }}
                                @if($cliente->bloqueado)
                                    <span class="badge badge-danger" style="background:#dc3545;color:#fff;padding:2px 6px;border-radius:4px;font-size:11px;">Bloqueado</span>
                                @endif
                                @if($cliente->pppoe)
                                    <br><small style="color:#777;">PPPoE: {{ $cliente->pppoe->usuario }}</small>
                                @endif
                            </td>
                            <td>{{ $cliente->cpf }}</td>
                            <td>{{ $cliente->telefone }}</td>
                            <td>{{ $cliente->regiao->nome ?? '-' }}</td>
                            <td>{{ $cliente->plano->nome ?? '-' }}</td>
							<td>{{ optional($cliente->plano)->valor !== null ? 'R$ ' . number_format(optional($cliente->plano)->valor, 2, ',', '.') : '-' }}</td>
							<td>{{ $cliente->forma_pagamento ?? '-' }}</td>
                            <td>
                                @php $pv = $proximoVenc($cliente->vencimento); @endphp
                                @if($pv)
                                    Dia {{ (int) $cliente->vencimento }}
                                    <br><small style="color:#777;">próximo: {{ $pv->format('d/m/Y') }}</small>
                                @else
                                    -
                                @endif
                            </td>
                            <td>
                                @if(\App\Support\Permissao::whatsapp() && \App\Services\WhatsApp\WhatsAppService::numero($cliente->telefone))
                                    <a href="{{ route('whatsapp.cliente', $cliente->id) }}" class="btn btn-sm btn-success" title="Conversar no WhatsApp">
                                        <i class="fab fa-whatsapp"></i>
                                    </a>
                                @endif
                                <a href="{{ route('clientes.edit', $cliente->id) }}" class="btn btn-sm btn-primary">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <form action="{{ route('clientes.destroy', $cliente->id) }}" method="POST" style="display:inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Deseja excluir este cliente?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center">
                                {{ $total ? 'Nenhum cliente encontrado com essa busca.' : 'Nenhum cliente cadastrado.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($clientes->lastPage() > 1)
            <div style="display:flex;gap:6px;justify-content:center;align-items:center;flex-wrap:wrap;margin:12px 0;">
                @if($clientes->onFirstPage())
                    <span class="btn btn-sm btn-secondary disabled">&laquo; Anterior</span>
                @else
                    <a class="btn btn-sm btn-secondary" href="{{ $clientes->previousPageUrl() }}">&laquo; Anterior</a>
                @endif
                @php
                    $atual = $clientes->currentPage(); $ultima = $clientes->lastPage();
                    $paginas = collect([1, $ultima])->merge(range(max(1, $atual - 2), min($ultima, $atual + 2)))->unique()->sort()->values();
                    $anterior = 0;
                @endphp
                @foreach($paginas as $pg)
                    @if($pg - $anterior > 1)<span>…</span>@endif
                    @if($pg == $atual)
                        <span class="btn btn-sm btn-primary">{{ $pg }}</span>
                    @else
                        <a class="btn btn-sm btn-secondary" href="{{ $clientes->url($pg) }}">{{ $pg }}</a>
                    @endif
                    @php $anterior = $pg; @endphp
                @endforeach
                @if($clientes->hasMorePages())
                    <a class="btn btn-sm btn-secondary" href="{{ $clientes->nextPageUrl() }}">Próxima &raquo;</a>
                @else
                    <span class="btn btn-sm btn-secondary disabled">Próxima &raquo;</span>
                @endif
            </div>
        @endif
    </div>
@endsection
