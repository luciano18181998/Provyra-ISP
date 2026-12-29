<?php

namespace App\Services;

use App\Models\AsaasCarne;
use App\Models\Cliente;
use App\Support\Ajustes;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mensalidade dos clientes com forma de pagamento "Dinheiro".
 *
 * Todo mês o sistema cria a mensalidade do cliente só aqui dentro (sem banco/Asaas),
 * na tabela asaas_carnes, sem asaas_payment_id e com competencia_mensal = AAAAMM.
 * Quando a equipe clica em "Recebi em dinheiro", a parcela vira RECEIVED e,
 * como qualquer pagamento, entra na fila da nota fiscal automática e desbloqueia o cliente.
 */
class MensalidadeDinheiroService
{
    public const FORMA = 'Dinheiro';
    private const IGNORAR = ['CANCELED', 'CANCELLED', 'DELETED', 'REFUNDED', 'ERROR'];

    public function __construct(private CobrancaMensalService $mensal)
    {
    }

    /** Configurações → bloquear quem paga em dinheiro? (padrão: não) */
    public static function bloquear(): bool
    {
        return Ajustes::get('cobranca', 'bloquear_dinheiro') === '1';
    }

    public static function ehDinheiro(?Cliente $c): bool
    {
        return $c && $c->forma_pagamento === self::FORMA;
    }

    public function clientes(): Collection
    {
        return Cliente::with(['plano', 'pppoe'])->where('forma_pagamento', self::FORMA)->orderBy('nome')->get();
    }

    public function doMes(Cliente $cliente, string $competencia): ?AsaasCarne
    {
        return AsaasCarne::where('cliente_id', $cliente->id)
            ->where('competencia_mensal', $competencia)
            ->whereNull('asaas_payment_id')
            ->whereNotIn('status', self::IGNORAR)
            ->orderByDesc('id')
            ->first();
    }

    /** Por que não dá para gerar (ou null se dá). */
    public function impedimento(Cliente $cliente, string $competencia): ?string
    {
        if ($this->mensal->valor($cliente) <= 0) {
            return 'sem valor do plano no cadastro';
        }
        if (!$this->mensal->vencimento($cliente, $competencia)) {
            return 'sem dia de vencimento no cadastro';
        }

        // Já tem parcela de carnê (Asaas ou banco) nesse mês: não cobra duas vezes
        $ini = \Carbon\Carbon::createFromFormat('Ymd', $competencia . '01')->startOfDay();
        $fim = $ini->copy()->endOfMonth();
        $temCarne = AsaasCarne::where('cliente_id', $cliente->id)->whereNotNull('asaas_payment_id')
                ->whereBetween('vencimento', [$ini, $fim])->whereNotIn('status', ['DELETED', 'CANCELED', 'REFUNDED'])->exists()
            || \App\Models\BancoBoleto::where('cliente_id', $cliente->id)
                ->whereBetween('vencimento', [$ini, $fim])->whereNotIn('status', ['CANCELED', 'ERROR'])->exists();
        if ($temCarne) {
            return 'já tem parcela de carnê neste mês';
        }

        return null;
    }

    /** Cria a mensalidade do mês (se ainda não existe). Retorna a parcela ou null. */
    public function gerar(Cliente $cliente, string $competencia): ?AsaasCarne
    {
        if (!self::ehDinheiro($cliente) || $this->impedimento($cliente, $competencia)) {
            return null;
        }

        return DB::transaction(function () use ($cliente, $competencia) {
            Cliente::whereKey($cliente->id)->lockForUpdate()->first();

            if ($existe = $this->doMes($cliente, $competencia)) {
                return $existe;
            }

            return AsaasCarne::create([
                'cliente_id' => $cliente->id,
                'parcela' => 1,
                'quantidade_parcelas' => 1,
                'valor' => $this->mensal->valor($cliente),
                'vencimento' => $this->mensal->vencimento($cliente, $competencia)->format('Y-m-d'),
                'status' => 'PENDING',
                'competencia_mensal' => $competencia,
            ]);
        });
    }

    /** @return array{0:int,1:int} geradas, puladas */
    public function gerarTodos(string $competencia): array
    {
        $geradas = 0;
        $puladas = 0;

        foreach ($this->clientes() as $c) {
            if ($this->doMes($c, $competencia)) {
                continue;
            }
            $this->gerar($c, $competencia) ? $geradas++ : $puladas++;
        }

        return [$geradas, $puladas];
    }

    /** "Recebi em dinheiro": marca como paga (a nota fiscal sai pela fila automática). */
    public function receber(AsaasCarne $parcela, ?int $usuarioId, string $usuarioNome, ?float $valor = null): ?string
    {
        if ($parcela->asaas_payment_id || !$parcela->competencia_mensal) {
            throw new \RuntimeException('Esta parcela não é uma mensalidade em dinheiro.');
        }
        if ($parcela->status === 'RECEIVED') {
            throw new \RuntimeException('Esta mensalidade já está paga.');
        }

        $agora = Carbon::now('America/Sao_Paulo');
        $parcela->status = 'RECEIVED';
        $parcela->data_pagamento = $agora;
        $parcela->valor_pago = $valor && $valor > 0 ? round($valor, 2) : $parcela->valor;
        $parcela->confirmado_por_id = $usuarioId;
        $parcela->confirmado_por_nome = $usuarioNome;
        $parcela->forma_confirmacao = 'Dinheiro';
        $parcela->confirmado_em = $agora;
        $parcela->save();

        return app(BloqueioService::class)->aposPagamento($parcela->cliente, $usuarioNome);
    }
}
