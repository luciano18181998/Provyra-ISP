<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConexaoBusca extends Model
{
    protected $table = 'conexao_buscas';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];
}
