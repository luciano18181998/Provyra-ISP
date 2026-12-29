<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $table) {

            $table->string('localizacao')->nullable();

            $table->string('forma_pagamento')->nullable();

            $table->integer('vencimento')->nullable();

            $table->unsignedBigInteger('regiao_id')->nullable();

            $table->unsignedBigInteger('plano_id')->nullable();

            $table->decimal('valor_plano', 10, 2)->nullable();

        });
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $table) {

            $table->dropColumn([
                'localizacao',
                'forma_pagamento',
                'vencimento',
                'regiao_id',
                'plano_id',
                'valor_plano'
            ]);

        });
    }
};