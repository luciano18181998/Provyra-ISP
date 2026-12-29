<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Configuracao extends Model
{
    protected $table = 'configuracoes';

    protected $fillable = [
        'nome_empresa',
        'whatsapp',
        'mostrar_whatsapp',
        'telefone',
        'mostrar_telefone',
        'email',
        'mostrar_email',
        'instagram',
        'mostrar_instagram',
        'plano_bloqueio',
        'dias_bloqueio',
        'mikrotik_id',
        'interface_rb',
        'bloqueio_automatico',
        'dias_desbloqueio_confianca',
        'limite_desbloqueio_confianca',
        'desbloqueio_site',
    ];
}