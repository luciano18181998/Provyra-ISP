<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BloqueioHistorico extends Model
{
    protected $table = 'bloqueio_historicos';

    protected $fillable = ['cliente_id', 'acao', 'detalhe', 'usuario_nome'];

    public const ACOES = [
        'bloqueio' => 'Bloqueado',
        'desbloqueio_pagamento' => 'Desbloqueado (pagou)',
        'confianca' => 'Desbloqueio de confiança',
        'desbloqueio_manual' => 'Desbloqueio manual',
    ];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }
}
