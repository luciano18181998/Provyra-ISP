<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca o que veio da importação (Asaas/Sicoob do sistema antigo):
 * permite desfazer a importação e não emitir nota automática de parcela importada.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['clientes', 'asaas_carnes', 'banco_boletos'] as $t) {
            if (!Schema::hasColumn($t, 'importado_em')) {
                Schema::table($t, function (Blueprint $table) {
                    $table->timestamp('importado_em')->nullable()->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['clientes', 'asaas_carnes', 'banco_boletos'] as $t) {
            if (Schema::hasColumn($t, 'importado_em')) {
                Schema::table($t, function (Blueprint $table) {
                    $table->dropIndex(['importado_em']);
                    $table->dropColumn('importado_em');
                });
            }
        }
    }
};
