<?php

namespace App\Services\Olt;

/**
 * Uma sessão Telnet: negociação IAC, login (uma tentativa só), enable, eco, paginação e tempo máximo.
 * Só aceita como fim de resposta o prompt da própria OLT; qualquer coisa diferente vira erro.
 */
class TelnetSessao
{
    private const IAC = 255, DONT = 254, DO = 253, WONT = 252, WILL = 251, SB = 250, SE = 240;
    private const FIM_LINHA = "\r\0"; // Enter do Telnet (RFC 854); evita o "Enter duplo" do \r\n
    private const MAX_BYTES = 1_000_000;
    private const MAX_PAGINAS = 100;

    /** @var resource|null */
    private $con = null;
    private string $pendente = '';  // pedaço de comando IAC que chegou pela metade
    private string $buf = '';
    private string $nome = '';      // nome da OLT no prompt, aprendido no login
    private string $prompt = '';
    private string $transcricao = '';
    private float $inicio;
    private float $limite;

    public function __construct(
        private string $host,
        private int $porta,
        private string $usuario,
        private string $senha,
        private string $senhaEnable = '',
        float $segundos = 50,
        private float $porComando = 15,
    ) {
        $this->inicio = microtime(true);
        $this->limite = $this->inicio + $segundos;
    }

    public function decorrido(): float
    {
        return microtime(true) - $this->inicio;
    }

    /** Dá mais tempo depois que algo já foi mudado, para conseguir conferir. */
    public function limiteEm(float $segundos): void
    {
        $this->limite = $this->inicio + $segundos;
    }

    /** Tudo que a OLT respondeu depois do login, sem senhas. */
    public function transcricao(): string
    {
        return $this->semSenhas($this->transcricao);
    }

    public function entrar(): void
    {
        if ($this->usuario === '' || $this->senha === '') {
            throw new OltTelnetErro('Falta o usuário ou a senha do Telnet no cadastro da OLT. Não conectei na OLT.');
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $this->usuario . $this->senha . $this->senhaEnable)) {
            throw new OltTelnetErro('O usuário ou a senha do Telnet no cadastro da OLT tem um caractere inválido. Não conectei na OLT.');
        }

        $host = str_contains($this->host, ':') ? "[{$this->host}]" : $this->host;
        $con = @stream_socket_client("tcp://{$host}:{$this->porta}", $n, $erro, 6);
        if (!$con) {
            throw new OltTelnetErro('Não consegui conectar no Telnet da OLT (IP ou porta não responde).');
        }
        stream_set_blocking($con, false);
        $this->con = $con;

        if ($this->aguardar(['login', 'senha']) === 'login') {
            $this->escrever($this->usuario);
            if ($this->aguardar(['login', 'senha']) !== 'senha') {
                throw new OltTelnetErro('A OLT não aceitou o usuário do Telnet.', $this->mostrar(), true);
            }
        }
        $this->escrever($this->senha);
        if ($this->aguardar(['login', 'senha', 'prompt']) !== 'prompt') {
            throw new OltTelnetErro('A OLT recusou o login do Telnet (usuário ou senha). Tentei uma vez só.', $this->mostrar(), true);
        }
        preg_match('/^([A-Za-z0-9_.\-]+)/', $this->prompt, $m);
        $this->nome = $m[1];

