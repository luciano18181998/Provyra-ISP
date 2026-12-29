<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('asaas_carnes', function (Blueprint $table) {

            $table->id();

            $table->foreignId('cliente_id')
                ->constrained('clientes')
                ->cascadeOnDelete();

            $table->string('asaas_customer_id')->nullable();

            $table->string('asaas_payment_id')->nullable();

            $table->string('asaas_installment_id')->nullable();

            $table->integer('parcela');

            $table->integer('quantidade_parcelas');

            $table->decimal('valor', 10, 2);

            $table->date('vencimento');

            $table->string('status')
                ->default('PENDING');

            $table->string('boleto_url')->nullable();

            $table->string('invoice_url')->nullable();

            $table->string('pix_qrcode')->nullable();

            $table->string('pix_payload')->nullable();

            $table->dateTime('data_pagamento')->nullable();

            $table->decimal('valor_pago', 10, 2)->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asaas_carnes');
    }
};