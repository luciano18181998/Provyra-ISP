@extends('layouts.app')

@section('title', 'Editar PPPoE')
@section('page-title', 'Editar PPPoE')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Editar PPPoE #{{ $pppoe->id }}</h3>
            <a href="{{ route('pppoes.index') }}" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>

        @if(session('success'))
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
        @endif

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

        <form action="{{ route('pppoes.update', $pppoe->id) }}" method="POST">
            @csrf
            @method('PUT')

            <div class="form-row">
                <div class="form-group">
                    <label for="cliente_id">Cliente <span class="required">*</span></label>
                    <select name="cliente_id" id="cliente_id" class="form-control" required>
                        @foreach($clientes as $cliente)
                            <option value="{{ $cliente->id }}" {{ $pppoe->cliente_id == $cliente->id ? 'selected' : '' }}>
                                {{ $cliente->nome }} - CPF {{ $cliente->cpf }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="usuario">Usuário PPPoE <span class="required">*</span></label>
                    <input type="text" name="usuario" id="usuario" class="form-control" value="{{ old('usuario', $pppoe->usuario) }}" required autocomplete="off" autocapitalize="none" spellcheck="false">
                </div>

                <div class="form-group">
                    <label for="senha">Senha PPPoE <span class="required">*</span></label>
                    <input type="text" name="senha" id="senha" class="form-control" value="{{ old('senha', $pppoe->senha) }}" required autocomplete="off" autocapitalize="none" spellcheck="false">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="mikrotik_id">RB MikroTik <span class="required">*</span></label>
                    <select name="mikrotik_id" id="mikrotik_id" class="form-control" required>
                        @foreach($mikrotiks as $mikrotik)
                            <option value="{{ $mikrotik->id }}" {{ $pppoe->mikrotik_id == $mikrotik->id ? 'selected' : '' }}>
                                {{ $mikrotik->nome }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="rb_plano_id">Plano <span class="required">*</span></label>
                    <select name="rb_plano_id" id="rb_plano_id" class="form-control" required>
                        @foreach($rbplanos as $plano)
                            <option value="{{ $plano->id }}" {{ old("rb_plano_id", $pppoe->rb_plano_id) == $plano->id ? 'selected' : '' }}>
                                {{ $plano->nome }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="vlan_id">VLAN</label>
                    <select name="vlan_id" id="vlan_id" class="form-control">
                        <option value="">Sem VLAN</option>
                        @foreach($vlans as $vlan)
                            <option value="{{ $vlan->id }}" {{ $pppoe->vlan_id == $vlan->id ? 'selected' : '' }}>
                                {{ $vlan->nome }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="cto">CTO</label>
                    <select id="cto" name="cto_id" class="form-control">
                        <option value="">Selecione</option>
                        @foreach($ctos as $cto)
                            @php $usadas = $ocupadas[$cto->id] ?? []; $livres = max(0, (int) $cto->portas - count(array_filter($usadas, fn ($p) => $p >= 1 && $p <= (int) $cto->portas))); @endphp
                            <option value="{{ $cto->id }}" data-portas="{{ $cto->portas }}" data-ocupadas="{{ json_encode($usadas) }}" {{ $pppoe->cto_id == $cto->id ? 'selected' : '' }}>
                                {{ $cto->nome }} ({{ $livres }} de {{ $cto->portas }} portas livres)
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="porta_cto">Porta da CTO</label>
                    <select id="porta_cto" name="porta_cto" class="form-control">
                        <option value="">Selecione a porta</option>
                        @if($pppoe->cto_id && $pppoe->porta_cto)
                            @for($i = 1; $i <= $pppoe->cto->portas; $i++)
                                <option value="{{ $i }}" {{ $pppoe->porta_cto == $i ? 'selected' : '' }}>
                                    Porta {{ $i }}
                                </option>
                            @endfor
                        @endif
                    </select>
                </div>

                <div class="form-group">
                    <label for="status">Status</label>
                    <input type="text" id="status" class="form-control" value="{{ $pppoe->status }}" readonly>
                </div>
            </div>

            <label style="display:flex; gap:8px; align-items:center; margin:4px 0 14px; cursor:pointer;">
                <input type="checkbox" name="reconectar" value="1" {{ old('reconectar') ? 'checked' : '' }}>
                <span>Reconectar o cliente agora, para o plano novo já valer (a internet dele cai por alguns segundos)</span>
            </label>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-save"></i> Atualizar
                </button>
                <a href="{{ route('pppoes.index') }}" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </div>
        </form>
    </div>

    <div class="card" style="margin-top:20px;">
        <div class="card-header"><h3 class="card-title"><i class="fas fa-user-circle"></i> Área do Cliente</h3></div>
        <div style="padding:16px 20px;">
            <form method="POST" action="{{ route('pppoes.portal_wifi', $pppoe->id) }}" style="display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
                @csrf
                <input type="hidden" name="liberar" value="{{ $pppoe->portal_wifi ? 0 : 1 }}">
                <span>Cliente pode trocar <strong>nome e senha do Wi-Fi</strong> pela Área do Cliente:
                    @if($pppoe->portal_wifi)<span class="badge badge-success">Liberado</span>@else<span class="badge badge-secondary">Não liberado</span>@endif
                </span>
                <button type="submit" class="btn btn-sm {{ $pppoe->portal_wifi ? 'btn-danger' : 'btn-success' }}">
                    {{ $pppoe->portal_wifi ? 'Bloquear' : 'Liberar' }}
                </button>
            </form>
            <small style="color:#64748b;">Só funciona se a ONT do cliente estiver no TR-069. Cada troca fica no histórico da ONT como "Cliente (Área do Cliente)".</small>
        </div>
    </div>

    {{-- Script para carregar as portas da CTO --}}
    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const ctoSelect = document.getElementById('cto');
            const portaSelect = document.getElementById('porta_cto');

            function carregarPortas(portaSelecionada = null) {
                const selectedOption = ctoSelect.options[ctoSelect.selectedIndex];
                const portas = selectedOption.dataset.portas;

                portaSelect.innerHTML = '<option value="">Selecione a porta</option>';

                if (!portas) return;

                const ocupadas = JSON.parse(selectedOption.dataset.ocupadas || '[]');
                let livres = 0;

                for (let i = 1; i <= portas; i++) {
                    if (ocupadas.includes(i)) continue; // porta já usada por outro cliente: não aparece
                    livres++;
                    const option = document.createElement('option');
                    option.value = i;
                    option.text = 'Porta ' + i;
                    if (portaSelecionada && portaSelecionada == i) {
                        option.selected = true;
                    }
                    portaSelect.appendChild(option);
                }

                if (!livres) {
                    portaSelect.innerHTML = '<option value="">Nenhuma porta livre nesta CTO</option>';
                }
            }

            // Carregar portas ao mudar a CTO
            ctoSelect.addEventListener('change', function() {
                carregarPortas();
            });

            // Carregar portas iniciais com o valor atual (se houver)
            const portaAtual = "{{ $pppoe->porta_cto }}";
            if (ctoSelect.value && portaAtual) {
                carregarPortas(portaAtual);
            } else if (ctoSelect.value) {
                carregarPortas();
            }
        });
    </script>
    @endpush
@endsection