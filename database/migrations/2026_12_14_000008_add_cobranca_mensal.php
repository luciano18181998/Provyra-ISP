<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // Mês (AAAAMM) da mensalidade gerada automaticamente: evita cobrar o mesmo mês duas vezes.
        Schema::table('asaas_carnes', function (Blueprint $table) {
            $table->string('competencia_mensal', 6)->nullable()->index();
        });

        Schema::table('banco_boletos', function (Blueprint $table) {
            $table->string('competencia_mensal', 6)->nullable()->index();
        });

        // Começa DESLIGADO: o administrador liga na tela "Cobrança Online" depois de conferir.
        Schema::table('configuracoes', function (Blueprint $table) {
            $table->boolean('cobranca_mensal_automatica')->default(false);
        });
    }

    public function down()
    {
        Schema::table('asaas_carnes', fn (Blueprint $t) => $t->dropColumn('competencia_mensal'));
        Schema::table('banco_boletos', fn (Blueprint $t) => $t->dropColumn('competencia_mensal'));
        Schema::table('configuracoes', fn (Blueprint $t) => $t->dropColumn('cobranca_mensal_automatica'));
    }
};
