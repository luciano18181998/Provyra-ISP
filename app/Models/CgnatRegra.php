<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CgnatRegra extends Model
{
    protected $table = 'cgnat_regras';

    protected $guarded = ['id'];

    protected $casts = ['vigente_de' => 'datetime', 'vigente_ate' => 'datetime'];

    /** Regras que valiam no momento $t (UTC); sem $t = em uso agora. */
    public function scopeVigente($q, $t = null)
    {
        $t ??= now();

        return $q->where(fn ($x) => $x->whereNull('vigente_de')->orWhere('vigente_de', '<=', $t))
            ->where(fn ($x) => $x->whereNull('vigente_ate')->orWhere('vigente_ate', '>', $t));
    }

    /** Todos os IPs privados desta regra. */
    public function privados(): array
    {
        $ini = ip2long($this->privado_inicio);

        return array_map(fn ($k) => long2ip($ini + $k * $this->passo), range(0, $this->quantidade - 1));
    }

    public function portaFim(): int
    {
        return $this->porta_inicio + $this->quantidade * $this->portas_por_ip - 1;
    }

    /** IP privado dono da porta neste IP público, ou null se a porta não é desta regra. */
    public function privadoDaPorta(int $porta): ?string
    {
        if ($porta < $this->porta_inicio) {
            return null;
        }
        $k = intdiv($porta - $this->porta_inicio, $this->portas_por_ip);
        if ($k >= $this->quantidade) {
            return null;
        }

        return long2ip(ip2long($this->privado_inicio) + $k * $this->passo);
    }

    /** Faixa de portas de um IP privado nesta regra, ou null. */
    public function portasDoPrivado(string $privado): ?array
    {
        $dif = ip2long($privado) - ip2long($this->privado_inicio);
        if ($dif < 0 || $dif % $this->passo !== 0 || intdiv($dif, $this->passo) >= $this->quantidade) {
            return null;
        }
        $ini = $this->porta_inicio + intdiv($dif, $this->passo) * $this->portas_por_ip;

        return [$ini, $ini + $this->portas_por_ip - 1];
    }
}
