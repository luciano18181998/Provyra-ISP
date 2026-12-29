<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tr069Configuracao extends Model
{
    protected $table = 'tr069_configuracoes';

    protected $fillable = ['ativo', 'nbi_url', 'credenciais', 'acs_url', 'intervalo_inform', 'sincronizado_em', 'ultimo_erro'];

    protected $casts = [
        'ativo' => 'boolean',
        'credenciais' => 'encrypted:array',
        'sincronizado_em' => 'datetime',
    ];

    protected $hidden = ['credenciais'];

    public static function atual(): self
    {
        return static::first() ?? static::create(['ativo' => false, 'credenciais' => [], 'intervalo_inform' => 300]);
    }

    public function credencial(string $k): ?string
    {
        return ($this->credenciais ?? [])[$k] ?? null;
    }
}
