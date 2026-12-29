<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsappConfiguracao;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Conexão por QR code usando um servidor Evolution API (v2). */
class QrCodeDriver implements Driver
{
    public function __construct(private WhatsappConfiguracao $config)
    {
    }

    private function url(string $caminho): string
    {
        $base = rtrim((string) $this->config->credencial('evolution_url'), '/');

        if (!$base || !$this->config->credencial('evolution_apikey')) {
            throw new RuntimeException('QR code sem endereço ou chave do servidor Evolution.');
        }

        return $base . $caminho;
    }

    private function http()
    {
        return Http::withHeaders(['apikey' => $this->config->credencial('evolution_apikey')])->acceptJson()->timeout(20);
    }

    public function instancia(): string
    {
        return $this->config->credencial('evolution_instancia') ?: (\Illuminate\Support\Str::slug(\App\Support\Marca::nome(), '') ?: 'provyra');
    }

    private function verificar($r, string $acao)
    {
        if (!$r->successful()) {
            $msg = $r->json('response.message') ?? $r->json('message') ?? mb_substr($r->body(), 0, 300);
            throw new RuntimeException($acao . ': ' . (is_array($msg) ? json_encode($msg, JSON_UNESCAPED_UNICODE) : $msg));
        }

        return $r;
    }

    public function enviarTexto(string $numero, string $texto): ?string
    {
        $r = $this->verificar(
            $this->http()->post($this->url('/message/sendText/' . $this->instancia()), ['number' => $numero, 'text' => $texto]),
            'Falha ao enviar'
        );

        return $r->json('key.id');
    }

    /** Manda um arquivo (ex.: PDF da nota) com legenda. Retorna o id da mensagem. */
    public function enviarDocumento(string $numero, string $conteudo, string $nomeArquivo, string $legenda, string $mime = 'application/pdf'): ?string
    {
        $r = $this->verificar(
            $this->http()->timeout(60)->post($this->url('/message/sendMedia/' . $this->instancia()), [
                'number' => $numero,
                'mediatype' => 'document',
                'mimetype' => $mime,
                'media' => base64_encode($conteudo),
                'fileName' => $nomeArquivo,
                'caption' => $legenda,
            ]),
            'Falha ao enviar o arquivo'
        );

        return $r->json('key.id');
    }

    /** Manda uma imagem PNG (base64, sem o "data:") com legenda. Retorna o id da mensagem. */
    public function enviarImagem(string $numero, string $base64, string $legenda): ?string
    {
        $r = $this->verificar(
            $this->http()->timeout(60)->post($this->url('/message/sendMedia/' . $this->instancia()), [
                'number' => $numero,
                'mediatype' => 'image',
                'mimetype' => 'image/png',
                'media' => $base64,
                'fileName' => 'pix.png',
                'caption' => $legenda,
            ]),
            'Falha ao enviar a imagem'
        );

        return $r->json('key.id');
    }

    public function enviarAviso(string $numero, string $tipo, string $texto, array $parametros): ?string
    {
        return $this->enviarTexto($numero, $texto);
    }

    public function baixarMidia(\App\Models\WhatsappMensagem $m): array
    {
        if (!$m->wa_id) {
            throw new RuntimeException('Mensagem sem identificador no WhatsApp.');
        }

        // Áudio vem em OGG/Opus; convertido para MP4 toca também no iPhone.
        $audio = in_array($m->tipo, ['audio', 'ptt'], true);
        $r = $this->verificar($this->http()->timeout(60)->post($this->url('/chat/getBase64FromMediaMessage/' . $this->instancia()), [
            'message' => ['key' => ['id' => $m->wa_id]],
            'convertToMp4' => $audio,
        ]), 'Falha ao baixar a mídia');

        $conteudo = base64_decode((string) $r->json('base64'), true);
        if (!$conteudo) {
            throw new RuntimeException('O servidor Evolution não devolveu o arquivo (pode ter sido apagado de lá).');
        }

        $mime = (string) ($r->json('mimetype') ?: 'application/octet-stream');
        $nome = $r->json('fileName');
        if ($nome && $mime === 'audio/mp4') {
            $nome = preg_replace('/\.(oga|ogg|opus)$/i', '.m4a', $nome);
        }

        return ['conteudo' => $conteudo, 'mime' => $mime, 'nome' => $nome];
    }

    public function status(): array
    {
        $r = $this->http()->get($this->url('/instance/connectionState/' . $this->instancia()));

        if ($r->status() === 404) {
            return ['conectado' => false, 'texto' => 'Instância ainda não criada. Clique em "Gerar QR code".'];
        }
        if (!$r->successful()) {
            return ['conectado' => false, 'texto' => 'Servidor Evolution respondeu ' . $r->status()];
        }

        $estado = $r->json('instance.state') ?? $r->json('state');

        return [
            'conectado' => $estado === 'open',
            'texto' => ['open' => 'Conectado', 'connecting' => 'Aguardando leitura do QR code', 'close' => 'Desconectado'][$estado] ?? (string) $estado,
        ];
    }

    /** Cria a instância (se preciso), aponta o webhook para o sistema e devolve o QR code em imagem base64. */
    public function conectar(string $webhookUrl): array
    {
        $criar = $this->http()->post($this->url('/instance/create'), [
            'instanceName' => $this->instancia(),
            'integration' => 'WHATSAPP-BAILEYS',
            'qrcode' => true,
        ]);
        // 403/409 = já existe: segue para o connect.

        $this->http()->post($this->url('/webhook/set/' . $this->instancia()), [
            'webhook' => [
                'enabled' => true,
                'url' => $webhookUrl,
                'byEvents' => false,
                'base64' => false,
                'events' => ['MESSAGES_UPSERT', 'MESSAGES_UPDATE', 'CONNECTION_UPDATE'],
            ],
        ]);

        $r = $this->verificar($this->http()->get($this->url('/instance/connect/' . $this->instancia())), 'Falha ao gerar QR code');

        return [
            'qrcode' => $r->json('base64') ?? $criar->json('qrcode.base64'),
            'codigo' => $r->json('pairingCode'),
        ];
    }

    public function desconectar(): void
    {
        $this->verificar($this->http()->delete($this->url('/instance/logout/' . $this->instancia())), 'Falha ao desconectar');
    }
}
