<?php

namespace App\Services;

use App\Models\AsaasCarne;
use App\Models\BancoBoleto;
use App\Models\BloqueioHistorico;
use App\Models\Cliente;
use App\Models\Configuracao;
use App\Services\Bancos\Asaas;
use App\Services\Bancos\BancoFactory;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RouterOS\Client;
use RouterOS\Query;
use RuntimeException;
use Throwable;

/**
 * Regras de bloqueio por falta de pagamento e desbloqueio de confiança.
 *
 * - Inadimplente: tem parcela (Asaas ou boleto bancário) em aberto vencida há
 *   mais dias do que o "dias_bloqueio" do cliente (ou o padrão de Configurações).
 * - Antes de bloquear, o status das parcelas é conferido na API (Asaas/banco).
 * - Bloquear: perfil do PPP secret na MikroTik vira o "Plano de Bloqueio".
 * - Desbloqueio de confiança: libera por N dias, até X vezes; zera quando paga.
 */
class BloqueioService
{
    /** Status do Asaas que significam "pago". */
    public const ASAAS_PAGO = ['RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH'];

    private ?Configuracao $config = null;

    public function config(): Configuracao
    {
        return $this->config ??= (Configuracao::first() ?? new Configuracao());
    }

    public function diasConfianca(): int
    {
        return max(1, (int) ($this->config()->dias_desbloqueio_confianca ?? 5));
    }

    public function limiteConfianca(): int
    {
        return (int) ($this->config()->limite_desbloqueio_confianca ?? 1);
    }

    public function emConfianca(Cliente $cliente): bool
    {
        return $cliente->confianca_ate && Carbon::parse($cliente->confianca_ate)->isFuture();
    }

    public function podeUsarConfianca(Cliente $cliente): bool
    {
        return $cliente->confianca_usos < $this->limiteConfianca();
    }

    /** Parcelas em aberto vencidas (antes da data limite, se informada). */
    public function parcelasVencidas(Cliente $cliente, ?Carbon $limite = null): Collection
    {
        $limite ??= today();

        $asaas = AsaasCarne::where('cliente_id', $cliente->id)
            ->whereIn('status', ['PENDING', 'OVERDUE'])
            ->whereDate('vencimento', '<', $limite)
            ->get();

        $bancos = BancoBoleto::where('cliente_id', $cliente->id)
            ->where('status', 'PENDING')
            ->whereDate('vencimento', '<', $limite)
            ->get();

        return $asaas->concat($bancos);
    }

    public function dataLimite(Cliente $cliente): ?Carbon
    {
        $dias = $cliente->diasParaBloqueio();

        return $dias === null ? null : today()->subDays($dias);
    }

    public function inadimplente(Cliente $cliente): bool
    {
        $limite = $this->dataLimite($cliente);

        return $limite !== null && $this->parcelasVencidas($cliente, $limite)->isNotEmpty();
    }

    /**
     * Confere na API se as parcelas vencidas já foram pagas e atualiza o sistema.
     * Lança exceção se não conseguir conferir (para não bloquear quem pode ter pago).
     */
    public function conferirPagamentos(Cliente $cliente, ?Carbon $limite = null): void
    {
        foreach ($this->parcelasVencidas($cliente, $limite) as $parcela) {
            if ($parcela instanceof AsaasCarne) {
                if (!$parcela->asaas_payment_id) {
                    continue;
                }

                $r = Http::withHeaders(['accept' => 'application/json', 'access_token' => Asaas::chave()])
                    ->timeout(20)
                    ->get(Asaas::url() . '/payments/' . $parcela->asaas_payment_id);

                if (!$r->successful()) {
                    throw new RuntimeException('Asaas não respondeu ao conferir a parcela #' . $parcela->id . ' (HTTP ' . $r->status() . ')');
                }

                $status = $r->json('status');
                $parcela->status = in_array($status, self::ASAAS_PAGO, true) ? 'RECEIVED' : ($status ?: $parcela->status);
                $parcela->data_pagamento = $r->json('paymentDate') ?? $parcela->data_pagamento;
                $parcela->valor_pago = $r->json('netValue') ?? $parcela->valor_pago;
                $parcela->save();
            } elseif ($parcela instanceof BancoBoleto && $parcela->nosso_numero) {
                $d = BancoFactory::make($parcela->banco)->consultar($parcela);
                $parcela->status = $d['status'];
                $parcela->data_pagamento = $d['data_pagamento'] ?? $parcela->data_pagamento;
                $parcela->valor_pago = $d['valor_pago'] ?? $parcela->valor_pago;
                $parcela->save();
            }
        }
    }

