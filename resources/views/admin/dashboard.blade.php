@extends('layouts.app')

@section('title', 'Painel Administrativo')

@section('content')
<div class="container">
    <h2>Painel Administrativo</h2>
    @if(session('success'))<div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>@endif
    <p id="monitor-status" role="status">Carregando os dados da RB…</p>
    <div id="monitor-erro" class="alert alert-danger" role="alert" hidden></div>

    <div class="monitor-grid">
        <a href="{{ route('clientes.index') }}" class="card monitor-card" style="text-decoration:none;color:inherit;border-left:4px solid #2563eb;">
            <h4>Clientes cadastrados</h4>
            <h2 style="color:#2563eb">{{ $clientesResumo['total'] }}</h2>
            <small style="color:#64748b;">
                {{ $clientesResumo['bloqueados'] }} bloqueado(s) · {{ $clientesResumo['sem_pppoe'] }} sem PPPoE
                @if($clientesResumo['novos_mes']) · {{ $clientesResumo['novos_mes'] }} novo(s) este mês @endif
            </small>
        </a>
        <div class="card monitor-card">
            <h4>Clientes Online</h4>
            <h2 id="monitor-online" style="color:green">{{ $online ?? 0 }}</h2>
        </div>
        <div class="card monitor-card">
            <h4>Clientes Offline</h4>
            <h2 id="monitor-offline" style="color:red">{{ $offline ?? 0 }}</h2>
        </div>
        <div class="card monitor-card">
            <h4>Download (RX)</h4>
            <h2><span id="monitor-rx">—</span> <small>Mbps</small></h2>
        </div>
        <div class="card monitor-card">
            <h4>Upload (TX)</h4>
            <h2><span id="monitor-tx">—</span> <small>Mbps</small></h2>
        </div>
        <div class="card monitor-card">
            <h4>CPU RB</h4>
            <h2><span id="monitor-cpu">—</span>%</h2>
        </div>
        <div class="card monitor-card">
            <h4>Memória RB</h4>
            <h2><span id="monitor-memoria">—</span>%</h2>
            <small>Usada: <span id="monitor-memoria-usada">—</span> MB</small><br>
            <small>Livre: <span id="monitor-memoria-livre">—</span> MB</small>
        </div>
    </div>

    <div class="card monitor-card" style="margin-top:20px">
        <h4>Informações da RB</h4>
        <p><strong>Interface:</strong> <span id="monitor-interface">{{ $config->interface_rb ?? 'Não configurada' }}</span></p>
        <small>A leitura se repete automaticamente enquanto esta aba estiver visível.</small>
    </div>

    @if($atrasos)
        @php $R = fn ($v) => 'R$ ' . number_format($v, 2, ',', '.'); @endphp
        <h3 style="margin-top:28px;">Pagamentos atrasados</h3>
        <div class="monitor-grid">
            <div class="card monitor-card" style="border-left:4px solid #dc3545;">
                <h4>Boletos vencidos</h4>
                <h2 style="color:#dc3545">{{ $atrasos['qtd'] }}</h2>
                <small>{{ $atrasos['clientes'] }} cliente{{ $atrasos['clientes'] == 1 ? '' : 's' }}@if($atrasos['mais_antigo']) · mais antigo: {{ $atrasos['mais_antigo']->format('d/m/Y') }}@endif</small>
            </div>
            <div class="card monitor-card" style="border-left:4px solid #dc3545;">
                <h4>Valor vencido</h4>
                <h2 style="color:#dc3545">{{ $R($atrasos['valor']) }}</h2>
                <small>em aberto, vencimento antes de hoje</small>
            </div>
            <div class="card monitor-card" style="border-left:4px solid #f59e0b;">
                <h4>A vencer este mês</h4>
                <h2 style="color:#b45309">{{ $R($atrasos['a_vencer_valor']) }}</h2>
                <small>{{ $atrasos['a_vencer_qtd'] }} boleto{{ $atrasos['a_vencer_qtd'] == 1 ? '' : 's' }} até {{ now('America/Sao_Paulo')->endOfMonth()->format('d/m') }}</small>
            </div>
        </div>

        <div class="card" style="margin-top:16px;padding:16px 20px;overflow-x:auto;">
            <h4 style="margin-top:0;">Atrasados por mês de vencimento</h4>
            <table class="table" style="font-size:14px;">
                <thead><tr><th>Mês</th><th>Boletos vencidos</th><th>Clientes</th><th style="text-align:right;">Valor</th></tr></thead>
                <tbody>
                @forelse($atrasos['por_mes'] as $m)
                    <tr><td><strong>{{ $m['mes'] }}</strong></td><td>{{ $m['qtd'] }}</td><td>{{ $m['clientes'] }}</td><td style="text-align:right;">{{ $R($m['valor']) }}</td></tr>
                @empty
                    <tr><td colspan="4" style="color:#16a34a;">Nenhum boleto vencido. 🎉</td></tr>
                @endforelse
                </tbody>
                @if($atrasos['por_mes']->count() > 1)
                    <tfoot><tr style="font-weight:bold;"><td>Total</td><td>{{ $atrasos['qtd'] }}</td><td>{{ $atrasos['clientes'] }}</td><td style="text-align:right;">{{ $R($atrasos['valor']) }}</td></tr></tfoot>
                @endif
            </table>
            <small style="color:#64748b;">Conta carnês do Asaas e boletos dos bancos em aberto. Pagamentos em dinheiro sem boleto não aparecem aqui.</small>
        </div>

        <div class="card" style="margin-top:16px;padding:16px 20px;overflow-x:auto;">
            <h4 style="margin-top:0;" id="carnes-acabando">Carnês acabando (próximos {{ $avisoCfg['dias'] }} dias) e que já acabaram</h4>
            <form method="GET" action="{{ route('admin.dashboard') }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin:8px 0 10px;">
                <div style="flex:1 1 260px;">
                    <label style="display:block;font-size:13px;">Buscar</label>
                    <input type="text" name="busca" value="{{ $buscaCarne }}" class="form-control" maxlength="100" placeholder="Nome, CPF/CNPJ, telefone ou e-mail do cliente">
                </div>
                <div>
                    <label style="display:block;font-size:13px;">Situação</label>
                    <select name="carne" class="form-control">
                        <option value="">Todos ({{ $carnesTotal }})</option>
                        <option value="acabou" @selected($sitCarne === 'acabou')>Já acabou ({{ $carnesAcabaram }})</option>
                        <option value="acabando" @selected($sitCarne === 'acabando')>Acabando ({{ $carnesTotal - $carnesAcabaram }})</option>
                    </select>
                </div>
                <div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Buscar</button>
                    @if($buscaCarne !== '' || $sitCarne !== '')<a href="{{ route('admin.dashboard') }}" class="btn btn-secondary">Limpar</a>@endif
                </div>
            </form>
            <p style="font-size:13px;color:#666;margin:0 0 6px;">Mostrando {{ $carnesAcabando->total() }} de {{ $carnesTotal }} carnê(s).</p>
            <table class="table" style="font-size:14px;">
                <thead><tr><th>Cliente</th><th>Última parcela</th><th>Situação</th></tr></thead>
                <tbody>
                @forelse($carnesAcabando as $c)
                    <tr><td><a href="{{ route('clientes.edit', $c->cliente_id) }}">{{ $c->cliente->nome }}</a></td>
                        <td>{{ $c->ultima->venc->format('d/m/Y') }} · parcela {{ $c->ultima->parcela }}/{{ $c->ultima->quantidade_parcelas }} · {{ $R($c->ultima->valor) }} ({{ $c->ultima->origem }})</td>
                        <td>@if($c->dias < 0)<span style="color:#dc3545;font-weight:600;">Acabou há {{ abs($c->dias) }} dia{{ abs($c->dias) == 1 ? '' : 's' }}</span>@elseif($c->dias === 0)<span style="color:#dc3545;font-weight:600;">Vence hoje</span>@else<span style="color:#b45309;">Faltam {{ $c->dias }} dia{{ $c->dias == 1 ? '' : 's' }}</span>@endif</td></tr>
                @empty
                    <tr><td colspan="3" style="color:#64748b;">Nenhum carnê acabando.</td></tr>
                @endforelse
                </tbody>
            </table>
            @include('partials.paginacao', ['p' => $carnesAcabando])

            @if((auth()->user()->nivel ?? '') === 'Administrador')
                <form method="POST" action="{{ route('admin.avisos_carne.salvar') }}" style="border-top:1px solid #e2e8f0;padding-top:12px;display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;">
                    @csrf
                    <label style="display:flex;gap:6px;align-items:center;"><input type="checkbox" name="ativo" value="1" @checked($avisoCfg['ativo'])> Avisar automático (todo dia às 08:40)</label>
                    <label>Avisar com <input type="number" class="form-control" name="dias" min="0" max="90" value="{{ $avisoCfg['dias'] }}" style="display:inline-block;width:80px;"> dias de antecedência</label>
                    <label style="display:flex;gap:6px;align-items:center;"><input type="checkbox" name="telegram" value="1" @checked($avisoCfg['telegram'])> Grupo do Telegram
                        @unless(\App\Services\CarneAvisoService::telegramConfigurado())<small style="color:#dc3545;">(bot não configurado em Configurações do Sistema)</small>@endunless</label>
                    <label style="flex:1 1 260px;">E-mail(s) <input class="form-control" name="emails" value="{{ $avisoCfg['emails'] }}" placeholder="financeiro@empresa.com, outro@..."></label>
                    <button class="btn btn-primary" type="submit">Salvar</button>
                </form>
                <form method="POST" action="{{ route('admin.avisos_carne.teste') }}" style="margin-top:8px;">
                    @csrf <button class="btn btn-secondary btn-sm" type="submit"><i class="fas fa-paper-plane"></i> Mandar mensagem de teste</button>
                    <small style="color:#64748b;">Cada carnê é avisado uma vez quando entra no prazo e outra quando acaba.</small>
                </form>
            @endif
        </div>
    @endif
