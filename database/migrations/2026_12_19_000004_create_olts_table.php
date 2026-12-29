<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('olts', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 80);
            $t->string('marca', 30)->default('cianet');      // driver que conversa com a OLT
            $t->string('host', 120);                          // IP local, público ou o IP interno pela VPN
            $t->foreignId('mikrotik_id')->nullable()->constrained('mikrotiks')->nullOnDelete(); // RB por onde passa (VPN)

            // SNMP: leitura (ONUs, sinal, status)
            $t->string('snmp_versao', 3)->default('2c');
            $t->unsignedInteger('snmp_porta')->default(161);
            $t->text('snmp_community')->nullable();           // criptografado

            // Linha de comando: só para ações (liberar ONU etc.), desligada por padrão
            $t->string('cli_tipo', 10)->default('nenhum');    // nenhum, telnet, ssh
            $t->unsignedInteger('cli_porta')->nullable();
            $t->string('cli_usuario', 60)->nullable();
            $t->text('cli_senha')->nullable();                // criptografado

            $t->unsignedInteger('web_porta')->nullable();     // só para o link "abrir página da OLT"

            // Regra de VLAN: PON N usa o perfil vlan(base + N). Ex.: base 100 → PON1 = vlan101
            $t->unsignedInteger('vlan_base')->default(100);
            $t->boolean('liberar_auto')->default(false);      // liberar ONU nova sozinho (ainda não ligado)

            $t->boolean('ativo')->default(true);
            $t->text('observacao')->nullable();

            // Último teste de conexão
            $t->timestamp('teste_em')->nullable();
            $t->boolean('teste_ok')->nullable();
            $t->text('teste_resultado')->nullable();          // JSON

            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('olts');
    }
};
