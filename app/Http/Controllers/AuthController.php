<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required'
        ]);

        if (!\App\Services\Turnstile::confere($request->input('cf-turnstile-response'), $request->ip())) {
            return back()->withInput($request->only('email'))->with('error', 'Confirme que você não é um robô e tente de novo.');
        }

        if (Auth::attempt([
            'email' => $request->email,
            'password' => $request->password
        ], $request->boolean('lembrar'))) {

            $request->session()->regenerate();

            return redirect()->route('admin.dashboard');
        }

        return back()->with(
            'error',
            'E-mail ou senha inválidos.'
        );
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}