</div>
@endsection

@push('styles')
<style>
    .monitor-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:16px; }
    .monitor-card { padding:20px; min-width:0; }
    .monitor-card h2 { margin:12px 0; font-variant-numeric:tabular-nums; }
    .monitor-card h2 small { font-size:16px; }
    #monitor-status { color:#64748b; margin:12px 0; }
    #monitor-erro { background:#fee2e2; color:#991b1b; padding:12px; margin-bottom:16px; }
    #monitor-erro[hidden] { display:none; }
</style>
@endpush

@push('scripts')
<script>
(function () {
    const url = @json(route('admin.dashboard.estatisticas'));
    const intervalo = 5000;
    const status = document.getElementById('monitor-status');
    const erro = document.getElementById('monitor-erro');
    const decimal = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    let timer = null;
    let carregando = false;
    let encerrado = false;

    function definir(id, valor) {
        document.getElementById(id).textContent = valor;
    }

    function numero(valor, divisor = 1) {
        if (valor === null || valor === undefined || !Number.isFinite(Number(valor))) return '—';
        return decimal.format(Number(valor) / divisor);
    }

    function mensagem(texto) {
        erro.textContent = texto || '';
        erro.hidden = !texto;
    }

    async function atualizar() {
        if (carregando || encerrado || document.hidden) return;
        clearTimeout(timer);
        carregando = true;
        const controller = new AbortController();
        const limite = setTimeout(() => controller.abort(), 20000);

        try {
            const resposta = await fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
                signal: controller.signal
            });

            if (resposta.redirected || resposta.status === 401 || resposta.status === 403) {
                encerrado = true;
                throw new Error('Sessão expirada ou acesso não permitido. Entre no sistema novamente.');
            }
            if (!resposta.ok) throw new Error('Não foi possível atualizar o painel. Uma nova tentativa será feita automaticamente.');

            const dados = await resposta.json();
            definir('monitor-online', dados.online);
            definir('monitor-offline', dados.offline);
            definir('monitor-rx', numero(dados.rx, 1000000));
            definir('monitor-tx', numero(dados.tx, 1000000));
            definir('monitor-cpu', numero(dados.cpu));
            definir('monitor-memoria', numero(dados.memoriaPercentual));
            definir('monitor-memoria-usada', numero(dados.memoriaUsada, 1024 * 1024));
            definir('monitor-memoria-livre', numero(dados.memoriaLivre, 1024 * 1024));
            definir('monitor-interface', dados.interface || 'Não configurada');
            mensagem(dados.erro);
            const horario = new Date(dados.atualizadoEm).toLocaleTimeString('pt-BR', { timeZone: 'America/Sao_Paulo' });
            status.textContent = (dados.erro ? 'Leitura incompleta às ' : 'Atualizado às ') + horario;
        } catch (e) {
            mensagem(e.name === 'AbortError' ? 'A leitura demorou demais. Uma nova tentativa será feita automaticamente.' : e.message);
            status.textContent = 'Dados sem atualização; os valores anteriores podem estar desatualizados.';
        } finally {
            clearTimeout(limite);
            carregando = false;
            // Uma leitura só começa depois da anterior: não acumula requisições.
            if (!document.hidden && !encerrado) timer = setTimeout(atualizar, intervalo);
        }
    }

    document.addEventListener('visibilitychange', function () {
        clearTimeout(timer);
        if (!document.hidden) atualizar();
    });
    atualizar();
})();
</script>
@endpush
