<?php

namespace App\Services;

use App\Models\CgnatRegra;
use App\Models\Conexao;
use App\Models\ConexaoBusca;
use App\Models\ConexaoConsumo;
use App\Models\Mikrotik;
use App\Models\Pppoe;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Registro de conexões dos clientes (quem estava com qual IP, quando) e consumo por hora.
 *
 * O RB avisa o sistema (script do perfil PPP e um agendador de 5 min) em POST /mk/evento:
 *   corpo texto, uma informação por linha "chave=valor"; na lista, uma linha por cliente:
 *   L|login|ipv4|uptime|mac|bytes_baixados|bytes_enviados|prefixos_ipv6
 * Data e hora são as do servidor quando o aviso chega (UTC no banco, Brasília na tela).
 */
class ConexaoService
{
    public const TZ = 'America/Sao_Paulo';

    /** Lista do RB considerada "atrasada" depois disso (para avisar na tela). */
    public const LISTA_MINUTOS = 5;

    // ------------------------------------------------------------ autenticação do RB

    public static function gerarToken(Mikrotik $mk): string
    {
        $token = bin2hex(random_bytes(24));
        $mk->forceFill(['token_evento' => encrypt($token)])->save();

        return $token;
    }

    public static function tokenDe(Mikrotik $mk): ?string
    {
        try {
            return $mk->token_evento ? decrypt($mk->token_evento) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function mikrotikPorToken(?string $token): ?Mikrotik
    {
        $token = trim((string) $token);
        if (strlen($token) < 32) {
            return null;
        }

        foreach (Mikrotik::whereNotNull('token_evento')->get() as $mk) {
            $t = self::tokenDe($mk);
            if ($t !== null && hash_equals($t, $token)) {
                return $mk;
            }
        }

        return null;
    }

    /** Scripts prontos para o RB (RouterOS 6.45+ / 7). */
    public static function scriptsRb(string $url, string $token): array
    {
        $cab = ":local url \"{$url}\"\n:local tk \"X-Token: {$token},Content-Type: text/plain\"\n";

        $up = $cab . <<<'RSC'
:local ifname [/interface get $interface name]
:local addr $"remote-address"
:local mac $"caller-id"
:log info ("PPPOE-UP user=" . $user . " ipv4=" . $addr . " interface=" . $ifname)
:do { /tool fetch url=($url . "?acao=up") http-method=post http-header-field=$tk http-data=("login=" . $user . "\nipv4=" . $addr . "\nmac=" . $mac . "\ninterface=" . $ifname) keep-result=no } on-error={ :log warning ("provyra: falha ao avisar conexao de " . $user) }
:delay 3s
:foreach b in=[/ipv6 dhcp-server binding find where server=$ifname and status="bound"] do={
  :local p [/ipv6 dhcp-server binding get $b address]
  :log info ("IPV6-PD user=" . $user . " prefix=" . $p . " interface=" . $ifname)
  :do { /tool fetch url=($url . "?acao=ipv6") http-method=post http-header-field=$tk http-data=("login=" . $user . "\nprefixo=" . $p) keep-result=no } on-error={}
}
RSC;

        $down = $cab . <<<'RSC'
:local rx ""
:local tx ""
:do { :set rx [/interface get $interface rx-byte]; :set tx [/interface get $interface tx-byte] } on-error={}
:log info ("PPPOE-DOWN user=" . $user . " ipv4=" . $"remote-address")
:do { /tool fetch url=($url . "?acao=down") http-method=post http-header-field=$tk http-data=("login=" . $user . "\nipv4=" . $"remote-address" . "\ndown=" . $tx . "\nup=" . $rx) keep-result=no } on-error={ :log warning ("provyra: falha ao avisar queda de " . $user) }
RSC;

        $lista = $cab . <<<'RSC'
:local corpo "lista=1\n"
:foreach a in=[/ppp active find where service="pppoe"] do={
  :local u [/ppp active get $a name]
  :local ip [/ppp active get $a address]
  :local up [/ppp active get $a uptime]
  :local mac [/ppp active get $a caller-id]
  :local ifn ("<pppoe-" . $u . ">")
  :local rx ""
  :local tx ""
  :local v6 ""
  :do { :local i [/interface find where name=$ifn]; :set rx [/interface get $i rx-byte]; :set tx [/interface get $i tx-byte] } on-error={}
  :do { :foreach b in=[/ipv6 dhcp-server binding find where server=$ifn and status="bound"] do={ :set v6 ($v6 . [/ipv6 dhcp-server binding get $b address] . " ") } } on-error={}
  :set corpo ($corpo . "L|" . $u . "|" . $ip . "|" . $up . "|" . $mac . "|" . $tx . "|" . $rx . "|" . $v6 . "\n")
}
:do { /tool fetch url=($url . "?acao=lista") http-method=post http-header-field=$tk http-data=$corpo keep-result=no } on-error={ :log warning "provyra: falha ao mandar a lista" }
RSC;

        $agendador = "/system scheduler add name=provyra-lista interval=5m start-time=startup on-event=provyra-lista policy=read,write,policy,test";

        return compact('up', 'down', 'lista', 'agendador');
    }

    // ------------------------------------------------------------ recebimento

    /** Lê o corpo "chave=valor" (uma por linha) e as linhas "L|..." da lista. */
    public static function lerCorpo(string $corpo): array
    {
        $dados = [];
        $lista = [];

        foreach (preg_split('/\r\n|\r|\n|;;/', $corpo) as $linha) {
            $linha = trim($linha);
            if ($linha === '') {
                continue;
            }
            if (str_starts_with($linha, 'L|')) {
                $c = explode('|', $linha);
                $lista[] = [
                    'login' => trim($c[1] ?? ''),
                    'ipv4' => trim($c[2] ?? ''),
                    'uptime' => self::segundos($c[3] ?? ''),
                    'mac' => trim($c[4] ?? ''),
                    'down' => self::numero($c[5] ?? null),
                    'up' => self::numero($c[6] ?? null),
                    'ipv6' => trim($c[7] ?? ''),
                ];
            } elseif (str_contains($linha, '=')) {
                [$k, $v] = explode('=', $linha, 2);
                $dados[strtolower(trim($k))] = trim($v);
            }
        }

        return [$dados, $lista];
    }

    public function receber(Mikrotik $mk, string $acao, array $d, array $lista, ?Carbon $agora = null): string
    {
        $agora ??= now();

        $res = match ($acao) {
            'up' => $this->conectou($mk, $d, $agora),
            'down' => $this->desconectou($mk, $d, $agora),
            'ipv6' => $this->ipv6($mk, $d, $agora),
            'lista' => $this->lista($mk, $lista, $agora),
            default => throw new RuntimeException('Ação desconhecida: ' . $acao),
        };

        $mk->forceFill($acao === 'lista' ? ['ultima_lista_em' => $agora] : ['ultimo_evento_em' => $agora])->save();

        return $res;
    }

    private function conectou(Mikrotik $mk, array $d, Carbon $agora): string
    {
        $login = $this->login($d);
        $ipv4 = $this->ipv4($d['ipv4'] ?? '');

        return DB::transaction(function () use ($mk, $d, $login, $ipv4, $agora) {
            $aberta = $this->aberta($mk, $login);

            // Aviso repetido da mesma conexão (ex.: o script rodou duas vezes)
            if ($aberta && $aberta->ipv4 === $ipv4 && $aberta->inicio->gt($agora->copy()->subMinute())) {
                $aberta->update(['ultima_vista' => $agora, 'mac' => $this->mac($d) ?? $aberta->mac]);

                return 'repetido';
            }

            if ($aberta) {
                $aberta->update(['fim' => $agora, 'fim_motivo' => 'nova_sessao']);
            }
            $this->liberarIp($mk, $login, $ipv4, $agora);

            Conexao::create([
                'mikrotik_id' => $mk->id,
                'login' => $login,
                'cliente_id' => $this->clienteDo($login),
                'ipv4' => $ipv4,
                'ipv6_prefixo' => $this->prefixos($d['ipv6'] ?? '') ?: null,
                'mac' => $this->mac($d),
                'interface' => mb_substr($d['interface'] ?? '', 0, 120) ?: null,
                'inicio' => $agora,
                'ultima_vista' => $agora,
                'origem' => 'evento',
            ]);

            return 'conectou';
        });
    }

    private function desconectou(Mikrotik $mk, array $d, Carbon $agora): string
    {
        $login = $this->login($d);

        return DB::transaction(function () use ($mk, $d, $login, $agora) {
            $aberta = $this->aberta($mk, $login);
            if (!$aberta) {
                return 'sem conexão aberta';
            }

            $this->somarContadores($aberta, self::numero($d['down'] ?? null), self::numero($d['up'] ?? null), $agora, true);
            $aberta->fill(['fim' => $agora, 'fim_motivo' => 'desconectou', 'ultima_vista' => $agora])->save();

            return 'desconectou';
        });
    }

    private function ipv6(Mikrotik $mk, array $d, Carbon $agora): string
    {
        $login = $this->login($d);
        $novos = $this->prefixos($d['prefixo'] ?? ($d['ipv6'] ?? ''));
        if ($novos === '') {
            throw new RuntimeException('Prefixo IPv6 inválido.');
        }

        return DB::transaction(function () use ($mk, $login, $novos, $agora) {
            $aberta = $this->aberta($mk, $login);
            if (!$aberta) {
                // IPv6 chegou antes / sem o aviso de conexão: abre pela informação que tem
                $aberta = Conexao::create(['mikrotik_id' => $mk->id, 'login' => $login, 'cliente_id' => $this->clienteDo($login),
                    'inicio' => $agora, 'ultima_vista' => $agora, 'origem' => 'evento']);
            }
            $aberta->update(['ipv6_prefixo' => $this->juntarPrefixos($aberta->ipv6_prefixo, $novos), 'ultima_vista' => $agora]);

            return 'ipv6';
        });
    }

    /** Lista de quem está online (a cada 5 min): corrige o histórico e soma o consumo. */
    private function lista(Mikrotik $mk, array $lista, Carbon $agora): string
    {
        $vistos = [];
        $novas = 0;

        foreach ($lista as $item) {
            if ($item['login'] === '' || mb_strlen($item['login']) > 100) {
                continue;
            }
            $vistos[$item['login']] = true;

            DB::transaction(function () use ($mk, $item, $agora, &$novas) {
                $ipv4 = $this->ipv4($item['ipv4']);
                $aberta = $this->aberta($mk, $item['login']);

                if ($aberta && $ipv4 && $aberta->ipv4 && $aberta->ipv4 !== $ipv4) {
                    // Trocou de IP sem o aviso de desconexão chegar
                    $aberta->update(['fim' => $this->inicioPeloUptime($agora, $item['uptime']) ?? $agora, 'fim_motivo' => 'nova_sessao']);
                    $aberta = null;
                }

                if (!$aberta) {
                    $this->liberarIp($mk, $item['login'], $ipv4, $agora);
                    $aberta = Conexao::create([
                        'mikrotik_id' => $mk->id,
                        'login' => $item['login'],
                        'cliente_id' => $this->clienteDo($item['login']),
                        'ipv4' => $ipv4,
                        'mac' => $this->mac(['mac' => $item['mac']]),
                        'inicio' => $this->inicioPeloUptime($agora, $item['uptime']) ?? $agora,
                        'ultima_vista' => $agora,
                        'origem' => 'lista',
                        // consumo anterior a este momento não é jogado na hora atual
                        'contador_down' => $item['down'] ?? 0,
                        'contador_up' => $item['up'] ?? 0,
                    ]);
                    $novas++;
                } else {
                    $this->somarContadores($aberta, $item['down'], $item['up'], $agora, false);
                    $aberta->ultima_vista = $agora;
                    if (!$aberta->mac && $item['mac']) {
                        $aberta->mac = $this->mac(['mac' => $item['mac']]);
                    }
                }

                if ($item['ipv6'] !== '' && ($p = $this->prefixos($item['ipv6'])) !== '') {
                    $aberta->ipv6_prefixo = $this->juntarPrefixos($aberta->ipv6_prefixo, $p);
                }
                $aberta->save();
            });
        }

        // Quem estava aberto e não está mais na lista caiu (o aviso de queda se perdeu).
        // Conexões abertas há menos de 2 min ficam (o aviso pode ter chegado depois da lista ser montada).
        $fechadas = Conexao::where('mikrotik_id', $mk->id)->whereNull('fim')
            ->where('inicio', '<', $agora->copy()->subMinutes(2))
            ->when($vistos, fn ($q) => $q->whereNotIn('login', array_map('strval', array_keys($vistos))))  // login só com números vira int na chave
            ->update(['fim' => $agora, 'fim_motivo' => 'sumiu']);

        return count($lista) . " online, {$novas} nova(s), {$fechadas} encerrada(s)";
    }

    // ------------------------------------------------------------ auxiliares

    private function aberta(Mikrotik $mk, string $login): ?Conexao
    {
        return Conexao::where('mikrotik_id', $mk->id)->where('login', $login)->whereNull('fim')
            ->orderByDesc('inicio')->lockForUpdate()->first();
    }

    /** Se o IP estava com outro login, a conexão antiga acabou. */
    private function liberarIp(Mikrotik $mk, string $login, ?string $ipv4, Carbon $agora): void
    {
        if ($ipv4) {
            Conexao::where('mikrotik_id', $mk->id)->where('ipv4', $ipv4)->where('login', '!=', $login)->whereNull('fim')
                ->update(['fim' => $agora, 'fim_motivo' => 'ip_reutilizado']);
        }
    }

    private function somarContadores(Conexao $c, ?int $down, ?int $up, Carbon $agora, bool $salvar): void
    {
        $dDown = $down === null ? 0 : ($down >= $c->contador_down ? $down - $c->contador_down : $down);
        $dUp = $up === null ? 0 : ($up >= $c->contador_up ? $up - $c->contador_up : $up);

        if ($down !== null) {
            $c->contador_down = $down;
        }
        if ($up !== null) {
            $c->contador_up = $up;
        }
        $c->bytes_down += $dDown;
        $c->bytes_up += $dUp;

        if ($dDown > 0 || $dUp > 0) {
            $hora = $agora->copy()->startOfHour()->format('Y-m-d H:i:s');
            DB::statement(
                'INSERT INTO conexao_consumos (login, cliente_id, hora, bytes_down, bytes_up) VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE bytes_down = bytes_down + VALUES(bytes_down), bytes_up = bytes_up + VALUES(bytes_up),
                 cliente_id = COALESCE(VALUES(cliente_id), cliente_id)',
                [$c->login, $c->cliente_id, $hora, $dDown, $dUp]
            );
        }

        if ($salvar) {
            $c->save();
        }
    }

    private function inicioPeloUptime(Carbon $agora, ?int $seg): ?Carbon
    {
        return $seg !== null && $seg >= 0 && $seg < 400 * 86400 ? $agora->copy()->subSeconds($seg) : null;
    }

    private function login(array $d): string
    {
        $login = trim((string) ($d['login'] ?? ($d['user'] ?? '')));
        if ($login === '' || mb_strlen($login) > 100) {
            throw new RuntimeException('Login inválido.');
        }

        return $login;
    }

    private function clienteDo(string $login): ?int
    {
        return Pppoe::where('usuario', $login)->value('cliente_id');
    }

    private function ipv4(?string $ip): ?string
    {
        $ip = trim((string) $ip);

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $ip : null;
    }

    private function mac(array $d): ?string
    {
        $mac = strtoupper(trim((string) ($d['mac'] ?? '')));

        return preg_match('/^([0-9A-F]{2}[:-]){5}[0-9A-F]{2}$/', $mac) ? str_replace('-', ':', $mac) : null;
    }

    /** Aceita "2804:..::/56" (um ou vários, separados por vírgula/espaço); devolve só os válidos. */
    private function prefixos(string $texto): string
    {
        $ok = [];
        foreach (preg_split('/[\s,]+/', $texto) as $p) {
            if (preg_match('#^([0-9a-fA-F:]+)/(\d{1,3})$#', $p, $m) && filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && (int) $m[2] <= 128) {
                $ok[] = strtolower(inet_ntop(inet_pton($m[1]))) . '/' . (int) $m[2];
            } elseif (filter_var($p, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                $ok[] = strtolower(inet_ntop(inet_pton($p))) . '/128';
            }
        }

        return implode(',', array_unique($ok));
    }

    private function juntarPrefixos(?string $atual, string $novos): string
    {
        $todos = array_filter(array_unique(array_merge(explode(',', (string) $atual), explode(',', $novos))));

        return mb_substr(implode(',', $todos), 0, 200);
    }

    public static function numero($v): ?int
    {
        $v = trim((string) $v);

        return ctype_digit($v) ? (int) $v : null;
    }

    /** Uptime do RouterOS: "1w2d03:04:05", "2d03:04:05", "03:04:05", "1d2h3m4s", "45s"... */
    public static function segundos($txt): ?int
    {
        $txt = strtolower(trim((string) $txt));
        if ($txt === '') {
            return null;
        }
        if (ctype_digit($txt)) {
            return (int) $txt;
        }

        $s = 0;
        $achou = false;
        if (preg_match('/(\d+):(\d{2}):(\d{2})$/', $txt, $m)) {
            $s += $m[1] * 3600 + $m[2] * 60 + $m[3];
            $txt = substr($txt, 0, -strlen($m[0]));
            $achou = true;
        }
        foreach (['w' => 604800, 'd' => 86400, 'h' => 3600, 'm' => 60, 's' => 1] as $u => $mult) {
            if (preg_match('/(\d+)' . $u . '/', $txt, $m)) {
                $s += $m[1] * $mult;
                $achou = true;
            }
        }

        return $achou ? $s : null;
    }

    // ------------------------------------------------------------ "quem era?"

    /**
     * @param string $ip      IPv4 público (com porta), IPv4 privado, ou IPv6
     * @param string $quando  data/hora no horário de Brasília (Y-m-d H:i[:s])
     */
    public function quemEra(string $ip, ?int $porta, string $quando, int $toleranciaMin = 0): array
    {
        $ip = trim($ip);
        try {
            $t = Carbon::parse($quando, self::TZ)->utc();
        } catch (Throwable) {
            throw new RuntimeException('Data/hora inválida.');
        }
        $de = $t->copy()->subMinutes($toleranciaMin);
        $ate = $t->copy()->addMinutes($toleranciaMin);

        $r = ['ip' => $ip, 'porta' => $porta, 'quando' => $t, 'tipo' => null, 'privado' => null, 'regra' => null, 'portas' => null, 'via' => null, 'excecao' => null, 'conexoes' => collect(), 'avisos' => []];

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $r['tipo'] = 'IPv6';
            $alvo = inet_pton($ip);
            $r['conexoes'] = $this->sobrepostas($de, $ate)->whereNotNull('ipv6_prefixo')->get()
                ->filter(function ($c) use ($alvo) {
                    foreach (explode(',', $c->ipv6_prefixo) as $p) {
                        if (self::ipv6Contem($p, $alvo)) {
                            return true;
                        }
                    }

                    return false;
                })->values();
        } elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $privado = !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) || self::cgnatCompartilhado($ip);

            if ($privado) {
                $r['tipo'] = 'IPv4 privado';
                $r['privado'] = $ip;
            } else {
                $r['tipo'] = 'IPv4 público';
                $nat = app(NatService::class)->resolver($ip, $porta, $t);
                $r['privado'] = $nat['privado'];
                $r['regra'] = $nat['regra'];
                $r['portas'] = $nat['portas'];
                $r['via'] = $nat['via'];
                $r['excecao'] = $nat['excecao'];
                if ($nat['via'] === 'direto') {
                    $r['avisos'][] = 'Este IP público não estava no CGNAT nem como IP fixo nesse horário. Procurando cliente que recebeu esse IP direto no PPPoE.';
                } elseif ($nat['excecao']) {
                    $r['avisos'][] = ($nat['via'] === 'porta' ? 'Porta redirecionada: ' : 'IP fixo: ') . app(NatService::class)->rotulo($nat['excecao'])
                        . ' (cadastrado em ' . ($nat['excecao']->vigente_de?->copy()->timezone(self::TZ)->format('d/m/Y H:i') ?? '-') . ').';
                }
            }

            $r['conexoes'] = $this->sobrepostas($de, $ate)->where('ipv4', $r['privado'])->get();
        } else {
            throw new RuntimeException('IP inválido.');
        }

        if ($r['conexoes']->count() > 1) {
            $r['avisos'][] = 'Mais de uma conexão usou esse endereço no período. Confira os horários de início e fim de cada uma.';
        }
        foreach ($r['conexoes'] as $c) {
            if (!$c->fim && $c->ultima_vista->lt($t)) {
                $r['avisos'][] = "A conexão de {$c->login} não tem fim registrado e o último sinal dela foi em "
                    . $c->ultima_vista->copy()->timezone(self::TZ)->format('d/m/Y H:i') . ' (antes do horário pesquisado).';
            }
        }

        return $r;
    }

