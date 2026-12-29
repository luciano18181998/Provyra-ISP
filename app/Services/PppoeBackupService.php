<?php

namespace App\Services;

use App\Models\Mikrotik;
use App\Models\Pppoe;
use App\Models\PppoeBackup;
use App\Models\RBPlano;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RouterOS\Client;
use RouterOS\Query;
use RuntimeException;
use Throwable;

/**
 * Backup e restauração dos usuários PPPoE (/ppp secret) e perfis (/ppp profile)
 * das MikroTiks cadastradas.
 *
 * Os arquivos ficam em storage/app/backups_pppoe, CRIPTOGRAFADOS com a APP_KEY,
 * porque contêm as senhas PPPoE dos clientes.
 */
class PppoeBackupService
{
    public const PASTA = 'backups_pppoe';

    private const CAMPOS_SECRET = [
        'name', 'password', 'service', 'profile', 'local-address', 'remote-address',
        'caller-id', 'routes', 'limit-bytes-in', 'limit-bytes-out', 'comment', 'disabled',
    ];

    private const CAMPOS_PERFIL = [
        'name', 'local-address', 'remote-address', 'rate-limit', 'dns-server',
        'only-one', 'change-tcp-mss', 'use-encryption', 'parent-queue', 'comment',
    ];

    private const PERFIS_PADRAO = ['default', 'default-encryption'];

    public function conectar(Mikrotik $rb): Client
    {
        return new Client([
            'host' => $rb->ip,
            'user' => $rb->usuario,
            'pass' => $rb->senha,
            'port' => (int) ($rb->porta ?: 8728),
            'timeout' => 10,
            'socket_timeout' => 60,
        ]);
    }

    /** Lê secrets e perfis da RB. */
    public function exportar(Mikrotik $rb): array
    {
        $client = $this->conectar($rb);

        $lidos = $client->query(new Query('/ppp/secret/print'))->read();
        $this->conferirSenhas($lidos);
        $secrets = array_map(fn ($s) => $this->filtrar($s, self::CAMPOS_SECRET), $lidos);

        $perfis = array_values(array_filter(array_map(
            fn ($p) => $this->filtrar($p, self::CAMPOS_PERFIL),
            $client->query(new Query('/ppp/profile/print'))->read()
        ), fn ($p) => !in_array($p['name'] ?? '', self::PERFIS_PADRAO, true)));

        return [
            'versao' => 1,
            'gerado_em' => now()->toIso8601String(),
            'mikrotik' => ['nome' => $rb->nome, 'ip' => $rb->ip],
            'perfis' => $perfis,
            'secrets' => $secrets,
        ];
    }

    /**
     * Sem a política "sensitive" a RB esconde a senha de TODOS os usuários (sem o campo, ou só asteriscos).
     * Usuário com senha vazia é normal e não conta como falta de permissão.
     */
    public function conferirSenhas(array $lidos): void
    {
        if (!$lidos) {
            return;
        }

        $senhas = array_column($lidos, 'password');
        $preenchidas = array_filter($senhas, fn ($s) => (string) $s !== '');
        $escondidas = array_filter($preenchidas, fn ($s) => trim((string) $s, '*') === '');

        if (!$senhas || ($preenchidas && count($escondidas) === count($preenchidas))) {
            throw new RuntimeException('O usuário da API não tem permissão para ler senhas (política "sensitive" na RB). O backup ficaria sem senhas.');
        }
    }

    public function fazerBackup(Mikrotik $rb, string $origem, string $usuario): PppoeBackup
    {
        return $this->salvar($this->exportar($rb), $rb, $origem, $usuario);
    }

    public function salvar(array $dados, ?Mikrotik $rb, string $origem, string $usuario): PppoeBackup
    {
        $arquivo = self::PASTA . '/' . now()->format('Ymd_His') . '_' . Str::random(12) . '.bak';
        // JSON_THROW_ON_ERROR: sem ele, um único caractere estranho gravaria um backup vazio sem avisar
        $json = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        // Só vale depois de gravado, lido de volta e igual ao original
        if (!Storage::put($arquivo, Crypt::encryptString($json)) || Crypt::decryptString((string) Storage::get($arquivo)) !== $json) {
            Storage::delete($arquivo);
            throw new RuntimeException('O arquivo do backup não foi gravado direito. Confira o espaço em disco e tente de novo.');
        }

        return PppoeBackup::create([
            'mikrotik_id' => $rb?->id,
            'mikrotik_nome' => $rb?->nome ?? ($dados['mikrotik']['nome'] ?? 'Arquivo enviado'),
            'origem' => $origem,
            'qtd_secrets' => count($dados['secrets']),
            'qtd_perfis' => count($dados['perfis']),
            'arquivo' => $arquivo,
            'criado_por' => $usuario,
        ]);
    }

