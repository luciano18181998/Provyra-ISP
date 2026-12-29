<?php

namespace App\Services\NFCom;

use DOMDocument;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Comunicação SOAP 1.2 com o autorizador da NFCom (SVRS) usando o certificado A1 (mTLS).
 * A cadeia TLS da SVRS é ICP-Brasil: validada com resources/nfcom/icp-brasil-v10.pem.
 */
class Sefaz
{
    private const HOSTS = [
        1 => 'https://nfcom.svrs.rs.gov.br',
        2 => 'https://nfcom-homologacao.svrs.rs.gov.br',
    ];

    // serviço => [nome do .asmx, operação]
    private const SERVICOS = [
        'recepcao' => ['NFComRecepcao', 'nfcomRecepcao'],
        'status' => ['NFComStatusServico', 'nfcomStatusServicoNF'],
        'consulta' => ['NFComConsulta', 'nfcomConsultaNF'],
        'evento' => ['NFComRecepcaoEvento', 'nfcomRecepcaoEvento'],
    ];

    public function __construct(private int $ambiente, private string $certPath, private string $keyPath)
    {
    }

    /** Envia e devolve o XML de retorno (já extraído do envelope SOAP). */
    public function enviar(string $servico, string $xml): string
    {
        [$nome, $operacao] = self::SERVICOS[$servico];
        $ns = 'http://www.portalfiscal.inf.br/nfcom/wsdl/' . $nome;
        $url = self::HOSTS[$this->ambiente] . "/WS/{$nome}/{$nome}.asmx";

        // A recepção da NFCom recebe o XML compactado (gzip) em Base64
        $dados = $servico === 'recepcao' ? base64_encode(gzencode($xml)) : $xml;

        $envelope = '<?xml version="1.0" encoding="utf-8"?>'
            . '<soap12:Envelope xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns:soap12="http://www.w3.org/2003/05/soap-envelope">'
            . '<soap12:Body><nfcomDadosMsg xmlns="' . $ns . '">' . $dados . '</nfcomDadosMsg></soap12:Body></soap12:Envelope>';

        $response = Http::withOptions([
            'cert' => $this->certPath,
            'ssl_key' => $this->keyPath,
            'verify' => resource_path('nfcom/icp-brasil-v10.pem'),
        ])
            ->timeout(60)
            ->withBody($envelope, 'application/soap+xml; charset=utf-8; action="' . $ns . '/' . $operacao . '"')
            ->post($url);

        if (!$response->successful()) {
            throw new RuntimeException("SEFAZ respondeu HTTP {$response->status()} em {$nome}: " . mb_substr(strip_tags($response->body()), 0, 400));
        }

        return $this->extrair($response->body());
    }

    private function extrair(string $soap): string
    {
        $dom = new DOMDocument();

        if (!@$dom->loadXML($soap)) {
            throw new RuntimeException('Resposta inválida da SEFAZ: ' . mb_substr($soap, 0, 300));
        }

        $result = $dom->getElementsByTagName('nfcomResultMsg')->item(0);

        if (!$result) {
            $fault = $dom->getElementsByTagName('Text')->item(0) ?? $dom->getElementsByTagName('faultstring')->item(0);
            throw new RuntimeException('SEFAZ: ' . ($fault ? $fault->textContent : 'resposta sem nfcomResultMsg'));
        }

        // O retorno vem como XML filho ou como texto (às vezes gzip+base64)
        foreach ($result->childNodes as $filho) {
            if ($filho->nodeType === XML_ELEMENT_NODE) {
                return $dom->saveXML($filho);
            }
        }

        $texto = trim($result->textContent);

        if ($texto !== '' && $texto[0] !== '<' && ($bin = base64_decode($texto, true)) !== false) {
            $texto = @gzdecode($bin) ?: $bin;
        }

        return $texto;
    }
}
