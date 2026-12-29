@extends('layouts.app')

@section('title', 'WhatsApp')
@section('page-title', 'WhatsApp')

@section('content')
    @if(session('error'))<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>@endif
    @if(!$config->ligado())
        <div class="alert alert-danger">
            O WhatsApp está desligado.
            @if((auth()->user()->nivel ?? '') === 'Administrador')
                <a href="{{ route('whatsapp.config.index') }}">Configurar agora</a>.
            @else
                Peça ao Administrador para configurar.
            @endif
        </div>
    @endif

    <style>
        .wa-wrap{display:flex;height:calc(100vh - 190px);min-height:420px;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;background:#fff}
        .wa-lista{width:320px;border-right:1px solid #e2e8f0;display:flex;flex-direction:column}
        .wa-lista .topo{padding:10px;border-bottom:1px solid #e2e8f0}
        .wa-itens{overflow-y:auto;flex:1}
        .wa-item{padding:10px 12px;border-bottom:1px solid #f1f5f9;cursor:pointer}
        .wa-item:hover,.wa-item.ativo{background:#f0fdf4}
        .wa-item .t{font-weight:bold;display:flex;justify-content:space-between;gap:6px}
        .wa-item .u{font-size:12px;color:#64748b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .wa-badge{background:#16a34a;color:#fff;border-radius:10px;padding:0 7px;font-size:11px}
        .wa-chat{flex:1;display:flex;flex-direction:column;min-width:0}
        .wa-cab{padding:10px 14px;border-bottom:1px solid #e2e8f0;display:flex;gap:10px;align-items:center}
        .wa-msgs{flex:1;overflow-y:auto;padding:14px;background:#efeae2}
        .wa-m{max-width:70%;margin-bottom:8px;padding:7px 10px;border-radius:8px;white-space:pre-wrap;word-wrap:break-word;font-size:14px;box-shadow:0 1px 1px rgba(0,0,0,.08)}
        .wa-m.entrada{background:#fff;margin-right:auto}
        .wa-m.saida{background:#d9fdd3;margin-left:auto}
        .wa-m .info{font-size:11px;color:#64748b;text-align:right;margin-top:2px}
        .wa-audio{width:280px;max-width:100%;height:40px;display:block}
        .wa-img{max-width:260px;max-height:320px;border-radius:6px;display:block}
        .wa-fig{width:140px;height:140px;object-fit:contain;display:block}
        .wa-doc{display:inline-block;font-weight:600;color:#0369a1}
        .wa-m.erro{background:#fee2e2}
        .wa-env{display:flex;gap:8px;padding:10px;border-top:1px solid #e2e8f0}
        .wa-env textarea{flex:1;resize:none}
        @media(max-width:800px){.wa-lista{width:100%;display:var(--lista,flex)}.wa-chat{display:var(--chat,none)}}
    </style>

    <div class="wa-wrap" id="wa">
        <div class="wa-lista">
            <div class="topo">
                <input class="form-control" id="busca" placeholder="Buscar nome ou número" oninput="carregarConversas()">
                <form method="POST" action="{{ route('whatsapp.nova') }}" style="display:flex;gap:6px;margin-top:6px;">
                    @csrf
                    <input class="form-control" name="telefone" placeholder="Novo: (73) 99999-9999" required>
                    <button class="btn btn-sm btn-success" type="submit" title="Nova conversa"><i class="fas fa-plus"></i></button>
                </form>
            </div>
            <div class="wa-itens" id="lista"></div>
        </div>
        <div class="wa-chat">
            <div class="wa-cab" id="cab"><span style="color:#64748b;">Escolha uma conversa</span></div>
            <div class="wa-msgs" id="msgs"></div>
            <div id="aviso24" style="display:none;padding:6px 12px;background:#fef3c7;font-size:13px;">
                API oficial: o cliente não escreve há mais de 24h. A Meta só entrega texto livre se ele mandar mensagem primeiro (avisos automáticos usam os modelos aprovados).
            </div>
            <form class="wa-env" id="form-env" onsubmit="enviar(event)">
                <textarea class="form-control" id="texto" rows="2" placeholder="Digite a mensagem (Enter envia, Shift+Enter quebra linha)" disabled></textarea>
                <button class="btn btn-success" id="btn-env" type="submit" disabled><i class="fas fa-paper-plane"></i></button>
            </form>
        </div>
    </div>

    <script>
    (function () {
        var rotas = {
            conversas: @json(route('whatsapp.conversas')),
            mensagens: @json(route('whatsapp.mensagens', '__ID__')),
            enviar: @json(route('whatsapp.enviar', '__ID__')),
        };
        var csrf = @json(csrf_token());
        var atual = {{ (int) $conversaId }} || 0, ultimoId = 0, enviando = false;
        var statusTxt = {enviando: '…', enviada: '✓', entregue: '✓✓', lida: '✓✓ lida', erro: '⚠ erro', recebida: ''};

        function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; }
        function get(url) { return fetch(url, {headers: {'Accept': 'application/json'}}).then(function (r) { if (!r.ok) throw r.status; return r.json(); }); }

        window.carregarConversas = function () {
            var b = document.getElementById('busca').value;
            get(rotas.conversas + '?busca=' + encodeURIComponent(b)).then(function (lista) {
                var box = document.getElementById('lista'); box.innerHTML = '';
                if (!lista.length) box.appendChild(el('div', 'wa-item', 'Nenhuma conversa.'));
                lista.forEach(function (c) {
                    var it = el('div', 'wa-item' + (c.id === atual ? ' ativo' : ''));
                    var t = el('div', 't'); t.appendChild(el('span', '', c.titulo));
                    var dir = el('span'); if (c.nao_lidas) dir.appendChild(el('span', 'wa-badge', c.nao_lidas));
                    dir.appendChild(el('small', '', ' ' + (c.quando || ''))); t.appendChild(dir);
                    it.appendChild(t); it.appendChild(el('div', 'u', c.ultima || ('+' + c.telefone)));
                    it.onclick = function () { abrir(c.id); };
                    box.appendChild(it);
                });
            }).catch(function () {});
        };

        // Áudio, foto, vídeo e documento recebidos (o arquivo é buscado só quando aparece na tela)
        function midia(m) {
            var t = m.tipo, x;
            if (t === 'audio' || t === 'ptt') {
                x = document.createElement('audio'); x.controls = true; x.preload = 'none'; x.src = m.midia; x.className = 'wa-audio';
            } else if (t === 'image' || t === 'sticker') {
                x = document.createElement('a'); x.href = m.midia; x.target = '_blank';
                var img = document.createElement('img'); img.src = m.midia; img.loading = 'lazy'; img.className = t === 'sticker' ? 'wa-fig' : 'wa-img'; img.alt = 'foto';
                x.appendChild(img);
            } else if (t === 'video') {
                x = document.createElement('video'); x.controls = true; x.preload = 'none'; x.src = m.midia; x.className = 'wa-img';
            } else {
                x = el('a', 'wa-doc', '📄 Baixar arquivo'); x.href = m.midia; x.target = '_blank';
            }
            x.addEventListener('error', function () {
                var a = el('a', 'wa-doc', '⚠️ Não foi possível carregar. Tentar abrir'); a.href = m.midia; a.target = '_blank';
                if (x.parentNode) x.parentNode.replaceChild(a, x);
            }, true);
            return x;
        }

        function desenhar(m) {
            var d = el('div', 'wa-m ' + m.direcao + (m.status === 'erro' ? ' erro' : ''));
            d.dataset.id = m.id;
            if (m.midia) d.appendChild(midia(m));
            if (m.texto) d.appendChild(el('div', '', m.texto));
            var info = (m.origem && m.origem !== 'chat' ? '[' + m.origem + '] ' : '') + (m.por ? m.por + ' · ' : '') + m.quando + ' ' + (statusTxt[m.status] || '');
            var i = el('div', 'info', info); i.dataset.base = info.replace(/ [^ ]*$/, ''); d.appendChild(i);
            if (m.erro) d.appendChild(el('div', 'info', m.erro));
            return d;
        }

        function carregarMensagens(inicio) {
            if (!atual) return;
            var id = atual;
            get(rotas.mensagens.replace('__ID__', id) + (inicio ? '' : '?depois=' + ultimoId)).then(function (r) {
                if (id !== atual) return;
                var box = document.getElementById('msgs');
                var noFim = box.scrollHeight - box.scrollTop - box.clientHeight < 80;
                if (inicio) {
                    box.innerHTML = '';
                    var cab = document.getElementById('cab'); cab.innerHTML = '';
                    cab.appendChild(el('strong', '', r.conversa.titulo));
                    cab.appendChild(el('small', '', ' +' + r.conversa.telefone));
                    if (r.conversa.bloqueado) { var b = el('span', 'wa-badge', 'Bloqueado'); b.style.background = '#dc3545'; cab.appendChild(b); }
                    if (r.conversa.cliente_url) { var a = el('a', 'btn btn-sm btn-secondary', 'Ver cadastro'); a.href = r.conversa.cliente_url; a.style.marginLeft = 'auto'; cab.appendChild(a); }
                    document.getElementById('texto').disabled = false; document.getElementById('btn-env').disabled = false;
                }
                document.getElementById('aviso24').style.display = r.conversa.janela_fechada ? '' : 'none';
                r.mensagens.forEach(function (m) {
                    if (box.querySelector('[data-id="' + m.id + '"]')) return;
                    box.appendChild(desenhar(m)); ultimoId = Math.max(ultimoId, m.id);
                });
                Object.keys(r.status || {}).forEach(function (mid) {
                    var e = box.querySelector('[data-id="' + mid + '"] .info');
                    if (e && e.dataset.base !== undefined) e.textContent = e.dataset.base + ' ' + (statusTxt[r.status[mid]] || '');
                });
                if (inicio || noFim) box.scrollTop = box.scrollHeight;
            }).catch(function () {});
        }

        window.abrir = function (id) {
            atual = id; ultimoId = 0;
            history.replaceState(null, '', '?c=' + id);
            document.getElementById('wa').style.setProperty('--lista', 'none');
            document.getElementById('wa').style.setProperty('--chat', 'flex');
            carregarMensagens(true); carregarConversas();
        };

        window.enviar = function (ev) {
            ev.preventDefault();
            var t = document.getElementById('texto'), texto = t.value.trim();
            if (!texto || !atual || enviando) return;
            enviando = true;
            fetch(rotas.enviar.replace('__ID__', atual), {
                method: 'POST',
                headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf},
                body: JSON.stringify({texto: texto})
            }).then(function (r) { return r.json(); }).then(function (r) {
                if (r.ok) t.value = ''; else alert('Não enviou: ' + (r.erro || r.message || 'erro'));
                carregarMensagens(false); carregarConversas();
            }).catch(function () { alert('Falha de conexão.'); }).finally(function () { enviando = false; });
        };

        document.getElementById('texto').addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); document.getElementById('form-env').requestSubmit(); }
        });

        carregarConversas();
        if (atual) abrir(atual);
        setInterval(function () { carregarConversas(); carregarMensagens(false); }, 5000);
    })();
    </script>
@endsection