    /**
     * Verifica um cliente e bloqueia/desbloqueia se necessário.
     * Retorna a ação tomada (ou que seria tomada em simulação), ou null.
     */
    public function verificar(Cliente $cliente, bool $executar): ?string
    {
        // Sem PPPoE não há o que bloquear na RB (ex.: cliente importado ainda sem login)
        if (!$cliente->pppoe) {
            return null;
        }

        // Cliente que paga em dinheiro: só bloqueia se ligado em Configurações
        if (MensalidadeDinheiroService::ehDinheiro($cliente) && !MensalidadeDinheiroService::bloquear() && !$cliente->bloqueado) {
            return null;
        }

        $limite = $this->dataLimite($cliente);

        if ($limite === null) {
            return null;
        }

        $vencidas = $this->parcelasVencidas($cliente, $limite);

        if ($vencidas->isNotEmpty() && $executar) {
            // Confere no banco/Asaas antes de bloquear
            $this->conferirPagamentos($cliente, $limite);
            $vencidas = $this->parcelasVencidas($cliente, $limite);
        }

        if ($vencidas->isNotEmpty()) {
            if ($cliente->bloqueado || $this->emConfianca($cliente)) {
                return null;
            }

            $executar && $this->bloquear($cliente, $vencidas->count() . ' parcela(s) vencida(s)');

            return 'BLOQUEAR';
        }

        // Em dia: libera e zera o contador de confiança
        if ($cliente->bloqueado || $cliente->confianca_usos > 0 || $cliente->confianca_ate) {
            $estavaBloqueado = (bool) $cliente->bloqueado;
            $executar && $this->regularizado($cliente, 'Sistema');

            return $estavaBloqueado ? 'DESBLOQUEAR' : null;
        }

        return null;
    }

    /** Chamado quando um pagamento é confirmado: desbloqueia se ficou em dia. */
    public function aposPagamento(?Cliente $cliente, string $usuario = 'Sistema'): ?string
    {
        if (!$cliente || $this->parcelasVencidas($cliente, $this->dataLimite($cliente) ?? today())->isNotEmpty()) {
            return null;
        }

        $estavaBloqueado = (bool) $cliente->bloqueado;
        $this->regularizado($cliente, $usuario);

        return $estavaBloqueado ? 'Cliente desbloqueado automaticamente.' : null;
    }

    public function bloquear(Cliente $cliente, string $motivo, string $usuario = 'Sistema'): void
    {
        $perfil = $this->config()->plano_bloqueio;

        if (!$perfil) {
            throw new RuntimeException('Defina o "Plano de Bloqueio na RB" em Configurações.');
        }

        $anterior = $this->trocarPerfil($cliente, $perfil);

        $cliente->update([
            'bloqueado' => true,
            'bloqueado_em' => now(),
            // Não sobrescreve o perfil original se já estava no de bloqueio
            'perfil_anterior' => $anterior !== $perfil ? $anterior : $cliente->perfil_anterior,
        ]);

        $this->historico($cliente, 'bloqueio', $motivo, $usuario);
        app(\App\Services\WhatsApp\WhatsAppService::class)->avisar($cliente, 'bloqueio');
    }

