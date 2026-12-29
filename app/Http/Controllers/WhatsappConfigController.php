<?php

namespace App\Http\Controllers;

use App\Models\WhatsappConfiguracao;
use App\Services\WhatsApp\OficialDriver;
use App\Services\WhatsApp\QrCodeDriver;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/** Configuração do WhatsApp - somente Administrador. */
class WhatsappConfigController extends Controller
{
    /** Campos secretos: em branco no formulário = mantém o que está salvo. */
    private const SECRETOS = ['token', 'app_secret', 'evolution_apikey'];

    private const CAMPOS = ['phone_number_id', 'waba_id', 'token', 'app_secret', 'verify_token', 'idioma',
        'evolution_url', 'evolution_apikey', 'evolution_instancia',
        'modelo_cobranca', 'modelo_lembrete', 'modelo_vencido', 'modelo_bloqueio', 'modelo_desbloqueio'];

    public function index()
    {
        $config = WhatsappConfiguracao::atual();

        $webhookOficial = route('whatsapp.webhook.oficial');
        $webhookQr = route('whatsapp.webhook.qrcode', $config->webhook_token);

        return view('whatsapp.config', compact('config', 'webhookOficial', 'webhookQr'));
    }

    public function salvar(Request $request)
    {
        $request->validate([
            'provedor' => 'required|in:' . implode(',', array_keys(WhatsappConfiguracao::PROVEDORES)),
            'phone_number_id' => 'nullable|digits_between:5,30',
            'waba_id' => 'nullable|digits_between:5,30',
            'verify_token' => 'nullable|string|max:100',
            'idioma' => 'nullable|string|max:10',
            'evolution_url' => 'nullable|url|max:255',
            'evolution_instancia' => 'nullable|alpha_dash|max:50',
            'lembrete_dias' => 'required|integer|min:1|max:15',
            'textos.*' => 'nullable|string|max:1000',
            'modelo_*' => 'nullable|string|max:100',
        ]);

        $config = WhatsappConfiguracao::atual();
        $cred = $config->credenciais ?? [];

        foreach (self::CAMPOS as $campo) {
            $valor = trim((string) $request->input($campo, ''));

            if (in_array($campo, self::SECRETOS, true) && $valor === '') {
                continue;
            }
            $cred[$campo] = $valor;
        }

        if (empty($cred['verify_token'])) {
            $cred['verify_token'] = Str::random(32);
        }

        $textos = [];
        foreach (WhatsappConfiguracao::TIPOS as $t) {
            $textos[$t] = trim((string) $request->input("textos.$t")) ?: WhatsappConfiguracao::TEXTOS_PADRAO[$t];
        }

        $config->fill([
            'provedor' => $request->provedor,
            'credenciais' => $cred,
            'textos' => $textos,
            'lembrete_dias' => (int) $request->lembrete_dias,
            'enviar_cobranca' => $request->boolean('enviar_cobranca'),
            'enviar_lembrete' => $request->boolean('enviar_lembrete'),
            'enviar_vencido' => $request->boolean('enviar_vencido'),
            'avisar_bloqueio' => $request->boolean('avisar_bloqueio'),
            'avisar_desbloqueio' => $request->boolean('avisar_desbloqueio'),
        ])->save();

        return back()->with('success', 'Configuração do WhatsApp salva.');
    }

    public function status(WhatsAppService $wa)
    {
        try {
            return response()->json($wa->driver()->status());
        } catch (Throwable $e) {
            return response()->json(['conectado' => false, 'texto' => $e->getMessage()]);
        }
    }

    public function qrcode()
    {
        $config = WhatsappConfiguracao::atual();

        try {
            $r = (new QrCodeDriver($config))->conectar(route('whatsapp.webhook.qrcode', $config->webhook_token));

            return response()->json(['ok' => true] + $r);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'erro' => $e->getMessage()], 422);
        }
    }

    public function desconectar()
    {
        try {
            (new QrCodeDriver(WhatsappConfiguracao::atual()))->desconectar();

            return back()->with('success', 'WhatsApp desconectado.');
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function testar(Request $request, WhatsAppService $wa)
    {
        $request->validate(['telefone' => 'required|string|max:20']);

        try {
            $conversa = $wa->conversa($request->telefone);
            $msg = $wa->enviar($conversa, 'Teste de WhatsApp do sistema ' . config('app.name') . ' - ' . now('America/Sao_Paulo')->format('d/m/Y H:i'), 'teste', auth()->user()->name ?? null);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return $msg->status === 'erro'
            ? back()->with('error', 'Não enviou: ' . $msg->erro)
            : back()->with('success', 'Mensagem de teste enviada.');
    }

    public function novoToken()
    {
        $config = WhatsappConfiguracao::atual();
        $config->webhook_token = Str::random(48);
        $config->save();

        return back()->with('success', 'Novo endereço de webhook gerado. Clique em "Gerar QR code" para atualizar no servidor Evolution.');
    }
}
