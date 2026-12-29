<?php

namespace App\Services\Olt;

use App\Models\Olt;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Conversa com a OLT. Por enquanto só o teste de conexão, e só por caminhos leves:
 * - SNMP (get de 3 valores padrão do sistema) e
 * - a página web (a mesma requisição que o navegador faz ao abrir).
 *
 * A linha de comando (Telnet/SSH) NÃO é tocada aqui: em uma Cianet real um login por Telnet
 * já derrubou a OLT (19/12/2026). Ela só será usada para ações, com teste combinado antes.
 */
class OltService
{
    private const SYS_DESCR = '.1.3.6.1.2.1.1.1.0';
    private const SYS_UPTIME = '.1.3.6.1.2.1.1.3.0';
    private const SYS_NAME = '.1.3.6.1.2.1.1.5.0';

    public function testar(Olt $olt): array
    {
        $r = [
            'snmp' => $this->testarSnmp($olt),
            'web' => $this->testarWeb($olt),
            'cli' => $olt->cli_tipo === 'nenhum'
                ? ['ok' => null, 'msg' => 'Não usado (só leitura).']
                : ['ok' => null, 'msg' => 'Não testado: a linha de comando só é usada nas ações, com teste combinado.'],
        ];

        $olt->forceFill([
            'teste_em' => now(),
            'teste_ok' => (bool) ($r['snmp']['ok'] ?? false),
            'teste_resultado' => $r,
        ])->save();

        return $r;
    }

    private function testarSnmp(Olt $olt): array
    {
        if (!extension_loaded('snmp')) {
            return ['ok' => false, 'msg' => 'O servidor está sem a extensão SNMP do PHP (php8.1-snmp).'];
        }
        if (!$olt->snmp_community) {
            return ['ok' => false, 'msg' => 'Informe a community SNMP no cadastro.'];
        }

        try {
            $versao = $olt->snmp_versao === '1' ? \SNMP::VERSION_1 : \SNMP::VERSION_2c;
            // timeout em microssegundos; 1 nova tentativa. Leve de propósito.
            $s = new \SNMP($versao, $olt->host . ':' . ($olt->snmp_porta ?: 161), $olt->snmp_community, 2_000_000, 1);
            $s->valueretrieval = SNMP_VALUE_PLAIN;
            $s->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;
            $s->exceptions_enabled = \SNMP::ERRNO_ANY;

            $v = $s->get([self::SYS_DESCR, self::SYS_UPTIME, self::SYS_NAME]);
            $s->close();

            $get = fn (string $oid) => $v[$oid] ?? $v[ltrim($oid, '.')] ?? null;
            $ticks = (int) $get(self::SYS_UPTIME);

            return [
                'ok' => true,
                'msg' => 'SNMP respondeu.',
                'descricao' => trim((string) $get(self::SYS_DESCR)),
                'nome' => trim((string) $get(self::SYS_NAME)),
                'ligada_ha' => $ticks > 0 ? self::duracao(intdiv($ticks, 100)) : null,
            ];
        } catch (Throwable $e) {
            $m = $e->getMessage();
            $dica = str_contains(strtolower($m), 'timeout') || str_contains(strtolower($m), 'no response')
                ? 'Sem resposta. Confira se o SNMP está ativado na OLT (Snmp Admin = enable), a community, e se o servidor chega no IP (VPN com a rede da OLT).'
                : $m;

            return ['ok' => false, 'msg' => $dica];
        }
    }

    private function testarWeb(Olt $olt): array
    {
        $url = $olt->urlWeb();
        if (!$url) {
            return ['ok' => null, 'msg' => 'Porta web não informada.'];
        }

        try {
            $resp = Http::timeout(6)->connectTimeout(4)->withoutRedirecting()->get($url);

            return ['ok' => $resp->status() < 500, 'msg' => 'Página respondeu (HTTP ' . $resp->status() . ').'];
        } catch (Throwable $e) {
            return ['ok' => false, 'msg' => 'Página não respondeu: o servidor não chega nesse IP/porta.'];
        }
    }

