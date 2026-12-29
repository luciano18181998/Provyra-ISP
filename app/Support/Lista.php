<?php

namespace App\Support;

use App\Models\Cliente;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Busca e paginação (1 2 3 ...) para listas montadas em memória. */
class Lista
{
    public static function paginar(Collection $itens, int $porPagina = 15, string $nomePagina = 'page'): LengthAwarePaginator
    {
        $pagina = max(1, (int) request()->query($nomePagina, 1));
        $ultima = max(1, (int) ceil($itens->count() / $porPagina));
        $pagina = min($pagina, $ultima);

        return (new LengthAwarePaginator(
            $itens->forPage($pagina, $porPagina),
            $itens->count(),
            $porPagina,
            $pagina,
            ['path' => request()->url(), 'pageName' => $nomePagina]
        ))->withQueryString();
    }

    /**
     * Situação de um carnê pelos status das parcelas:
     * 'atraso' (tem parcela vencida), 'em_dia' (tem parcela a vencer e nenhuma vencida) ou 'quitado'.
     */
    public static function situacaoCarne(iterable $status): string
    {
        $s = collect($status);
        if ($s->contains('OVERDUE')) {
            return 'atraso';
        }

        return $s->contains('PENDING') ? 'em_dia' : 'quitado';
    }

    /** Monta os cartões Todos / Em dia / Em atraso / Quitados (contados depois da busca). */
    public static function cartoesCarne(Collection $situacoes, Collection $vencido): array
    {
        $n = $situacoes->countBy();

        return [
            '' => ['rotulo' => 'Todos', 'cor' => '#64748b', 'qtd' => $situacoes->count(), 'dica' => 'carnês'],
            'em_dia' => ['rotulo' => 'Em dia', 'cor' => '#2563eb', 'qtd' => $n['em_dia'] ?? 0, 'dica' => 'parcelas a vencer'],
            'vencidas' => ['rotulo' => 'Em atraso', 'cor' => '#dc2626', 'qtd' => $n['atraso'] ?? 0,
                'dica' => 'R$ ' . number_format((float) $vencido->sum(), 2, ',', '.') . ' vencido'],
            'quitado' => ['rotulo' => 'Quitados', 'cor' => '#16a34a', 'qtd' => $n['quitado'] ?? 0, 'dica' => 'tudo pago'],
        ];
    }

    /** O cliente bate com a busca? (nome, e-mail ou números do CPF/telefone) */
    public static function clienteBate(?Cliente $c, string $busca): bool
    {
        if ($busca === '') {
            return true;
        }
        if (!$c) {
            return false;
        }

        $texto = mb_strtolower($busca);
        if (str_contains(mb_strtolower((string) $c->nome), $texto) || str_contains(mb_strtolower((string) $c->email), $texto)) {
            return true;
        }

        $d = preg_replace('/\D/', '', $busca);

        if (strlen($d) >= 3 && (
            str_contains(preg_replace('/\D/', '', (string) $c->cpf), $d)
            || str_contains(preg_replace('/\D/', '', (string) $c->telefone), $d)
        )) {
            return true;
        }

        // Usuário PPPoE (só consulta se o resto não bateu)
        $usuario = $c->relationLoaded('pppoe') ? optional($c->pppoe)->usuario : \App\Models\Pppoe::where('cliente_id', $c->id)->value('usuario');

        return $usuario !== null && str_contains(mb_strtolower((string) $usuario), $texto);
    }

    /**
     * Filtra por texto em qualquer campo do registro (e nos campos extras dados).
     * Senhas, tokens e chaves nunca entram na busca.
     */
    public static function filtrar(Collection $itens, string $busca, ?callable $extras = null): Collection
    {
        if ($busca === '') {
            return $itens->values();
        }

        $texto = mb_strtolower($busca);
        $digitos = preg_replace('/\D/', '', $busca);

        return $itens->filter(function ($item) use ($texto, $digitos, $extras) {
            $valores = [];
            $attrs = $item instanceof \Illuminate\Database\Eloquent\Model ? $item->getAttributes() : (array) $item;
            foreach ($attrs as $k => $v) {
                if (is_scalar($v) && !preg_match('/senha|password|token|secret|chave_privada|remember/i', (string) $k)) {
                    $valores[] = (string) $v;
                }
            }
            foreach ($extras ? (array) $extras($item) : [] as $v) {
                $valores[] = (string) $v;
            }

            foreach ($valores as $v) {
                if (str_contains(mb_strtolower($v), $texto)) {
                    return true;
                }
                if (strlen($digitos) >= 3 && str_contains(preg_replace('/\D/', '', $v), $digitos)) {
                    return true;
                }
            }

            return false;
        })->values();
    }

    public static function busca(): string
    {
        return mb_substr(trim((string) request()->query('busca', '')), 0, 100);
    }
}
