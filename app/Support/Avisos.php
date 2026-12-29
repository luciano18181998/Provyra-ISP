<?php

namespace App\Support;

use App\Services\CarneAvisoService;
use App\Services\Telegram;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Liga/desliga dos avisos para a empresa, por tipo e por canal (Configurações → Avisos).
 * Guardado em Ajustes, grupo "avisos". Sem nada salvo, vale o que já era antes da tela existir.
 */
class Avisos
{
    /** tipo => [nome na tela, e-mail ligado por padrão, Telegram ligado por padrão] */
    public const TIPOS = [
        'carne_criado' => ['Carnê criado automaticamente', true, true],
        'carne_acabando' => ['Carnê acabando ou que já acabou', true, true],
        'pppoe' => ['Cliente (PPPoE) caiu ou voltou', true, true],
        'onu_nova' => ['ONU nova apareceu na OLT', false, true],
        'contato' => ['Alguém pediu contato pelo site', true, true],
    ];

    public const CANAIS = ['email' => 'E-mail', 'telegram' => 'Telegram'];

    /** Chave geral do canal. */
    public static function canal(string $canal): bool
    {
        return Ajustes::get('avisos', 'canal_' . $canal) !== '0';
    }

    /** Só a marcação do tipo, sem olhar a chave geral (é o que a tela mostra). */
    public static function marcado(string $tipo, string $canal): bool
    {
        // Dois avisos já tinham opção própria em outra tela: usa a mesma, para não haver duas verdades
        if ($tipo === 'contato' && $canal === 'telegram') {
            return Ajustes::get('site', 'contato_telegram') !== '0';
        }
        if ($tipo === 'carne_acabando') {
            $c = CarneAvisoService::config();
            if (!$c['ativo'] || ($canal === 'telegram' && !$c['telegram'])) {
                return false;
            }
            if ($canal === 'telegram') {
                return true;
            }
        }

        $v = Ajustes::get('avisos', $tipo . '_' . $canal);

        return $v === null ? self::TIPOS[$tipo][$canal === 'email' ? 1 : 2] : $v === '1';
    }

    public static function ligado(string $tipo, string $canal): bool
    {
        return self::canal($canal) && self::marcado($tipo, $canal);
    }

    /** @return string[] */
    public static function emails(string $tipo): array
    {
        $carne = CarneAvisoService::config()['emails']; // também editável no painel inicial
        $lista = match ($tipo) {
            'contato' => Ajustes::emailContato(),
            'carne_criado', 'carne_acabando' => $carne,
            'pppoe' => Ajustes::get('avisos', 'emails') ?: env('EMAIL_SUPORTE_DESTINO'),
            default => Ajustes::get('avisos', 'emails') ?: $carne,
        };

        return array_values(array_filter(array_map('trim', explode(',', (string) $lista))));
    }

    /** @return array{0: string[], 1: string[]} canais que deram certo, erros */
    public static function enviar(string $tipo, string $assunto, string $texto): array
    {
        $canais = [];
        $erros = [];

        if (self::ligado($tipo, 'telegram')) {
            [$foi, $erro] = Telegram::enviar($texto);
            $foi ? $canais[] = 'telegram' : $erros[] = 'Telegram: ' . $erro;
        }

        if (self::ligado($tipo, 'email') && $para = self::emails($tipo)) {
            try {
                Mail::raw($texto, fn ($m) => $m->to($para)->subject($assunto));
                $canais[] = 'email';
            } catch (Throwable $e) {
                $erros[] = 'E-mail: ' . mb_substr($e->getMessage(), 0, 150);
                Log::warning("Aviso {$tipo}: e-mail falhou", ['erro' => $e->getMessage()]);
            }
        }

        if (!$canais && !$erros) {
            $erros[] = 'Nenhum canal ligado para este aviso (Configurações → Avisos)';
        }

        return [$canais, $erros];
    }

    /** Grava a tela inteira. $marcados: ['pppoe_email' => '1', ...] (o que não vier fica desligado). */
    public static function salvar(array $canais, array $marcados, string $emails, ?int $usuarioId): void
    {
        $v = ['emails' => $emails ?: null];
        foreach (array_keys(self::CANAIS) as $c) {
            $v['canal_' . $c] = empty($canais[$c]) ? '0' : '1';
            foreach (array_keys(self::TIPOS) as $t) {
                $v[$t . '_' . $c] = empty($marcados[$t . '_' . $c]) ? '0' : '1';
            }
        }
        Ajustes::salvar('avisos', $v, $usuarioId);
        Ajustes::salvar('site', ['contato_telegram' => $v['contato_telegram']], $usuarioId);

        $carne = CarneAvisoService::config();
        CarneAvisoService::salvarConfig([
            'ativo' => $v['carne_acabando_email'] === '1' || $v['carne_acabando_telegram'] === '1',
            'telegram' => $v['carne_acabando_telegram'] === '1',
            'emails' => $emails,
        ] + $carne);
    }
}
