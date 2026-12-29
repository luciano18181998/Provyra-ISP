<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Turnstile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Throwable;

class ForgotPasswordController extends Controller
{
    private const RESPOSTA = 'Se este e-mail for de um usuário do sistema, enviamos o link para criar uma nova senha. Confira a caixa de entrada e o spam.';

    public function showLinkRequestForm()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLinkEmail(Request $request)
    {
        $request->validate(['email' => 'required|email|max:150']);

        if (!Turnstile::confere($request->input('cf-turnstile-response'), $request->ip())) {
            return back()->withInput()->with('error', 'Confirme que você não é um robô e tente de novo.');
        }

        $user = User::where('email', $request->email)->first();

        // Mesma resposta exista ou não o e-mail: não revela quem é da equipe
        if ($user) {
            try {
                $token = Password::createToken($user);
                $link = rtrim((string) config('app.url'), '/') . ('/reset-password/' . $token . '?email=' . urlencode($user->email));

                Mail::raw(
                    "Olá!\n\nClique no link abaixo para criar uma nova senha:\n\n{$link}\n\nSe você não pediu isso, ignore este e-mail: sua senha continua a mesma.",
                    fn ($message) => $message->to($user->email)->subject('Recuperação de senha')
                );
            } catch (Throwable $e) {
                Log::warning('Esqueci minha senha: falha ao enviar e-mail', ['user' => $user->id, 'erro' => $e->getMessage()]);
            }
        } else {
            Log::notice('Esqueci minha senha: e-mail não cadastrado', ['ip' => $request->ip()]);
        }

        return back()->with('success', self::RESPOSTA);
    }
}
