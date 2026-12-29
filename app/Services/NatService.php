<?php

namespace App\Services;

use App\Models\CgnatRegra;
use App\Models\NatExcecao;
use App\Models\Pppoe;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * NAT do provedor, editado pelo site:
 *  - regras de CGNAT (PBA determinístico: IP público + bloco de portas por IP privado)
 *  - IP público fixo de um cliente (1:1 com IP privado, ou o IP público direto no PPPoE)
 *  - redirecionamento de portas (IP público:porta -> IP privado do cliente)
 * Nada é apagado: alterar = encerrar a regra antiga e começar uma nova (o "Quem era?" usa a que valia na hora).
 */
class NatService
{
    public const COMENTARIO = 'provyra';

    // ------------------------------------------------------------ CGNAT

    public function salvarRegra(array $d, ?CgnatRegra $antiga, ?string $usuario): CgnatRegra
    {
        $d = [
            'ip_publico' => $this->ipPublico($d['ip_publico'] ?? ''),
            'privado_inicio' => $this->ipPrivado($d['privado_inicio'] ?? '', 'IP privado inicial'),
            'passo' => $this->inteiro($d['passo'] ?? 1, 1, 256, 'Passo'),
            'quantidade' => $this->inteiro($d['quantidade'] ?? 0, 1, 4096, 'Quantidade de IPs privados'),
            'porta_inicio' => $this->inteiro($d['porta_inicio'] ?? 1024, 1, 65535, 'Porta inicial'),
            'portas_por_ip' => $this->inteiro($d['portas_por_ip'] ?? 0, 1, 64512, 'Portas por IP'),
            'observacao' => mb_substr(trim((string) ($d['observacao'] ?? '')), 0, 200) ?: null,
        ];

        $nova = new CgnatRegra($d);
        if ($nova->portaFim() > 65535) {
            throw new RuntimeException('Não cabe: ' . $d['quantidade'] . ' IPs × ' . $d['portas_por_ip'] . ' portas a partir da ' . $d['porta_inicio']
                . ' passa de 65535. Máximo de portas por IP com essa quantidade: ' . intdiv(65536 - $d['porta_inicio'], $d['quantidade']) . '.');
        }
        $ultimo = ip2long($d['privado_inicio']) + ($d['quantidade'] - 1) * $d['passo'];
        if (!$this->ehPrivado(long2ip($ultimo))) {
            throw new RuntimeException('A faixa de IPs privados sai da rede privada (último IP: ' . long2ip($ultimo) . ').');
        }

        $this->conflitosRegra($nova, $antiga?->id);

        return DB::transaction(function () use ($nova, $antiga, $usuario) {
            $agora = now();
            if ($antiga) {
                $antiga->update(['vigente_ate' => $agora, 'alterado_por' => $usuario]);
            }
            $nova->fill(['vigente_de' => $agora, 'alterado_por' => $usuario])->save();

            return $nova;
        });
    }

    public function encerrarRegra(CgnatRegra $r, ?string $usuario): void
    {
        $r->update(['vigente_ate' => now(), 'alterado_por' => $usuario]);
    }

