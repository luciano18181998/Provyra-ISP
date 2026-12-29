<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fila da emissão automática de NFCom quando o cliente paga, e o envio ao cliente
 * (e-mail com PDF + XML; sem e-mail, WhatsApp com link do PDF).
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('notas_automaticas', function (Blueprint $table) {
            $table->id();
            $table->string('origem_tipo', 10);              // asaas | banco
            $table->unsignedBigInteger('origem_id');        // id em asaas_carnes / banco_boletos
            $table->unsignedBigInteger('cliente_id');
            $table->decimal('valor', 10, 2);
            $table->string('competencia', 6);               // AAAAMM
            $table->date('vencimento')->nullable();
            $table->dateTime('pago_em')->nullable();
            $table->unsignedBigInteger('nota_fiscal_id')->nullable();
            // aguardando | erro_emissao | emitida | enviada | sem_contato | erro_envio
            $table->string('status', 20)->default('aguardando');
            $table->string('canal', 10)->nullable();        // email | whatsapp
            $table->string('destino')->nullable();
            $table->unsignedSmallInteger('tentativas')->default(0);
            $table->dateTime('proxima_tentativa_em')->nullable();
            $table->dateTime('enviado_em')->nullable();
            $table->text('ultimo_erro')->nullable();
            $table->timestamps();

            $table->unique(['origem_tipo', 'origem_id']);   // uma parcela paga = uma nota
            $table->index(['status', 'proxima_tentativa_em']);
            $table->index('cliente_id');
            $table->index('nota_fiscal_id');
        });

        Schema::table('nfcom_configuracoes', function (Blueprint $table) {
            $table->boolean('emissao_automatica')->default(true);
        });
    }

    public function down()
    {
        Schema::dropIfExists('notas_automaticas');

        Schema::table('nfcom_configuracoes', function (Blueprint $table) {
            $table->dropColumn('emissao_automatica');
        });
    }
};
