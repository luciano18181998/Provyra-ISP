<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\WhatsappConfiguracao;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Http\Request;
use Throwable;

/** Bate-papo do WhatsApp no navegador. */
class WhatsappChatController extends Controller
{
    public function index(Request $request)
    {
        $config = WhatsappConfiguracao::atual();
        $conversaId = (int) $request->query('c', 0);

        return view('whatsapp.chat', compact('config', 'conversaId'));
    }

    /** Lista de conversas (atualizada pelo navegador a cada poucos segundos). */
    public function conversas(Request $request)
    {
        $busca = trim((string) $request->query('busca', ''));

        $q = WhatsappConversa::with('cliente:id,nome')->orderByDesc('ultima_mensagem_em')->orderByDesc('id');

        if ($busca !== '') {
            $like = '%' . addcslashes(mb_substr($busca, 0, 60), '%_\\') . '%';
            $dig = preg_replace('/\D/', '', $busca);
            $q->where(function ($w) use ($like, $dig) {
                $w->where('nome', 'like', $like)->orWhereHas('cliente', fn ($c) => $c->where('nome', 'like', $like));
                if (strlen($dig) >= 3) {
                    $w->orWhere('telefone', 'like', '%' . $dig . '%');
                }
            });
        }

        return response()->json($q->limit(100)->get()->map(fn (WhatsappConversa $c) => [
            'id' => $c->id,
            'titulo' => $c->titulo(),
            'telefone' => $c->telefone,
            'cliente_id' => $c->cliente_id,
            'nao_lidas' => $c->nao_lidas,
            'quando' => optional($c->ultima_mensagem_em)->timezone('America/Sao_Paulo')?->format('d/m H:i'),
            'ultima' => mb_substr((string) optional($c->mensagens()->latest('id')->first())->texto, 0, 60),
        ]));
    }

    public function mensagens(Request $request, $id)
    {
        $conversa = WhatsappConversa::with('cliente:id,nome,bloqueado')->findOrFail($id);
        $depois = (int) $request->query('depois', 0);

        $msgs = WhatsappMensagem::where('conversa_id', $conversa->id)
            ->when($depois, fn ($q) => $q->where('id', '>', $depois))
            ->orderByDesc('id')->limit($depois ? 200 : 80)->get()->reverse()->values();

        if ($conversa->nao_lidas) {
            $conversa->update(['nao_lidas' => 0]);
        }

        $config = WhatsappConfiguracao::atual();

        return response()->json([
            'conversa' => [
                'id' => $conversa->id,
                'titulo' => $conversa->titulo(),
                'telefone' => $conversa->telefone,
                'cliente_id' => $conversa->cliente_id,
                'cliente_url' => $conversa->cliente_id ? route('clientes.edit', $conversa->cliente_id) : null,
                'bloqueado' => (bool) optional($conversa->cliente)->bloqueado,
                'janela_fechada' => $config->provedor === 'oficial' && !$conversa->janelaAberta(),
            ],
            // Atualiza também o status (entregue/lida) das mensagens recentes.
            'status' => WhatsappMensagem::where('conversa_id', $conversa->id)->where('direcao', 'saida')
                ->orderByDesc('id')->limit(30)->pluck('status', 'id'),
            'mensagens' => $msgs->map(fn (WhatsappMensagem $m) => [
                'id' => $m->id,
                'direcao' => $m->direcao,
                'texto' => $m->temMidia() && $m->texto === '[' . $m->tipo . ']' ? '' : $m->texto,
                'tipo' => $m->tipo,
                'midia' => $m->temMidia() ? route('whatsapp.midia', $m->id) : null,
                'status' => $m->status,
                'erro' => $m->erro,
                'origem' => $m->origem ? explode(':', $m->origem)[0] : null,
                'por' => $m->enviado_por,
                'quando' => $m->created_at->timezone('America/Sao_Paulo')->format('d/m H:i'),
            ]),
        ]);
    }

    /**
     * Arquivo de uma mensagem (áudio, foto, vídeo, documento). Na primeira vez baixa do WhatsApp
     * e guarda uma cópia em storage/app/whatsapp-midia; depois serve a cópia.
     */
    public function midia(WhatsAppService $wa, $id)
    {
        $m = WhatsappMensagem::findOrFail($id);
        abort_unless($m->temMidia(), 404);

        $info = $m->midia ?? [];
        $disco = \Illuminate\Support\Facades\Storage::disk('local');

        if (empty($info['arquivo']) || !$disco->exists($info['arquivo'])) {
            try {
                $arq = $wa->driver()->baixarMidia($m);
            } catch (Throwable $e) {
                return response('Não consegui baixar o arquivo: ' . $e->getMessage(), 502)->header('Content-Type', 'text/plain; charset=utf-8');
            }
            $info['arquivo'] = 'whatsapp-midia/' . $m->conversa_id . '/' . $m->id;
            $info['mime'] = $arq['mime'];
            $info['nome'] = $info['nome'] ?? $arq['nome'];
            $disco->put($info['arquivo'], $arq['conteudo']);
            $m->forceFill(['midia' => $info])->saveQuietly();
        }

        $mime = $info['mime'] ?? 'application/octet-stream';
        $nome = $info['nome'] ?: ('whatsapp-' . $m->id);

        // Range liberado para o player de áudio/vídeo poder avançar e voltar.
        return response()->file($disco->path($info['arquivo']), [
            'Content-Type' => $mime,
            'Content-Disposition' => (str_starts_with($mime, 'audio/') || str_starts_with($mime, 'image/') || str_starts_with($mime, 'video/') ? 'inline' : 'attachment')
                . '; filename="' . addcslashes($nome, '"\\') . '"',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function enviar(Request $request, WhatsAppService $wa, $id)
    {
        $request->validate(['texto' => 'required|string|max:4000']);
        $conversa = WhatsappConversa::findOrFail($id);

        $msg = $wa->enviar($conversa, $request->texto, 'chat', auth()->user()->name ?? null);

        return response()->json(['ok' => $msg->status !== 'erro', 'erro' => $msg->erro, 'id' => $msg->id]);
    }

    /** Botão "WhatsApp" do cadastro do cliente: abre (ou cria) a conversa. */
    public function abrirCliente(WhatsAppService $wa, $id)
    {
        $cliente = Cliente::findOrFail($id);

        try {
            $conversa = $wa->conversaDoCliente($cliente);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('whatsapp.chat', ['c' => $conversa->id]);
    }

    /** Nova conversa digitando um número. */
    public function nova(Request $request, WhatsAppService $wa)
    {
        $request->validate(['telefone' => 'required|string|max:20']);

        try {
            $conversa = $wa->conversa($request->telefone);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('whatsapp.chat', ['c' => $conversa->id]);
    }
}