    public function desbloqueioConfianca(Cliente $cliente, string $usuario): void
    {
        if (!$this->podeUsarConfianca($cliente)) {
            throw new RuntimeException('Limite de desbloqueios de confiança atingido (' . $this->limiteConfianca() . '). Só libera após o pagamento.');
        }

        $dias = $this->diasConfianca();
        $this->liberar($cliente, now()->addDays($dias));
        $cliente->increment('confianca_usos');

        $this->historico($cliente, 'confianca', "Liberado por {$dias} dias ({$cliente->confianca_usos}/{$this->limiteConfianca()})", $usuario);
    }

    /** Desbloqueio feito pelo Administrador/Financeiro, sem contar no limite. */
    public function desbloqueioManual(Cliente $cliente, int $dias, string $usuario): void
    {
        $this->liberar($cliente, now()->addDays(max(1, $dias)));
        $this->historico($cliente, 'desbloqueio_manual', "Liberado por {$dias} dias", $usuario);
    }

    private function regularizado(Cliente $cliente, string $usuario): void
    {
        if ($cliente->bloqueado) {
            $this->liberar($cliente, null);
            $this->historico($cliente, 'desbloqueio_pagamento', 'Parcelas em dia', $usuario);
        }

        $cliente->update(['confianca_usos' => 0, 'confianca_ate' => null]);
    }

    private function liberar(Cliente $cliente, ?Carbon $ate): void
    {
        $estavaBloqueado = (bool) $cliente->bloqueado;

        if ($cliente->bloqueado) {
            if (!$cliente->perfil_anterior) {
                throw new RuntimeException('Perfil anterior desconhecido; ajuste o perfil do PPPoE manualmente na RB.');
            }

            $this->trocarPerfil($cliente, $cliente->perfil_anterior);
        }

        $cliente->update([
            'bloqueado' => false,
            'bloqueado_em' => null,
            'confianca_ate' => $ate,
        ]);

        if ($estavaBloqueado) {
            app(\App\Services\WhatsApp\WhatsAppService::class)->avisar($cliente, 'desbloqueio');
        }
    }

    /** Troca o perfil do PPP secret e derruba a sessão. Retorna o perfil anterior. */
    private function trocarPerfil(Cliente $cliente, string $perfil): ?string
    {
        $pppoe = $cliente->pppoe;

        if (!$pppoe || !$pppoe->mikrotik) {
            throw new RuntimeException('Cliente sem PPPoE/MikroTik cadastrado.');
        }

        $rb = $pppoe->mikrotik;

        $client = new Client([
            'host' => $rb->ip,
            'user' => $rb->usuario,
            'pass' => $rb->senha,
            'port' => (int) $rb->porta,
        ]);

        $secret = $client->query((new Query('/ppp/secret/print'))->where('name', $pppoe->usuario))->read();

        if (empty($secret[0]['.id'])) {
            throw new RuntimeException("Usuário {$pppoe->usuario} não encontrado na RB {$rb->nome}.");
        }

        $anterior = $secret[0]['profile'] ?? null;

        // Confere a resposta: a RB recusa (ex.: perfil que não existe) sem gerar exceção
        PppoeRbService::ler($client, (new Query('/ppp/secret/set'))->equal('.id', $secret[0]['.id'])->equal('profile', $perfil));

        foreach ($client->query((new Query('/ppp/active/print'))->where('name', $pppoe->usuario))->read() as $ativo) {
            $client->query((new Query('/ppp/active/remove'))->equal('.id', $ativo['.id']))->read();
        }

        return $anterior;
    }

    private function historico(Cliente $cliente, string $acao, ?string $detalhe, string $usuario): void
    {
        BloqueioHistorico::create([
            'cliente_id' => $cliente->id,
            'acao' => $acao,
            'detalhe' => $detalhe,
            'usuario_nome' => $usuario,
        ]);

        Log::info("Bloqueio: {$acao} cliente #{$cliente->id} {$cliente->nome} - {$detalhe} ({$usuario})");
    }
}
