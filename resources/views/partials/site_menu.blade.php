@php
    $smConfig = $config ?? \App\Models\Configuracao::first();
    $smNome = $smConfig->nome_empresa ?? 'Provedor';
    $smItens = [
        ['url' => url('/'),            'ativo' => request()->is('/'),                      'txt' => 'Início'],
        ['url' => url('/planos'),      'ativo' => request()->is('planos*'),                'txt' => 'Planos'],
        ['url' => url('/segunda-via'), 'ativo' => request()->is('segunda-via*'),           'txt' => '2ª via do boleto'],
    ];
    if ($smConfig && $smConfig->desbloqueio_site) {
        $smItens[] = ['url' => url('/desbloquear'), 'ativo' => request()->is('desbloquear*'), 'txt' => 'Desbloquear'];
    }
    $smItens[] = ['url' => url('/contato'), 'ativo' => request()->is('contato*'), 'txt' => 'Contato'];
@endphp
<style>
    {!! \App\Support\Aparencia::cssSite() !!}
    .sm-nav .sm-logo { height: 52px; max-width: 200px; object-fit: contain; }
    .sm-nav { position: sticky; top: 0; z-index: 1000; background: var(--secondary-color, #1e3a8a); box-shadow: 0 2px 10px rgba(0,0,0,.18); font-family: 'Poppins', system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
    .sm-nav * { box-sizing: border-box; }
    .sm-nav .sm-in { max-width: 1200px; margin: 0 auto; padding: 0 20px; height: 66px; display: flex; align-items: center; justify-content: space-between; gap: 16px; }
    .sm-nav .sm-marca { display: flex; align-items: center; gap: 10px; color: #fff; font-weight: 800; font-size: 22px; text-decoration: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
    .sm-nav .sm-marca svg { flex: none; }
    .sm-nav .sm-links { display: flex; align-items: center; gap: 4px; list-style: none; margin: 0; padding: 0; }
    .sm-nav .sm-links a { display: block; color: var(--menu-link, #e0e7ff); text-decoration: none; font-weight: 600; font-size: 15px; padding: 8px 12px; border-radius: 8px; white-space: nowrap; }
    .sm-nav .sm-links a:hover { background: rgba(255,255,255,.1); color: #fff; }
    .sm-nav .sm-links a.sm-ativo { color: #fff; background: rgba(255,255,255,.16); }
    .sm-nav .sm-links a.sm-cta { background: var(--primary-color, #3b82f6); color: #fff; margin-left: 6px; }
    .sm-nav .sm-links a.sm-cta:hover, .sm-nav .sm-links a.sm-cta.sm-ativo { background: var(--accent-color, #2563eb); }
    .sm-nav button.sm-burger { display: none; width: 44px; height: 44px; margin: 0; padding: 0; border: 0; border-radius: 10px; background: rgba(255,255,255,.12); color: #fff; cursor: pointer; align-items: center; justify-content: center; flex: none; }
    @media (max-width: 960px) {
        .sm-nav .sm-in { height: 60px; }
        .sm-nav .sm-marca { font-size: 19px; }
        .sm-nav button.sm-burger { display: flex; }
        .sm-nav .sm-links { display: none; position: absolute; left: 0; right: 0; top: 60px; flex-direction: column; align-items: stretch; gap: 2px; background: var(--secondary-color, #1e3a8a); padding: 8px 14px 16px; box-shadow: 0 10px 20px rgba(0,0,0,.2); }
        .sm-nav.sm-aberto .sm-links { display: flex; }
        .sm-nav .sm-links a { font-size: 16px; padding: 13px 14px; }
        .sm-nav .sm-links a.sm-cta { margin: 8px 0 0; text-align: center; }
    }
</style>
<nav class="sm-nav" id="smNav">
    <div class="sm-in">
        <a class="sm-marca" href="{{ url('/') }}">
            @if($smLogo = \App\Support\Aparencia::logoEm('menu_site'))
                <img src="{{ $smLogo }}" alt="{{ $smNome }}" class="sm-logo">
                @if(\App\Support\Aparencia::nomeComLogo())<span>{{ $smNome }}</span>@endif
            @else
                <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="var(--primary-light, #60a5fa)" stroke-width="2.4" stroke-linecap="round"><path d="M2 8.8a15 15 0 0 1 20 0"/><path d="M5.5 12.5a10 10 0 0 1 13 0"/><path d="M9 16.1a5 5 0 0 1 6 0"/><circle cx="12" cy="19.5" r="1.2" fill="var(--primary-light, #60a5fa)"/></svg>
                <span>{{ $smNome }}</span>
            @endif
        </a>
        <button type="button" class="sm-burger" aria-label="Abrir menu" aria-expanded="false" onclick="var n=document.getElementById('smNav');var a=n.classList.toggle('sm-aberto');this.setAttribute('aria-expanded',a);">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
        <ul class="sm-links">
            @foreach($smItens as $i)
                <li><a href="{{ $i['url'] }}" class="{{ $i['ativo'] ? 'sm-ativo' : '' }}">{{ $i['txt'] }}</a></li>
            @endforeach
            <li><a href="{{ url('/area-do-cliente') }}" class="sm-cta {{ request()->is('area-do-cliente*') ? 'sm-ativo' : '' }}">Área do Cliente</a></li>
        </ul>
    </div>
</nav>
<script>
    document.addEventListener('click', function (e) {
        var n = document.getElementById('smNav');
        if (n && !n.contains(e.target)) { n.classList.remove('sm-aberto'); }
    });
</script>
