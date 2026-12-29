<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ont extends Model
{
    protected $fillable = [
        'device_id', 'serial', 'fabricante', 'modelo', 'firmware', 'cliente_id', 'vinculo_manual', 'pppoe_usuario',
        'ip_wan', 'sinal_rx', 'sinal_tx', 'ssids', 'uptime', 'ultimo_inform',
    ];

    protected $casts = [
        'ultimo_inform' => 'datetime',
        'vinculo_manual' => 'boolean',
        'sinal_rx' => 'float',
        'sinal_tx' => 'float',
    ];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function acoes()
    {
        return $this->hasMany(Tr069Acao::class)->latest('id');
    }

    /** Online = mandou sinal de vida há menos de 2,5 intervalos de inform. */
    public function online(?int $intervalo = null): bool
    {
        $intervalo ??= (int) (Tr069Configuracao::first()->intervalo_inform ?? 300);

        return $this->ultimo_inform && $this->ultimo_inform->gt(now()->subSeconds((int) ($intervalo * 2.5)));
    }

    /** bom | atencao | ruim | null */
    public function qualidadeSinal(): ?string
    {
        if ($this->sinal_rx === null) {
            return null;
        }

        return $this->sinal_rx >= -25 ? 'bom' : ($this->sinal_rx >= -27 ? 'atencao' : 'ruim');
    }

    public function uptimeTexto(): ?string
    {
        if (!$this->uptime) {
            return null;
        }
        $d = intdiv($this->uptime, 86400);
        $h = intdiv($this->uptime % 86400, 3600);
        $m = intdiv($this->uptime % 3600, 60);

        return ($d ? $d . 'd ' : '') . $h . 'h ' . $m . 'min';
    }
}
