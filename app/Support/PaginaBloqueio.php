<?php

namespace App\Support;

use App\Models\Configuracao;

/**
 * Página que o cliente bloqueado vê (/bloqueado). Título e mensagem ficam nos Ajustes;
 * o HTML próprio do provedor, em storage/app/pagina_bloqueio.html.
 */
class PaginaBloqueio
{
    public const TITULO = 'Sua internet está bloqueada';
    public const MENSAGEM = "Não identificamos o pagamento da sua mensalidade.\nPague a fatura por aqui e a internet volta sozinha depois da confirmação.";
    public const MAX_HTML = 500000; // caracteres (cabe uma logo dentro do próprio HTML)

    public static function titulo(): string
    {
        return Ajustes::get('pagina_bloqueio', 'titulo') ?? self::TITULO;
    }

    public static function mensagem(): string
    {
        return Ajustes::get('pagina_bloqueio', 'mensagem') ?? self::MENSAGEM;
    }

    public static function usarHtml(): bool
    {
        return Ajustes::get('pagina_bloqueio', 'usar_html') === '1' && trim(self::html()) !== '';
    }

    private static function arquivo(): string
    {
        return storage_path('app/pagina_bloqueio.html');
    }

    public static function html(): string
    {
        return is_file(self::arquivo()) ? (string) file_get_contents(self::arquivo()) : '';
    }

    public static function salvar(string $titulo, string $mensagem, string $html, bool $usarHtml, ?int $usuarioId): void
    {
        if (file_put_contents(self::arquivo(), $html, LOCK_EX) === false) {
            throw new \RuntimeException('Não consegui gravar o HTML. Confira o espaço em disco.');
        }

        Ajustes::salvar('pagina_bloqueio', [
            'titulo' => trim($titulo), 'mensagem' => trim($mensagem), 'usar_html' => $usarHtml ? '1' : '0',
        ], $usuarioId);
    }

    /** Link do WhatsApp da empresa, ou null. */
    public static function whatsapp(): ?string
    {
        $n = preg_replace('/\D/', '', preg_replace('/^\+?55/', '', (string) optional(Configuracao::first())->whatsapp));

        return $n ? 'https://wa.me/55' . $n : null;
    }

    /** Troca os atalhos ({faturas}, {desbloquear}...) do HTML colado. */
    public static function htmlPronto(): string
    {
        return strtr(self::html(), array_map('e', [
            '{empresa}' => Aparencia::nome(),
            '{faturas}' => route('segunda_via.index'),
            '{desbloquear}' => route('desbloqueio.publico'),
            '{whatsapp}' => self::whatsapp() ?? '#',
        ]));
    }
}
