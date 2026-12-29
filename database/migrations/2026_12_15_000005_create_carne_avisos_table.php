<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Avisos de "carnê acabando / acabou" já mandados (para não repetir). */
return new class extends Migration
{
    public function up()
    {
        Schema::create('carne_avisos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('cliente_id')->index();
            $t->date('ultimo_vencimento');
            $t->string('etapa', 10);            // acabando | acabou
            $t->string('canais', 60)->nullable(); // telegram,email
            $t->text('erro')->nullable();
            $t->timestamps();
            $t->unique(['cliente_id', 'ultimo_vencimento', 'etapa']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('carne_avisos');
    }
};
