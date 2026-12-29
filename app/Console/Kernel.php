<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define os agendamentos do sistema.
     */
    protected function schedule(Schedule $schedule)
    {
        // Registro de conexões (IP, IPv6, consumo) lido pela API do RB, a cada 1 minuto
        $schedule->command('conexoes:coletar')->everyMinute()->withoutOverlapping(5)->runInBackground();

        // Registro de conexões: guarda 1 ano + 10 dias; depois apaga devagar (lotes pequenos), todo dia 04:20 (Brasília)
        $schedule
            ->command('conexoes:limpar')
            ->dailyAt('04:20')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping(60)
            ->runInBackground();

        // Asaas: confere pagamentos recentes a cada 10 min (se o webhook falhar, a baixa e a nota saem mesmo assim)
        $schedule->command('asaas:conferir')->everyTenMinutes()->withoutOverlapping(15)->runInBackground();

        // OLTs: lê as ONUs pelo SNMP (só leitura: status, sinal, distância) a cada 5 min
        $schedule->command('olt:coletar')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();

        // Boletos de banco (Sicoob...): o banco não avisa; consulta os em aberto a cada 30 min
        $schedule->command('boletos:conferir')->everyThirtyMinutes()->withoutOverlapping(30)->runInBackground();

        // Atualiza status PPPoE a cada 5 minutos
        $schedule
            ->command('pppoe:status')
            ->everyFiveMinutes();

        // Bloqueio/desbloqueio por falta de pagamento: 00h, 06h, 12h e 18h (horário de Brasília)
        $schedule
            ->command('clientes:bloqueio --executar --agendado')
            ->cron('0 0,6,12,18 * * *')
            ->timezone('America/Sao_Paulo');

        // Mensalidade dos clientes "Online": todo dia 1º às 05:40 (só se ligada na tela Cobrança Online)
        $schedule
            ->command('cobrancas:mensal --agendado')
            ->monthlyOn(1, '05:40')
            ->timezone('America/Sao_Paulo');

        // Mensalidade de quem paga em dinheiro: cria a do mês (só no sistema), todo dia 06:20; não repete
        $schedule
            ->command('mensalidades:dinheiro')
            ->dailyAt('06:20')
            ->timezone('America/Sao_Paulo');

        // WhatsApp: lembrete antes do vencimento e aviso de fatura vencida, todo dia 09:10
        $schedule
            ->command('whatsapp:avisos')
            ->dailyAt('09:10')
            ->timezone('America/Sao_Paulo');

        // TR-069: lê as ONTs do GenieACS a cada 5 minutos (só se ligado)
        $schedule
            ->command('tr069:sincronizar')
            ->everyFiveMinutes();

        // Nota fiscal automática: emite a NFCom das parcelas pagas e envia ao cliente (a cada minuto)
        $schedule
            ->command('notas:automaticas')
            ->everyMinute()
            ->withoutOverlapping(15);

        // Contabilidade: e-mail do mês anterior a partir do dia escolhido na tela (só se ligado), 07:20 (Brasília)
        $schedule
            ->command('contabilidade:enviar --agendado')
            ->dailyAt('07:20')
            ->timezone('America/Sao_Paulo');

        // Carnê automático: cria o próximo de quem está acabando (só se ligado em Configurações), 07:50 (Brasília)
        $schedule
            ->command('carnes:criar')
            ->dailyAt('07:50')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping(30);

        // Carnês acabando / acabou: aviso no grupo do Telegram e por e-mail, 08:40 (Brasília)
        $schedule
            ->command('carnes:avisar')
            ->dailyAt('08:40')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping(30);

        // Backup dos usuários PPPoE de todas as MikroTiks: todo dia 03:10 (Brasília)
        $schedule
            ->command('mikrotik:backup-pppoe')
            ->dailyAt('03:10')
            ->timezone('America/Sao_Paulo');
    }

    /**
     * Registra os comandos Artisan.
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
