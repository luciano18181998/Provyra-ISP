<?php

namespace App\Console\Commands;

use App\Models\BancoBoleto;
use App\Services\Bancos\BancoFactory;
use App\Services\BloqueioService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Boletos de banco (Sicoob, Itaú, Bradesco) não avisam o sistema quando são pagos.
 * Este comando consulta no banco os boletos em aberto que já venceram ou vencem logo
 * e dá baixa nos pagos (desbloqueia o cliente e põe na fila da nota fiscal).
 */
class BoletosConferir extends Command
{
    protected $signature = 'boletos:conferir {--limite=150 : máximo de consultas por rodada}';

    protected $description = 'Consulta no banco os boletos em aberto e dá baixa nos que foram pagos';

    public function handle(BloqueioService $bloqueio): int
    {
        $hoje = now('America/Sao_Paulo');

        // Em aberto, já registrados no banco, vencendo até 5 dias à frente (quem paga adiantado) e até 120 dias atrás.
        $boletos = BancoBoleto::with('cliente')->whereIn('status', ['PENDING', 'OVERDUE'])->whereNotNull('nosso_numero')
            ->whereBetween('vencimento', [$hoje->copy()->subDays(120)->toDateString(), $hoje->copy()->addDays(5)->toDateString()])
            ->orderBy('updated_at') // os consultados há mais tempo primeiro
            ->limit(max(1, (int) $this->option('limite')))
            ->get();

        $servicos = [];
        $pagos = 0;
        $erros = 0;

        foreach ($boletos as $b) {
            try {
                $servicos[$b->banco] ??= BancoFactory::make($b->banco);
                if (!$servicos[$b->banco]->ativo()) {
                    continue;
                }

                $d = $servicos[$b->banco]->consultar($b);

                if (($d['status'] ?? null) === 'RECEIVED') {
                    $b->status = 'RECEIVED';
                    $b->data_pagamento = $d['data_pagamento'] ?: $hoje->format('Y-m-d H:i:s');
                    $b->valor_pago = $d['valor_pago'] ?? $b->valor;
                    $b->forma_confirmacao = 'Banco';
                    $b->confirmado_por_nome = 'Banco (conferência automática)';
                    $b->confirmado_em = $hoje;
                    $b->save(); // o observer põe na fila da nota fiscal
                    $pagos++;
                    Log::info('boletos:conferir: boleto pago no banco, baixado', ['boleto' => $b->id, 'cliente' => $b->cliente_id]);

                    try {
                        $bloqueio->aposPagamento($b->cliente, 'Banco (conferência automática)');
                    } catch (Throwable $e) {
                        Log::warning('boletos:conferir: baixado, mas não desbloqueou na RB: ' . $e->getMessage(), ['boleto' => $b->id]);
                    }
                } else {
                    $b->touch(); // vai para o fim da fila de consultas
                }
            } catch (Throwable $e) {
                $erros++;
                Log::warning('boletos:conferir: falha ao consultar boleto #' . $b->id . ': ' . $e->getMessage());
            }

            usleep(300000); // não martelar a API do banco
        }

        $this->info($boletos->count() . " boleto(s) consultado(s); $pagos pago(s); $erros erro(s).");

        return self::SUCCESS;
    }
}
