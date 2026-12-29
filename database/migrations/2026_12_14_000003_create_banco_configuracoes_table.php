<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banco_configuracoes', function (Blueprint $table) {
            $table->id();
            $table->string('banco', 20)->unique();      // sicoob | itau | bradesco | geral
            $table->boolean('ativo')->default(false);
            $table->string('ambiente', 10)->default('sandbox');
            $table->text('credenciais')->nullable();    // JSON criptografado com a APP_KEY
            $table->unsignedBigInteger('atualizado_por')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banco_configuracoes');
    }
};
