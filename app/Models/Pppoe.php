<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pppoe extends Model
{
    use HasFactory;

    protected $table = 'pppoes';

    protected $fillable = [
        'cliente_id',
        'usuario',
        'senha',
        'mikrotik_id',
        'rb_plano_id',
        'vlan_id',
        'cto_id',
        'porta_cto',
        'status'
    ];

    protected $hidden = ['senha'];

    protected $casts = [
        'senha' => \App\Casts\SenhaCriptografada::class,
    ];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function mikrotik()
    {
        return $this->belongsTo(Mikrotik::class);
    }

    public function rbplano()
    {
        return $this->belongsTo(RBPlano::class, 'rb_plano_id');
    }

    public function vlan()
    {
        return $this->belongsTo(Vlan::class);
    }

    public function cto()
    {
        return $this->belongsTo(Cto::class);
    }
}