    private function sobrepostas(Carbon $de, Carbon $ate)
    {
        return Conexao::with('cliente')
            ->where('inicio', '<=', $ate)
            ->where(fn ($q) => $q->whereNull('fim')->orWhere('fim', '>=', $de))
            ->orderBy('inicio');
    }

    public static function cgnatCompartilhado(string $ip): bool
    {
        $n = ip2long($ip);

        return $n !== false && ($n & 0xFFC00000) === (ip2long('100.64.0.0') & 0xFFC00000); // 100.64.0.0/10
    }

    public static function ipv6Contem(string $prefixo, string $alvoBin): bool
    {
        if (!preg_match('#^(.+)/(\d+)$#', $prefixo, $m) || ($rede = @inet_pton($m[1])) === false || strlen($rede) !== 16) {
            return false;
        }
        $bits = (int) $m[2];
        $bytes = intdiv($bits, 8);
        if (strncmp($rede, $alvoBin, $bytes) !== 0) {
            return false;
        }
        $resto = $bits % 8;
        if ($resto === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $resto)) & 0xFF;

        return (ord($rede[$bytes]) & $mask) === (ord($alvoBin[$bytes]) & $mask);
    }

    public static function registrarBusca(?object $usuario, ?string $ipOrigem, array $consulta, string $resultado): void
    {
        ConexaoBusca::create([
            'user_id' => $usuario->id ?? null,
            'user_nome' => $usuario->name ?? ($usuario->nome ?? null),
            'ip' => $ipOrigem,
            'consulta' => json_encode($consulta, JSON_UNESCAPED_UNICODE),
            'resultado' => mb_substr($resultado, 0, 2000),
        ]);
    }

    // ------------------------------------------------------------ consumo

    /** Consumo por dia (últimos N dias) ou por hora (num dia), em bytes. Datas no horário de Brasília. */
    public function consumo(?string $login, ?int $clienteId, string $modo, ?string $dia = null, int $dias = 30): array
    {
        $q = ConexaoConsumo::query()
            ->when($login, fn ($x) => $x->where('login', $login))
            ->when($clienteId, fn ($x) => $x->where('cliente_id', $clienteId));

        $tz = self::TZ;
        $barras = [];

        if ($modo === 'hora') {
            $d = Carbon::parse($dia ?: now($tz)->toDateString(), $tz)->startOfDay();
            for ($h = 0; $h < 24; $h++) {
                $barras[$d->copy()->addHours($h)->format('H') . 'h'] = [0, 0];
            }
            $linhas = (clone $q)->whereBetween('hora', [$d->copy()->utc(), $d->copy()->endOfDay()->utc()])->get();
            foreach ($linhas as $l) {
                $k = $l->hora->copy()->timezone($tz)->format('H') . 'h';
                $barras[$k][0] += $l->bytes_down;
                $barras[$k][1] += $l->bytes_up;
            }
        } else {
            $ini = now($tz)->startOfDay()->subDays($dias - 1);
            for ($i = 0; $i < $dias; $i++) {
                $barras[$ini->copy()->addDays($i)->format('d/m')] = [0, 0];
            }
            $linhas = (clone $q)->where('hora', '>=', $ini->copy()->utc())->get();
            foreach ($linhas as $l) {
                $k = $l->hora->copy()->timezone($tz)->format('d/m');
                if (isset($barras[$k])) {
                    $barras[$k][0] += $l->bytes_down;
                    $barras[$k][1] += $l->bytes_up;
                }
            }
        }

        return $barras;
    }

    public static function bytes(int|float $b): string
    {
        foreach (['B', 'KB', 'MB', 'GB', 'TB'] as $i => $u) {
            if ($b < 1024 ** ($i + 1) || $u === 'TB') {
                return number_format($b / 1024 ** $i, $i >= 3 ? 2 : ($i ? 1 : 0), ',', '.') . ' ' . $u;
            }
        }

        return (string) $b;
    }
}
