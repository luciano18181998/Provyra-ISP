<?php

namespace App\Services\Vpn;

use App\Models\Mikrotik;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RouterOS\Client;
use RouterOS\Query;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * VPN entre esta VPS (servidor) e as RBs MikroTik (clientes): WireGuard, L2TP/IPsec, SSTP e OpenVPN.
 * O servidor é mexido só pelo /usr/local/sbin/provyra-wg (via sudo), que valida tudo.
 */
class VpnService
{
    public const HELPER = '/usr/local/sbin/provyra-wg';
    public const GRUPO_API = 'provyra-api';
    public const REDES_PADRAO = '10.64.0.0/10, 100.64.0.0/10';

    /** tipo => [nome, versões do RouterOS, interface na RB, descrição] */
    public const TIPOS = [
        'wireguard' => ['WireGuard', 'RouterOS 7', 'wg-provyra', 'Mais rápido e mais simples. Recomendado para RouterOS 7.'],
        'l2tp' => ['L2TP/IPsec', 'RouterOS 6 e 7', 'l2tp-provyra', 'Funciona em qualquer versão. Usa as portas UDP 500, 4500 e 1701.'],
        'sstp' => ['SSTP', 'RouterOS 6 e 7', 'sstp-provyra', 'Passa por quase qualquer rede (TCP, parece um site seguro). Porta TCP 4443.'],
        'openvpn' => ['OpenVPN', 'RouterOS 6 e 7', 'ovpn-provyra', 'Clássico, por TCP. Porta TCP 1194.'],
    ];

    private function helper(string $cmd, ?string $entrada = null): array
    {
        if (!is_file(self::HELPER)) {
            throw new RuntimeException('O servidor de VPN não está instalado nesta máquina.');
        }

        $p = new Process(['sudo', '-n', self::HELPER, $cmd]);
        $p->setTimeout(20);
        if ($entrada !== null) {
            $p->setInput($entrada);
        }
        $p->run();

        $r = json_decode(trim($p->getOutput()), true);
        if (!is_array($r)) {
            throw new RuntimeException('Servidor de VPN não respondeu: ' . Str::limit(trim($p->getErrorOutput() ?: $p->getOutput()), 200));
        }
        if (isset($r['erro'])) {
            throw new RuntimeException($r['erro']);
        }

        return $r;
    }

    public function servidor(): array
    {
        return Cache::remember('vpn_servidor', 600, fn () => $this->helper('info'));
    }

    /** Dados do servidor para um tipo: porta, ip, rede (+ chave_publica / ipsec_psk) */
    public function tipo(string $tipo): array
    {
        return $this->servidor()['tipos'][$tipo] ?? throw new RuntimeException("Tipo de VPN desconhecido: $tipo");
    }

