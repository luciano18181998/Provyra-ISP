<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Pppoe;
use App\Services\BloqueioService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Página pública /desbloquear: o próprio cliente faz o desbloqueio de confiança
 * informando o CPF/CNPJ ou o usuário PPPoE.
 */
class DesbloqueioPublicoController extends Controller
{
    public function index(BloqueioService $service)
    {
        return view('desbloqueio.publico', [
            'config' => $service->config(),
            'resultado' => null,
        ]);
    }

    public function desbloquear(Request $request, BloqueioService $service)
    {
        $request->validate(['identificacao' => 'required|string|max:60']);

        $config = $service->config();
        $view = fn (array $resultado) => view('desbloqueio.publico', ['config' => $config, 'resultado' => $resultado]);

        if (!$config->desbloqueio_site) {
            return $view(['tipo' => 'erro', 'msg' => 'O desbloqueio pelo site está desativado. Fale com a gente pelo WhatsApp.']);
        }

        if (!\App\Services\Turnstile::conferePagina('desbloqueio', $request)) {
            return back()->withInput($request->only('identificacao'))->withErrors(['identificacao' => \App\Services\Turnstile::MSG]);
        }

        $cliente = $this->buscarCliente(trim($request->identificacao));

        if (!$cliente) {
            return $view(['tipo' => 'erro', 'msg' => 'Não encontramos o cadastro. Confira o CPF ou tente pelo seu usuário PPPoE (está no contrato ou fale com o suporte).']);
        }

        $nome = explode(' ', trim($cliente->nome))[0];
        // Faturas NÃO são mostradas aqui (só o CPF não basta): ficam na Segunda via, que pede 2 dados
        $base = ['nome' => $nome];

        if (!$cliente->bloqueado) {
            if ($service->emConfianca($cliente)) {
                return $view($base + ['tipo' => 'info', 'msg' => "Olá, {$nome}! Sua internet já está liberada até " . $cliente->confianca_ate->timezone('America/Sao_Paulo')->format('d/m/Y \à\s H:i') . '.']);
            }

            return $view($base + ['tipo' => 'info', 'msg' => "Olá, {$nome}! Sua conexão não está bloqueada. Se estiver sem internet, desligue o roteador da tomada por 1 minuto e ligue de novo. Se continuar, fale com o suporte."]);
        }

        if (!$service->podeUsarConfianca($cliente)) {
            return $view($base + ['tipo' => 'erro', 'msg' => "{$nome}, você já usou o desbloqueio de confiança. Para liberar a internet, pague suas faturas pela Segunda via (botão abaixo). Depois de pago, a liberação é automática."]);
        }

        try {
            $service->desbloqueioConfianca($cliente, 'Cliente pelo site (IP ' . $request->ip() . ')');
        } catch (Throwable $e) {
            Log::error('Desbloqueio pelo site falhou, cliente #' . $cliente->id . ': ' . $e->getMessage());

            return $view($base + ['tipo' => 'erro', 'msg' => 'Não conseguimos liberar agora. Tente de novo em alguns minutos ou fale com o suporte.']);
        }

        return $view($base + [
            'tipo' => 'sucesso',
            'msg' => "Pronto, {$nome}! Sua internet foi liberada até " . $cliente->confianca_ate->timezone('America/Sao_Paulo')->format('d/m/Y \à\s H:i') . '. Se não voltar em 2 minutos, desligue e ligue o roteador. Lembre de pagar até essa data para não ser bloqueado de novo.',
        ]);
    }

    private function buscarCliente(string $id): ?Cliente
    {
        $digitos = preg_replace('/\D/', '', $id);

        // Só busca por CPF/CNPJ válido (evita CPFs provisórios como 000.000.000-00)
        if (self::documentoValido($digitos)) {
            $clientes = Cliente::whereRaw(
                "REPLACE(REPLACE(REPLACE(REPLACE(cpf, '.', ''), '-', ''), '/', ''), ' ', '') = ?",
                [$digitos]
            )->with('pppoe.mikrotik')->limit(2)->get();

            // Mesmo CPF em mais de um cadastro: exige o usuário PPPoE
            if ($clientes->count() === 1) {
                return $clientes->first();
            }
        }

        $pppoe = Pppoe::where('usuario', $id)->first();

        return $pppoe ? Cliente::with('pppoe.mikrotik')->find($pppoe->cliente_id) : null;
    }

    public static function documentoValido(string $d): bool
    {
        if (preg_match('/^(\d)\1*$/', $d)) {
            return false; // 000..., 111...
        }

        if (strlen($d) === 11) {
            for ($t = 9; $t < 11; $t++) {
                $soma = 0;
                for ($i = 0; $i < $t; $i++) {
                    $soma += (int) $d[$i] * (($t + 1) - $i);
                }
                if ((int) $d[$t] !== ((10 * $soma) % 11) % 10) {
                    return false;
                }
            }

            return true;
        }

        if (strlen($d) === 14) {
            foreach ([12, 13] as $t) {
                $pesos = $t === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
                $soma = 0;
                foreach ($pesos as $i => $peso) {
                    $soma += (int) $d[$i] * $peso;
                }
                $resto = $soma % 11;
                if ((int) $d[$t] !== ($resto < 2 ? 0 : 11 - $resto)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }
}
