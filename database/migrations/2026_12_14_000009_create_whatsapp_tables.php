<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('whatsapp_configuracoes', function (Blueprint $table) {
            $table->id();
            $table->string('provedor', 20)->default('desligado'); // desligado | oficial | qrcode
            $table->text('credenciais')->nullable();                // criptografado (APP_KEY)
            $table->string('webhook_token', 64);                     // segredo da URL do webhook
            $table->boolean('enviar_cobranca')->default(false);
            $table->boolean('enviar_lembrete')->default(false);
            $table->unsignedTinyInteger('lembrete_dias')->default(3);
            $table->boolean('enviar_vencido')->default(false);
            $table->boolean('avisar_bloqueio')->default(false);
            $table->boolean('avisar_desbloqueio')->default(false);
            $table->text('textos')->nullable();                      // JSON com os modelos de mensagem
            $table->timestamps();
        });

        Schema::create('whatsapp_conversas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('telefone', 20);        // como o WhatsApp devolve (ex.: 5573999990000)
            $table->string('chave', 12)->unique(); // DDD + 8 últimos dígitos (resolve o 9º dígito)
            $table->string('nome')->nullable();
            $table->timestamp('ultima_mensagem_em')->nullable()->index();
            $table->timestamp('ultima_recebida_em')->nullable(); // janela de 24h da API oficial
            $table->unsignedInteger('nao_lidas')->default(0);
            $table->timestamps();
        });

        Schema::create('whatsapp_mensagens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversa_id')->constrained('whatsapp_conversas')->cascadeOnDelete();
            $table->string('direcao', 10);             // entrada | saida
            $table->string('tipo', 30)->default('texto');
            $table->text('texto')->nullable();
            $table->string('wa_id', 191)->nullable()->index();
            $table->string('status', 20)->nullable();  // enviada | entregue | lida | erro | recebida
            $table->string('origem', 30)->nullable();  // chat | cobranca | lembrete | vencido | bloqueio | desbloqueio
            $table->string('enviado_por')->nullable();
            $table->text('erro')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('whatsapp_mensagens');
        Schema::dropIfExists('whatsapp_conversas');
        Schema::dropIfExists('whatsapp_configuracoes');
    }
};
