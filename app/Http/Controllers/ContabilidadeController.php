<?php

namespace App\Http\Controllers;

use App\Support\Lista;
use App\Models\ContabilidadeExportacao;
use App\Services\ContabilidadeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Financeiro → Contabilidade: recebimentos e notas de um período, arquivo para o
 * contador, envio por e-mail (manual e automático) e histórico com cópia dos arquivos.
 */
class ContabilidadeController extends Controller
{
    public function __construct(private ContabilidadeService $service)
    {
    }

    /** Período da tela: De/Até, ou "mes" (AAAA-MM) = mês inteiro, ou o antigo "competencia". */
    private function periodo(Request $request): array
    {
        $de = $request->query('de', $request->input('de'));
        $ate = $request->query('ate', $request->input('ate'));
        $mes = (string) $request->query('mes', $request->input('mes', ''));

        if (!$de && !$ate && preg_match('/^(\d{4})-(\d{2})$/', $mes, $m)) {
            return ContabilidadeService::periodo(null, null, $m[1] . $m[2]);
        }

        return ContabilidadeService::periodo($de, $ate, $request->query('competencia'));
    }

    private function usuario(): array
    {
        return ['id' => auth()->id(), 'nome' => auth()->user()->name ?? 'Usuário'];
    }

    private function parametros(array $p): array
    {
        return ['de' => $p[0]->format('Y-m-d'), 'ate' => $p[1]->format('Y-m-d')];
    }

    public function index(Request $request)
    {
        $erroPeriodo = null;
        try {
            $p = $this->periodo($request);
        } catch (RuntimeException $e) {
            $erroPeriodo = $e->getMessage();
            $p = ContabilidadeService::periodo();
        }

        $notas = $this->service->notas($p);
        $recebimentos = $this->service->recebimentos($p);
        $resumo = $this->service->resumo($p, $notas, $recebimentos);
        $envio = $this->service->configEnvio();
        $historico = ContabilidadeExportacao::latest('id')->limit(30)->get();
        $mesAnterior = ContabilidadeService::mesAnterior();

        // Busca e paginação só nas tabelas da tela (exportação e totais usam o período inteiro)
        $busca = Lista::busca();
        $recebPag = Lista::paginar(Lista::filtrar(collect($recebimentos), $busca, fn ($r) => [$r['cliente'] ?? '', $r['documento'] ?? '', $r['origem'] ?? '', $r['forma'] ?? '']), 15, 'pagina_pagamentos');
        $notasPag = Lista::paginar(Lista::filtrar(collect($notas), $busca, fn ($n) => [$n->cliente->nome ?? '', $n->cliente->cpf ?? '']), 15, 'pagina_notas');

        return view('contabilidade.index', compact('p', 'resumo', 'notas', 'recebimentos', 'envio', 'historico', 'mesAnterior', 'erroPeriodo', 'busca', 'recebPag', 'notasPag'));
    }

    /** .zip completo (XMLs + planilhas + resumo). Fica guardado no histórico. */
    public function exportar(Request $request)
    {
        return $this->baixar($request, 'zip');
    }

    /** Só a planilha de recebimentos (CSV que abre no Excel). Fica guardada no histórico. */
    public function planilha(Request $request)
    {
        return $this->baixar($request, 'planilha');
    }

    private function baixar(Request $request, string $tipo)
    {
        $tmp = null;

        try {
            $p = $this->periodo($request);
            $tmp = $tipo === 'zip' ? $this->service->gerarZip($p) : $this->service->gerarPlanilha($p);
            $reg = $this->service->registrar($p, $tipo, $tmp, ContabilidadeService::nomeArquivo($p, $tipo), $this->service->resumo($p), $this->usuario());
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Não foi possível gerar o arquivo: ' . $e->getMessage());
        } finally {
            if ($tmp) {
                @unlink($tmp);
            }
        }

        Log::info('Contabilidade: ' . $tipo . ' ' . ContabilidadeService::rotulo($p) . ' baixado por ' . $reg->usuario_nome, ['historico' => $reg->id]);

        return $this->entregar($reg);
    }

    /** Baixa de novo um arquivo do histórico (o mesmo que foi gerado/enviado). */
    public function arquivo(int $id)
    {
        $reg = ContabilidadeExportacao::findOrFail($id);

        if (!$reg->arquivo || !Storage::disk('local')->exists($reg->arquivo)) {
            return back()->with('error', 'O arquivo deste registro não está mais guardado.');
        }

        return $this->entregar($reg);
    }

    private function entregar(ContabilidadeExportacao $reg)
    {
        $mime = str_ends_with($reg->arquivo_nome, '.csv') ? 'text/csv; charset=UTF-8' : 'application/zip';

        return response()->download(Storage::disk('local')->path($reg->arquivo), $reg->arquivo_nome, ['Content-Type' => $mime]);
    }

    /** "Enviar agora por e-mail" o período da tela. */
    public function enviar(Request $request)
    {
        $cfg = $this->service->configEnvio();
        $para = ContabilidadeService::listaEmails($request->input('emails') ?: $cfg['emails']);
        $copia = ContabilidadeService::listaEmails($request->input('copia', $cfg['copia']));

        try {
            $p = $this->periodo($request);

            if (!$para) {
                return back()->with('error', 'Informe o e-mail da contabilidade em "Envio automático por e-mail".');
            }

            $reg = $this->service->enviarPorEmail($p, $para, $copia, 'email', $this->usuario());
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('contabilidade.index', isset($p) ? $this->parametros($p) : [])
                ->with('error', 'Não foi possível enviar o e-mail: ' . $e->getMessage() . ' (ficou registrado no histórico)');
        }

        return redirect()->route('contabilidade.index', $this->parametros($p))
            ->with('success', 'Arquivo de ' . ContabilidadeService::rotulo($p) . ' enviado para ' . implode(', ', $para) . '. Registro #' . $reg->id . ' no histórico.');
    }

    /** Configuração do envio automático mensal. */
    public function salvarEnvio(Request $request)
    {
        $request->validate([
            'emails' => 'nullable|string|max:500',
            'copia' => 'nullable|string|max:500',
            'dia' => 'required|integer|min:1|max:28',
        ]);

        $para = ContabilidadeService::listaEmails($request->input('emails'));
        $copia = ContabilidadeService::listaEmails($request->input('copia'));
        $ativo = $request->boolean('ativo');

        if ($ativo && !$para) {
            return back()->withInput()->with('error', 'Para ligar o envio automático, informe pelo menos um e-mail válido da contabilidade.');
        }

        $this->service->salvarConfigEnvio([
            'ativo' => $ativo,
            'emails' => implode(', ', $para),
            'copia' => implode(', ', $copia),
            'dia' => (int) $request->input('dia'),
            'atualizado_por' => auth()->user()->name ?? null,
            'atualizado_em' => now('America/Sao_Paulo')->format('d/m/Y H:i'),
        ]);

        return back()->with('success', $ativo
            ? 'Envio automático LIGADO: todo dia ' . (int) $request->input('dia') . ' o mês anterior vai para ' . implode(', ', $para) . '.'
            : 'Configuração salva. Envio automático desligado.');
    }
}
