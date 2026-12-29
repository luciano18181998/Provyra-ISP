<?php

namespace App\Console\Commands;

use App\Services\ImportacaoCarnes;
use Illuminate\Console\Command;

class ImportarCarnes extends Command
{
    protected $signature = 'carnes:importar
        {--gravar : Grava de verdade (sem isso é só simulação)}
        {--so-asaas : Só o Asaas}
        {--so-sicoob : Só o Sicoob (para os CPFs que já estão no sistema)}
        {--cpfs= : CPFs a mais para procurar no Sicoob, separados por vírgula/espaço (cria o cliente se achar carnê)}
        {--desfazer= : Apaga o que a importação daquele lote trouxe (data/hora do lote)}';

    protected $description = 'Traz os carnês que já existem no Asaas e no Sicoob (só lê das APIs; não registra nada no banco)';

    public function handle(): int
    {
        if ($lote = $this->option('desfazer')) {
            $r = ImportacaoCarnes::desfazer($lote);
            $this->info('Desfeito: ' . json_encode($r, JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $gravar = (bool) $this->option('gravar');
        $this->warn($gravar ? 'GRAVANDO a importação.' : 'SIMULAÇÃO: nada será gravado. Use --gravar para importar.');

        $r = (new ImportacaoCarnes($gravar))->comCpfs(preg_split('/[\s,;]+/', (string) $this->option('cpfs'), -1, PREG_SPLIT_NO_EMPTY))->executar(
            !$this->option('so-sicoob'),
            !$this->option('so-asaas'),
            fn ($m) => $this->line($m)
        );

        $this->newLine();
        $this->line('Clientes novos (criados com os dados do banco): ' . $r['clientes_novos']);
        $this->line('Clientes que já existiam e foram ligados ao Asaas: ' . $r['clientes_ligados']);
        $this->line("Asaas: {$r['asaas_carnes']} carnê(s), {$r['asaas_parcelas']} parcela(s) " . json_encode($r['asaas_por_status']) . " | já estavam aqui: {$r['asaas_ja_existiam']}");
        $this->line("Sicoob: {$r['sicoob_cpfs']} CPF(s) consultados, {$r['sicoob_carnes']} carnê(s), {$r['sicoob_parcelas']} parcela(s) " . json_encode($r['sicoob_por_status']) . " | já estavam aqui: {$r['sicoob_ja_existiam']} | baixados ignorados: {$r['sicoob_baixados_ignorados']} | apagados aqui (ignorados): " . ($r['sicoob_deste_sistema_ignorados'] ?? 0));
        foreach (array_slice(array_unique($r['avisos']), 0, 30) as $a) {
            $this->warn('  ' . $a);
        }
        $gravar && $this->info('Lote: ' . $r['lote'] . '  (para desfazer: php artisan carnes:importar --desfazer="' . $r['lote'] . '")');

        return self::SUCCESS;
    }
}
