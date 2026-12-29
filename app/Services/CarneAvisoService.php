<?php

namespace App\Services;

use App\Models\AsaasCarne;
use App\Models\BancoBoleto;
use App\Models\Cliente;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Avisa no grupo do Telegram e por e-mail quando o carnê de um cliente está acabando / acabou
 * (para gerar o carnê novo a tempo). Também calcula os números de atraso do painel.
 */
class CarneAvisoService
{
    public const TZ = 'America/Sao_Paulo';

    public static string $arquivo = 'avisos_carne.json';

    private const ABERTOS = ['PENDING', 'OVERDUE'];
    private const IGNORAR = ['CANCELED', 'CANCELLED', 'DELETED', 'ERROR', 'REFUNDED'];

    // ------------------------------------------------------------ configuração

    public static function config(): array
    {
        $c = [];
        $caminho = storage_path('app/' . self::$arquivo);
        if (is_file($caminho)) {
            $c = json_decode((string) file_get_contents($caminho), true) ?: [];
        }

        return [
            'ativo' => (bool) ($c['ativo'] ?? true),
            'dias' => max(0, min(90, (int) ($c['dias'] ?? 30))),
            'telegram' => (bool) ($c['telegram'] ?? true),
            'emails' => (string) ($c['emails'] ?? ''),
        ];
    }

