<?php

namespace App\Console\Commands;

use App\Services\CarneAutoService;
use Illuminate\Console\Command;

class CriarCarnes extends Command
{
    protected $signature = 'carnes:criar {--simular : Só mostra quem receberia, sem criar nada}';

    protected $description = 'Cria o próximo carnê de quem está com o carnê acabando (só se ligado em Configurações)';

    public function handle(CarneAutoService $service): int
    {
        if ($this->option('simular')) {
            foreach ($service->lista() as $i) {
                $this->line("#{$i->cliente->id} {$i->parcelas}x {$i->valor} a partir de {$i->primeiro->format('d/m/Y')} ({$i->meio}): " . ($i->motivo ? 'NÃO - ' . $i->motivo : 'criaria'));
            }

            return self::SUCCESS;
        }

        $this->info($service->executar()['msg']);

        return self::SUCCESS;
    }
}
