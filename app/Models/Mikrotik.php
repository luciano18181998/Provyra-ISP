<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Mikrotik extends Model
{
    protected $fillable = [
        'nome',
        'ip',
        'usuario',
        'senha',
        'porta',
        'vpn_tipo',
        'vpn_ip',
        'vpn_chave_privada',
        'vpn_chave_publica',
        'vpn_usuario',
        'vpn_senha',
        'vpn_redes',
        'vpn_pendente',
        'vpn_ip_antigo',
        'vpn_conectada_em',
    ];

    protected $hidden = ['senha', 'vpn_chave_privada', 'vpn_senha', 'vpn_pendente'];

    protected $casts = [
        'senha' => \App\Casts\SenhaCriptografada::class,
        'vpn_chave_privada' => 'encrypted',
        'vpn_senha' => 'encrypted',
        'vpn_pendente' => 'encrypted:array',
        'vpn_conectada_em' => 'datetime',
    ];

    /** Redes atrás da RB que vão pelo túnel (ONTs, CGNAT). */
    public function redesVpn(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->vpn_redes))));
    }
}
