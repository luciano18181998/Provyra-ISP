<?php

namespace App\Http\Controllers;

use App\Models\WhatsappConfiguracao;
use App\Services\WhatsApp\OficialDriver;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Recebe as mensagens do WhatsApp (rotas públicas, protegidas por assinatura/segredo). */
class WhatsappWebhookController extends Controller
{
    /** Verificação do webhook pela Meta (GET). */
    public function verificarOficial(Request $request)
    {
        $config = WhatsappConfiguracao::atual();
        $esperado = (string) $config->credencial('verify_token');

        if ($request->query('hub_mode') === 'subscribe' && $esperado !== ''
            && hash_equals($esperado, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    public function oficial(Request $request, WhatsAppService $wa)
    {
        $config = WhatsappConfiguracao::atual();

        if ($config->provedor !== 'oficial') {
            return response('', 200);
        }

        $corpo = $request->getContent();

        if (!(new OficialDriver($config))->assinaturaValida($corpo, $request->header('X-Hub-Signature-256'))) {
            Log::warning('Webhook WhatsApp oficial com assinatura inválida de ' . $request->ip());

            return response('Forbidden', 403);
        }

        try {
            $wa->processarOficial(json_decode($corpo, true) ?: []);
        } catch (Throwable $e) {
            Log::error('Webhook WhatsApp oficial: ' . $e->getMessage());
        }

        return response('', 200);
    }

    public function qrcode(Request $request, WhatsAppService $wa, string $token)
    {
        $config = WhatsappConfiguracao::atual();

        if ($config->provedor !== 'qrcode' || !hash_equals((string) $config->webhook_token, $token)) {
            return response('Forbidden', 403);
        }

        try {
            $wa->processarEvolution($request->json()->all());
        } catch (Throwable $e) {
            Log::error('Webhook WhatsApp QR code: ' . $e->getMessage());
        }

        return response('', 200);
    }
}
