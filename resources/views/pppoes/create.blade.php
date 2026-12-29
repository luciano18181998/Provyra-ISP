@extends('layouts.app')

@section('title', 'Novo PPPoE')
@section('page-title', 'Novo PPPoE')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Cadastrar Novo PPPoE</h3>
            <a href="{{ route('pppoes.index') }}" class="btn btn-primary">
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

        <form action="{{ route('pppoes.store') }}" method="POST" autocomplete="off">
            @csrf

            <div class="form-row">
                <div class="form-group">
                    <label for="cliente_id">Cliente <span class="required">*</span></label>
                    <select name="cliente_id" id="cliente_id" class="form-control" required>
                        <option value="">Selecione</option>
                        @foreach($clientes as $cliente)
                            <option value="{{ $cliente->id }}" {{ old('cliente_id') == $cliente->id ? 'selected' : '' }}>{{ $cliente->nome }} - CPF {{ $cliente->cpf }}{{ $cliente->pppoe_count ? ' - já tem PPPoE' : '' }}</option>
                        @endforeach
                    </select>
                    <small style="color:#64748b;">
                        @if($todos)
                            Mostrando todos. <a href="{{ route('pppoes.create') }}">Só quem ainda não tem PPPoE</a>
                        @else
                            {{ $clientes->count() }} clientes sem PPPoE. É um segundo ponto? <a href="{{ route('pppoes.create', ['todos' => 1]) }}">Mostrar todos</a>
                        @endif
                    </small>
                </div>

                <div class="form-group">
                    <label for="usuario">Usuário PPPoE <span class="required">*</span></label>
                    <input type="text" name="usuario" id="usuario" class="form-control" value="{{ old('usuario') }}" required autocomplete="off" autocapitalize="none" spellcheck="false">
                </div>

                <div class="form-group">
                    <label for="senha">Senha PPPoE <span class="required">*</span></label>
                    <input type="text" name="senha" id="senha" class="form-control" value="{{ old('senha') }}" required autocomplete="off" autocapitalize="none" spellcheck="false">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="mikrotik_id">RB MikroTik <span class="required">*</span></label>
                    <select name="mikrotik_id" id="mikrotik_id" class="form-control" required>
                        <option value="">Selecione</option>
                        @foreach($mikrotiks as $mikrotik)
                            <option value="{{ $mikrotik->id }}" {{ old('mikrotik_id') == $mikrotik->id ? 'selected' : '' }}>
                                {{ $mikrotik->nome }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="rb_plano_id">Plano <span class="required">*</span></label>
                    <select name="rb_plano_id" id="rb_plano_id" class="form-control" required>
                        <option value="">Selecione</option>
                        @foreach($rbplanos as $plano)
                            <option value="{{ $plano->id }}" {{ old('rb_plano_id') == $plano->id ? 'selected' : '' }}>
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
                            <option value="{{ $vlan->id }}" {{ old('vlan_id') == $vlan->id ? 'selected' : '' }}>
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
                            <option value="{{ $cto->id }}" data-portas="{{ $cto->portas }}" data-ocupadas="{{ json_encode($usadas) }}" {{ old('cto_id') == $cto->id ? 'selected' : '' }}>
                                {{ $cto->nome }} ({{ $livres }} de {{ $cto->portas }} portas livres)
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="porta_cto">Porta da CTO</label>
                    <select id="porta_cto" name="porta_cto" class="form-control">
                        <option value="">Selecione a CTO</option>
                    </select>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-save"></i> Salvar
                </button>
                <a href="{{ route('pppoes.index') }}" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </div>
        </form>
    </div>

    {{-- Script para carregar as portas da CTO --}}
    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const ctoSelect = document.getElementById('cto');
            const portaSelect = document.getElementById('porta_cto');

            function carregarPortas() {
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
                    portaSelect.appendChild(option);
                }

                if (!livres) {
                    portaSelect.innerHTML = '<option value="">Nenhuma porta livre nesta CTO</option>';
                }
            }

            ctoSelect.addEventListener('change', carregarPortas);

            // Se já houver um valor antigo (old) para cto_id, carregar as portas automaticamente
            @if(old('cto_id'))
                const oldCtoId = "{{ old('cto_id') }}";
                // Forçar o carregamento após a página carregar
                setTimeout(() => {
                    for (let i = 0; i < ctoSelect.options.length; i++) {
                        if (ctoSelect.options[i].value == oldCtoId) {
                            ctoSelect.selectedIndex = i;
                            carregarPortas();
                            // Selecionar a porta antiga se existir
                            @if(old('porta_cto'))
                                portaSelect.value = "{{ old('porta_cto') }}";
                            @endif
                            break;
                        }
                    }
                }, 100);
            @endif
        });
    </script>
    @endpush
@endsection