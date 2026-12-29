<?php

namespace App\Services\Bancos;

use App\Models\BancoBoleto;
use App\Models\Cliente;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Base comum para as integrações de boleto (Sicoob, Itaú, Bradesco).
 *
 * Cada banco implementa:
 *  - registrar(): registra o boleto no banco e devolve os dados gerados
 *  - consultar(): devolve o status normalizado (PENDING/RECEIVED/CANCELED) e dados de pagamento
 *  - baixar():    cancela/baixa o boleto no banco
 */
abstract class BancoService
{
    protected array $config;

    public function __construct(protected string $banco)
    {
        \App\Models\BancoConfiguracao::aplicarNoConfig();

        $this->config = config('bancos.' . $banco, []);
    }

    /** Obtém o token OAuth do banco (cada banco implementa). */
    abstract protected function token(): string;

    /** Usado pelo botão "Testar conexão" da tela de configuração. */
    public function testarConexao(): string
    {
        $token = $this->token();

        if ($this->ambiente() === 'sandbox' && $this->banco === 'sicoob') {
            return 'Sandbox Sicoob: token fixo configurado (o teste real acontece ao gerar um boleto).';
        }

        return 'Conexão OK: token obtido (' . substr($token, 0, 8) . '...).';
    }

    /**
     * @return array{nosso_numero:?string,id_externo:?string,linha_digitavel:?string,codigo_barras:?string,pix_copia_cola:?string,resposta:array}
     */
    abstract public function registrar(BancoBoleto $boleto, Cliente $cliente): array;

    /**
     * @return array{status:string,data_pagamento:?string,valor_pago:?float,resposta:array}
     */
    abstract public function consultar(BancoBoleto $boleto): array;

    abstract public function baixar(BancoBoleto $boleto): void;

    /** PDF do boleto (binário) ou null se o banco não fornecer via API. */
    public function pdf(BancoBoleto $boleto): ?string
    {
        return null;
    }

    /** Dias depois do vencimento em que o banco ainda aceita o pagamento (Bancos / APIs → Multa, juros). */
    public static function diasLimite(): int
    {
        $d = (int) config('bancos.dias_limite_pagamento', 59);

        return $d >= 1 && $d <= 365 ? $d : 59;
    }

    public function ativo(): bool
    {
        return (bool) ($this->config['ativo'] ?? false);
    }

    protected function ambiente(): string
    {
        return ($this->config['ambiente'] ?? 'sandbox') === 'producao' ? 'producao' : 'sandbox';
    }

    protected function url(string $chave): ?string
    {
        return $this->config['urls'][$this->ambiente()][$chave] ?? null;
    }

    /** Cliente HTTP com certificado mTLS configurado. */
    protected function http(): PendingRequest
    {
        $opcoes = [];

        $cert = $this->caminho($this->config['certificado'] ?? null);
        $chave = $this->caminho($this->config['chave'] ?? null);
        $senha = $this->config['senha_certificado'] ?? null;

        if ($cert) {
            $opcoes['cert'] = $senha ? [$cert, $senha] : $cert;
        }

        if ($chave) {
            $opcoes['ssl_key'] = $senha ? [$chave, $senha] : $chave;
        }

        return Http::withOptions($opcoes)
            ->acceptJson()
            ->timeout(30);
    }

    protected function caminho(?string $arquivo): ?string
    {
        if (!$arquivo) {
            return null;
        }

        $path = str_starts_with($arquivo, '/') ? $arquivo : storage_path('app/' . ltrim($arquivo, '/'));

        if (!is_readable($path)) {
            throw new RuntimeException("Certificado não encontrado ou sem permissão de leitura: {$path}");
        }

        return $path;
    }

    protected function falha(string $acao, Response $response): RuntimeException
    {
        return new RuntimeException(
            sprintf('%s: erro ao %s (HTTP %d): %s', ucfirst($this->banco), $acao, $response->status(), $response->body())
        );
    }

    protected function exigir(array $chaves): void
    {
        $faltando = array_filter($chaves, fn ($c) => empty($this->config[$c]));

        if ($faltando) {
            throw new RuntimeException(
                ucfirst($this->banco) . ': configure no .env: ' . implode(', ', $faltando)
            );
        }
    }

    protected static function digitos(?string $valor): string
    {
        return preg_replace('/\D/', '', (string) $valor);
    }

    protected static function texto(?string $valor, int $max): string
    {
        $valor = trim((string) $valor);
        $semAcento = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $valor);

        return mb_substr($semAcento !== false ? $semAcento : $valor, 0, $max);
    }

    /** Dados do pagador já normalizados a partir do Cliente. */
    protected function pagador(Cliente $cliente): array
    {
        $doc = self::digitos($cliente->cpf);

        if (!in_array(strlen($doc), [11, 14], true)) {
            throw new RuntimeException("CPF/CNPJ do cliente {$cliente->nome} inválido.");
        }

        // O banco recusa boleto com endereço incompleto: avisa tudo o que falta de uma vez
        $cep = self::digitos($cliente->cep);
        $uf = strtoupper(trim((string) ($cliente->uf ?: config('bancos.uf_padrao'))));
        $falta = array_keys(array_filter([
            'Nome' => trim((string) $cliente->nome) === '',
            'Rua' => trim((string) $cliente->rua) === '',
            'Bairro' => trim((string) $cliente->bairro) === '',
            'Cidade' => trim((string) ($cliente->cidade ?: config('bancos.cidade_padrao'))) === '',
            'UF' => !preg_match('/^[A-Z]{2}$/', $uf),
            'CEP' => strlen($cep) !== 8 || $cep === '00000000',
        ]));
        if ($falta) {
            throw new RuntimeException("Cadastro do cliente {$cliente->nome} incompleto para gerar boleto. Falta: " . implode(', ', $falta) . '. Complete em Clientes → Editar e tente de novo.');
        }

        return [
            'documento' => $doc,
            'tipo' => strlen($doc) === 14 ? 'J' : 'F',
            'nome' => self::texto($cliente->nome, 40),
            'endereco' => self::texto(trim(($cliente->rua ?? '') . ' ' . ($cliente->numero_casa ?? '')), 40),
            'rua' => self::texto($cliente->rua, 40),
            'numero' => self::texto($cliente->numero_casa ?: 'SN', 10),
            'bairro' => self::texto($cliente->bairro, 30),
            'cep' => str_pad(self::digitos($cliente->cep), 8, '0', STR_PAD_LEFT),
            'cidade' => self::texto($cliente->cidade ?? config('bancos.cidade_padrao'), 30),
            'uf' => strtoupper(self::texto($cliente->uf ?? config('bancos.uf_padrao'), 2)),
            'email' => $cliente->email,
        ];
    }
}
