<?php

namespace App\Console\Commands;

use App\Services\NFCom\NotaAutomaticaService;
use Illuminate\Console\Command;

/**
 *   php artisan notas:automaticas   -> emite as NFCom das parcelas pagas e envia ao cliente
 *
 * Agendado a cada minuto. Só faz algo se "Emissão automática" estiver ligada
 * (Notas Fiscais → Notas automáticas) e houver item na fila.
 */
class ProcessarNotasAutomaticas extends Command
{
    protected $signature = 'notas:automaticas {--limite=20 : Máximo de itens por execução}';

    protected $description = 'Emite a NFCom das parcelas pagas e envia ao cliente (e-mail ou WhatsApp)';

    public function handle(NotaAutomaticaService $service)
    {
        $r = $service->processarFila(max(1, (int) $this->option('limite')));

        $this->line(($r['aviso'] ?? '') ?: "{$r['processados']} processado(s), {$r['enviadas']} enviada(s), {$r['pendentes']} pendente(s).");

        return Command::SUCCESS;
    }
}
