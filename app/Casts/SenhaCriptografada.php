<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Senha guardada criptografada com a APP_KEY do .env (MikroTik e PPPoE).
 * Precisa ser reversível: o sistema usa a senha para entrar na RB e gravar no roteador.
 * Aceita ler senha antiga, ainda em texto puro (antes da migration, ou backup antigo restaurado).
 */
class SenhaCriptografada implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return self::abrir($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return self::fechar($value);
    }

    /** Sempre criptografa: não tenta adivinhar se o texto digitado já veio criptografado. */
    public static function fechar(mixed $senha): ?string
    {
        return $senha === null || $senha === '' ? $senha : Crypt::encryptString((string) $senha);
    }

    /** Com a APP_KEY errada dá erro, em vez de mandar o texto criptografado como senha para a RB. */
    public static function abrir(?string $gravado): ?string
    {
        return self::criptografada($gravado) ? Crypt::decryptString($gravado) : $gravado;
    }

    /** Tem o formato do Laravel: base64 de um JSON com iv, value e mac. */
    public static function criptografada(?string $gravado): bool
    {
        if ($gravado === null || strlen($gravado) < 100) {
            return false;
        }
        $d = json_decode((string) base64_decode($gravado, true), true);

        return is_array($d) && isset($d['iv'], $d['value'], $d['mac']);
    }
}