    public function ler(PppoeBackup $backup): array
    {
        $dados = json_decode(Crypt::decryptString((string) Storage::get($backup->arquivo)), true);

        if (!is_array($dados)) {
            throw new RuntimeException("O backup #{$backup->id} está vazio ou estragado. Use outro.");
        }

        return $dados;
    }

    /** Valida um .json enviado (gerado por este sistema). */
    public function validarJson(string $conteudo): array
    {
        $dados = json_decode($conteudo, true);

        if (!is_array($dados) || !isset($dados['secrets'], $dados['perfis']) || !is_array($dados['secrets']) || !is_array($dados['perfis'])) {
            throw new RuntimeException('Arquivo inválido. Envie um .json baixado desta tela.');
        }

        $dados['secrets'] = array_values(array_filter(array_map(fn ($s) => is_array($s) ? $this->filtrar($s, self::CAMPOS_SECRET) : null, $dados['secrets']), fn ($s) => !empty($s['name'])));
        $dados['perfis'] = array_values(array_filter(array_map(fn ($p) => is_array($p) ? $this->filtrar($p, self::CAMPOS_PERFIL) : null, $dados['perfis']), fn ($p) => !empty($p['name'])));

        return $dados;
    }

    /** Script RouterOS (.rsc) para importar manualmente: /import file=... */
    public function gerarRsc(array $dados): string
    {
        $l = [];
        $l[] = '# Backup PPPoE - ' . ($dados['mikrotik']['nome'] ?? '') . ' - ' . ($dados['gerado_em'] ?? '');
        $l[] = '# Itens que já existem na RB são ignorados (on-error).';
        $l[] = '/ppp profile';

        foreach ($dados['perfis'] as $p) {
            $l[] = ':do { add ' . $this->atributos($p) . ' } on-error={ :put "perfil ja existe: ' . $this->esc($p['name']) . '" }';
        }

        $l[] = '/ppp secret';

        foreach ($dados['secrets'] as $s) {
            $l[] = ':do { add ' . $this->atributos($s) . ' } on-error={ :put "secret ja existe: ' . $this->esc($s['name']) . '" }';
        }

        return implode("\n", $l) . "\n";
    }

    /**
     * Compara o backup com a RB de destino e devolve o que seria feito.
     */
    public function planejar(array $dados, Mikrotik $destino, bool $sobrescrever): array
    {
        $client = $this->conectar($destino);

        $secretsDestino = [];
        foreach ($client->query(new Query('/ppp/secret/print'))->read() as $s) {
            $secretsDestino[$s['name']] = $s['.id'];
        }

        $perfisDestino = array_column($client->query(new Query('/ppp/profile/print'))->read(), 'name');
        $pools = array_column($client->query(new Query('/ip/pool/print'))->read(), 'name');

        $plano = ['perfis_criar' => [], 'criar' => [], 'atualizar' => [], 'ignorar' => [], 'avisos' => []];

        foreach ($dados['perfis'] as $p) {
            if (in_array($p['name'], $perfisDestino, true)) {
                continue;
            }

            // Pool de IP que não existe no destino: cria o perfil sem ele
            foreach (['remote-address', 'local-address'] as $campo) {
                if (!empty($p[$campo]) && !filter_var($p[$campo], FILTER_VALIDATE_IP) && !in_array($p[$campo], $pools, true)) {
                    $plano['avisos'][] = "Perfil {$p['name']}: pool \"{$p[$campo]}\" não existe no destino, criado sem {$campo}.";
                    unset($p[$campo]);
                }
            }

            $plano['perfis_criar'][] = $p;
        }

        $perfisFinais = array_merge($perfisDestino, array_column($plano['perfis_criar'], 'name'));

        foreach ($dados['secrets'] as $s) {
            if (!empty($s['profile']) && !in_array($s['profile'], $perfisFinais, true)) {
                $plano['avisos'][] = "Usuário {$s['name']}: perfil \"{$s['profile']}\" não existe, usando \"default\".";
                $s['profile'] = 'default';
            }

            if (isset($secretsDestino[$s['name']])) {
                if ($sobrescrever) {
                    $s['.id'] = $secretsDestino[$s['name']];
                    $plano['atualizar'][] = $s;
                } else {
                    $plano['ignorar'][] = $s['name'];
                }
            } else {
                $plano['criar'][] = $s;
            }
        }

        return $plano;
    }

