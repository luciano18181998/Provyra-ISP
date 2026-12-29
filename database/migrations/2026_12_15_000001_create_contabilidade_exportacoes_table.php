<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Histórico do que foi gerado/enviado para a contabilidade.
 * O arquivo exato fica em storage/app/contabilidade/ (fora da pasta pública).
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('contabilidade_exportacoes', function (Blueprint $table) {
            $table->id();
            $table->date('periodo_de');
            $table->date('periodo_ate');
            $table->string('tipo', 20);                 // zip | planilha | email | email_automatico
            $table->string('status', 10)->default('ok'); // ok | erro
            $table->string('usuario_nome')->nullable();
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->text('destinatarios')->nullable();
            $table->string('arquivo')->nullable();       // caminho relativo no disco local
            $table->string('arquivo_nome')->nullable();
            $table->unsignedBigInteger('arquivo_tamanho')->nullable();
            $table->char('arquivo_sha256', 64)->nullable();
            $table->unsignedInteger('qtd_recebimentos')->default(0);
            $table->decimal('total_recebido', 12, 2)->default(0);
            $table->decimal('total_parcelas', 12, 2)->default(0);
            $table->unsignedInteger('qtd_notas')->default(0);
            $table->decimal('total_notas', 12, 2)->default(0);
            $table->json('resumo')->nullable();
            $table->text('erro')->nullable();
            $table->timestamps();

            $table->index(['periodo_de', 'periodo_ate']);
            $table->index('created_at');
        });
    }

    public function down()
    {
        Schema::dropIfExists('contabilidade_exportacoes');
    }
};
