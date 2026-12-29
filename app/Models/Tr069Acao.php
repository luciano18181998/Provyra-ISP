<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tr069Acao extends Model
{
    protected $table = 'tr069_acoes';

    protected $fillable = ['ont_id', 'acao', 'detalhe', 'resultado', 'erro', 'usuario'];
}
