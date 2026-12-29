<?php

namespace App\Services;

use Symfony\Component\Process\Process;

/**
 * Lê certificados A1 (.pfx/.p12).
 *
 * O OpenSSL 3 do servidor não abre, pelo PHP, arquivos .pfx gerados com
 * criptografia antiga (RC2-40/3DES), comuns em certificados emitidos por
 * certificadoras e exportados pelo Windows. Quando openssl_pkcs12_read falha,
 * tentamos de novo com o binário `openssl pkcs12 -legacy`, que carrega o
 * provider legacy. A senha vai por variável de ambiente (não aparece no ps).
 */
class CertificadoPfx
{
    /**
     * Retorna ['cert' => PEM, 'pkey' => PEM, 'extracerts' => [PEM...]] ou null
     * se o arquivo não puder ser aberto (senha errada ou formato inválido).
     */
    public static function ler(string $pfx, string $senha): ?array
    {
        $certs = [];

        if (@openssl_pkcs12_read($pfx, $certs, $senha)) {
            return $certs;
        }

        while (openssl_error_string() !== false) {
            // limpa a fila de erros do OpenSSL
        }

        return self::lerLegacy($pfx, $senha);
    }

    private static function lerLegacy(string $pfx, string $senha): ?array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pfx');

        if ($tmp === false) {
            return null;
        }

        try {
            @chmod($tmp, 0600);
            file_put_contents($tmp, $pfx);

            $proc = new Process(
                ['openssl', 'pkcs12', '-legacy', '-in', $tmp, '-passin', 'env:PFX_SENHA', '-nodes'],
                null,
                ['PFX_SENHA' => $senha]
            );
            $proc->setTimeout(20);
            $proc->run();

            if (!$proc->isSuccessful()) {
                return null;
            }

            $pem = $proc->getOutput();
        } catch (\Throwable) {
            return null;
        } finally {
            @unlink($tmp);
        }

        preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $pem, $c);
        preg_match('/-----BEGIN (?:RSA |EC )?PRIVATE KEY-----.+?-----END (?:RSA |EC )?PRIVATE KEY-----/s', $pem, $k);

        if (empty($c[0]) || empty($k[0])) {
            return null;
        }

        $chave = $k[0] . "\n";
        $todos = array_map(fn ($x) => $x . "\n", $c[0]);

        // o certificado principal é o que corresponde à chave privada
        $principal = 0;
        foreach ($todos as $i => $cert) {
            if (@openssl_x509_check_private_key($cert, $chave)) {
                $principal = $i;
                break;
            }
        }

        $cert = $todos[$principal];
        unset($todos[$principal]);

        return ['cert' => $cert, 'pkey' => $chave, 'extracerts' => array_values($todos)];
    }
}
