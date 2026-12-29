<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PppoeBackup extends Model
{
    protected $table = 'pppoe_backups';

    protected $fillable = ['mikrotik_id', 'mikrotik_nome', 'origem', 'qtd_secrets', 'qtd_perfis', 'arquivo', 'criado_por'];

    public function mikrotik()
    {
        return $this->belongsTo(Mikrotik::class);
    }
}
