<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pppoes', function (Blueprint $table) {
            $table->timestamp('ultima_verificacao')
                  ->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pppoes', function (Blueprint $table) {
            $table->dropColumn('ultima_verificacao');
        });
    }
};