<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Item da fila: parcela paga → NFCom emitida → enviada ao cliente. */
class NotaAutomatica extends Model
{
    protected $table = 'notas_automaticas';

    protected $guarded = ['id'];

    protected $casts = [
        'vencimento' => 'date',
        'pago_em' => 'datetime',
        'proxima_tentativa_em' => 'datetime',
        'enviado_em' => 'datetime',
        'valor' => 'decimal:2',
    ];

    public const STATUS = [
        'aguardando' => ['badge-secondary', 'Aguardando emissão'],
        'erro_emissao' => ['badge-danger', 'Erro na emissão'],
        'emitida' => ['badge-info', 'Emitida, enviando'],
        'enviada' => ['badge-success', 'Enviada ao cliente'],
        'sem_contato' => ['badge-warning', 'Sem e-mail e sem WhatsApp'],
        'erro_envio' => ['badge-danger', 'Erro no envio'],
    ];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function nota()
    {
        return $this->belongsTo(NotaFiscal::class, 'nota_fiscal_id');
    }

    public function origem()
    {
        return $this->origem_tipo === 'asaas' ? AsaasCarne::find($this->origem_id) : BancoBoleto::find($this->origem_id);
    }
}
