<?php

namespace App\Http\Controllers;

use App\Models\AsaasCarne;
use App\Models\BancoConfiguracao;
use App\Services\BloqueioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Webhook de cobranças do Asaas (POST /webhook/asaas).
 *
 * Autenticação: cabeçalho "asaas-access-token" igual ao "Token de autenticação do
 * webhook" salvo em Administração → Bancos / APIs → Asaas (criptografado).
 *
 * Sempre responde 200 para eventos válidos, mesmo os ignorados, para o Asaas
 * não pausar a fila. Só responde 401 (token) e 500 (falha ao gravar, para o
 * Asaas reenviar depois).
 */
class AsaasWebhookController extends Controller
{
    /** Eventos que significam pagamento recebido. */
    public const PAGO = ['PAYMENT_RECEIVED', 'PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED_IN_CASH'];

    /** Eventos que só mudam o status: evento => status gravado (como o resto do app usa). */
    public const SO_STATUS = [
        'PAYMENT_OVERDUE' => 'OVERDUE',
        'PAYMENT_DELETED' => 'CANCELED',
        'PAYMENT_REFUNDED' => 'REFUNDED',
    ];

    public function receber(Request $request): JsonResponse
    {
        if (!$this->autenticado($request)) {
            return response()->json(['ok' => false, 'erro' => 'não autorizado'], 401);
        }

        $evento = (string) $request->input('event', '');
        $paymentId = (string) $request->input('payment.id', '');
        $ctx = ['evento' => $evento, 'payment' => $paymentId, 'evt' => (string) $request->input('id', '')];

        if (!in_array($evento, self::PAGO, true) && !isset(self::SO_STATUS[$evento])) {
            Log::info('Webhook Asaas: evento ignorado', $ctx);

            return $this->ok('evento ignorado');
        }

        if ($paymentId === '') {
            Log::warning('Webhook Asaas: evento sem payment.id', $ctx);

            return $this->ok('sem payment.id');
        }

        try {
            [$resultado, $carne] = DB::transaction(function () use ($request, $evento, $paymentId) {
                // Trava a linha: dois envios iguais ao mesmo tempo não baixam duas vezes
                $carne = AsaasCarne::where('asaas_payment_id', $paymentId)->lockForUpdate()->first();

                if (!$carne) {
                    return ['nao_encontrada', null];
                }

                return in_array($evento, self::PAGO, true)
                    ? [$this->baixar($carne, $evento, (array) $request->input('payment', [])), $carne]
                    : [$this->mudarStatus($carne, self::SO_STATUS[$evento]), $carne];
            });
        } catch (Throwable $e) {
            report($e);
            Log::error('Webhook Asaas: falha ao gravar', $ctx + ['erro' => $e->getMessage()]);

            return response()->json(['ok' => false, 'erro' => 'falha ao processar'], 500);
        }

        if ($resultado === 'nao_encontrada') {
            Log::info('Webhook Asaas: parcela não encontrada', $ctx);

            return $this->ok('parcela não encontrada');
        }

        Log::info('Webhook Asaas: ' . $resultado, $ctx + ['carne' => $carne->id]);

        // Só desbloqueia quando esta chamada mudou a parcela para paga (evento repetido não chega aqui)
        if ($resultado === 'baixada') {
            $this->desbloquearSePagou($carne);
        }

        return $this->ok($resultado);
    }

    private function autenticado(Request $request): bool
    {
        $esperado = (string) ((BancoConfiguracao::where('banco', 'asaas')->first()?->credenciais ?? [])['webhook_token'] ?? '');
        $recebido = (string) $request->header('asaas-access-token', '');

        if ($esperado === '') {
            Log::warning('Webhook Asaas recusado: token do webhook não configurado em Bancos / APIs', ['ip' => $request->ip()]);

            return false;
        }

        if ($recebido === '' || !hash_equals($esperado, $recebido)) {
            Log::warning('Webhook Asaas recusado: ' . ($recebido === '' ? 'sem cabeçalho asaas-access-token' : 'token inválido'), ['ip' => $request->ip()]);

            return false;
        }

        return true;
    }

    /** Marca a parcela como paga. Idempotente: se já estava paga, não mexe. (Usado também pelo asaas:conferir.) */
    public function baixar(AsaasCarne $carne, string $evento, array $p, string $origem = 'Asaas (webhook)'): string
    {
        if ($carne->status === 'RECEIVED') {
            return 'já estava paga';
        }

        $emDinheiro = $evento === 'PAYMENT_RECEIVED_IN_CASH';
        $agora = now('America/Sao_Paulo');

        $data = $p['paymentDate'] ?? $p['clientPaymentDate'] ?? $p['confirmedDate'] ?? null;
        $tipos = ['PIX' => 'PIX', 'BOLETO' => 'Boleto', 'CREDIT_CARD' => 'Cartão de crédito', 'DEBIT_CARD' => 'Cartão de débito'];

        $carne->status = 'RECEIVED'; // RECEIVED/CONFIRMED/RECEIVED_IN_CASH viram RECEIVED, como no resto do app
        $carne->data_pagamento = $data ?: $agora->format('Y-m-d H:i:s');
        // Igual ao "Atualizar status": valor líquido do Asaas; em dinheiro, o valor recebido
        $carne->valor_pago = $emDinheiro
            ? ($p['value'] ?? $carne->valor)
            : ($p['netValue'] ?? $p['value'] ?? $carne->valor_pago ?? $carne->valor);
        $carne->forma_confirmacao = $emDinheiro ? 'Dinheiro' : 'Asaas' . (isset($tipos[$p['billingType'] ?? '']) ? ' - ' . $tipos[$p['billingType']] : '');
        $carne->confirmado_por_nome = $origem;
        $carne->confirmado_em = $agora;
        $carne->save();

        return 'baixada';
    }

    /** Só troca o status. Não desfaz pagamento com evento atrasado/fora de ordem. */
    private function mudarStatus(AsaasCarne $carne, string $status): string
    {
        if ($carne->status === $status) {
            return 'status já era ' . $status;
        }

        // OVERDUE/DELETED chegando depois do pagamento não reabre a parcela; só estorno muda uma paga
        if ($carne->status === 'RECEIVED' && $status !== 'REFUNDED') {
            return 'ignorado: parcela paga não volta para ' . $status;
        }

        // Vencida só faz sentido para parcela em aberto
        if ($status === 'OVERDUE' && $carne->status !== 'PENDING') {
            return 'ignorado: parcela ' . $carne->status . ' não vira OVERDUE';
        }

        $anterior = $carne->status;
        $carne->status = $status;
        $carne->save();

        return "status {$anterior} → {$status}";
    }

    /** Mesmo gancho do AsaasCarneController: se o cliente ficou em dia, desbloqueia. */
    public function desbloquearSePagou(AsaasCarne $carne): void
    {
        try {
            $msg = app(BloqueioService::class)->aposPagamento($carne->cliente, 'Asaas (webhook)');

            if ($msg) {
                Log::info('Webhook Asaas: ' . $msg, ['carne' => $carne->id, 'cliente' => $carne->cliente_id]);
            }
        } catch (Throwable $e) {
            // A baixa já foi gravada; o bloqueio automático tenta de novo depois
            Log::warning('Webhook Asaas: pagamento baixado, mas não foi possível desbloquear na RB: ' . $e->getMessage(), ['carne' => $carne->id]);
        }
    }

    private function ok(string $msg): JsonResponse
    {
        return response()->json(['ok' => true, 'resultado' => $msg]);
    }
}
