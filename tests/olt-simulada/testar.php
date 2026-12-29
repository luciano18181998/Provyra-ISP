<?php
// Testa o Telnet contra a OLT de mentira. Não usa banco, .env nem a OLT real. Uso: php tests/olt-simulada/testar.php
require __DIR__ . '/../../vendor/autoload.php';
use App\Services\Olt\{CianetTelnet, OltTelnetErro, TelnetSessao};

$falhas = 0;
$ok = function (bool $c, string $t) use (&$falhas) { echo ($c ? 'ok    ' : 'FALHA '), $t, "\n"; $falhas += $c ? 0 : 1; };
$rodar = function (string $modo, callable $f, string $senha = 'segredo', string $enable = '') {
    static $porta = 0; $porta = $porta ?: random_int(20000, 40000); $porta++;
    $reg = tempnam(sys_get_temp_dir(), 'olt');
    $p = proc_open([PHP_BINARY, __DIR__ . '/servidor.php', $porta, $modo, $reg], [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], STDERR], $x);
    usleep(300_000);
    $r = $e = null;
    try { $r = $f(new CianetTelnet(new TelnetSessao('127.0.0.1', $porta, 'teste', $senha, $enable, 50, 4))); } catch (OltTelnetErro $e) {}
    usleep(100_000); proc_terminate($p, 9); proc_close($p);
    $cmds = file_get_contents($reg); unlink($reg);
    return [$r, $e, $cmds];
};
$buscar = fn ($c) => $c->buscar();
$lib = fn ($c) => $c->liberar(3, 'HWTC-FBC5BDA8', 'vlan103');
$add = 'ont add 3 3 sn-auth "HWTCFBC5BDA8" ont-lineprofile-name vlan103 ont-srvprofile-name vlan103';
$temSave = fn ($c) => (bool) preg_match('/^save$/m', $c);

foreach (['hwtcfbc5bda8' => 'HWTCFBC5BDA8', 'HWTC-FBC5BDA8' => 'HWTCFBC5BDA8', '42066A2A02B0' => '42066A2A02B0', '48575443FBC5BDA8' => 'HWTCFBC5BDA8',
    'HWTCFBC5BDAG' => null, "HWTCFBC5BDA8\nsave" => null, 'HWTCFBC5BDA8"; save' => null, '00000000FBC5BDA8' => null, '' => null] as $in => $out)
    $ok(CianetTelnet::serial((string) $in) === $out, 'serial ' . json_encode((string) $in));

[$r, $e, $c] = $rodar('normal', $buscar);
$ok($r && $r['onus'] === [['pon' => 3, 'serial' => 'HWTCFBC5BDA8'], ['pon' => 4, 'serial' => '42066A2A02B1']], 'busca em tabela');
$ok(!preg_match('/ont add|save/', $c), 'busca não altera nada');
[$r] = $rodar('blocos', $buscar); $ok($r && $r['onus'] === [['pon' => 3, 'serial' => 'HWTCFBC5BDA8']], 'busca em blocos, com páginas');
$tres = [['pon' => 6, 'serial' => 'HWTCFBC5BDA8'], ['pon' => 6, 'serial' => 'HWTCCB089BAA'], ['pon' => 6, 'serial' => 'HWTC4599CBA3']];
[$r, $e, $c] = $rodar('real', $buscar); $ok($r && $r['onus'] === $tres && $r['livres'] === [6 => 3] && !preg_match('/ont add|save/', $c), 'formato real de 28/12, com posição livre');
[$r] = $rodar('infoestranho', $buscar); $ok($r && $r['onus'] === $tres && $r['livres'] === [6 => null], 'posições ilegíveis: mostra a lista mesmo assim');
[$r, $e] = $rodar('real', fn ($x) => $x->liberar(6, 'HWTCFBC5BDA8', 'vlan106')); $ok($r && $r['posicao'] === 3 && $r['salvo'], 'libera no formato real');
[$r, $e, $c] = $rodar('infoestranho', fn ($x) => $x->liberar(6, 'HWTCFBC5BDA8', 'vlan106')); $ok(!$r && $e && !str_contains($c, 'ont add'), 'posições ilegíveis: não cadastra');
[$r] = $rodar('vazio', $buscar); $ok($r && $r['onus'] === [], 'busca vazia');
[$r] = $rodar('enable', $buscar, 'segredo', 'chave'); $ok($r !== null, 'enable com senha');
[$r, $e] = $rodar('enable', $buscar); $ok(!$r && $e?->pausar, 'enable sem a senha: para e pausa');
[$r, $e] = $rodar('total', $buscar); $ok(!$r && str_contains($e->resposta, 'Total: 3'), 'total não bate: para e mostra resposta');
[$r, $e] = $rodar('estranho', $buscar); $ok(!$r && $e, 'formato desconhecido: para');
[$r, $e, $c] = $rodar('pergunta', $buscar); $ok(!$r && str_contains($c, 'RESPOSTA n'), 'pergunta inesperada: responde não');
[$r, $e] = $rodar('mudo', $buscar); $ok(!$r && $e, 'OLT sem resposta: tempo esgotado');
[$r, $e, $c] = $rodar('normal', $buscar, 'errada'); $ok($e?->pausar && substr_count($c, 'CONEXAO') === 1 && !str_contains($e->resposta, 'errada'), 'login recusado: uma tentativa, pausa, senha oculta');
[$r, $e] = $rodar('trava', $buscar); $ok($e?->pausar && str_contains($e->getMessage(), 'TRAVOU'), 'travamento de 19/12 reconhecido');

