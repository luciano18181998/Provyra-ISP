<?php

namespace App\Services\Tr069;

use App\Models\Ont;
use App\Models\Pppoe;
use App\Models\Tr069Acao;
use App\Models\Tr069Configuracao;
use Carbon\Carbon;
use RuntimeException;
use Throwable;

class OntService
{
    public function config(): Tr069Configuracao
    {
        return Tr069Configuracao::atual();
    }

    public function acs(): GenieAcs
    {
        $config = $this->config();

        if (!$config->ativo) {
            throw new RuntimeException('TR-069 desligado. Configure em Administração → TR-069.');
        }

        return new GenieAcs($config);
    }

    // ------------------------------------------------------------ leitura do documento do GenieACS

    /** Transforma o documento em [caminho => ['v' => valor, 'w' => gravável]]. */
    public static function achatar(array $doc, string $prefixo = '', array &$saida = []): array
    {
        foreach ($doc as $chave => $no) {
            $chave = (string) $chave; // "1", "2"... viram inteiros no PHP

            if (!is_array($no) || ($chave !== '' && $chave[0] === '_')) {
                continue;
            }

            $caminho = $prefixo === '' ? (string) $chave : $prefixo . '.' . $chave;

            if (array_key_exists('_value', $no)) {
                $saida[$caminho] = ['v' => $no['_value'], 'w' => (bool) ($no['_writable'] ?? false), 't' => $no['_timestamp'] ?? null];
            }

            self::achatar($no, $caminho, $saida);
        }

        return $saida;
    }

    private static function primeiro(array $p, string $regex, bool $naoVazio = true)
    {
        // Com mais de um caminho válido (ramos TR-098 e TR-181 juntos), vale a leitura mais recente.
        $melhor = null;

        foreach ($p as $caminho => $x) {
            if (preg_match($regex, $caminho) && (!$naoVazio || (string) $x['v'] !== '')
                && ($melhor === null || (string) ($x['t'] ?? '') > $melhor[0])) {
                $melhor = [(string) ($x['t'] ?? ''), $x['v']];
            }
        }

        return $melhor[1] ?? null;
    }

    /** Converte o valor de potência óptica do fabricante para dBm. */
    public static function dbm($valor, string $caminho): ?float
    {
        // Algumas ONTs (TDTC HG7c...) mandam texto com a unidade: "-20.757207  dBm"
        if (is_string($valor) && preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*dBm\s*$/i', $valor, $m)) {
            $v = (float) $m[1];

            return ($v >= -50 && $v <= 10 && $v != 0) ? round($v, 2) : null;
        }

        if (!is_numeric($valor)) {
            return null;
        }

        $v = (float) $valor;

        if ($v == 0) {
            return null; // 0 = sem leitura (TP-Link e outras mandam 0 quando não informam)
        }

        if (stripos($caminho, 'OpticalSignalLevel') !== false || stripos($caminho, 'TransmitOpticalLevel') !== false) {
            $v = abs($v) > 100 ? $v / 1000 : $v;                  // TR-181: milésimos de dBm
        } elseif ($v >= -50 && $v <= 10 && $v != 0) {
            // já está em dBm (Huawei, VirtualParameters...)
        } elseif ($v <= -100 && $v >= -50000) {
            $v = $v / 1000;                                       // milésimos de dBm
        } elseif ($v > 0) {
            $v = 10 * log10($v * 0.0001);                         // unidades de 0,1 µW (CT-COM / Intelbras / FiberHome)
        } else {
            return null;
        }

        return ($v >= -50 && $v <= 10) ? round($v, 2) : null;
    }

    /** Texto que a ONT mandou com acentos codificados duas vezes ("onÃ§a" -> "onça"). Só para exibir. */
    public static function textoOnt(?string $t): string
    {
        $t = (string) $t;
        if (preg_match('/[\x{00C2}\x{00C3}][\x{0080}-\x{00BF}]/u', $t)) {
            $c = mb_convert_encoding($t, 'ISO-8859-1', 'UTF-8');
            if (mb_check_encoding($c, 'UTF-8')) {
                return $c;
            }
        }

        return $t;
    }

