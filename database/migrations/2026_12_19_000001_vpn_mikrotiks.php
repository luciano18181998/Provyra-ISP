<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mikrotiks', function (Blueprint $t) {
            $t->string('vpn_tipo', 20)->nullable()->after('porta');      // wireguard (outros tipos no futuro)
            $t->string('vpn_ip', 45)->nullable()->after('vpn_tipo');      // IP da RB dentro da VPN
            $t->text('vpn_chave_privada')->nullable()->after('vpn_ip');   // criptografada
            $t->string('vpn_chave_publica', 64)->nullable()->after('vpn_chave_privada');
            $t->string('vpn_redes', 255)->nullable()->after('vpn_chave_publica'); // redes atrás da RB (ONTs, CGNAT)
            $t->text('vpn_pendente')->nullable()->after('vpn_redes');     // usuário/senha esperando o túnel subir (criptografado)
            $t->string('vpn_ip_antigo', 45)->nullable()->after('vpn_pendente');
            $t->timestamp('vpn_conectada_em')->nullable()->after('vpn_ip_antigo');
        });
    }

    public function down(): void
    {
        Schema::table('mikrotiks', function (Blueprint $t) {
            $t->dropColumn(['vpn_tipo', 'vpn_ip', 'vpn_chave_privada', 'vpn_chave_publica', 'vpn_redes', 'vpn_pendente', 'vpn_ip_antigo', 'vpn_conectada_em']);
        });
    }
};
