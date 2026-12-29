<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('olt_onus', function (Blueprint $t) {
            $t->id();
            $t->foreignId('olt_id')->constrained('olts')->cascadeOnDelete();
            $t->unsignedTinyInteger('pon');
            $t->unsignedSmallInteger('onu');                 // ONU ID dentro da PON
            $t->string('serial', 20);                        // como a OLT mostra (ex.: HWTC844F00A6)
            $t->string('modelo', 60)->nullable();
            $t->string('status', 10)->default('offline');    // online / offline
            $t->unsignedInteger('distancia_m')->nullable();
            $t->decimal('sinal_rx', 6, 2)->nullable();       // dBm recebido pela ONU
            $t->decimal('sinal_tx', 6, 2)->nullable();       // dBm enviado pela ONU
            $t->decimal('temperatura', 5, 1)->nullable();
            $t->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $t->boolean('vinculo_manual')->default(false);
            $t->timestamp('online_em')->nullable();          // quando ficou online pela última vez
            $t->timestamp('offline_em')->nullable();         // quando caiu pela última vez
            $t->timestamp('lida_em')->nullable();            // última leitura em que apareceu
            $t->timestamps();

            // A mesma ONU pode estar autorizada em mais de uma PON (cadastro antigo que ficou): a chave é PON + ONU ID
            $t->unique(['olt_id', 'pon', 'onu']);
            $t->index(['olt_id', 'serial']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('olt_onus');
    }
};
