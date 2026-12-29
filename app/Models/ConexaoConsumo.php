<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConexaoConsumo extends Model
{
    protected $table = 'conexao_consumos';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['hora' => 'datetime'];
}