    private static function potencia(array $p, string $tipo): ?float
    {
        $re = $tipo === 'rx'
            ? '/^VirtualParameters\.(RXPower|rxpower|RxPower|sinal_rx)$|(RXPower|RxPower|RXPOWER|OpticalSignalLevel)$/'
            : '/^VirtualParameters\.(TXPower|txpower|TxPower|sinal_tx)$|(TXPower|TxPower|TXPOWER|TransmitOpticalLevel)$/';

        // VirtualParameters (criados pelo administrador do ACS) têm prioridade; depois, a leitura mais recente
        // (há ONTs, como a TP-Link XC220, com os ramos TR-098 e TR-181 no ACS e um deles parado no tempo).
        $melhor = null;

        foreach ($p as $caminho => $x) {
            if (preg_match($re, $caminho) && ($dbm = self::dbm($x['v'], $caminho)) !== null) {
                $chave = [(int) str_starts_with($caminho, 'VirtualParameters'), (string) ($x['t'] ?? '')];
                if ($melhor === null || $chave > $melhor[0]) {
                    $melhor = [$chave, $dbm];
                }
            }
        }

        return $melhor[1] ?? null;
    }

    /**
     * Redes Wi-Fi da ONT: [base => ['ssid', 'senha_path', 'banda', 'ativa', 'conectados' => [[mac, nome, sinal]], 'total']]
     * Todas as redes voltam (a troca de nome/senha valida por aqui); a tela mostra só as ativas.
     */
    public static function redesWifi(array $p): array
    {
        $redes = [];
        $nomes = self::nomesHosts($p);
        $ignorar = self::raizParada($p);

        foreach ($p as $caminho => $x) {
            if ($ignorar && str_starts_with($caminho, $ignorar . '.')) {
                continue; // mesmo Wi-Fi visto pelo outro modelo de dados, com leitura antiga
            }
            if (preg_match('/^(InternetGatewayDevice\.LANDevice\.\d+\.WLANConfiguration\.(\d+))\.SSID$/', $caminho, $m)) {
                $base = $m[1];
                $senha = null;
                foreach (['.KeyPassphrase', '.PreSharedKey.1.KeyPassphrase', '.PreSharedKey.1.PreSharedKey'] as $suf) {
                    if (isset($p[$base . $suf])) {
                        $senha = $base . $suf;
                        break;
                    }
                }
                $conectados = self::associados($p, $base . '.AssociatedDevice', 'AssociatedDeviceMACAddress', $nomes);
                $redes[$base] = [
                    'ssid' => (string) $x['v'],
                    'senha_path' => $senha ?? $base . '.KeyPassphrase',
                    'banda' => self::bandaRede($p, $base, $p[$base . '.Standard']['v'] ?? ($p[$base . '.X_HW_Standard']['v'] ?? ''), (int) $m[2], (string) $x['v']),
                    'ativa' => self::ligado($p[$base . '.Enable']['v'] ?? true),
                    'conectados' => $conectados,
                    'total' => max(count($conectados), (int) ($p[$base . '.TotalAssociations']['v'] ?? 0)),
                ];
            } elseif (preg_match('/^(Device\.WiFi\.SSID\.(\d+))\.SSID$/', $caminho, $m)) {
                $base = $m[1];
                $ap = $m[2];
                foreach ($p as $c2 => $y) {
                    if (preg_match('/^Device\.WiFi\.AccessPoint\.(\d+)\.SSIDReference$/', $c2, $n) && rtrim((string) $y['v'], '.') === $base) {
                        $ap = $n[1];
                    }
                }
                $radio = rtrim((string) ($p[$base . '.LowerLayers']['v'] ?? ''), '.') ?: "Device.WiFi.Radio.$ap";
                $conectados = self::associados($p, "Device.WiFi.AccessPoint.$ap.AssociatedDevice", 'MACAddress', $nomes);
                $redes[$base] = [
                    'ssid' => (string) $x['v'],
                    'senha_path' => "Device.WiFi.AccessPoint.$ap.Security.KeyPassphrase",
                    'banda' => self::banda($p["$radio.OperatingFrequencyBand"]['v'] ?? ($p["$radio.OperatingStandards"]['v'] ?? ''), (int) $m[2], (string) $x['v']),
                    'ativa' => self::ligado($p[$base . '.Enable']['v'] ?? true),
                    'conectados' => $conectados,
                    'total' => max(count($conectados), (int) ($p["Device.WiFi.AccessPoint.$ap.AssociatedDeviceNumberOfEntries"]['v'] ?? 0)),
                ];
            }
        }

        // 2,4 GHz primeiro, depois 5 GHz
        uasort($redes, fn ($a, $b) => strcmp($a['banda'], $b['banda']));

        return $redes;
    }

