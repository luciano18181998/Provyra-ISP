<?php

namespace App\Services\Olt;

use App\Models\Olt;
use App\Models\OltOnu;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/*
 * Liberar ONU nova na OLT Cianet pelo PAINEL WEB, fazendo o mesmo que a pessoa faz no navegador:
 * entrar → ONU Authentication Config → Line/Srv Profile = vlan10N → Apply → Save Config → sair.
 * Comandos copiados do próprio painel (V1.2.4) em 25/12/2026. NÃO usa Telnet (derrubou a CLI em 19/12).
 *
 * Travas: uma ONU por vez, só quando ela está em lineprofile_0/srvprofile_0, só troca para o perfil
 * da PON dela, e nunca usa os comandos de apagar. Confere lendo a página de novo depois de gravar.
 */
class CianetWeb
{
    private const IFINDEX_PON1 = 7;

    private CookieJar $jar;
    private string $base;

    public function __construct(private Olt $olt)
    {
        if (!$olt->urlWeb()) {
            throw new RuntimeException('A porta da página web da OLT não está no cadastro.');
        }
        $this->base = rtrim($olt->urlWeb(), '/') . '/cgi/';
        $this->jar = new CookieJar();
    }

    /** @return string texto do que foi feito (para mostrar na tela) */
    public function liberar(OltOnu $onu): string
    {
        $perfilNome = $this->olt->perfilDaPon($onu->pon);           // ex.: vlan106
        $indice = 0x01000000 + ((self::IFINDEX_PON1 - 1 + $onu->pon) << 8) + $onu->onu;
        $entry = '1.0.' . (self::IFINDEX_PON1 - 1 + $onu->pon);

        $this->entrar();
        try {
            // 1) Ler como está agora
            $antes = $this->lerPerfis($entry, $indice, $onu->serial);
            $valor = $antes['opcoes'][$perfilNome] ?? null;
            if ($valor === null) {
                throw new RuntimeException("A OLT não tem o perfil {$perfilNome} na PON {$onu->pon}. Nada foi mudado.");
            }
            if ($antes['line'] === $valor && $antes['srv'] === $valor) {
                return "Já estava em {$perfilNome} na OLT. Nada foi mudado.";
            }
            if ($antes['line'] !== '0' || $antes['srv'] !== '0') {
                throw new RuntimeException("Essa ONU não está em lineprofile_0 (está com outro perfil). Por segurança o site não mexe: confira na OLT.");
            }

            // 2) Apply (o mesmo pedido do botão Apply do painel)
            $this->get('home.php', [
                'fun' => 'pon', 'page' => 'gponOnuAuthenticationConfigTable', 'isajax' => 1, 'runtab' => 1, 'save' => 1,
                'indexList' => $indice, 'lineProfileIdList' => $valor, 'srvProfileIdList' => $valor, 'entryid' => $entry,
            ]);

            // 3) Conferir
            $depois = $this->lerPerfis($entry, $indice, $onu->serial);
            if ($depois['line'] !== $valor || $depois['srv'] !== $valor) {
                throw new RuntimeException("A OLT não aceitou a troca (continua line {$depois['line']} / srv {$depois['srv']}). Nada foi gravado.");
            }

            // 4) Save Config
            $r = $this->get('home.php', ['fun' => 'system', 'page' => 'baseInfo', 'isajax' => 1, 'runtab' => 1, 'confSave' => 1]);
            $gravou = stripos($r, 'Save Config success') !== false;

            Log::info("olt: ONU liberada pelo site na {$this->olt->nome}: PON {$onu->pon} ONU {$onu->onu} {$onu->serial} -> {$perfilNome}" . ($gravou ? '' : ' (Save Config sem confirmação)'));

            return $gravou
                ? "ONU {$onu->serial} liberada em {$perfilNome} e gravada na OLT (Save Config)."
                : "ONU {$onu->serial} trocada para {$perfilNome}, mas a OLT não confirmou o Save Config: clique em Save Config no painel da OLT.";
        } finally {
            $this->sair();
        }
    }

    private function entrar(): void
    {
        $usuario = $this->olt->web_usuario ?: $this->olt->cli_usuario;
        $senha = $this->olt->web_senha ?: $this->olt->cli_senha;
        if (!$usuario || !$senha) {
            throw new RuntimeException('Falta usuário/senha do painel web no cadastro da OLT.');
        }

        $this->http()->get($this->base . 'login.php'); // pega o cookie de idioma, como o navegador
        $this->http()->asForm()->post($this->base . 'login.php', [
            'language' => 'en',
            'username' => base64_encode($usuario),
            'passwd' => base64_encode($senha),
        ]);

        $login = $this->jar->getCookieByName('Cookie_Login');
        if (!$login || $login->getValue() === '' || $login->getValue() === 'deleted') {
            throw new RuntimeException('A OLT recusou o login do painel web (usuário ou senha). Nada foi mudado.');
        }
    }

    private function sair(): void
    {
        try {
            $this->http()->get($this->base . 'login.php', ['logout' => 1]);
        } catch (\Throwable) {
            // a sessão expira sozinha
        }
    }

    /** Lê a tela ONU Authentication Config e devolve o perfil atual da ONU e as opções (nome => valor). */
    private function lerPerfis(string $entry, int $indice, string $serial): array
    {
        $html = $this->get('home.php', ['fun' => 'pon', 'page' => 'gponOnuAuthenticationConfigTable', 'isajax' => 1, 'runtab' => 1, 'entryid' => $entry]);

        // a linha certa: checkbox com o índice e o serial logo depois
        if (!preg_match("~value='{$indice}'.*?</tr>~s", $html, $linha)) {
            throw new RuntimeException('Não achei essa ONU na tela de autorização da OLT. Clique em "Atualizar da OLT" e tente de novo.');
        }
        if (stripos($linha[0], $serial) === false) {
            throw new RuntimeException('Na OLT essa posição está com outro serial. Clique em "Atualizar da OLT" antes. Nada foi mudado.');
        }

        $sel = function (string $nome) use ($linha, $indice) {
            if (!preg_match("~id='{$nome}{$indice}'>(.*?)</select>~s", $linha[0], $m)) {
                throw new RuntimeException('A tela da OLT veio diferente do esperado. Nada foi mudado.');
            }
            preg_match_all('~<option value="(\d+)"\s*(selected)?\s*>\s*([^<]+?)\s*</option>~', $m[1], $ops, PREG_SET_ORDER);
            $atual = null;
            $opcoes = [];
            foreach ($ops as $o) {
                $opcoes[$o[3]] = $o[1];
                if (!empty($o[2])) $atual = $o[1];
            }
            return [$atual, $opcoes];
        };

        [$line, $opcoesLine] = $sel('lineProfileId');
        [$srv, $opcoesSrv] = $sel('srvProfileId');

        return ['line' => $line, 'srv' => $srv, 'opcoes' => array_intersect_assoc($opcoesLine, $opcoesSrv)];
    }

    private function get(string $pagina, array $q): string
    {
        $r = $this->http()->get($this->base . $pagina, $q);
        if (!$r->ok()) {
            throw new RuntimeException('A página da OLT respondeu HTTP ' . $r->status() . '.');
        }
        $b = $r->body();
        if (str_contains($b, "location.href='login.php'")) {
            throw new RuntimeException('A OLT encerrou a sessão no meio. Nada mais foi enviado.');
        }
        return $b;
    }

    private function http()
    {
        return Http::timeout(20)->connectTimeout(6)->withOptions(['cookies' => $this->jar]);
    }
}
