<?php

namespace App\Services\Tr069;

use App\Models\Tr069Configuracao;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Cliente da NBI (API REST, porta 7557) do GenieACS. */
class GenieAcs
{
    /** Ramos lidos de cada ONT (TR-098 e TR-181). */
    public const PROJECAO = [
        '_id', '_deviceId', '_lastInform', '_registered', '_tags',
        'InternetGatewayDevice.DeviceInfo', 'InternetGatewayDevice.WANDevice', 'InternetGatewayDevice.LANDevice',
        'Device.DeviceInfo', 'Device.PPP', 'Device.IP.Interface', 'Device.WiFi.SSID', 'Device.WiFi.AccessPoint', 'Device.WiFi.Radio', 'Device.Optical',
        'VirtualParameters',
    ];

    public function __construct(private Tr069Configuracao $config)
    {
    }

    private function http()
    {
        $base = rtrim((string) $this->config->nbi_url, '/');

        if (!$base) {
            throw new RuntimeException('Informe o endereço do GenieACS em Administração → TR-069.');
        }

        $h = Http::baseUrl($base)->acceptJson()->connectTimeout(5)->timeout(30);

        if ($this->config->credencial('usuario')) {
            $h = $h->withBasicAuth($this->config->credencial('usuario'), (string) $this->config->credencial('senha'));
        }

        return $h;
    }

    public function dispositivos(array $query = [], int $skip = 0, int $limit = 100): array
    {
        $r = $this->http()->get('/devices/', [
            'query' => json_encode((object) $query),
            'projection' => implode(',', self::PROJECAO),
            'skip' => $skip,
            'limit' => $limit,
        ]);

        if (!$r->successful()) {
            throw new RuntimeException('GenieACS respondeu ' . $r->status() . ': ' . mb_substr($r->body(), 0, 200));
        }

        return (array) $r->json();
    }

    public function dispositivo(string $id): ?array
    {
        return $this->dispositivos(['_id' => $id], 0, 1)[0] ?? null;
    }

    /**
     * Manda uma tarefa para a ONT e tenta executar na hora (connection request).
     * @return string executada | na_fila
     */
    public function tarefa(string $id, array $tarefa, bool $conectar = true, int $esperaMs = 15000): string
    {
        $url = '/devices/' . rawurlencode($id) . '/tasks' . ($conectar ? '?timeout=' . $esperaMs . '&connection_request' : '');
        $r = $this->http()->timeout(intdiv($esperaMs, 1000) + 25)->withBody(json_encode($tarefa), 'application/json')->post($url);

        if ($r->status() === 200) {
            return 'executada';
        }
        if ($r->status() === 202) {
            return 'na_fila'; // ONT não respondeu agora: executa no próximo contato
        }

        throw new RuntimeException('GenieACS respondeu ' . $r->status() . ': ' . mb_substr($r->body(), 0, 300));
    }

    public function testar(): string
    {
        $r = $this->http()->get('/devices/', ['query' => '{}', 'projection' => '_id', 'limit' => 1000]);

        if (!$r->successful()) {
            throw new RuntimeException('GenieACS respondeu ' . $r->status());
        }

        return count((array) $r->json()) . ' ONT(s) no ACS';
    }
}
