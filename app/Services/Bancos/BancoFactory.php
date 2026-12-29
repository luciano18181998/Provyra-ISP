<?php

namespace App\Services\Bancos;

use InvalidArgumentException;

class BancoFactory
{
    public static function make(string $banco): BancoService
    {
        return match ($banco) {
            'sicoob' => new SicoobService(),
            'itau' => new ItauService(),
            'bradesco' => new BradescoService(),
            default => throw new InvalidArgumentException("Banco não suportado: {$banco}"),
        };
    }

    /** Bancos com SICOOB_ATIVO / ITAU_ATIVO / BRADESCO_ATIVO = true no .env */
    public static function ativos(): array
    {
        return array_filter(
            \App\Models\BancoBoleto::BANCOS,
            fn ($nome, $chave) => self::make($chave)->ativo(),
            ARRAY_FILTER_USE_BOTH
        );
    }
}
