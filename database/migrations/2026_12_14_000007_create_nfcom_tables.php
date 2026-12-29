<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nfcom_configuracoes', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('ambiente')->default(2); // 1 = produção, 2 = homologação
            $table->unsignedInteger('serie')->default(1);
            $table->unsignedBigInteger('proximo_numero_producao')->default(1);
            $table->unsignedBigInteger('proximo_numero_homologacao')->default(1);

            // Emitente
            $table->string('cnpj', 14)->nullable();
            $table->string('ie', 14)->nullable();
            $table->unsignedTinyInteger('crt')->default(1); // 1 = Simples Nacional
            $table->string('razao_social', 60)->nullable();
            $table->string('nome_fantasia', 60)->nullable();
            $table->string('logradouro', 60)->nullable();
            $table->string('numero', 60)->nullable();
            $table->string('complemento', 60)->nullable();
            $table->string('bairro', 60)->nullable();
            $table->string('codigo_municipio', 7)->nullable();
            $table->string('municipio', 60)->nullable();
            $table->string('cep', 8)->nullable();
            $table->string('uf', 2)->nullable();
            $table->string('telefone', 12)->nullable();
            $table->string('email', 60)->nullable();

            // Serviço / tributação (conferir com o contador)
            $table->string('cclass', 7)->nullable();
            $table->string('cfop', 4)->default('5307');
            $table->unsignedTinyInteger('tp_serv_util')->default(4);
            $table->string('descricao_item', 120)->default('Mensalidade - Acesso à Internet');
            $table->string('icms_modo', 4)->default('SN'); // SN | 00 | 90 | 40 | 41
            $table->decimal('icms_aliquota', 5, 2)->default(0);
            $table->string('icms_cbenef', 10)->nullable();
            $table->decimal('pis_aliquota', 6, 4)->default(0);
            $table->decimal('cofins_aliquota', 6, 4)->default(0);
            $table->decimal('fust_aliquota', 6, 4)->default(0);
            $table->decimal('funttel_aliquota', 6, 4)->default(0);
            $table->string('info_complementar', 500)->nullable();

            // Certificado A1 (arquivos em storage/app/certificados/nfcom)
            $table->string('certificado')->nullable();
            $table->string('chave')->nullable();
            $table->date('certificado_validade')->nullable();
            $table->string('certificado_titular')->nullable();

            $table->timestamps();
        });

        Schema::create('notas_fiscais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes');
            $table->unsignedTinyInteger('ambiente');
            $table->unsignedInteger('serie');
            $table->unsignedBigInteger('numero');
            $table->string('chave', 44)->nullable()->index();
            $table->string('status', 20)->default('pendente'); // pendente | autorizada | rejeitada | erro | cancelada
            $table->string('competencia', 6);                    // AAAAMM
            $table->date('vencimento');
            $table->date('periodo_inicio');
            $table->date('periodo_fim');
            $table->string('descricao', 120);
            $table->decimal('valor', 10, 2);
            $table->string('cod_barras', 48)->nullable();
            $table->dateTime('emitida_em')->nullable();
            $table->string('protocolo', 20)->nullable();
            $table->dateTime('autorizada_em')->nullable();
            $table->string('cstat', 5)->nullable();
            $table->text('motivo')->nullable();
            $table->longText('xml')->nullable();      // nfcomProc (autorizada) ou XML assinado enviado
            $table->string('cancel_protocolo', 20)->nullable();
            $table->dateTime('cancelada_em')->nullable();
            $table->string('cancel_justificativa')->nullable();
            $table->longText('cancel_xml')->nullable();
            $table->string('emitida_por')->nullable();
            $table->timestamps();

            $table->unique(['ambiente', 'serie', 'numero']);
            $table->index(['cliente_id', 'competencia']);
        });

        Schema::table('clientes', function (Blueprint $table) {
            $table->string('complemento', 60)->nullable()->after('numero_casa');
            $table->string('cidade', 60)->nullable()->after('bairro');
            $table->string('uf', 2)->nullable()->after('cidade');
            $table->string('codigo_municipio', 7)->nullable()->after('uf');
        });
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->dropColumn(['complemento', 'cidade', 'uf', 'codigo_municipio']);
        });
        Schema::dropIfExists('notas_fiscais');
        Schema::dropIfExists('nfcom_configuracoes');
    }
};
