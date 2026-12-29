<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotaFiscal extends Model
{
    protected $table = 'notas_fiscais';

    protected $guarded = ['id'];

    protected $casts = [
        'vencimento' => 'date',
        'periodo_inicio' => 'date',
        'periodo_fim' => 'date',
        'emitida_em' => 'datetime',
        'autorizada_em' => 'datetime',
        'cancelada_em' => 'datetime',
    ];

    protected $hidden = ['xml', 'cancel_xml'];

    public const STATUS = [
        'pendente' => ['badge-secondary', 'Pendente'],
        'autorizada' => ['badge-success', 'Autorizada'],
        'rejeitada' => ['badge-danger', 'Rejeitada'],
        'erro' => ['badge-dark', 'Erro'],
        'cancelada' => ['badge-warning', 'Cancelada'],
    ];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function chaveFormatada(): string
    {
        return trim(chunk_split((string) $this->chave, 4, ' '));
    }

    /** O prazo de cancelamento é validado pela SEFAZ; aqui só exige estar autorizada. */
    public function podeCancelar(): bool
    {
        return $this->status === 'autorizada';
    }
}
