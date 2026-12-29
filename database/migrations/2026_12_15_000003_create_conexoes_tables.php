<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de conexões (Marco Civil: guardar no mínimo 1 ano) + consumo por hora + CGNAT.
 * Horários em UTC (padrão do sistema); a tela mostra em horário de Brasília.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('conexoes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('mikrotik_id')->nullable()->index();
            $t->string('login', 100)->index();
            $t->unsignedBigInteger('cliente_id')->nullable()->index();
            $t->string('ipv4', 45)->nullable()->index();
            $t->string('ipv6_prefixo', 200)->nullable();
            $t->string('mac', 40)->nullable();
            $t->string('interface', 120)->nullable();
            $t->dateTime('inicio')->index();
            $t->dateTime('fim')->nullable()->index();
            $t->string('fim_motivo', 20)->nullable();   // desconectou | nova_sessao | sumiu | ip_reutilizado
            $t->string('origem', 20)->default('evento'); // evento (script on-up) | lista (lista de 5 min)
            $t->dateTime('ultima_vista');
            $t->unsignedBigInteger('bytes_down')->default(0);
            $t->unsignedBigInteger('bytes_up')->default(0);
            $t->unsignedBigInteger('contador_down')->default(0); // último contador lido do RB (para calcular a diferença)
            $t->unsignedBigInteger('contador_up')->default(0);
            $t->timestamps();
            $t->index(['login', 'fim']);
        });

        Schema::create('conexao_consumos', function (Blueprint $t) {
            $t->id();
            $t->string('login', 100);
            $t->unsignedBigInteger('cliente_id')->nullable()->index();
            $t->dateTime('hora');                       // início da hora (UTC)
            $t->unsignedBigInteger('bytes_down')->default(0);
            $t->unsignedBigInteger('bytes_up')->default(0);
            $t->unique(['login', 'hora']);
            $t->index('hora');
        });

        Schema::create('conexao_buscas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_nome', 150)->nullable();
            $t->string('ip', 45)->nullable();           // de onde a pessoa consultou
            $t->text('consulta');
            $t->text('resultado')->nullable();
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('cgnat_regras', function (Blueprint $t) {
            $t->id();
            $t->string('ip_publico', 45)->index();
            $t->string('privado_inicio', 45);           // 1º IP privado do grupo
            $t->unsignedInteger('passo')->default(1);   // de quanto em quanto o IP privado anda
            $t->unsignedInteger('quantidade');          // quantos IPs privados
            $t->unsignedInteger('porta_inicio')->default(1024);
            $t->unsignedInteger('portas_por_ip');
            $t->timestamps();
        });

        Schema::table('mikrotiks', function (Blueprint $t) {
            $t->text('token_evento')->nullable();       // criptografado
            $t->dateTime('ultimo_evento_em')->nullable();
            $t->dateTime('ultima_lista_em')->nullable();
        });

        // As regras de CGNAT de cada provedor são cadastradas na tela Conexões → Configurar RB.
    }

    public function down()
    {
        Schema::table('mikrotiks', fn (Blueprint $t) => $t->dropColumn(['token_evento', 'ultimo_evento_em', 'ultima_lista_em']));
        Schema::dropIfExists('cgnat_regras');
        Schema::dropIfExists('conexao_buscas');
        Schema::dropIfExists('conexao_consumos');
        Schema::dropIfExists('conexoes');
    }
};
