<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Guarda do registro de conexões: 1 ano + 10 dias de folga (Marco Civil pede 1 ano).
 * Depois disso apaga devagar, em lotes pequenos com pausa, para não pesar no banco;
 * o que não der tempo numa rodada fica para a próxima.
 *
 * Conexões ainda abertas (sem "fim") nunca são apagadas: o prazo conta do fim da conexão.
 */
class ConexoesLimpar extends Command
{
    public const DIAS_GUARDA = 375; // 365 + 10

    protected $signature = 'conexoes:limpar
        {--lote=500 : linhas apagadas por vez}
        {--pausa=300 : pausa entre lotes, em milissegundos}
        {--minutos=15 : tempo máximo de uma rodada}
        {--simular : só conta o que seria apagado}';

    protected $description = 'Apaga, devagar, o registro de conexões com mais de 1 ano e 10 dias';

    public function handle(): int
    {
        $limite = now()->subDays(self::DIAS_GUARDA);
        $lote = max(1, (int) $this->option('lote'));
        $pausa = max(0, (int) $this->option('pausa')) * 1000;
        $fimRodada = microtime(true) + max(1, (int) $this->option('minutos')) * 60;

        $tabelas = [
            'conexoes' => fn () => DB::table('conexoes')->whereNotNull('fim')->where('fim', '<', $limite),
            'conexao_consumos' => fn () => DB::table('conexao_consumos')->where('hora', '<', $limite),
            'conexao_buscas' => fn () => DB::table('conexao_buscas')->where('created_at', '<', $limite),
        ];

        $this->info('Guardando a partir de ' . $limite->format('d/m/Y H:i') . ' (UTC).');

        foreach ($tabelas as $tabela => $consulta) {
            if ($this->option('simular')) {
                $this->line("$tabela: " . $consulta()->count() . ' linha(s) passaram do prazo.');
                continue;
            }

            $total = 0;
            while (microtime(true) < $fimRodada) {
                $ids = $consulta()->orderBy('id')->limit($lote)->pluck('id');
                if ($ids->isEmpty()) {
                    break;
                }
                $total += DB::table($tabela)->whereIn('id', $ids)->delete();
                usleep($pausa);
            }

            $this->line("$tabela: $total apagada(s).");
        }

        if (!$this->option('simular') && microtime(true) >= $fimRodada) {
            $this->warn('Tempo da rodada esgotado; o resto fica para a próxima.');
        }

        return self::SUCCESS;
    }
}