    /*
     * Cianet GPON (fabricada pela C-Data, enterprise 17409). Conferido em uma OLT real em 19/12/2026.
     * Índice da ONU: 0x01 00 <ifIndex da PON> <ONU ID>; a PON 1 é o ifIndex 7 (pon0/0/1).
     */
    private const CIANET = [
        'serial' => '.1.3.6.1.4.1.17409.2.8.4.1.1.3',
        'modelo' => '.1.3.6.1.4.1.17409.2.8.4.1.1.6',
        'status' => '.1.3.6.1.4.1.17409.2.8.4.1.1.7',     // 1 online, 2 offline
        'distancia' => '.1.3.6.1.4.1.17409.2.8.4.1.1.9',  // metros
        'rx' => '.1.3.6.1.4.1.17409.2.8.4.4.1.4',         // centésimos de dBm
        'tx' => '.1.3.6.1.4.1.17409.2.8.4.4.1.5',
        'temp' => '.1.3.6.1.4.1.17409.2.8.4.4.1.8',       // centésimos de °C
    ];

    private const IFINDEX_PON1 = 7;

    /** Lê todas as ONUs pelo SNMP (só leitura). Devolve ["pon-onu" => dados]. */
    public function lerOnus(Olt $olt): array
    {
        if (!Olt::temLeitura($olt->marca)) {
            throw new \RuntimeException('A leitura de ONUs ainda não está pronta para a marca ' . (Olt::MARCAS[$olt->marca] ?? $olt->marca) . '.');
        }
        if (!$olt->snmp_community) {
            throw new \RuntimeException('OLT sem community SNMP no cadastro.');
        }

        $versao = $olt->snmp_versao === '1' ? \SNMP::VERSION_1 : \SNMP::VERSION_2c;
        $s = new \SNMP($versao, $olt->host . ':' . ($olt->snmp_porta ?: 161), $olt->snmp_community, 3_000_000, 1);
        $s->valueretrieval = SNMP_VALUE_PLAIN;
        $s->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;
        $s->exceptions_enabled = \SNMP::ERRNO_ANY;
        $s->max_oids = 10;

        $col = [];
        foreach (self::CIANET as $nome => $oid) {
            $col[$nome] = [];
            foreach ($s->walk($oid, true, 10) as $sufixo => $valor) {
                $col[$nome][(int) explode('.', (string) $sufixo)[0]] = $valor; // tabela óptica tem ".0.0" no fim
            }
            usleep(200000); // devagar: a OLT é sensível
        }
        $s->close();

        $onus = [];
        foreach ($col['serial'] as $idx => $bruto) {
            $serial = self::serialCianet((string) $bruto);
            if ($serial === '') {
                continue;
            }
            $online = (string) ($col['status'][$idx] ?? '') === '1';
            $rx = $col['rx'][$idx] ?? null;
            $pon = (($idx >> 8) & 0xFF) - self::IFINDEX_PON1 + 1;
            $onus[$pon . '-' . ($idx & 0xFF)] = [
                'pon' => $pon,
                'onu' => $idx & 0xFF,
                'serial' => $serial,
                'modelo' => trim((string) ($col['modelo'][$idx] ?? '')) ?: null,
                'status' => $online ? 'online' : 'offline',
                'distancia_m' => $online ? ((int) ($col['distancia'][$idx] ?? 0) ?: null) : null,
                'sinal_rx' => $online && $rx !== null ? round((int) $rx / 100, 2) : null,
                'sinal_tx' => $online && isset($col['tx'][$idx]) ? round((int) $col['tx'][$idx] / 100, 2) : null,
                'temperatura' => $online && isset($col['temp'][$idx]) ? round((int) $col['temp'][$idx] / 100, 1) : null,
            ];
        }

        return $onus;
    }

    /** "HWTC" + 4 bytes em hex. A OLT manda 8 bytes crus (às vezes imprimíveis, às vezes não). */
    private static function serialCianet(string $b): string
    {
        $b = trim($b, "\"\r\n ");
        if (preg_match('/^([0-9A-Fa-f]{2} ){7}[0-9A-Fa-f]{2}$/', $b)) {
            $b = hex2bin(str_replace(' ', '', $b));
        }
        if (strlen($b) < 8) {
            return '';
        }

        return substr($b, 0, 4) . strtoupper(bin2hex(substr($b, 4, 4)));
    }

