<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('configuracoes', function (Blueprint $table) {

            $table->id();

            $table->string('nome_empresa')->nullable();

            $table->string('whatsapp')->nullable();
            $table->boolean('mostrar_whatsapp')
                ->default(true);

            $table->string('telefone')->nullable();
            $table->boolean('mostrar_telefone')
                ->default(true);

            $table->string('email')->nullable();
            $table->boolean('mostrar_email')
                ->default(true);

            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('configuracoes');
    }
};