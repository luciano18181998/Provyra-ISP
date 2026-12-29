<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NatExcecao extends Model
{
    protected $table = 'nat_excecoes';

    protected $guarded = ['id'];

    protected $casts = ['vigente_de' => 'datetime', 'vigente_ate' => 'datetime'];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    /** Regras que valiam no momento $t (UTC); sem $t = em uso agora. */
    public function scopeVigente($q, $t = null)
    {
        $t ??= now();

        return $q->where(fn ($x) => $x->whereNull('vigente_de')->orWhere('vigente_de', '<=', $t))
            ->where(fn ($x) => $x->whereNull('vigente_ate')->orWhere('vigente_ate', '>', $t));
    }
}
