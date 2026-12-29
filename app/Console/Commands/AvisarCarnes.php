<?php

namespace App\Console\Commands;

use App\Services\CarneAvisoService;
use Illuminate\Console\Command;

class AvisarCarnes extends Command
{
    protected $signature = 'carnes:avisar';

    protected $description = 'Avisa no Telegram e por e-mail os carnês que estão acabando ou acabaram';

    public function handle(CarneAvisoService $service): int
    {
        $r = $service->avisar();
        $this->info($r['msg']);

        return self::SUCCESS;
    }
}
