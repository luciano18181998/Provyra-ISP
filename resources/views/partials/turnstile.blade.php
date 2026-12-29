{{-- Caixa "não sou um robô" (Cloudflare Turnstile). Só aparece se as chaves estiverem em Configurações.
     $turnstilePagina = página pública (portal, segunda_via, desbloqueio, contato), que pode ser desligada à parte. --}}
@php
    $tsMostrar = !empty($turnstileTeste) ? \App\Services\Turnstile::temChaves()
        : (!empty($turnstilePagina) ? \App\Services\Turnstile::naPagina($turnstilePagina) : \App\Services\Turnstile::ativo());
@endphp
@if($tsMostrar)
    <div class="cf-turnstile" data-sitekey="{{ \App\Services\Turnstile::chaveSite() }}" data-language="pt-br" data-theme="light" data-size="flexible" style="margin-top:16px;"></div>
    <script src="{{ \App\Services\Turnstile::SCRIPT }}" async defer></script>
@endif
