<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Cto extends Model
{
    protected $fillable = [
        'nome',
        'portas',
        'latitude',
        'longitude'
    ];

    public function pppoes()
    {
        return $this->hasMany(
            Pppoe::class,
            'cto_id'
        );
    }
}
