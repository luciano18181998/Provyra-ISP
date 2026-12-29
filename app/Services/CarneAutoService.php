<?php

namespace App\Services;

use App\Http\Controllers\DesbloqueioPublicoController;
use App\Models\AsaasCarne;
use App\Models\BancoBoleto;
use App\Models\Cliente;
use App\Services\Bancos\Asaas;
use App\Services\Bancos\BancoFactory;
use App\Support\Ajustes;
use App\Support\Avisos;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Carnê automático: quando o carnê do cliente está acabando, cria o próximo no mesmo lugar (Asaas ou banco),
 * começando um mês depois da última parcela. Desligado até o dono ligar em Configurações.
 *
 * Nunca cria duas vezes: antes de falar com o Asaas/banco grava a tentativa em carne_avisos (etapa "auto",
 * única por cliente + última parcela). Só apaga essa marca se a recusa foi certa; se ficou na dúvida
 * (caiu no meio), não tenta de novo e pede para conferir.
 */
class CarneAutoService
{
    public const TZ = 'America/Sao_Paulo';
    private const ETAPA = 'auto';
    private const ABERTOS = ['PENDING', 'OVERDUE'];
    private const IGNORAR = ['CANCELED', 'CANCELLED', 'DELETED', 'ERROR', 'REFUNDED'];
    /** Carnê que acabou há mais tempo que isso pode ser de quem saiu: fica para criar à mão. */
    private const TOLERANCIA_DIAS = 10;
    /** Freio: no máximo tantos carnês por dia. */
    public const MAXIMO_POR_VEZ = 20;

    public static function config(): array
    {
        return [
            'ativo' => Ajustes::get('carne_auto', 'ativo') === '1',
            'parcelas' => max(2, min(24, (int) (Ajustes::get('carne_auto', 'parcelas') ?? 6))),
            'dias' => max(1, min(60, (int) (Ajustes::get('carne_auto', 'dias') ?? 10))),
            'valor' => Ajustes::get('carne_auto', 'valor') === 'cadastro' ? 'cadastro' : 'ultimo',
        ];
    }

    /** Quem está na vez, com o que seria criado e o motivo de não poder (null = pode criar). */
    public function lista(?Carbon $hoje = null): Collection
    {
        $cfg = self::config();
        $hoje = ($hoje ?? now(self::TZ))->copy()->startOfDay();

        return app(CarneAvisoService::class)->situacao($hoje, $cfg['dias'])
            ->filter(fn ($s) => $s->dias >= -self::TOLERANCIA_DIAS)
            ->map(function ($s) use ($cfg, $hoje) {
                $cliente = Cliente::find($s->cliente_id);
                $item = (object) [
                    'cliente' => $cliente,
                    'meio' => strtolower($s->ultima->origem),
                    'ultimo' => $s->ultima->venc,
                    'primeiro' => $s->ultima->venc->copy()->addMonthNoOverflow(),
                    'parcelas' => $cfg['parcelas'],
                    'valor' => round((float) ($cfg['valor'] === 'cadastro' ? $cliente->valor_plano : $s->ultima->valor), 2),
                ];
                $item->motivo = $this->motivo($item, $hoje);

                return $item;
            })->values();
    }

    private function motivo(object $i, Carbon $hoje): ?string
    {
        $c = $i->cliente;
        $aberta = fn ($q) => $q->where('cliente_id', $c->id)->whereIn('status', self::ABERTOS)->whereDate('vencimento', '<', $hoje->toDateString())->exists();

        return match (true) {
            in_array($c->forma_pagamento, ['Dinheiro', CobrancaMensalService::FORMA], true) => 'paga por "' . $c->forma_pagamento . '" (já tem mensalidade própria)',
            (bool) $c->bloqueado => 'está bloqueado',
            $aberta(AsaasCarne::query()) || $aberta(BancoBoleto::query()) => 'tem parcela vencida',
            $i->valor <= 0 => 'sem valor',
            !DesbloqueioPublicoController::documentoValido(preg_replace('/\D/', '', (string) $c->cpf)) => 'CPF/CNPJ inválido no cadastro',
            !$this->meioAtivo($i->meio) => 'o meio de cobrança (' . $i->meio . ') está desativado',
            $this->tentativa($i)->exists() => 'tentativa anterior ficou sem resposta: confira no Asaas/banco e crie à mão',
            BancoBoleto::where('cliente_id', $c->id)->where('status', 'ERROR')->whereDate('vencimento', '>', $i->ultimo->toDateString())->exists() => 'tem boleto novo com erro: veja em Boletos',
            default => null,
        };
    }

