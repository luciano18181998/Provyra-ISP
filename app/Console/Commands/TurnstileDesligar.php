<?php

namespace App\Console\Commands;

use App\Support\Ajustes;
use Illuminate\Console\Command;

/** Emergência: desliga o "não sou um robô" do login (se alguém ficar trancado para fora). */
class TurnstileDesligar extends Command
{
    protected $signature = 'turnstile:desligar';
    protected $description = 'Desliga o Cloudflare Turnstile do login da equipe (as chaves continuam salvas)';

    public function handle(): int
    {
        Ajustes::salvar('turnstile', ['ativo' => '0']);
        $this->info('Turnstile desligado. O login volta a funcionar sem a caixinha.');

        return 0;
    }
}
