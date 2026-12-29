<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Cto;

class MapaController extends Controller
{
    public function index()
    {
        $admin = (auth()->user()->nivel ?? '') === 'Administrador';

        $ctos = Cto::with('pppoes.cliente')->orderBy('nome')->get();

        $listaCtos = $ctos->map(function (Cto $cto) use ($admin) {
            $lat = self::num($cto->latitude, 90);
            $lng = self::num($cto->longitude, 180);
            $portas = (int) $cto->portas;
            $ocupadas = $cto->pppoes->count();

            return [
                'id' => $cto->id,
                'nome' => (string) $cto->nome,
                'lat' => $lat,
                'lng' => $lng,
                'portas' => $portas,
                'ocupadas' => $ocupadas,
                'livres' => $portas > 0 ? max(0, $portas - $ocupadas) : null,
                'online' => $cto->pppoes->where('status', 'Online')->count(),
                'clientes' => $cto->pppoes->sortBy(fn ($p) => (int) $p->porta_cto)->map(fn ($p) => [
                    'porta' => $p->porta_cto,
                    'nome' => optional($p->cliente)->nome ?? $p->usuario,
                    'online' => $p->status === 'Online',
                    'cliente_id' => $p->cliente_id,
                ])->values(),
                'editar' => $admin ? route('ctos.edit', $cto->id) : null,
            ];
        })->values();

        $coordCto = $listaCtos->keyBy('id');

        $todos = Cliente::with('pppoe')->orderBy('nome')->get();

        $listaClientes = $todos->map(function (Cliente $c) use ($coordCto) {
            [$lat, $lng] = self::coordenadas($c->localizacao);
            if ($lat === null) {
                return null;
            }
            $p = $c->pppoe;
            $cto = $p && $p->cto_id ? $coordCto->get($p->cto_id) : null;

            return [
                'id' => $c->id,
                'nome' => (string) $c->nome,
                'lat' => $lat,
                'lng' => $lng,
                'situacao' => !$p ? 'sem' : ($p->status === 'Online' ? 'online' : 'offline'),
                'bloqueado' => (bool) $c->bloqueado,
                'telefone' => (string) $c->telefone,
                'endereco' => trim(implode(', ', array_filter([$c->rua, $c->numero_casa, $c->bairro]))),
                'pppoe' => $p->usuario ?? null,
                'cto' => $cto ? ['nome' => $cto['nome'], 'lat' => $cto['lat'], 'lng' => $cto['lng'], 'porta' => $p->porta_cto] : null,
                'editar' => route('clientes.edit', $c->id),
            ];
        })->filter()->values();

        $semLocalizacao = $todos->count() - $listaClientes->count();
        $ctosSemCoordenada = $listaCtos->whereNull('lat')->count();

        return view('mapa.index', [
            'ctos' => $listaCtos->whereNotNull('lat')->values(),
            'clientes' => $listaClientes,
            'semLocalizacao' => $semLocalizacao,
            'ctosSemCoordenada' => $ctosSemCoordenada,
        ]);
    }

    /** Aceita "-17.49, -39.43", "-17,49 -39,43" e com espaços. */
    private static function coordenadas(?string $txt): array
    {
        $txt = trim((string) $txt);
        if ($txt === '') {
            return [null, null];
        }
        if (preg_match('/^\s*(-?\d{1,3}(?:[.,]\d+)?)\s*[,;\s]\s*(-?\d{1,3}(?:[.,]\d+)?)\s*$/', $txt, $m)) {
            $lat = self::num($m[1], 90);
            $lng = self::num($m[2], 180);

            return $lat !== null && $lng !== null ? [$lat, $lng] : [null, null];
        }

        return [null, null];
    }

    private static function num($v, int $limite): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        $f = (float) str_replace(',', '.', (string) $v);

        return is_finite($f) && abs($f) <= $limite && $f != 0.0 ? round($f, 7) : null;
    }
}
