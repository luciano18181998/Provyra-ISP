@extends('layouts.app')

@section('title', 'Mapa da Rede')
@section('page-title', 'Mapa da Rede')

@push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        .mapa-barra { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 10px; }
        .mapa-barra .busca { position: relative; flex: 1 1 240px; }
        .mapa-barra .busca input { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 15px; }
        .mapa-barra .resultados { position: absolute; left: 0; right: 0; top: 100%; z-index: 1001; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px;
            box-shadow: 0 8px 20px rgba(0,0,0,.12); max-height: 260px; overflow-y: auto; display: none; }
        .mapa-barra .resultados div { padding: 10px 12px; cursor: pointer; border-bottom: 1px solid #f1f5f9; font-size: 14px; }
        .mapa-barra .resultados div:hover { background: #f1f5f9; }
        .mapa-barra label.filtro { display: inline-flex; align-items: center; gap: 5px; padding: 8px 10px; border-radius: 10px; background: #f1f5f9; font-size: 13px; font-weight: 600; cursor: pointer; margin: 0; }
        .mapa-barra button { border: 0; border-radius: 10px; padding: 9px 12px; background: #0f172a; color: #fff; font-size: 13px; font-weight: 600; cursor: pointer; }
        #map { height: calc(100vh - 230px); min-height: 380px; width: 100%; border-radius: 12px; border: 1px solid #e2e8f0; }
        .legenda { display: flex; flex-wrap: wrap; gap: 14px; font-size: 13px; color: #475569; margin-top: 8px; align-items: center; }
        .legenda span { display: inline-flex; align-items: center; gap: 6px; }
        .aviso-mapa { font-size: 13px; color: #92400e; background: #fef3c7; border-radius: 10px; padding: 8px 12px; margin-top: 8px; }

        /* Marcadores */
        .mk-cto { width: 34px; height: 34px; border-radius: 8px; border: 3px solid #fff; box-shadow: 0 2px 6px rgba(0,0,0,.4);
            display: flex; align-items: center; justify-content: center; color: #fff; font-size: 10px; font-weight: 800; line-height: 1; text-align: center; }
        .mk-cli { width: 22px; height: 22px; border-radius: 50%; border: 3px solid #fff; box-shadow: 0 1px 5px rgba(0,0,0,.45);
            display: flex; align-items: center; justify-content: center; color: #fff; font-size: 10px; }
        .mk-cli.bloq { outline: 3px solid #7f1d1d; }
        .leg-cto { width: 16px; height: 16px; border-radius: 4px; display: inline-block; }
        .leg-cli { width: 13px; height: 13px; border-radius: 50%; display: inline-block; }
        .popup h4 { margin: 0 0 4px; font-size: 15px; }
        .popup .m { color: #64748b; font-size: 12px; }
        .popup ul { margin: 6px 0; padding-left: 0; list-style: none; max-height: 170px; overflow-y: auto; }
        .popup li { font-size: 13px; padding: 2px 0; }
        .popup .acoes { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
        .popup .acoes a, .popup .acoes button { font-size: 12px; padding: 6px 9px; border-radius: 8px; background: #e2e8f0; color: #0f172a; text-decoration: none; border: 0; cursor: pointer; font-weight: 600; }
        .popup .acoes a.pri { background: #2563eb; color: #fff; }
        @media (max-width: 768px) {
            #map { height: calc(100dvh - 300px); min-height: 330px; }
            .mapa-barra label.filtro { padding: 7px 8px; font-size: 12px; }
        }
    </style>
@endpush

@section('content')
    <div class="card" style="padding:12px;">
        <div class="mapa-barra">
            <div class="busca">
                <input type="search" id="mapaBusca" placeholder="Buscar cliente, CTO ou usuário PPPoE..." autocomplete="off">
                <div class="resultados" id="mapaResultados"></div>
            </div>
            <label class="filtro"><input type="checkbox" id="fClientes" checked> Clientes</label>
            <label class="filtro"><input type="checkbox" id="fCtos" checked> CTOs</label>
            <label class="filtro"><input type="checkbox" id="fLigacoes" checked> Ligações</label>
            <button type="button" id="btnTudo" title="Mostrar tudo">⤢ Tudo</button>
            <button type="button" id="btnEu" title="Minha localização">📍 Onde estou</button>
        </div>

        <div id="map"></div>

        <div class="legenda">
            <span><i class="leg-cto" style="background:#2563eb"></i> CTO com portas livres</span>
            <span><i class="leg-cto" style="background:#f59e0b"></i> CTO quase cheia</span>
            <span><i class="leg-cto" style="background:#dc2626"></i> CTO cheia</span>
            <span><i class="leg-cli" style="background:#16a34a"></i> Cliente online</span>
            <span><i class="leg-cli" style="background:#dc2626"></i> Cliente offline</span>
            <span><i class="leg-cli" style="background:#94a3b8"></i> Sem PPPoE</span>
            <span><i class="leg-cli" style="background:#16a34a;outline:3px solid #7f1d1d"></i> Bloqueado</span>
            <span>┄ ligação cliente → CTO</span>
        </div>
        <div class="legenda" style="margin-top:4px;">
            <span>{{ $ctos->count() }} CTO(s) · {{ $clientes->count() }} cliente(s) no mapa</span>
            <span>Toque no mapa para pegar as coordenadas de um ponto.</span>
        </div>
        @if($semLocalizacao || $ctosSemCoordenada)
            <div class="aviso-mapa">
                @if($semLocalizacao)<b>{{ $semLocalizacao }}</b> cliente(s) sem localização no cadastro não aparecem no mapa
                    (campo "Localização (coordenadas)" no <a href="{{ route('clientes.index') }}">cadastro do cliente</a>).@endif
                @if($ctosSemCoordenada) <b>{{ $ctosSemCoordenada }}</b> CTO(s) sem latitude/longitude.@endif
            </div>
        @endif
    </div>
@endsection

@push('scripts')
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var CTOS = @json($ctos);
        var CLIENTES = @json($clientes);

        function esc(t) { return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
        function rota(lat, lng) { return 'https://www.google.com/maps/dir/?api=1&destination=' + lat + ',' + lng; }

        var ruas = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' });
        var satelite = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19, attribution: '© Esri' });
        var map = L.map('map', { layers: [ruas], tap: true });
        L.control.layers({ 'Ruas': ruas, 'Satélite': satelite }, null, { position: 'topright' }).addTo(map);

        var camCtos = L.layerGroup().addTo(map);
        var camClientes = L.layerGroup().addTo(map);
        var camLigacoes = L.layerGroup().addTo(map);
        var pontos = [];
        var indice = [];

        // ----- CTOs
        CTOS.forEach(function (c) {
            var cor = '#2563eb';
            if (c.livres !== null) { cor = c.livres === 0 ? '#dc2626' : (c.livres <= 2 ? '#f59e0b' : '#2563eb'); }
            var rot = c.portas ? c.ocupadas + '/' + c.portas : 'CTO';
            var icone = L.divIcon({ className: '', html: '<div class="mk-cto" style="background:' + cor + '">' + rot + '</div>', iconSize: [34, 34], iconAnchor: [17, 17], popupAnchor: [0, -16] });
            var lista = c.clientes.length ? c.clientes.map(function (p) {
                return '<li>' + (p.online ? '🟢' : '🔴') + ' Porta ' + esc(p.porta || '-') + ' — ' + esc(p.nome) + '</li>';
            }).join('') : '<li class="m">Nenhum cliente ligado.</li>';
            var html = '<div class="popup"><h4>📦 ' + esc(c.nome) + '</h4>'
                + '<div class="m">' + (c.portas ? c.ocupadas + ' de ' + c.portas + ' portas usadas · <b>' + c.livres + ' livre(s)</b>' : c.ocupadas + ' cliente(s)') + ' · ' + c.online + ' online</div>'
                + '<ul>' + lista + '</ul>'
                + '<div class="acoes"><a class="pri" href="' + rota(c.lat, c.lng) + '" target="_blank" rel="noopener">🧭 Como chegar</a>'
                + (c.editar ? '<a href="' + esc(c.editar) + '">✏️ Editar CTO</a>' : '') + '</div></div>';
            var m = L.marker([c.lat, c.lng], { icon: icone, zIndexOffset: 1000 }).bindPopup(html, { maxWidth: 280 }).addTo(camCtos);
            pontos.push([c.lat, c.lng]);
            indice.push({ txt: c.nome, tipo: 'CTO', marcador: m, camada: 'ctos' });
        });

        // ----- Clientes
        var cores = { online: '#16a34a', offline: '#dc2626', sem: '#94a3b8' };
        var textos = { online: '🟢 Online', offline: '🔴 Offline', sem: '⚪ Sem PPPoE' };
        CLIENTES.forEach(function (c) {
            var icone = L.divIcon({ className: '', html: '<div class="mk-cli' + (c.bloqueado ? ' bloq' : '') + '" style="background:' + cores[c.situacao] + '"></div>', iconSize: [22, 22], iconAnchor: [11, 11], popupAnchor: [0, -10] });
            var html = '<div class="popup"><h4>👤 ' + esc(c.nome) + '</h4>'
                + '<div>' + textos[c.situacao] + (c.bloqueado ? ' · <b style="color:#b91c1c">Bloqueado</b>' : '') + '</div>'
                + (c.pppoe ? '<div class="m">PPPoE: ' + esc(c.pppoe) + '</div>' : '')
                + (c.cto ? '<div class="m">CTO: ' + esc(c.cto.nome) + (c.cto.porta ? ' · porta ' + esc(c.cto.porta) : '') + '</div>' : '<div class="m">Sem CTO ligada</div>')
                + (c.endereco ? '<div class="m">' + esc(c.endereco) + '</div>' : '')
                + (c.telefone ? '<div class="m">📞 ' + esc(c.telefone) + '</div>' : '')
                + '<div class="acoes"><a class="pri" href="' + rota(c.lat, c.lng) + '" target="_blank" rel="noopener">🧭 Como chegar</a>'
                + '<a href="' + esc(c.editar) + '">✏️ Cliente</a>'
                + (c.telefone ? '<a href="tel:' + esc(String(c.telefone).replace(/\D/g, '')) + '">📞 Ligar</a>' : '') + '</div></div>';
            var m = L.marker([c.lat, c.lng], { icon: icone }).bindPopup(html, { maxWidth: 280 }).addTo(camClientes);
            pontos.push([c.lat, c.lng]);
            indice.push({ txt: c.nome + ' ' + (c.pppoe || ''), tipo: 'Cliente', marcador: m, camada: 'clientes' });
            if (c.cto) {
                L.polyline([[c.lat, c.lng], [c.cto.lat, c.cto.lng]], { color: cores[c.situacao], weight: 2, opacity: .8, dashArray: '6 6' }).addTo(camLigacoes);
            }
        });

        function mostrarTudo() {
            if (pontos.length) { map.fitBounds(pontos, { padding: [30, 30], maxZoom: 17 }); } else { map.setView([-17.49, -39.43], 13); }
        }
        mostrarTudo();
        document.getElementById('btnTudo').addEventListener('click', mostrarTudo);

        // ----- Filtros
        [['fClientes', camClientes], ['fCtos', camCtos], ['fLigacoes', camLigacoes]].forEach(function (f) {
            document.getElementById(f[0]).addEventListener('change', function () { this.checked ? map.addLayer(f[1]) : map.removeLayer(f[1]); });
        });

        // ----- Busca
        var campo = document.getElementById('mapaBusca'), caixa = document.getElementById('mapaResultados');
        function semAcento(t) { return String(t).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
        function ir(item) {
            var chk = document.getElementById(item.camada === 'ctos' ? 'fCtos' : 'fClientes');
            if (!chk.checked) { chk.checked = true; chk.dispatchEvent(new Event('change')); }
            map.setView(item.marcador.getLatLng(), 18); item.marcador.openPopup();
            caixa.style.display = 'none'; campo.blur();
        }
        campo.addEventListener('input', function () {
            var q = semAcento(campo.value.trim());
            if (!q) { caixa.style.display = 'none'; return; }
            var achados = indice.filter(function (i) { return semAcento(i.txt).indexOf(q) !== -1; }).slice(0, 12);
            caixa.innerHTML = achados.length ? '' : '<div class="m" style="cursor:default">Nada encontrado no mapa (o cliente pode estar sem localização).</div>';
            achados.forEach(function (i) {
                var d = document.createElement('div');
                d.innerHTML = (i.tipo === 'CTO' ? '📦 ' : '👤 ') + esc(i.txt) + ' <span class="m">· ' + i.tipo + '</span>';
                d.addEventListener('click', function () { ir(i); });
                caixa.appendChild(d);
            });
            caixa.style.display = 'block';
        });
        campo.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { var q = semAcento(campo.value.trim()); var i = indice.find(function (x) { return semAcento(x.txt).indexOf(q) !== -1; }); if (i) { e.preventDefault(); ir(i); } }
        });
        document.addEventListener('click', function (e) { if (!e.target.closest('.busca')) { caixa.style.display = 'none'; } });

        // ----- Onde estou (técnico em campo)
        var eu = null;
        document.getElementById('btnEu').addEventListener('click', function () {
            if (!navigator.geolocation) { alert('Este aparelho não informa a localização.'); return; }
            var b = this; b.textContent = '📍 Procurando...';
            navigator.geolocation.getCurrentPosition(function (pos) {
                var ll = [pos.coords.latitude, pos.coords.longitude];
                if (eu) { map.removeLayer(eu); }
                eu = L.circleMarker(ll, { radius: 9, color: '#fff', weight: 3, fillColor: '#7c3aed', fillOpacity: 1 }).addTo(map)
                    .bindPopup('<div class="popup"><h4>Você está aqui</h4><div class="m">' + ll[0].toFixed(6) + ', ' + ll[1].toFixed(6) + '</div>'
                        + '<div class="acoes"><button type="button" onclick="navigator.clipboard.writeText(\'' + ll[0].toFixed(6) + ', ' + ll[1].toFixed(6) + '\');this.textContent=\'Copiado!\'">📋 Copiar coordenadas</button></div></div>').openPopup();
                map.setView(ll, 18); b.textContent = '📍 Onde estou';
            }, function () { b.textContent = '📍 Onde estou'; alert('Não deu para pegar a localização. Permita o acesso à localização para este site.'); }, { enableHighAccuracy: true, timeout: 15000 });
        });

        // ----- Tocar no mapa: coordenadas do ponto (para cadastrar cliente/CTO)
        map.on('click', function (e) {
            var t = e.latlng.lat.toFixed(6) + ', ' + e.latlng.lng.toFixed(6);
            L.popup().setLatLng(e.latlng).setContent('<div class="popup"><div class="m">Coordenadas deste ponto</div><b>' + t + '</b>'
                + '<div class="acoes"><button type="button" onclick="navigator.clipboard.writeText(\'' + t + '\');this.textContent=\'Copiado!\'">📋 Copiar</button>'
                + '<a href="' + rota(e.latlng.lat.toFixed(6), e.latlng.lng.toFixed(6)) + '" target="_blank" rel="noopener">🧭 Como chegar</a></div></div>').openOn(map);
        });
    });
    </script>
@endpush
