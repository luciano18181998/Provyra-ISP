<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BancoBoleto extends Model
{
    protected $table = 'banco_boletos';

    public const BANCOS = [
        'sicoob' => 'Sicoob',
        'itau' => 'Itaú',
        'bradesco' => 'Bradesco',
    ];

    protected $fillable = [
        'cliente_id',
        'banco',
        'carne_uuid',
        'parcela',
        'quantidade_parcelas',
        'seu_numero',
        'nosso_numero',
        'id_externo',
        'linha_digitavel',
        'codigo_barras',
        'pix_copia_cola',
        'valor',
        'vencimento',
        'status',
        'data_pagamento',
        'valor_pago',
        'confirmado_por_id',
        'confirmado_por_nome',
        'forma_confirmacao',
        'confirmado_em',
        'erro',
        'resposta_banco',
        'competencia_mensal',
    ];

    protected $casts = [
        'resposta_banco' => 'array',
        'vencimento' => 'date',
    ];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function getNomeBancoAttribute(): string
    {
        return self::BANCOS[$this->banco] ?? $this->banco;
    }

    /** Status exibido: pendente com vencimento passado vira "vencido". */
    public function getStatusExibicaoAttribute(): string
    {
        if ($this->status === 'PENDING' && $this->vencimento && $this->vencimento->lt(today())) {
            return 'OVERDUE';
        }

        return $this->status;
    }
}
