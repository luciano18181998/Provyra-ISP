<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Models\Cliente;
use App\Models\AsaasCarne;
use App\Support\Lista;
use App\Services\Bancos\Asaas;
use App\Services\Bancos\AsaasAvisos;

class AsaasCarneController extends Controller
{
    public function index(Request $request)
    {
        $busca = Lista::busca();
        $situacao = (string) $request->query('situacao', '');

        $grupos = AsaasCarne::with('cliente')
            ->whereNotNull('asaas_installment_id')
            ->orderBy('id', 'desc')
            ->get()
            ->groupBy('asaas_installment_id');

        $todos = $grupos->map(function ($parcelas) {
            $primeira = $parcelas->sortBy('parcela')->first();
            $primeira->setRelation('parcelasDoCarne', $parcelas);

            return $primeira;
        })->sortByDesc('id')->values();

        // Cartões: contam o que bate com a busca, antes do filtro de situação
        $daBusca = $todos->filter(fn ($c) => Lista::clienteBate($c->cliente, $busca))->values();
        $sit = fn ($c) => Lista::situacaoCarne($c->parcelasDoCarne->pluck('status'));
        $cartoes = Lista::cartoesCarne(
            $daBusca->map($sit),
            $daBusca->map(fn ($c) => $c->parcelasDoCarne->where('status', 'OVERDUE')->sum('valor'))
        );

        $filtrados = $daBusca->filter(fn ($c) => match ($situacao) {
            'vencidas' => $sit($c) === 'atraso',
            'em_dia' => $sit($c) === 'em_dia',
            'aberto' => $sit($c) !== 'quitado',
            'quitado' => $sit($c) === 'quitado',
            default => true,
        })->values();

        $carnes = Lista::paginar($filtrados);
        $total = $todos->count();

        return view('asaas_carnes.index', compact('carnes', 'busca', 'situacao', 'total', 'cartoes'));
    }

    public function create()
    {
        $clientes = Cliente::orderBy('nome')->get();

        return view('asaas_carnes.create', compact('clientes'));
    }

    public function store(Request $request)
    {
        try {
            return $this->gerarCarne($request);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            report($e);

            return back()->withInput()->with(
                'error',
                'O Asaas não respondeu (fora do ar ou lento). Nada foi gerado do lado do Provyra. '
                . 'Antes de tentar de novo, confira no painel do Asaas se o carnê não chegou a ser criado, para não duplicar.'
            );
        }
    }

