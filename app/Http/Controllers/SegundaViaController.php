<?php

namespace App\Http\Controllers;

use App\Models\AsaasCarne;
use App\Models\BancoBoleto;
use App\Models\Cliente;
use App\Models\Configuracao;
use App\Models\Pppoe;
use App\Services\Bancos\BancoFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Segunda via pública.
 *
 * Segurança:
 *  - Login com 2 fatores: CPF/CNPJ (ou usuário PPPoE) + 4 últimos dígitos do telefone.
 *  - O cliente identificado fica SÓ na sessão do servidor: nenhuma URL contém ID de
 *    cliente/fatura. PDFs usam tokens aleatórios válidos apenas nesta sessão.
 *  - Limite: 5 erros por CPF/usuário a cada 15 min + 20 por IP. Mensagem de erro genérica.
 *  - Sessão da segunda via expira em 15 minutos.
 */
class SegundaViaController extends Controller
{
    private const SESSAO = 'segunda_via';
    private const MINUTOS = 15;

    public function index(Request $request)
    {
        if ($this->clienteDaSessao($request)) {
            return redirect()->route('segunda_via.faturas');
        }

        return view('segunda_via.login', ['config' => Configuracao::first() ?? new Configuracao()]);
    }

    public function entrar(Request $request)
    {
        $request->validate([
            'identificacao' => 'required|string|max:60',
            'telefone_final' => 'required|digits:4',
        ]);

        if (!\App\Services\Turnstile::conferePagina('segunda_via', $request)) {
            return back()->withInput($request->only('identificacao'))->withErrors(['identificacao' => \App\Services\Turnstile::MSG]);
        }

        $ident = Str::lower(preg_replace('/[\s.\-\/]/', '', $request->identificacao));
        $chaveIdent = 'segunda-via:id:' . sha1($ident);
        $chaveIp = 'segunda-via:ip:' . $request->ip();

        if (RateLimiter::tooManyAttempts($chaveIdent, 5) || RateLimiter::tooManyAttempts($chaveIp, 20)) {
            $min = (int) ceil(max(RateLimiter::availableIn($chaveIdent), RateLimiter::availableIn($chaveIp)) / 60);

            return back()->withErrors(['identificacao' => "Muitas tentativas. Aguarde {$min} minuto(s) e tente de novo."]);
        }

        $cliente = $this->buscarCliente(trim($request->identificacao));
        $finalTelefone = $cliente ? substr(preg_replace('/\D/', '', (string) $cliente->telefone), -4) : '';

        $ok = $cliente
            && strlen($finalTelefone) === 4
            && hash_equals($finalTelefone, (string) $request->telefone_final);

        if (!$ok) {
            RateLimiter::hit($chaveIdent, self::MINUTOS * 60);
            RateLimiter::hit($chaveIp, self::MINUTOS * 60);

            Log::notice('Segunda via: tentativa recusada', ['ip' => $request->ip()]);

            return back()
                ->withInput($request->only('identificacao'))
                ->withErrors(['identificacao' => 'Os dados não conferem. Verifique o CPF/usuário e os 4 últimos dígitos do telefone cadastrado.']);
        }

        RateLimiter::clear($chaveIdent);

        // Nova sessão (evita fixação de sessão) e guarda só o necessário no servidor
        $request->session()->regenerate();
        $request->session()->put(self::SESSAO, [
            'cliente_id' => $cliente->id,
            'expira' => now()->addMinutes(self::MINUTOS)->timestamp,
            'tokens' => [],
        ]);

        return redirect()->route('segunda_via.faturas');
    }

