<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'nivel'
    ];

    protected $hidden = [
        'password',
        'remember_token'
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    public function isAdministrador()
    {
        return $this->nivel === 'Administrador';
    }

    public function isFinanceiro()
    {
        return $this->nivel === 'Financeiro';
    }

    public function isTecnico()
    {
        return $this->nivel === 'Tecnico';
    }

    /** Senha da equipe: 8 ou mais caracteres, com letra e número. */
    public static function regraSenha(): \Illuminate\Validation\Rules\Password
    {
        return \Illuminate\Validation\Rules\Password::min(8)->letters()->numbers();
    }

    public const MSG_SENHA = [
        'password.min' => 'A senha precisa ter pelo menos 8 caracteres.',
        'password.letters' => 'A senha precisa ter pelo menos uma letra.',
        'password.numbers' => 'A senha precisa ter pelo menos um número.',
    ];
}
