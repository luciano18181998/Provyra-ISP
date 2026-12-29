<?php

namespace App\Console\Commands;

use App\Models\Olt;
use App\Services\Olt\OltService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Lê as ONUs de cada OLT pelo SNMP (só leitura) e atualiza status e sinal no site. */
class OltColetar extends Command
{
    protected $signature = 'olt:coletar {--olt= : só esta OLT (id)}';

    protected $description = 'Lê pelo SNMP as ONUs das OLTs (status, sinal, distância) e guarda no site';

    public function handle(OltService $service): int
    {
        $olts = Olt::where('ativo', true)->whereIn('marca', Olt::MARCAS_COM_LEITURA)->whereNotNull('snmp_community')
            ->when($this->option('olt'), fn ($q, $id) => $q->whereKey($id))->get();

        foreach ($olts as $olt) {
            try {
                $r = $service->coletar($olt);
                $this->info("{$olt->nome}: {$r['total']} ONU(s), {$r['novas']} nova(s), {$r['caidas']} caiu(ram), {$r['removidas']} removida(s).");
            } catch (Throwable $e) {
                Log::warning("olt:coletar: {$olt->nome}: " . $e->getMessage());
                $this->error("{$olt->nome}: " . $e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
