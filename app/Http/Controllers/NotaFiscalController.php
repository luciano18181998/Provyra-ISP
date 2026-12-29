<?php

namespace App\Http\Controllers;

use App\Support\Lista;
use App\Models\BancoBoleto;
use App\Models\Cliente;
use App\Models\NotaFiscal;
use App\Services\NFCom\NFComService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Notas fiscais NFCom - Administrador e Financeiro. */
class NotaFiscalController extends Controller
{
    public function __construct(private NFComService $service)
    {
    }

    public function index(Request $request)
    {
        $competencia = str_replace('-', '', (string) $request->input('competencia', now()->format('Ym')));
        $cfg = $this->service->config();

        $notas = NotaFiscal::with('cliente')
            ->where('ambiente', $cfg->ambiente)
            ->when($competencia, fn ($q) => $q->where('competencia', $competencia))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('numero')
            ->get();

        $busca = Lista::busca();
        $total = $notas->count();
        $notas = Lista::paginar(Lista::filtrar($notas, $busca, fn ($n) => [$n->cliente->nome ?? '', $n->cliente->cpf ?? '']));

        return view('notas.index', compact('notas', 'competencia', 'cfg', 'busca', 'total'));
    }

    public function create()
    {
        return view('notas.create', [
            'clientes' => Cliente::orderBy('nome')->get(),
            'cfg' => $this->service->config(),
        ]);
    }

