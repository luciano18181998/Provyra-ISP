<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AsaasCarne extends Model
{
    protected $table = 'asaas_carnes';

    protected $fillable = [
        'cliente_id',
        'asaas_customer_id',
        'asaas_payment_id',
        'asaas_installment_id',
        'parcela',
        'quantidade_parcelas',
        'valor',
        'vencimento',
        'status',
        'boleto_url',
        'invoice_url',
        'pix_qrcode',
        'pix_payload',
        'data_pagamento',
        'valor_pago',
        'competencia_mensal',
    ];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }
}