    private function conflitosRegra(CgnatRegra $nova, ?int $ignorar): void
    {
        $privNovos = array_flip($nova->privados());

        foreach (CgnatRegra::vigente()->when($ignorar, fn ($q) => $q->where('id', '!=', $ignorar))->get() as $r) {
            if ($r->ip_publico === $nova->ip_publico && $r->porta_inicio <= $nova->portaFim() && $nova->porta_inicio <= $r->portaFim()) {
                throw new RuntimeException("As portas {$nova->porta_inicio}–{$nova->portaFim()} do {$nova->ip_publico} já são usadas por outra regra ({$r->porta_inicio}–{$r->portaFim()}).");
            }
            foreach ($r->privados() as $p) {
                if (isset($privNovos[$p])) {
                    throw new RuntimeException("O IP privado {$p} já está em outra regra (do IP público {$r->ip_publico}).");
                }
            }
        }

        foreach (NatExcecao::vigente()->get() as $e) {
            if ($e->tipo === 'fixo' && $e->ip_publico === $nova->ip_publico) {
                throw new RuntimeException("O {$nova->ip_publico} é IP fixo do login {$e->login}. Não pode entrar no CGNAT.");
            }
            if ($e->ip_privado && isset($privNovos[$e->ip_privado])) {
                throw new RuntimeException("O IP privado {$e->ip_privado} está reservado ({$this->rotulo($e)}).");
            }
            if ($e->tipo === 'porta' && $e->ip_publico === $nova->ip_publico && $e->porta_ini <= $nova->portaFim() && $nova->porta_inicio <= $e->porta_fim) {
                throw new RuntimeException("As portas {$e->porta_ini}–{$e->porta_fim} do {$e->ip_publico} estão redirecionadas ({$this->rotulo($e)}). Comece o CGNAT depois delas.");
            }
        }
    }

    // ------------------------------------------------------------ IP fixo / redirecionamento

    public function salvarExcecao(array $d, ?NatExcecao $antiga, ?string $usuario): NatExcecao
    {
        $tipo = ($d['tipo'] ?? '') === 'porta' ? 'porta' : 'fixo';
        $login = trim((string) ($d['login'] ?? ''));
        if ($login !== '' && !preg_match('/^[A-Za-z0-9._@\-]{1,100}$/', $login)) {
            throw new RuntimeException('Login PPPoE com caractere não permitido.');
        }
        if ($tipo === 'fixo' && $login === '') {
            throw new RuntimeException('Informe o login PPPoE do cliente que vai receber o IP fixo.');
        }

        $e = new NatExcecao([
            'tipo' => $tipo,
            'login' => $login ?: null,
            'cliente_id' => $login ? Pppoe::where('usuario', $login)->value('cliente_id') : null,
            'ip_publico' => $this->ipPublico($d['ip_publico'] ?? ''),
            'ip_privado' => trim((string) ($d['ip_privado'] ?? '')) !== '' ? $this->ipPrivado($d['ip_privado'], 'IP privado') : null,
            'observacao' => mb_substr(trim((string) ($d['observacao'] ?? '')), 0, 200) ?: null,
        ]);

        if ($tipo === 'porta') {
            if (!$e->ip_privado) {
                throw new RuntimeException('Redirecionamento precisa do IP privado do cliente (deixe esse IP fixo no PPPoE dele).');
            }
            $e->protocolo = in_array($d['protocolo'] ?? '', ['tcp', 'udp', 'tcp+udp'], true) ? $d['protocolo'] : 'tcp+udp';
            $e->porta_ini = $this->inteiro($d['porta_ini'] ?? 0, 1, 65535, 'Porta');
            $e->porta_fim = trim((string) ($d['porta_fim'] ?? '')) !== '' ? $this->inteiro($d['porta_fim'], $e->porta_ini, 65535, 'Porta final') : $e->porta_ini;
            $e->porta_interna = trim((string) ($d['porta_interna'] ?? '')) !== '' ? $this->inteiro($d['porta_interna'], 1, 65535, 'Porta interna') : null;
            if ($e->porta_interna && $e->porta_fim !== $e->porta_ini) {
                throw new RuntimeException('Porta interna diferente só para uma porta (não para faixa).');
            }
        }

        $this->conflitosExcecao($e, $antiga?->id);

        return DB::transaction(function () use ($e, $antiga, $usuario) {
            $agora = now();
            if ($antiga) {
                $antiga->update(['vigente_ate' => $agora, 'alterado_por' => $usuario]);
            }
            $e->fill(['vigente_de' => $agora, 'alterado_por' => $usuario])->save();

            return $e;
        });
    }

    public function encerrarExcecao(NatExcecao $e, ?string $usuario): void
    {
        $e->update(['vigente_ate' => now(), 'alterado_por' => $usuario]);
    }

