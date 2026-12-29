<?php

namespace App\Services;

use App\Support\Ajustes;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cloudflare Turnstile ("não sou um robô") no login da equipe, no "Esqueci minha senha"
 * e nas páginas públicas (Área do Cliente, 2ª via, desbloqueio, contato).
 * Chaves em Configurações do Sistema (a secreta fica criptografada). Sem chaves = desligado.
 * Se a Cloudflare não responder, deixa passar (o limite de tentativas continua valendo),
 * para a equipe não ficar trancada para fora por causa de um problema da Cloudflare.
 */
class Turnstile
{
    public const SCRIPT = 'https://challenges.cloudflare.com/turnstile/v0/api.js';
    private const VERIFICAR = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public static function chaveSite(): ?string
    {
        return Ajustes::get('turnstile', 'site_key');
    }

    public static function temChaves(): bool
    {
        return (bool) (self::chaveSite() && Ajustes::get('turnstile', 'secret_key'));
    }

    /** Ligado só depois do teste em Configurações (evita trancar a equipe com chave errada). */
    public static function ativo(): bool
    {
        return self::temChaves() && Ajustes::get('turnstile', 'ativo') === '1';
    }

    /** Páginas públicas que podem ter a caixinha (liga/desliga em Configurações; padrão: ligada). */
    public const PAGINAS = [
        'portal'      => 'Login da Área do Cliente',
        'segunda_via' => '2ª via do boleto',
        'desbloqueio' => 'Desbloqueio de confiança',
        'contato'     => 'Formulário de contato',
    ];

    public const MSG = 'Confirme que você não é um robô (marque a caixinha) e tente de novo.';

    /** Caixinha ligada nesta página pública? (precisa do Turnstile ativo) */
    public static function naPagina(string $pagina): bool
    {
        return self::ativo() && Ajustes::get('turnstile', 'pg_' . $pagina) !== '0';
    }

    /** Confere a caixinha de uma página pública (true se a página estiver sem caixinha). */
    public static function conferePagina(string $pagina, \Illuminate\Http\Request $request): bool
    {
        if (!self::naPagina($pagina)) {
            return true;
        }

        return self::confere($request->input('cf-turnstile-response'), $request->ip());
    }

    /**
     * true = humano (ou Turnstile desligado / Cloudflare fora do ar).
     * $teste = true: confere mesmo desligado e NÃO libera se a Cloudflare falhar (usado para ativar).
     */
    public static function confere(?string $token, ?string $ip, bool $teste = false): bool
    {
        if (!$teste && !self::ativo()) {
            return true;
        }
        if ($teste && !self::temChaves()) {
            return false;
        }
        if (!$token) {
            return false;
        }

        try {
            $r = Http::asForm()->timeout(8)->post(self::VERIFICAR, [
                'secret' => Ajustes::get('turnstile', 'secret_key'),
                'response' => $token,
                'remoteip' => $ip,
            ]);
        } catch (Throwable $e) {
            Log::warning('Turnstile: Cloudflare não respondeu; login liberado só com o limite de tentativas', ['erro' => $e->getMessage()]);

            return !$teste;
        }

        if ($r->serverError()) {
            Log::warning('Turnstile: Cloudflare com erro HTTP ' . $r->status() . '; login liberado só com o limite de tentativas');

            return !$teste;
        }

        if (!$r->json('success')) {
            Log::notice('Turnstile: verificação recusada', ['ip' => $ip, 'codigos' => $r->json('error-codes')]);

            return false;
        }

        return true;
    }
}
