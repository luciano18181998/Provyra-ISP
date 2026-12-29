<?php

namespace App\Services;

use App\Models\AsaasCarne;
use App\Models\BancoBoleto;
use App\Models\Cliente;
use App\Services\Bancos\Asaas;
use App\Services\Bancos\AsaasAvisos;
use App\Services\Bancos\BancoFactory;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Mensalidade dos clientes com forma de pagamento "Online".
 * Gerada todo dia 1º, pelo banco escolhido no cadastro do cliente
 * (Sicoob/Itaú/Bradesco) ou, se não houver banco escolhido, pelo Asaas.
 */
class CobrancaMensalService
{
    public const FORMA = 'Online';
    public const BANCOS = ['sicoob', 'itau', 'bradesco'];

    public static function competenciaAtual(): string
    {
        return Carbon::now('America/Sao_Paulo')->format('Ym');
    }

    public static function normalizarCompetencia(?string $c): string
    {
        $c = preg_replace('/\D/', '', (string) $c);

        if (strlen($c) === 6 && (int) substr($c, 4, 2) >= 1 && (int) substr($c, 4, 2) <= 12) {
            return $c;
        }

        return self::competenciaAtual();
    }

    public function clientesOnline(): Collection
    {
        return Cliente::with('plano')->where('forma_pagamento', self::FORMA)->orderBy('nome')->get();
    }

    /** 'asaas' ou o código do banco. */
    public function meio(Cliente $cliente): string
    {
        return in_array($cliente->banco_cobranca, self::BANCOS, true) ? $cliente->banco_cobranca : 'asaas';
    }

    public function valor(Cliente $cliente): float
    {
        $v = (float) ($cliente->valor_plano ?: optional($cliente->plano)->valor);

        return round($v, 2);
    }

    /** Vencimento no mês da competência, no dia escolhido no cadastro (nunca antes de hoje). */
    public function vencimento(Cliente $cliente, string $competencia): ?Carbon
    {
        $dia = (int) $cliente->vencimento;

        if ($dia < 1 || $dia > 31) {
            return null;
        }

        $mes = Carbon::createFromFormat('Ymd', $competencia . '01', 'America/Sao_Paulo')->startOfDay();
        $venc = $mes->copy()->day(min($dia, $mes->daysInMonth));
        $hoje = Carbon::now('America/Sao_Paulo')->startOfDay();

        return $venc->lt($hoje) ? $hoje : $venc;
    }

    /** Cobrança já existente do mês (Asaas ou banco), ignorando as canceladas. */
    public function cobrancaDoMes(Cliente $cliente, string $competencia): AsaasCarne|BancoBoleto|null
    {
        return AsaasCarne::where('cliente_id', $cliente->id)
            ->where('competencia_mensal', $competencia)
            ->whereNotIn('status', ['CANCELED', 'DELETED', 'REFUNDED'])
            ->latest('id')->first()
            ?? BancoBoleto::where('cliente_id', $cliente->id)
                ->where('competencia_mensal', $competencia)
                ->whereNotIn('status', ['CANCELED', 'CANCELLED'])
                ->latest('id')->first();
    }

    /** O que impede gerar a cobrança (lista vazia = pode gerar). */
    public function pendencias(Cliente $cliente, string $competencia): array
    {
        $p = [];

        if ($this->valor($cliente) <= 0) {
            $p[] = 'sem valor do plano';
        }
        if (!$this->vencimento($cliente, $competencia)) {
            $p[] = 'sem dia de vencimento';
        }

        $doc = preg_replace('/\D/', '', (string) $cliente->cpf);
        if (!\App\Http\Controllers\DesbloqueioPublicoController::documentoValido($doc)) {
            $p[] = 'CPF/CNPJ inválido';
        }

        $meio = $this->meio($cliente);
        if ($meio === 'asaas') {
            if (!Asaas::ativo() || !Asaas::chave()) {
                $p[] = 'Asaas desativado';
            }
        } elseif (!BancoFactory::make($meio)->ativo()) {
            $p[] = BancoBoleto::BANCOS[$meio] . ' desativado';
        }

        return $p;
    }

    /**
     * Gera a cobrança do mês de um cliente.
     * @return array{status: string, mensagem: string, cobranca: mixed}
     *         status: gerada | existente | erro
     */
    public function gerar(Cliente $cliente, string $competencia): array
    {
        $competencia = self::normalizarCompetencia($competencia);

        try {
            $r = DB::transaction(function () use ($cliente, $competencia) {
                // Trava o cliente: duas execuções ao mesmo tempo não geram cobrança dupla.
                $cliente = Cliente::with('plano')->lockForUpdate()->findOrFail($cliente->id);

                $existente = $this->cobrancaDoMes($cliente, $competencia);

                if ($existente && !($existente instanceof BancoBoleto && $existente->status === 'ERROR')) {
                    return ['status' => 'existente', 'mensagem' => 'Já existe cobrança deste mês.', 'cobranca' => $existente];
                }

                if ($pend = $this->pendencias($cliente, $competencia)) {
                    throw new RuntimeException('Não gerada: ' . implode(', ', $pend) . '.');
                }

                $meio = $this->meio($cliente);
                $cobranca = $meio === 'asaas'
                    ? $this->gerarAsaas($cliente, $competencia)
                    : $this->gerarBanco($cliente, $competencia, $meio, $existente);

                if ($cobranca instanceof BancoBoleto && $cobranca->status === 'ERROR') {
                    Log::warning('Cobrança mensal ' . $competencia . ' cliente #' . $cliente->id . ': ' . $cobranca->erro);

                    return ['status' => 'erro', 'mensagem' => BancoBoleto::BANCOS[$cobranca->banco] . ': ' . $cobranca->erro, 'cobranca' => $cobranca];
                }

                return ['status' => 'gerada', 'mensagem' => 'Cobrança gerada.', 'cobranca' => $cobranca];
            });

            if ($r['status'] === 'gerada') {
                $zap = app(\App\Services\WhatsApp\WhatsAppService::class)->avisarCobranca($r['cobranca']);
                if ($zap) {
                    $r['mensagem'] .= $zap->status === 'erro' ? ' WhatsApp não enviado: ' . $zap->erro : ' Aviso enviado no WhatsApp.';
                }
            }

            return $r;
        } catch (Throwable $e) {
            Log::warning('Cobrança mensal ' . $competencia . ' cliente #' . $cliente->id . ': ' . $e->getMessage());

            return ['status' => 'erro', 'mensagem' => $e->getMessage(), 'cobranca' => null];
        }
    }

