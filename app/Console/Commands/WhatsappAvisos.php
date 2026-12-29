<?php

namespace App\Console\Commands;

use App\Models\AsaasCarne;
use App\Models\BancoBoleto;
use App\Services\WhatsApp\WhatsAppService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class WhatsappAvisos extends Command
{
    protected $signature = 'whatsapp:avisos';

    protected $description = 'Manda pelo WhatsApp o lembrete antes do vencimento e o aviso de fatura vencida';

    public function handle(WhatsAppService $wa)
    {
        $config = $wa->config();

        if (!$config->ligado() || (!$config->enviar_lembrete && !$config->enviar_vencido)) {
            $this->info('Avisos do WhatsApp desligados.');

            return 0;
        }

        $hoje = Carbon::now('America/Sao_Paulo')->startOfDay();
        $enviados = 0;

        $grupos = [
            'lembrete' => $hoje->copy()->addDays((int) $config->lembrete_dias)->toDateString(),
            'vencido' => $hoje->copy()->subDay()->toDateString(), // 1 dia depois do vencimento
        ];

        foreach ($grupos as $tipo => $data) {
            if (!$config->{WhatsAppService::LIGA[$tipo]}) {
                continue;
            }

            // Mensalidade em dinheiro (sem Asaas) não tem link para pagar: fica fora do aviso automático
            $cobrancas = AsaasCarne::with('cliente')->whereIn('status', ['PENDING', 'OVERDUE'])->whereDate('vencimento', $data)
                ->where(fn ($q) => $q->whereNotNull('asaas_payment_id')->orWhereNull('competencia_mensal'))->get()
                ->concat(BancoBoleto::with('cliente')->where('status', 'PENDING')->whereNotNull('nosso_numero')->whereDate('vencimento', $data)->get());

            foreach ($cobrancas as $c) {
                if ($wa->avisarCobranca($c, $tipo)) {
                    $enviados++;
                }
            }
        }

        $this->info("{$enviados} aviso(s) enviados.");

        return 0;
    }
}