    private function conflitosExcecao(NatExcecao $e, ?int $ignorar): void
    {
        foreach (CgnatRegra::vigente()->get() as $r) {
            if ($e->tipo === 'fixo' && $r->ip_publico === $e->ip_publico) {
                throw new RuntimeException("O {$e->ip_publico} está no CGNAT. Para IP fixo use um IP público fora do CGNAT (ou encerre a regra dele antes).");
            }
            if ($e->ip_privado && in_array($e->ip_privado, $r->privados(), true)) {
                throw new RuntimeException("O IP privado {$e->ip_privado} faz parte do CGNAT (do {$r->ip_publico}). Escolha um IP privado fora das regras do CGNAT.");
            }
            if ($e->tipo === 'porta' && $r->ip_publico === $e->ip_publico && $e->porta_ini <= $r->portaFim() && $r->porta_inicio <= $e->porta_fim) {
                throw new RuntimeException("As portas {$r->porta_inicio}–{$r->portaFim()} do {$e->ip_publico} são do CGNAT. Use portas abaixo de {$r->porta_inicio} ou outro IP público.");
            }
        }

        foreach (NatExcecao::vigente()->when($ignorar, fn ($q) => $q->where('id', '!=', $ignorar))->get() as $o) {
            if ($e->tipo === 'fixo' && $o->tipo === 'fixo' && ($o->ip_publico === $e->ip_publico)) {
                throw new RuntimeException("O {$e->ip_publico} já é IP fixo de {$o->login}.");
            }
            if ($e->tipo === 'fixo' && $o->tipo === 'fixo' && $o->login === $e->login) {
                throw new RuntimeException("O login {$e->login} já tem IP fixo ({$o->ip_publico}). Encerre o antigo ou edite.");
            }
            if ($e->tipo === 'porta' && $o->tipo === 'fixo' && $o->ip_publico === $e->ip_publico) {
                throw new RuntimeException("O {$e->ip_publico} é IP fixo de {$o->login}: todas as portas já vão para ele.");
            }
            if ($e->tipo === 'fixo' && $o->tipo === 'porta' && $o->ip_publico === $e->ip_publico) {
                throw new RuntimeException("O {$e->ip_publico} tem portas redirecionadas ({$this->rotulo($o)}). Encerre antes.");
            }
            if ($e->ip_privado && $o->ip_privado === $e->ip_privado && $o->login && $e->login && $o->login !== $e->login) {
                throw new RuntimeException("O IP privado {$e->ip_privado} já é de {$o->login}.");
            }
            if ($e->tipo === 'porta' && $o->tipo === 'porta' && $o->ip_publico === $e->ip_publico
                && $e->porta_ini <= $o->porta_fim && $o->porta_ini <= $e->porta_fim
                && ($e->protocolo === 'tcp+udp' || $o->protocolo === 'tcp+udp' || $e->protocolo === $o->protocolo)) {
                throw new RuntimeException("A porta {$e->porta_ini}" . ($e->porta_fim !== $e->porta_ini ? "–{$e->porta_fim}" : '') . " do {$e->ip_publico} já está redirecionada ({$this->rotulo($o)}).");
            }
        }
    }

    public function rotulo(NatExcecao $e): string
    {
        if ($e->tipo === 'fixo') {
            return "IP fixo {$e->ip_publico}" . ($e->ip_privado ? " ↔ {$e->ip_privado}" : ' direto no PPPoE') . ($e->login ? " ({$e->login})" : '');
        }

        return "{$e->ip_publico}:{$e->porta_ini}" . ($e->porta_fim !== $e->porta_ini ? "-{$e->porta_fim}" : '') . " {$e->protocolo} → {$e->ip_privado}"
            . ($e->porta_interna ? ":{$e->porta_interna}" : '') . ($e->login ? " ({$e->login})" : '');
    }

    // ------------------------------------------------------------ "quem era?": IP público + porta + hora -> IP privado