    /** Gera para todos os clientes Online que ainda não têm a cobrança do mês. */
    public function gerarTodos(string $competencia): array
    {
        $r = ['gerada' => 0, 'existente' => 0, 'erro' => 0, 'erros' => []];

        foreach ($this->clientesOnline() as $cliente) {
            $res = $this->gerar($cliente, $competencia);
            $r[$res['status']]++;

            if ($res['status'] === 'erro') {
                $r['erros'][] = $cliente->nome . ': ' . $res['mensagem'];
            }
        }

        return $r;
    }

    private function descricao(Cliente $cliente, string $competencia): string
    {
        return 'Mensalidade internet ' . substr($competencia, 4, 2) . '/' . substr($competencia, 0, 4) . ' - ' . $cliente->nome;
    }

    private function asaas()
    {
        return Http::withHeaders(['accept' => 'application/json', 'access_token' => Asaas::chave()])->timeout(30);
    }

    /** Número do cliente no Asaas; cadastra lá se ainda não tiver. */
    public function clienteNoAsaas(Cliente $cliente): string
    {
        if (!$cliente->asaas_customer_id) {
            $r = $this->asaas()->post(Asaas::url() . '/customers', [
                'name' => $cliente->nome,
                'cpfCnpj' => preg_replace('/\D/', '', (string) $cliente->cpf),
                'email' => $cliente->email,
                'mobilePhone' => preg_replace('/\D/', '', (string) $cliente->telefone),
                'postalCode' => preg_replace('/\D/', '', (string) $cliente->cep),
                'address' => $cliente->rua,
                'addressNumber' => $cliente->numero_casa,
                'province' => $cliente->bairro,
            ] + AsaasAvisos::camposCadastro());

            if (!$r->successful() || empty($r->json('id'))) {
                throw new RuntimeException('Asaas recusou o cadastro do cliente: ' . mb_substr($r->body(), 0, 300));
            }

            $cliente->asaas_customer_id = $r->json('id');
            $cliente->save();
            AsaasAvisos::aplicar($cliente->asaas_customer_id);
        }

        return $cliente->asaas_customer_id;
    }

    private function gerarAsaas(Cliente $cliente, string $competencia): AsaasCarne
    {
        $this->clienteNoAsaas($cliente);

        $valor = $this->valor($cliente);
        $venc = $this->vencimento($cliente, $competencia);

        // UNDEFINED = o cliente escolhe na fatura: PIX, boleto ou cartão.
        $r = $this->asaas()->post(Asaas::url() . '/payments', [
            'customer' => $cliente->asaas_customer_id,
            'billingType' => 'UNDEFINED',
            'value' => $valor,
            'dueDate' => $venc->format('Y-m-d'),
            'description' => $this->descricao($cliente, $competencia),
            'externalReference' => 'mensal-' . $cliente->id . '-' . $competencia,
        ] + Asaas::multaJuros());

        if (!$r->successful() || empty($r->json('id'))) {
            throw new RuntimeException('Asaas recusou a cobrança: ' . mb_substr($r->body(), 0, 300));
        }

        $p = $r->json();

        return AsaasCarne::create([
            'cliente_id' => $cliente->id,
            'asaas_customer_id' => $cliente->asaas_customer_id,
            'asaas_payment_id' => $p['id'],
            'asaas_installment_id' => null,
            'parcela' => 1,
            'quantidade_parcelas' => 1,
            'valor' => $p['value'] ?? $valor,
            'vencimento' => $p['dueDate'] ?? $venc->format('Y-m-d'),
            'status' => $p['status'] ?? 'PENDING',
            'boleto_url' => $p['bankSlipUrl'] ?? null,
            'invoice_url' => $p['invoiceUrl'] ?? null,
            'competencia_mensal' => $competencia,
        ]);
    }

    private function gerarBanco(Cliente $cliente, string $competencia, string $banco, ?BancoBoleto $comErro): BancoBoleto
    {
        $boleto = $comErro ?? BancoBoleto::create([
            'cliente_id' => $cliente->id,
            'banco' => $banco,
            'carne_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'parcela' => 1,
            'quantidade_parcelas' => 1,
            'valor' => $this->valor($cliente),
            'vencimento' => $this->vencimento($cliente, $competencia),
            'status' => 'PENDING',
            'competencia_mensal' => $competencia,
        ]);

        $boleto->seu_numero ??= str_pad((string) $boleto->id, 10, '0', STR_PAD_LEFT);

        try {
            $r = BancoFactory::make($boleto->banco)->registrar($boleto, $cliente);
        } catch (Throwable $e) {
            // Fica gravado como ERRO (não conta para bloqueio) para tentar de novo depois.
            $boleto->fill(['status' => 'ERROR', 'erro' => mb_substr($e->getMessage(), 0, 2000)])->save();

            return $boleto;
        }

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

        return $boleto;
    }
}
