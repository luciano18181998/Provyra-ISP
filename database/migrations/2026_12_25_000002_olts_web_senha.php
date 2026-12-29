<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('olts', function (Blueprint $t) {
            $t->text('web_senha')->nullable()->after('web_usuario'); // criptografada (cast encrypted)
        });
    }

    public function down(): void
    {
        Schema::table('olts', function (Blueprint $t) {
            $t->dropColumn('web_senha');
        });
    }
};
