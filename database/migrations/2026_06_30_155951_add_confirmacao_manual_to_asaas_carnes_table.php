<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddConfirmacaoManualToAsaasCarnesTable extends Migration
{
    public function up()
    {
        Schema::table('asaas_carnes', function (Blueprint $table) {
            $table->unsignedBigInteger('confirmado_por_id')->nullable();
            $table->string('confirmado_por_nome')->nullable();
            $table->string('forma_confirmacao')->nullable();
            $table->dateTime('confirmado_em')->nullable();
        });
    }

    public function down()
    {
        Schema::table('asaas_carnes', function (Blueprint $table) {
            $table->dropColumn([
                'confirmado_por_id',
                'confirmado_por_nome',
                'forma_confirmacao',
                'confirmado_em'
            ]);
        });
    }
}