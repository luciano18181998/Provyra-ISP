<?php

namespace App\Console\Commands;

use App\Models\Cliente;
use App\Services\BloqueioService;
use Illuminate\Console\Command;
use Throwable;

/**
 *   php artisan clientes:bloqueio             -> simulação (não altera nada)
 *   php artisan clientes:bloqueio --executar  -> confere pagamentos e aplica na MikroTik
 *
 * Agendado às 00:00, 06:00, 12:00 e 18:00 (São Paulo) com --agendado,
 * que só roda se "Bloqueio automático" estiver ligado em Configurações.
 */
class BloquearInadimplentes extends Command
{
    protected $signature = 'clientes:bloqueio
        {--executar : Aplica de fato o bloqueio/desbloqueio na MikroTik}
        {--agendado : Execução automática (respeita a opção de Configurações)}';

    protected $description = 'Bloqueia/desbloqueia clientes por falta de pagamento';

    public function handle(BloqueioService $service)
    {
        if ($this->option('agendado') && !$service->config()->bloqueio_automatico) {
            $this->line('Bloqueio automático desligado em Configurações.');

            return Command::SUCCESS;
        }

        $executar = (bool) $this->option('executar');

        if (!$executar) {
            $this->warn('MODO SIMULAÇÃO - nada será alterado. Use --executar para aplicar.');
        }

        if ($executar && !$service->config()->plano_bloqueio) {
            $this->error('Defina o "Plano de Bloqueio na RB" em Configurações.');

            return Command::FAILURE;
        }

        foreach (Cliente::with('pppoe.mikrotik')->get() as $cliente) {
            try {
                $acao = $service->verificar($cliente, $executar);

                if ($acao) {
                    $this->line(str_pad($acao, 12) . $cliente->nome);
                }
            } catch (Throwable $e) {
                $this->error("{$cliente->nome}: {$e->getMessage()}");
            }
        }

        return Command::SUCCESS;
    }
}
