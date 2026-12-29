<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mikrotiks', function (Blueprint $t) {
            // login da RB na VPN (L2TP, SSTP, OpenVPN); o WireGuard usa chaves
            $t->string('vpn_usuario', 40)->nullable()->after('vpn_chave_publica');
            $t->text('vpn_senha')->nullable()->after('vpn_usuario'); // criptografada
        });
    }

    public function down(): void
    {
        Schema::table('mikrotiks', fn (Blueprint $t) => $t->dropColumn(['vpn_usuario', 'vpn_senha']));
    }
};
