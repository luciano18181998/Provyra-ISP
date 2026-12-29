<?php

namespace App\Support;

use App\Models\AsaasCarne;
use App\Models\BancoBoleto;

/**
 * Link curto da fatura no próprio site: /f/a476-<assinatura>. a = Asaas, b = boleto de banco.
 * A assinatura (chave do sistema) impede abrir a fatura de outra pessoa trocando o número.
 */
class FaturaLink
{
    public static function url(AsaasCarne|BancoBoleto $f): string
    {
        $ref = ($f instanceof AsaasCarne ? 'a' : 'b') . $f->id;

        return route('fatura.publica', $ref . '-' . self::assinatura($ref));
    }

    public static function achar(string $codigo): AsaasCarne|BancoBoleto|null
    {
        if (!preg_match('/^([ab])(\d{1,10})-([0-9a-f]{16})$/D', $codigo, $m) || !hash_equals(self::assinatura($m[1] . $m[2]), $m[3])) {
            return null;
        }

        return $m[1] === 'a' ? AsaasCarne::find((int) $m[2]) : BancoBoleto::find((int) $m[2]);
    }

    private static function assinatura(string $ref): string
    {
        return substr(hash_hmac('sha256', 'fatura:' . $ref, (string) config('app.key')), 0, 16);
    }
}
