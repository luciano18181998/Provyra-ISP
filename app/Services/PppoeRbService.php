<?php

namespace App\Services;

use App\Models\Mikrotik;
use RouterOS\Client;
use RouterOS\Query;
use RuntimeException;

/** Cria ou atualiza o login PPPoE na RB, conferindo a resposta (a RB recusa sem gerar exceção). */
class PppoeRbService
{
    /**
     * Existe na RB: atualiza. Não existe: cria.
     *
     * @param string|null $perfilBloqueio plano de bloqueio, se o cliente está bloqueado (não solta o cliente ao editar)
     * @return array{criado: bool, perfil_antes: ?string, bloqueado: bool, desativado: bool, reconectado: bool}
     */
    public function gravar(Mikrotik $rb, string $loginAtual, string $login, string $senha, string $perfil, ?string $perfilBloqueio = null, bool $reconectar = false): array
    {
        $api = new Client(['host' => $rb->ip, 'user' => $rb->usuario, 'pass' => $rb->senha, 'port' => (int) $rb->porta]);

        if (!self::ler($api, (new Query('/ppp/profile/print'))->where('name', $perfil))) {
            throw new RuntimeException("o plano \"{$perfil}\" não existe na RB {$rb->nome}. Crie na RB um perfil com esse mesmo nome, ou escolha outro plano.");
        }

        $achado = self::ler($api, (new Query('/ppp/secret/print'))->where('name', $loginAtual))[0]
            ?? ($login !== $loginAtual ? self::ler($api, (new Query('/ppp/secret/print'))->where('name', $login))[0] ?? null : null);

        if (!$achado) {
            self::ler($api, (new Query('/ppp/secret/add'))->equal('name', $login)->equal('password', $senha)
                ->equal('service', 'pppoe')->equal('profile', $perfil));

            return ['criado' => true, 'perfil_antes' => null, 'bloqueado' => false, 'desativado' => false, 'reconectado' => false];
        }

        $antes = $achado['profile'] ?? null;
        $bloqueado = $perfilBloqueio !== null && $antes === $perfilBloqueio;
        $q = (new Query('/ppp/secret/set'))->equal('.id', $achado['.id'])->equal('name', $login)->equal('password', $senha);
        self::ler($api, $bloqueado ? $q : $q->equal('profile', $perfil));

        $caiu = false;
        if ($reconectar) {
            foreach (self::ler($api, (new Query('/ppp/active/print'))->where('name', $achado['name'] ?? $loginAtual)) as $ativo) {
                self::ler($api, (new Query('/ppp/active/remove'))->equal('.id', $ativo['.id']));
                $caiu = true;
            }
        }

        return ['criado' => false, 'perfil_antes' => $antes, 'bloqueado' => $bloqueado,
            'desativado' => ($achado['disabled'] ?? 'false') === 'true', 'reconectado' => $caiu];
    }

    /** Envia à RB e devolve as linhas; se a RB recusou, vira exceção com o motivo. */
    public static function ler(Client $api, Query $q): array
    {
        $r = $api->query($q)->read();
        if (($r[0] ?? null) === '!fatal') {
            throw new RuntimeException('a RB encerrou a conexão: ' . ($r[1] ?? 'sem motivo'));
        }
        if (isset($r['after']['message'])) {
            throw new RuntimeException('a RB recusou: ' . $r['after']['message']);
        }
        unset($r['after']);

        return array_values($r);
    }
}
