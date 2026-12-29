<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();

            $table->string('nome');
            $table->string('cpf');

            $table->string('telefone')->nullable();
            $table->string('email')->nullable();
            $table->string('rg')->nullable();

            $table->string('rua')->nullable();
            $table->string('cep')->nullable();
            $table->string('bairro')->nullable();
            $table->string('numero_casa')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clientes');
    }
};