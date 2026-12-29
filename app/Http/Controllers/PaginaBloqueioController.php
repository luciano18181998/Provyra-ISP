<?php

namespace App\Http\Controllers;

use App\Models\Configuracao;
use App\Support\PaginaBloqueio;
use Illuminate\Http\Request;
use Throwable;

class PaginaBloqueioController extends Controller
{
    /** Página pública /bloqueado. */
    public function mostrar()
    {
        if (PaginaBloqueio::usarHtml()) {
            // "sandbox" isola o HTML colado: um script nele não alcança o login nem os dados do painel
            return response(PaginaBloqueio::htmlPronto())->withHeaders([
                'Content-Type' => 'text/html; charset=utf-8',
                'Content-Security-Policy' => 'sandbox allow-scripts allow-forms allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation',
            ]);
        }

        return view('bloqueado.publico', ['config' => Configuracao::first() ?? new Configuracao()]);
    }

    public function editar()
    {
        return view('bloqueado.editar');
    }

    public function salvar(Request $request)
    {
        $request->validate([
            'titulo' => 'nullable|string|max:120',
            'mensagem' => 'nullable|string|max:1000',
            'html' => 'nullable|string|max:' . PaginaBloqueio::MAX_HTML,
        ], ['html.max' => 'O HTML está grande demais (máximo de 500 mil letras). Diminua as imagens.']);

        if ($request->boolean('usar_html') && trim((string) $request->html) === '') {
            return back()->withInput()->with('error', 'Cole o HTML ou desligue a opção "Usar meu HTML".');
        }

        try {
            PaginaBloqueio::salvar((string) $request->titulo, (string) $request->mensagem, (string) $request->html, $request->boolean('usar_html'), optional($request->user())->id);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('configuracao.pagina_bloqueio')->with('success', 'Página de bloqueio salva.');
    }
}
