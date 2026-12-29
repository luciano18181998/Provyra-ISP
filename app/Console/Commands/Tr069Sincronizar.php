<?php

namespace App\Console\Commands;

use App\Services\Tr069\OntService;
use Illuminate\Console\Command;
use Throwable;

class Tr069Sincronizar extends Command
{
    protected $signature = 'tr069:sincronizar';

    protected $description = 'Lê as ONTs do GenieACS (sinal, status, Wi-Fi, PPPoE) e liga cada uma ao cliente';

    public function handle(OntService $service)
    {
        if (!$service->config()->ativo) {
            $this->info('TR-069 desligado.');

            return 0;
        }

        try {
            $r = $service->sincronizar();
            $this->info("{$r['total']} ONT(s) lidas, {$r['vinculadas']} ligadas a clientes.");
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return 1;
        }

        return 0;
    }
}
