<div class="instalar-gestao" id="instalarGestao">
    <img src="/app/gestao-192.png" alt="">
    <div class="txt"><b>App {{ \App\Support\Marca::gestao() }}</b><br><span id="instalarGestaoTxt">Instale o painel no seu celular.</span></div>
    <button type="button" id="instalarGestaoBtn">Instalar</button>
    <a href="{{ \App\Support\Marca::apkGestao() ?? '#' }}" @if(!\App\Support\Marca::apkGestao()) data-sem-apk="1" @endif id="instalarGestaoApk" style="display:none;color:#93c5fd;font-weight:700;" download>Baixar APK</a>
    <button type="button" class="fechar" id="instalarGestaoFechar" aria-label="Fechar">×</button>
</div>
<script>
    (function () {
        if ('serviceWorker' in navigator) { navigator.serviceWorker.register('/sw-gestao.js').catch(function () {}); }
        var caixa = document.getElementById('instalarGestao'), pedido = null;
        var dentroDoApp = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone || document.referrer.indexOf('android-app://') === 0;
        var fechou = false;
        try { fechou = (Date.now() - (+localStorage.getItem('gestaoInstalarFechado') || 0)) < 30 * 864e5; } catch (e) {}
        if (dentroDoApp || fechou) { return; }
        var android = /android/i.test(navigator.userAgent);
        var apk = document.getElementById('instalarGestaoApk');
        if (android && !apk.hasAttribute('data-sem-apk')) { document.getElementById('instalarGestaoApk').style.display = 'inline'; caixa.style.display = 'flex'; document.getElementById('instalarGestaoBtn').style.display = 'none'; }
        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault(); pedido = e; caixa.style.display = 'flex';
            document.getElementById('instalarGestaoBtn').style.display = '';
        });
        document.getElementById('instalarGestaoBtn').addEventListener('click', function () {
            if (pedido) { pedido.prompt(); pedido.userChoice.finally(function () { pedido = null; caixa.style.display = 'none'; }); }
        });
        document.getElementById('instalarGestaoFechar').addEventListener('click', function () {
            caixa.style.display = 'none';
            try { localStorage.setItem('gestaoInstalarFechado', Date.now()); } catch (e) {}
        });
    })();
</script>