    /** Aplica o plano na RB de destino. */
    public function executar(array $plano, Mikrotik $destino): array
    {
        $client = $this->conectar($destino);
        $res = ['perfis' => 0, 'criados' => 0, 'atualizados' => 0, 'erros' => []];

        foreach ($plano['perfis_criar'] as $p) {
            try {
                $this->comando($client, '/ppp/profile/add', $p);
                $res['perfis']++;
            } catch (Throwable $e) {
                $res['erros'][] = "Perfil {$p['name']}: {$e->getMessage()}";
            }
        }

        foreach ($plano['criar'] as $s) {
            try {
                $this->comando($client, '/ppp/secret/add', $s);
                $res['criados']++;
            } catch (Throwable $e) {
                $res['erros'][] = "{$s['name']}: {$e->getMessage()}";
            }
        }

        foreach ($plano['atualizar'] as $s) {
            $nome = $s['name'];

            try {
                $id = $s['.id'];
                unset($s['.id'], $s['name']);
                $this->comando($client, '/ppp/secret/set', ['.id' => $id] + $s);
                $res['atualizados']++;
            } catch (Throwable $e) {
                $res['erros'][] = "{$nome}: {$e->getMessage()}";
            }
        }

        return $res;
    }

    /**
     * Faz os PPPoE do sistema apontarem para a RB de destino.
     * O plano (RBPlano) é trocado pelo plano de mesmo nome na RB de destino.
     */
    public function atualizarSistema(array $usuarios, Mikrotik $destino): array
    {
        $movidos = 0;
        $semPlano = 0;

        foreach (Pppoe::with('rbplano')->whereIn('usuario', $usuarios)->get() as $pppoe) {
            $pppoe->mikrotik_id = $destino->id;

            if ($pppoe->rbplano && $pppoe->rbplano->mikrotik_id != $destino->id) {
                $novo = RBPlano::where('mikrotik_id', $destino->id)->where('nome', $pppoe->rbplano->nome)->first();
                $novo ? $pppoe->rb_plano_id = $novo->id : $semPlano++;
            }

            $pppoe->save();
            $movidos++;
        }

        return ['movidos' => $movidos, 'sem_plano' => $semPlano];
    }

    /** Mantém só os N backups automáticos mais recentes de cada RB. */
    public function limparAntigos(int $manter = 30): void
    {
        foreach (PppoeBackup::where('origem', 'automatico')->get()->groupBy('mikrotik_id') as $lista) {
            foreach ($lista->sortByDesc('id')->slice($manter) as $antigo) {
                $this->excluir($antigo);
            }
        }
    }

    public function excluir(PppoeBackup $backup): void
    {
        Storage::delete($backup->arquivo);
        $backup->delete();
    }

    private function comando(Client $client, string $caminho, array $atributos): void
    {
        $q = new Query($caminho);

        foreach ($atributos as $k => $v) {
            if ($k === 'disabled') {
                $v = in_array($v, ['true', 'yes', true], true) ? 'yes' : 'no';
            }

            $q->equal($k, (string) $v);
        }

        $resposta = $client->query($q)->read();

        foreach ($resposta as $linha) {
            if (isset($linha['message']) || (isset($linha['after']['message']))) {
                throw new RuntimeException($linha['message'] ?? $linha['after']['message']);
            }
        }
    }

    private function filtrar(array $item, array $campos): array
    {
        $saida = [];

        foreach ($campos as $c) {
            if (isset($item[$c]) && $item[$c] !== '' && is_scalar($item[$c])) {
                $v = (string) $item[$c];
                // O WinBox antigo grava acentos em Windows-1252; aqui tudo é UTF-8
                $saida[$c] = mb_check_encoding($v, 'UTF-8') ? $v : mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
            }
        }

        return $saida;
    }

    private function atributos(array $item): string
    {
        $partes = [];

        foreach ($item as $k => $v) {
            if ($k === 'disabled') {
                $v = in_array($v, ['true', 'yes'], true) ? 'yes' : 'no';
            }

            $partes[] = $k . '="' . $this->esc($v) . '"';
        }

        return implode(' ', $partes);
    }

    private function esc(string $v): string
    {
        return str_replace(['\\', '"', '$', '?', "\n", "\r"], ['\\\\', '\\"', '\\$', '\\?', '\\n', ''], $v);
    }
}
