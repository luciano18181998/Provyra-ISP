<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Conexao extends Model
{
    protected $table = 'conexoes';

    protected $guarded = ['id'];

    protected $casts = [
        'inicio' => 'datetime',
        'fim' => 'datetime',
        'ultima_vista' => 'datetime',
    ];

    public const MOTIVOS = [
        'desconectou' => 'Desconectou',
        'nova_sessao' => 'Conectou de novo',
        'sumiu' => 'Não apareceu mais na lista do RB',
        'ip_reutilizado' => 'IP entregue a outro login',
    ];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function mikrotik()
    {
        return $this->belongsTo(Mikrotik::class);
    }
}
