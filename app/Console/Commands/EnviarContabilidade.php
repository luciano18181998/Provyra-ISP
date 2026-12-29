<?php

namespace App\Console\Commands;

use App\Models\ContabilidadeExportacao;
use App\Services\ContabilidadeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 *   php artisan contabilidade:enviar --agendado          -> envio automático (respeita a tela Contabilidade)
 *   php artisan contabilidade:enviar --de=2026-11-01 --ate=2026-11-30   -> envia esse período agora
 *
 * O agendado roda todo dia; envia o MÊS ANTERIOR a partir do dia escolhido na tela,
 * uma única vez por mês (confere no histórico). Se falhar, tenta de novo no dia seguinte.
 */
class EnviarContabilidade extends Command
{
    protected $signature = 'contabilidade:enviar
        {--agendado : Envio automático do mês anterior}
        {--de= : Data inicial (AAAA-MM-DD)}
        {--ate= : Data final (AAAA-MM-DD)}';

    protected $description = 'Envia por e-mail o arquivo da contabilidade (recebimentos e notas)';

    public function handle(ContabilidadeService $service)
    {
        $cfg = $service->configEnvio();
        $para = ContabilidadeService::listaEmails($cfg['emails']);
        $copia = ContabilidadeService::listaEmails($cfg['copia']);

        if ($this->option('agendado')) {
            if (!$cfg['ativo']) {
                $this->line('Envio automático desligado na tela Contabilidade.');

                return Command::SUCCESS;
            }

            $hoje = now('America/Sao_Paulo');
            if ($hoje->day < (int) $cfg['dia']) {
                $this->line('Ainda não chegou o dia ' . $cfg['dia'] . '.');

                return Command::SUCCESS;
            }

            $p = ContabilidadeService::mesAnterior($hoje);
            $jaEnviado = ContabilidadeExportacao::where('tipo', 'email_automatico')->where('status', 'ok')
                ->whereDate('periodo_de', $p[0]->format('Y-m-d'))->whereDate('periodo_ate', $p[1]->format('Y-m-d'))
                ->exists();

            if ($jaEnviado) {
                $this->line('Mês ' . $p[0]->format('m/Y') . ' já foi enviado.');

                return Command::SUCCESS;
            }

            $tipo = 'email_automatico';
        } else {
            $p = ContabilidadeService::periodo($this->option('de'), $this->option('ate'));
            $tipo = 'email';
        }

        if (!$para) {
            $this->error('Nenhum e-mail da contabilidade configurado.');
            $service->salvarConfigEnvio(['ultimo_erro' => 'Nenhum e-mail configurado (' . now('America/Sao_Paulo')->format('d/m/Y H:i') . ')']);

            return Command::FAILURE;
        }

        try {
            $reg = $service->enviarPorEmail($p, $para, $copia, $tipo);
            $service->salvarConfigEnvio(['ultimo_periodo' => ContabilidadeService::rotulo($p), 'ultimo_envio_em' => now('America/Sao_Paulo')->format('d/m/Y H:i'), 'ultimo_erro' => null]);
            $this->info('Enviado ' . ContabilidadeService::rotulo($p) . ' para ' . implode(', ', $para) . ' (histórico #' . $reg->id . ').');
            Log::info('Contabilidade: e-mail ' . ContabilidadeService::rotulo($p) . ' enviado', ['historico' => $reg->id, 'tipo' => $tipo]);

            return Command::SUCCESS;
        } catch (Throwable $e) {
            $service->salvarConfigEnvio(['ultimo_erro' => mb_substr($e->getMessage(), 0, 300) . ' (' . now('America/Sao_Paulo')->format('d/m/Y H:i') . ')']);
            Log::error('Contabilidade: falha ao enviar e-mail ' . ContabilidadeService::rotulo($p) . ': ' . $e->getMessage());
            $this->error('Falha ao enviar: ' . $e->getMessage());

            return Command::FAILURE;
        }
    }
}
