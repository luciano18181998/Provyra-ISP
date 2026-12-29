<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banco_boletos', function (Blueprint $table) {
            $table->id();

            $table->foreignId('cliente_id')
                ->constrained('clientes')
                ->cascadeOnDelete();

            $table->string('banco', 20);              // sicoob | itau | bradesco
            $table->uuid('carne_uuid')->index();      // agrupa as parcelas de um carnê

            $table->integer('parcela');
            $table->integer('quantidade_parcelas');

            $table->string('seu_numero', 30)->nullable();
            $table->string('nosso_numero', 30)->nullable();
            $table->string('id_externo', 60)->nullable(); // id do boleto no banco, quando houver

            $table->string('linha_digitavel', 60)->nullable();
            $table->string('codigo_barras', 60)->nullable();
            $table->text('pix_copia_cola')->nullable();

            $table->decimal('valor', 10, 2);
            $table->date('vencimento');

            $table->string('status')->default('PENDING'); // PENDING | RECEIVED | CANCELED | ERROR
            $table->dateTime('data_pagamento')->nullable();
            $table->decimal('valor_pago', 10, 2)->nullable();

            $table->unsignedBigInteger('confirmado_por_id')->nullable();
            $table->string('confirmado_por_nome')->nullable();
            $table->string('forma_confirmacao')->nullable();
            $table->dateTime('confirmado_em')->nullable();

            $table->text('erro')->nullable();
            $table->json('resposta_banco')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banco_boletos');
    }
};
