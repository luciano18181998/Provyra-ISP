@extends('layouts.app')

@section('title', 'Novo Cliente')
@section('page-title', 'Novo Cliente')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Cadastrar Novo Cliente</h3>
            <a href="{{ route('clientes.index') }}" class="btn btn-primary">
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

        <form action="{{ route('clientes.store') }}" method="POST">
            @csrf

            {{-- Dados pessoais --}}
            <div class="form-row">
                <div class="form-group">
                    <label for="nome">Nome <span class="required">*</span></label>
                    <input type="text" name="nome" id="nome" class="form-control" value="{{ old('nome') }}" required>
                </div>

                <div class="form-group">
                    <label for="cpf">CPF <span class="required">*</span></label>
                    <input type="text" name="cpf" id="cpf" class="form-control" value="{{ old('cpf') }}" required>
                </div>

                <div class="form-group">
                    <label for="telefone">Telefone</label>
                    <input type="text" name="telefone" id="telefone" class="form-control" value="{{ old('telefone') }}">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="email">E-mail</label>
                    <input type="email" name="email" id="email" class="form-control" value="{{ old('email') }}">
                </div>

                <div class="form-group">
                    <label for="rg">RG</label>
                    <input type="text" name="rg" id="rg" class="form-control" value="{{ old('rg') }}">
                </div>
                <div class="form-group" id="campoIE">
                    <label for="inscricao_estadual">Inscrição Estadual <small style="color:#64748b;font-weight:normal;">(só empresa / CNPJ)</small></label>
                    <input type="text" name="inscricao_estadual" id="inscricao_estadual" class="form-control" maxlength="20" placeholder="Só números, ISENTO, ou vazio" value="{{ old('inscricao_estadual') }}">
                    <small style="color:#64748b;font-size:12px;">Se a empresa tem IE, a nota fiscal precisa dela (senão a SEFAZ rejeita). Vazio = não contribuinte.</small>
                </div>


                <div class="form-group">
                    <label for="cep">CEP</label>
                    <input type="text" name="cep" id="cep" class="form-control" value="{{ old('cep') }}">
                </div>
            </div>

            {{-- Endereço --}}
            <div class="form-row">
                <div class="form-group">
                    <label for="rua">Rua</label>
                    <input type="text" name="rua" id="rua" class="form-control" value="{{ old('rua') }}">
                </div>

                <div class="form-group">
                    <label for="bairro">Bairro</label>
                    <input type="text" name="bairro" id="bairro" class="form-control" value="{{ old('bairro') }}">
                </div>

                <div class="form-group">
                    <label for="numero_casa">Número da Casa</label>
                    <input type="text" name="numero_casa" id="numero_casa" class="form-control" value="{{ old('numero_casa') }}">
                </div>
            </div>

            {{-- Cidade (usada na nota fiscal; vazio = cidade da empresa) --}}
            <div class="form-row">
                <div class="form-group">
                    <label for="complemento">Complemento</label>
                    <input type="text" name="complemento" id="complemento" maxlength="60" class="form-control" value="{{ old('complemento') }}">
                </div>
                <div class="form-group">
                    <label for="cidade">Cidade</label>
                    <input type="text" name="cidade" id="cidade" maxlength="60" class="form-control" value="{{ old('cidade') }}" placeholder="Vazio = mesma cidade da empresa">
                </div>
                <div class="form-group" style="display:flex; gap:8px;">
                    <div style="width:70px;">
                        <label for="uf">UF</label>
                        <input type="text" name="uf" id="uf" maxlength="2" class="form-control" value="{{ old('uf') }}">
                    </div>
                    <div style="flex:1;">
                        <label for="codigo_municipio">Código IBGE</label>
                        <input type="text" name="codigo_municipio" id="codigo_municipio" maxlength="7" class="form-control" value="{{ old('codigo_municipio') }}">
                    </div>
                </div>
            </div>

            {{-- Localização e plano --}}
            <div class="form-row">
                <div class="form-group">
                    <label for="localizacao">Localização (coordenadas)</label>
                    <input type="text" name="localizacao" id="localizacao" class="form-control" placeholder="Ex: -23.5505, -46.6333" value="{{ old('localizacao') }}">
                    <small style="color: #64748b; font-size: 12px;">Latitude, Longitude separados por vírgula</small>
                </div>

                <div class="form-group">
                    <label for="regiao">Região</label>
                    <select name="regiao_id" id="regiao" class="form-control">
                        <option value="">Selecione</option>
                        @foreach($regioes as $regiao)
                            <option value="{{ $regiao->id }}" {{ old('regiao_id') == $regiao->id ? 'selected' : '' }}>
                                {{ $regiao->nome }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="plano">Plano</label>
                    <select name="plano_id" id="plano" class="form-control">
                        <option value="">Selecione</option>
                        @foreach($planos as $plano)
                            <option
                                value="{{ $plano->id }}"
                                data-regiao="{{ $plano->regiao_id }}"
                                data-valor="{{ $plano->valor }}"
                                {{ old('plano_id') == $plano->id ? 'selected' : '' }}>
                                {{ $plano->nome }}@unless($plano->visivel) (fora do site)@endunless
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Pagamento --}}
            <div class="form-row">
                <div class="form-group">
                    <label for="valor_plano">Valor do Plano</label>
                    <input type="text" id="valor_plano" name="valor_plano" class="form-control" value="{{ old('valor_plano') }}" readonly>
                    <small style="color: #64748b; font-size: 12px;">Preenchido automaticamente ao selecionar o plano</small>
                </div>

                <div class="form-group">
                    <label for="forma_pagamento">Forma de Pagamento</label>
                    <select name="forma_pagamento" id="forma_pagamento" class="form-control">
                        <option value="">Selecione</option>
                        <option value="Carnê" {{ old('forma_pagamento') == 'Carnê' ? 'selected' : '' }}>Carnê</option>
                        <option value="Online" {{ old('forma_pagamento') == 'Online' ? 'selected' : '' }}>Online</option>
                        <option value="Dinheiro" {{ old('forma_pagamento') == 'Dinheiro' ? 'selected' : '' }}>Dinheiro</option>
                        <option value="Boleto Bancário" {{ old('forma_pagamento') == 'Boleto Bancário' ? 'selected' : '' }}>Boleto Bancário</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="vencimento">Dia de Vencimento</label>
                    <select name="vencimento" id="vencimento" class="form-control">
                        @for($i = 1; $i <= 31; $i++)
                            <option value="{{ $i }}" {{ old('vencimento') == $i ? 'selected' : '' }}>
                                Dia {{ $i }}
                            </option>
                        @endfor
                    </select>
                </div>
            </div>

            {{-- Cobrança e bloqueio --}}
            <div class="form-row">
                <div class="form-group">
                    <label for="banco_cobranca">Banco / Método de Cobrança</label>
                    <select name="banco_cobranca" id="banco_cobranca" class="form-control">
                        <option value="">Nenhum</option>
                        <option value="asaas" {{ old('banco_cobranca') == 'asaas' ? 'selected' : '' }}>Asaas</option>
                        <option value="sicoob" {{ old('banco_cobranca') == 'sicoob' ? 'selected' : '' }}>Sicoob</option>
                        <option value="itau" {{ old('banco_cobranca') == 'itau' ? 'selected' : '' }}>Itaú</option>
                        <option value="bradesco" {{ old('banco_cobranca') == 'bradesco' ? 'selected' : '' }}>Bradesco</option>
                    </select>
                    <small style="color: #64748b; font-size: 12px;">Banco usado para gerar os boletos/carnês deste cliente</small>
                </div>

                <div class="form-group">
                    <label for="dias_bloqueio">Bloquear após (dias de atraso)</label>
                    <input type="number" min="0" max="365" id="dias_bloqueio" name="dias_bloqueio" class="form-control" value="{{ old('dias_bloqueio') }}" placeholder="Padrão das Configurações">
                    <small style="color: #64748b; font-size: 12px;">Vazio = usa o padrão definido em Configurações</small>
                </div>

                <div class="form-group"></div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-save"></i> Salvar Cliente
                </button>
                <a href="{{ route('clientes.index') }}" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </div>
        </form>
    </div>

    {{-- Scripts para filtro de planos por região e preenchimento do valor --}}
    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const regiaoSelect = document.getElementById('regiao');
            const planoSelect = document.getElementById('plano');
            const valorInput = document.getElementById('valor_plano');

            // Função para filtrar planos com base na região selecionada
            function filtrarPlanos() {
                const regiaoId = regiaoSelect.value;
                const options = planoSelect.options;

                for (let i = 0; i < options.length; i++) {
                    const option = options[i];
                    const optionRegiao = option.dataset.regiao;

                    // Mostra apenas planos da região selecionada ou planos sem região (se nenhuma região selecionada)
                    if (option.value === '' || optionRegiao === regiaoId || regiaoId === '') {
                        option.style.display = '';
                    } else {
                        option.style.display = 'none';
                    }
                }

                // Limpa o valor e desmarca o plano se a região mudar
                if (regiaoId !== '') {
                    // Se havia um plano selecionado que não pertence à região, limpa
                    const selectedOption = planoSelect.options[planoSelect.selectedIndex];
                    if (selectedOption && selectedOption.value !== '' && selectedOption.dataset.regiao !== regiaoId) {
                        planoSelect.value = '';
                        valorInput.value = '';
                    }
                } else {
                    planoSelect.value = '';
                    valorInput.value = '';
                }
            }

            // Função para preencher o valor do plano
            function preencherValor() {
                const selectedOption = planoSelect.options[planoSelect.selectedIndex];
                const valor = selectedOption ? selectedOption.dataset.valor : '';
                valorInput.value = valor || '';
            }

            // Eventos
            regiaoSelect.addEventListener('change', function() {
                filtrarPlanos();
                // Após filtrar, se houver apenas uma opção visível, seleciona automaticamente? (opcional)
                // Aqui deixamos o usuário escolher.
            });

            planoSelect.addEventListener('change', preencherValor);

            // Disparar ao carregar para manter consistência com old()
            // Se houver uma região selecionada via old, filtra os planos
            const oldRegiao = "{{ old('regiao_id') }}";
            if (oldRegiao) {
                regiaoSelect.value = oldRegiao;
                filtrarPlanos();
            }

            // Se houver um plano selecionado via old, preenche o valor
            const oldPlano = "{{ old('plano_id') }}";
            if (oldPlano) {
                planoSelect.value = oldPlano;
                preencherValor();
            }
        });
    </script>
    @endpush
@endsection