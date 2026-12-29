<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
{
    Schema::table('configuracoes', function ($table) {
        $table->string('instagram')->nullable();
        $table->boolean('mostrar_instagram')->default(1);
    });
}

public function down()
{
    Schema::table('configuracoes', function ($table) {
        $table->dropColumn([
            'instagram',
            'mostrar_instagram'
        ]);
    });
}
};