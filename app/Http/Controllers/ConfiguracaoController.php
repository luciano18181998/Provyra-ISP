<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Configuracao;
use App\Models\Mikrotik;
use App\Services\Telegram;
use App\Support\Ajustes;

class ConfiguracaoController extends Controller
{
    public function index()
    {
        $config = Configuracao::first();

        if (!$config) {
            $config = Configuracao::create([
                'nome_empresa' => '',
                'whatsapp' => '',
                'telefone' => '',
                'email' => '',
                'instagram' => '',
                'mostrar_whatsapp' => 1,
                'mostrar_telefone' => 1,
                'mostrar_email' => 1,
                'mostrar_instagram' => 1
            ]);
        }

        $mikrotiks = Mikrotik::all();

        $avisos = [
            'email_contato'    => Ajustes::get('site', 'email_contato') ?? '',
            'chat_id'          => Telegram::chatId() ?? '',
            'tem_token'        => (bool) Telegram::token(),
            'origem_token'     => Telegram::origem(),
            'bloquear_dinheiro' => \App\Services\MensalidadeDinheiroService::bloquear(),
            'ts_site'      => \App\Services\Turnstile::chaveSite() ?? '',
            'ts_tem_chaves' => \App\Services\Turnstile::temChaves(),
            'ts_ativo'     => \App\Services\Turnstile::ativo(),
            'ts_paginas'   => collect(\App\Services\Turnstile::PAGINAS)
                ->map(fn ($nome, $k) => ['nome' => $nome, 'ligada' => Ajustes::get('turnstile', 'pg_' . $k) !== '0'])->all(),
        ];

        $carneAuto = \App\Services\CarneAutoService::config();
        $carneLista = app(\App\Services\CarneAutoService::class)->lista();
        $avisosEmails = Ajustes::get('avisos', 'emails') ?? \App\Services\CarneAvisoService::config()['emails'];

        return view('configuracao.index', compact(
            'carneAuto',
            'carneLista',
            'avisosEmails',
            'config',
            'mikrotiks',
            'avisos'
        ));
    }

