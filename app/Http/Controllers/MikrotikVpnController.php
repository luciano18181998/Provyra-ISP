<?php

namespace App\Http\Controllers;

use App\Models\Mikrotik;
use App\Services\Vpn\VpnService;
use Illuminate\Http\Request;
use Throwable;

class MikrotikVpnController extends Controller
{
    public function __construct(private VpnService $wg)
    {
    }

    public function show($id)
    {
        $rb = Mikrotik::findOrFail($id);
        $instalado = $this->wg->instalado();
        $script = null;

        if ($instalado && $rb->vpn_tipo && $rb->vpn_pendente) {
            $p = $rb->vpn_pendente;
            $script = $this->wg->script($rb, $p['modo'], $p['usuario'], (string) $p['senha']);
        }

        return view('mikrotiks.vpn', [
            'rb' => $rb,
            'instalado' => $instalado,
            'servidor' => $instalado ? $this->wg->servidor() : null,
            'endpoint' => $this->wg->endpoint(),
            'script' => $script,
            'scriptRemover' => $rb->vpn_tipo ? $this->wg->scriptRemover($rb) : null,
            'redesPadrao' => VpnService::REDES_PADRAO,
            'tipos' => VpnService::TIPOS,
        ]);
    }

    public function gerar(Request $request, $id)
    {
        $rb = Mikrotik::findOrFail($id);
        $dados = $request->validate([
            'tipo' => 'required|in:' . implode(',', array_keys(VpnService::TIPOS)),
            'modo' => 'required|in:novo,existente',
            'usuario' => ['required', 'max:40', 'regex:/^[A-Za-z0-9_.\-]+$/'],
            'senha' => 'nullable|max:100',
            'redes' => 'nullable|max:250',
        ], ['usuario.regex' => 'Use só letras, números, ponto, traço e sublinhado no usuário.']);

        $redes = [];
        foreach (preg_split('/[\s,;]+/', (string) $dados['redes'], -1, PREG_SPLIT_NO_EMPTY) as $r) {
            if (!preg_match('#^(\d{1,3}(\.\d{1,3}){3})/(\d{1,2})$#', $r, $m) || ip2long($m[1]) === false || $m[3] < 8 || $m[3] > 32) {
                return back()->withInput()->with('error', "Rede inválida: $r (use o formato 10.64.0.0/10).");
            }
            $redes[] = $r;
        }

        $senha = $dados['senha'] ?? null;
        if ($dados['modo'] === 'existente' && ($senha === null || $senha === '')) {
            if ($dados['usuario'] !== $rb->usuario) {
                return back()->withInput()->with('error', 'Informe a senha do usuário ' . $dados['usuario'] . '.');
            }
            $senha = $rb->senha;
        }

        try {
            $this->wg->preparar($rb, $dados['tipo'], $dados['modo'], $dados['usuario'], $senha, implode(', ', $redes));
        } catch (Throwable $e) {
            return back()->withInput()->with('error', 'Não consegui preparar a VPN: ' . $e->getMessage());
        }

        return redirect()->route('mikrotiks.vpn', $rb->id)->with('success', 'Pronto! Agora copie o script e cole no terminal da RB.');
    }

    public function status($id)
    {
        try {
            return response()->json($this->wg->conferir(Mikrotik::findOrFail($id)));
        } catch (Throwable $e) {
            return response()->json(['estado' => 'erro', 'mensagem' => $e->getMessage()]);
        }
    }

    public function remover($id)
    {
        $rb = Mikrotik::findOrFail($id);

        try {
            $this->wg->remover($rb);
        } catch (Throwable $e) {
            return back()->with('error', 'Não consegui remover: ' . $e->getMessage());
        }

        return redirect()->route('mikrotiks.vpn', $rb->id)->with('success', 'VPN removida no servidor. O cadastro voltou para o IP ' . $rb->fresh()->ip . '. Confira usuário e senha da RB.');
    }
}
