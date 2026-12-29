<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pppoes', function (Blueprint $table) {

            $table->id();

            // Cliente
            $table->unsignedBigInteger('cliente_id')->nullable();

            // Login PPPoE
            $table->string('usuario');

            // Senha PPPoE
            $table->string('senha');

            // RB MikroTik
            $table->unsignedBigInteger('mikrotik_id')->nullable();

            // Plano
            $table->unsignedBigInteger('rb_plano_id')->nullable();

            // VLAN
            $table->unsignedBigInteger('vlan_id')->nullable();

            // CTO
            $table->unsignedBigInteger('cto_id')->nullable();

            // Porta ocupada na CTO
            $table->integer('porta_cto')->nullable();

            // Status
            $table->string('status')->default('Offline');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pppoes');
    }
};
