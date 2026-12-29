<?php

namespace App\Http\Controllers;

/**
 * App "<empresa> Gestão" (equipe: Administrador, Financeiro, Técnico): manifesto e service worker.
 * O service worker não guarda nenhuma página do painel no aparelho; só mostra "sem conexão".
 */
class GestaoAppController extends Controller
{
    public function manifesto()
    {
        return response()->json([
            'id' => '/admin/dashboard',
            'name' => \App\Support\Marca::gestao(),
            'short_name' => mb_strimwidth(\App\Support\Marca::gestao(), 0, 24, ''),
            'description' => 'Painel da equipe: clientes, PPPoE, carnês, boletos e cobranças.',
            'lang' => 'pt-BR',
            'start_url' => '/admin/dashboard',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#0f172a',
            'theme_color' => '#0f172a',
            'icons' => [
                ['src' => '/app/gestao-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/app/gestao-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/app/gestao-maskable-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
                ['src' => '/app/gestao-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => 'Clientes', 'url' => '/clientes', 'icons' => [['src' => '/app/gestao-192.png', 'sizes' => '192x192']]],
                ['name' => 'Carnês', 'url' => '/carnes', 'icons' => [['src' => '/app/gestao-192.png', 'sizes' => '192x192']]],
                ['name' => 'WhatsApp', 'url' => '/whatsapp', 'icons' => [['src' => '/app/gestao-192.png', 'sizes' => '192x192']]],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function serviceWorker()
    {
        $offline = '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="theme-color" content="#0f172a"><title>Sem conexão</title><style>body{margin:0;font-family:system-ui,sans-serif;background:#0f172a;color:#e2e8f0;'
            . 'display:flex;min-height:100vh;align-items:center;justify-content:center;padding:20px;box-sizing:border-box;text-align:center}'
            . 'img{width:96px}h1{font-size:20px}p{color:#94a3b8}button{margin-top:14px;padding:13px 22px;border:0;border-radius:10px;background:#3b82f6;color:#fff;font-size:16px;font-weight:600}</style></head>'
            . '<body><div><img src="/app/gestao-192.png" alt=""><h1>Sem conexão com a internet</h1><p>O painel precisa de internet para mostrar os dados atualizados.</p>'
            . '<button onclick="location.reload()">Tentar de novo</button></div></body></html>';

        $js = "const VERSAO = 'gestao-v1';\n"
            . 'const OFFLINE = ' . json_encode($offline, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . ";\n"
            . <<<'JS'
self.addEventListener('install', function (e) {
    self.skipWaiting();
    e.waitUntil(caches.open(VERSAO).then(function (c) { return c.addAll(['/app/gestao-192.png']); }));
});
self.addEventListener('activate', function (e) {
    e.waitUntil(caches.keys().then(function (ks) {
        return Promise.all(ks.filter(function (k) { return k.indexOf('gestao-') === 0 && k !== VERSAO; }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); }));
});
self.addEventListener('fetch', function (e) {
    var url = new URL(e.request.url);
    if (url.origin === location.origin && url.pathname === '/app/gestao-192.png') {
        e.respondWith(fetch(e.request).catch(function () { return caches.match(e.request); }));
        return;
    }
    if (e.request.mode !== 'navigate') { return; }
    e.respondWith(fetch(e.request).catch(function () {
        return new Response(OFFLINE, { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
    }));
});
JS;

        return response($js, 200, ['Content-Type' => 'application/javascript; charset=utf-8', 'Cache-Control' => 'no-cache']);
    }
}
