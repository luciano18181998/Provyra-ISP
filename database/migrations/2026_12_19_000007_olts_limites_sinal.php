<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('olts', function (Blueprint $t) {
            // Sinal recebido pela ONU: igual ou abaixo de "fraco" = amarelo; igual ou abaixo de "ruim" = vermelho
            $t->decimal('sinal_fraco', 5, 2)->default(-26.00)->after('vlan_base');
            $t->decimal('sinal_ruim', 5, 2)->default(-26.30)->after('sinal_fraco');
        });
    }

    public function down(): void
    {
        Schema::table('olts', function (Blueprint $t) {
            $t->dropColumn(['sinal_fraco', 'sinal_ruim']);
        });
    }
};