    private function meioAtivo(string $meio): bool
    {
        try {
            return $meio === 'asaas' ? (Asaas::ativo() && Asaas::chave()) : BancoFactory::make($meio)->ativo();
        } catch (Throwable) {
            return false;
        }
    }

    private function tentativa(object $i)
    {
        return DB::table('carne_avisos')->where('cliente_id', $i->cliente->id)
            ->where('ultimo_vencimento', $i->ultimo->toDateString())->where('etapa', self::ETAPA);
    }

    /** @return array{criados: int, erros: int, msg: string} */
    public function executar(): array
    {
        if (!self::config()['ativo']) {
            return ['criados' => 0, 'erros' => 0, 'msg' => 'Carnê automático desligado.'];
        }
        $trava = Cache::lock('carne-auto', 1800);
        if (!$trava->get()) {
            return ['criados' => 0, 'erros' => 0, 'msg' => 'Já está rodando.'];
        }

        $feitos = $erros = [];
        try {
            foreach ($this->lista()->whereNull('motivo')->take(self::MAXIMO_POR_VEZ) as $i) {
                try {
                    $this->criar($i);
                    $feitos[] = $i;
                } catch (Throwable $e) {
                    Log::error('Carnê automático cliente #' . $i->cliente->id . ': ' . $e->getMessage());
                    $erros[] = '• ' . $i->cliente->nome . ': ' . mb_substr($e->getMessage(), 0, 200);
                }
            }
        } finally {
            $trava->release();
        }

        $msg = count($feitos) . ' carnê(s) criado(s)' . ($erros ? ', ' . count($erros) . ' com erro' : '') . '.';
        if ($feitos || $erros) {
            [, $falhas] = Avisos::enviar('carne_criado', 'Carnê automático - ' . $msg, $this->texto($feitos, $erros));
            $msg .= $falhas ? ' Aviso: ' . implode(' | ', $falhas) : '';
        }

        return ['criados' => count($feitos), 'erros' => count($erros), 'msg' => $msg];
    }

    private function texto(array $feitos, array $erros): string
    {
        $l = [];
        if ($feitos) {
            $l[] = '✅ Carnê criado automaticamente (' . count($feitos) . ')';
            foreach ($feitos as $i) {
                $l[] = '• ' . $i->cliente->nome . ': ' . $i->parcelas . 'x de R$ ' . number_format($i->valor, 2, ',', '.')
                    . ', 1ª em ' . $i->primeiro->format('d/m/Y') . ' (' . ucfirst($i->meio) . ')';
            }
        }
        if ($erros) {
            $l[] = ($feitos ? "\n" : '') . '⚠️ Não consegui criar (' . count($erros) . ')';
            array_push($l, ...$erros);
        }

        return implode("\n", $l);
    }

