<?php

namespace App\Services\Olt;

use App\Models\OltOnu;

/**
 * Buscar (autofind), liberar (ont add) e excluir (ont delete) ONU na OLT Cianet por Telnet.
 *
 * O formato do autofind foi conferido na OLT real em 28/12/2026 (blocos Frame/Slot, Port, Ont SN). O de
 * "show ont info" AINDA NÃO FOI VISTO. Exige que o total informado pela OLT bata com o que foi lido. Na dúvida para e mostra a resposta bruta.
 * Apagar: só excluir(), uma posição por vez, só ONU offline, conferindo o serial antes e a PON inteira depois.
 * "ont delete PON POSIÇÃO" foi confirmado na OLT real em 28/12/2026.
 */
class CianetTelnet
{
    private const SERIAL = '(?<![0-9A-Z])(?:[0-9A-F]{16}|[0-9A-Z]{4}-?[0-9A-F]{8})(?![0-9A-Z])';
    private const ERRO = '/\b(unknown|invalid|incomplete|error|fail(ed|ure)?|denied|refused|not (exist|support)\w*|already)\b|^\s*%/im';
    private const POSICOES = 128;

    public function __construct(private TelnetSessao $s)
    {
    }

    /** 12 caracteres (4 letras/números + 8 hex), com ou sem hífen, ou 16 hex equivalentes. null = inválido. */
    public static function serial(?string $texto): ?string
    {
        $t = strtoupper(trim((string) $texto));
        if (preg_match('/^[0-9A-Z]{4}-[0-9A-F]{8}$/D', $t)) {
            $t = str_replace('-', '', $t);
        }
        $t = (string) OltOnu::normalizarSerial($t);

        return preg_match('/^[0-9A-Z]{4}[0-9A-F]{8}$/D', $t) ? $t : null;
    }

    /**
     * livres = PON => menor posição livre (null se não deu para ler as posições).
     *
     * @return array{onus: array<int, array{pon:int, serial:string}>, livres: array<int, ?int>, resposta: string}
     */
    public function buscar(): array
    {
        try {
            $this->s->entrar();
            $this->semErro('config');

            $onus = $this->autofind();
            $livres = [];
            foreach (array_unique(array_column($onus, 'pon')) as $pon) {
                try {
                    $livres[$pon] = $this->menorLivre($this->posicoes($pon));
                } catch (OltTelnetErro $e) {
                    if ($e->pausar) {
                        throw $e;
                    }
                    $livres[$pon] = null; // a lista de espera continua valendo; a resposta bruta mostra o motivo
                    break;
                }
            }

            return ['onus' => $onus, 'livres' => $livres, 'resposta' => $this->s->transcricao()];
        } finally {
            $this->s->sair();
        }
    }

    /** @return array{posicao:int, salvo:bool, resposta:string} */
    public function liberar(int $pon, string $serial, string $perfil): array
    {
        $limpo = self::serial($serial);
        if ($pon < 1 || $pon > 8 || $limpo === null || !preg_match('/^vlan\d{1,4}$/D', $perfil)) {
            throw new OltTelnetErro('PON, serial ou perfil inválido. Não conectei na OLT.');
        }
        $serial = $limpo;

        try {
            $this->s->entrar();
            $this->semErro('config');

            if (!in_array(['pon' => $pon, 'serial' => $serial], $this->autofind(), true)) {
                throw new OltTelnetErro("A ONU {$serial} não está mais esperando na PON {$pon}. Nada foi mudado.", $this->s->transcricao());
            }
            $ocupadas = $this->posicoes($pon);
            if (($p = array_search($serial, $ocupadas, true)) !== false) {
                throw new OltTelnetErro("A ONU {$serial} já está cadastrada na PON {$pon}, posição {$p}. Nada foi mudado.", $this->s->transcricao());
            }
            $pos = $this->menorLivre($ocupadas);
            if ($pos === null) {
                throw new OltTelnetErro("A PON {$pon} está cheia. Nada foi mudado.", $this->s->transcricao());
            }
            if ($this->s->decorrido() > 25) {
                throw new OltTelnetErro('A OLT está lenta demais agora. Parei antes de cadastrar. Nada foi mudado.', $this->s->transcricao());
            }

            $this->semErro('interface gpon 0/0');

            // Daqui em diante a OLT pode já ter mudado: qualquer falha avisa isso.
            $this->s->limiteEm($this->s->decorrido() + 30);
            try {
                $r = $this->s->comando("ont add {$pon} {$pos} sn-auth \"{$serial}\" ont-lineprofile-name {$perfil} ont-srvprofile-name {$perfil}");
                $this->semErro('exit');
                $depois = $this->posicoes($pon);
            } catch (OltTelnetErro $e) {
                throw new OltTelnetErro("Mandei cadastrar na PON {$pon}, posição {$pos}, mas não consegui conferir: {$e->getMessage()} NÃO salvei. Confira na OLT.", $e->resposta, $e->pausar);
            }

            if (($depois[$pos] ?? null) !== $serial) {
                throw new OltTelnetErro("Mandei cadastrar, mas a ONU não apareceu na PON {$pon}, posição {$pos}. NÃO salvei. Confira na OLT.", $this->s->transcricao());
            }
            // As outras ONUs têm que estar exatamente como antes
            if (array_diff_assoc($ocupadas, $depois) || count($depois) !== count($ocupadas) + 1) {
                throw new OltTelnetErro("A ONU entrou na posição {$pos}, mas a lista da PON {$pon} mudou além dela. NÃO salvei. Confira na OLT.", $this->s->transcricao());
            }
            if (preg_match(self::ERRO, $r)) {
                throw new OltTelnetErro("A ONU aparece na posição {$pos}, mas a OLT respondeu com um possível erro ao cadastrar. NÃO salvei. Confira na OLT.", $this->s->transcricao());
            }

            return ['posicao' => $pos] + $this->salvar();
        } finally {
            $this->s->sair();
        }
    }

