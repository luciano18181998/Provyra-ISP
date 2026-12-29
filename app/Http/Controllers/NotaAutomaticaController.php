<?php

namespace App\Http\Controllers;

use App\Models\NfcomConfiguracao;
use App\Models\NotaAutomatica;
use App\Services\NFCom\DanfePdf;
use App\Services\NFCom\NotaAutomaticaService;
use Illuminate\Http\Request;
use Throwable;

/** Notas Fiscais → Notas automáticas: fila "pagou → emitiu → enviou". */
class NotaAutomaticaController extends Controller
{
    public function __construct(private NotaAutomaticaService $service)
    {
    }

    public function index(Request $request)
    {
        $cfg = NfcomConfiguracao::first();
        $status = $request->query('status');

        $itens = NotaAutomatica::with(['cliente:id,nome,email,telefone', 'nota:id,numero,serie,status,ambiente'])
            ->when($status && isset(NotaAutomatica::STATUS[$status]), fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        $contagem = NotaAutomatica::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');

        return view('notas.automaticas', [
            'itens' => $itens,
            'contagem' => $contagem,
            'status' => $status,
            'ligada' => (bool) ($cfg->emissao_automatica ?? false),
            'pendencias' => $cfg ? $cfg->pendencias() : ['configuração da nota fiscal'],
            'ambiente' => (int) ($cfg->ambiente ?? 2),
        ]);
    }

    /**
     * "Quem pagou": parcelas pagas no mês (pela data do pagamento) e a situação da nota de cada uma.
     * Daqui dá para mandar para a emissão as que ainda não têm nota (inclusive as importadas do sistema antigo).
     */
    public function pagamentos(Request $request)
    {
        $tz = 'America/Sao_Paulo';
        $mes = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('mes')) ? $request->query('mes') : now($tz)->format('Y-m');
        $ini = \Carbon\Carbon::createFromFormat('Y-m-d', $mes . '-01', $tz)->startOfDay();
        $fim = $ini->copy()->endOfMonth();
        $situacao = $request->query('situacao', 'todas');
        $busca = trim((string) $request->query('busca'));

        $filtroCliente = function ($q) use ($busca) {
            if ($busca === '') {
                return;
            }
            $dig = preg_replace('/\D/', '', $busca);
            $q->whereHas('cliente', fn ($c) => $c->where('nome', 'like', '%' . $busca . '%')->when($dig !== '', fn ($w) => $w->orWhere('cpf', 'like', '%' . $dig . '%')));
        };

        $asaas = \App\Models\AsaasCarne::with('cliente:id,nome,cpf')->whereIn('status', NotaAutomaticaService::PAGO)
            ->whereBetween('data_pagamento', [$ini, $fim])->where($filtroCliente)->get();
        $banco = \App\Models\BancoBoleto::with('cliente:id,nome,cpf')->where('status', 'RECEIVED')
            ->whereBetween('data_pagamento', [$ini, $fim])->where($filtroCliente)->get();

        $fila = NotaAutomatica::with('nota:id,numero,serie,status,ambiente')
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('origem_tipo', 'asaas')->whereIn('origem_id', $asaas->pluck('id')))
                ->orWhere(fn ($w) => $w->where('origem_tipo', 'banco')->whereIn('origem_id', $banco->pluck('id'))))
            ->get()->keyBy(fn ($i) => $i->origem_tipo . ':' . $i->origem_id);

        $clienteIds = $asaas->pluck('cliente_id')->merge($banco->pluck('cliente_id'))->unique();
        $notas = \App\Models\NotaFiscal::whereIn('cliente_id', $clienteIds)->where('status', '!=', 'cancelada')
            ->get(['id', 'cliente_id', 'competencia', 'numero', 'status', 'ambiente'])
            ->groupBy(fn ($n) => $n->cliente_id . ':' . $n->competencia);

        $linhas = collect();
        foreach ([['asaas', $asaas], ['banco', $banco]] as [$tipo, $lista]) {
            foreach ($lista as $p) {
                $venc = $p->vencimento ? \Carbon\Carbon::parse($p->vencimento) : null;
                $comp = preg_match('/^\d{6}$/', (string) $p->competencia_mensal) ? $p->competencia_mensal : ($venc ?? $ini)->format('Ym');
                $chave = $tipo . ':' . $p->id;
                $item = $fila[$chave] ?? null;
                $nota = $item?->nota ?? ($notas[$p->cliente_id . ':' . $comp] ?? collect())->first();
                $forma = $tipo === 'banco' ? 'Boleto ' . ucfirst((string) $p->banco)
                    : ($p->status === 'RECEIVED_IN_CASH' || $p->forma_confirmacao === 'Dinheiro' ? 'Dinheiro' : ($p->asaas_payment_id ? 'Asaas (boleto/Pix)' : 'Carnê'));

                $linhas->push([
                    'chave' => $chave,
                    'cliente' => $p->cliente,
                    'valor' => (float) ($p->valor_pago ?: $p->valor),
                    'pago_em' => \Carbon\Carbon::parse($p->getRawOriginal('data_pagamento')),
                    'competencia' => substr($comp, 4, 2) . '/' . substr($comp, 0, 4),
                    'parcela' => $p->parcela . '/' . $p->quantidade_parcelas,
                    'forma' => $forma,
                    'importado' => !empty($p->importado_em),
                    'item' => $item,
                    'nota' => $nota,
                    'tem_nota' => (bool) $nota,
                ]);
            }
        }

        $resumo = [
            'pagamentos' => $linhas->count(),
            'total' => $linhas->sum('valor'),
            'com_nota' => $linhas->where('tem_nota', true)->count(),
            'na_fila' => $linhas->filter(fn ($l) => !$l['tem_nota'] && $l['item'])->count(),
            'sem_nota' => $linhas->filter(fn ($l) => !$l['tem_nota'] && !$l['item'])->count(),
        ];

        $linhas = $linhas->filter(fn ($l) => match ($situacao) {
            'sem_nota' => !$l['tem_nota'] && !$l['item'],
            'com_nota' => $l['tem_nota'],
            'na_fila' => !$l['tem_nota'] && $l['item'],
            default => true,
        })->sortByDesc('pago_em')->values();

        $cfg = NfcomConfiguracao::first();

        return view('notas.pagamentos', [
            'linhas' => $linhas, 'resumo' => $resumo, 'mes' => $mes, 'situacao' => $situacao, 'busca' => $busca,
            'ligada' => (bool) ($cfg->emissao_automatica ?? false),
            'ambiente' => (int) ($cfg->ambiente ?? 2),
            'pendencias' => $cfg ? $cfg->pendencias() : ['configuração da nota fiscal'],
        ]);
    }

    /** Manda para a emissão os pagamentos marcados na tela "Quem pagou". */
    public function enfileirarPagamentos(Request $request)
    {
        $request->validate(['itens' => 'required|array|max:500', 'itens.*' => ['string', 'regex:/^(asaas|banco):\d+$/']]);

        $postos = 0;
        $pulados = [];
        foreach (array_unique($request->input('itens')) as $chave) {
            [$tipo, $id] = explode(':', $chave);
            $p = $tipo === 'asaas' ? \App\Models\AsaasCarne::find($id) : \App\Models\BancoBoleto::find($id);
            if (!$p) {
                continue;
            }

            // Não emite duas notas para o mesmo cliente e mês
            $venc = $p->vencimento ? \Carbon\Carbon::parse($p->vencimento) : null;
            $comp = preg_match('/^\d{6}$/', (string) $p->competencia_mensal) ? $p->competencia_mensal : $venc?->format('Ym');
            if ($comp && \App\Models\NotaFiscal::where('cliente_id', $p->cliente_id)->where('competencia', $comp)->where('status', '!=', 'cancelada')->exists()) {
                $pulados[] = optional($p->cliente)->nome ?? ('#' . $p->cliente_id);
                continue;
            }

            $item = $this->service->enfileirar($p, true);
            if ($item && $item->wasRecentlyCreated) {
                $postos++;
                \Illuminate\Support\Facades\Log::info('Nota: pagamento colocado na fila pela tela Quem pagou', ['origem' => $chave, 'usuario' => auth()->user()->name ?? null]);
            }
        }

        $msg = $postos . ' pagamento(s) enviado(s) para a emissão da nota.';
        if (!$this->service->ligada()) {
            $msg .= ' Atenção: a emissão automática está desligada, então as notas só saem quando ela for ligada.';
        }
        if ($pulados) {
            $msg .= ' Já tinham nota no mês: ' . implode(', ', array_slice($pulados, 0, 10)) . (count($pulados) > 10 ? '...' : '') . '.';
        }

        return back()->with('success', $msg);
    }

    public function alternar(Request $request)
    {
        abort_unless((auth()->user()->nivel ?? '') === 'Administrador', 403);

        $cfg = NfcomConfiguracao::firstOrFail();
        $cfg->emissao_automatica = $request->boolean('ligar');
        $cfg->save();

        return back()->with('success', 'Emissão automática ' . ($cfg->emissao_automatica ? 'LIGADA: cada pagamento confirmado gera a nota e envia ao cliente.' : 'desligada.'));
    }

    /** Tentar de novo (erro) ou reenviar ao cliente (enviada / sem contato). Roda na hora. */
    public function tentar(int $id)
    {
        $item = NotaAutomatica::findOrFail($id);
        $reenvio = in_array($item->status, ['enviada', 'sem_contato'], true); // "Reenviar ao cliente": manda mesmo que já tenha ido
        $this->service->tentarDeNovo($item);

        try {
            $item = $this->service->processar($item->id, $reenvio) ?? $item->fresh();
        } catch (Throwable $e) {
            report($e);
        }

        [$cls, $txt] = NotaAutomatica::STATUS[$item->status] ?? ['', $item->status];

        return back()->with($item->status === 'enviada' ? 'success' : 'error', 'Nota automática #' . $item->id . ': ' . $txt . ($item->ultimo_erro ? ' - ' . $item->ultimo_erro : '') . '.');
    }

    /** PDF do DANFE (mesmo que o cliente recebe), para conferir. */
    public function pdf(int $id, DanfePdf $danfe)
    {
        $item = NotaAutomatica::with('nota.cliente')->findOrFail($id);
        abort_unless($item->nota, 404);

        try {
            return response($danfe->gerar($item->nota), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . DanfePdf::nomeArquivo($item->nota) . '.pdf"',
            ]);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
