<?php

namespace App\Services\WhatsApp;

interface Driver
{
    /** Envia texto livre. Retorna o id da mensagem no WhatsApp. */
    public function enviarTexto(string $numero, string $texto): ?string;

    /**
     * Envia um aviso automático (cobrança, bloqueio...). Na API oficial usa o modelo
     * aprovado na Meta; no QR code manda o texto pronto.
     */
    public function enviarAviso(string $numero, string $tipo, string $texto, array $parametros): ?string;

    /** Baixa o arquivo de uma mensagem recebida: ['conteudo' => bytes, 'mime' => tipo, 'nome' => ?string]. */
    public function baixarMidia(\App\Models\WhatsappMensagem $m): array;

    /** Situação da conexão, em português, para a tela. */
    public function status(): array;
}
