<?php

namespace App\Console\Commands;

use App\Models\Mikrotik;
use App\Services\PppoeBackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class BackupPppoe extends Command
{
    protected $signature = 'mikrotik:backup-pppoe {--manter=30 : Backups automáticos guardados por RB}';

    protected $description = 'Faz backup dos usuários PPPoE e perfis de todas as MikroTiks cadastradas';

    public function handle(PppoeBackupService $service)
    {
        foreach (Mikrotik::all() as $rb) {
            try {
                $b = $service->fazerBackup($rb, 'automatico', 'Automático');
                $this->info("{$rb->nome}: {$b->qtd_secrets} usuários, {$b->qtd_perfis} perfis");
            } catch (Throwable $e) {
                $this->error("{$rb->nome}: {$e->getMessage()}");
                Log::error("Backup PPPoE automático da RB {$rb->nome} falhou: {$e->getMessage()}");
            }
        }

        $service->limparAntigos((int) $this->option('manter'));

        return Command::SUCCESS;
    }
}