    /**
     * Apaga da OLT o cadastro de UMA posição e salva. Só se o serial for o esperado e a ONU não estiver online.
     *
     * @return array{salvo:bool, resposta:string}
     */
    public function excluir(int $pon, int $pos, string $serial): array
    {
        $limpo = self::serial($serial);
        if ($pon < 1 || $pon > 8 || $pos < 1 || $pos > self::POSICOES || $limpo === null) {
            throw new OltTelnetErro('PON, posição ou serial inválido. Não conectei na OLT.');
        }

        try {
            $this->s->entrar();
            $this->semErro('config');

            $online = [];
            $antes = $this->posicoes($pon, $online);
            if (($antes[$pos] ?? null) !== $limpo) {
                throw new OltTelnetErro("Na PON {$pon}, posição {$pos}, a OLT não tem mais a ONU {$limpo}. Nada foi mudado.", $this->s->transcricao());
            }
            if (in_array($pos, $online, true)) {
                throw new OltTelnetErro("A ONU {$limpo} está ONLINE na OLT. Não excluí. Nada foi mudado.", $this->s->transcricao());
            }
            if ($this->s->decorrido() > 25) {
                throw new OltTelnetErro('A OLT está lenta demais agora. Parei antes de excluir. Nada foi mudado.', $this->s->transcricao());
            }

            $this->semErro('interface gpon 0/0');

            // Daqui em diante a OLT pode já ter mudado: qualquer falha avisa isso.
            $this->s->limiteEm($this->s->decorrido() + 30);
            try {
                $r = $this->s->comando("ont delete {$pon} {$pos}", true);
                $this->semErro('exit');
                $depois = $this->posicoes($pon);
            } catch (OltTelnetErro $e) {
                throw new OltTelnetErro("Mandei excluir a PON {$pon}, posição {$pos}, mas não consegui conferir: {$e->getMessage()} NÃO salvei. Confira na OLT.", $e->resposta, $e->pausar);
            }

            if ($depois === $antes) {
                throw new OltTelnetErro("A OLT não excluiu a ONU {$limpo}. A PON {$pon} continua igual e NÃO salvei nada.", $this->s->transcricao());
            }
            // Só essa posição pode ter saído; as outras têm que estar exatamente como antes
            $esperado = $antes;
            unset($esperado[$pos]);
            if ($depois != $esperado) {
                throw new OltTelnetErro("ATENÇÃO: a lista da PON {$pon} mudou além da posição {$pos}. NÃO salvei. Confira na OLT agora.", $this->s->transcricao());
            }
            if (preg_match(self::ERRO, $r)) {
                throw new OltTelnetErro("A ONU saiu da posição {$pos}, mas a OLT respondeu com um possível erro. NÃO salvei. Confira na OLT.", $this->s->transcricao());
            }

            return $this->salvar();
        } finally {
            $this->s->sair();
        }
    }

    /** @return array{salvo:bool, resposta:string} */
    private function salvar(): array
    {
        try {
            $r = $this->s->comando('save', true);
            $salvo = preg_match('/success|saved|\bok\b/i', $r) && !preg_match(self::ERRO, $r);

            return ['salvo' => (bool) $salvo, 'resposta' => $this->s->transcricao()];
        } catch (OltTelnetErro $e) {
            return ['salvo' => false, 'resposta' => $e->resposta];
        }
    }

