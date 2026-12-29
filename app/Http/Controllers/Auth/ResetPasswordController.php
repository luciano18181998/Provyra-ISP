<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Auth\Events\PasswordReset;

class ResetPasswordController extends Controller
{
    public function showResetForm(Request $request, $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->email
        ]);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|confirmed|min:6',
        ], [
            'email.*' => 'Informe um e-mail válido.',
            'password.required' => 'Digite a nova senha.',
            'password.confirmed' => 'As duas senhas não são iguais. Digite de novo.',
            'password.min' => 'A senha precisa ter pelo menos 6 caracteres.',
        ]);

        $status = Password::reset(
            $request->only(
                'email',
                'password',
                'password_confirmation',
                'token'
            ),
            function ($user, $password) {

                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status == Password::PASSWORD_RESET) {

            return redirect('/login')
                ->with(
                    'success',
                    'Senha alterada com sucesso.'
                );
        }

        return back()->withInput($request->only('email'))->withErrors([
            'email' => $status === Password::RESET_THROTTLED
                ? 'Muitas tentativas. Espere um pouco e tente de novo.'
                : 'Este link não vale mais ou já foi usado. Peça outro link.',
        ]);
    }
}