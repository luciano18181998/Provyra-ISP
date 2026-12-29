<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Http;
use App\Models\Pppoe;
use App\Models\Mikrotik;
use RouterOS\Client;
use RouterOS\Query;

class AtualizarStatusPppoe extends Command
{
    protected $signature = 'pppoe:status';

    protected $description = 'Atualiza status dos PPPoEs';

    public function handle()
    {
        $mikrotiks = Mikrotik::all();

        foreach ($mikrotiks as $mikrotik) {

            try {

                $client = new Client([
                    'host' => $mikrotik->ip,
                    'user' => $mikrotik->usuario,
                    'pass' => $mikrotik->senha,
                    'port' => $mikrotik->porta,
                ]);

                $query = new Query('/ppp/active/print');

                $ativos = $client->query($query)->read();

                $usuariosOnline = collect($ativos)
                    ->pluck('name')
                    ->toArray();

                $pppoes = Pppoe::with([
                        'cliente',
                        'rbplano',
                        'cto',
                        'mikrotik'
                    ])
                    ->where('mikrotik_id', $mikrotik->id)
                    ->get();

                foreach ($pppoes as $pppoe) {

                    $novoStatus = in_array(
                        $pppoe->usuario,
                        $usuariosOnline
                    ) ? 'Online' : 'Offline';

                    if ($pppoe->status != $novoStatus) {

                        $mensagem =
                            "Cliente: " .
                            ($pppoe->cliente->nome ?? '-') .

                            "\nCPF: " .
                            ($pppoe->cliente->cpf ?? '-') .

                            "\nUsuário PPPoE: " .
                            $pppoe->usuario .

                            "\nPlano: " .
                            ($pppoe->rbplano->nome ?? '-') .

                            "\nRB: " .
                            ($pppoe->mikrotik->nome ?? '-') .

                            "\nCTO: " .
                            ($pppoe->cto->nome ?? '-') .

                            "\nPorta CTO: " .
                            ($pppoe->porta_cto ?? '-') .

                            "\nStatus: " .
                            $novoStatus;

                        $emails = \App\Support\Avisos::ligado('pppoe', 'email') ? \App\Support\Avisos::emails('pppoe') : [];
                        if ($emails) {

                            Mail::raw(
                                $mensagem,
                                function ($message) use ($novoStatus, $emails) {

                                    $message->to(
                                        $emails
                                    );

                                    $message->subject(
                                        'PPPoE ' . $novoStatus
                                    );
                                }
                            );
                        }

                        if (\App\Support\Avisos::ligado('pppoe', 'telegram') && \App\Services\Telegram::configurado()) {
                            \App\Services\Telegram::enviar($mensagem);
                        }

                        $pppoe->status = $novoStatus;
                        $pppoe->save();

                        $this->info(
                            $pppoe->usuario . ' -> ' . $novoStatus
                        );
                    }
                }

                $this->info(
                    'RB ' . $mikrotik->nome . ' verificada.'
                );

            } catch (\Exception $e) {

                $this->error(
                    'Erro na RB ' .
                    $mikrotik->nome .
                    ': ' .
                    $e->getMessage()
                );
            }
        }

        return Command::SUCCESS;
    }
}