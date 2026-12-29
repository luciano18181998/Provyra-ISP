<?php

namespace App\Console\Commands;

use App\Http\Controllers\AsaasWebhookController;
use App\Models\AsaasCarne;
use App\Services\Bancos\Asaas;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Rede de segurança do webhook: pergunta ao Asaas o que foi pago nos últimos dias e dá baixa
 * no que aqui ainda está em aberto (mesma baixa do webhook: desbloqueia e põe na fila da nota).
 */
class AsaasConferir extends Command
{
    protected $signature = 'asaas:conferir {--dias=3 : olhar pagamentos desde quantos dias atrás}';

    protected $description = 'Confere no Asaas os pagamentos recentes e baixa os que o webhook não avisou';

    public function handle(AsaasWebhookController $webhook): int
    {
        if (!Asaas::ativo() || !Asaas::chave()) {
            $this->line('Asaas desligado ou sem chave.');

            return self::SUCCESS;
        }

        $desde = now('America/Sao_Paulo')->subDays(max(1, (int) $this->option('dias')))->format('Y-m-d');
        $baixadas = 0;
        $vistas = 0;

        foreach (['RECEIVED' => 'PAYMENT_RECEIVED', 'RECEIVED_IN_CASH' => 'PAYMENT_RECEIVED_IN_CASH'] as $status => $evento) {
            $offset = 0;
            do {
                $r = Http::withHeaders(['access_token' => Asaas::chave()])->acceptJson()->timeout(30)
                    ->get(Asaas::url() . '/payments', ['status' => $status, 'paymentDate[ge]' => $desde, 'limit' => 100, 'offset' => $offset]);

                if (!$r->successful()) {
                    Log::warning('asaas:conferir: Asaas respondeu ' . $r->status(), ['corpo' => mb_substr($r->body(), 0, 300)]);
                    $this->error('Asaas respondeu ' . $r->status());

                    return self::FAILURE;
                }

                $lista = (array) $r->json('data', []);
                $vistas += count($lista);
                $ids = array_filter(array_column($lista, 'id'));
                $abertas = AsaasCarne::whereIn('asaas_payment_id', $ids)->where('status', '!=', 'RECEIVED')->pluck('asaas_payment_id')->flip();

                foreach ($lista as $p) {
                    if (!isset($abertas[$p['id'] ?? ''])) {
                        continue;
                    }
                    try {
                        [$res, $carne] = DB::transaction(function () use ($p, $evento, $webhook) {
                            $c = AsaasCarne::where('asaas_payment_id', $p['id'])->lockForUpdate()->first();

                            return [$c ? $webhook->baixar($c, $evento, $p, 'Asaas (conferência)') : null, $c];
                        });
                        if ($res === 'baixada') {
                            $baixadas++;
                            Log::info('asaas:conferir: parcela baixada (o webhook não tinha avisado)', ['carne' => $carne->id, 'payment' => $p['id']]);
                            $webhook->desbloquearSePagou($carne);
                        }
                    } catch (Throwable $e) {
                        report($e);
                    }
                }

                $offset += 100;
            } while ($r->json('hasMore') && $offset < 2000);
        }

        $this->info("$vistas pagamento(s) no Asaas desde $desde; $baixadas baixado(s) agora.");

        return self::SUCCESS;
    }
}
