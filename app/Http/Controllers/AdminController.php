<?php

namespace App\Http\Controllers;

use App\Models\Pppoe;
use App\Models\Configuracao;
use App\Models\Mikrotik;
use RouterOS\Client;
use RouterOS\Query;

class AdminController extends Controller
{
    public function dashboard()
    {
        $online = Pppoe::where('status', 'Online')->count();
        $offline = Pppoe::where('status', 'Offline')->count();
        $config = Configuracao::first();

        // Financeiro: só Administrador e Financeiro veem valores
        $nivel = auth()->user()->nivel ?? '';
        $atrasos = $carnesAcabando = $avisoCfg = null;
        $buscaCarne = $sitCarne = '';
        $carnesTotal = $carnesAcabaram = 0;
        if (in_array($nivel, ['Administrador', 'Financeiro'], true)) {
            $svc = app(\App\Services\CarneAvisoService::class);
            $atrasos = $svc->atrasos();
            $avisoCfg = \App\Services\CarneAvisoService::config();

            // Carnês acabando: busca, filtro e 15 por página
            $buscaCarne = \App\Support\Lista::busca();
            $sitCarne = (string) request()->query('carne', '');
            $todosCarnes = $svc->situacao();
            $carnesTotal = $todosCarnes->count();
            $carnesAcabaram = $todosCarnes->where('etapa', 'acabou')->count();
            $carnesAcabando = \App\Support\Lista::paginar($todosCarnes->filter(fn ($c) =>
                \App\Support\Lista::clienteBate($c->cliente, $buscaCarne)
                && ($sitCarne === '' || $c->etapa === $sitCarne)
            )->values(), 15, 'pagina_carnes');
        }

        // Clientes cadastrados
        $clientesResumo = [
            'total' => \App\Models\Cliente::count(),
            'bloqueados' => \App\Models\Cliente::where('bloqueado', true)->count(),
            'sem_pppoe' => \App\Models\Cliente::whereDoesntHave('pppoe')->count(),
            'novos_mes' => \App\Models\Cliente::where('created_at', '>=', now('America/Sao_Paulo')->startOfMonth()->utc())->whereNull('importado_em')->count(),
        ];

        // A página abre sem esperar pela conexão com a RB.
        return view('admin.dashboard', compact('online', 'offline', 'config', 'atrasos', 'carnesAcabando', 'avisoCfg', 'clientesResumo', 'buscaCarne', 'sitCarne', 'carnesTotal', 'carnesAcabaram'));
    }

    public function salvarAvisosCarne(\Illuminate\Http\Request $request)
    {
        $c = \App\Services\CarneAvisoService::salvarConfig($request->all());

        return redirect()->route('admin.dashboard')->with('success', 'Avisos de carnê ' . ($c['ativo'] ? 'ligados' : 'desligados')
            . ': ' . $c['dias'] . ' dias antes' . ($c['telegram'] ? ', Telegram' : '') . ($c['emails'] ? ', e-mail: ' . $c['emails'] : '') . '.');
    }

    public function testarAvisosCarne()
    {
        [$canais, $erros] = app(\App\Services\CarneAvisoService::class)->enviar('Teste - avisos de carnê',
            "✅ Teste do Provyra: os avisos de carnê acabando vão chegar aqui.\n" . now('America/Sao_Paulo')->format('d/m/Y H:i'));

        return redirect()->route('admin.dashboard')->with($canais ? 'success' : 'error',
            ($canais ? 'Teste enviado por ' . implode(' e ', $canais) . '.' : 'Teste não enviado.') . ($erros ? ' Problemas: ' . implode(' | ', $erros) : ''));
    }

    public function estatisticas()
    {
        $config = Configuracao::first();
        $dados = [
            'online' => Pppoe::where('status', 'Online')->count(),
            'offline' => Pppoe::where('status', 'Offline')->count(),
            'rx' => null,
            'tx' => null,
            'cpu' => null,
            'memoriaPercentual' => null,
            'memoriaUsada' => null,
            'memoriaLivre' => null,
            'interface' => $config->interface_rb ?? null,
            'erro' => null,
            'atualizadoEm' => now('America/Sao_Paulo')->toIso8601String(),
        ];

        $mikrotik = $config && $config->mikrotik_id
            ? Mikrotik::find($config->mikrotik_id)
            : null;

        if (!$mikrotik) {
            $dados['erro'] = 'Configure a RB nas configurações do sistema.';
            return response()->json($dados)->header('Cache-Control', 'private, no-store');
        }

        try {
            $client = $this->conectar($mikrotik);
        } catch (\Throwable $e) {
            $dados['erro'] = 'Não foi possível conectar à RB. Confira conexão, porta e credenciais.';
            return response()->json($dados)->header('Cache-Control', 'private, no-store');
        }

        $erros = [];

        // CPU e memória continuam disponíveis mesmo sem interface configurada.
        try {
            $resource = $client->query(new Query('/system/resource/print'))->read();
            if (!isset($resource[0]['cpu-load'], $resource[0]['total-memory'], $resource[0]['free-memory'])) {
                throw new \RuntimeException('Resposta de recursos incompleta.');
            }

            $total = (float) $resource[0]['total-memory'];
            $livre = (float) $resource[0]['free-memory'];
            if ($total <= 0 || $livre < 0 || $livre > $total) {
                throw new \RuntimeException('Dados de memória inválidos.');
            }

            $dados['cpu'] = (float) $resource[0]['cpu-load'];
            $dados['memoriaLivre'] = $livre;
            $dados['memoriaUsada'] = $total - $livre;
            $dados['memoriaPercentual'] = round(($dados['memoriaUsada'] / $total) * 100, 2);
        } catch (\Throwable $e) {
            $erros[] = 'Não foi possível ler CPU e memória da RB.';
        }

        if (!$config->interface_rb) {
            $erros[] = 'Selecione a interface da RB para monitorar o tráfego.';
        } else {
            try {
                $query = new Query('/interface/monitor-traffic');
                $query->equal('interface', $config->interface_rb);
                $query->equal('once', '');
                $trafego = $client->query($query)->read();

                if (!isset($trafego[0]['rx-bits-per-second'], $trafego[0]['tx-bits-per-second'])) {
                    throw new \RuntimeException('Resposta de tráfego incompleta.');
                }

                $dados['rx'] = (float) $trafego[0]['rx-bits-per-second'];
                $dados['tx'] = (float) $trafego[0]['tx-bits-per-second'];
            } catch (\Throwable $e) {
                $erros[] = 'Não foi possível ler o tráfego. Confira o nome da interface e as permissões da API.';
            }
        }

        $dados['erro'] = $erros ? implode(' ', $erros) : null;

        return response()->json($dados)->header('Cache-Control', 'private, no-store');
    }

    protected function conectar(Mikrotik $mikrotik): Client
    {
        return new Client([
            'host' => $mikrotik->ip,
            'user' => $mikrotik->usuario,
            'pass' => $mikrotik->senha,
            'port' => (int) ($mikrotik->porta ?: 8728),
            'timeout' => 3,
            'socket_timeout' => 3,
            'attempts' => 1,
        ]);
    }
}