    public static function salvarConfig(array $d): array
    {
        $emails = collect(preg_split('/[\s,;]+/', (string) ($d['emails'] ?? '')))->filter()
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique()->take(10)->implode(', ');
        $c = [
            'ativo' => !empty($d['ativo']),
            'dias' => max(0, min(90, (int) ($d['dias'] ?? 30))),
            'telegram' => !empty($d['telegram']),
            'emails' => $emails,
        ];
        $caminho = storage_path('app/' . self::$arquivo);
        file_put_contents($caminho, json_encode($c, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        @chmod($caminho, 0640);

        return $c;
    }

    public static function telegramConfigurado(): bool
    {
        return \App\Services\Telegram::configurado();
    }

    // ------------------------------------------------------------ carnês acabando

    /**
     * Clientes cujo último boleto em carnê (mais de 1 parcela) vence em até N dias ou já venceu.
     * Quem está na cobrança mensal (boleto de 1 parcela gerado todo mês) não entra.
     */
    public function situacao(?Carbon $hoje = null, ?int $ate = null): Collection
    {
        $ate ??= self::config()['dias'];
        $hoje = ($hoje ?? now(self::TZ))->copy()->startOfDay();

        $todas = $this->cobrancas()->groupBy('cliente_id');
        $res = collect();

        foreach ($todas as $clienteId => $lista) {
            $ultima = $lista->sortByDesc(fn ($c) => $c->venc->format('Ymd') . sprintf('%05d', $c->parcela))->first();
            if ((int) $ultima->quantidade_parcelas <= 1) {
                continue;
            }
            $dias = (int) $hoje->diffInDays($ultima->venc, false);
            if ($dias > $ate) {
                continue;
            }
            $res->push((object) [
                'cliente_id' => (int) $clienteId,
                'ultima' => $ultima,
                'dias' => $dias,
                'etapa' => $dias < 0 ? 'acabou' : 'acabando',
                'abertas' => $lista->filter(fn ($c) => in_array($c->status, self::ABERTOS, true))->count(),
            ]);
        }

        $clientes = Cliente::whereIn('id', $res->pluck('cliente_id'))->get(['id', 'nome', 'cpf', 'telefone'])->keyBy('id');

        return $res->map(function ($s) use ($clientes) {
            $s->cliente = $clientes[$s->cliente_id] ?? null;

            return $s;
        })->filter(fn ($s) => $s->cliente)->sortBy('dias')->values();
    }

    /** Todas as cobranças válidas (Asaas + bancos), num formato só. */
    private function cobrancas(): Collection
    {
        // Mensalidades mensais (Cobrança Online e Dinheiro) não são carnê: ficam fora do "carnê acabando"
        $a = AsaasCarne::whereNotIn('status', self::IGNORAR)->whereNull('competencia_mensal')->get(['id', 'cliente_id', 'parcela', 'quantidade_parcelas', 'valor', 'vencimento', 'status'])
            ->map(fn ($c) => $this->linha($c, 'Asaas'));
        $b = BancoBoleto::whereNotIn('status', self::IGNORAR)->whereNull('competencia_mensal')->get(['id', 'cliente_id', 'banco', 'parcela', 'quantidade_parcelas', 'valor', 'vencimento', 'status'])
            ->map(fn ($c) => $this->linha($c, ucfirst((string) $c->banco)));

        return $a->concat($b)->filter(fn ($c) => $c->cliente_id && $c->venc);
    }

    private function linha($c, string $origem): object
    {
        $v = $c->getRawOriginal('vencimento');

        return (object) [
            'cliente_id' => $c->cliente_id, 'parcela' => (int) $c->parcela, 'quantidade_parcelas' => (int) $c->quantidade_parcelas,
            'valor' => (float) $c->valor, 'status' => $c->status, 'origem' => $origem,
            'venc' => $v ? Carbon::parse(substr($v, 0, 10), self::TZ)->startOfDay() : null,
        ];
    }

    /** Manda os avisos novos (um resumo só por execução). */
    public function avisar(bool $forcarTeste = false): array
    {
        $cfg = self::config();
        if (!$cfg['ativo'] && !$forcarTeste) {
            return ['novos' => 0, 'msg' => 'Avisos desligados.'];
        }

        $novos = $this->situacao()->filter(function ($s) {
            $ja = DB::table('carne_avisos')->where('cliente_id', $s->cliente_id)->where('ultimo_vencimento', $s->ultima->venc->toDateString())
                ->whereIn('etapa', ['acabando', 'acabou']); // "auto" é a marca do carnê automático

            // "acabando" não manda se o "acabou" do mesmo carnê já foi
            return $s->etapa === 'acabou' ? !(clone $ja)->where('etapa', 'acabou')->exists() : !(clone $ja)->exists();
        })->values();

        if ($novos->isEmpty()) {
            return ['novos' => 0, 'msg' => 'Nenhum carnê novo acabando.'];
        }

        $texto = $this->texto($novos);
        [$canais, $erros] = $this->enviar('Carnês acabando - ' . $novos->count() . ' cliente(s)', $texto);

        if ($canais) {
            $agora = now();
            foreach ($novos as $s) {
                DB::table('carne_avisos')->insertOrIgnore([
                    'cliente_id' => $s->cliente_id, 'ultimo_vencimento' => $s->ultima->venc->toDateString(), 'etapa' => $s->etapa,
                    'canais' => implode(',', $canais), 'erro' => $erros ? implode(' | ', $erros) : null, 'created_at' => $agora, 'updated_at' => $agora,
                ]);
            }
        }

        return ['novos' => $novos->count(), 'canais' => $canais, 'erros' => $erros,
            'msg' => $novos->count() . ' aviso(s)' . ($canais ? ' enviados por ' . implode(' e ', $canais) : ' NÃO enviados') . ($erros ? ' — ' . implode(' | ', $erros) : '')];
    }

    public function texto(Collection $lista): string
    {
        $dinheiro = fn ($v) => 'R$ ' . number_format($v, 2, ',', '.');
        $l = ['📄 Carnês acabando — gerar carnê novo', ''];

        foreach ($lista as $s) {
            $u = $s->ultima;
            $quando = $s->dias < 0 ? 'ACABOU: última parcela venceu em ' . $u->venc->format('d/m/Y') . ' (há ' . abs($s->dias) . ' dia' . (abs($s->dias) === 1 ? '' : 's') . ')'
                : ($s->dias === 0 ? 'última parcela vence HOJE' : 'última parcela vence em ' . $u->venc->format('d/m/Y') . ' (faltam ' . $s->dias . ' dia' . ($s->dias === 1 ? '' : 's') . ')');
            $l[] = '• ' . $s->cliente->nome . ($s->cliente->cpf ? ' (' . $s->cliente->cpf . ')' : '');
            $l[] = '  ' . $quando . ' — parcela ' . $u->parcela . '/' . $u->quantidade_parcelas . ', ' . $dinheiro($u->valor) . ', ' . $u->origem
                . ($s->abertas ? ' — ' . $s->abertas . ' parcela(s) em aberto' : '');
        }
        $l[] = '';
        $l[] = 'Painel: ' . route('admin.dashboard');

        return implode("\n", $l);
    }

    /** @return array{0: string[], 1: string[]} canais que deram certo, erros */
    public function enviar(string $assunto, string $texto): array
    {
        return \App\Support\Avisos::enviar('carne_acabando', $assunto, $texto);
    }

    // ------------------------------------------------------------ painel: atrasos

    /** Cobranças em aberto vencidas: total, por mês de vencimento e a vencer no mês. */
    public function atrasos(?Carbon $hoje = null): array
    {
        $hoje = ($hoje ?? now(self::TZ))->copy()->startOfDay();
        $todas = $this->cobrancas()->filter(fn ($c) => in_array($c->status, self::ABERTOS, true));

        $vencidas = $todas->filter(fn ($c) => $c->venc->lt($hoje));
        $porMes = $vencidas->groupBy(fn ($c) => $c->venc->format('Y-m'))->sortKeysDesc()
            ->map(fn ($g, $m) => ['mes' => Carbon::createFromFormat('!Y-m', $m)->format('m/Y'), 'qtd' => $g->count(), 'valor' => $g->sum('valor'), 'clientes' => $g->pluck('cliente_id')->unique()->count()])
            ->values();

        $aVencer = $todas->filter(fn ($c) => $c->venc->gte($hoje) && $c->venc->lte($hoje->copy()->endOfMonth()));

        return [
            'qtd' => $vencidas->count(),
            'valor' => $vencidas->sum('valor'),
            'clientes' => $vencidas->pluck('cliente_id')->unique()->count(),
            'mais_antigo' => $vencidas->min(fn ($c) => $c->venc),
            'por_mes' => $porMes,
            'a_vencer_qtd' => $aVencer->count(),
            'a_vencer_valor' => $aVencer->sum('valor'),
        ];
    }
}