    private function menorLivre(array $ocupadas): ?int
    {
        $livres = array_diff(range(1, self::POSICOES), array_keys($ocupadas));

        return $livres ? min($livres) : null;
    }

    private function semErro(string $cmd): void
    {
        if (preg_match(self::ERRO, $this->s->comando($cmd))) {
            throw new OltTelnetErro("A OLT não aceitou o comando \"{$cmd}\".", $this->s->transcricao());
        }
    }

    private function autofind(): array
    {
        $texto = $this->s->comando('show ont autofind all');
        $onus = [];
        $ponDoBloco = null;
        $slotCerto = false;

        foreach (explode("\n", $texto) as $l) {
            if (preg_match('~^\s*F/S/P\s*:\s*0/0/(\d{1,2})\s*$~i', $l, $m)) {
                $ponDoBloco = (int) $m[1];
            } elseif (preg_match('~^\s*Frame/Slot\s*:\s*(\S+)\s*$~i', $l, $m)) {
                $slotCerto = $m[1] === '0/0';
                $ponDoBloco = null;
            } elseif ($slotCerto && preg_match('~^\s*Port\s*:\s*(\d{1,2})\s*$~i', $l, $m)) {
                $ponDoBloco = (int) $m[1];
                $slotCerto = false;
            } elseif (preg_match('~^\s*(Password|Loid|Loid Password)\s*:~i', $l)) {
                continue; // texto livre da ONU: não é serial
            } elseif (preg_match('~^\s*Ont\s*SN\s*:\s*(' . self::SERIAL . ')(?:\s*\((' . self::SERIAL . ')\))?\s*$~i', $l, $m)) {
                if ($ponDoBloco === null || (isset($m[2]) && self::serial($m[1]) !== self::serial($m[2]))) {
                    $this->naoEntendi();
                }
                $onus[] = $this->linha($ponDoBloco, $m[1]);
                $ponDoBloco = null;
            } elseif (preg_match('~^\s*(?:\d+\s+)?0/0(?:/|\s+)(\d{1,2})\s+(' . self::SERIAL . ')~i', $l, $m)) {
                $onus[] = $this->linha((int) $m[1], $m[2]);
            } elseif (preg_match('/' . self::SERIAL . '/i', $l)) {
                $this->naoEntendi();
            }
        }
        $this->conferirTotal($texto, count($onus));
        if (count(array_unique($onus, SORT_REGULAR)) !== count($onus)) {
            $this->naoEntendi();
        }

        return $onus;
    }

    /**
     * @param int[] $online recebe as posições que a OLT mostra como online
     * @return array<int, string> posição => serial
     */
    private function posicoes(int $pon, array &$online = []): array
    {
        $texto = $this->s->comando("show ont info 0/0 {$pon} all");
        $pos = [];

        foreach (explode("\n", $texto) as $l) {
            if (preg_match('~^\s*0/0(?:/|\s+)(\d{1,2})\s+(\d{1,3})\s+(' . self::SERIAL . ')~i', $l, $m)) {
                $p = (int) $m[2];
                $o = $this->linha((int) $m[1], $m[3]);
                if ($o['pon'] !== $pon || $p < 1 || $p > self::POSICOES || isset($pos[$p])) {
                    $this->naoEntendi();
                }
                $pos[$p] = $o['serial'];
                if (preg_match('/\bonline\b/i', $l)) {
                    $online[] = $p;
                }
            } elseif (preg_match('/' . self::SERIAL . '/i', $l)) {
                $this->naoEntendi();
            }
        }
        $this->conferirTotal($texto, count($pos));

        return $pos;
    }

    private function linha(int $pon, string $serial): array
    {
        $serial = self::serial($serial);
        if ($pon < 1 || $pon > 8 || $serial === null) {
            $this->naoEntendi();
        }

        return ['pon' => $pon, 'serial' => $serial];
    }

    private function conferirTotal(string $texto, int $lidas): void
    {
        $n = preg_match_all('/\b(?:total|number of)\b[^\d\n]*(\d+)/i', $texto, $m);
        if ($n !== 1 || (int) $m[1][0] !== $lidas) {
            $this->naoEntendi();
        }
    }

    private function naoEntendi(): never
    {
        throw new OltTelnetErro('Não reconheci a resposta da OLT, ou o total não bate com as linhas lidas. Parei por segurança.', $this->s->transcricao());
    }
}
