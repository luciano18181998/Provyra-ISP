<?php

namespace App\Support;

/** Logo e cor do painel (Configurações → Aparência). */
class Aparencia
{
    public const COR_PADRAO = '#22c55e';
    public const COR_SITE_PADRAO = '#2563eb';

    public static function cor(): string
    {
        $c = (string) Ajustes::get('aparencia', 'cor');

        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? strtolower($c) : self::COR_PADRAO;
    }

    /** URL pública da logo, ou null para usar o ícone padrão. */
    public static function logo(): ?string
    {
        $arq = (string) Ajustes::get('aparencia', 'logo');

        return $arq && is_file(storage_path('app/public/' . $arq)) ? asset('storage/' . $arq) : null;
    }

    /** Onde a logo aparece: menu_painel, menu_site (padrão: sim), destaque (padrão: não). */
    public static function usarLogo(string $onde): bool
    {
        $v = Ajustes::get('aparencia', 'logo_' . $onde);

        return $onde === 'destaque' ? $v === '1' : $v !== '0';
    }

    public static function logoEm(string $onde): ?string
    {
        return self::usarLogo($onde) ? self::logo() : null;
    }

    /** Mostrar o nome da empresa ao lado da logo nos menus (padrão: sim). */
    public static function nomeComLogo(): bool
    {
        return Ajustes::get('aparencia', 'nome_com_logo') !== '0';
    }

    /** Ícone da aba do navegador no site: a logo (se ligado) ou o ícone do app. */
    public static function iconeAba(): string
    {
        return self::logoEm('aba') ?? asset('app/icone-192.png');
    }

    /** Imagem do círculo grande da página inicial do site. */
    public static function imagemDestaque(): string
    {
        return self::logoEm('destaque') ?? asset('img/logo.png');
    }

    public static function nome(): string
    {
        return trim((string) optional(\App\Models\Configuracao::first())->nome_empresa) ?: 'Provyra';
    }

    /** Mesma cor, mais escura (hover). */
    public static function corEscura(float $f = 0.82): string
    {
        [$r, $g, $b] = self::rgb();

        return sprintf('#%02x%02x%02x', $r * $f, $g * $f, $b * $f);
    }

    public static function rgb(): array
    {
        $h = ltrim(self::cor(), '#');

        return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
    }

    /** CSS que troca o verde padrão pela cor escolhida. */
    public static function css(): string
    {
        $c = self::cor();
        if ($c === self::COR_PADRAO) {
            return '';
        }
        $e = self::corEscura();
        $rgb = implode(', ', self::rgb());

        return ".sidebar-brand i, .link-primary:hover { color: $c; }"
            . ".sidebar-nav .nav-item.active a { background: $c; box-shadow: 0 4px 12px rgba($rgb, .3); }"
            . ".btn-success { background: $c; } .btn-success:hover { background: $e; }"
            . ".form-control:focus { border-color: $c; box-shadow: 0 0 0 3px rgba($rgb, .15); }"
            . ".menu-busca input:focus { outline-color: $c; } .barra-inferior .ativo { color: $e; }";
    }

    // ---------------------------------------------------------------- site público

    public static function corSite(): string
    {
        $c = (string) Ajustes::get('aparencia', 'cor_site');

        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? strtolower($c) : self::COR_SITE_PADRAO;
    }

    /** Mistura a cor com branco (f > 0) ou escurece (f < 0). */
    private static function tom(string $hex, float $f): string
    {
        $h = ltrim($hex, '#');
        $rgb = [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
        $rgb = array_map(fn ($v) => (int) round($f >= 0 ? $v + (255 - $v) * $f : $v * (1 + $f)), $rgb);

        return vsprintf('#%02x%02x%02x', $rgb);
    }

    /** Variáveis de cor do site (style.css e menu do site usam). */
    public static function cssSite(): string
    {
        $c = self::corSite();
        if ($c === self::COR_SITE_PADRAO) {
            return ''; // mantém as cores originais do site
        }

        return ':root{'
            . '--accent-color:' . $c . ';'
            . '--primary-color:' . self::tom($c, 0.15) . ';'
            . '--primary-dark:' . self::tom($c, -0.15) . ';'
            . '--primary-light:' . self::tom($c, 0.35) . ';'
            . '--secondary-color:' . self::tom($c, -0.45) . ';'
            . '--background:' . self::tom($c, 0.95) . ';'
            . '--menu-link:' . self::tom($c, 0.85) . ';'
            . '}';
    }
}
