<?php

namespace App\Services\Bancos;

use App\Models\BancoConfiguracao;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Acesso às credenciais do Asaas.
 * Prioridade: o que o Administrador salvou em Bancos / APIs; senão, ASAAS_API_KEY / ASAAS_URL do .env.
 */
class Asaas
{
    public static function config(): array
    {
        BancoConfiguracao::aplicarNoConfig();

        return config('bancos.asaas', []);
    }

    /** Multa e juros de Bancos / APIs → Multa, juros e padrões, no formato do Asaas. */
    public static function multaJuros(): array
    {
        BancoConfiguracao::aplicarNoConfig();
        $multa = (float) str_replace(',', '.', (string) config('bancos.multa_percentual'));
        $juros = (float) str_replace(',', '.', (string) config('bancos.juros_mes_percentual'));
        $r = [];

        if ($multa > 0) {
            $r['fine'] = ['value' => $multa, 'type' => 'PERCENTAGE'];
        }
        if ($juros > 0) {
            $r['interest'] = ['value' => $juros];
        }

        return $r;
    }

    public static function ativo(): bool
    {
        return (bool) (self::config()['ativo'] ?? true);
    }

    public static function chave(): ?string
    {
        return self::config()['api_key'] ?? null;
    }

    public static function url(): string
    {
        $c = self::config();

        // Se o Administrador escolheu o ambiente na tela, usa a URL dele
        if (!empty($c['ambiente_definido'])) {
            return $c['urls'][$c['ambiente'] === 'producao' ? 'producao' : 'sandbox'];
        }

        return rtrim($c['url_env'] ?: $c['urls']['producao'], '/');
    }

    public static function ambienteAtual(): string
    {
        return str_contains(self::url(), 'sandbox') ? 'sandbox' : 'producao';
    }

    /**
     * Pix copia e cola e linha digitável das parcelas: [id da parcela => ['pix' => ?, 'linha' => ?]].
     * Pergunta ao Asaas (as consultas saem juntas) e guarda por 1 hora. Se o Asaas falhar, vem null e a tela fica só com o link.
     */
    public static function codigos(iterable $parcelas): array
    {
        $r = [];
        $buscar = [];
        foreach ($parcelas as $p) {
            $r[$p->id] = ['pix' => null, 'linha' => null];
            if (!$p->asaas_payment_id) {
                continue;
            }
            foreach (['pix' => 'pixQrCode', 'linha' => 'identificationField'] as $campo => $rota) {
                $chave = "asaas-codigo:{$campo}:{$p->asaas_payment_id}";
                if ($v = Cache::get($chave)) {
                    $r[$p->id][$campo] = $v;
                } else {
                    $buscar["{$p->id}|{$campo}"] = [$chave, self::url() . '/payments/' . rawurlencode($p->asaas_payment_id) . '/' . $rota];
                }
            }
        }
        if (!$buscar || !self::ativo() || !self::chave()) {
            return $r;
        }

        try {
            $cabecalho = ['access_token' => self::chave()];
            $respostas = Http::pool(fn ($pool) => array_map(
                fn ($k) => $pool->as($k)->withHeaders($cabecalho)->acceptJson()->connectTimeout(4)->timeout(8)->get($buscar[$k][1]),
                array_keys($buscar)
            ));
            foreach ($buscar as $k => [$chave]) {
                $resp = $respostas[$k] ?? null;
                [$id, $campo] = explode('|', $k);
                $v = $resp instanceof Response && $resp->successful() ? $resp->json($campo === 'pix' ? 'payload' : 'identificationField') : null;
                if (is_string($v) && $v !== '') {
                    Cache::put($chave, $v, now()->addHour());
                    $r[$id][$campo] = $v;
                }
            }
        } catch (Throwable $e) {
            Log::warning('Asaas: não consegui pegar Pix/linha digitável: ' . $e->getMessage());
        }

        return $r;
    }

    public static function testarConexao(): string
    {
        if (!self::chave()) {
            throw new RuntimeException('Chave de API não configurada.');
        }

        $response = Http::withHeaders([
            'accept' => 'application/json',
            'access_token' => self::chave(),
        ])->timeout(20)->get(self::url() . '/finance/balance');

        if (!$response->successful()) {
            throw new RuntimeException('Erro HTTP ' . $response->status() . ': ' . $response->body());
        }

        $saldo = $response->json('balance');

        return 'Conexão OK (' . self::ambienteAtual() . ')' . ($saldo !== null ? ' — saldo R$ ' . number_format($saldo, 2, ',', '.') : '') . '.';
    }
}
