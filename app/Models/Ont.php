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

    /** ONUs do mesmo cliente com sinal lido agora pela OLT. */
    public function onusNaOlt()
    {
        return $this->hasMany(OltOnu::class, 'cliente_id', 'cliente_id')
            ->where('status', 'online')->whereNotNull('sinal_rx')->where('lida_em', '>=', now()->subMinutes(30));
    }

    /**
     * Roteador sem fibra não tem sinal próprio: vale o da ONU do cliente, lido pela OLT.
     * Com mais de uma ONU no cliente não dá para saber qual é a dele: null.
     */
    public function onuDoSinal(): ?OltOnu
    {
        return $this->sinal_rx === null && $this->cliente_id && $this->onusNaOlt->count() === 1 ? $this->onusNaOlt->first() : null;
    }

    /** Sinal RX do aparelho ou, se ele não tiver, o da ONU do cliente na OLT. */
    public function sinalMostrado(): ?float
    {
        return $this->sinal_rx ?? $this->onuDoSinal()?->sinal_rx;
    }

    public function scopeSinalRuim($q)
    {
        return $q->where(fn ($w) => $w->where('sinal_rx', '<', -27)
            ->orWhere(fn ($o) => $o->whereNull('sinal_rx')->has('onusNaOlt', '=', 1)->whereHas('onusNaOlt', fn ($n) => $n->where('sinal_rx', '<', -27))));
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
        $rx = $this->sinalMostrado();
        if ($rx === null) {
            return null;
        }

        return $rx >= -25 ? 'bom' : ($rx >= -27 ? 'atencao' : 'ruim');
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
