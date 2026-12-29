<?php

namespace App\Support;

use App\Models\Configuracao;
use Throwable;

/** Nome e arquivos da marca de cada provedor (vem de Configurações; nada fixo no código). */
class Marca
{
    private static ?string $nome = null;

    public static function nome(): string
    {
        if (self::$nome === null) {
            try {
                self::$nome = trim((string) optional(Configuracao::first())->nome_empresa) ?: 'Provyra ISP';
            } catch (Throwable $e) {
                self::$nome = 'Provyra ISP';
            }
        }

        return self::$nome;
    }

    /** Nome do app da equipe, ex.: "Provyra Gestão". */
    public static function gestao(): string
    {
        return self::nome() . ' Gestão';
    }

    /** APK do app do cliente / da equipe, se o provedor colocou em public/app (senão o link some). */
    public static function apkCliente(): ?string
    {
        foreach (glob(public_path('app/*.apk')) ?: [] as $f) {
            if (!str_contains(strtolower(basename($f)), 'gestao')) {
                return '/app/' . basename($f);
            }
        }

        return null;
    }

    public static function apkGestao(): ?string
    {
        foreach (glob(public_path('app/*.apk')) ?: [] as $f) {
            if (str_contains(strtolower(basename($f)), 'gestao')) {
                return '/app/' . basename($f);
            }
        }

        return null;
    }
}
