<?php

namespace App\Services;

use App\Support\Ajustes;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Bot do Telegram que avisa o grupo da empresa (carnês, PPPoE caiu/voltou...).
 * Token e grupo vêm da tela /configuracao; o .env fica só como reserva.
 */
class Telegram
{
    public static function token(): ?string
    {
        return Ajustes::get('telegram', 'bot_token') ?: (env('TELEGRAM_BOT_TOKEN') ?: null);
    }

    public static function chatId(): ?string
    {
        return Ajustes::get('telegram', 'chat_id') ?: (env('TELEGRAM_CHAT_ID') ?: null);
    }

    public static function configurado(): bool
    {
        return (bool) (self::token() && self::chatId());
    }

    /** "site", "arquivo" (.env) ou null */
    public static function origem(): ?string
    {
        if (Ajustes::get('telegram', 'bot_token')) {
            return 'site';
        }

        return env('TELEGRAM_BOT_TOKEN') ? 'arquivo' : null;
    }

    /** @return array{0: bool, 1: ?string} enviado?, erro */
    public static function enviar(string $texto): array
    {
        if (!self::configurado()) {
            return [false, 'bot/grupo do Telegram não configurado'];
        }

        try {
            $r = Http::timeout(15)->asForm()->post('https://api.telegram.org/bot' . self::token() . '/sendMessage', [
                'chat_id' => self::chatId(),
                'text' => mb_substr($texto, 0, 4000),
                'disable_web_page_preview' => 'true',
            ]);

            if ($r->successful() && $r->json('ok')) {
                return [true, null];
            }

            return [false, mb_substr((string) ($r->json('description') ?? ('HTTP ' . $r->status())), 0, 150)];
        } catch (Throwable $e) {
            Log::warning('Telegram: falha de conexão', ['erro' => str_replace((string) self::token(), '***', $e->getMessage())]);

            return [false, 'falha de conexão com o Telegram'];
        }
    }
}
