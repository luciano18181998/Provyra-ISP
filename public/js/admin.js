// Menu do painel. Celular: abre por cima, seções que abrem/fecham, busca e barra de atalhos embaixo.
// Computador: o botão ☰ recolhe/mostra o menu.
(function () {
    var botao = document.getElementById('sidebarToggle');
    var menu = document.querySelector('.sidebar');
    if (!menu) { return; }
    var lista = menu.querySelector('.sidebar-nav > ul');

    var fundo = document.createElement('div');
    fundo.className = 'menu-fundo';
    document.body.appendChild(fundo);

    function celular() { return window.matchMedia('(max-width: 768px)').matches; }
    function abrir() { menu.classList.add('open'); fundo.classList.add('ativo'); }
    function fechar() { menu.classList.remove('open'); fundo.classList.remove('ativo'); }

    if (botao) {
        botao.addEventListener('click', function () {
            if (celular()) {
                menu.classList.contains('open') ? fechar() : abrir();
            } else {
                document.body.classList.toggle('menu-recolhido');
                try { localStorage.setItem('menuRecolhido', document.body.classList.contains('menu-recolhido') ? '1' : ''); } catch (e) {}
            }
        });
    }
    var botaoBarra = document.getElementById('barraMenu');
    if (botaoBarra) { botaoBarra.addEventListener('click', function () { menu.classList.contains('open') ? fechar() : abrir(); }); }
    fundo.addEventListener('click', fechar);
    menu.addEventListener('click', function (e) { if (celular() && e.target.closest('.nav-item a')) { fechar(); } });
    window.addEventListener('resize', function () { if (!celular()) { fechar(); } });
    try { if (!celular() && localStorage.getItem('menuRecolhido')) { document.body.classList.add('menu-recolhido'); } } catch (e) {}

    if (!lista) { return; }

    // ---- Seções que abrem e fecham (GESTÃO DE CLIENTES, FINANCEIRO, ADMINISTRAÇÃO)
    var abertas = {};
    try { abertas = JSON.parse(localStorage.getItem('menuSecoes') || '{}'); } catch (e) {}
    var secoes = [];
    var atual = null;
    Array.prototype.forEach.call(lista.children, function (li) {
        if (li.classList.contains('nav-section')) {
            atual = { titulo: li, itens: [], nome: li.textContent.trim() };
            secoes.push(atual);
            li.setAttribute('role', 'button');
            li.setAttribute('tabindex', '0');
            li.insertAdjacentHTML('beforeend', '<i class="fas fa-chevron-down seta"></i>');
        } else if (li.classList.contains('logout')) {
            atual = null;
        } else if (atual) {
            atual.itens.push(li);
        }
    });

    function mostrarSecao(s, aberta) {
        s.titulo.classList.toggle('fechada', !aberta);
        s.itens.forEach(function (li) { li.classList.toggle('escondido-secao', !aberta); });
    }
    secoes.forEach(function (s) {
        var temAtivo = s.itens.some(function (li) { return li.classList.contains('active'); });
        var aberta = temAtivo || abertas[s.nome] === true;
        mostrarSecao(s, aberta);
        function alternar() {
            var abrirAgora = s.titulo.classList.contains('fechada');
            mostrarSecao(s, abrirAgora);
            abertas[s.nome] = abrirAgora;
            try { localStorage.setItem('menuSecoes', JSON.stringify(abertas)); } catch (e) {}
        }
        s.titulo.addEventListener('click', alternar);
        s.titulo.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); alternar(); } });
    });

    // ---- Buscar no menu
    var caixa = document.createElement('div');
    caixa.className = 'menu-busca';
    caixa.innerHTML = '<i class="fas fa-search"></i><input type="search" placeholder="Buscar no menu..." aria-label="Buscar no menu">';
    menu.querySelector('.sidebar-nav').insertBefore(caixa, lista);
    var campo = caixa.querySelector('input');
    function semAcento(t) { return t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
    campo.addEventListener('input', function () {
        var q = semAcento(campo.value.trim());
        lista.classList.toggle('buscando', q !== '');
        Array.prototype.forEach.call(lista.querySelectorAll('.nav-item'), function (li) {
            li.classList.toggle('nao-bate', q !== '' && semAcento(li.textContent).indexOf(q) === -1);
        });
        secoes.forEach(function (s) {
            var algum = s.itens.some(function (li) { return !li.classList.contains('nao-bate'); });
            s.titulo.classList.toggle('nao-bate', q !== '' && !algum);
        });
    });
    campo.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            var primeiro = lista.querySelector('.nav-item:not(.nao-bate):not(.logout) a');
            if (primeiro) { primeiro.click(); }
        }
    });
})();

/* Busca nas listas de seleção grandes (ex.: escolher o cliente ao gerar carnê/boleto/nota).
   Vale para <select name="cliente_id"> ou qualquer <select> com mais de 20 opções.
   Digita nome/CPF → aparecem sugestões embaixo → um toque escolhe. Para não ter: <select data-sem-busca>. */
