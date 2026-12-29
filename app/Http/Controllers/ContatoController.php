<?php

namespace App\Http\Controllers;

use App\Models\Configuracao;
use App\Services\Telegram;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ContatoController extends Controller
{
    public function index()
    {
        return view('contato', ['config' => Configuracao::first() ?? new Configuracao()]);
    }

    public function enviar(Request $request)
    {
        $dados = $request->validate([
            'nome'     => 'required|string|max:120',
            'telefone' => 'required|string|max:30',
            'cpf'      => 'nullable|string|max:20',
            'mensagem' => 'nullable|string|max:1000',
        ], [], [
            'nome' => 'nome', 'telefone' => 'telefone', 'cpf' => 'CPF', 'mensagem' => 'mensagem',
        ]);

        if (!\App\Services\Turnstile::conferePagina('contato', $request)) {
            return back()->withInput()->with('erro', \App\Services\Turnstile::MSG);
        }

        $config = Configuracao::first();
        $destino = \App\Support\Avisos::ligado('contato', 'email') ? \App\Support\Avisos::emails('contato') : [];
        $usaTelegram = \App\Support\Avisos::ligado('contato', 'telegram') && Telegram::configurado();

        $texto = "Nome: {$dados['nome']}\n"
            . "Telefone: {$dados['telefone']}\n"
            . "CPF: " . ($dados['cpf'] ?? null ?: '-') . "\n"
            . "Mensagem: " . ($dados['mensagem'] ?? null ?: '-');

        $enviado = false;

        if ($destino) {
            try {
                Mail::raw("Novo contato recebido pelo site:\n\n" . $texto, function ($message) use ($destino) {
                    $message->to($destino)->subject('Novo contato do site');
                });
                $enviado = true;
            } catch (\Throwable $e) {
                Log::warning('Contato do site: falha ao enviar e-mail: ' . $e->getMessage());
            }
        }

        if ($usaTelegram) {
            [$foi] = Telegram::enviar("📩 Novo contato pelo site\n\n" . $texto);
            $enviado = $enviado || $foi;
        }

        if ($enviado) {
            return back()->with('success', 'Mensagem enviada! Em breve entraremos em contato.');
        }

        // Nada configurado (ou tudo falhou): abre o WhatsApp da empresa com a mensagem pronta
        $zap = preg_replace('/\D/', '', preg_replace('/^\+?55/', '', (string) ($config->whatsapp ?? '')));
        if ($zap) {
            return redirect()->away('https://wa.me/55' . $zap . '?text=' . rawurlencode("Olá! Vim pelo site.\n" . $texto));
        }

        return back()->withInput()->with('erro', 'Não foi possível enviar agora. Tente pelo telefone.');
    }
}