    public function instalado(): bool
    {
        try {
            $this->servidor();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** Endereço que a RB usa para chegar na VPS. */
    public function endpoint(): string
    {
        return env('WG_ENDPOINT') ?: (parse_url((string) config('app.url'), PHP_URL_HOST) ?: request()->getHost());
    }

    /** [privada, pública] em base64, no formato do WireGuard (X25519). */
    public static function gerarChaves(): array
    {
        $priv = random_bytes(32);
        $priv[0] = chr(ord($priv[0]) & 248);
        $priv[31] = chr((ord($priv[31]) & 127) | 64);

        return [base64_encode($priv), base64_encode(sodium_crypto_scalarmult_base($priv))];
    }

    private static function naRede(string $ip, string $rede): bool
    {
        [$base, $bits] = explode('/', $rede);
        $mask = -1 << (32 - (int) $bits);

        return (ip2long($ip) & $mask) === (ip2long($base) & $mask);
    }

    public function proximoIp(Mikrotik $rb, string $tipo): string
    {
        $t = $this->tipo($tipo);
        if ($rb->vpn_ip && self::naRede($rb->vpn_ip, $t['rede'])) {
            return $rb->vpn_ip;
        }

        [$rede, $bits] = explode('/', $t['rede']);
        $usados = Mikrotik::whereNotNull('vpn_ip')->where('id', '!=', $rb->id)->pluck('vpn_ip')->all();
        $usados[] = $t['ip'];
        $base = ip2long($rede);
        $total = 2 ** (32 - (int) $bits);

        for ($i = 2; $i < $total - 1; $i++) {
            $ip = long2ip($base + $i);
            if (!in_array($ip, $usados, true)) {
                return $ip;
            }
        }

        throw new RuntimeException('Acabaram os IPs da rede da VPN.');
    }

    /** Manda para o servidor a lista de todas as RBs com VPN. */
    public function sincronizar(): void
    {
        $lista = Mikrotik::whereNotNull('vpn_tipo')->whereNotNull('vpn_ip')->get()
            ->map(fn ($m) => array_filter([
                'tipo' => $m->vpn_tipo,
                'nome' => $m->nome,
                'ip' => $m->vpn_ip,
                'redes' => $m->redesVpn(),
                'chave' => $m->vpn_tipo === 'wireguard' ? $m->vpn_chave_publica : null,
                'usuario' => $m->vpn_tipo !== 'wireguard' ? $m->vpn_usuario : null,
                'senha' => $m->vpn_tipo !== 'wireguard' ? $m->vpn_senha : null,
            ], fn ($v) => $v !== null))
            ->values()->all();

        $this->helper('sync', json_encode($lista));
    }

    /** O túnel da RB está ligado agora? [bool, mensagem] */
    public function ligado(Mikrotik $rb): array
    {
        $st = $this->helper('status');

        if ($rb->vpn_tipo === 'wireguard') {
            foreach ($st['wireguard'] as $p) {
                if ($p['chave'] === $rb->vpn_chave_publica) {
                    $seg = $p['ultimo_contato'] ? time() - $p['ultimo_contato'] : null;
                    if ($seg !== null && $seg <= 180) {
                        return [true, ''];
                    }

                    return [false, $seg === null ? 'Aguardando a RB conectar. Cole o script no terminal da RB.' : 'A RB não fala pela VPN há ' . intdiv($seg, 60) . ' min.'];
                }
            }

            return [false, 'Aguardando a RB conectar. Cole o script no terminal da RB.'];
        }

        $lista = $rb->vpn_tipo === 'openvpn' ? $st['openvpn'] : $st['ppp'];
        foreach ($lista as $s) {
            if ($s['usuario'] === $rb->vpn_usuario) {
                return [true, ''];
            }
        }

        return [false, 'Aguardando a RB conectar. Cole o script no terminal da RB (a ' . self::TIPOS[$rb->vpn_tipo][0] . ' pode levar até 1 minuto para subir).'];
    }

    /**
     * Prepara a RB: gera IP e credenciais da VPN, libera no servidor e devolve o script para colar no terminal.
     * $modo: 'novo' cria usuário da API na RB; 'existente' usa um usuário que já existe.
     */
    public function preparar(Mikrotik $rb, string $tipo, string $modo, string $usuario, ?string $senha, string $redes): string
    {
        $mesmoTipo = $rb->vpn_tipo === $tipo;
        $ip = $this->proximoIp($rb, $tipo);

        $dados = ['vpn_tipo' => $tipo, 'vpn_ip' => $ip, 'vpn_redes' => $redes];
        if ($tipo === 'wireguard') {
            [$priv, $pub] = $mesmoTipo && $rb->vpn_chave_privada ? [$rb->vpn_chave_privada, $rb->vpn_chave_publica] : self::gerarChaves();
            $dados += ['vpn_chave_privada' => $priv, 'vpn_chave_publica' => $pub, 'vpn_usuario' => null, 'vpn_senha' => null];
        } else {
            $dados += [
                'vpn_chave_privada' => null, 'vpn_chave_publica' => null,
                'vpn_usuario' => 'provyra-rb' . $rb->id,
                'vpn_senha' => $mesmoTipo && $rb->vpn_senha ? $rb->vpn_senha : Str::random(24),
            ];
        }

        if ($modo === 'novo') {
            $senha = Str::random(24);
        }
        $dados['vpn_pendente'] = ['modo' => $modo, 'usuario' => $usuario, 'senha' => $senha];

        $antes = $rb->only(array_keys($dados));
        $rb->update($dados);

        try {
            $this->sincronizar();
        } catch (Throwable $e) {
            $rb->update($antes);
            throw $e;
        }

        return $this->script($rb->fresh(), $modo, $usuario, (string) $senha);
    }

    private static function q($v): string
    {
        return '"' . addcslashes((string) $v, "\"\\\$") . '"';
    }

    private static function comentario(string $tipo): string
    {
        return $tipo === 'wireguard' ? 'provyra-vpn' : 'provyra-vpn-' . $tipo;
    }

    public function script(Mikrotik $rb, string $modo, string $usuario, string $senha): string
    {
        $tipo = $rb->vpn_tipo;
        $t = $this->tipo($tipo);
        $c = self::comentario($tipo);
        $if = self::TIPOS[$tipo][2];
        $srv = $t['ip'];
        $porta = (int) ($rb->porta ?: 8728);
        $host = self::q($this->endpoint());
        $q = fn ($v) => self::q($v);

        $l = [];
        $l[] = '# Provyra - VPN ' . self::TIPOS[$tipo][0] . ' para "' . preg_replace('/[^\w .-]/u', '', $rb->nome) . '" (' . self::TIPOS[$tipo][1] . ')';
        $l[] = '# Cole tudo no Winbox > New Terminal. Pode colar de novo sem problema: refaz do zero.';
        $l[] = '{';
        $l[] = ':put "Provyra: configurando a VPN ' . self::TIPOS[$tipo][0] . '..."';
        $l[] = "/ip firewall filter remove [find comment=\"$c\"]";

        if ($tipo === 'wireguard') {
            $bits = explode('/', $t['rede'])[1];
            $l[] = "/interface wireguard peers remove [find comment=\"$c\"]";
            $l[] = "/interface wireguard remove [find name=\"$if\"]";
            $l[] = "/ip address remove [find comment=\"$c\"]";
            $l[] = "/interface wireguard add name=$if mtu=1420 private-key=" . $q($rb->vpn_chave_privada) . " comment=\"$c\"";
            $l[] = "/interface wireguard peers add interface=$if public-key=" . $q($t['chave_publica'])
                . " endpoint-address=$host endpoint-port=" . (int) $t['porta']
                . " allowed-address=$srv/32 persistent-keepalive=25s comment=\"$c\"";
            $l[] = "/ip address add address={$rb->vpn_ip}/$bits interface=$if comment=\"$c\"";
        } elseif ($tipo === 'l2tp') {
            $l[] = "/interface l2tp-client remove [find name=\"$if\"]";
            $l[] = "/interface l2tp-client add name=$if connect-to=$host user=" . $q($rb->vpn_usuario) . ' password=' . $q($rb->vpn_senha)
                . ' use-ipsec=yes ipsec-secret=' . $q($t['ipsec_psk']) . " allow=mschap2 add-default-route=no disabled=no comment=\"$c\"";
        } elseif ($tipo === 'sstp') {
            $l[] = "/interface sstp-client remove [find name=\"$if\"]";
            $l[] = "/interface sstp-client add name=$if connect-to=$host port=" . (int) $t['porta'] . ' user=' . $q($rb->vpn_usuario) . ' password=' . $q($rb->vpn_senha)
                . " authentication=mschap2 verify-server-certificate=no add-default-route=no disabled=no comment=\"$c\"";
        } else { // openvpn: o nome das cifras e o protocol mudaram entre as versões do RouterOS
            $comum = "name=$if connect-to=$host port=" . (int) $t['porta'] . ' user=' . $q($rb->vpn_usuario) . ' password=' . $q($rb->vpn_senha)
                . " mode=ip auth=sha1 certificate=none verify-server-certificate=no add-default-route=no disabled=no comment=\"$c\"";
            $l[] = "/interface ovpn-client remove [find name=\"$if\"]";
            $l[] = ":do { /interface ovpn-client add $comum protocol=tcp cipher=aes256-gcm } on-error={ :do { /interface ovpn-client add $comum protocol=tcp cipher=aes256-cbc } on-error={ /interface ovpn-client add $comum cipher=aes256 } }";
        }

        // firewall: só o servidor da VPN entra (API e acesso às ONTs); vai antes das regras que bloqueiam
        $l[] = ':local p [:pick [/ip firewall filter find dynamic=no] 0]';
        foreach ([
            "chain=input in-interface=$if src-address=$srv action=accept",
            "chain=forward in-interface=$if src-address=$srv action=accept",
            "chain=forward out-interface=$if dst-address=$srv action=accept",
        ] as $regra) {
            $l[] = ":if ([:len \$p] > 0) do={ /ip firewall filter add $regra comment=\"$c\" place-before=\$p } else={ /ip firewall filter add $regra comment=\"$c\" }";
        }

        // API: liga e libera o servidor da VPN no "Available From" (RouterOS 7.20+ chama available-from; antes, address)
        $ipS = "$srv/32";
        $l[] = ':local s [/ip service find name="api"]';
        $l[] = ':do { :set s [/ip service find name="api" dynamic=no] } on-error={}';
        $l[] = "/ip service set \$s disabled=no port=$porta";
        $l[] = ":do { :local a [/ip service get \$s available-from]; :if ([:len \$a] > 0 && [:len [:find [:tostr \$a] \"$ipS\"]] = 0) do={ /ip service set \$s available-from=(\$a, \"$ipS\") } } on-error={ :do { :local a [/ip service get \$s address]; :if ([:len \$a] > 0 && [:len [:find [:tostr \$a] \"$ipS\"]] = 0) do={ /ip service set \$s address=(\$a, \"$ipS\") } } on-error={ :put \"Provyra: confira em IP > Services > api se o Available From libera $ipS\" } }";

        if ($modo === 'novo') {
            $g = self::GRUPO_API;
            $l[] = ":if ([:len [/user group find name=\"$g\"]] = 0) do={ /user group add name=\"$g\" policy=read,write,api,test,sensitive comment=\"provyra-vpn\" }";
            $l[] = '/user remove [find name=' . $q($usuario) . ']';
            $l[] = '/user add name=' . $q($usuario) . ' password=' . $q($senha) . " group=\"$g\" address=$ipS comment=\"$c\"";
        }

        $l[] = ':put "Provyra: VPN configurada. Volte para o site e aguarde a confirmacao."';
        $l[] = '}';

        return implode("\n", $l);
    }

    /** Script que desfaz tudo na RB. */
    public function scriptRemover(Mikrotik $rb): string
    {
        $tipo = $rb->vpn_tipo;
        $c = self::comentario($tipo);
        $if = self::TIPOS[$tipo][2];
        $l = ['# Provyra - remover a VPN ' . self::TIPOS[$tipo][0] . ' desta RB', '{'];

        if ($tipo === 'wireguard') {
            $l[] = "/interface wireguard peers remove [find comment=\"$c\"]";
            $l[] = "/interface wireguard remove [find name=\"$if\"]";
            $l[] = "/ip address remove [find comment=\"$c\"]";
        } else {
            $menu = ['l2tp' => 'l2tp-client', 'sstp' => 'sstp-client', 'openvpn' => 'ovpn-client'][$tipo];
            $l[] = "/interface $menu remove [find name=\"$if\"]";
        }
        $l[] = "/ip firewall filter remove [find comment=\"$c\"]";
        $l[] = "/user remove [find comment=\"$c\"]";
        $l[] = ':put "Provyra: VPN removida."';
        $l[] = '}';

        return implode("\n", $l);
    }

    /**
     * Confere o túnel. Quando ele sobe e a API responde pelo IP da VPN, troca o cadastro da RB para a VPN.
     * @return array ['estado' => sem_vpn|aguardando|tunel_sem_api|conectada, 'mensagem' => ...]
     */
    public function conferir(Mikrotik $rb): array
    {
        if (!$rb->vpn_tipo || !$rb->vpn_ip) {
            return ['estado' => 'sem_vpn', 'mensagem' => 'VPN não configurada.'];
        }

        [$ok, $msg] = $this->ligado($rb);
        if (!$ok) {
            return ['estado' => 'aguardando', 'mensagem' => $msg];
        }

        $pend = $rb->vpn_pendente;
        $usuario = $pend['usuario'] ?? $rb->usuario;
        $senha = $pend['senha'] ?? $rb->senha;

        try {
            $api = new Client(['host' => $rb->vpn_ip, 'user' => $usuario, 'pass' => (string) $senha, 'port' => (int) ($rb->porta ?: 8728), 'timeout' => 5, 'attempts' => 1, 'socket_timeout' => 10]);
            $ident = $api->query(new Query('/system/identity/print'))->read()[0]['name'] ?? '?';
        } catch (Throwable $e) {
            return ['estado' => 'tunel_sem_api', 'mensagem' => 'Túnel ligado, mas a API da RB não aceitou o acesso pelo IP ' . $rb->vpn_ip . ': ' . Str::limit($e->getMessage(), 150)
                . '. Confira em IP > Services > api se o "Available From" libera ' . $this->tipo($rb->vpn_tipo)['ip'] . '.'];
        }

        if ($pend || $rb->ip !== $rb->vpn_ip) {
            $rb->update([
                'vpn_ip_antigo' => $rb->ip !== $rb->vpn_ip && !str_starts_with((string) $rb->ip, '10.255.') ? $rb->ip : $rb->vpn_ip_antigo,
                'ip' => $rb->vpn_ip,
                'usuario' => $usuario,
                'senha' => $senha,
                'vpn_pendente' => null,
                'vpn_conectada_em' => now(),
            ]);
        }

        return ['estado' => 'conectada', 'mensagem' => 'VPN ' . self::TIPOS[$rb->vpn_tipo][0] . " conectada! RB \"$ident\" respondendo pelo IP {$rb->vpn_ip}. O cadastro já usa a VPN."];
    }

    /** Tira a RB da VPN no servidor e volta o cadastro para o IP antigo. */
    public function remover(Mikrotik $rb): void
    {
        $rb->update([
            'ip' => $rb->ip === $rb->vpn_ip && $rb->vpn_ip_antigo ? $rb->vpn_ip_antigo : $rb->ip,
            'vpn_tipo' => null, 'vpn_ip' => null, 'vpn_chave_privada' => null, 'vpn_chave_publica' => null,
            'vpn_usuario' => null, 'vpn_senha' => null, 'vpn_pendente' => null, 'vpn_conectada_em' => null,
        ]);
        $this->sincronizar();
    }
}