    /**
     * Algumas ONTs (ex.: TP-Link XC220) aparecem no ACS com os dois modelos de dados, TR-098 e TR-181,
     * e só um deles continua sendo atualizado. Devolve a raiz parada (para ignorar), ou null.
     */
    public static function raizParada(array $p): ?string
    {
        $t = [];
        foreach (['InternetGatewayDevice', 'Device'] as $raiz) {
            $t[$raiz] = (string) ($p[$raiz . '.DeviceInfo.UpTime']['t'] ?? '');
        }

        if ($t['InternetGatewayDevice'] === '' || $t['Device'] === '' || $t['InternetGatewayDevice'] === $t['Device']) {
            return null;
        }

        return $t['InternetGatewayDevice'] > $t['Device'] ? 'Device' : 'InternetGatewayDevice';
    }

    /** Total de aparelhos conectados no Wi-Fi (redes ativas). */
    public static function totalConectados(array $redes): int
    {
        return array_sum(array_map(fn ($r) => $r['ativa'] ? $r['total'] : 0, $redes));
    }

    private static function ligado($v): bool
    {
        return !in_array(strtolower((string) $v), ['false', '0', 'disabled', ''], true);
    }

    /** MAC => nome do aparelho, da tabela de hosts da ONT. */
    private static function nomesHosts(array $p): array
    {
        $nomes = [];
        foreach ($p as $caminho => $x) {
            if (preg_match('/^((?:InternetGatewayDevice\.LANDevice\.\d+|Device)\.Hosts\.Host\.\d+)\.(MACAddress|PhysAddress)$/', $caminho, $m) && $x['v']) {
                $nome = trim((string) ($p[$m[1] . '.HostName']['v'] ?? ''));
                if ($nome !== '') {
                    $nomes[strtolower((string) $x['v'])] = $nome;
                }
            }
        }

        return $nomes;
    }

    /** Aparelhos ligados numa rede: [['mac', 'nome', 'sinal' (dBm)]] */
    private static function associados(array $p, string $prefixo, string $campoMac, array $nomes): array
    {
        $lista = [];
        $re = '/^' . preg_quote($prefixo, '/') . '\.(\d+)\.' . $campoMac . '$/';

        foreach ($p as $caminho => $x) {
            if (!preg_match($re, $caminho, $m) || (string) $x['v'] === '') {
                continue;
            }
            $b = $prefixo . '.' . $m[1];
            $sinal = null;
            foreach ($p as $c2 => $y) {
                if (str_starts_with($c2, $b . '.') && preg_match('/(SignalStrength|X_HW_RSSI|RSSI)$/i', $c2) && is_numeric($y['v']) && $y['v'] < 0) {
                    $sinal = (int) $y['v'];
                    break;
                }
            }
            $mac = strtolower((string) $x['v']);
            $lista[] = ['mac' => $mac, 'nome' => $nomes[$mac] ?? null, 'sinal' => $sinal];
        }

        return $lista;
    }

