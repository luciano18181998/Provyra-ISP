<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('configuracoes', function (Blueprint $table) {
            $table->string('plano_bloqueio')->nullable();
            $table->integer('dias_bloqueio')->nullable();
            $table->unsignedBigInteger('mikrotik_id')->nullable();
            $table->string('interface_rb')->nullable();
        });
    }

    public function down()
    {
        Schema::table('configuracoes', function (Blueprint $table) {
            $table->dropColumn([
                'plano_bloqueio',
                'dias_bloqueio',
                'mikrotik_id',
                'interface_rb'
            ]);
        });
    }
};