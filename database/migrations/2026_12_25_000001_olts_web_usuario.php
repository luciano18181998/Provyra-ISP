<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('olts', function (Blueprint $t) {
            // usuário do painel web (a senha é a mesma do cadastro: cli_senha)
            $t->string('web_usuario', 60)->nullable()->after('web_porta');
        });
    }

    public function down(): void
    {
        Schema::table('olts', function (Blueprint $t) {
            $t->dropColumn('web_usuario');
        });
    }
};