    /** Banda pela informação mais confiável que a ONT der. */
    private static function bandaRede(array $p, string $base, string $padrao, int $indice, string $ssid = ''): string
    {
        foreach ($p as $caminho => $x) {
            if (str_starts_with($caminho, $base . '.') && preg_match('/^' . preg_quote($base, '/') . '\.X_[A-Za-z0-9]+_(WLAN_)?(SupportedFrequencyBands|OperatingFrequencyBand|FrequencyBand|Band)$/', $caminho)) {
                $v = (string) $x['v'];
                if (str_contains($v, '2.4') || str_contains($v, '2,4')) {
                    return '2,4 GHz';
                }
                if (str_contains($v, '5')) {
                    return '5 GHz';
                }
            }
        }

        foreach (['.ChannelsInUse', '.Channel'] as $suf) {
            $canal = (int) ($p[$base . $suf]['v'] ?? 0);
            if ($canal >= 1 && $canal <= 14) {
                return '2,4 GHz';
            }
            if ($canal >= 32) {
                return '5 GHz';
            }
        }

        return self::banda($padrao, $indice, $ssid);
    }

    private static function banda(string $padrao, int $indice, string $ssid = ''): string
    {
        if (str_contains($padrao, '2.4') || str_contains($padrao, '2,4')) {
            return '2,4 GHz';
        }
        if (str_contains($padrao, '5') || preg_match('/\bac\b|\bax\b|\ba\b/i', $padrao)) {
            return '5 GHz';
        }
        if ($padrao !== '') {
            return '2,4 GHz';
        }

        // Sem informação da ONT: o nome da rede costuma dizer (ex.: "Casa 5G", "TP-Link_92E8_5G").
        if (preg_match('/(^|[^0-9a-z])5\s?g(hz)?([^a-z]|$)/i', $ssid)) {
            return '5 GHz';
        }

        return $indice >= 5 ? '5 GHz?' : '2,4 GHz?';
    }

    /** Caminho base da conexão PPPoE (o que tem Username; com mais de um, o lido mais recentemente). */
    public static function basePppoe(array $p): ?string
    {
        $achado = null;
        $melhor = null;

        foreach ($p as $caminho => $x) {
            if (preg_match('/^(InternetGatewayDevice\.WANDevice\.\d+\.WANConnectionDevice\.\d+\.WANPPPConnection\.\d+|Device\.PPP\.Interface\.\d+)\.Username$/', $caminho, $m)) {
                if ((string) $x['v'] !== '' && ($melhor === null || (string) ($x['t'] ?? '') > $melhor[0])) {
                    $melhor = [(string) ($x['t'] ?? ''), $m[1]];
                }
                $achado ??= $m[1];
            }
        }

        return $melhor[1] ?? $achado;
    }

    private static function ipValido($ip): bool
    {
        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $ip !== '0.0.0.0';
    }