    /** @return array{privado:?string, via:string, regra:?CgnatRegra, excecao:?NatExcecao, portas:?array} */
    public function resolver(string $publico, ?int $porta, Carbon $t): array
    {
        $r = ['privado' => null, 'via' => 'direto', 'regra' => null, 'excecao' => null, 'portas' => null];

        if ($porta !== null) {
            $fw = NatExcecao::vigente($t)->where('tipo', 'porta')->where('ip_publico', $publico)
                ->where('porta_ini', '<=', $porta)->where('porta_fim', '>=', $porta)->first();
            if ($fw) {
                return ['privado' => $fw->ip_privado, 'via' => 'porta', 'regra' => null, 'excecao' => $fw, 'portas' => [$fw->porta_ini, $fw->porta_fim]];
            }
        }

        $fixo = NatExcecao::vigente($t)->where('tipo', 'fixo')->where('ip_publico', $publico)->first();
        if ($fixo) {
            return ['privado' => $fixo->ip_privado ?? $publico, 'via' => 'fixo', 'regra' => null, 'excecao' => $fixo, 'portas' => null];
        }

        $regras = CgnatRegra::vigente($t)->where('ip_publico', $publico)->get();
        if ($regras->isNotEmpty()) {
            if ($porta === null) {
                throw new RuntimeException('Este IP público é de CGNAT: informe também a PORTA de origem (sem ela não dá para saber qual cliente era).');
            }
            foreach ($regras as $regra) {
                if ($p = $regra->privadoDaPorta($porta)) {
                    return ['privado' => $p, 'via' => 'cgnat', 'regra' => $regra, 'excecao' => null, 'portas' => $regra->portasDoPrivado($p)];
                }
            }
            throw new RuntimeException("A porta {$porta} não pertence a nenhum bloco do IP {$publico} nesse horário (as portas de clientes começam em " . $regras->min('porta_inicio') . ').');
        }

        $r['privado'] = $publico;

        return $r;
    }

    // ------------------------------------------------------------ script do RB

