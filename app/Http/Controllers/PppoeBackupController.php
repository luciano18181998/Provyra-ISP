<?php

namespace App\Http\Controllers;

use App\Support\Lista;
use App\Models\Mikrotik;
use App\Models\PppoeBackup;
use App\Services\PppoeBackupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Backup / restauração de PPPoE das MikroTiks - somente Administrador. */
class PppoeBackupController extends Controller
{
    public function __construct(private PppoeBackupService $service)
    {
    }

    public function index()
    {
        $mikrotiks = Mikrotik::orderBy('nome')->get();
        $backups = PppoeBackup::orderByDesc('id')->limit(500)->get();
        $busca = Lista::busca();
        $nomesRb = $mikrotiks->pluck('nome', 'id');

        return view('pppoe_backups.index', [
            'mikrotiks' => $mikrotiks,
            'backups' => $backups, // completo: último backup de cada RB
            'lista' => Lista::paginar(Lista::filtrar($backups, $busca, fn ($b) => [$nomesRb[$b->mikrotik_id] ?? '', $b->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i')])),
            'busca' => $busca,
            'total' => $backups->count(),
        ]);
    }

    public function backup($mikrotikId)
    {
        $rb = Mikrotik::findOrFail($mikrotikId);

        try {
            $b = $this->service->fazerBackup($rb, 'manual', $this->usuario());
        } catch (Throwable $e) {
            return back()->with('error', "Backup da RB {$rb->nome} falhou: " . $e->getMessage());
        }

        return back()->with('success', "Backup da RB {$rb->nome}: {$b->qtd_secrets} usuários PPPoE e {$b->qtd_perfis} perfis.");
    }

    public function backupTodas()
    {
        $ok = [];
        $erros = [];

        foreach (Mikrotik::all() as $rb) {
            try {
                $b = $this->service->fazerBackup($rb, 'manual', $this->usuario());
                $ok[] = "{$rb->nome} ({$b->qtd_secrets})";
            } catch (Throwable $e) {
                $erros[] = "{$rb->nome}: " . $e->getMessage();
            }
        }

        $r = back();
        $ok && $r = $r->with('success', 'Backup feito: ' . implode(', ', $ok));
        $erros && $r = $r->with('error', 'Falharam: ' . implode(' | ', $erros));

        return $r;
    }

    public function download($id, string $formato)
    {
        abort_unless(in_array($formato, ['rsc', 'json'], true), 404);

        $backup = PppoeBackup::findOrFail($id);
        $dados = $this->service->ler($backup);
        $nome = 'pppoe_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $backup->mikrotik_nome) . '_' . $backup->created_at->format('Ymd_His') . '.' . $formato;

        Log::info("Backup PPPoE #{$backup->id} baixado ({$formato}) por " . $this->usuario());

        $conteudo = $formato === 'rsc'
            ? $this->service->gerarRsc($dados)
            : json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        return response($conteudo, 200, [
            'Content-Type' => $formato === 'rsc' ? 'text/plain; charset=utf-8' : 'application/json',
            'Content-Disposition' => 'attachment; filename="' . $nome . '"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function upload(Request $request)
    {
        $request->validate(['arquivo' => 'required|file|max:20480']);

        try {
            $dados = $this->service->validarJson(file_get_contents($request->file('arquivo')->getRealPath()));
            $b = $this->service->salvar($dados, null, 'upload', $this->usuario());
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('pppoe_backups.restaurar', $b->id)
            ->with('success', "Arquivo carregado: {$b->qtd_secrets} usuários. Escolha a RB de destino.");
    }

    /** Tela de restauração + prévia. */
    public function restaurar(Request $request, $id)
    {
        $backup = PppoeBackup::findOrFail($id);
        $mikrotiks = Mikrotik::orderBy('nome')->get();
        $plano = null;
        $destino = null;

        if ($request->filled('destino')) {
            $destino = Mikrotik::findOrFail($request->destino);

            try {
                $plano = $this->service->planejar($this->service->ler($backup), $destino, $request->boolean('sobrescrever'));
            } catch (Throwable $e) {
                return redirect()->route('pppoe_backups.restaurar', $backup->id)
                    ->with('error', "Não foi possível conectar na RB {$destino->nome}: " . $e->getMessage());
            }
        }

        return view('pppoe_backups.restaurar', compact('backup', 'mikrotiks', 'plano', 'destino'));
    }

    public function executar(Request $request, $id)
    {
        $request->validate([
            'destino' => 'required|exists:mikrotiks,id',
            'confirmacao' => 'required|in:RESTAURAR',
        ], ['confirmacao.in' => 'Digite RESTAURAR para confirmar.']);

        $backup = PppoeBackup::findOrFail($id);
        $destino = Mikrotik::findOrFail($request->destino);

        try {
            // Backup de segurança do destino antes de mexer
            $seguranca = $this->service->fazerBackup($destino, 'manual', $this->usuario() . ' (antes de restaurar)');

            // O plano é refeito aqui: nada do formulário é usado como dado da RB
            $dados = $this->service->ler($backup);
            $plano = $this->service->planejar($dados, $destino, $request->boolean('sobrescrever'));
            $res = $this->service->executar($plano, $destino);
        } catch (Throwable $e) {
            return back()->with('error', "Falha ao restaurar na RB {$destino->nome}: " . $e->getMessage());
        }

        $msg = "RB {$destino->nome}: {$res['perfis']} perfis criados, {$res['criados']} usuários criados, {$res['atualizados']} atualizados, " . count($plano['ignorar']) . ' já existiam. '
            . "Backup do destino antes da restauração: #{$seguranca->id}.";

        if ($request->boolean('atualizar_sistema')) {
            $usuarios = array_column($dados['secrets'], 'name');
            $sis = $this->service->atualizarSistema($usuarios, $destino);
            $msg .= " Sistema: {$sis['movidos']} PPPoE agora apontam para {$destino->nome}"
                . ($sis['sem_plano'] ? " ({$sis['sem_plano']} sem plano de mesmo nome nessa RB — ajuste em PPPoE)" : '') . '.';
        }

        Log::info("Backup PPPoE #{$backup->id} restaurado na RB {$destino->nome} por " . $this->usuario() . ': ' . $msg);

        $r = redirect()->route('pppoe_backups.index')->with('success', $msg);

        return $res['erros'] ? $r->with('error', count($res['erros']) . ' erro(s): ' . implode(' | ', array_slice($res['erros'], 0, 10))) : $r;
    }

    public function destroy($id)
    {
        $this->service->excluir(PppoeBackup::findOrFail($id));

        return back()->with('success', 'Backup excluído.');
    }

    private function usuario(): string
    {
        return auth()->user()->name ?? 'Sistema';
    }
}
