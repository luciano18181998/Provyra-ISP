@extends('layouts.app')

@section('title', 'Contabilidade')
@section('page-title', 'Contabilidade')

@section('content')
    @if(session('success'))
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
    @endif
    @if($erroPeriodo)
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ $erroPeriodo }} Mostrando o mês atual.</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">@foreach($errors->all() as $e){{ $e }}<br>@endforeach</div>
    @endif

    @php
        use App\Services\ContabilidadeService as CS;
        $brl = fn ($v) => 'R$ ' . CS::dinheiro($v);
        $o = $resumo['recebido_por_origem'];
        $q = $resumo['qtd_por_origem'];
        $params = ['de' => $p[0]->format('Y-m-d'), 'ate' => $p[1]->format('Y-m-d')];
        $rotulo = CS::rotulo($p);
        $hojeSp = now('America/Sao_Paulo');
    @endphp

    {{-- Período --}}
    <div class="card" style="margin-bottom:20px;">
        <div class="card-header"><h3 class="card-title"><i class="fas fa-calendar-alt"></i> Período</h3></div>
        <div class="card-body" style="padding:16px 20px;">
            <form method="GET" action="{{ route('contabilidade.index') }}" id="form-periodo" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
                <div>
                    <label style="display:block;font-size:13px;">Mês de referência</label>
                    <input type="month" id="mes-ref" class="form-control" style="width:auto;"
                           value="{{ CS::mesInteiro($p) ? $p[0]->format('Y-m') : '' }}" max="{{ $hojeSp->format('Y-m') }}">
                </div>
                <div>
                    <label style="display:block;font-size:13px;">De</label>
                    <input type="date" name="de" id="de" class="form-control" style="width:auto;" value="{{ $params['de'] }}" required>
                </div>
                <div>
                    <label style="display:block;font-size:13px;">Até</label>
                    <input type="date" name="ate" id="ate" class="form-control" style="width:auto;" value="{{ $params['ate'] }}" required>
                </div>
                <button class="btn btn-secondary" type="submit"><i class="fas fa-search"></i> Ver</button>
                <a class="btn btn-light" href="{{ route('contabilidade.index', ['mes' => $mesAnterior[0]->format('Y-m')]) }}">Mês passado ({{ $mesAnterior[0]->format('m/Y') }})</a>
                <a class="btn btn-light" href="{{ route('contabilidade.index', ['mes' => $hojeSp->format('Y-m')]) }}">Este mês</a>
            </form>

            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:14px;padding-top:14px;border-top:1px solid #e2e8f0;align-items:center;">
                <strong style="margin-right:4px;">{{ $rotulo }}:</strong>
                <a href="{{ route('contabilidade.planilha', $params) }}" class="btn btn-success">
                    <i class="fas fa-file-excel"></i> Baixar planilha dos pagamentos
                </a>
                <a href="{{ route('contabilidade.exportar', $params) }}" class="btn btn-primary">
                    <i class="fas fa-file-archive"></i> Baixar .zip completo (planilhas + notas XML)
                </a>
                <form method="POST" action="{{ route('contabilidade.enviar') }}" style="display:inline;"
                      onsubmit="return confirm('Enviar agora o arquivo de {{ $rotulo }} para {{ $envio['emails'] ?: '(nenhum e-mail configurado)' }}?')">
                    @csrf
                    <input type="hidden" name="de" value="{{ $params['de'] }}">
                    <input type="hidden" name="ate" value="{{ $params['ate'] }}">
                    <button class="btn btn-warning" type="submit" {{ $envio['emails'] ? '' : 'disabled title=Configure o e-mail da contabilidade abaixo' }}>
                        <i class="fas fa-paper-plane"></i> Enviar agora por e-mail
                    </button>
                </form>
            </div>
            <small style="color:#64748b;display:block;margin-top:8px;">
                Tudo que é baixado ou enviado fica guardado no <a href="#historico" class="ir-historico">Histórico</a> (com o arquivo), para conferir depois.
                Recebimentos contam pela <strong>data do pagamento</strong>; notas pela data de emissão. Somente notas de produção.
            </small>
        </div>
    </div>

    {{-- Totais --}}
    <div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:12px;">
        @foreach([
            ['Total recebido no período', $brl($resumo['recebido_total']), $resumo['qtd_recebimentos'] . ' pagamento(s)', '#16a34a'],
            ['Valor das parcelas pagas (bruto)', $brl($resumo['valor_parcelas_total']), 'valor cobrado, antes de taxas', '#0f766e'],
            ['Asaas', $brl($o['Asaas']), $q['Asaas'] . ' pagamento(s)', '#0ea5e9'],
            ['Banco', $brl($o['Banco']), $q['Banco'] . ' pagamento(s)', '#0d9488'],
            ['Dinheiro', $brl($o['Dinheiro']), $q['Dinheiro'] . ' pagamento(s)', '#65a30d'],
        ] as [$t, $v, $sub, $cor])
            <div class="card" style="flex:1 1 170px;padding:14px 18px;border-left:4px solid {{ $cor }};">
                <div style="font-size:13px;color:#64748b;">{{ $t }}</div>
                <div style="font-size:22px;font-weight:bold;">{{ $v }}</div>
                <div style="font-size:12px;color:#64748b;">{{ $sub }}</div>
            </div>
        @endforeach
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
        @foreach([
            ['Notas emitidas', $resumo['notas_emitidas'], '#2563eb'],
            ['Notas autorizadas', $resumo['notas_autorizadas'], '#16a34a'],
            ['Notas canceladas', $resumo['notas_canceladas'], '#f59e0b'],
            ['Valor das notas (autorizadas)', $brl($resumo['valor_autorizadas']), '#7c3aed'],
        ] as [$t, $v, $cor])
            <div class="card" style="flex:1 1 170px;padding:14px 18px;border-left:4px solid {{ $cor }};">
                <div style="font-size:13px;color:#64748b;">{{ $t }}</div>
                <div style="font-size:22px;font-weight:bold;">{{ $v }}</div>
            </div>
        @endforeach
    </div>

    {{-- Busca nas tabelas --}}
    <div class="card" style="margin-bottom:20px; padding:0 20px;">
        <form method="GET" action="{{ route('contabilidade.index') }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin:12px 0;">
            @foreach(request()->except(['busca', 'pagina_notas', 'pagina_pagamentos']) as $k => $v)
                @if(is_scalar($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <div style="flex:1 1 280px;">
                <label style="display:block;font-size:13px;">Buscar nas tabelas abaixo</label>
                <input type="text" name="busca" value="{{ $busca }}" class="form-control" maxlength="100" placeholder="Nome ou CPF/CNPJ do cliente, número da nota, origem...">
            </div>
            <div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Buscar</button>
                @if($busca !== '')<a href="{{ route('contabilidade.index', request()->except(['busca', 'pagina_notas', 'pagina_pagamentos'])) }}" class="btn btn-secondary">Limpar</a>@endif
            </div>
        </form>
        <small style="color:#64748b; margin-bottom:10px; display:block;">A busca só filtra o que aparece na tela. Os totais e o arquivo para a contabilidade continuam com o período inteiro.</small>
    </div>

    {{-- Tabela dos pagamentos --}}
    <div class="card" style="margin-bottom:20px;">
        <div class="card-header"><h3 class="card-title">O que foi pago - {{ $rotulo }} ({{ $recebPag->total() }})</h3></div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr><th>Data do pagamento</th><th>Cliente</th><th>CPF/CNPJ</th><th>Vencimento</th>
                        <th style="text-align:right;">Valor da parcela</th><th style="text-align:right;">Valor recebido</th><th>Origem</th><th>Forma</th></tr>
                </thead>
                <tbody>
                    @forelse($recebPag as $r)
                        <tr>
                            <td>{{ $r['data']->format('d/m/Y') }}</td>
                            <td>{{ $r['cliente'] }}</td>
                            <td>{{ $r['documento'] }}</td>
                            <td>{{ $r['vencimento'] ? $r['vencimento']->format('d/m/Y') : '' }}</td>
                            <td style="text-align:right;">{{ $brl($r['valor_parcela']) }}</td>
                            <td style="text-align:right;">{{ $brl($r['valor']) }}</td>
                            <td>{{ $r['origem'] }}</td>
                            <td><small>{{ $r['forma'] }}</small></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" style="text-align:center;color:#64748b;">Nenhum pagamento registrado neste período.</td></tr>
                    @endforelse
                </tbody>
                @if($recebimentos->isNotEmpty())
                    <tfoot>
                        <tr style="font-weight:bold;background:#f8fafc;">
                            <td colspan="4">TOTAL DO PERÍODO ({{ $recebimentos->count() }} pagamento(s))</td>
                            <td style="text-align:right;">{{ $brl($resumo['valor_parcelas_total']) }}</td>
                            <td style="text-align:right;">{{ $brl($resumo['recebido_total']) }}</td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
        @include('partials.paginacao', ['p' => $recebPag])
    </div>

    {{-- Notas --}}
    <div class="card" style="margin-bottom:20px;">
        <div class="card-header"><h3 class="card-title">Notas fiscais de produção - {{ $rotulo }} ({{ $notasPag->total() }})</h3></div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr><th>Número</th><th>Série</th><th>Emissão</th><th>Cliente</th><th>CPF/CNPJ</th><th style="text-align:right;">Valor</th><th>Situação</th></tr>
                </thead>
                <tbody>
                    @forelse($notasPag as $n)
                        @php [$badge, $txt] = \App\Models\NotaFiscal::STATUS[$n->status] ?? ['badge-secondary', $n->status]; @endphp
                        <tr>
                            <td>{{ $n->numero }}</td>
                            <td>{{ $n->serie }}</td>
                            <td>{{ optional($n->emitida_em)->format('d/m/Y H:i') }}</td>
                            <td>{{ $n->cliente->nome ?? 'Cliente #' . $n->cliente_id }}</td>
                            <td>{{ $n->cliente->cpf ?? '' }}</td>
                            <td style="text-align:right;">{{ $brl($n->valor) }}</td>
                            <td><span class="badge {{ $badge }}">{{ $txt }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" style="text-align:center;color:#64748b;">Nenhuma nota de produção emitida neste período.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('partials.paginacao', ['p' => $notasPag])
    </div>

    {{-- Envio automático --}}
    <div class="card" style="margin-bottom:20px;">
        <div class="card-header"><h3 class="card-title"><i class="fas fa-envelope"></i> Envio automático por e-mail (todo mês)</h3></div>
        <div class="card-body" style="padding:16px 20px;">
            <form method="POST" action="{{ route('contabilidade.envio') }}" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;">
                @csrf
                <div style="flex:1 1 260px;">
                    <label style="display:block;font-size:13px;">E-mail da contabilidade</label>
                    <input type="text" name="emails" class="form-control" value="{{ old('emails', $envio['emails']) }}" placeholder="contador@exemplo.com.br (vários: separe por vírgula)">
                </div>
                <div style="flex:1 1 220px;">
                    <label style="display:block;font-size:13px;">Cópia para (opcional)</label>
                    <input type="text" name="copia" class="form-control" value="{{ old('copia', $envio['copia']) }}" placeholder="seu e-mail">
                </div>
                <div>
                    <label style="display:block;font-size:13px;">Enviar todo dia</label>
                    <select name="dia" class="form-control" style="width:auto;">
                        @for($d = 1; $d <= 28; $d++)
                            <option value="{{ $d }}" {{ (int) old('dia', $envio['dia']) === $d ? 'selected' : '' }}>{{ $d }}</option>
                        @endfor
                    </select>
                </div>
                <div style="padding-bottom:8px;">
                    <label><input type="checkbox" name="ativo" value="1" {{ old('ativo', $envio['ativo']) ? 'checked' : '' }}> Ligado</label>
                </div>
                <button class="btn btn-primary" type="submit"><i class="fas fa-save"></i> Salvar</button>
            </form>
            <small style="color:#64748b;display:block;margin-top:10px;">
                Ligado, o sistema manda no dia escolhido (às 07:20) o arquivo do <strong>mês anterior inteiro</strong> (dia 1º ao último), uma vez por mês.
                Se o envio falhar, tenta de novo no dia seguinte.
                Situação:
                @if($envio['ativo'])
                    <span class="badge badge-success">Ligado - todo dia {{ $envio['dia'] }}</span>
                @else
                    <span class="badge badge-secondary">Desligado</span>
                @endif
                @if($envio['ultimo_envio_em']) · Último envio: {{ $envio['ultimo_envio_em'] }} ({{ $envio['ultimo_periodo'] }}) @endif
                @if($envio['ultimo_erro']) <br><span style="color:#dc2626;">Último erro: {{ $envio['ultimo_erro'] }}</span> @endif
            </small>
        </div>
    </div>

    {{-- Histórico --}}
    <div class="card" id="secao-historico">
        <div class="card-header"><h3 class="card-title"><i class="fas fa-history"></i> Histórico (últimos 30)</h3></div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr><th>Quando</th><th>Período</th><th>O quê</th><th>Por</th><th>Destino</th>
                        <th style="text-align:right;">Recebido</th><th style="text-align:right;">Notas</th><th>Situação</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse($historico as $h)
                        <tr>
                            <td>{{ $h->created_at->copy()->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</td>
                            <td>{{ $h->periodoTexto() }}</td>
                            <td>{{ \App\Models\ContabilidadeExportacao::TIPOS[$h->tipo] ?? $h->tipo }}</td>
                            <td>{{ $h->usuario_nome }}</td>
                            <td><small>{{ $h->destinatarios }}</small></td>
                            <td style="text-align:right;">{{ $brl($h->total_recebido) }} <small style="color:#64748b;">({{ $h->qtd_recebimentos }})</small></td>
                            <td style="text-align:right;">{{ $brl($h->total_notas) }} <small style="color:#64748b;">({{ $h->qtd_notas }})</small></td>
                            <td>
                                @if($h->status === 'ok')
                                    <span class="badge badge-success">OK</span>
                                @else
                                    <span class="badge badge-danger" title="{{ $h->erro }}">Erro</span>
                                    <br><small style="color:#dc2626;">{{ \Illuminate\Support\Str::limit($h->erro, 80) }}</small>
                                @endif
                            </td>
                            <td>
                                @if($h->arquivo)
                                    <a href="{{ route('contabilidade.arquivo', $h->id) }}" class="btn btn-sm btn-light" title="Baixar o mesmo arquivo ({{ $h->arquivo_nome }})">
                                        <i class="fas fa-download"></i>
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" style="text-align:center;color:#64748b;">Nada exportado ainda.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @push('scripts')
        <script>
            // Ir ao Histórico rolando só a área de conteúdo. O salto nativo do navegador (#historico)
            // rolava também o layout (que tem overflow:hidden) e a página ficava cortada pela metade.
            (function () {
                function irHistorico(suave) {
                    var alvo = document.getElementById('secao-historico');
                    var area = document.querySelector('.page-content');
                    if (!alvo || !area) return;
                    document.querySelectorAll('.app-container, .main-content').forEach(function (el) { el.scrollTop = 0; });
                    var topo = alvo.getBoundingClientRect().top - area.getBoundingClientRect().top + area.scrollTop - 12;
                    area.scrollTo({ top: topo, behavior: suave ? 'smooth' : 'auto' });
                }
                document.querySelectorAll('a.ir-historico').forEach(function (a) {
                    a.addEventListener('click', function (e) { e.preventDefault(); irHistorico(true); });
                });
                if (location.hash === '#historico') {
                    window.addEventListener('load', function () { irHistorico(false); });
                }
            })();

            // Mês de referência preenche De/Até com o mês inteiro
            document.getElementById('mes-ref').addEventListener('change', function () {
                if (!this.value) return;
                var p = this.value.split('-'), ano = +p[0], mes = +p[1];
                var ultimo = new Date(ano, mes, 0).getDate();
                document.getElementById('de').value = this.value + '-01';
                document.getElementById('ate').value = this.value + '-' + String(ultimo).padStart(2, '0');
                document.getElementById('form-periodo').submit();
            });
        </script>
    @endpush
@endsection