    public function faturas(Request $request)
    {
        $cliente = $this->clienteDaSessao($request);

        if (!$cliente) {
            return redirect()->route('segunda_via.index')->withErrors(['identificacao' => 'Sessão expirada. Entre novamente.']);
        }

        $tokens = [];
        $abertas = [];

        // Pix e código de barras na própria tela: das vencidas e das 2 próximas (as outras ficam com o link)
        $asaas = AsaasCarne::where('cliente_id', $cliente->id)->whereIn('status', ['PENDING', 'OVERDUE'])->orderBy('vencimento')->get();
        $codigos = \App\Services\Bancos\Asaas::codigos($asaas->take($asaas->filter(fn ($p) => \Carbon\Carbon::parse($p->vencimento)->lt(today()))->count() + 2)->take(8));

        foreach ($asaas as $p) {
            $abertas[] = [
                'vencimento' => \Carbon\Carbon::parse($p->vencimento),
                'valor' => $p->valor,
                'parcela' => $p->parcela . '/' . $p->quantidade_parcelas,
                'link' => $p->asaas_payment_id ? \App\Support\FaturaLink::url($p) : null,
                'linha' => $codigos[$p->id]['linha'] ?? null,
                'pix' => $codigos[$p->id]['pix'] ?? null,
                'pdf' => null,
            ];
        }

        foreach (BancoBoleto::where('cliente_id', $cliente->id)->where('status', 'PENDING')->whereNotNull('nosso_numero')->orderBy('vencimento')->get() as $p) {
            $pdf = null;

            if ($p->banco === 'sicoob') {
                $pdf = Str::random(40);
                $tokens[$pdf] = $p->id;
            }

            $abertas[] = [
                'vencimento' => $p->vencimento,
                'valor' => $p->valor,
                'parcela' => $p->parcela . '/' . $p->quantidade_parcelas,
                'link' => \App\Support\FaturaLink::url($p),
                'linha' => $p->linha_digitavel,
                'pix' => $p->pix_copia_cola,
                'pdf' => $pdf,
            ];
        }

        usort($abertas, fn ($a, $b) => $a['vencimento'] <=> $b['vencimento']);

        // Tokens dos PDFs valem só para esta sessão e para este cliente
        $request->session()->put(self::SESSAO . '.tokens', $tokens);

        $pagas = AsaasCarne::where('cliente_id', $cliente->id)->where('status', 'RECEIVED')->get(['vencimento', 'valor', 'data_pagamento'])
            ->concat(BancoBoleto::where('cliente_id', $cliente->id)->where('status', 'RECEIVED')->get(['vencimento', 'valor', 'data_pagamento']))
            ->sortByDesc('vencimento')->take(5);

        return view('segunda_via.faturas', [
            'config' => Configuracao::first() ?? new Configuracao(),
            'nome' => explode(' ', trim($cliente->nome))[0],
            'abertas' => $abertas,
            'pagas' => $pagas,
            'expira' => $request->session()->get(self::SESSAO . '.expira'),
        ]);
    }

    public function pdf(Request $request, string $token)
    {
        $cliente = $this->clienteDaSessao($request);
        $boletoId = $request->session()->get(self::SESSAO . '.tokens.' . $token);

        // Token desconhecido, de outra sessão ou de outro cliente: 404 (não revela nada)
        if (!$cliente || !$boletoId) {
            abort(404);
        }

        $boleto = BancoBoleto::where('id', $boletoId)->where('cliente_id', $cliente->id)->firstOrFail();

        try {
            $pdf = BancoFactory::make($boleto->banco)->pdf($boleto);
        } catch (Throwable $e) {
            Log::error('Segunda via PDF: ' . $e->getMessage());
            $pdf = null;
        }

        if (!$pdf) {
            return redirect()->route('segunda_via.faturas')->withErrors(['pdf' => 'PDF indisponível no momento. Use o código do boleto ou o Pix.']);
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="boleto.pdf"',
        ]);
    }

    public function sair(Request $request)
    {
        $request->session()->forget(self::SESSAO);
        $request->session()->regenerate();

        return redirect()->route('segunda_via.index');
    }

    private function clienteDaSessao(Request $request): ?Cliente
    {
        $dados = $request->session()->get(self::SESSAO);

        if (!$dados || ($dados['expira'] ?? 0) < now()->timestamp) {
            $request->session()->forget(self::SESSAO);

            return null;
        }

        return Cliente::find($dados['cliente_id']);
    }

    private function buscarCliente(string $id): ?Cliente
    {
        $digitos = preg_replace('/\D/', '', $id);

        if (DesbloqueioPublicoController::documentoValido($digitos)) {
            $clientes = Cliente::whereRaw(
                "REPLACE(REPLACE(REPLACE(REPLACE(cpf, '.', ''), '-', ''), '/', ''), ' ', '') = ?",
                [$digitos]
            )->limit(2)->get();

            if ($clientes->count() === 1) {
                return $clientes->first();
            }
        }

        $pppoe = Pppoe::where('usuario', trim($id))->first();

        return $pppoe ? Cliente::find($pppoe->cliente_id) : null;
    }
}
