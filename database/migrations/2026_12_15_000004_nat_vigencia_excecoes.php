<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NAT editável pelo site, com vigência (o "Quem era?" usa a regra que valia NA HORA pesquisada).
 * Exceções: IP público fixo de um cliente (1:1 ou direto no PPPoE) e redirecionamento de portas.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('cgnat_regras', function (Blueprint $t) {
            $t->dateTime('vigente_de')->nullable()->index();   // null = desde sempre
            $t->dateTime('vigente_ate')->nullable()->index();  // null = em uso
            $t->string('observacao', 200)->nullable();
            $t->string('alterado_por', 150)->nullable();
        });

        Schema::create('nat_excecoes', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 10);                     // fixo | porta
            $t->string('login', 100)->nullable()->index();
            $t->unsignedBigInteger('cliente_id')->nullable()->index();
            $t->string('ip_publico', 45)->index();
            $t->string('ip_privado', 45)->nullable()->index(); // fixo sem privado = IP público direto no PPPoE
            $t->string('protocolo', 10)->nullable();    // tcp | udp | tcp+udp (porta)
            $t->unsignedInteger('porta_ini')->nullable();
            $t->unsignedInteger('porta_fim')->nullable();
            $t->unsignedInteger('porta_interna')->nullable();
            $t->string('observacao', 200)->nullable();
            $t->dateTime('vigente_de')->nullable()->index();
            $t->dateTime('vigente_ate')->nullable()->index();
            $t->string('alterado_por', 150)->nullable();
            $t->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('nat_excecoes');
        Schema::table('cgnat_regras', fn (Blueprint $t) => $t->dropColumn(['vigente_de', 'vigente_ate', 'observacao', 'alterado_por']));
    }
};
