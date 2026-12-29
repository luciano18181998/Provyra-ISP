@extends('layouts.app')

@section('title', 'Nota Fiscal - Configuração')
@section('page-title', 'Configuração da Nota Fiscal (NFCom modelo 62)')

@php
    // Sugestões (do DANFE-COM enviado) só aparecem enquanto o campo estiver vazio
    $sug = []; // sugestões vazias: cada provedor preenche os próprios dados
    $v = fn ($c) => old($c, $cfg->$c ?? ($sug[$c] ?? ''));
@endphp

@section('content')
    @if(session('success'))
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger" style="word-break: break-word;"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger"><ul style="margin:0; padding-left:18px;">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    @if($p = $cfg->pendencias())
        <div class="alert alert-warning"><i class="fas fa-exclamation-triangle"></i> Para emitir ainda falta: <strong>{{ implode(', ', $p) }}</strong>.</div>
    @endif

    {{-- Certificado --}}
    <div class="card" style="margin-bottom: 20px;">
        <div class="card-header"><h3 class="card-title"><i class="fas fa-certificate"></i> Certificado digital A1</h3></div>
        <div class="card-body" style="padding: 16px 20px;">
            @if($cfg->certificado)
                <p>
                    <span class="badge {{ $cfg->certificado_validade && $cfg->certificado_validade->lt(today()) ? 'badge-danger' : 'badge-success' }}">Instalado</span>
                    {{ $cfg->certificado_titular }} — válido até <strong>{{ optional($cfg->certificado_validade)->format('d/m/Y') }}</strong>
                    @if($cfg->certificado_validade && $cfg->certificado_validade->lt(today()->addDays(30)))
                        <span class="badge badge-warning">vence em breve</span>
                    @endif
                </p>
            @else
                <p><span class="badge badge-warning">Nenhum certificado</span></p>
            @endif
            <form action="{{ route('nfcom.config.certificado') }}" method="POST" enctype="multipart/form-data" style="display:flex; gap:8px; flex-wrap:wrap; align-items:flex-end;">
                @csrf
                <div><label>Arquivo .pfx / .p12</label><input type="file" name="arquivo" accept=".pfx,.p12" class="form-control" required></div>
                <div><label>Senha do certificado</label><input type="password" name="senha" class="form-control" autocomplete="new-password" required></div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-upload"></i> Instalar certificado</button>
            </form>
            <small style="color:#64748b;">Fica guardado fora da pasta pública, legível só pelo servidor.</small>
        </div>
    </div>

    <form action="{{ route('nfcom.config.salvar') }}" method="POST">
        @csrf

        {{-- Ambiente e numeração --}}
        <div class="card" style="margin-bottom: 20px;">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-hashtag"></i> Ambiente e numeração</h3>
            </div>
            <div class="card-body" style="padding: 16px 20px;">
                <div class="form-row">
                    <div class="form-group">
                        <label>Ambiente</label>
                        <select name="ambiente" class="form-control">
                            <option value="2" {{ $v('ambiente') == 2 ? 'selected' : '' }}>Homologação (teste, SEM valor fiscal)</option>
                            <option value="1" {{ $v('ambiente') == 1 ? 'selected' : '' }}>Produção (nota real)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Série</label>
                        <input type="number" name="serie" class="form-control" min="0" max="999" value="{{ $v('serie') }}">
                    </div>
                    <div class="form-group"></div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Próximo número — PRODUÇÃO</label>
                        <input type="number" name="proximo_numero_producao" class="form-control" min="1" value="{{ $v('proximo_numero_producao') }}">
                        <small style="color:#64748b;">Migração: coloque o número seguinte à última nota do sistema antigo (nesta série).
                            @if($ultimaProducao) Última emitida aqui: <strong>{{ $ultimaProducao }}</strong>. @endif</small>
                    </div>
                    <div class="form-group">
                        <label>Próximo número — HOMOLOGAÇÃO</label>
                        <input type="number" name="proximo_numero_homologacao" class="form-control" min="1" value="{{ $v('proximo_numero_homologacao') }}">
                        @if($ultimaHomologacao)<small style="color:#64748b;">Última emitida: {{ $ultimaHomologacao }}.</small>@endif
                    </div>
                    <div class="form-group"></div>
                </div>
            </div>
        </div>

        {{-- Emitente --}}
        <div class="card" style="margin-bottom: 20px;">
            <div class="card-header"><h3 class="card-title"><i class="fas fa-building"></i> Dados da empresa (emitente)</h3></div>
            <div class="card-body" style="padding: 16px 20px;">
                <div class="form-row">
                    <div class="form-group">
                        <label>CNPJ *</label>
                        <div style="display:flex; gap:6px;">
                            <input type="text" name="cnpj" id="cnpj" class="form-control" value="{{ $v('cnpj') }}" maxlength="18" placeholder="Digite e os dados são buscados">
                            <button type="button" id="btn-cnpj" class="btn btn-secondary" title="Buscar dados pelo CNPJ"><i class="fas fa-search"></i></button>
                        </div>
                        <small id="cnpj-status" style="color:#64748b;">Ao completar o CNPJ, os dados são buscados na Receita.</small>
                    </div>
                    <div class="form-group"><label>Inscrição Estadual *</label><input type="text" name="ie" class="form-control" value="{{ $v('ie') }}"></div>
                    <div class="form-group">
                        <label>Regime tributário (CRT) *</label>
                        <select name="crt" class="form-control">
                            <option value="1" {{ $v('crt') == 1 ? 'selected' : '' }}>1 - Simples Nacional</option>
                            <option value="2" {{ $v('crt') == 2 ? 'selected' : '' }}>2 - Simples Nacional (excesso de sublimite)</option>
                            <option value="3" {{ $v('crt') == 3 ? 'selected' : '' }}>3 - Regime normal</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Razão social *</label><input type="text" name="razao_social" maxlength="60" class="form-control" value="{{ $v('razao_social') }}"></div>
                    <div class="form-group"><label>Nome fantasia</label><input type="text" name="nome_fantasia" maxlength="60" class="form-control" value="{{ $v('nome_fantasia') }}"></div>
                    <div class="form-group"><label>E-mail</label><input type="email" name="email" class="form-control" value="{{ $v('email') }}"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Logradouro *</label><input type="text" name="logradouro" class="form-control" value="{{ $v('logradouro') }}"></div>
                    <div class="form-group"><label>Número *</label><input type="text" name="numero" class="form-control" value="{{ $v('numero') }}"></div>
                    <div class="form-group"><label>Complemento</label><input type="text" name="complemento" class="form-control" value="{{ $v('complemento') }}"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Bairro *</label><input type="text" name="bairro" class="form-control" value="{{ $v('bairro') }}"></div>
                    <div class="form-group"><label>Município *</label><input type="text" name="municipio" class="form-control" value="{{ $v('municipio') }}"></div>
                    <div class="form-group">
                        <label>Código IBGE do município * (7 dígitos)</label>
                        <input type="text" name="codigo_municipio" maxlength="7" class="form-control" value="{{ $v('codigo_municipio') }}">
                        <small style="color:#64748b;">Consulte em <a href="https://www.ibge.gov.br/explica/codigos-dos-municipios.php" target="_blank" rel="noopener">ibge.gov.br</a></small>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>CEP *</label><input type="text" name="cep" class="form-control" value="{{ $v('cep') }}"></div>
                    <div class="form-group"><label>UF *</label><input type="text" name="uf" maxlength="2" class="form-control" value="{{ $v('uf') }}"></div>
                    <div class="form-group"><label>Telefone</label><input type="text" name="telefone" class="form-control" value="{{ $v('telefone') }}"></div>
                </div>
            </div>
        </div>

        {{-- Serviço e tributos --}}
        <div class="card" style="margin-bottom: 20px;">
            <div class="card-header"><h3 class="card-title"><i class="fas fa-percent"></i> Serviço e tributos <small style="font-weight:normal;">(confira com o seu contador)</small></h3></div>
            <div class="card-body" style="padding: 16px 20px;">
                <div class="form-row">
                    <div class="form-group">
                        <label>cClass do serviço * (7 dígitos)</label>
                        <input type="text" name="cclass" maxlength="7" class="form-control" value="{{ $v('cclass') }}">
                        <small style="color:#64748b;">Tabela cClass da NFCom (Anexo III / IT 2025.001). Use o mesmo do sistema antigo.</small>
                    </div>
                    <div class="form-group">
                        <label>CFOP *</label>
                        <input type="text" name="cfop" maxlength="4" class="form-control" value="{{ $v('cfop') }}">
                        <small style="color:#64748b;">Ex.: 5307. Para cliente de outro estado o sistema troca o 5 por 6.</small>
                    </div>
                    <div class="form-group">
                        <label>Tipo de serviço *</label>
                        <select name="tp_serv_util" class="form-control">
                            @foreach(\App\Models\NfcomConfiguracao::SERV_UTIL as $k => $n)
                                <option value="{{ $k }}" {{ $v('tp_serv_util') == $k ? 'selected' : '' }}>{{ $k }} - {{ $n }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Descrição padrão do item *</label>
                        <input type="text" name="descricao_item" maxlength="120" class="form-control" value="{{ $v('descricao_item') }}">
                    </div>
                    <div class="form-group">
                        <label>ICMS *</label>
                        <select name="icms_modo" class="form-control">
                            @foreach(\App\Models\NfcomConfiguracao::ICMS_MODOS as $k => $n)
                                <option value="{{ $k }}" {{ $v('icms_modo') == $k ? 'selected' : '' }}>{{ $n }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Alíquota ICMS (%) — só CST 00/90</label>
                        <input type="number" step="0.01" min="0" name="icms_aliquota" class="form-control" value="{{ $v('icms_aliquota') }}">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>PIS (%) — 0 = não informar</label><input type="number" step="0.0001" min="0" name="pis_aliquota" class="form-control" value="{{ $v('pis_aliquota') }}"></div>
                    <div class="form-group"><label>COFINS (%) — 0 = não informar</label><input type="number" step="0.0001" min="0" name="cofins_aliquota" class="form-control" value="{{ $v('cofins_aliquota') }}"></div>
                    <div class="form-group"><label>cBenef (só CST 40/41, se houver)</label><input type="text" name="icms_cbenef" maxlength="10" class="form-control" value="{{ $v('icms_cbenef') }}"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>FUST (%) — 0 = não informar</label><input type="number" step="0.0001" min="0" name="fust_aliquota" class="form-control" value="{{ $v('fust_aliquota') }}"></div>
                    <div class="form-group"><label>FUNTTEL (%) — 0 = não informar</label><input type="number" step="0.0001" min="0" name="funttel_aliquota" class="form-control" value="{{ $v('funttel_aliquota') }}"></div>
                    <div class="form-group"></div>
                </div>
                <div class="form-group">
                    <label>Informações complementares (saem na nota)</label>
                    <textarea name="info_complementar" maxlength="500" rows="2" class="form-control">{{ $v('info_complementar') }}</textarea>
                </div>
            </div>
        </div>

        <div style="display:flex; gap:8px; margin-bottom: 30px;">
            <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> Salvar configuração</button>
        </div>
    </form>

    <form action="{{ route('nfcom.config.testar') }}" method="POST" style="margin-bottom: 30px;">
        @csrf
        <button type="submit" class="btn btn-primary"><i class="fas fa-plug"></i> Testar conexão com a SEFAZ</button>
        <small style="color:#64748b;">Consulta o status do serviço no ambiente selecionado (precisa do certificado).</small>
    </form>
@push('scripts')
<script>
(function () {
    var campo = document.getElementById('cnpj'), status = document.getElementById('cnpj-status'), ultimo = '';
    var form = campo.form;

    function preencher(nome, valor) {
        var el = form.elements[nome];
        if (!el || valor === null || valor === undefined || valor === '') return false;
        el.value = valor;
        el.style.background = '#ecfdf5';
        return true;
    }

    function buscar(forcar) {
        var cnpj = campo.value.replace(/\D/g, '');
        if (cnpj.length !== 14 || (cnpj === ultimo && !forcar)) return;
        ultimo = cnpj;
        status.style.color = '#64748b';
        status.textContent = 'Buscando dados do CNPJ...';

        fetch(@json(url('configuracao/nota-fiscal/cnpj')) + '/' + cnpj, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                if (!res.ok) { status.style.color = '#b91c1c'; status.textContent = res.j.erro || res.j.message || 'Falha na consulta.'; return; }
                var d = res.j;
                ['razao_social', 'nome_fantasia', 'logradouro', 'numero', 'complemento', 'bairro', 'municipio',
                 'codigo_municipio', 'uf', 'cep', 'telefone', 'email', 'crt'].forEach(function (k) { preencher(k, d[k]); });
                var temIe = preencher('ie', d.ie);
                status.style.color = '#15803d';
                status.textContent = 'Dados carregados (' + (d.situacao || 'Receita') + '). Confira os campos em verde'
                    + (temIe ? '.' : ' e preencha a Inscrição Estadual.');
                if (d.situacao && d.situacao.toUpperCase() !== 'ATIVA') {
                    status.style.color = '#b91c1c';
                    status.textContent += ' ATENÇÃO: situação cadastral ' + d.situacao + '.';
                }
            })
            .catch(function () { status.style.color = '#b91c1c'; status.textContent = 'Não foi possível buscar agora. Preencha manualmente.'; });
    }

    campo.addEventListener('input', function () { buscar(false); });
    document.getElementById('btn-cnpj').addEventListener('click', function () { buscar(true); });
})();
</script>
@endpush
@endsection
