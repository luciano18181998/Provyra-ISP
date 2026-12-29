<?php
// OLT Cianet de mentira, só em 127.0.0.1. Uso: php servidor.php <porta> <modo> <arquivo de comandos>
[, $porta, $modo, $reg] = $argv;
$srv = stream_socket_server("tcp://127.0.0.1:$porta", $n, $e) ?: exit("$e\n");
$onus = [1 => 'HWTC844F00A6', 2 => 'ZTEGCC7D7268', 4 => '42066A2A02B0'];
if ($modo === 'cadastrada') $onus[5] = 'HWTCFBC5BDA8';
if ($modo === 'cheia') for ($i = 1; $i <= 128; $i++) $onus[$i] = sprintf('TEST%08X', $i);
while ($c = @stream_socket_accept($srv, 600)) {
    $diz = function ($t) use ($c) { @fwrite($c, str_replace("\n", "\r\n", $t)); };
    $le = function ($eco = true) use ($c) {
        $l = '';
        while (($b = fread($c, 1)) !== false && $b !== '') {
            if ($b === "\xFF") { $x = ord(fread($c, 1)); if ($x >= 251) fread($c, 1); continue; }
            if ($b === "\r") { fread($c, 1); if ($eco) fwrite($c, "\r\n"); return $l; }
            if ($eco) fwrite($c, $b);
            $l .= $b;
        }
        return null;
    };
    $log = fn ($t) => file_put_contents($reg, "$t\n", FILE_APPEND);
    $pagina = function ($t) use ($c, $diz) {
        foreach (array_chunk(explode("\n", $t), 6) as $i => $p) {
            if ($i) { fwrite($c, "\r\n\x1b[7m---- More ( Press 'Q' to quit ) ----\x1b[0m"); while (($b = fread($c, 1)) === "\0"); fwrite($c, "\r" . str_repeat(' ', 40) . "\r"); }
            $diz(implode("\n", $p));
        }
    };
    $log('CONEXAO');
    fwrite($c, "\xFF\xFB\x01\xFF"); usleep(50000); fwrite($c, "\xFB\x03\xFF\xFD\x18\xFF\xFD\x1F"); // IAC partido ao meio
    $diz("\n****\n**  GPON OLT\n****\n\n>>User name:");
    $u = $le();
    if ($modo === 'trava') { $diz("VTYSH[998]: stack:0xbefa1000-0xbefc2000\n"); fclose($c); continue; }
    $diz("\n>>User password:");
    $s = $le(false);
    if ($u !== 'teste' || $s !== 'segredo') { $diz("\n  user name or password is invalid\n\n>>User name:"); $le(); fclose($c); continue; }
    $diz("\n\nOLT> ");
    $m = ''; $priv = '>';
    while (($l = $le()) !== null) {
        if ($l === '') { $diz("OLT$m$priv "); continue; }
        $log($l);
        if ($l === 'enable') { if ($modo === 'enable') { $diz('Password:'); if ($le(false) !== 'chave') { $diz("Error password\nPassword:"); continue; } $diz("\n"); } $priv = '#'; }
        elseif ($l === 'config') $m = '(config)';
        elseif ($l === 'interface gpon 0/0') $m = '(config-interface-gpon-0/0)';
        elseif ($l === 'exit') { if ($m === '(config-interface-gpon-0/0)') $m = '(config)'; elseif ($m) $m = ''; else { fclose($c); continue 2; } }
        elseif ($l === 'show ont autofind all') {
            if ($modo === 'mudo') { sleep(60); }
            if ($modo === 'pergunta') { $diz('Continue? (y/n)'); $log('RESPOSTA ' . $le()); $diz("OLT$m$priv "); continue; }
            if ($modo === 'estranho') $diz("Waiting:\n  slot 0 port 3 HWTCFBC5BDA8\n  Total: 1\n");
            elseif ($modo === 'real' || $modo === 'infoestranho') $pagina(<<<'T'
-----------------------------------------------------------------------------
  Number                 : 1
  Frame/Slot             : 0/0
  Port                   : 6
  Logic ID               : 13
  Ont SN                 : 48575443FBC5BDA8 (HWTC-FBC5BDA8)
  Password               :
  Loid                   :
  Loid Password          :
  OMCC Ver               : 0xB0
  Vendor ID              : HWTC
  Ont Version            : 15AD.A
  Ont Software Version   : V5R020C00S270
  Equipment ID           : HG8145V5
  Last autofind time     : Wed Jan  5 12:55:13 2000
 ----------------------------------------------------------------------------
  Number                 : 2
  Frame/Slot             : 0/0
  Port                   : 6
  Logic ID               : 14
  Ont SN                 : 48575443CB089BAA (HWTC-CB089BAA)
  Password               :
  Loid                   :
  Loid Password          :
  OMCC Ver               : 0xB0
  Vendor ID              : HWTC
  Ont Version            : 15AD.A
  Ont Software Version   : V5R020C00S270
  Equipment ID           : HG8145V5
  Last autofind time     : Wed Jan  5 12:55:13 2000
 ----------------------------------------------------------------------------
  Number                 : 3
  Frame/Slot             : 0/0
  Port                   : 6
  Logic ID               : 15
  Ont SN                 : 485754434599CBA3 (HWTC-4599CBA3)
  Password               :
  Loid                   :
  Loid Password          :
  OMCC Ver               : 0xB0
  Vendor ID              : HWTC
  Ont Version            : 15AD.A
  Ont Software Version   : V5R020C00S270
  Equipment ID           : HG8145V5
  Last autofind time     : Wed Jan  5 12:55:13 2000
 ----------------------------------------------------------------------------
  Total: 3

T);
            elseif ($modo === 'vazio') $diz("  Total: 0\n");
            elseif ($modo === 'blocos') $pagina("  -----\n  Number         : 1\n  F/S/P          : 0/0/3\n  Ont SN         : 48575443FBC5BDA8 (HWTC-FBC5BDA8)\n  Password       : 0x0000000000000000\n  Last time      : 2026-12-27 10:00:00\n  -----\n  The total number of autofind ONTs are 1\n");
            else $diz("  F/S P  SN\n  ----------\n  0/0 3  HWTCFBC5BDA8\n  0/0 4  42066A2A02B1\n  ----------\n  Total: " . ($modo === 'total' ? 3 : 2) . "\n");
        } elseif (preg_match('~^show ont info 0/0 (\d) all$~', $l, $x)) {
            if ($modo === 'infoestranho') { $diz("  HWTC844F00A6 na 1\n"); $diz("OLT$m$priv "); continue; }
            ksort($onus); $t = "  F/S P  ONT  SN            Control  Run\n  -------------\n";
            foreach ($onus as $p => $sn) $t .= sprintf("  0/0 %d  %3d  %s  active   %s\n", $x[1], $p, $sn, $p === 2 ? 'offline' : 'online');
            $pagina($t . "  -------------\n  Total: " . count($onus) . ", online " . count($onus) . "\n");
        } elseif (preg_match('~^ont add (\d) (\d+) sn-auth "(\w{12})" ont-lineprofile-name (vlan10\d) ont-srvprofile-name \4$~', $l, $x)) {
            if ($modo === 'cai') { fclose($c); continue 2; }
            if ($modo === 'naoentra') $diz("  Error: add failed\n"); else $onus[(int) $x[2]] = $x[3];
            if ($modo === 'some') unset($onus[1]);
        } elseif ($m === '(config-interface-gpon-0/0)' && preg_match('~^ont delete (\d) (\d+)$~', $l, $x)) {
            if ($modo === 'cai') { fclose($c); continue 2; }
            if ($modo === 'delpergunta') { $diz('Are you sure to delete? (y/n):'); $log('RESPOSTA ' . $le()); }
            if ($modo === 'naoapaga') $diz("  Unknown command\n"); else unset($onus[(int) $x[2]]);
            if ($modo === 'some') unset($onus[1]);
        } elseif ($l === 'save') { if ($modo === 'savepergunta') { $diz('Are you sure? (y/n):'); $log('RESPOSTA ' . $le()); } $diz($modo === 'savefalha' ? "  Failed to write\n" : "  Configuration saved successfully\n"); }
        else $diz("  Unknown command\n");
        $diz("OLT$m$priv ");
    }
}