    private function criar(object $i): void
    {
        $nova = DB::table('carne_avisos')->insertOrIgnore([
            'cliente_id' => $i->cliente->id, 'ultimo_vencimento' => $i->ultimo->toDateString(), 'etapa' => self::ETAPA,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if (!$nova) {
            throw new RuntimeException('já houve uma tentativa para este carnê.');
        }

        try {
            $i->meio === 'asaas' ? $this->criarAsaas($i) : $this->criarBanco($i);
        } catch (CarneRecusado $e) {
            $this->tentativa($i)->delete(); // recusa certa: nada foi criado, pode tentar amanhã

            throw $e;
        } catch (Throwable $e) {
            $this->tentativa($i)->update(['erro' => mb_substr($e->getMessage(), 0, 1000), 'updated_at' => now()]);

            throw new RuntimeException('ficou sem confirmação, não vou repetir. Confira no Asaas/banco antes de criar à mão. (' . $e->getMessage() . ')', 0, $e);
        }
    }

    private function criarAsaas(object $i): void
    {
        try {
            $customer = app(CobrancaMensalService::class)->clienteNoAsaas($i->cliente);
        } catch (Throwable $e) {
            throw new CarneRecusado($e->getMessage(), 0, $e); // ainda não pediu cobrança nenhuma
        }

        $http = fn () => Http::withHeaders(['accept' => 'application/json', 'access_token' => Asaas::chave()])->timeout(60);
        $r = $http()->post(Asaas::url() . '/payments', [
            'customer' => $customer,
            'billingType' => 'BOLETO',
            'installmentValue' => $i->valor,
            'installmentCount' => $i->parcelas,
            'dueDate' => $i->primeiro->toDateString(),
            'description' => 'Carnê Internet - ' . $i->cliente->nome,
            'externalReference' => 'carne-auto-' . $i->cliente->id . '-' . $i->ultimo->format('Ymd'),
        ] + Asaas::multaJuros());

        if ($r->clientError()) {
            throw new CarneRecusado('Asaas recusou: ' . ($r->json('errors.0.description') ?? 'HTTP ' . $r->status()));
        }
        $id = $r->json('installment');
        if (!$r->successful() || !$id) {
            throw new RuntimeException('Asaas respondeu HTTP ' . $r->status() . ' sem o número do carnê');
        }

        $p = $http()->retry(3, 2000, throw: false)->get(Asaas::url() . '/installments/' . $id . '/payments', ['limit' => 100]);
        $parcelas = $p->json('data') ?? [];
        if (!$p->successful() || count($parcelas) !== $i->parcelas) {
            throw new RuntimeException('carnê ' . $id . ' criado no Asaas, mas não consegui ler as parcelas');
        }
        usort($parcelas, fn ($a, $b) => strcmp($a['dueDate'] ?? '', $b['dueDate'] ?? ''));

        DB::transaction(function () use ($parcelas, $i, $customer, $id) {
            foreach ($parcelas as $n => $x) {
                AsaasCarne::create([
                    'cliente_id' => $i->cliente->id,
                    'asaas_customer_id' => $customer,
                    'asaas_payment_id' => $x['id'],
                    'asaas_installment_id' => $id,
                    'parcela' => $n + 1,
                    'quantidade_parcelas' => $i->parcelas,
                    'valor' => $x['value'] ?? $i->valor,
                    'vencimento' => $x['dueDate'],
                    'status' => $x['status'] ?? 'PENDING',
                    'boleto_url' => $x['bankSlipUrl'] ?? null,
                    'invoice_url' => $x['invoiceUrl'] ?? null,
                ]);
            }
        });
    }

    /** Igual ao "Novo carnê" da tela Boletos: parcela recusada fica gravada com erro, para tentar de novo lá. */
    private function criarBanco(object $i): void
    {
        $banco = BancoFactory::make($i->meio);
        $uuid = (string) Str::uuid();
        $erros = [];

        for ($n = 1; $n <= $i->parcelas; $n++) {
            $b = BancoBoleto::create([
                'cliente_id' => $i->cliente->id, 'banco' => $i->meio, 'carne_uuid' => $uuid,
                'parcela' => $n, 'quantidade_parcelas' => $i->parcelas, 'valor' => $i->valor,
                'vencimento' => $i->primeiro->copy()->addMonthsNoOverflow($n - 1), 'status' => 'PENDING',
            ]);
            $b->seu_numero = str_pad((string) $b->id, 10, '0', STR_PAD_LEFT);

            try {
                $r = $banco->registrar($b, $i->cliente);
                $b->fill([
                    'nosso_numero' => $r['nosso_numero'], 'id_externo' => $r['id_externo'], 'linha_digitavel' => $r['linha_digitavel'],
                    'codigo_barras' => $r['codigo_barras'], 'pix_copia_cola' => $r['pix_copia_cola'], 'resposta_banco' => $r['resposta'],
                ])->save();
            } catch (Throwable $e) {
                $b->fill(['status' => 'ERROR', 'erro' => mb_substr($e->getMessage(), 0, 2000)])->save();
                $erros[] = $e->getMessage();
            }
        }

        if ($erros) {
            throw new RuntimeException(count($erros) . ' de ' . $i->parcelas . ' parcela(s) com erro no banco, veja em Boletos: ' . $erros[0]);
        }
    }
}