(function () {
    var norm = function (t) {
        return (t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    };
    if (!document.getElementById('estiloBuscaSelect')) {
        var css = document.createElement('style');
        css.id = 'estiloBuscaSelect';
        css.textContent =
            '.busca-select{position:relative;margin-bottom:6px;}' +
            '.busca-select-lista{position:absolute;left:0;right:0;top:100%;z-index:1050;background:#fff;border:1px solid #cbd5e1;border-radius:8px;' +
            'box-shadow:0 8px 24px rgba(15,23,42,.15);max-height:320px;overflow-y:auto;display:none;margin-top:2px;}' +
            '.busca-select-lista.aberta{display:block;}' +
            '.busca-select-item{padding:10px 12px;cursor:pointer;border-bottom:1px solid #f1f5f9;font-size:14px;line-height:1.3;}' +
            '.busca-select-item:last-child{border-bottom:0;}' +
            '.busca-select-item:hover,.busca-select-item.ativo{background:#eff6ff;}' +
            '.busca-select-item small{display:block;color:#64748b;font-size:12px;}' +
            '.busca-select-vazio{padding:10px 12px;color:#64748b;font-size:13px;}';
        document.head.appendChild(css);
    }

    function enfeitar(sel) {
        if (sel.dataset.buscaPronta || sel.hasAttribute('data-sem-busca') || sel.multiple || sel.id === 'selectClienteOnt') return;
        var opcoes = Array.prototype.filter.call(sel.options, function (o) { return o.value !== ''; });
        if (sel.name !== 'cliente_id' && opcoes.length <= 20) return;
        sel.dataset.buscaPronta = '1';

        opcoes.forEach(function (o) {
            var t = norm(o.textContent);
            o.dataset.buscaTexto = t + ' ' + t.replace(/\D/g, '');
        });

        var caixa = document.createElement('div');
        caixa.className = 'busca-select';
        var campo = document.createElement('input');
        campo.type = 'search';
        campo.className = 'form-control';
        campo.autocomplete = 'off';
        campo.placeholder = '🔎 Digite o nome ou o CPF/CNPJ';
        var lista = document.createElement('div');
        lista.className = 'busca-select-lista';
        caixa.appendChild(campo);
        caixa.appendChild(lista);
        sel.parentNode.insertBefore(caixa, sel);

        var achadas = [], ativo = -1;

        function escolher(o) {
            sel.value = o.value;
            sel.dispatchEvent(new Event('change', { bubbles: true }));
            campo.value = '';
            fecharLista();
        }
        function fecharLista() { lista.classList.remove('aberta'); ativo = -1; }
        function marcar(i) {
            var itens = lista.querySelectorAll('.busca-select-item');
            Array.prototype.forEach.call(itens, function (el, j) { el.classList.toggle('ativo', j === i); });
            if (itens[i]) itens[i].scrollIntoView({ block: 'nearest' });
            ativo = i;
        }

        function buscar() {
            var q = norm(campo.value.trim()), dig = q.replace(/[.\-\/\s]/g, '');
            var soNumero = /^\d{3,}$/.test(dig);
            lista.innerHTML = '';
            if (!q) { fecharLista(); return; }
            achadas = opcoes.filter(function (o) {
                return o.dataset.buscaTexto.indexOf(q) !== -1 || (soNumero && o.dataset.buscaTexto.indexOf(dig) !== -1);
            });
            if (!achadas.length) {
                lista.innerHTML = '<div class="busca-select-vazio">Nenhum encontrado.</div>';
            }
            achadas.slice(0, 30).forEach(function (o) {
                var item = document.createElement('div');
                item.className = 'busca-select-item';
                var partes = o.textContent.trim().split(/\s+[-–—]\s+/);
                var nome = document.createElement('div');
                nome.textContent = partes.shift();
                item.appendChild(nome);
                if (partes.length) {
                    var det = document.createElement('small');
                    det.textContent = partes.join(' · ');
                    item.appendChild(det);
                }
                item.addEventListener('mousedown', function (e) { e.preventDefault(); escolher(o); });
                lista.appendChild(item);
            });
            if (achadas.length > 30) {
                var mais = document.createElement('div');
                mais.className = 'busca-select-vazio';
                mais.textContent = 'Mais ' + (achadas.length - 30) + '… continue digitando.';
                lista.appendChild(mais);
            }
            lista.classList.add('aberta');
            marcar(achadas.length ? 0 : -1);
        }

        campo.addEventListener('input', buscar);
        campo.addEventListener('focus', function () { if (campo.value.trim()) buscar(); });
        campo.addEventListener('blur', function () { setTimeout(fecharLista, 150); });
        campo.addEventListener('keydown', function (e) {
            var n = Math.min(achadas.length, 30);
            if (e.key === 'ArrowDown' && n) { e.preventDefault(); marcar((ativo + 1) % n); }
            else if (e.key === 'ArrowUp' && n) { e.preventDefault(); marcar((ativo - 1 + n) % n); }
            else if (e.key === 'Enter') { e.preventDefault(); if (ativo >= 0 && achadas[ativo]) escolher(achadas[ativo]); }
            else if (e.key === 'Escape') { fecharLista(); }
        });
    }

    function iniciar() {
        document.querySelectorAll('.page-content select, main select, form select').forEach(enfeitar);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
    else iniciar();
})();

/* Botão da lua/sol no topo: troca o tema e guarda a escolha neste aparelho. */
(function () {
    var botao = document.getElementById('botaoTema');
    if (!botao) { return; }
    var raiz = document.documentElement;
    function acertar() {
        var escuro = raiz.classList.contains('escuro');
        botao.querySelector('i').className = escuro ? 'fas fa-sun' : 'fas fa-moon';
        botao.title = escuro ? 'Tema claro' : 'Tema escuro';
        botao.setAttribute('aria-label', botao.title);
    }
    botao.addEventListener('click', function () {
        var escuro = raiz.classList.toggle('escuro');
        try { localStorage.setItem('tema', escuro ? 'escuro' : 'claro'); } catch (e) {}
        acertar();
    });
    acertar();
})();
