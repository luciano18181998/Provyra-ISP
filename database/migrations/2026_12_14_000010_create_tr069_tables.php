<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('tr069_configuracoes', function (Blueprint $table) {
            $table->id();
            $table->boolean('ativo')->default(false);
            $table->string('nbi_url')->nullable();          // API do GenieACS (porta 7557)
            $table->text('credenciais')->nullable();        // usuário/senha do proxy, criptografado
            $table->string('acs_url')->nullable();          // endereço que a ONT usa (porta 7547) - só informativo
            $table->unsignedInteger('intervalo_inform')->default(300);
            $table->timestamp('sincronizado_em')->nullable();
            $table->text('ultimo_erro')->nullable();
            $table->timestamps();
        });

        Schema::create('onts', function (Blueprint $table) {
            $table->id();
            $table->string('device_id', 191)->unique();    // _id no GenieACS
            $table->string('serial', 100)->nullable()->index();
            $table->string('fabricante', 100)->nullable();
            $table->string('modelo', 100)->nullable();
            $table->string('firmware', 100)->nullable();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->boolean('vinculo_manual')->default(false);
            $table->string('pppoe_usuario', 100)->nullable()->index();
            $table->string('ip_wan', 64)->nullable();
            $table->decimal('sinal_rx', 6, 2)->nullable();  // dBm
            $table->decimal('sinal_tx', 6, 2)->nullable();
            $table->string('ssids', 500)->nullable();
            $table->unsignedBigInteger('uptime')->nullable();
            $table->timestamp('ultimo_inform')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('tr069_acoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ont_id')->constrained('onts')->cascadeOnDelete();
            $table->string('acao', 30);
            $table->string('detalhe', 500)->nullable();
            $table->string('resultado', 20);   // executada | na_fila | erro
            $table->text('erro')->nullable();
            $table->string('usuario')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('tr069_acoes');
        Schema::dropIfExists('onts');
        Schema::dropIfExists('tr069_configuracoes');
    }
};
