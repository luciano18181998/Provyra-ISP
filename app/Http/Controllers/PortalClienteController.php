<?php

namespace App\Http\Controllers;

use App\Models\AsaasCarne;
use App\Models\BancoBoleto;
use App\Models\Cliente;
use App\Models\Conexao;
use App\Models\Configuracao;
use App\Models\NotaFiscal;
use App\Models\Ont;
use App\Models\Pppoe;
use App\Services\Bancos\BancoFactory;
use App\Services\BloqueioService;
use App\Services\ConexaoService;
use App\Services\Tr069\OntService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * Área do Cliente (pública, sessão própria, separada do login da equipe).
 *
 * - Entra com e-mail ou usuário PPPoE + senha. Enquanto o cliente não cria
 *   a senha dele, a senha é o CPF/CNPJ (só números) e ele é obrigado a criar uma no 1º acesso,
 *   confirmando os 4 últimos números do telefone do cadastro (só o CPF não basta).
 * - Limite de erros: 5 por login a cada 15 min e 20 por IP. Mensagem de erro genérica.
 * - Sessão expira após 30 min sem uso. Nenhuma URL tem ID de boleto; nota/PDF conferem o dono.
 *   "Manter conectado neste aparelho" (app): cookie criptografado de 30 dias que deixa de valer
 *   se a senha mudar ou for zerada pela empresa, ou ao clicar em Sair.
 * - Trocar Wi-Fi só se o PPPoE do cliente estiver autorizado (cadastro do PPPoE).
 */
class PortalClienteController extends Controller
{
    private const SESSAO = 'portal_cliente';
    private const INATIVO_MIN = 30;
    private const PAGOS = ['RECEIVED', 'RECEIVED_IN_CASH', 'CONFIRMED'];
    private const COOKIE = 'portal_lembrar';
    private const LEMBRAR_DIAS = 30;

    // ------------------------------------------------------------- entrada

    public function login(Request $request)
    {
        if ($this->cliente($request)) {
            return redirect()->route('portal.inicio');
        }

        return view('portal.login', ['config' => $this->config()]);
    }

    public function entrar(Request $request)
    {
        $request->validate([
            'login' => 'required|string|max:120',
            'senha' => 'required|string|max:100',
        ]);

        if (!\App\Services\Turnstile::conferePagina('portal', $request)) {
            return back()->withInput($request->only('login'))->withErrors(['login' => \App\Services\Turnstile::MSG]);
        }

        $login = Str::lower(trim($request->login));
        $chaveLogin = 'portal:login:' . sha1($login);
        $chaveIp = 'portal:ip:' . $request->ip();

        if (RateLimiter::tooManyAttempts($chaveLogin, 5) || RateLimiter::tooManyAttempts($chaveIp, 20)) {
            $min = (int) ceil(max(RateLimiter::availableIn($chaveLogin), RateLimiter::availableIn($chaveIp)) / 60);

            return back()->withInput($request->only('login'))->withErrors(['login' => "Muitas tentativas. Aguarde {$min} minuto(s) e tente de novo."]);
        }

        $cliente = $this->buscar($login);
        $primeiroAcesso = $cliente && !$cliente->portal_senha;
        $ok = $cliente && $this->senhaConfere($cliente, (string) $request->senha);

        if (!$ok) {
            RateLimiter::hit($chaveLogin, 15 * 60);
            RateLimiter::hit($chaveIp, 15 * 60);
            Log::notice('Área do Cliente: login recusado', ['ip' => $request->ip()]);

            return back()->withInput($request->only('login'))
                ->withErrors(['login' => 'E-mail/usuário ou senha não conferem. No primeiro acesso a senha é o seu CPF (só os números).']);
        }

        RateLimiter::clear($chaveLogin);
        $request->session()->regenerate();
        $request->session()->put(self::SESSAO, [
            'cliente_id' => $cliente->id,
            'visto' => now()->timestamp,
            'trocar' => $primeiroAcesso,
            'tokens' => [],
            'lembrar' => $request->boolean('lembrar'),
        ]);
        $cliente->forceFill(['portal_ultimo_acesso' => now()])->saveQuietly();

        // No 1º acesso o cookie só é criado depois que ele cria a senha
        if ($request->boolean('lembrar') && !$primeiroAcesso) {
            $this->lembrar($cliente);
        }

        return $primeiroAcesso
            ? redirect()->route('portal.senha')->with('info', 'Primeiro acesso: crie a sua senha para continuar.')
            : redirect()->route('portal.inicio');
    }

