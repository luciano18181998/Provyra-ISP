<?php

use App\Casts\SenhaCriptografada;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Criptografa as senhas de MikroTik e PPPoE que estavam em texto puro.
 * Pode rodar de novo sem problema: pula o que já está criptografado.
 */
return new class extends Migration
{
    private const TABELAS = ['mikrotiks', 'pppoes'];

    public function up(): void
    {
        foreach (self::TABELAS as $tabela) {
            Schema::table($tabela, fn (Blueprint $t) => $t->text('senha')->change()); // criptografada passa de 255 letras

            $this->trocar($tabela, fn (string $s) => SenhaCriptografada::criptografada($s) ? $s : SenhaCriptografada::fechar($s));
        }
    }

    public function down(): void
    {
        foreach (self::TABELAS as $tabela) {
            $this->trocar($tabela, fn (string $s) => SenhaCriptografada::abrir($s));
            Schema::table($tabela, fn (Blueprint $t) => $t->string('senha')->change());
        }
    }

    private function trocar(string $tabela, Closure $como): void
    {
        DB::table($tabela)->select('id', 'senha')->where('senha', '!=', '')->chunkById(500, function ($linhas) use ($tabela, $como) {
            foreach ($linhas as $l) {
                $nova = $como($l->senha);
                if ($nova !== $l->senha) {
                    // só troca se ninguém mudou a senha neste meio tempo
                    DB::table($tabela)->where('id', $l->id)->where('senha', $l->senha)->update(['senha' => $nova]);
                }
            }
        });
    }
};
