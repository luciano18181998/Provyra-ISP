<?php

namespace App\Services\NFCom;

use DOMDocument;
use RuntimeException;

/**
 * Assinatura XMLDSig enveloped no padrão dos DF-e (RSA-SHA1, C14N),
 * conforme xmldsig-core-schema_v1.01.xsd da NFCom.
 */
class Assinador
{
    private const DS = 'http://www.w3.org/2000/09/xmldsig#';
    private const C14N = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';

    public function __construct(private string $certPem, private string $keyPem)
    {
    }

    /**
     * @param string $tag     elemento a assinar (ex.: infNFCom, infEvento) - precisa ter atributo Id
     * @param string $raiz    elemento onde a Signature é inserida como último filho (ex.: NFCom, eventoNFCom)
     */
    public function assinar(string $xml, string $tag, string $raiz): string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = false;
        $dom->loadXML($xml);

        $no = $dom->getElementsByTagName($tag)->item(0);
        $root = $dom->getElementsByTagName($raiz)->item(0);

        if (!$no || !$root || !$no->getAttribute('Id')) {
            throw new RuntimeException("Elemento {$tag} com Id não encontrado para assinar.");
        }

        $digest = base64_encode(sha1($no->C14N(false, false), true));

        $sig = $dom->createElementNS(self::DS, 'Signature');
        $root->appendChild($sig);

        $si = $dom->createElementNS(self::DS, 'SignedInfo');
        $sig->appendChild($si);
        $this->alg($dom, $si, 'CanonicalizationMethod', self::C14N);
        $this->alg($dom, $si, 'SignatureMethod', self::DS . 'rsa-sha1');

        $ref = $dom->createElementNS(self::DS, 'Reference');
        $ref->setAttribute('URI', '#' . $no->getAttribute('Id'));
        $si->appendChild($ref);

        $tr = $dom->createElementNS(self::DS, 'Transforms');
        $ref->appendChild($tr);
        $this->alg($dom, $tr, 'Transform', self::DS . 'enveloped-signature');
        $this->alg($dom, $tr, 'Transform', self::C14N);
        $this->alg($dom, $ref, 'DigestMethod', self::DS . 'sha1');
        $ref->appendChild($dom->createElementNS(self::DS, 'DigestValue', $digest));

        $chave = openssl_pkey_get_private($this->keyPem);

        if (!$chave || !openssl_sign($si->C14N(false, false), $assinatura, $chave, OPENSSL_ALGO_SHA1)) {
            throw new RuntimeException('Falha ao assinar com o certificado: ' . openssl_error_string());
        }

        $sig->appendChild($dom->createElementNS(self::DS, 'SignatureValue', base64_encode($assinatura)));

        $ki = $dom->createElementNS(self::DS, 'KeyInfo');
        $x509 = $dom->createElementNS(self::DS, 'X509Data');
        $x509->appendChild($dom->createElementNS(self::DS, 'X509Certificate', $this->certBase64()));
        $ki->appendChild($x509);
        $sig->appendChild($ki);

        return $dom->saveXML($dom->documentElement);
    }

    private function alg(DOMDocument $dom, $pai, string $nome, string $algoritmo): void
    {
        $el = $dom->createElementNS(self::DS, $nome);
        $el->setAttribute('Algorithm', $algoritmo);
        $pai->appendChild($el);
    }

    private function certBase64(): string
    {
        // Só o certificado do titular (primeiro bloco do PEM)
        preg_match('/-----BEGIN CERTIFICATE-----(.+?)-----END CERTIFICATE-----/s', $this->certPem, $m);

        return preg_replace('/\s+/', '', $m[1] ?? '');
    }
}
