<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Cliente extends Model
{
    /** Senha da Área do Cliente nunca sai em JSON/array */
    protected $hidden = ['portal_senha'];

    protected $fillable = [
        'nome',
        'cpf',
        'telefone',
        'email',
        'rg',
        'inscricao_estadual',
        'rua',
        'cep',
        'bairro',
        'numero_casa',
        'complemento',
        'cidade',
        'uf',
        'codigo_municipio',
        'localizacao',
        'forma_pagamento',
        'vencimento',
        'regiao_id',
        'plano_id',
        'valor_plano',

        // Asaas
        'asaas_customer_id',

        // Cobrança / bloqueio
        'banco_cobranca',
        'dias_bloqueio',
        'bloqueado',
        'bloqueado_em',
        'perfil_anterior',
        'confianca_ate',
        'confianca_usos',
    ];

    protected $casts = [
        'bloqueado' => 'boolean',
        'bloqueado_em' => 'datetime',
        'confianca_ate' => 'datetime',
    ];

    public function regiao()
    {
        return $this->belongsTo(Regiao::class);
    }

    public function plano()
    {
        return $this->belongsTo(Plano::class);
    }

    public function pppoe()
    {
        return $this->hasOne(
            Pppoe::class,
            'cliente_id'
        );
    }

    public function asaasCarnes()
    {
        return $this->hasMany(AsaasCarne::class);
    }

    public function bancoBoletos()
    {
        return $this->hasMany(BancoBoleto::class);
    }

    /** Dias de atraso para bloqueio: o do cliente ou o padrão das Configurações. */
    public function diasParaBloqueio(): ?int
    {
        if ($this->dias_bloqueio !== null) {
            return (int) $this->dias_bloqueio;
        }

        $padrao = Configuracao::first()->dias_bloqueio ?? null;

        return $padrao !== null && $padrao !== '' ? (int) $padrao : null;
    }
}
