<?php

namespace App\Console\Commands;

use App\Services\CobrancaMensalService;
use App\Services\MensalidadeDinheiroService;
use Illuminate\Console\Command;

class MensalidadesDinheiro extends Command
{
    protected $signature = 'mensalidades:dinheiro {--competencia= : AAAAMM (padrão: mês atual)}';
    protected $description = 'Cria a mensalidade do mês dos clientes que pagam em dinheiro (só no sistema, sem banco)';

    public function handle(MensalidadeDinheiroService $service): int
    {
        $comp = CobrancaMensalService::normalizarCompetencia($this->option('competencia'));
        [$geradas, $puladas] = $service->gerarTodos($comp);
        $this->info("Competência {$comp}: {$geradas} mensalidade(s) criada(s), {$puladas} cliente(s) sem dia de vencimento ou valor.");

        return 0;
    }
}
