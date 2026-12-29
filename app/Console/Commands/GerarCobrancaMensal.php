<?php

namespace App\Console\Commands;

use App\Models\Configuracao;
use App\Services\CobrancaMensalService;
use Illuminate\Console\Command;

class GerarCobrancaMensal extends Command
{
    protected $signature = 'cobrancas:mensal {--competencia= : Mês no formato AAAAMM (padrão: mês atual)} {--agendado : Só roda se estiver ligado na tela Cobrança Online}';

    protected $description = 'Gera a mensalidade do mês dos clientes com pagamento Online (Asaas ou banco do cliente)';

    public function handle(CobrancaMensalService $service)
    {
        if ($this->option('agendado') && !(Configuracao::first()->cobranca_mensal_automatica ?? false)) {
            $this->info('Geração automática desligada.');

            return 0;
        }

        $competencia = CobrancaMensalService::normalizarCompetencia($this->option('competencia'));
        $r = $service->gerarTodos($competencia);

        $this->info("Competência {$competencia}: {$r['gerada']} gerada(s), {$r['existente']} já existiam, {$r['erro']} com erro.");

        foreach ($r['erros'] as $e) {
            $this->warn($e);
        }

        return 0;
    }
}
