<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RBPlano extends Model
{
    protected $table = 'rb_planos';

    protected $fillable = [
        'nome',
        'mikrotik_id',
        'plano_id'
    ];

    public function mikrotik()
    {
        return $this->belongsTo(Mikrotik::class);
    }

    public function plano()
    {
        return $this->belongsTo(Plano::class);
    }
}