        if (str_ends_with($this->prompt, '>')) {
            $this->escrever('enable');
            if ($this->aguardar(['senha', 'prompt']) === 'senha') {
                $this->escrever($this->senhaEnable);
                if ($this->aguardar(['login', 'senha', 'prompt']) !== 'prompt') {
                    throw new OltTelnetErro('A OLT recusou a senha do "enable".', $this->mostrar(), true);
                }
            }
            if (!str_ends_with($this->prompt, '#')) {
                throw new OltTelnetErro('A OLT não entrou no modo de administração (enable).', $this->mostrar(), true);
            }
        }
    }

    /** Manda um comando e devolve a resposta, sem o eco e sem o prompt. */
    public function comando(string $cmd, bool $responderSim = false): string
    {
        if (!preg_match('/^[A-Za-z0-9 \/"_-]+$/', $cmd)) {
            throw new OltTelnetErro('Comando com caractere não permitido. Nada foi enviado.');
        }
        $this->escrever($cmd);
        $estado = $this->aguardar(['prompt', 'pergunta']);
        if ($estado === 'pergunta') {
            if (!$responderSim) {
                $texto = $this->mostrar();
                $this->escrever('n');
                throw new OltTelnetErro("A OLT fez uma pergunta inesperada no comando \"{$cmd}\". Respondi não.", $texto);
            }
            $antes = $this->buf;
            $this->escrever('y');
            $this->aguardar(['prompt']);
            $this->buf = $antes . $this->buf;
        }

        $linhas = explode("\n", $this->limpar($this->buf));
        array_pop($linhas); // prompt
        if ($linhas && str_contains($linhas[0], $cmd)) {
            array_shift($linhas); // eco
        }
        $r = trim(implode("\n", $linhas), "\n");
        $this->transcricao .= "> {$cmd}\n{$r}\n";

        return $r;
    }

    public function sair(): void
    {
        if (!$this->con) {
            return;
        }
        // Sai dos modos (config → enable → fora). Se algo falhar aqui, só fecha a conexão.
        for ($i = 0; $i < 3 && $this->con && !feof($this->con); $i++) {
            if (@fwrite($this->con, 'exit' . self::FIM_LINHA) === false) {
                break;
            }
            usleep(150_000);
            @fread($this->con, 65536);
        }
        @fclose($this->con);
        $this->con = null;
    }

    private function escrever(string $linha): void
    {
        $this->buf = '';
        $this->bruto(str_replace("\xFF", "\xFF\xFF", $linha) . self::FIM_LINHA);
    }

    private function bruto(string $dados): void
    {
        while ($dados !== '') {
            $n = @fwrite($this->con, $dados);
            if ($n === false || ($n === 0 && (feof($this->con) || microtime(true) > $this->limite))) {
                throw new OltTelnetErro('A conexão com a OLT caiu.', $this->mostrar(), true);
            }
            $dados = substr($dados, $n);
            if ($dados !== '') {
                usleep(20_000);
            }
        }
    }

    /** Lê até a OLT parar em um dos estados pedidos: login, senha, prompt ou pergunta (y/n). */
    private function aguardar(array $estados): string
    {
        $fim = min($this->limite, microtime(true) + $this->porComando);
        $paginas = 0;

        while (true) {
            $agora = microtime(true);
            if ($agora >= $fim) {
                throw new OltTelnetErro('A OLT demorou demais ou respondeu de um jeito que não conheço.', $this->mostrar());
            }
            $r = [$this->con];
            $w = $e = null;
            // 0,2 s de silêncio = a OLT terminou de escrever
            $espera = (int) (min($fim - $agora, 0.2) * 1_000_000);
            if (@stream_select($r, $w, $e, 0, max($espera, 1000))) {
                $d = fread($this->con, 65536);
                if (($d === '' || $d === false) && feof($this->con)) {
                    throw new OltTelnetErro('A OLT fechou a conexão no meio.', $this->mostrar(), true);
                }
                $this->receber((string) $d);
                if (preg_match('/VTYSH\[\d+\]|\bstack:0x/', $this->buf)) {
                    throw new OltTelnetErro('A linha de comando da OLT TRAVOU (como em 19/12). Não tente de novo e confira se os clientes estão online.', $this->mostrar(), true);
                }
                if (strlen($this->buf) > self::MAX_BYTES) {
                    throw new OltTelnetErro('A resposta da OLT veio grande demais.', $this->mostrar());
                }
                continue;
            }

            // Paginação: tira o aviso do texto e pede a próxima página
            if (preg_match('/-{2,}\s*More\b[^\n]*$/i', $this->buf, $m, PREG_OFFSET_CAPTURE)) {
                if (++$paginas > self::MAX_PAGINAS) {
                    throw new OltTelnetErro('A resposta da OLT tem páginas demais.', $this->mostrar());
                }
                $this->buf = substr($this->buf, 0, $m[0][1]);
                $this->bruto(' ');
                $fim = min($this->limite, microtime(true) + $this->porComando);
                continue;
            }

            $linhas = explode("\n", $this->limpar($this->buf));
            $ultima = trim(end($linhas));
            $estado = match (true) {
                $ultima === '' => null,
                (bool) preg_match('/pass\s?word\s*:$/i', $ultima) => 'senha',
                (bool) preg_match('/(user\s?name|login)\s*:$/i', $ultima) => 'login',
                (bool) preg_match('~[(\[]\s*y(es)?\s*/\s*n(o)?\s*[)\]][^\n]{0,10}$~i', $ultima) => 'pergunta',
                $this->ehPrompt($ultima) => 'prompt',
                default => null,
            };
            if ($estado === null) {
                continue;
            }
            if (!in_array($estado, $estados, true)) {
                throw new OltTelnetErro('A OLT respondeu algo fora do esperado.', $this->mostrar());
            }
            if ($estado === 'prompt') {
                $this->prompt = $ultima;
            }

            return $estado;
        }
    }

    private function ehPrompt(string $linha): bool
    {
        $nome = $this->nome === '' ? '[A-Za-z0-9_.\-]+' : preg_quote($this->nome, '/');

        return (bool) preg_match('/^' . $nome . '(\([A-Za-z0-9_.\/ :\-]*\))?[>#]$/', $linha);
    }

    /** Separa os comandos IAC do texto e responde à negociação. */
    private function receber(string $d): void
    {
        $d = $this->pendente . $d;
        $this->pendente = '';
        $n = strlen($d);
        $resposta = '';

        for ($i = 0; $i < $n; $i++) {
            if (ord($d[$i]) !== self::IAC) {
                $this->buf .= $d[$i];
                continue;
            }
            $c = $i + 1 < $n ? ord($d[$i + 1]) : null;
            if ($c === null) {
                $this->pendente = substr($d, $i);
                break;
            }
            if ($c === self::IAC) {
                $this->buf .= "\xFF";
                $i++;
            } elseif ($c === self::SB) {
                $f = strpos($d, chr(self::IAC) . chr(self::SE), $i + 2);
                if ($f === false) {
                    $this->pendente = substr($d, $i);
                    break;
                }
                $i = $f + 1;
            } elseif ($c >= self::WILL) {
                if ($i + 2 >= $n) {
                    $this->pendente = substr($d, $i);
                    break;
                }
                $op = ord($d[$i + 2]);
                // Aceita só eco (1) e "suppress go ahead" (3) do lado da OLT; recusa o resto
                if ($c === self::WILL) {
                    $resposta .= chr(self::IAC) . chr(in_array($op, [1, 3], true) ? self::DO : self::DONT) . chr($op);
                } elseif ($c === self::DO) {
                    $resposta .= chr(self::IAC) . chr($op === 3 ? self::WILL : self::WONT) . chr($op);
                }
                $i += 2;
            } else {
                $i++;
            }
        }
        if ($resposta !== '') {
            $this->bruto($resposta);
        }
    }

    /** Texto como apareceria na tela: sem cores, com \r e backspace aplicados. */
    private function limpar(string $s): string
    {
        $s = preg_replace('/\x1B\[[0-9;?]*[A-Za-z]|\x1B[()][A-Z0-9]|\x1B[=>78]/', '', $s);
        $saida = [];
        foreach (explode("\n", str_replace("\0", '', $s)) as $l) {
            $l = rtrim($l, "\r");
            if (strpbrk($l, "\r\x08") !== false) {
                $tela = [];
                $col = 0;
                foreach (str_split($l) as $c) {
                    if ($c === "\r") {
                        $col = 0;
                    } elseif ($c === "\x08") {
                        $col = max(0, $col - 1);
                    } else {
                        $tela[$col++] = $c;
                    }
                }
                $l = implode('', $tela);
            }
            $saida[] = rtrim(preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $l));
        }

        return implode("\n", $saida);
    }

    private function mostrar(): string
    {
        return $this->semSenhas(trim($this->transcricao . $this->limpar($this->buf)));
    }

    private function semSenhas(string $s): string
    {
        foreach ([$this->senha, $this->senhaEnable] as $senha) {
            if ($senha !== '') {
                $s = str_replace($senha, '***', $s);
            }
        }

        return $s;
    }
}