    public static function extrair(array $doc): array
    {
        $p = self::achatar($doc);
        $id = $doc['_deviceId'] ?? [];
        $pppoe = self::basePppoe($p);

        // IP WAN: o da conexão PPPoE; senão outra WAN com IP de verdade (0.0.0.0 = conexão sem uso, como a de gerência/VLAN).
        $ip = null;
        foreach ($pppoe ? [$pppoe . '.ExternalIPAddress', $pppoe . '.IPCP.LocalIPAddress'] : [] as $c) {
            if (self::ipValido($p[$c]['v'] ?? null)) {
                $ip = $p[$c]['v'];
                break;
            }
        }
        if (!$ip) {
            foreach ($p as $c => $x) {
                if (preg_match('/(WANPPPConnection\.\d+\.ExternalIPAddress|^Device\.PPP\.Interface\.\d+\.IPCP\.LocalIPAddress)$/', $c) && self::ipValido($x['v'])) {
                    $ip = $x['v'];
                    break;
                }
            }
        }
        if (!$ip) {
            foreach ($p as $c => $x) {
                if (preg_match('/(WANIPConnection\.\d+\.ExternalIPAddress|^Device\.IP\.Interface\.\d+\.IPv4Address\.\d+\.IPAddress)$/', $c)
                    && self::ipValido($x['v']) && !preg_match('/^(192\.168\.|127\.|10\.0\.0\.)/', $x['v'])) {
                    $ip = $x['v'];
                    break;
                }
            }
        }

        return [
            'device_id' => (string) $doc['_id'],
            'serial' => $id['_SerialNumber'] ?? self::primeiro($p, '/DeviceInfo\.SerialNumber$/'),
            'fabricante' => $id['_Manufacturer'] ?? self::primeiro($p, '/DeviceInfo\.Manufacturer$/'),
            'modelo' => self::primeiro($p, '/^(InternetGatewayDevice|Device)\.DeviceInfo\.ModelName$/') ?? ($id['_ProductClass'] ?? null),
            'firmware' => self::primeiro($p, '/^(InternetGatewayDevice|Device)\.DeviceInfo\.SoftwareVersion$/'),
            'uptime' => is_numeric($u = self::primeiro($p, '/^(InternetGatewayDevice|Device)\.DeviceInfo\.UpTime$/')) ? (int) $u : null,
            'pppoe_usuario' => $pppoe ? (($p[$pppoe . '.Username']['v'] ?? null) ?: null) : null,
            'ip_wan' => $ip ?: null,
            'sinal_rx' => self::potencia($p, 'rx'),
            'sinal_tx' => self::potencia($p, 'tx'),
            'ssids' => mb_substr(implode(' | ', array_filter(array_column(array_filter(self::redesWifi($p), fn ($r) => $r['ativa']), 'ssid'))), 0, 500) ?: null,
            'ultimo_inform' => isset($doc['_lastInform']) ? Carbon::parse($doc['_lastInform']) : null,
        ];
    }

    // ------------------------------------------------------------ sincronização

    public function salvar(array $doc): Ont
    {
        $dados = self::extrair($doc);
        $ont = Ont::firstOrNew(['device_id' => $dados['device_id']]);
        $ont->fill(array_map(fn ($v) => is_string($v) ? mb_substr($v, 0, 191) : $v, $dados));

        // Liga ao cliente pelo usuário PPPoE (se não foi ligado à mão).
        if (!$ont->vinculo_manual && $ont->pppoe_usuario) {
            $ont->cliente_id = Pppoe::where('usuario', $ont->pppoe_usuario)->value('cliente_id') ?? $ont->cliente_id;
        }

        $ont->save();

        return $ont;
    }

    public function sincronizar(): array
    {
        $config = $this->config();
        $acs = $this->acs();
        $total = 0;

        try {
            for ($skip = 0; ; $skip += 100) {
                $lote = $acs->dispositivos([], $skip, 100);
                foreach ($lote as $doc) {
                    if (!empty($doc['_id'])) {
                        $this->salvar($doc);
                        $total++;
                    }
                }
                if (count($lote) < 100) {
                    break;
                }
            }
            $config->update(['sincronizado_em' => now(), 'ultimo_erro' => null]);
        } catch (Throwable $e) {
            $config->update(['ultimo_erro' => mb_substr($e->getMessage(), 0, 1000)]);
            throw $e;
        }

        return ['total' => $total, 'vinculadas' => Ont::whereNotNull('cliente_id')->count()];
    }

    public function sincronizarUma(Ont $ont): Ont
    {
        $doc = $this->acs()->dispositivo($ont->device_id);

        if (!$doc) {
            throw new RuntimeException('A ONT não está mais no GenieACS.');
        }

        return $this->salvar($doc);
    }

    public function documento(Ont $ont): array
    {
        return self::achatar($this->acs()->dispositivo($ont->device_id) ?? []);
    }

    // ------------------------------------------------------------ ações