    public function store(Request $request)
    {
        $dados = $this->validar($request);
        $cliente = Cliente::findOrFail($request->cliente_id);

        try {
            $nota = $this->service->criarNota($cliente, $dados + ['cod_barras' => $this->codBarras($cliente, $dados['vencimento'])], $this->usuario());
            $this->service->emitir($nota);
        } catch (Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('notas.show', $nota->id)->with($nota->status === 'autorizada' ? 'success' : 'error', $this->mensagem($nota) . $this->entregarAoCliente($nota));
    }

    /** Emite as notas do mês para todos os clientes com valor de plano. */
    public function lote(Request $request)
    {
        $request->validate(['competencia' => 'required|date_format:Y-m']);

        $mes = Carbon::createFromFormat('Y-m', $request->competencia)->startOfMonth();
        $competencia = $mes->format('Ym');
        $ambiente = $this->service->config()->ambiente;
        $res = ['autorizadas' => 0, 'falhas' => [], 'pulados' => 0];

        @set_time_limit(0);

        foreach (Cliente::where('valor_plano', '>', 0)->orderBy('nome')->get() as $cliente) {
            $jaTem = NotaFiscal::where('cliente_id', $cliente->id)->where('ambiente', $ambiente)
                ->where('competencia', $competencia)->where('status', '!=', 'cancelada')->exists();

            if ($jaTem) {
                $res['pulados']++;
                continue;
            }

            $dia = min(max((int) $cliente->vencimento, 1), $mes->daysInMonth);
            $vencimento = $mes->copy()->day($dia);

            try {
                $nota = $this->service->criarNota($cliente, [
                    'competencia' => $competencia,
                    'vencimento' => $vencimento->format('Y-m-d'),
                    'periodo_inicio' => $mes->format('Y-m-d'),
                    'periodo_fim' => $mes->copy()->endOfMonth()->format('Y-m-d'),
                    'descricao' => '',
                    'valor' => $cliente->valor_plano,
                    'cod_barras' => $this->codBarras($cliente, $vencimento->format('Y-m-d')),
                ], $this->usuario());

                $this->service->emitir($nota);
                if ($nota->status === 'autorizada') {
                    $res['autorizadas']++;
                    $this->entregarAoCliente($nota);
                } else {
                    $res['falhas'][] = "{$cliente->nome}: " . $this->mensagem($nota);
                }
            } catch (Throwable $e) {
                $res['falhas'][] = "{$cliente->nome}: " . $e->getMessage();
            }
        }

        Log::info("NFCom lote {$competencia} por {$this->usuario()}: " . json_encode($res, JSON_UNESCAPED_UNICODE));

        $r = redirect()->route('notas.index', ['competencia' => $competencia])
            ->with('success', "Lote {$mes->format('m/Y')}: {$res['autorizadas']} autorizada(s), {$res['pulados']} já tinham nota.");

        return $res['falhas'] ? $r->with('error', count($res['falhas']) . ' com problema: ' . implode(' | ', array_slice($res['falhas'], 0, 15))) : $r;
    }

    public function show($id)
    {
        $nota = NotaFiscal::with('cliente')->findOrFail($id);

        return view('notas.show', compact('nota'));
    }

    public function reenviar($id)
    {
        $nota = NotaFiscal::findOrFail($id);

        if (!in_array($nota->status, ['pendente', 'rejeitada', 'erro'], true)) {
            return back()->with('error', 'Só notas pendentes, rejeitadas ou com erro podem ser reenviadas.');
        }

        try {
            // Se houve falha de comunicação, confere antes se a SEFAZ já autorizou
            if ($nota->status === 'erro' && $nota->chave) {
                try {
                    $this->service->consultar($nota);
                    $nota->refresh();
                } catch (Throwable $e) {
                    // segue para o reenvio
                }
            }

            if ($nota->status !== 'autorizada') {
                $this->service->emitir($nota);
            }
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with($nota->status === 'autorizada' ? 'success' : 'error', $this->mensagem($nota) . $this->entregarAoCliente($nota));
    }

    /** Botão "Enviar ao cliente": manda de novo pelo WhatsApp/e-mail, mesmo que já tenha ido. */
    public function enviarCliente($id)
    {
        $nota = NotaFiscal::findOrFail($id);
        if ($nota->status !== 'autorizada') {
            return back()->with('error', 'Só nota autorizada pode ser enviada ao cliente.');
        }
        $r = $this->entregarAoCliente($nota, true);

        return back()->with(str_contains($r, 'não foi') ? 'error' : 'success', ltrim($r, ' .'));
    }

    /**
     * Toda nota autorizada vai para o cliente pelo WhatsApp (e e-mail, se tiver). Não manda duas vezes,
     * a não ser pelo botão "Enviar ao cliente". Devolve um texto curto para juntar na mensagem da tela.
     */
    private function entregarAoCliente(NotaFiscal $nota, bool $forcar = false): string
    {
        if ($nota->status !== 'autorizada' || !$nota->cliente) {
            return '';
        }
        $auto = app(\App\Services\NFCom\NotaAutomaticaService::class);
        if (!$forcar && $auto::jaFoiPeloWhatsapp($nota)) {
            return '';
        }

        try {
            ['foi' => $foi, 'erros' => $erros, 'numero' => $numero] = $auto->entregar($nota, $nota->cliente);
        } catch (Throwable $e) {
            Log::warning('Nota manual: não foi ao cliente: ' . $e->getMessage(), ['nota' => $nota->id]);

            return ' A nota não foi ao cliente: ' . $e->getMessage();
        }

        if ($foi) {
            return ' Enviada ao cliente: ' . implode(' e ', array_map(fn ($c, $d) => ($c === 'whatsapp' ? 'WhatsApp ' : 'e-mail ') . $d, array_keys($foi), $foi)) . '.'
                . ($erros ? ' (' . implode(' | ', $erros) . ')' : '');
        }

        return $erros
            ? ' A nota não foi ao cliente: ' . implode(' | ', $erros)
            : ' A nota não foi ao cliente: ' . ($numero ? 'WhatsApp desligado' : 'cliente sem celular') . ' e sem e-mail.';
    }

    public function consultar($id)
    {
        $nota = NotaFiscal::findOrFail($id);

        try {
            return back()->with('success', 'SEFAZ: ' . $this->service->consultar($nota));
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function cancelar(Request $request, $id)
    {
        $request->validate(['justificativa' => 'required|string|min:15|max:255']);
        $nota = NotaFiscal::findOrFail($id);

        try {
            $this->service->cancelar($nota, $request->justificativa);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        Log::info("NFCom {$nota->numero} cancelada por {$this->usuario()}");

        return back()->with('success', "Nota {$nota->numero} cancelada. Protocolo {$nota->cancel_protocolo}.");
    }

    /** Exclui nota que nunca foi autorizada (rejeitada/erro). O número não é reaproveitado. */
    public function destroy($id)
    {
        $nota = NotaFiscal::findOrFail($id);

        if (in_array($nota->status, ['autorizada', 'cancelada'], true)) {
            return back()->with('error', 'Nota autorizada não pode ser excluída — use Cancelar.');
        }

        $nota->delete();

        return redirect()->route('notas.index')->with('success', "Nota {$nota->numero} (não autorizada) excluída.");
    }

    public function xml($id)
    {
        $nota = NotaFiscal::findOrFail($id);
        abort_unless($nota->xml, 404);

        return response($nota->xml, 200, [
            'Content-Type' => 'application/xml',
            'Content-Disposition' => 'attachment; filename="NFCom_' . ($nota->chave ?: $nota->numero) . '.xml"',
        ]);
    }

    public function danfe($id)
    {
        $nota = NotaFiscal::with('cliente')->findOrFail($id);
        abort_unless(in_array($nota->status, ['autorizada', 'cancelada'], true), 404);

        return view('notas.danfe', [
            'nota' => $nota,
            'cfg' => $this->service->config(),
            'qr' => $this->service->qrCode($nota->chave, $nota->ambiente),
        ]);
    }

    private function validar(Request $request): array
    {
        $d = $request->validate([
            'cliente_id' => 'required|exists:clientes,id',
            'competencia' => 'required|date_format:Y-m',
            'vencimento' => 'required|date',
            'periodo_inicio' => 'required|date',
            'periodo_fim' => 'required|date|after_or_equal:periodo_inicio',
            'valor' => 'required|numeric|min:0.01',
            'descricao' => 'nullable|string|max:120',
        ]);

        $d['competencia'] = str_replace('-', '', $d['competencia']);

        return $d;
    }

    /** Linha digitável do boleto bancário do mesmo vencimento, se existir. */
    private function codBarras(Cliente $cliente, string $vencimento): ?string
    {
        return BancoBoleto::where('cliente_id', $cliente->id)->whereDate('vencimento', $vencimento)
            ->whereNotNull('linha_digitavel')->value('linha_digitavel');
    }

    private function mensagem(NotaFiscal $nota): string
    {
        return match ($nota->status) {
            'autorizada' => "Nota {$nota->numero} AUTORIZADA. Protocolo {$nota->protocolo}.",
            'rejeitada' => "Nota {$nota->numero} REJEITADA pela SEFAZ: {$nota->cstat} - {$nota->motivo}",
            default => "Nota {$nota->numero}: {$nota->motivo}",
        };
    }

    private function usuario(): string
    {
        return auth()->user()->name ?? 'Sistema';
    }
}