    /** Lê a OLT e grava em olt_onus: status, sinal, quando caiu/voltou, e liga ao cliente pelo serial do TR-069. */
    public function coletar(Olt $olt, bool $avisar = true): array
    {
        // Uma leitura por vez: duas juntas (tarefa de 5 em 5 min + clique na tela) e a OLT não responde nenhuma
        $lidas = \Illuminate\Support\Facades\Cache::lock('olt-leitura-' . $olt->id, 120)->block(20, fn () => $this->lerOnus($olt));
        $agora = now();

        // Serial do TR-069 (GenieACS) => cliente, para ligar sozinho
        $porSerialTr069 = [];
        foreach (\App\Models\Ont::whereNotNull('cliente_id')->get(['serial', 'cliente_id']) as $ont) {
            if ($s = \App\Models\OltOnu::normalizarSerial($ont->serial)) {
                $porSerialTr069[$s] = $ont->cliente_id;
            }
        }

        $existentes = \App\Models\OltOnu::where('olt_id', $olt->id)->get()->keyBy(fn ($o) => $o->pon . '-' . $o->onu);
        $primeiraLeitura = $existentes->isEmpty(); // na 1ª leitura tudo é "novo": não avisa
        $avisarLista = [];
        $novas = 0;
        $caidas = 0;

        foreach ($lidas as $chave => $d) {
            $serial = $d['serial'];
            $onu = $existentes[$chave] ?? new \App\Models\OltOnu(['olt_id' => $olt->id]);
            $trocou = $onu->exists && $onu->serial !== $serial;
            if ($trocou) {
                // outra ONU entrou nessa posição: começa do zero
                $onu->fill(['cliente_id' => null, 'vinculo_manual' => false, 'online_em' => null, 'offline_em' => null]);
            }
            if (!$primeiraLeitura && (!$onu->exists || $trocou)) {
                $onu->nova_em = $agora;
                $onu->nova_ok_em = null;
                $avisarLista[] = $d;
            }
            $antes = $onu->exists ? $onu->status : null;

            $onu->fill($d);
            $onu->lida_em = $agora;
            if ($d['status'] === 'online' && $antes !== null && $antes !== 'online') { // só quando muda (na 1ª leitura não se sabe desde quando)
                $onu->online_em = $agora;
            }
            if ($d['status'] === 'offline' && $antes === 'online') {
                $onu->offline_em = $agora;
                $caidas++;
            }
            if (!$onu->vinculo_manual && isset($porSerialTr069[$serial])) {
                $onu->cliente_id = $porSerialTr069[$serial];
            }
            if (!$onu->exists) {
                $novas++;
            }
            $onu->save();
        }

        // Saíram da OLT (apagadas lá): some da lista
        $removidas = 0;
        foreach ($existentes as $chave => $o) {
            if (!isset($lidas[$chave])) {
                $o->delete();
                $removidas++;
            }
        }

        if ($avisarLista && $avisar) {
            $this->avisarNovas($olt, $avisarLista);
        }

        return ['total' => count($lidas), 'novas' => $novas, 'caidas' => $caidas, 'removidas' => $removidas];
    }

    /** Aviso (Telegram/e-mail, conforme Configurações): ONU nova apareceu na OLT, lembrando o perfil certo da PON. */
    private function avisarNovas(Olt $olt, array $lista): void
    {
        $linhas = array_map(function ($d) use ($olt) {
            $sinal = $d['sinal_rx'] !== null ? ' · sinal ' . number_format($d['sinal_rx'], 2, ',', '') . ' dBm' : ' · offline';
            return "• PON {$d['pon']} ONU {$d['onu']}: {$d['serial']}" . ($d['modelo'] ? " ({$d['modelo']})" : '') . $sinal
                . "\n   liberar com o perfil " . $olt->perfilDaPon($d['pon']);
        }, $lista);

        try {
            \App\Support\Avisos::enviar('onu_nova', 'ONU nova na ' . $olt->nome, "🆕 ONU nova na {$olt->nome}\n" . implode("\n", $linhas)
                . "\n\nNo site: OLTs → ONUs (marque \"já liberei\" depois de trocar o perfil na OLT).");
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('olt: aviso de ONU nova não foi enviado: ' . $e->getMessage());
        }
    }

    public static function duracao(int $seg): string
    {
        $d = intdiv($seg, 86400);
        $h = intdiv($seg % 86400, 3600);
        $m = intdiv($seg % 3600, 60);

        return ($d ? $d . ' dia(s) ' : '') . $h . 'h ' . $m . 'min';
    }
}
