<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class CriarAdministrador extends Command
{
    protected $signature = 'admin:criar {email? : e-mail do administrador}';

    protected $description = 'Cria o usuário administrador do sistema';

    public function handle()
    {
        $email = $this->argument('email') ?: 'admin@' . (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');
        $senha = \Illuminate\Support\Str::password(14, true, true, false);

        $usuario = User::where('email', $email)->first();

        if ($usuario) {
            $this->error('O administrador já existe.');
            return Command::SUCCESS;
        }

        User::create([
            'name' => 'Administrador',
            'email' => $email,
            'password' => Hash::make($senha),
            'nivel' => 'Administrador',
        ]);

        $this->info('======================================');
        $this->info('Administrador criado com sucesso!');
        $this->info('Email: ' . $email);
        $this->info('Senha: ' . $senha . '  (troque depois de entrar)');
        $this->info('Senha: 12345678');
        $this->info('======================================');

        return Command::SUCCESS;
    }
}