<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsappConfiguracao;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** WhatsApp Cloud API (Meta). */
class OficialDriver implements Driver
{
    public const GRAPH = 'https://graph.facebook.com/v21.0';

    public function __construct(private WhatsappConfiguracao $config)
    {
    }

    private function http()
    {
        $token = $this->config->credencial('token');

        if (!$token || !$this->config->credencial('phone_number_id')) {
            throw new RuntimeException('API oficial sem token ou Phone Number ID.');
        }

        return Http::withToken($token)->acceptJson()->timeout(20);
    }

    private function enviar(array $corpo): ?string
    {
        $r = $this->http()->post(self::GRAPH . '/' . $this->config->credencial('phone_number_id') . '/messages',
            ['messaging_product' => 'whatsapp'] + $corpo);

        if (!$r->successful()) {
            throw new RuntimeException('Meta recusou: ' . ($r->json('error.message') ?? mb_substr($r->body(), 0, 300)));
        }

        return $r->json('messages.0.id');
    }

    public function enviarTexto(string $numero, string $texto): ?string
    {
        return $this->enviar(['to' => $numero, 'type' => 'text', 'text' => ['body' => $texto, 'preview_url' => true]]);
    }

    public function enviarAviso(string $numero, string $tipo, string $texto, array $parametros): ?string
    {
        $modelo = $this->config->credencial('modelo_' . $tipo);

        // Sem modelo aprovado, a Meta só aceita texto livre dentro da janela de 24h.
        if (!$modelo) {
            return $this->enviarTexto($numero, $texto);
        }

        return $this->enviar([
            'to' => $numero,
            'type' => 'template',
            'template' => [
                'name' => $modelo,
                'language' => ['code' => $this->config->credencial('idioma', 'pt_BR')],
                'components' => [[
                    'type' => 'body',
                    'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => (string) $p], array_values($parametros)),
                ]],
            ],
        ]);
    }

    public function baixarMidia(\App\Models\WhatsappMensagem $m): array
    {
        $id = $m->midia['id'] ?? null;
        if (!$id) {
            throw new RuntimeException('Mensagem sem identificador de mídia.');
        }

        $info = $this->http()->get(self::GRAPH . '/' . $id);
        if (!$info->successful() || !$info->json('url')) {
            throw new RuntimeException('Meta não devolveu a mídia: ' . ($info->json('error.message') ?? $info->status()));
        }

        $arq = $this->http()->timeout(60)->get($info->json('url'));
        if (!$arq->successful()) {
            throw new RuntimeException('Falha ao baixar a mídia da Meta (' . $arq->status() . ').');
        }

        return ['conteudo' => $arq->body(), 'mime' => (string) ($info->json('mime_type') ?: 'application/octet-stream'), 'nome' => $m->midia['nome'] ?? null];
    }

    public function status(): array
    {
        $r = $this->http()->get(self::GRAPH . '/' . $this->config->credencial('phone_number_id'), [
            'fields' => 'display_phone_number,verified_name,quality_rating',
        ]);

        if (!$r->successful()) {
            return ['conectado' => false, 'texto' => 'Erro: ' . ($r->json('error.message') ?? $r->status())];
        }

        return ['conectado' => true, 'texto' => 'Conectado: ' . $r->json('verified_name') . ' (' . $r->json('display_phone_number') . ')'];
    }

    /** Confere a assinatura X-Hub-Signature-256 enviada pela Meta. */
    public function assinaturaValida(string $corpo, ?string $assinatura): bool
    {
        $segredo = $this->config->credencial('app_secret');

        if (!$segredo || !$assinatura) {
            return false;
        }

        return hash_equals('sha256=' . hash_hmac('sha256', $corpo, $segredo), $assinatura);
    }
}
