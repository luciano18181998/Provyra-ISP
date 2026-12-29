<?php

namespace App\Console\Commands;

use App\Models\Mikrotik;
use App\Services\ConexaoService;
use Illuminate\Console\Command;
use RouterOS\Client;
use RouterOS\Query;
use Throwable;

/**
 * Registro de conexões sem script no RB: o sistema lê pela API (a mesma do status PPPoE)
 * quem está online, IPv4, uptime (= hora exata da conexão), MAC, IPv6 entregue e contadores de consumo.
 * Alimenta o mesmo registro da "lista" do script (ConexaoService::receber 'lista').
 */
class ConexoesColetar extends Command
{
    protected $signature = 'conexoes:coletar {--mikrotik= : id de um RB só}';

    protected $description = 'Lê no MikroTik (API) quem está online, IP, IPv6 e consumo, e grava no registro de conexões';

    public function handle(ConexaoService $service): int
    {
        $rbs = Mikrotik::query()->when($this->option('mikrotik'), fn ($q, $id) => $q->whereKey($id))->get();

        $vistas = []; // a mesma RB física cadastrada duas vezes duplicaria todas as conexões
        foreach ($rbs as $mk) {
            if (!filter_var($mk->ip, FILTER_VALIDATE_IP)) {
                $this->warn("RB {$mk->nome}: IP inválido, pulei.");
                continue;
            }
            try {
                $c = new Client(['host' => $mk->ip, 'user' => $mk->usuario, 'pass' => $mk->senha,
                    'port' => (int) ($mk->porta ?: 8728), 'timeout' => 15, 'socket_timeout' => 30]);

                $lic = $c->query(new Query('/system/license/print'))->read()[0] ?? [];
                $idRb = $lic['software-id'] ?? ($lic['system-id'] ?? null);
                if ($idRb && isset($vistas[$idRb])) {
                    $this->warn("RB {$mk->nome}: é a mesma RB de \"{$vistas[$idRb]}\" (cadastro repetido), pulei para não duplicar as conexões.");
                    continue;
                }
                if ($idRb) {
                    $vistas[$idRb] = $mk->nome;
                }

                $ativos = $c->query((new Query('/ppp/active/print'))
                    ->equal('.proplist', 'name,address,uptime,caller-id,service'))->read();

                $contadores = [];
                foreach ($c->query((new Query('/interface/print'))->equal('.proplist', 'name,rx-byte,tx-byte')
                    ->where('type', 'pppoe-in'))->read() as $i) {
                    $contadores[$i['name'] ?? ''] = $i;
                }

                $v6 = [];
                try {
                    foreach ($c->query((new Query('/ipv6/dhcp-server/binding/print'))
                        ->equal('.proplist', 'address,server,status'))->read() as $b) {
                        if (($b['status'] ?? '') === 'bound' && !empty($b['server']) && !empty($b['address'])) {
                            $v6[$b['server']][] = $b['address'];
                        }
                    }
                } catch (Throwable $e) {
                    // RB sem IPv6 / sem pacote: segue só com IPv4
                }

                $lista = [];
                foreach ($ativos as $a) {
                    if (($a['service'] ?? 'pppoe') !== 'pppoe' || empty($a['name'])) {
                        continue;
                    }
                    $ifn = '<pppoe-' . $a['name'] . '>';
                    $cont = $contadores[$ifn] ?? null;
                    $lista[] = [
                        'login' => trim($a['name']),
                        'ipv4' => trim($a['address'] ?? ''),
                        'uptime' => ConexaoService::segundos($a['uptime'] ?? ''),
                        'mac' => trim($a['caller-id'] ?? ''),
                        // no RB, tx da interface do cliente = o que o cliente baixou
                        'down' => isset($cont['tx-byte']) && is_numeric($cont['tx-byte']) ? (int) $cont['tx-byte'] : null,
                        'up' => isset($cont['rx-byte']) && is_numeric($cont['rx-byte']) ? (int) $cont['rx-byte'] : null,
                        'ipv6' => implode(' ', $v6[$ifn] ?? []),
                    ];
                }

                $this->info("RB {$mk->nome}: " . $service->receber($mk, 'lista', [], $lista));
            } catch (Throwable $e) {
                $this->error("RB {$mk->nome}: " . $e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