[$r, $e, $c] = $rodar('normal', $lib);
$ok($r && $r['posicao'] === 3 && $r['salvo'], 'libera na menor posição livre e salva' . ($e ? ': ' . $e->getMessage() : ''));
$ok(preg_replace('/\s+/', ' ', trim($c)) === "CONEXAO enable config show ont autofind all show ont info 0/0 3 all interface gpon 0/0 $add exit show ont info 0/0 3 all save exit exit", 'ordem exata dos comandos');
[$r, $e, $c] = $rodar('savepergunta', $lib); $ok($r && $r['salvo'] && str_contains($c, 'RESPOSTA y'), 'save com pergunta');
[$r, $e, $c] = $rodar('savefalha', $lib); $ok($r && !$r['salvo'], 'save com falha é avisado');
foreach (['cadastrada' => 'serial já na PON', 'cheia' => 'PON cheia', 'total' => 'total errado', 'vazio' => 'ONU não espera mais'] as $m => $t) {
    [$r, $e, $c] = $rodar($m, $lib); $ok(!$r && $e && !str_contains($c, 'ont add') && !$temSave($c), "$t: não cadastra ({$e?->getMessage()})");
}
foreach (['naoentra' => 'OLT recusa', 'cai' => 'conexão cai', 'some' => 'outra ONU sumiu'] as $m => $t) {
    [$r, $e, $c] = $rodar($m, $lib); $ok(!$r && $e && str_contains($c, 'ont add') && !$temSave($c), "$t: não salva ({$e?->getMessage()})");
}
[$r, $e, $c] = $rodar('normal', fn ($x) => $x->liberar(9, 'HWTCFBC5BDA8', 'vlan109')); $ok($e && $c === '', 'PON 9: nem conecta');
[$r, $e, $c] = $rodar('normal', fn ($x) => $x->liberar(3, 'HWTCFBC5BDA8', "vlan103\nsave")); $ok($e && $c === '', 'perfil com comando escondido: nem conecta');

// ---- Excluir (a posição 2 é a única offline na OLT de mentira)
$exc = fn ($c) => $c->excluir(3, 2, 'ZTEGCC7D7268');
[$r, $e, $c] = $rodar('normal', $exc);
$ok($r && $r['salvo'], 'exclui a offline e salva' . ($e ? ': ' . $e->getMessage() : ''));
$ok(preg_replace('/\s+/', ' ', trim($c)) === 'CONEXAO enable config show ont info 0/0 3 all interface gpon 0/0 ont delete 3 2 exit show ont info 0/0 3 all save exit exit', 'excluir: ordem exata dos comandos');
[$r, $e, $c] = $rodar('delpergunta', $exc); $ok($r && $r['salvo'] && str_contains($c, 'RESPOSTA y'), 'excluir com pergunta');
[$r, $e, $c] = $rodar('savefalha', $exc); $ok($r && !$r['salvo'], 'excluir: save com falha é avisado');
foreach (['online' => [3, 1, 'HWTC844F00A6'], 'serial diferente' => [3, 2, 'HWTC844F00A6'], 'posição vazia' => [3, 9, 'ZTEGCC7D7268']] as $t => $a) {
    [$r, $e, $c] = $rodar('normal', fn ($x) => $x->excluir(...$a)); $ok(!$r && $e && !str_contains($c, 'ont delete') && !$temSave($c), "excluir, $t: não apaga ({$e?->getMessage()})");
}
[$r, $e, $c] = $rodar('infoestranho', $exc); $ok(!$r && $e && !str_contains($c, 'ont delete'), 'excluir, lista ilegível: não apaga');
foreach (['naoapaga' => 'OLT não aceita o comando', 'cai' => 'conexão cai', 'some' => 'outra ONU sumiu junto'] as $m => $t) {
    [$r, $e, $c] = $rodar($m, $exc); $ok(!$r && $e && str_contains($c, 'ont delete') && !$temSave($c), "excluir, $t: não salva ({$e?->getMessage()})");
}
foreach ([[9, 2], [3, 0], [3, 129]] as [$p, $q]) { [$r, $e, $c] = $rodar('normal', fn ($x) => $x->excluir($p, $q, 'ZTEGCC7D7268')); $ok($e && $c === '', "excluir PON $p posição $q: nem conecta"); }
echo $falhas ? "\n$falhas FALHA(S)\n" : "\nTudo certo\n";
exit($falhas ? 1 : 0);
