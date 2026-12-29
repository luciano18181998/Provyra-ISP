<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_mensagens', function (Blueprint $t) {
            // {id (mídia na Meta), mime, nome, arquivo (cópia salva em storage/app/whatsapp-midia)}
            $t->text('midia')->nullable()->after('texto');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_mensagens', function (Blueprint $t) {
            $t->dropColumn('midia');
        });
    }
};
