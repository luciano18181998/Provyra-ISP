<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OltOnu extends Model
{
    protected $table = 'olt_onus';

    protected $fillable = [
        'olt_id', 'pon', 'onu', 'serial', 'modelo', 'status', 'distancia_m',
        'sinal_rx', 'sinal_tx', 'temperatura', 'cliente_id', 'vinculo_manual',
        'online_em', 'offline_em', 'lida_em', 'nova_em', 'nova_ok_em',
    ];

    protected $casts = [
        'sinal_rx' => 'float',
        'sinal_tx' => 'float',
        'temperatura' => 'float',
        'vinculo_manual' => 'boolean',
        'online_em' => 'datetime',
        'offline_em' => 'datetime',
        'lida_em' => 'datetime',
        'nova_em' => 'datetime',
        'nova_ok_em' => 'datetime',
    ];

    /** Apareceu na OLT e ninguém marcou "já liberei" ainda. */
    public function esperandoLiberar(): bool
    {
        return $this->nova_em !== null && $this->nova_ok_em === null;
    }

    public function olt()
    {
        return $this->belongsTo(Olt::class);
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    /** bom / fraco / ruim, pelo sinal recebido pela ONU e os limites do cadastro da OLT. */
    public function qualidade(): ?string
    {
        if ($this->sinal_rx === null || $this->status !== 'online') {
            return null;
        }
        $fraco = $this->olt->sinal_fraco ?? -26.00;
        $ruim = $this->olt->sinal_ruim ?? -26.30;

        return match (true) {
            $this->sinal_rx <= $ruim => 'ruim',
            $this->sinal_rx <= $fraco => 'fraco',
            default => 'bom',
        };
    }

    /**
     * Serial no formato da OLT (4 letras + 8 hex). O TR-069 costuma mandar tudo em hex
     * (48575443844F00A6 = HWTC844F00A6): converte para dar para comparar.
     */
    public static function normalizarSerial(?string $s): ?string
    {
        $s = strtoupper(trim((string) $s));
        if ($s === '') {
            return null;
        }
        if (preg_match('/^([0-9A-F]{8})([0-9A-F]{8})$/', $s, $m)) {
            $fab = hex2bin($m[1]);
            if (preg_match('/^[A-Z0-9]{4}$/', $fab)) {
                return $fab . $m[2];
            }
        }

        return $s;
    }
}
