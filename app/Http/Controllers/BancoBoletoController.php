<?php

namespace App\Http\Controllers;

use App\Models\BancoBoleto;
use App\Models\Cliente;
use App\Services\Bancos\BancoFactory;
use App\Services\Bancos\CarnePdf;
use App\Support\Lista;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class BancoBoletoController extends Controller
{
    public function index(Request $request)
    {
        $busca = Lista::busca();
        $situacao = (string) $request->query('situacao', '');
        $banco = (string) $request->query('banco', '');

        $todos = BancoBoleto::with('cliente')
            ->orderBy('id', 'desc')
            ->get()
            ->groupBy('carne_uuid');

        // Cartões: contam o que bate com a busca (e o banco), antes do filtro de situação
        $daBusca = $todos->filter(function ($parcelas) use ($busca, $banco) {
            $p = $parcelas->first();

            return Lista::clienteBate($p->cliente, $busca) && ($banco === '' || $p->banco === $banco);
        });
        $sit = fn ($parcelas) => Lista::situacaoCarne($parcelas->pluck('status_exibicao'));
        $cartoes = Lista::cartoesCarne(
            $daBusca->map($sit)->values(),
            $daBusca->map(fn ($parcelas) => $parcelas->filter(fn ($x) => $x->status_exibicao === 'OVERDUE')->sum('valor'))->values()
        );

        $filtrados = $daBusca->filter(fn ($parcelas) => match ($situacao) {
            'vencidas' => $sit($parcelas) === 'atraso',
            'em_dia' => $sit($parcelas) === 'em_dia',
            'aberto' => $sit($parcelas) !== 'quitado',
            'quitado' => $sit($parcelas) === 'quitado',
            default => true,
        });

        $carnes = Lista::paginar($filtrados);
        $total = $todos->count();

        return view('boletos_bancos.index', compact('carnes', 'busca', 'situacao', 'total', 'cartoes', 'banco'));
    }

    public function create()
    {
        $clientes = Cliente::orderBy('nome')->get();
        $bancos = BancoFactory::ativos();

        return view('boletos_bancos.create', compact('clientes', 'bancos'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'banco' => 'required|in:' . implode(',', array_keys(BancoBoleto::BANCOS)),
            'cliente_id' => 'required|exists:clientes,id',
            'parcelas' => 'required|integer|min:1|max:60',
            'primeiro_vencimento' => 'required|date|after_or_equal:today',
            'valor' => 'nullable|numeric|min:0.01',
        ]);

        $service = BancoFactory::make($request->banco);

        if (!$service->ativo()) {
            return back()->withInput()->with('error', 'Este banco não está ativo. Configure-o no .env.');
        }

        $cliente = Cliente::findOrFail($request->cliente_id);
        $valor = $request->valor ?: $cliente->valor_plano;

        if (!$valor || $valor <= 0) {
            return back()->withInput()->with('error', 'Informe um valor ou cadastre o valor do plano no cliente.');
        }

        $uuid = (string) Str::uuid();
        $vencimento = Carbon::parse($request->primeiro_vencimento);
        $erros = [];
        $primeiro = null;

        for ($i = 1; $i <= $request->parcelas; $i++) {
            $boleto = BancoBoleto::create([
                'cliente_id' => $cliente->id,
                'banco' => $request->banco,
                'carne_uuid' => $uuid,
                'parcela' => $i,
                'quantidade_parcelas' => $request->parcelas,
                'valor' => $valor,
                'vencimento' => $vencimento->copy()->addMonthsNoOverflow($i - 1),
                'status' => 'PENDING',
            ]);

            $boleto->seu_numero = str_pad((string) $boleto->id, 10, '0', STR_PAD_LEFT);
            $primeiro ??= $boleto;

            $this->registrarNoBanco($service, $boleto, $cliente, $erros);
        }

        $redirect = redirect()->route('boletos.show', $primeiro->id);

        if ($erros) {
            return $redirect->with('error', count($erros) . ' parcela(s) não foram registradas: ' . $erros[0]);
        }

        return $redirect->with('success', 'Carnê registrado no ' . BancoBoleto::BANCOS[$request->banco] . ' com ' . $request->parcelas . ' parcela(s).');
    }

    public function show($id)
    {
        $boleto = BancoBoleto::with('cliente')->findOrFail($id);
        $parcelas = BancoBoleto::where('carne_uuid', $boleto->carne_uuid)->orderBy('parcela')->get();

        return view('boletos_bancos.show', compact('boleto', 'parcelas'));
    }

    /** Tenta registrar novamente uma parcela que deu erro. */
    public function reenviar($id)
    {
        $boleto = BancoBoleto::with('cliente')->findOrFail($id);

        if ($boleto->status !== 'ERROR') {
            return back()->with('error', 'Somente parcelas com erro podem ser reenviadas.');
        }

        $erros = [];
        $this->registrarNoBanco(BancoFactory::make($boleto->banco), $boleto, $boleto->cliente, $erros);

        return $erros
            ? back()->with('error', $erros[0])
            : back()->with('success', 'Parcela registrada no banco.');
    }

    public function atualizar($id)
    {
        $boleto = BancoBoleto::findOrFail($id);

        if (!$boleto->nosso_numero) {
            return back()->with('error', 'Esta parcela não foi registrada no banco.');
        }

        try {
            $dados = BancoFactory::make($boleto->banco)->consultar($boleto);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        $boleto->status = $dados['status'];
        $boleto->data_pagamento = $dados['data_pagamento'] ?? $boleto->data_pagamento;
        $boleto->valor_pago = $dados['valor_pago'] ?? $boleto->valor_pago;
        $boleto->save();

        return back()->with('success', 'Status atualizado.' . $this->desbloquearSePagou($boleto->cliente));
    }

    public function pdf($id)
    {
        $boleto = BancoBoleto::findOrFail($id);

        try {
            $pdf = BancoFactory::make($boleto->banco)->pdf($boleto);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        if (!$pdf) {
            return back()->with('error', 'Este banco não fornece o PDF pela API. Use a linha digitável.');
        }

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="boleto-' . $boleto->id . '.pdf"');
    }

    /** Carnê inteiro em um PDF só, 3 boletos por folha. ?abertas=1 imprime só as não pagas. */
    public function carne(Request $request, $id)
    {
        $boleto = BancoBoleto::with('cliente')->findOrFail($id);
        $parcelas = CarnePdf::parcelas($boleto->carne_uuid, $request->boolean('abertas'));

        try {
            $pdf = (new CarnePdf())->gerar($parcelas);
        } catch (Throwable $e) {
            Log::warning('Carnê PDF: ' . $e->getMessage(), ['boleto' => $boleto->id]);

            return back()->with('error', 'Não foi possível gerar o carnê: ' . $e->getMessage());
        }

        $nome = 'carne-' . Str::slug($boleto->cliente->nome ?? 'cliente') . '.pdf';

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', ($request->boolean('baixar') ? 'attachment' : 'inline') . '; filename="' . $nome . '"');
    }

    /**
     * Pagamento recebido em dinheiro: baixa o boleto no banco (para o cliente
     * não pagar duas vezes) e marca como pago no sistema.
     */
    public function confirmarPagamento($id)
    {
        $boleto = BancoBoleto::findOrFail($id);

        if ($boleto->status === 'RECEIVED') {
            return back()->with('error', 'Esta parcela já está paga.');
        }

        if ($boleto->nosso_numero) {
            try {
                BancoFactory::make($boleto->banco)->baixar($boleto);
            } catch (Throwable $e) {
                return back()->with('error', 'Não foi possível baixar o boleto no banco: ' . $e->getMessage());
            }
        }

        $agora = now('America/Sao_Paulo');

        $boleto->update([
            'status' => 'RECEIVED',
            'data_pagamento' => $agora,
            'valor_pago' => $boleto->valor,
            'confirmado_por_id' => auth()->id(),
            'confirmado_por_nome' => auth()->user()->name ?? 'Sistema',
            'forma_confirmacao' => 'Dinheiro',
            'confirmado_em' => $agora,
        ]);

        return back()->with('success', 'Pagamento confirmado por ' . $boleto->confirmado_por_nome . $this->desbloquearSePagou($boleto->cliente));
    }

    public function cancelarParcela($id)
    {
        $boleto = BancoBoleto::findOrFail($id);

        if ($boleto->nosso_numero && $boleto->status === 'PENDING') {
            try {
                BancoFactory::make($boleto->banco)->baixar($boleto);
            } catch (Throwable $e) {
                return back()->with('error', $e->getMessage());
            }
        }

        $boleto->update(['status' => 'CANCELED']);

        return back()->with('success', 'Parcela cancelada (baixada no banco).');
    }

    public function destroy($id)
    {
        $boleto = BancoBoleto::findOrFail($id);
        $parcelas = BancoBoleto::where('carne_uuid', $boleto->carne_uuid)->get();
        $service = BancoFactory::make($boleto->banco);
        $falhas = 0;

        foreach ($parcelas as $parcela) {
            if ($parcela->nosso_numero && $parcela->status === 'PENDING') {
                try {
                    $service->baixar($parcela);
                } catch (Throwable $e) {
                    Log::warning('Falha ao baixar boleto ' . $parcela->id . ': ' . $e->getMessage());
                    $falhas++;
                    continue; // mantém a parcela para não perder o controle
                }
            }

            $parcela->delete();
        }

        if ($falhas) {
            return back()->with('error', "{$falhas} parcela(s) não puderam ser baixadas no banco e foram mantidas.");
        }

        return redirect()->route('boletos.index')->with('success', 'Carnê removido e boletos baixados no banco.');
    }

    private function registrarNoBanco($service, BancoBoleto $boleto, Cliente $cliente, array &$erros): void
    {
        try {
            $r = $service->registrar($boleto, $cliente);

            $boleto->fill([
                'nosso_numero' => $r['nosso_numero'],
                'id_externo' => $r['id_externo'],
                'linha_digitavel' => $r['linha_digitavel'],
                'codigo_barras' => $r['codigo_barras'],
                'pix_copia_cola' => $r['pix_copia_cola'],
                'resposta_banco' => $r['resposta'],
                'status' => 'PENDING',
                'erro' => null,
            ])->save();
        } catch (Throwable $e) {
            Log::error('Erro ao registrar boleto ' . $boleto->banco . ' #' . $boleto->id . ': ' . $e->getMessage());

            $boleto->fill(['status' => 'ERROR', 'erro' => mb_substr($e->getMessage(), 0, 2000)])->save();
            $erros[] = $e->getMessage();
        }
    }

    /** Se o cliente ficou em dia, desbloqueia na hora (pagamento em dinheiro ou confirmado no banco). */
    private function desbloquearSePagou($cliente): string
    {
        try {
            $msg = app(\App\Services\BloqueioService::class)->aposPagamento($cliente, auth()->user()->name ?? 'Sistema');

            return $msg ? ' ' . $msg : '';
        } catch (\Throwable $e) {
            return ' Atenção: não foi possível desbloquear na RB: ' . $e->getMessage();
        }
    }
}
