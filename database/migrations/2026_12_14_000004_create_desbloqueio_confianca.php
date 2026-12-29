<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configuracoes', function (Blueprint $table) {
            $table->boolean('bloqueio_automatico')->default(false);
            $table->unsignedInteger('dias_desbloqueio_confianca')->default(5);
            $table->unsignedInteger('limite_desbloqueio_confianca')->default(1);
        });

        Schema::table('clientes', function (Blueprint $table) {
            $table->dateTime('confianca_ate')->nullable()->after('perfil_anterior');
            $table->unsignedInteger('confianca_usos')->default(0)->after('confianca_ate');
        });

        Schema::create('bloqueio_historicos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->string('acao', 30); // bloqueio | desbloqueio_pagamento | confianca | desbloqueio_manual
            $table->string('detalhe')->nullable();
            $table->string('usuario_nome')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bloqueio_historicos');

        Schema::table('clientes', function (Blueprint $table) {
            $table->dropColumn(['confianca_ate', 'confianca_usos']);
        });

        Schema::table('configuracoes', function (Blueprint $table) {
            $table->dropColumn(['bloqueio_automatico', 'dias_desbloqueio_confianca', 'limite_desbloqueio_confianca']);
        });
    }
};
