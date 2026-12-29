<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('olt_onus', function (Blueprint $t) {
            $t->timestamp('nova_em')->nullable()->after('lida_em');    // apareceu na OLT (ONU nova)
            $t->timestamp('nova_ok_em')->nullable()->after('nova_em'); // alguém marcou "já liberei"
        });
    }

    public function down(): void
    {
        Schema::table('olt_onus', function (Blueprint $t) {
            $t->dropColumn(['nova_em', 'nova_ok_em']);
        });
    }
};
