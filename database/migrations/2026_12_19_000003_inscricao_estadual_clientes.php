<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $t) {
            // CNPJ contribuinte do ICMS: a SEFAZ exige a IE na NFCom. "ISENTO" para isentos; vazio = não contribuinte.
            $t->string('inscricao_estadual', 20)->nullable()->after('rg');
        });
    }

    public function down(): void
    {
        Schema::table('clientes', fn (Blueprint $t) => $t->dropColumn('inscricao_estadual'));
    }
};
