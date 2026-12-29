<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rb_planos', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('mikrotik_id');
            $table->unsignedBigInteger('plano_id');

            $table->string('nome');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rb_planos');
    }
};