<?php

namespace App\Support;

/** O que cada cargo pode usar (Configurações → Acesso por cargo). O Administrador pode tudo. */
class Permissao
{
    /** cargo (nivel) => nome na tela */
    public const CARGOS = ['Tecnico' => 'Técnico / Suporte', 'Financeiro' => 'Financeiro'];

    public static function whatsappLiberado(string $nivel): bool
    {
        if (strcasecmp($nivel, 'Administrador') === 0) {
            return true;
        }

        return isset(self::CARGOS[$nivel]) && Ajustes::get('permissoes', 'whatsapp_' . $nivel) !== '0'; // padrão: liberado
    }

    /** Dar baixa manual e cancelar cobrança: só Administrador e Financeiro (as rotas também conferem). */
    public static function financeiro($usuario = null): bool
    {
        $usuario ??= auth()->user();

        return $usuario && in_array(strtolower(trim((string) $usuario->nivel)), ['administrador', 'financeiro'], true);
    }

    public static function whatsapp($usuario = null): bool
    {
        $usuario ??= auth()->user();

        return $usuario ? self::whatsappLiberado((string) $usuario->nivel) : false;
    }
}
