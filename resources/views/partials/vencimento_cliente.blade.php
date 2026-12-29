{{-- Preenche o "Primeiro Vencimento" com o próximo dia de vencimento cadastrado no cliente (<option data-dia="10">).
     Se a pessoa mudar a data na mão, não mexe mais. --}}
<script>
(function () {
    var sel = document.getElementById('cliente_id'), data = document.getElementById('primeiro_vencimento');
    if (!sel || !data) return;
    var aviso = document.createElement('small');
    aviso.style.cssText = 'display:block;color:#64748b;font-size:12px;margin-top:4px;';
    data.parentNode.appendChild(aviso);
    var mexeuNaMao = {{ old('primeiro_vencimento') ? 'true' : 'false' }};
    data.addEventListener('input', function () { mexeuNaMao = true; aviso.textContent = ''; });

    function proxima(dia) {
        var hoje = new Date(); hoje.setHours(0, 0, 0, 0);
        var ano = hoje.getFullYear(), mes = hoje.getMonth();
        for (var i = 0; i < 2; i++) {
            var ultimo = new Date(ano, mes + i + 1, 0).getDate();
            var d = new Date(ano, mes + i, Math.min(dia, ultimo));
            if (d >= hoje) return d;
        }
        return d;
    }
    var p2 = function (n) { return (n < 10 ? '0' : '') + n; };

    function aplicar() {
        var o = sel.options[sel.selectedIndex], dia = o ? parseInt(o.getAttribute('data-dia'), 10) : NaN;
        if (!o || !o.value) { aviso.textContent = ''; return; }
        if (!(dia >= 1 && dia <= 31)) { aviso.textContent = 'Este cliente não tem dia de vencimento no cadastro.'; return; }
        if (mexeuNaMao) { aviso.textContent = 'Dia de vencimento do cliente: ' + dia + ' (você escolheu outra data).'; return; }
        var d = proxima(dia);
        data.value = d.getFullYear() + '-' + p2(d.getMonth() + 1) + '-' + p2(d.getDate());
        aviso.textContent = '✔ Dia de vencimento do cliente: ' + dia + ' (preenchido automaticamente; pode mudar).';
    }
    sel.addEventListener('change', aplicar);
    if (sel.value) aplicar();
})();
</script>
