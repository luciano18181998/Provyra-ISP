<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pppoe_backups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mikrotik_id')->nullable()->constrained('mikrotiks')->nullOnDelete();
            $table->string('mikrotik_nome')->nullable();
            $table->string('origem', 20)->default('manual'); // manual | automatico | upload
            $table->unsignedInteger('qtd_secrets')->default(0);
            $table->unsignedInteger('qtd_perfis')->default(0);
            $table->string('arquivo');                       // caminho em storage/app (criptografado)
            $table->string('criado_por')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pppoe_backups');
    }
};
