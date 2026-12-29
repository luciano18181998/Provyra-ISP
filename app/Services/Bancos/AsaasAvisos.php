<?php

namespace App\Services\Bancos;

use App\Models\Cliente;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Quais avisos de cobrança o Asaas manda para o cliente (e-mail, SMS, WhatsApp,
 * robô de voz). Alguns canais são cobrados pelo Asaas a cada envio.
 * A escolha fica em Bancos / APIs → Asaas e vale por cliente no Asaas.
 */
class AsaasAvisos
{
    /** canal => [rótulo, campo da API do Asaas] */
    public const CANAIS = [
        'email' => ['E-mail', 'emailEnabledForCustomer'],
        'sms' => ['SMS', 'smsEnabledForCustomer'],
        'whatsapp' => ['WhatsApp', 'whatsappEnabledForCustomer'],
        'voz' => ['Ligação (robô de voz)', 'phoneCallEnabledForCustomer'],
    ];

    /** Canais ligados, ou null se nunca foi configurado (não mexe no Asaas). */
    public static function canais(): ?array
    {
        return self::ler(Asaas::config()['avisos'] ?? null);
    }

    /** Valor salvo -> lista de canais ('nenhum' = todos desligados; vazio = nunca configurado). */
    public static function ler($v): ?array
    {
        if (!is_string($v) || $v === '') {
            return null;
        }

        return array_values(array_intersect(array_keys(self::CANAIS), explode(',', $v)));
    }

    public static function configurado(): bool
    {
        return self::canais() !== null;
    }

    /** Para o cadastro de cliente novo: sem nenhum canal, desliga tudo de uma vez. */
    public static function camposCadastro(): array
    {
        return self::canais() === [] ? ['notificationDisabled' => true] : [];
    }

    /**
     * Aplica a escolha nos avisos de um cliente do Asaas.
     * Devolve quantos avisos foram alterados. Nunca lança exceção.
     */
    public static function aplicar(string $customerId): array
    {
        $canais = self::canais();

        if ($canais === null) {
            return ['alterados' => 0, 'erro' => null];
        }

        try {
            $http = Http::withHeaders(['accept' => 'application/json', 'access_token' => Asaas::chave()])->timeout(30);
            $r = $http->get(Asaas::url() . '/customers/' . $customerId . '/notifications');

            if (!$r->successful()) {
                return ['alterados' => 0, 'erro' => 'Asaas respondeu HTTP ' . $r->status() . ' ao ler os avisos'];
            }

            $mudancas = [];

            foreach ($r->json('data') ?? [] as $n) {
                if (!empty($n['deleted']) || empty($n['id'])) {
                    continue;
                }

                $item = [];

                foreach (self::CANAIS as $canal => [, $campo]) {
                    $quer = in_array($canal, $canais, true);

                    // Só manda o que muda
                    if (array_key_exists($campo, $n) && (bool) $n[$campo] !== $quer) {
                        $item[$campo] = $quer;
                    }
                }

                if ($item) {
                    $mudancas[] = ['id' => $n['id']] + $item;
                }
            }

            if (!$mudancas) {
                return ['alterados' => 0, 'erro' => null];
            }

            $p = $http->put(Asaas::url() . '/notifications/batch', ['customer' => $customerId, 'notifications' => $mudancas]);

            if ($p->successful()) {
                return ['alterados' => count($mudancas), 'erro' => null];
            }

            // Lote recusado: tenta um por um e conta o que passou
            $ok = 0;
            foreach ($mudancas as $m) {
                $ok += $http->put(Asaas::url() . '/notifications/batch', ['customer' => $customerId, 'notifications' => [$m]])->successful() ? 1 : 0;
            }

            return ['alterados' => $ok, 'erro' => $ok < count($mudancas) ? (count($mudancas) - $ok) . ' aviso(s) recusado(s) pelo Asaas' : null];
        } catch (Throwable $e) {
            Log::warning('Asaas avisos: ' . $e->getMessage(), ['customer' => $customerId]);

            return ['alterados' => 0, 'erro' => $e->getMessage()];
        }
    }

    /** Aplica em todos os clientes que já têm cadastro no Asaas. */
    public static function aplicarTodos(): array
    {
        $res = ['clientes' => 0, 'alterados' => 0, 'erros' => []];

        Cliente::whereNotNull('asaas_customer_id')->where('asaas_customer_id', '<>', '')
            ->select('id', 'nome', 'asaas_customer_id')
            ->chunkById(100, function ($clientes) use (&$res) {
                foreach ($clientes as $c) {
                    $r = self::aplicar($c->asaas_customer_id);
                    $res['clientes']++;
                    $res['alterados'] += $r['alterados'];
                    if ($r['erro']) {
                        $res['erros'][] = $c->nome . ': ' . $r['erro'];
                    }
                }
            });

        return $res;
    }
}
