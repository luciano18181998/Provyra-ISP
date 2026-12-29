<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plano extends Model
{
    protected $fillable = [
        'regiao_id',
        'nome',
        'valor',
        'sobre',
        'visivel'
    ];

    public function regiao()
    {
        return $this->belongsTo(Regiao::class);
    }
}