    public function salvar(Request $request)
    {
        $request->validate([
            'email_contato'  => ['nullable', 'string', 'max:300', function ($attr, $valor, $falha) {
                foreach (array_filter(array_map('trim', explode(',', (string) $valor))) as $e) {
                    if (!filter_var($e, FILTER_VALIDATE_EMAIL)) {
                        $falha("E-mail inválido: {$e}");
                    }
                }
            }],
            'telegram_chat_id' => ['nullable', 'string', 'max:40', 'regex:/^(-?\d{3,20}|@[A-Za-z0-9_]{4,40})$/'],
            'telegram_token'   => ['nullable', 'string', 'max:100', 'regex:/^\d{5,15}:[A-Za-z0-9_-]{30,60}$/'],
            'turnstile_site'   => ['nullable', 'string', 'max:100', 'regex:/^0x[A-Za-z0-9_-]{10,90}$/'],
            'turnstile_secret' => ['nullable', 'string', 'max:120', 'regex:/^0x[A-Za-z0-9_-]{10,110}$/'],
        ], [
            'turnstile_site.regex'   => 'Chave do site (Turnstile) inválida: começa com 0x (ex.: 0x4AAAA...).',
            'turnstile_secret.regex' => 'Chave secreta (Turnstile) inválida: começa com 0x (ex.: 0x4AAAA...).',
            'telegram_chat_id.regex' => 'ID do grupo inválido: use o número (ex.: -1001234567890) ou @nome_do_canal.',
            'telegram_token.regex'   => 'Token do bot inválido: deve ser parecido com 123456789:AAH... (copie do @BotFather).',
        ]);

        $usuario = optional($request->user())->id;
        $emails = implode(', ', array_filter(array_map('trim', explode(',', (string) $request->email_contato))));
        Ajustes::salvar('site', [
            'email_contato' => $emails ?: null,
        ], $usuario);

        $telegram = ['chat_id' => trim((string) $request->telegram_chat_id) ?: null];
        if ($request->filled('telegram_token')) {
            $telegram['bot_token'] = trim($request->telegram_token);
        } elseif ($request->has('telegram_remover_token')) {
            $telegram['bot_token'] = null;
        }
        Ajustes::salvar('telegram', $telegram, $usuario);
        Ajustes::salvar('cobranca', ['bloquear_dinheiro' => $request->has('bloquear_dinheiro') ? '1' : '0'], $usuario);

        // Turnstile: chave nova (ou apagada) desliga até passar no teste de novo
        $ts = [];
        if ($request->has('ts_paginas_form')) {
            foreach (array_keys(\App\Services\Turnstile::PAGINAS) as $pg) {
                $ts['pg_' . $pg] = $request->has('ts_pg_' . $pg) ? '1' : '0';
            }
        }
        $siteNovo = trim((string) $request->turnstile_site);
        if ($siteNovo !== (string) \App\Services\Turnstile::chaveSite()) {
            $ts['site_key'] = $siteNovo ?: null;
            $ts['ativo'] = '0';
        }
        if ($request->filled('turnstile_secret')) {
            $ts['secret_key'] = trim($request->turnstile_secret);
            $ts['ativo'] = '0';
        } elseif ($request->has('turnstile_apagar')) {
            $ts = ['site_key' => null, 'secret_key' => null, 'ativo' => '0'];
        }
        if ($ts) {
            Ajustes::salvar('turnstile', $ts, $usuario);
        }

        $config = Configuracao::first();

        if (!$config) {
            $config = new Configuracao();
        }

        $config->nome_empresa = $request->nome_empresa;
        $config->whatsapp = $request->whatsapp;
        $config->telefone = $request->telefone;
        $config->email = $request->email;
        $config->instagram = $request->instagram;

        $config->plano_bloqueio = $request->plano_bloqueio;
        $config->dias_bloqueio = $request->filled('dias_bloqueio') ? max(0, (int) $request->dias_bloqueio) : null;
        $config->mikrotik_id = $request->mikrotik_id;
        $config->interface_rb = $request->interface_rb;

        $config->bloqueio_automatico = $request->has('bloqueio_automatico');
        $config->dias_desbloqueio_confianca = max(1, (int) ($request->dias_desbloqueio_confianca ?: 5));
        $config->limite_desbloqueio_confianca = max(0, (int) $request->limite_desbloqueio_confianca);
        $config->desbloqueio_site = $request->has('desbloqueio_site');

        $config->mostrar_whatsapp = $request->has('mostrar_whatsapp');
        $config->mostrar_telefone = $request->has('mostrar_telefone');
        $config->mostrar_email = $request->has('mostrar_email');
        $config->mostrar_instagram = $request->has('mostrar_instagram');

        $config->save();

        return back()->with(
            'success',
            'Configurações salvas com sucesso.'
        );
    }

    /** Carnê automático: ligar, quantas parcelas, quantos dias antes e o valor. Aqui não cria nada. */
    public function salvarCarneAuto(Request $request)
    {
        $d = $request->validate([
            'parcelas' => 'required|integer|between:2,24',
            'dias' => 'required|integer|between:1,60',
            'valor' => 'required|in:ultimo,cadastro',
        ], [], ['parcelas' => 'quantidade de parcelas', 'dias' => 'dias antes']);
        $ativo = $request->has('ativo');
        Ajustes::salvar('carne_auto', ['ativo' => $ativo ? '1' : '0'] + $d, optional($request->user())->id);

        return redirect(route('configuracao.index') . '#carne-auto')->with('success', $ativo
            ? "Carnê automático LIGADO: {$d['parcelas']} parcelas, {$d['dias']} dia(s) antes de acabar. Roda todo dia às 07:50."
            : 'Carnê automático desligado. As opções ficaram salvas.');
    }