    private function gerarCarne(Request $request)
    {
        if (!Asaas::ativo() || !Asaas::chave()) {
            return back()->withInput()->with('error', 'Asaas desativado ou sem chave de API. O Administrador deve configurar em Bancos / APIs.');
        }

        $request->validate([
            'cliente_id' => 'required',
            'parcelas' => 'required|integer|min:1',
            'primeiro_vencimento' => 'required|date',
            'valor' => 'nullable|numeric',
            'billingType' => 'nullable|string',
        ]);

        $cliente = Cliente::findOrFail($request->cliente_id);

        if (!$cliente->asaas_customer_id) {
            $clienteAsaas = Http::withHeaders([
                'accept' => 'application/json',
                'access_token' => Asaas::chave(),
            ])->post(Asaas::url() . '/customers', [
                'name' => $cliente->nome,
                'cpfCnpj' => preg_replace('/\D/', '', $cliente->cpf),
                'email' => $cliente->email,
                'phone' => preg_replace('/\D/', '', $cliente->telefone),
                'mobilePhone' => preg_replace('/\D/', '', $cliente->telefone),
                'postalCode' => preg_replace('/\D/', '', $cliente->cep),
                'address' => $cliente->rua,
                'addressNumber' => $cliente->numero_casa,
                'province' => $cliente->bairro,
            ] + AsaasAvisos::camposCadastro());

            if (!$clienteAsaas->successful()) {
                return back()->with(
                    'error',
                    'Erro ao criar cliente no Asaas: ' . $clienteAsaas->body()
                );
            }

            $dadosCliente = $clienteAsaas->json();

            $cliente->asaas_customer_id = $dadosCliente['id'] ?? null;
            $cliente->save();

            if ($cliente->asaas_customer_id) {
                AsaasAvisos::aplicar($cliente->asaas_customer_id);
            }
        }

        $valor = $request->valor ?: $cliente->valor_plano;

        if (!$valor || $valor <= 0) {
            return back()->with(
                'error',
                'Informe um valor ou cadastre o valor do plano no cliente.'
            );
        }

        $response = Http::withHeaders([
            'accept' => 'application/json',
            'access_token' => Asaas::chave(),
        ])->post(Asaas::url() . '/payments', [
            'customer' => $cliente->asaas_customer_id,
            'billingType' => $request->billingType ?? 'BOLETO',
            'installmentValue' => $valor,
            'installmentCount' => $request->parcelas,
            'dueDate' => $request->primeiro_vencimento,
            'description' => 'Carnê Internet - ' . $cliente->nome,
        ] + Asaas::multaJuros());

        if (!$response->successful()) {
            return back()->with(
                'error',
                'Erro ao gerar carnê: ' . $response->body()
            );
        }

        $dados = $response->json();
        $installmentId = $dados['installment'] ?? null;

        if (!$installmentId) {
            return back()->with(
                'error',
                'O Asaas não retornou o ID do parcelamento.'
            );
        }

        $parcelasResponse = Http::withHeaders([
            'accept' => 'application/json',
            'access_token' => Asaas::chave(),
        ])->get(Asaas::url() . '/installments/' . $installmentId . '/payments');

        if (!$parcelasResponse->successful()) {
            return back()->with(
                'error',
                'Carnê criado, mas erro ao buscar parcelas: ' . $parcelasResponse->body()
            );
        }

        $parcelasAsaas = $parcelasResponse->json()['data'] ?? [];
        // O Asaas devolve da última para a primeira: numera pela data de vencimento
        usort($parcelasAsaas, fn ($a, $b) => strcmp($a['dueDate'] ?? '', $b['dueDate'] ?? ''));

        if (count($parcelasAsaas) == 0) {
            return back()->with(
                'error',
                'Carnê criado, mas nenhuma parcela foi retornada pelo Asaas.'
            );
        }

        $primeiroCarne = null;

        foreach ($parcelasAsaas as $index => $parcela) {
            $carne = AsaasCarne::create([
                'cliente_id' => $cliente->id,
                'asaas_customer_id' => $cliente->asaas_customer_id,
                'asaas_payment_id' => $parcela['id'] ?? null,
                'asaas_installment_id' => $installmentId,
                'parcela' => $index + 1,
                'quantidade_parcelas' => $request->parcelas,
                'valor' => $parcela['value'] ?? $valor,
                'vencimento' => $parcela['dueDate'] ?? $request->primeiro_vencimento,
                'status' => $parcela['status'] ?? 'PENDING',
                'boleto_url' => $parcela['bankSlipUrl'] ?? null,
                'invoice_url' => $parcela['invoiceUrl'] ?? null,
            ]);

            if (!$primeiroCarne) {
                $primeiroCarne = $carne;
            }
        }

        return redirect()
            ->route('carnes.show', $primeiroCarne->id)
            ->with('success', 'Carnê criado com todas as parcelas.');
    }

    public function show($id)
    {
        $carne = AsaasCarne::with('cliente')->findOrFail($id);

        $parcelas = AsaasCarne::where(
            'asaas_installment_id',
            $carne->asaas_installment_id
        )
            ->orderBy('parcela')
            ->get();

        return view('asaas_carnes.show', compact('carne', 'parcelas'));
    }

    public function atualizar($id)
    {
        $carne = AsaasCarne::findOrFail($id);

        if (!$carne->asaas_payment_id) {
            return back()->with('error', 'Esta parcela não possui ID no Asaas.');
        }

        $response = Http::withHeaders([
            'accept' => 'application/json',
            'access_token' => Asaas::chave(),
        ])->get(Asaas::url() . '/payments/' . $carne->asaas_payment_id);

        if (!$response->successful()) {
            return back()->with(
                'error',
                'Erro ao atualizar status: ' . $response->body()
            );
        }

        $dados = $response->json();

        $carne->status = $dados['status'] ?? $carne->status;
        $carne->boleto_url = $dados['bankSlipUrl'] ?? $carne->boleto_url;
        $carne->invoice_url = $dados['invoiceUrl'] ?? $carne->invoice_url;
        $carne->data_pagamento = $dados['paymentDate'] ?? $carne->data_pagamento;
        $carne->valor_pago = $dados['netValue'] ?? $carne->valor_pago;
        $carne->status = in_array($carne->status, \App\Services\BloqueioService::ASAAS_PAGO, true) ? 'RECEIVED' : $carne->status;
        $carne->save();

        return back()->with('success', 'Status atualizado.' . $this->desbloquearSePagou($carne->cliente));
    }