    public function script(): string
    {
        $c = self::COMENTARIO;
        $regras = CgnatRegra::vigente()->orderBy('ip_publico')->orderBy('porta_inicio')->get();
        $exc = NatExcecao::vigente()->orderBy('tipo')->orderBy('ip_publico')->get();
        $l = [];

        $l[] = '# NAT gerado pelo Provyra em ' . now(ConexaoService::TZ)->format('d/m/Y H:i') . ' (horário de Brasília)';
        $l[] = '# Apaga SÓ as regras com comentário "' . $c . '" e cria de novo. Regras suas sem esse comentário não são tocadas.';
        $l[] = '# As regras são criadas no FIM da lista de NAT: se houver um masquerade/src-nat seu ANTES delas, ele pega o tráfego primeiro.';
        $l[] = ':log info "' . $c . ': aplicando NAT (' . $regras->count() . ' regra(s) de CGNAT, ' . $exc->count() . ' excecao(oes))"';
        $l[] = '/ip firewall nat remove [find where comment~"^' . $c . '"]';
        $l[] = '/ip firewall nat';

        foreach ($exc->where('tipo', 'porta') as $e) {
            foreach ($e->protocolo === 'tcp+udp' ? ['tcp', 'udp'] : [$e->protocolo] as $proto) {
                $portas = $e->porta_ini . ($e->porta_fim !== $e->porta_ini ? '-' . $e->porta_fim : '');
                $l[] = "add chain=dstnat dst-address={$e->ip_publico} protocol={$proto} dst-port={$portas} action=dst-nat to-addresses={$e->ip_privado}"
                    . ($e->porta_interna ? " to-ports={$e->porta_interna}" : '') . ' comment="' . $this->comentario('porta', $e) . '"';
            }
        }

        foreach ($exc->where('tipo', 'fixo')->whereNotNull('ip_privado') as $e) {
            $l[] = "add chain=srcnat src-address={$e->ip_privado} action=src-nat to-addresses={$e->ip_publico} comment=\"" . $this->comentario('fixo', $e) . '"';
            $l[] = "add chain=dstnat dst-address={$e->ip_publico} action=dst-nat to-addresses={$e->ip_privado} comment=\"" . $this->comentario('fixo', $e) . '"';
        }

        // CGNAT: um "jump" por /24 para o RB não testar centenas de regras em toda conexão nova
        $porRede = [];
        foreach ($regras as $r) {
            foreach ($r->privados() as $p) {
                [$a, $b, $cc] = explode('.', $p);
                $porRede["$a.$b.$cc"][] = [$p, $r->ip_publico, $r->portasDoPrivado($p)];
            }
        }
        ksort($porRede, SORT_NATURAL);
        foreach ($porRede as $rede => $itens) {
            $cadeia = $c . '-' . str_replace('.', '-', $rede);
            $l[] = "add chain=srcnat src-address={$rede}.0/24 action=jump jump-target={$cadeia} comment=\"{$c} cgnat\"";
            usort($itens, fn ($x, $y) => ip2long($x[0]) <=> ip2long($y[0]));
            foreach ($itens as [$priv, $pub, [$pi, $pf]]) {
                $l[] = "add chain={$cadeia} src-address={$priv} protocol=tcp action=src-nat to-addresses={$pub} to-ports={$pi}-{$pf} comment=\"{$c} cgnat\"";
                $l[] = "add chain={$cadeia} src-address={$priv} protocol=udp action=src-nat to-addresses={$pub} to-ports={$pi}-{$pf} comment=\"{$c} cgnat\"";
                $l[] = "add chain={$cadeia} src-address={$priv} action=src-nat to-addresses={$pub} comment=\"{$c} cgnat\"";
            }
        }

        // IP fixo: deixa o IP no cadastro PPPoE do RB (vale na próxima conexão do cliente)
        foreach ($exc->where('tipo', 'fixo') as $e) {
            $ip = $e->ip_privado ?? $e->ip_publico;
            $l[] = ":do { /ppp secret set [find where name=\"{$e->login}\"] remote-address={$ip} } on-error={ :log warning \"{$c}: login {$e->login} nao encontrado em /ppp secret\" }";
        }
        foreach ($exc->where('tipo', 'porta')->whereNotNull('login') as $e) {
            $l[] = ":do { /ppp secret set [find where name=\"{$e->login}\"] remote-address={$e->ip_privado} } on-error={ :log warning \"{$c}: login {$e->login} nao encontrado em /ppp secret\" }";
        }

        $l[] = ':log info "' . $c . ': NAT aplicado"';

        return implode("\n", $l) . "\n";
    }

    private function comentario(string $tipo, NatExcecao $e): string
    {
        return self::COMENTARIO . ' ' . $tipo . ' ' . preg_replace('/[^A-Za-z0-9._@\-]/', '', (string) ($e->login ?? '')) . ' #' . $e->id;
    }

    // ------------------------------------------------------------ validações

    private function ipPublico(string $ip): string
    {
        $ip = trim($ip);
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || $this->ehPrivado($ip)) {
            throw new RuntimeException("IP público inválido: {$ip}");
        }

        return $ip;
    }

    private function ipPrivado(string $ip, string $campo): string
    {
        $ip = trim($ip);
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || !$this->ehPrivado($ip)) {
            throw new RuntimeException("{$campo} inválido (precisa ser 10.x, 172.16–31.x, 192.168.x ou 100.64–127.x): {$ip}");
        }

        return $ip;
    }

    private function ehPrivado(string $ip): bool
    {
        return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) || ConexaoService::cgnatCompartilhado($ip);
    }

    private function inteiro($v, int $min, int $max, string $campo): int
    {
        if (!is_numeric($v) || (int) $v != $v || $v < $min || $v > $max) {
            throw new RuntimeException("{$campo}: use um número de {$min} a {$max}.");
        }

        return (int) $v;
    }
}
