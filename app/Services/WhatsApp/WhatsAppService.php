<?php

namespace App\Services\WhatsApp;

use App\Models\AsaasCarne;
use App\Models\BancoBoleto;
use App\Models\Cliente;
use App\Models\WhatsappConfiguracao;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class WhatsAppService
{
    public const LIGA = [
        'cobranca' => 'enviar_cobranca',
        'lembrete' => 'enviar_lembrete',
        'vencido' => 'enviar_vencido',
        'bloqueio' => 'avisar_bloqueio',
        'desbloqueio' => 'avisar_desbloqueio',
    ];

    public function config(): WhatsappConfiguracao
    {
        // Sem cache: mudanças na tela valem na hora, inclusive em comandos longos.
        return WhatsappConfiguracao::atual();
    }

    public function driver(): Driver
    {
        $config = $this->config();

        return match ($config->provedor) {
            'oficial' => new OficialDriver($config),
            'qrcode' => new QrCodeDriver($config),
            default => throw new RuntimeException('WhatsApp desligado. Configure em Administração → WhatsApp.'),
        };
    }

    // ---------------------------------------------------------------- telefones

    public static function digitos(?string $tel): string
    {
        return preg_replace('/\D/', '', (string) $tel);
    }

    /** Número no formato internacional (55 + DDD + número). */
    public static function numero(?string $tel): ?string
    {
        $d = ltrim(self::digitos($tel), '0');

        if (in_array(strlen($d), [10, 11], true)) {
            return '55' . $d;
        }
        if (str_starts_with($d, '55') && in_array(strlen($d), [12, 13], true)) {
            return $d;
        }

        return null;
    }

    /** DDD + 8 últimos dígitos: o mesmo celular com ou sem o 9 extra vira a mesma conversa. */
    public static function chave(?string $tel): ?string
    {
        $n = self::numero($tel);

        return $n ? substr($n, 2, 2) . substr($n, -8) : null;
    }

    public function clientePorTelefone(string $tel): ?Cliente
    {
        $chave = self::chave($tel);

        return $chave
            ? Cliente::whereNotNull('telefone')->get(['id', 'nome', 'telefone'])->first(fn ($c) => self::chave($c->telefone) === $chave)
            : null;
    }

    public function conversa(string $telefone, ?string $nome = null, ?Cliente $cliente = null): WhatsappConversa
    {
        $numero = self::numero($telefone);

        if (!$numero) {
            throw new RuntimeException('Telefone inválido para WhatsApp: ' . $telefone);
        }

        $conversa = WhatsappConversa::firstOrCreate(['chave' => self::chave($numero)], ['telefone' => $numero, 'nome' => $nome]);

        $cliente ??= $conversa->cliente_id ? null : $this->clientePorTelefone($numero);
        if ($cliente && !$conversa->cliente_id) {
            $conversa->cliente_id = $cliente->id;
        }
        if ($nome && !$conversa->nome) {
            $conversa->nome = $nome;
        }
        $conversa->save();

        return $conversa;
    }

    public function conversaDoCliente(Cliente $cliente): WhatsappConversa
    {
        if (!self::numero($cliente->telefone)) {
            throw new RuntimeException('O cliente ' . $cliente->nome . ' não tem celular válido cadastrado.');
        }

        return $this->conversa($cliente->telefone, $cliente->nome, $cliente);
    }

    // ---------------------------------------------------------------- envio

    public function enviar(WhatsappConversa $conversa, string $texto, string $origem = 'chat', ?string $usuario = null, ?callable $envio = null): WhatsappMensagem
    {
        $msg = WhatsappMensagem::create([
            'conversa_id' => $conversa->id,
            'direcao' => 'saida',
            'texto' => $texto,
            'status' => 'enviando',
            'origem' => $origem,
            'enviado_por' => $usuario,
        ]);

        try {
            $id = $envio ? $envio($this->driver(), $conversa->telefone) : $this->driver()->enviarTexto($conversa->telefone, $texto);
            $msg->fill(['wa_id' => $id, 'status' => 'enviada'])->save();
        } catch (Throwable $e) {
            $msg->fill(['status' => 'erro', 'erro' => mb_substr($e->getMessage(), 0, 1000)])->save();
        }

        $conversa->update(['ultima_mensagem_em' => now()]);

        return $msg;
    }

    /**
     * Aviso automático. Nunca lança erro (não pode atrapalhar bloqueio/cobrança).
     * $ref evita mandar o mesmo aviso duas vezes (ex.: "a15" = carnê Asaas 15).
     */
    public function avisar(Cliente $cliente, string $tipo, array $dados = [], ?string $ref = null): ?WhatsappMensagem
    {
        try {
            $config = $this->config();

            if (!$config->ligado() || !($config->{self::LIGA[$tipo]} ?? false) || !self::numero($cliente->telefone)) {
                return null;
            }

            $origem = $ref ? mb_substr($tipo . ':' . $ref, 0, 30) : $tipo;
            $conversa = $this->conversaDoCliente($cliente);

            if ($ref && WhatsappMensagem::where('conversa_id', $conversa->id)->where('origem', $origem)->where('status', '!=', 'erro')->exists()) {
                return null;
            }

            $valores = [
                '{nome}' => trim(explode(' ', (string) $cliente->nome)[0]),
                '{valor}' => isset($dados['valor']) ? 'R$ ' . number_format((float) $dados['valor'], 2, ',', '.') : '',
                '{vencimento}' => isset($dados['vencimento']) ? Carbon::parse($dados['vencimento'])->format('d/m/Y') : '',
                '{link}' => $dados['link'] ?? route('segunda_via.index'),
                '{desbloqueio}' => route('desbloqueio.publico'),
            ];
            $texto = strtr($config->texto($tipo), $valores);

            // Com Pix: o QR Code vai como imagem e o texto como legenda. O código não vai no texto: o WhatsApp vira
            // metade dele em link e a pessoa copia só um pedaço. O botão de copiar fica na página do link.
            $pix = $dados['pix'] ?? null;
            if ($pix) {
                $texto .= "\n\n📷 Pague pelo QR Code acima ou toque no link para *copiar o código Pix* ou o código de barras.";
            }

            // Ordem dos parâmetros do modelo aprovado na Meta: {{1}} nome, {{2}} valor, {{3}} vencimento, {{4}} link
            $parametros = [$valores['{nome}'], $valores['{valor}'] ?: '-', $valores['{vencimento}'] ?: '-', $valores['{link}']];

            return $this->enviar($conversa, $texto, $origem, 'Automático',
                fn (Driver $d, string $numero) => $pix && $d instanceof QrCodeDriver
                    ? $d->enviarImagem($numero, substr(strstr(\App\Services\Bancos\CarnePdf::qrPng($pix, 8, 4), ','), 1), $texto)
                    : $d->enviarAviso($numero, $tipo, $texto, $parametros));
        } catch (Throwable $e) {
            Log::warning('WhatsApp aviso ' . $tipo . ' cliente #' . $cliente->id . ': ' . $e->getMessage());

            return null;
        }
    }

    public function avisarCobranca(AsaasCarne|BancoBoleto $c, string $tipo = 'cobranca'): ?WhatsappMensagem
    {
        $cliente = $c->cliente;

        if (!$cliente) {
            return null;
        }

        $ref = ($c instanceof AsaasCarne ? 'a' : 'b') . $c->id;
        $link = \App\Support\FaturaLink::url($c); // página da fatura no próprio site, com QR Code e botões de copiar

        // Só no WhatsApp por QR code: a API oficial recusa texto/imagem livre fora das 24h
        $pix = null;
        if ($this->config()->provedor === 'qrcode' && ($this->config()->{self::LIGA[$tipo]} ?? false)) {
            $pix = $c instanceof AsaasCarne ? \App\Services\Bancos\Asaas::codigos([$c])[$c->id]['pix'] : ($c->pix_copia_cola ?: null);
        }

        return $this->avisar($cliente, $tipo, ['valor' => $c->valor, 'vencimento' => $c->vencimento, 'link' => $link, 'pix' => $pix], $ref);
    }

    // ---------------------------------------------------------------- recebimento

    public function receber(string $telefone, ?string $nome, ?string $texto, ?string $waId, string $tipo = 'texto', ?array $midia = null): ?WhatsappMensagem
    {
        if ($waId && WhatsappMensagem::where('wa_id', $waId)->exists()) {
            return null; // reentrega do webhook
        }

        $conversa = $this->conversa($telefone, $nome);

        $msg = WhatsappMensagem::create([
            'conversa_id' => $conversa->id,
            'direcao' => 'entrada',
            'tipo' => $tipo,
            'texto' => $texto ?? '[' . $tipo . ']',
            'midia' => $midia ? array_filter($midia) : null,
            'wa_id' => $waId,
            'status' => 'recebida',
        ]);

        $conversa->forceFill([
            'ultima_mensagem_em' => now(),
            'ultima_recebida_em' => now(),
            'nao_lidas' => $conversa->nao_lidas + 1,
        ])->save();

        return $msg;
    }

    public function atualizarStatus(?string $waId, ?string $status): void
    {
        $mapa = ['sent' => 'enviada', 'delivered' => 'entregue', 'read' => 'lida', 'failed' => 'erro',
            'SERVER_ACK' => 'enviada', 'DELIVERY_ACK' => 'entregue', 'READ' => 'lida', 'PLAYED' => 'lida'];

        if ($waId && isset($mapa[$status])) {
            WhatsappMensagem::where('wa_id', $waId)->where('direcao', 'saida')->update(['status' => $mapa[$status]]);
        }
    }

    /** Webhook da API oficial (Meta). */
    public function processarOficial(array $payload): void
    {
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $v = $change['value'] ?? [];
                $nomes = collect($v['contacts'] ?? [])->mapWithKeys(fn ($c) => [$c['wa_id'] ?? '' => $c['profile']['name'] ?? null]);

                foreach ($v['messages'] ?? [] as $m) {
                    $tipo = $m['type'] ?? 'texto';
                    $texto = $m['text']['body'] ?? $m['button']['text'] ?? $m['interactive']['button_reply']['title']
                        ?? ($m[$tipo]['caption'] ?? null);
                    $midia = isset($m[$tipo]['id']) ? ['id' => $m[$tipo]['id'], 'mime' => $m[$tipo]['mime_type'] ?? null, 'nome' => $m[$tipo]['filename'] ?? null] : null;
                    $this->receber((string) ($m['from'] ?? ''), $nomes[$m['from'] ?? ''] ?? null, $texto, $m['id'] ?? null, $tipo === 'text' ? 'texto' : $tipo, $midia);
                }

                foreach ($v['statuses'] ?? [] as $s) {
                    $this->atualizarStatus($s['id'] ?? null, $s['status'] ?? null);
                }
            }
        }
    }

    /** Webhook do Evolution API (QR code). */
    public function processarEvolution(array $payload): void
    {
        $evento = strtolower(str_replace('_', '.', (string) ($payload['event'] ?? '')));
        $data = $payload['data'] ?? [];

        if ($evento === 'messages.upsert') {
            $itens = isset($data['key']) ? [$data] : ($data['messages'] ?? []);

            foreach ($itens as $m) {
                $jid = (string) ($m['key']['remoteJid'] ?? '');

                // Ignora grupos, status e mensagens que nós mesmos mandamos.
                if (!str_ends_with($jid, '@s.whatsapp.net') || !empty($m['key']['fromMe'])) {
                    continue;
                }

                $msg = $m['message'] ?? [];
                $texto = $msg['conversation'] ?? $msg['extendedTextMessage']['text'] ?? $msg['imageMessage']['caption']
                    ?? $msg['videoMessage']['caption'] ?? null;
                $tipo = $texto !== null && (isset($msg['conversation']) || isset($msg['extendedTextMessage'])) ? 'texto'
                    : str_replace('Message', '', (string) ($m['messageType'] ?? 'midia'));

                $info = $msg[$m['messageType'] ?? ''] ?? null;
                $midia = is_array($info) && isset($info['mimetype']) ? ['mime' => $info['mimetype'], 'nome' => $info['fileName'] ?? null] : null;
                $this->receber(strstr($jid, '@', true), $m['pushName'] ?? null, $texto, $m['key']['id'] ?? null, $tipo, $midia);
            }
        } elseif ($evento === 'messages.update') {
            foreach (isset($data['status']) ? [$data] : (array) $data as $u) {
                $this->atualizarStatus($u['keyId'] ?? $u['key']['id'] ?? null, $u['status'] ?? null);
            }
        }
    }
}