    public function baixar($id)
    {
        $carne = AsaasCarne::findOrFail($id);

        if (!$carne->asaas_installment_id) {
            return back()->with(
                'error',
                'Este carnê não possui ID de parcelamento.'
            );
        }

        $url = Asaas::url()
            . '/installments/'
            . $carne->asaas_installment_id
            . '/paymentBook';

        $response = Http::withHeaders([
            'accept' => 'application/pdf',
            'access_token' => Asaas::chave(),
        ])->get($url);

        if (!$response->successful()) {
            return back()->with(
                'error',
                'Erro ao baixar carnê: ' . $response->body()
            );
        }

        return response($response->body(), 200)
            ->header('Content-Type', 'application/pdf')
            ->header(
                'Content-Disposition',
                'inline; filename="carne-' . $carne->id . '.pdf"'
            );
    }

    public function confirmarPagamento(Request $request, $id)
    {
        $carne = AsaasCarne::findOrFail($id);

        if ($carne->status == 'RECEIVED') {
            return back()->with(
                'error',
                'Esta parcela já está paga.'
            );
        }

        if (!$carne->asaas_payment_id) {
            return back()->with(
                'error',
                'Esta parcela não possui ID de pagamento no Asaas.'
            );
        }

        $dataConfirmacao = now('America/Sao_Paulo');

        $response = Http::withHeaders([
            'accept' => 'application/json',
            'access_token' => Asaas::chave(),
        ])->post(
            Asaas::url() . '/payments/' . $carne->asaas_payment_id . '/receiveInCash',
            [
                'paymentDate' => $dataConfirmacao->format('Y-m-d'),
                'value' => $carne->valor,
                'notifyCustomer' => false,
            ]
        );

        if (!$response->successful()) {
            return back()->with(
                'error',
                'Erro ao confirmar pagamento: ' . $response->body()
            );
        }

        $carne->status = 'RECEIVED';
        $carne->data_pagamento = $dataConfirmacao;
        $carne->valor_pago = $carne->valor;

        $carne->confirmado_por_id = auth()->id();
        $carne->confirmado_por_nome = auth()->user()->name ?? 'Sistema';
        $carne->forma_confirmacao = 'Dinheiro';
        $carne->confirmado_em = $dataConfirmacao;

        $carne->save();

        $msgBloqueio = $this->desbloquearSePagou($carne->cliente);

        return back()->with(
            'success',
            'Pagamento confirmado por ' . ($carne->confirmado_por_nome ?? 'Sistema') . $msgBloqueio
        );
    }

    public function cancelarParcela($id)
    {
        $carne = AsaasCarne::findOrFail($id);

        if ($carne->asaas_payment_id) {
            $response = Http::withHeaders([
                'accept' => 'application/json',
                'access_token' => Asaas::chave(),
            ])->delete(Asaas::url() . '/payments/' . $carne->asaas_payment_id);

            if (!$response->successful()) {
                return back()->with(
                    'error',
                    'Erro ao cancelar parcela: ' . $response->body()
                );
            }
        }

        $carne->status = 'CANCELED';
        $carne->save();

        return back()->with('success', 'Parcela cancelada com sucesso.');
    }

    public function destroy($id)
    {
        $carne = AsaasCarne::findOrFail($id);

        $parcelas = AsaasCarne::where(
            'asaas_installment_id',
            $carne->asaas_installment_id
        )->get();

        foreach ($parcelas as $parcela) {
            if (
                $parcela->asaas_payment_id &&
                $parcela->status != 'RECEIVED' &&
                $parcela->status != 'CANCELED'
            ) {
                Http::withHeaders([
                    'accept' => 'application/json',
                    'access_token' => Asaas::chave(),
                ])->delete(Asaas::url() . '/payments/' . $parcela->asaas_payment_id);
            }

            $parcela->delete();
        }

        return redirect()
            ->route('carnes.index')
            ->with('success', 'Carnê removido com todas as parcelas.');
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