    public function sair(Request $request)
    {
        $request->session()->forget(self::SESSAO);
        $request->session()->regenerate();
        Cookie::queue(Cookie::forget(self::COOKIE, '/area-do-cliente'));

        return redirect()->route('portal.login');
    }

    // ------------------------------------------------------- app (PWA)

    /** Manifesto do aplicativo instalável da Área do Cliente. */
    public function manifesto()
    {
        $nome = trim((string) $this->config()->nome_empresa) ?: 'Área do Cliente';

        return response()->json([
            'id' => '/area-do-cliente',
            'name' => $nome . ' - Área do Cliente',
            'short_name' => Str::limit($nome, 12, ''),
            'description' => 'Faturas, 2ª via, notas fiscais, Wi-Fi e consumo da sua internet.',
            'lang' => 'pt-BR',
            'start_url' => '/area-do-cliente',
            'scope' => '/area-do-cliente',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#f1f5f9',
            'theme_color' => '#1e3a8a',
            'icons' => [
                ['src' => '/app/icone-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/app/icone-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/app/icone-maskable-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
                ['src' => '/app/icone-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => 'Faturas e 2ª via', 'url' => '/area-do-cliente/inicio', 'icons' => [['src' => '/app/icone-192.png', 'sizes' => '192x192']]],
                ['name' => 'Minha internet', 'url' => '/area-do-cliente/internet', 'icons' => [['src' => '/app/icone-192.png', 'sizes' => '192x192']]],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Service worker do app. Não guarda páginas do cliente no aparelho (dados pessoais):
     * só mostra uma tela "sem conexão" quando não há internet.
     */
    public function serviceWorker()
    {
        $config = $this->config();
        $offline = view('portal.offline', ['config' => $config])->render();

        $js = "const VERSAO = 'cliente-v1';\n"
            . 'const OFFLINE = ' . json_encode($offline, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . ";\n"
            . <<<'JS'
self.addEventListener('install', function (e) {
    self.skipWaiting();
    e.waitUntil(caches.open(VERSAO).then(function (c) { return c.addAll(['/app/icone-192.png']); }));
});
self.addEventListener('activate', function (e) {
    e.waitUntil(caches.keys().then(function (ks) {
        return Promise.all(ks.filter(function (k) { return k !== VERSAO; }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); }));
});
self.addEventListener('fetch', function (e) {
    var url = new URL(e.request.url);
    if (url.origin === location.origin && url.pathname.indexOf('/app/') === 0) {
        e.respondWith(fetch(e.request).catch(function () { return caches.match(e.request); }));
        return;
    }
    if (e.request.mode !== 'navigate') { return; }
    e.respondWith(fetch(e.request).catch(function () {
        return new Response(OFFLINE, { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
    }));
});
JS;

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Service-Worker-Allowed' => '/area-do-cliente',
            'Cache-Control' => 'no-cache',
        ]);
    }

    // ----------------------------------------------- desbloqueio de confiança

    /** O cliente já logado libera a própria internet (mesmas regras da página /desbloquear). */
    public function desbloquear(Request $request, BloqueioService $service)
    {
        if (!$c = $this->cliente($request)) {
            return $this->expirou();
        }
        if ($r = $this->precisaTrocar($request)) {
            return $r;
        }

        $c = Cliente::with('pppoe.mikrotik')->find($c->id);
        $volta = redirect()->route('portal.inicio');

        if (!$service->config()->desbloqueio_site) {
            return $volta->with('erro', 'O desbloqueio pelo site está desativado. Fale com a gente pelo WhatsApp.');
        }
        if (!$c->bloqueado) {
            return $volta->with('info', $service->emConfianca($c)
                ? 'Sua internet já está liberada até ' . Carbon::parse($c->confianca_ate)->timezone('America/Sao_Paulo')->format('d/m/Y \à\s H:i') . '.'
                : 'Sua conexão não está bloqueada. Se estiver sem internet, desligue o roteador da tomada por 1 minuto e ligue de novo.');
        }
        if (!$service->podeUsarConfianca($c)) {
            return $volta->with('erro', 'Você já usou o desbloqueio de confiança. Para liberar, pague a fatura vencida abaixo: depois de pago, a liberação é automática.');
        }

        try {
            $service->desbloqueioConfianca($c, 'Cliente (Área do Cliente, IP ' . $request->ip() . ')');
        } catch (Throwable $e) {
            Log::error('Desbloqueio pela Área do Cliente falhou, cliente #' . $c->id . ': ' . $e->getMessage());

            return $volta->with('erro', 'Não conseguimos liberar agora. Tente de novo em alguns minutos ou fale com o suporte.');
        }

        return $volta->with('ok', 'Pronto! Sua internet foi liberada até '
            . Carbon::parse($c->fresh()->confianca_ate)->timezone('America/Sao_Paulo')->format('d/m/Y \à\s H:i')
            . '. Se não voltar em 2 minutos, desligue e ligue o roteador. Pague até essa data para não ser bloqueado de novo.');
    }

    // --------------------------------------------------------------- início

    public function inicio(Request $request)
    {
        if (!$c = $this->cliente($request)) {
            return $this->expirou();
        }
        if ($r = $this->precisaTrocar($request)) {
            return $r;
        }

        [$abertas, $tokens] = $this->abertas($c);
        $request->session()->put(self::SESSAO . '.tokens', $tokens);

        $pagas = AsaasCarne::where('cliente_id', $c->id)->whereIn('status', self::PAGOS)->get(['vencimento', 'valor', 'valor_pago', 'data_pagamento', 'parcela', 'quantidade_parcelas'])
            ->concat(BancoBoleto::where('cliente_id', $c->id)->whereIn('status', self::PAGOS)->get(['vencimento', 'valor', 'valor_pago', 'data_pagamento', 'parcela', 'quantidade_parcelas']))
            ->sortByDesc(fn ($p) => Carbon::parse($p->vencimento)->format('Ymd'))->values();
        $pagas = \App\Support\Lista::paginar($pagas, 10, 'pagina_pagos')->fragment('pagamentos');

        $notas = NotaFiscal::where('cliente_id', $c->id)->where('status', 'autorizada')
            ->orderByDesc('emitida_em')->orderByDesc('id')
            ->paginate(10, ['id', 'numero', 'serie', 'competencia', 'valor', 'emitida_em'], 'pagina_notas')
            ->withQueryString()->fragment('notas');

        return view('portal.inicio', [
            'config' => $this->config(),
            'cliente' => $c,
            'pppoe' => Pppoe::where('cliente_id', $c->id)->first(),
            'abertas' => $abertas,
            'desbloqueio' => $this->situacaoDesbloqueio($c),
            'pagas' => $pagas,
            'notas' => $notas,
        ]);
    }

    public function boleto(Request $request, string $token)
    {
        $c = $this->cliente($request);
        $id = $request->session()->get(self::SESSAO . '.tokens.' . $token);
        if (!$c || !$id) {
            abort(404);
        }

        $boleto = BancoBoleto::where('id', $id)->where('cliente_id', $c->id)->firstOrFail();

        try {
            $pdf = BancoFactory::make($boleto->banco)->pdf($boleto);
        } catch (Throwable $e) {
            Log::error('Área do Cliente PDF: ' . $e->getMessage());
            $pdf = null;
        }

        if (!$pdf) {
            return redirect()->route('portal.inicio')->with('erro', 'PDF indisponível no momento. Use o código do boleto ou o Pix.');
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="boleto.pdf"']);
    }

    public function nota(Request $request, int $id)
    {
        if (!$c = $this->cliente($request)) {
            return $this->expirou();
        }

        $nota = NotaFiscal::where('id', $id)->where('cliente_id', $c->id)->where('status', 'autorizada')->firstOrFail();

        return redirect()->away(URL::temporarySignedRoute('nota.publica.pdf', now()->addMinutes(10), ['id' => $nota->id]));
    }

    // -------------------------------------------------------------- internet

    public function internet(Request $request, ConexaoService $conexoes)
    {
        if (!$c = $this->cliente($request)) {
            return $this->expirou();
        }
        if ($r = $this->precisaTrocar($request)) {
            return $r;
        }

        $pppoe = Pppoe::where('cliente_id', $c->id)->first();
        $login = $pppoe?->usuario;
        $tz = 'America/Sao_Paulo';

        $historico = Conexao::query()
            ->where(fn ($q) => $q->where('cliente_id', $c->id)->when($login, fn ($x) => $x->orWhere('login', $login)))
            ->orderByDesc('inicio')->limit(30)->get();
        $atual = $historico->first(fn ($x) => $x->fim === null);

        $dia = $request->query('dia');
        $dia = is_string($dia) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dia) ? $dia : now($tz)->toDateString();
        $porDia = $conexoes->consumo($login, $login ? null : $c->id, 'dia', null, 30);
        $porHora = $conexoes->consumo($login, $login ? null : $c->id, 'hora', $dia);

        // ONT do cliente: dados ao vivo do ACS
        $ont = Ont::where('cliente_id', $c->id)->when($login, fn ($q) => $q->orWhere('pppoe_usuario', $login))->first();
        $redes = [];
        $ontErro = null;
        if ($ont) {
            try {
                $redes = array_filter(OntService::redesWifi(app(OntService::class)->documento($ont)), fn ($r) => $r['ativa']);
            } catch (Throwable $e) {
                $ontErro = 'Não foi possível ler o aparelho agora.';
                Log::warning('Área do Cliente ONT: ' . $e->getMessage(), ['ont' => $ont->id]);
            }
        }

        return view('portal.internet', [
            'config' => $this->config(),
            'cliente' => $c,
            'pppoe' => $pppoe,
            'atual' => $atual,
            'historico' => $historico,
            'porDia' => $porDia,
            'porHora' => $porHora,
            'dia' => $dia,
            'ont' => $ont,
            'redes' => $redes,
            'ontErro' => $ontErro,
            'podeWifi' => (bool) ($pppoe?->portal_wifi),
        ]);
    }

    public function wifi(Request $request)
    {
        if (!$c = $this->cliente($request)) {
            return $this->expirou();
        }

        $request->validate([
            'base' => 'required|string|max:120',
            'ssid' => ['nullable', 'string', 'min:1', 'max:32', 'regex:/^[\x20-\x7E]+$/'],
            'senha' => ['nullable', 'string', 'min:8', 'max:63', 'regex:/^[\x20-\x7E]+$/'],
        ], [
            'senha.min' => 'A senha do Wi-Fi precisa ter pelo menos 8 caracteres.',
            'ssid.regex' => 'Use só letras sem acento, números e símbolos comuns no nome do Wi-Fi.',
            'senha.regex' => 'Use só letras sem acento, números e símbolos comuns na senha do Wi-Fi.',
        ]);

        $pppoe = Pppoe::where('cliente_id', $c->id)->first();
        if (!$pppoe || !$pppoe->portal_wifi) {
            return back()->with('erro', 'A troca do Wi-Fi pela Área do Cliente não está liberada. Fale com o suporte.');
        }

        $chave = 'portal:wifi:' . $c->id;
        if (RateLimiter::tooManyAttempts($chave, 5)) {
            return back()->with('erro', 'Você já fez várias alterações. Aguarde alguns minutos.');
        }
        RateLimiter::hit($chave, 30 * 60);

        $ont = Ont::where('cliente_id', $c->id)->orWhere('pppoe_usuario', $pppoe->usuario)->first();
        if (!$ont) {
            return back()->with('erro', 'Nenhum aparelho encontrado para a sua conexão.');
        }

        try {
            $msg = app(OntService::class)->wifi($ont, $request->base, $request->ssid, $request->senha, 'Cliente (Área do Cliente)');
        } catch (Throwable $e) {
            Log::warning('Área do Cliente Wi-Fi: ' . $e->getMessage(), ['cliente' => $c->id]);

            return back()->with('erro', 'Não foi possível alterar agora. Tente de novo mais tarde.');
        }

        return back()->with('ok', 'Pedido enviado ao aparelho. ' . $msg . ' Os aparelhos conectados vão precisar entrar de novo no Wi-Fi.');
    }

    // ----------------------------------------------------------------- senha

    public function senha(Request $request)
    {
        if (!$c = $this->cliente($request)) {
            return $this->expirou();
        }

        return view('portal.senha', [
            'config' => $this->config(),
            'cliente' => $c,
            'primeiro' => (bool) $request->session()->get(self::SESSAO . '.trocar'),
            'temTelefone' => $this->finalTelefone($c) !== null,
        ]);
    }

    public function salvarSenha(Request $request)
    {
        if (!$c = $this->cliente($request)) {
            return $this->expirou();
        }
        $primeiro = (bool) $request->session()->get(self::SESSAO . '.trocar');

        $request->validate([
            'atual' => $primeiro ? 'nullable' : 'required|string|max:100',
            'telefone' => $primeiro ? 'required|digits:4' : 'nullable',
            'nova' => 'required|string|min:8|max:100|confirmed',
        ], [
            'telefone.*' => 'Digite os 4 últimos números do telefone que está no seu cadastro.',
            'nova.min' => 'A senha nova precisa ter pelo menos 8 caracteres.',
            'nova.confirmed' => 'A confirmação não é igual à senha nova.',
        ]);

        if (!$primeiro && !$this->senhaConfere($c, (string) $request->atual)) {
            return back()->withErrors(['atual' => 'A senha atual não confere.']);
        }

        if ($primeiro) {
            $chave = 'portal:telefone:' . $c->id;
            $final = $this->finalTelefone($c);

            if ($final === null) {
                return back()->withErrors(['telefone' => 'Seu cadastro está sem telefone. Fale com a gente para atualizar e depois crie a senha.']);
            }
            if (RateLimiter::tooManyAttempts($chave, 5)) {
                return back()->withErrors(['telefone' => 'Muitas tentativas. Tente de novo mais tarde ou fale com a gente.']);
            }
            if (!hash_equals($final, (string) $request->telefone)) {
                RateLimiter::hit($chave, 24 * 3600);
                Log::notice('Área do Cliente: telefone não confere no 1º acesso', ['cliente' => $c->id, 'ip' => $request->ip()]);

                return back()->withErrors(['telefone' => 'Não confere com o telefone do seu cadastro. Se você trocou de número, fale com a gente.']);
            }
            RateLimiter::clear($chave);
        }

        $doc = preg_replace('/\D/', '', (string) $c->cpf);
        if ($doc !== '' && preg_replace('/\D/', '', $request->nova) === $doc) {
            return back()->withErrors(['nova' => 'A senha nova não pode ser o seu CPF.']);
        }

        $c->forceFill(['portal_senha' => Hash::make($request->nova), 'portal_senha_em' => now()])->saveQuietly();
        $request->session()->put(self::SESSAO . '.trocar', false);
        $request->session()->regenerate();

        // A senha mudou: o "manter conectado" antigo deixa de valer; renova só neste aparelho
        if ($request->session()->get(self::SESSAO . '.lembrar') || $request->cookie(self::COOKIE)) {
            $this->lembrar($c->fresh());
        }

        return redirect()->route('portal.inicio')->with('ok', 'Senha salva. Use ela nos próximos acessos.');
    }

    // ------------------------------------------------------------ apoio

    private function abertas(Cliente $c): array
    {
        $tokens = [];
        $lista = [];

        // Pix e código de barras na própria tela: das vencidas e das 2 próximas (as outras ficam com o link)
        $asaas = AsaasCarne::where('cliente_id', $c->id)->whereIn('status', ['PENDING', 'OVERDUE'])->orderBy('vencimento')->get();
        $codigos = \App\Services\Bancos\Asaas::codigos($asaas->take($asaas->filter(fn ($p) => Carbon::parse($p->vencimento)->lt(today()))->count() + 2)->take(8));

        foreach ($asaas as $p) {
            $v = Carbon::parse($p->vencimento);
            $lista[] = ['vencimento' => $v, 'valor' => $p->valor, 'parcela' => $p->parcela . '/' . $p->quantidade_parcelas,
                'vencida' => $v->lt(today()), 'link' => $p->asaas_payment_id ? \App\Support\FaturaLink::url($p) : null, 'linha' => $codigos[$p->id]['linha'] ?? null, 'pix' => $codigos[$p->id]['pix'] ?? null, 'pdf' => null];
        }

        foreach (BancoBoleto::where('cliente_id', $c->id)->where('status', 'PENDING')->whereNotNull('nosso_numero')->orderBy('vencimento')->get() as $p) {
            $pdf = null;
            if ($p->banco === 'sicoob') {
                $pdf = Str::random(40);
                $tokens[$pdf] = $p->id;
            }
            $lista[] = ['vencimento' => $p->vencimento, 'valor' => $p->valor, 'parcela' => $p->parcela . '/' . $p->quantidade_parcelas,
                'vencida' => $p->vencimento->lt(today()), 'link' => \App\Support\FaturaLink::url($p), 'linha' => $p->linha_digitavel, 'pix' => $p->pix_copia_cola, 'pdf' => $pdf];
        }

        usort($lista, fn ($a, $b) => $a['vencimento'] <=> $b['vencimento']);

        return [$lista, $tokens];
    }

    /** Cliente pelo e-mail (só se for de um cliente só) ou pelo usuário PPPoE. */
    private function buscar(string $login): ?Cliente
    {
        if (str_contains($login, '@')) {
            $lista = Cliente::whereRaw('LOWER(TRIM(email)) = ?', [$login])->limit(2)->get();

            if ($lista->count() === 1) {
                return $lista->first();
            }
        }

        // Usuário PPPoE (pode ter @ também, ex.: joao@provedor)
        $pppoe = Pppoe::where('usuario', $login)->first();

        return $pppoe ? Cliente::find($pppoe->cliente_id) : null;
    }

    /** 4 últimos números do telefone do cadastro, ou null se não há telefone. */
    private function finalTelefone(Cliente $c): ?string
    {
        $n = preg_replace('/\D/', '', (string) $c->telefone);

        return strlen($n) >= 8 ? substr($n, -4) : null;
    }

    private function senhaConfere(Cliente $c, string $senha): bool
    {
        if ($c->portal_senha) {
            return Hash::check($senha, $c->portal_senha);
        }

        // Sem senha criada: a senha é o CPF/CNPJ (só números)
        $doc = preg_replace('/\D/', '', (string) $c->cpf);

        return in_array(strlen($doc), [11, 14], true) && hash_equals($doc, preg_replace('/\D/', '', $senha));
    }

    private function cliente(Request $request): ?Cliente
    {
        $d = $request->session()->get(self::SESSAO);

        if (!$d || ($d['visto'] ?? 0) < now()->subMinutes(self::INATIVO_MIN)->timestamp) {
            $request->session()->forget(self::SESSAO);

            return $this->clienteLembrado($request);
        }

        $request->session()->put(self::SESSAO . '.visto', now()->timestamp);

        return Cliente::find($d['cliente_id']);
    }

    /** O que mostrar no cartão de situação: botão de desbloqueio, aviso de liberado ou nada. */
    private function situacaoDesbloqueio(Cliente $c): array
    {
        $s = app(BloqueioService::class);
        $ate = $s->emConfianca($c) ? Carbon::parse($c->confianca_ate)->timezone('America/Sao_Paulo')->format('d/m/Y \à\s H:i') : null;

        return [
            'ligado' => (bool) $s->config()->desbloqueio_site,
            'pode' => $s->podeUsarConfianca($c),
            'dias' => $s->diasConfianca(),
            'ate' => $ate,
        ];
    }

    /** Assinatura que muda quando a senha do cliente muda ou é zerada. */
    private function assinatura(Cliente $c): string
    {
        return hash_hmac('sha256', $c->id . '|' . $c->portal_senha, (string) config('app.key'));
    }

    private function lembrar(Cliente $c): void
    {
        if (!$c->portal_senha) {
            return;
        }

        $valor = json_encode(['id' => $c->id, 'a' => $this->assinatura($c), 'ate' => now()->addDays(self::LEMBRAR_DIAS)->timestamp]);
        // Cookie criptografado pelo Laravel, só HTTPS, invisível ao JavaScript, só para /area-do-cliente
        Cookie::queue(Cookie::make(self::COOKIE, $valor, self::LEMBRAR_DIAS * 24 * 60, '/area-do-cliente', null, true, true, false, 'lax'));
    }

    private function clienteLembrado(Request $request): ?Cliente
    {
        $d = json_decode((string) $request->cookie(self::COOKIE), true);
        if (!is_array($d) || empty($d['id']) || ($d['ate'] ?? 0) < now()->timestamp) {
            return null;
        }

        $c = Cliente::find($d['id']);
        if (!$c || !$c->portal_senha || !hash_equals($this->assinatura($c), (string) ($d['a'] ?? ''))) {
            Cookie::queue(Cookie::forget(self::COOKIE, '/area-do-cliente'));

            return null;
        }

        $request->session()->regenerate();
        $request->session()->put(self::SESSAO, [
            'cliente_id' => $c->id,
            'visto' => now()->timestamp,
            'trocar' => false,
            'tokens' => [],
            'lembrar' => true,
        ]);
        $c->forceFill(['portal_ultimo_acesso' => now()])->saveQuietly();
        $this->lembrar($c); // renova os 30 dias

        return $c;
    }

    private function precisaTrocar(Request $request)
    {
        return $request->session()->get(self::SESSAO . '.trocar')
            ? redirect()->route('portal.senha')->with('info', 'Primeiro acesso: crie a sua senha para continuar.')
            : null;
    }

    private function expirou()
    {
        return redirect()->route('portal.login')->withErrors(['login' => 'Sua sessão terminou. Entre novamente.']);
    }

    private function config(): Configuracao
    {
        return Configuracao::first() ?? new Configuracao();
    }
}
