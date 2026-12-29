<?php

namespace App\Support;

use App\Models\BancoConfiguracao;
use Throwable;

/**
 * Ajustes editados na tela /configuracao que antes ficavam no .env.
 * Ficam na tabela banco_configuracoes (campo "credenciais" criptografado com a APP_KEY),
 * em linhas próprias: "telegram" (bot_token, chat_id) e "site" (email_contato).
 */
class Ajustes
{
    private static array $cache = [];

    public static function todos(string $grupo): array
    {
        if (!array_key_exists($grupo, self::$cache)) {
            try {
                self::$cache[$grupo] = BancoConfiguracao::where('banco', $grupo)->first()?->credenciais ?? [];
            } catch (Throwable $e) {
                report($e);
                self::$cache[$grupo] = [];
            }
        }

        return self::$cache[$grupo];
    }

    public static function get(string $grupo, string $chave): ?string
    {
        $v = self::todos($grupo)[$chave] ?? null;

        return ($v === null || $v === '') ? null : (string) $v;
    }

    /** Grava as chaves informadas (null apaga a chave) mantendo as demais. */
    public static function salvar(string $grupo, array $valores, ?int $usuarioId = null): void
    {
        $linha = BancoConfiguracao::firstOrNew(['banco' => $grupo], ['ativo' => true, 'ambiente' => 'producao', 'credenciais' => []]);
        $atual = $linha->credenciais ?? [];

        foreach ($valores as $k => $v) {
            if ($v === null || $v === '') {
                unset($atual[$k]);
            } else {
                $atual[$k] = $v;
            }
        }

        $linha->credenciais = $atual;
        $linha->atualizado_por = $usuarioId;
        $linha->save();

        unset(self::$cache[$grupo]);
    }

    /** O provedor emite nota fiscal? Padrão: sim. Desligado, some do menu e nenhum pagamento entra na fila. */
    public static function emiteNota(): bool
    {
        return self::get('nota', 'emite') !== '0';
    }

    /** E-mail(s) que recebem o formulário "Contato" do site. */
    public static function emailContato(): ?string
    {
        return self::get('site', 'email_contato') ?: (env('EMAIL_CONTATO_DESTINO') ?: null);
    }
}