    private function executar(Ont $ont, string $acao, string $detalhe, array $tarefa, ?string $usuario, array $antes = [], int $esperaMs = 15000): string
    {
        try {
            foreach ($antes as $t) {
                $this->acs()->tarefa($ont->device_id, $t, false); // fica na fila e roda na mesma conexão da última
            }
            $r = $this->acs()->tarefa($ont->device_id, $tarefa, true, $esperaMs);
        } catch (Throwable $e) {
            Tr069Acao::create(['ont_id' => $ont->id, 'acao' => $acao, 'detalhe' => $detalhe, 'resultado' => 'erro', 'erro' => mb_substr($e->getMessage(), 0, 1000), 'usuario' => $usuario]);
            throw $e;
        }

        Tr069Acao::create(['ont_id' => $ont->id, 'acao' => $acao, 'detalhe' => $detalhe, 'resultado' => $r, 'usuario' => $usuario]);

        if ($r === 'executada' && !in_array($acao, ['reiniciar', 'resetar'], true)) {
            try {
                $this->sincronizarUma($ont);
            } catch (Throwable) {
            }
        }

        return $r === 'executada' ? 'Feito na ONT.' : 'A ONT não respondeu agora: a ordem ficou na fila e será executada no próximo contato dela com o ACS.';
    }

    public function reiniciar(Ont $ont, ?string $usuario): string
    {
        return $this->executar($ont, 'reiniciar', 'Reiniciar', ['name' => 'reboot'], $usuario);
    }

    public function resetar(Ont $ont, ?string $usuario): string
    {
        return $this->executar($ont, 'resetar', 'Restaurar padrão de fábrica', ['name' => 'factoryReset'], $usuario);
    }

    public function atualizar(Ont $ont, ?string $usuario): string
    {
        // Ler a árvore inteira da ONT leva minutos (milhares de parâmetros); lê só o que a tela usa.
        $tr181 = str_starts_with((string) array_key_first($this->documento($ont)), 'Device');
        $objetos = $tr181
            ? ['Device.DeviceInfo', 'Device.Optical', 'Device.PPP', 'Device.IP.Interface', 'Device.Hosts', 'Device.WiFi']
            : ['InternetGatewayDevice.DeviceInfo', 'InternetGatewayDevice.WANDevice', 'InternetGatewayDevice.LANDevice.1.Hosts', 'InternetGatewayDevice.LANDevice.1.WLANConfiguration'];
        $tarefas = array_map(fn ($o) => ['name' => 'refreshObject', 'objectName' => $o], $objetos);
        $ultima = array_pop($tarefas);

        return $this->executar($ont, 'atualizar', 'Ler dados (sinal, Wi-Fi, aparelhos, PPPoE)', $ultima, $usuario, $tarefas, 30000);
    }

    public function wifi(Ont $ont, string $base, ?string $ssid, ?string $senha, ?string $usuario): string
    {
        $redes = self::redesWifi($this->documento($ont));

        if (!isset($redes[$base])) {
            throw new RuntimeException('Rede Wi-Fi não encontrada nesta ONT.');
        }

        $valores = [];
        if ($ssid !== null && $ssid !== '') {
            $valores[] = [$base . '.SSID', $ssid, 'xsd:string'];
        }
        if ($senha !== null && $senha !== '') {
            $valores[] = [$redes[$base]['senha_path'], $senha, 'xsd:string'];
        }
        if (!$valores) {
            throw new RuntimeException('Informe o nome ou a senha do Wi-Fi.');
        }

        $det = 'Wi-Fi ' . $redes[$base]['banda'] . ($ssid ? ': nome "' . $ssid . '"' : '') . ($senha ? ' + senha alterada' : '');

        return $this->executar($ont, 'wifi', $det, ['name' => 'setParameterValues', 'parameterValues' => $valores], $usuario);
    }

    public function pppoe(Ont $ont, string $user, string $senha, ?string $usuario): string
    {
        $base = self::basePppoe($this->documento($ont));

        if (!$base) {
            throw new RuntimeException('Não achei a conexão PPPoE nesta ONT (ela pode estar em modo bridge ou sem WAN PPPoE criada).');
        }

        return $this->executar($ont, 'pppoe', 'PPPoE: ' . $user, ['name' => 'setParameterValues', 'parameterValues' => [
            [$base . '.Username', $user, 'xsd:string'],
            [$base . '.Password', $senha, 'xsd:string'],
        ]], $usuario);
    }
}
