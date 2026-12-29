<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Área do Cliente: senha própria do cliente (até criar, entra com o CPF)
 * e a autorização, no PPPoE, para ele trocar nome/senha do Wi-Fi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $t) {
            if (!Schema::hasColumn('clientes', 'portal_senha')) {
                $t->string('portal_senha')->nullable();
                $t->timestamp('portal_senha_em')->nullable();
                $t->timestamp('portal_ultimo_acesso')->nullable();
            }
        });

        Schema::table('pppoes', function (Blueprint $t) {
            if (!Schema::hasColumn('pppoes', 'portal_wifi')) {
                $t->boolean('portal_wifi')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::table('clientes', fn (Blueprint $t) => $t->dropColumn(['portal_senha', 'portal_senha_em', 'portal_ultimo_acesso']));
        Schema::table('pppoes', fn (Blueprint $t) => $t->dropColumn('portal_wifi'));
    }
};