    /** Quais avisos a empresa recebe, e por onde. */
    public function salvarAvisos(Request $request)
    {
        $emails = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $request->input('emails'))))));
        foreach ($emails as $e) {
            if (!filter_var($e, FILTER_VALIDATE_EMAIL)) {
                return back()->withInput()->withErrors(["E-mail inválido: {$e}"]);
            }
        }
        \App\Support\Avisos::salvar((array) $request->input('canal', []), (array) $request->input('aviso', []), implode(', ', array_slice($emails, 0, 10)), optional($request->user())->id);

        return redirect(route('configuracao.index') . '#avisos')->with('success', 'Avisos salvos.');
    }

    /** O provedor emite nota fiscal? Desligar esconde as telas e para a fila. */
    public function salvarNota(Request $request)
    {
        $emite = $request->boolean('emite');
        Ajustes::salvar('nota', ['emite' => $emite ? '1' : '0'], optional($request->user())->id);
        $pausadas = $emite ? 0 : app(\App\Services\NFCom\NotaAutomaticaService::class)->pausarFila();

        return redirect(route('configuracao.index') . '#nota')->with('success', $emite
            ? 'Nota fiscal ligada. Só os pagamentos a partir de agora entram na fila.'
            : 'Nota fiscal desligada.' . ($pausadas ? " {$pausadas} pagamento(s) que esperavam nota foram pausados." : ''));
    }

    /** Logo e cor do painel. */
    public function salvarAparencia(Request $request)
    {
        $request->validate([
            'cor' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'cor_site' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
        ], [
            'logo.image' => 'A logo precisa ser uma imagem PNG, JPG ou WEBP.',
            'logo.mimes' => 'A logo precisa ser PNG, JPG ou WEBP.',
            'logo.max' => 'A logo pode ter no máximo 1 MB.',
            'cor.regex' => 'Cor inválida.',
        ]);

        if ($request->input('acao') === 'padrao') {
            // volta ao visual original: cores padrão e logo em nenhum lugar (o arquivo fica guardado)
            Ajustes::salvar('aparencia', ['cor' => null, 'cor_site' => null, 'logo_menu_painel' => '0', 'logo_menu_site' => '0', 'logo_destaque' => '0', 'logo_aba' => '0', 'nome_com_logo' => null], optional($request->user())->id);

            return back()->with('success', 'Aparência voltou ao padrão (cores originais, ícone e nome no menu). A logo continua guardada: é só ligar de novo onde quiser.');
        }

        $valores = ['cor' => strtolower($request->cor)];
        foreach (['menu_painel', 'menu_site', 'destaque', 'aba'] as $onde) {
            $valores['logo_' . $onde] = $request->has('logo_' . $onde) ? '1' : '0';
        }
        $valores['nome_com_logo'] = $request->has('nome_com_logo') ? '1' : '0';
        if ($request->filled('cor_site')) {
            $valores['cor_site'] = strtolower($request->cor_site);
        }
        $antiga = Ajustes::get('aparencia', 'logo');

        if ($request->hasFile('logo')) {
            $valores['logo'] = $request->file('logo')->store('marca', 'public');
        } elseif ($request->has('remover_logo')) {
            $valores['logo'] = null;
        }
        if (array_key_exists('logo', $valores) && $antiga) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($antiga);
        }

        Ajustes::salvar('aparencia', $valores, optional($request->user())->id);

        return back()->with('success', 'Aparência salva.');
    }

    /** O que cada cargo pode usar (o Administrador pode tudo). */
    public function salvarPermissoes(Request $request)
    {
        $valores = [];
        foreach (array_keys(\App\Support\Permissao::CARGOS) as $cargo) {
            $valores['whatsapp_' . $cargo] = $request->has('whatsapp_' . $cargo) ? '1' : '0';
        }
        Ajustes::salvar('permissoes', $valores, optional($request->user())->id);

        return back()->with('success', 'Acesso ao WhatsApp salvo.');
    }

    public function testarTelegram()
    {
        [$foi, $erro] = Telegram::enviar('✅ Teste do sistema: o bot do Telegram está funcionando.');

        return back()->with($foi ? 'success' : 'erro_telegram', $foi
            ? 'Mensagem de teste enviada para o grupo do Telegram.'
            : 'Telegram não enviou: ' . $erro);
    }

    /** Ativa o "não sou um robô" só se a caixinha funcionou com as chaves salvas. */
    public function ativarTurnstile(Request $request)
    {
        if (!\App\Services\Turnstile::confere($request->input('cf-turnstile-response'), $request->ip(), true)) {
            return redirect(route('configuracao.index') . '#seguranca')->with('erro_telegram', 'Turnstile NÃO ativado: a verificação não passou. Confira as duas chaves (do mesmo site na Cloudflare) e se o domínio ' . $request->getHost() . ' está cadastrado nele.');
        }
        Ajustes::salvar('turnstile', ['ativo' => '1'], optional($request->user())->id);

        return redirect(route('configuracao.index') . '#seguranca')->with('success', 'Pronto: o "não sou um robô" está ligado no login da equipe e no "Esqueci minha senha".');
    }

    public function desativarTurnstile(Request $request)
    {
        Ajustes::salvar('turnstile', ['ativo' => '0'], optional($request->user())->id);

        return redirect(route('configuracao.index') . '#seguranca')->with('success', '"Não sou um robô" desligado (as chaves continuam salvas).');
    }
}
