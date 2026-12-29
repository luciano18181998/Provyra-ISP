<?php

namespace App\Observers;

use App\Services\NFCom\NotaAutomaticaService;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Quando uma parcela (AsaasCarne ou BancoBoleto) passa a RECEIVED (ou RECEIVED_IN_CASH), por qualquer
 * caminho (webhook, "Atualizar status", "Recebi em dinheiro", conferência do bloqueio),
 * coloca na fila da nota automática. Só grava na fila; nunca atrapalha o pagamento.
 */
class PagamentoRecebidoObserver
{
    public function saved(Model $parcela): void
    {
        if (!in_array($parcela->status, NotaAutomaticaService::PAGO, true)) {
            return;
        }

        if (!$parcela->wasRecentlyCreated && !$parcela->wasChanged('status')) {
            return;
        }

        try {
            app(NotaAutomaticaService::class)->enfileirar($parcela);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
