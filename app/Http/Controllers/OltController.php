<?php

namespace App\Http\Controllers;

use App\Models\Mikrotik;
use App\Models\Olt;
use App\Services\Olt\OltService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OltController extends Controller
{
    public function index()
    {
        return view('olts.index', ['olts' => Olt::with('mikrotik')->orderBy('nome')->get()]);
    }

    public function create()
    {
        return view('olts.form', ['olt' => new Olt([
            'marca' => 'cianet', 'snmp_versao' => '2c', 'snmp_porta' => 161,
            'cli_tipo' => 'nenhum', 'web_porta' => 80, 'vlan_base' => 100, 'ativo' => true,
            'sinal_fraco' => -26.00, 'sinal_ruim' => -26.30,
        ]), 'rbs' => Mikrotik::orderBy('nome')->get()]);
    }

    public function store(Request $request)
    {
        $olt = Olt::create($this->dados($request, null));

        return redirect()->route('olts.edit', $olt->id)
            ->with('success', 'OLT cadastrada. Use "Testar conexão" para conferir.');
    }

    public function edit(int $id)
    {
        return view('olts.form', ['olt' => Olt::findOrFail($id), 'rbs' => Mikrotik::orderBy('nome')->get()]);
    }

    public function update(Request $request, int $id)
    {
        $olt = Olt::findOrFail($id);
        $olt->update($this->dados($request, $olt));

        return redirect()->route('olts.edit', $olt->id)->with('success', 'OLT atualizada.');
    }

    public function destroy(int $id)
    {
        Olt::findOrFail($id)->delete();

        return redirect()->route('olts.index')->with('success', 'OLT removida do sistema (nada foi mexido na OLT).');
    }

    public function testar(int $id, OltService $service)
    {
        $olt = Olt::findOrFail($id);
        $r = $service->testar($olt);

        return redirect()->route('olts.edit', $olt->id)
            ->with($r['snmp']['ok'] ? 'success' : 'error', $r['snmp']['ok'] ? 'A OLT respondeu.' : 'A OLT não respondeu pelo SNMP. Veja o resultado abaixo.');
    }

    /** Lista das ONUs lidas da OLT (pelo SNMP, a cada 5 min), com sinal e cliente. */
    public function onus(Request $request, int $id)
    {
        $olt = Olt::findOrFail($id);
        $todas = \App\Models\OltOnu::with('cliente:id,nome')->where('olt_id', $olt->id)->orderBy('pon')->orderBy('onu')->get();
        $todas->each->setRelation('olt', $olt); // limites de sinal sem consultar a OLT 179 vezes

        // Mesmo serial em mais de uma PON: cadastro antigo que ficou na OLT
        $repetidos = $todas->groupBy('serial')->filter(fn ($g) => $g->count() > 1)->map(fn ($g) => $g->map(fn ($o) => 'PON ' . $o->pon . ' ONU ' . $o->onu)->all());

        $pon = $request->integer('pon') ?: null;
        $filtro = $request->input('filtro', 'todas');
        $busca = trim((string) $request->input('busca', ''));

        $lista = $todas->filter(function ($o) use ($pon, $filtro, $busca) {
            if ($pon && $o->pon !== $pon) return false;
            if ($filtro === 'online' && $o->status !== 'online') return false;
            if ($filtro === 'offline' && $o->status !== 'offline') return false;
            if ($filtro === 'sinal' && !in_array($o->qualidade(), ['fraco', 'ruim'], true)) return false;
            if ($filtro === 'sem_cliente' && $o->cliente_id) return false;
            if ($filtro === 'novas' && !$o->esperandoLiberar()) return false;
            if ($busca !== '' && stripos($o->serial . ' ' . ($o->cliente->nome ?? '') . ' ' . $o->modelo, $busca) === false) return false;
            return true;
        });

        return view('olts.onus', [
            'olt' => $olt,
            'lista' => $lista,
            'todas' => $todas,
            'repetidos' => $repetidos,
            'pon' => $pon,
            'filtro' => $filtro,
            'busca' => $busca,
            'clientes' => \App\Models\Cliente::orderBy('nome')->get(['id', 'nome']),
        ]);
    }

    public function atualizarOnus(int $id, \App\Services\Olt\OltService $service)
    {
        $olt = Olt::findOrFail($id);
        try {
            $r = $service->coletar($olt);
            return back()->with('success', "Lido agora: {$r['total']} ONU(s).");
        } catch (\Throwable $e) {
            return back()->with('error', 'Não consegui ler a OLT: ' . $e->getMessage());
        }
    }

    /** "Já liberei" (feito à mão na OLT): só tira o destaque de ONU nova no site. Nada é mexido na OLT. */
    public function liberada(int $id, int $onuId)
    {
        $onu = \App\Models\OltOnu::where('olt_id', $id)->findOrFail($onuId);
        $onu->update(['nova_ok_em' => now()]);

        return back()->with('success', "ONU {$onu->serial} marcada como liberada.");
    }

    /**
     * "Liberar na OLT": troca a ONU nova de lineprofile_0 para o perfil da PON (vlan10N) pelo painel web
     * da OLT (Apply + Save Config) e confere. Só Cianet, uma ONU por vez, só quando a pessoa clica.
     */
    public function liberarNaOlt(int $id, int $onuId)
    {
        $olt = Olt::findOrFail($id);
        $onu = \App\Models\OltOnu::where('olt_id', $olt->id)->findOrFail($onuId);

        if ($olt->marca !== 'cianet') {
            return back()->with('error', 'Liberar pelo site só existe para OLT Cianet.');
        }

        $trava = \Illuminate\Support\Facades\Cache::lock('olt-liberar-' . $olt->id, 60);
        if (!$trava->get()) {
            return back()->with('error', 'Já tem uma liberação em andamento nessa OLT. Espere um pouco.');
        }

        try {
            $msg = (new \App\Services\Olt\CianetWeb($olt))->liberar($onu);
            $onu->update(['nova_ok_em' => now()]);
            return back()->with('success', $msg);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("olt: falha ao liberar ONU {$onu->serial}: " . $e->getMessage());
            return back()->with('error', 'Não liberei: ' . $e->getMessage());
        } finally {
            $trava->release();
        }
    }

    /** Liga (ou desliga) a ONU a um cliente. Só no site: nada é mexido na OLT. */
    public function vincular(Request $request, int $id, int $onuId)
    {
        $onu = \App\Models\OltOnu::where('olt_id', $id)->findOrFail($onuId);
        $texto = trim((string) $request->input('cliente'));

        if ($texto === '') {
            $onu->update(['cliente_id' => null, 'vinculo_manual' => true]);
            return back()->with('success', "ONU {$onu->serial} sem cliente.");
        }

        $cliente = $this->clienteDoTexto($texto);
        if (is_string($cliente)) {
            return back()->with('error', $cliente);
        }

        $onu->update(['cliente_id' => $cliente->id, 'vinculo_manual' => true]);

        return back()->with('success', "ONU {$onu->serial} ligada a {$cliente->nome}.");
    }

    /** Cliente pelo que foi digitado: "número - nome", só o número ou só o nome. Texto = motivo de não ter achado. */
    private function clienteDoTexto(string $texto): \App\Models\Cliente|string
    {
        if (preg_match('/^(\d+)(\s*-.*)?$/su', $texto, $m)) {
            return \App\Models\Cliente::find((int) $m[1]) ?? "Não achei o cliente número {$m[1]}.";
        }

        // Sem diferença de acento, maiúscula ou espaço sobrando
        $limpo = fn ($t) => trim(preg_replace('/[^a-z0-9]+/', ' ', \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii((string) $t))));
        $busca = $limpo($texto);
        if ($busca === '') {
            return 'Digite o nome do cliente.';
        }

        $todos = \App\Models\Cliente::orderBy('nome')->get(['id', 'nome']);
        $achados = $todos->filter(fn ($c) => $limpo($c->nome) === $busca);
        if ($achados->isEmpty()) {
            $palavras = explode(' ', $busca);
            $achados = $todos->filter(fn ($c) => !array_diff($palavras, explode(' ', $limpo($c->nome))));
        }

        if ($achados->count() === 1) {
            return \App\Models\Cliente::find($achados->first()->id);
        }

        return $achados->isEmpty()
            ? "Não achei cliente com o nome \"{$texto}\"."
            : 'Tem mais de um cliente com esse nome: ' . $achados->take(5)->map(fn ($c) => $c->id . ' - ' . trim($c->nome))->implode('; ') . '. Digite o número dele.';
    }

    /** "Buscar ONUs novas": autofind por Telnet. Só consulta. Usa usuário e senha do cadastro da OLT. */
    public function telnetBuscar(int $id)
    {
        $olt = Olt::findOrFail($id);

        return $this->comTelnet($olt, function ($cianet) use ($olt) {
            $r = $cianet->buscar();
            $lista = array_map(fn ($o) => $o + ['posicao' => $r['livres'][$o['pon']] ?? null, 'outras' => $this->outrasPons($olt, $o['pon'], $o['serial'])], $r['onus']);

            return back()->with('telnet_onus', $lista)->with('telnet_resposta', mb_substr($r['resposta'], 0, 20000))
                ->with('success', $lista ? count($lista) . ' ONU(s) esperando na OLT.' : 'Nenhuma ONU esperando na OLT.');
        });
    }

    /** "Liberar": ont add por Telnet, na menor posição livre, conferindo antes e depois. Exige OLT_LIBERAR=true. */
    public function telnetLiberar(Request $request, int $id)
    {
        $olt = Olt::findOrFail($id);
        if (!config('olt.liberar')) {
            return back()->with('error', 'Liberar por Telnet ainda está travado: falta conferir a primeira resposta da OLT. Não conectei na OLT.');
        }

        $d = $request->validate(['pon' => 'required|integer|between:1,8', 'serial' => 'required|string|max:20', 'cliente' => 'nullable|string|max:255']);
        $pon = (int) $d['pon'];
        $serial = \App\Services\Olt\CianetTelnet::serial($d['serial']);
        if ($serial === null) {
            return back()->with('error', 'Serial inválido. Não conectei na OLT.');
        }
        $cliente = null;
        if (trim($d['cliente'] ?? '') !== '' && is_string($cliente = $this->clienteDoTexto(trim($d['cliente'])))) {
            return back()->with('error', $cliente . ' Não conectei na OLT.');
        }

        $quem = 'usuário ' . auth()->id() . ' (' . auth()->user()->name . ')';
        $onde = "{$olt->nome}: PON {$pon} serial {$serial}";

        return $this->comTelnet($olt, function ($cianet) use ($olt, $pon, $serial, $cliente, $quem, $onde) {
            \Illuminate\Support\Facades\Log::info("olt telnet: {$quem} pediu para liberar em {$onde}");
            $r = $cianet->liberar($pon, $serial, $olt->perfilDaPon($pon));
            \Illuminate\Support\Facades\Log::info("olt telnet: {$quem} liberou em {$onde} posição {$r['posicao']}" . ($r['salvo'] ? '' : ' (save SEM confirmação)'));

            $msg = "ONU {$serial} cadastrada na PON {$pon}, posição {$r['posicao']}, em {$olt->perfilDaPon($pon)}.";
            try {
                \App\Models\OltOnu::updateOrCreate(['olt_id' => $olt->id, 'pon' => $pon, 'onu' => $r['posicao']], [
                    'serial' => $serial, 'modelo' => null, 'status' => 'offline', 'distancia_m' => null,
                    'sinal_rx' => null, 'sinal_tx' => null, 'temperatura' => null, 'online_em' => null, 'offline_em' => null,
                    'cliente_id' => $cliente?->id, 'vinculo_manual' => (bool) $cliente,
                    'nova_em' => now(), 'nova_ok_em' => now(),
                ]);
                $msg .= $cliente ? " Ligada a {$cliente->nome}." : '';
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('olt telnet: ONU liberada, mas não gravei no site: ' . $e->getMessage());
                $msg .= ' Não consegui gravar no site: ligue ao cliente quando ela aparecer na lista.';
            }
            if ($outras = $this->outrasPons($olt, $pon, $serial)) {
                $msg .= ' Atenção: esse serial também está cadastrado na ' . implode(', ', $outras) . '.';
            }

            return $r['salvo']
                ? back()->with('success', $msg . ' Salva na OLT.')
                : back()->with('error', $msg . ' MAS a OLT não confirmou o save: salve pelo painel da OLT, senão ela se perde se a OLT reiniciar.')
                    ->with('telnet_resposta', mb_substr($r['resposta'], 0, 20000));
        });
    }

    /** "Excluir": ont delete por Telnet de uma posição, só offline, com o final do serial digitado; depois salva na OLT. */
    public function telnetExcluir(Request $request, int $id, int $onu, \App\Services\Olt\OltService $service)
    {
        $olt = Olt::findOrFail($id);
        $o = \App\Models\OltOnu::where('olt_id', $olt->id)->findOrFail($onu);
        $local = "PON {$o->pon}, posição {$o->onu}";

        // O serial vem da tela: se a posição trocou de ONU desde que a página abriu, para aqui
        if ($request->input('serial') !== $o->serial || strtoupper(trim((string) $request->input('confirma'))) !== substr($o->serial, -4)) {
            return back()->with('error', 'O final do serial não confere. Não conectei na OLT e nada foi excluído.');
        }

        return $this->comTelnet($olt, function ($cianet) use ($olt, $o, $local, $service) {
            // Leitura nova pelo SNMP (só leitura), para não confiar em status de minutos atrás
            for ($i = 1; !($agora = $o->fresh()) || !$agora->lida_em || $agora->lida_em->lt(now()->subMinute()); $i++) {
                if (!$agora) {
                    break; // a leitura mostrou que ela já saiu da OLT
                }
                try {
                    $service->coletar($olt);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("olt: leitura antes de excluir falhou ({$i}ª vez): " . $e->getMessage());
                    if ($i >= 2) {
                        return back()->with('error', 'A OLT não respondeu à leitura antes de excluir, então parei. Nada foi mudado. Espere 1 minuto e tente de novo.');
                    }
                    sleep(3);
                }
            }
            if (!$agora || $agora->serial !== $o->serial) {
                return back()->with('error', "A {$local} não tem mais essa ONU. Nada foi mudado.");
            }
            if ($agora->status !== 'offline') {
                return back()->with('error', "A ONU {$o->serial} ({$local}) está ONLINE. Só dá para excluir ONU offline: desligue ela antes. Nada foi mudado.");
            }

            $quem = 'usuário ' . auth()->id() . ' (' . auth()->user()->name . ')';
            $onde = "{$olt->nome}: {$local} serial {$o->serial}" . ($o->cliente_id ? " cliente {$o->cliente_id}" : '');
            \Illuminate\Support\Facades\Log::info("olt telnet: {$quem} pediu para excluir em {$onde}");
            $r = $cianet->excluir((int) $o->pon, (int) $o->onu, $o->serial);
            \Illuminate\Support\Facades\Log::info("olt telnet: {$quem} excluiu em {$onde}" . ($r['salvo'] ? '' : ' (save SEM confirmação)'));
            $agora->delete();

            $msg = "ONU {$o->serial} excluída da {$local}.";

            return $r['salvo']
                ? back()->with('success', $msg . ' Salvo na OLT.')
                : back()->with('error', $msg . ' MAS a OLT não confirmou o save: salve pelo painel da OLT, senão ela volta se a OLT reiniciar.')
                    ->with('telnet_resposta', mb_substr($r['resposta'], 0, 20000));
        });
    }

    /** Travas comuns do Telnet: chave geral, só Cianet, uma sessão por vez e pausa depois de login recusado ou queda. */
    private function comTelnet(Olt $olt, \Closure $acao)
    {
        if (!$olt->telnetLigado()) {
            return back()->with('error', 'O Telnet está desligado no cadastro desta OLT (ou ela não é Cianet GPON). Não conectei na OLT.');
        }
        $pausa = 'olt-telnet-pausa-' . $olt->id;
        if (\Illuminate\Support\Facades\Cache::has($pausa)) {
            return back()->with('error', 'A última tentativa por Telnet falhou no login ou caiu. Por segurança, espere 30 minutos. Não conectei na OLT.');
        }
        // a mesma trava do "Liberar na OLT" pela web: os dois nunca rodam juntos
        $trava = \Illuminate\Support\Facades\Cache::lock('olt-liberar-' . $olt->id, 120);
        if (!$trava->get()) {
            return back()->with('error', 'Já tem uma operação em andamento nessa OLT. Espere um pouco.');
        }

        ignore_user_abort(true); // fechar a página não pode cortar uma liberação no meio
        try {
            $sessao = new \App\Services\Olt\TelnetSessao(
                $olt->host, $olt->cli_porta ?: 23, (string) $olt->cli_usuario, (string) $olt->cli_senha, config('olt.senha_enable')
            );

            return $acao(new \App\Services\Olt\CianetTelnet($sessao));
        } catch (\App\Services\Olt\OltTelnetErro $e) {
            if ($e->pausar) {
                \Illuminate\Support\Facades\Cache::put($pausa, true, now()->addMinutes(30));
            }
            \Illuminate\Support\Facades\Log::warning("olt telnet: falha na {$olt->nome} (usuário " . auth()->id() . '): ' . $e->getMessage());

            return back()->with('error', $e->getMessage())->with('telnet_resposta', mb_substr($e->resposta, 0, 20000));
        } finally {
            $trava->release();
        }
    }

    /** Onde mais esse serial aparece na última leitura (só aviso). */
    private function outrasPons(Olt $olt, int $pon, string $serial): array
    {
        return \App\Models\OltOnu::where('olt_id', $olt->id)->where('serial', $serial)->where('pon', '!=', $pon)
            ->orderBy('pon')->get(['pon', 'onu'])->map(fn ($o) => "PON {$o->pon} ONU {$o->onu}")->all();
    }

    private function dados(Request $request, ?Olt $olt): array
    {
        $d = $request->validate([
            'nome' => 'required|string|max:80',
            'marca' => ['required', Rule::in(array_keys(Olt::MARCAS))],
            'host' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9.\-:]+$/'],
            'mikrotik_id' => 'nullable|exists:mikrotiks,id',
            'snmp_versao' => ['required', Rule::in(['1', '2c'])],
            'snmp_porta' => 'required|integer|between:1,65535',
            'snmp_community' => 'nullable|string|max:64',
            'cli_tipo' => ['required', Rule::in(array_keys(Olt::CLI_TIPOS))],
            'cli_porta' => 'nullable|integer|between:1,65535',
            'cli_usuario' => 'nullable|string|max:60',
            'cli_senha' => 'nullable|string|max:120',
            'web_porta' => 'nullable|integer|between:1,65535',
            'web_usuario' => 'nullable|string|max:60',
            'web_senha' => 'nullable|string|max:120',
            'vlan_base' => 'required|integer|between:0,4000',
            'sinal_fraco' => 'required|numeric|between:-40,0',
            'sinal_ruim' => 'required|numeric|between:-40,0|lte:sinal_fraco',
            'observacao' => 'nullable|string|max:2000',
        ], [
            'sinal_ruim.lte' => 'O limite de sinal ruim tem que ser igual ou pior (mais negativo) que o de sinal fraco.',
            'host.regex' => 'O IP/endereço só pode ter letras, números, ponto, hífen e dois-pontos.',
        ]);

        $d['ativo'] = $request->boolean('ativo');

        // Campo secreto em branco ao editar = manter o que já está salvo
        foreach (['snmp_community', 'cli_senha', 'web_senha'] as $campo) {
            if ($olt && ($d[$campo] ?? '') === '') {
                unset($d[$campo]);
            }
        }

        return $d;
    }
}
