<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            // Dias após o vencimento para bloquear. NULL = usa o padrão de Configurações.
            $table->unsignedInteger('dias_bloqueio')->nullable()->after('vencimento');
            // asaas | sicoob | itau | bradesco
            $table->string('banco_cobranca', 20)->nullable()->after('forma_pagamento');
            $table->boolean('bloqueado')->default(false)->after('dias_bloqueio');
            $table->dateTime('bloqueado_em')->nullable()->after('bloqueado');
            $table->string('perfil_anterior')->nullable()->after('bloqueado_em');
        });
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->dropColumn(['dias_bloqueio', 'banco_cobranca', 'bloqueado', 'bloqueado_em', 'perfil_anterior']);
        });
    }
};
