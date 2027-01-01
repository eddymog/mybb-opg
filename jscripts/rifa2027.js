(function () {
    'use strict';
    var app = document.getElementById('rf-app');
    if (!app) { return; }
    var postKey = app.getAttribute('data-postkey');

    function nueva() {
        var a = new Uint8Array(16);
        (window.crypto || window.msCrypto).getRandomValues(a);
        return 'c' + Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
    }
    function poner(nombre, valor) {
        var nodos = document.querySelectorAll('[data-rf="' + nombre + '"]');
        for (var i = 0; i < nodos.length; i++) { nodos[i].textContent = valor; }
    }
    function numero(nombre) {
        var n = document.querySelector('[data-rf="' + nombre + '"]');
        return n ? parseInt(n.textContent, 10) || 0 : 0;
    }
    function escribir(caja, clase, html) { caja.className = 'rf-resultado ' + clase; caja.innerHTML = html; }
    function esc(t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; }

    // Cuenta atrás hasta el próximo reinicio de las 06:00 (hora de Madrid)
    var cuenta = document.getElementById('rf-cuenta');
    if (cuenta) {
        var reinicio = parseInt(cuenta.getAttribute('data-reinicio'), 10);
        var desfase = parseInt(cuenta.getAttribute('data-ahora'), 10) - Math.floor(Date.now() / 1000);
        var tic = function () {
            var resto = reinicio - (Math.floor(Date.now() / 1000) + desfase);
            if (resto <= 0) { cuenta.textContent = '00:00:00'; location.reload(); return; }
            var h = Math.floor(resto / 3600), m = Math.floor((resto % 3600) / 60), s = resto % 60;
            cuenta.textContent = [h, m, s].map(function (x) { return ('0' + x).slice(-2); }).join(':');
        };
        tic();
        setInterval(tic, 1000);
    }

    var ocupado = false;
    app.addEventListener('click', function (e) {
        var b = e.target.closest('[data-accion]');
        if (!b || b.disabled || ocupado) { return; }
        var accion = b.getAttribute('data-accion');
        var caja = document.getElementById('rf-resultado');
        var pregunta = '¿Quieres usar una papeleta para recibir un premio al azar?';
        if (accion !== 'canjear') {
            var precio = Number(document.getElementById('rf-comprar').dataset.precio);
            var saldo = numero('nikas') + (accion === 'comprar' ? -precio : precio);
            pregunta = '¿Quieres ' + b.textContent.trim().toLowerCase().replace('nikas', 'Nikas') + '? Tendrás ' + saldo + ' Nikas.';
        }
        if (!window.confirm(pregunta)) { return; }
        ocupado = true;
        escribir(caja, '', 'Procesando…');
        b.disabled = true;
        var datos = new URLSearchParams();
        datos.set('action', accion);
        datos.set('clave', nueva());
        datos.set('my_post_key', postKey);
        fetch(location.pathname, {
            method: 'POST', credentials: 'same-origin', body: datos,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (r) { return r.json(); }).then(function (r) {
            ocupado = false;
            var d = r.data || {};
            if (d.papeletas !== undefined) { poner('papeletas', d.papeletas); }
            if (d.nikas !== undefined) { poner('nikas', d.nikas); }
            if (d.estado) { app.dataset.estado = d.estado; }
            if (d.cupo_restante !== undefined) {
                poner('cupo', d.cupo_restante);
                app.querySelectorAll('[data-disponible]').forEach(function (marca, i) {
                    marca.dataset.disponible = i < d.cupo_restante ? '1' : '0';
                });
            }
            if (d.devolvible !== undefined) { poner('devolvible', d.devolvible); }
            if (r.success && accion === 'canjear') {
                escribir(caja, 'ok', 'Has recibido:<span class="rf-premio">' + esc(d.premio || '') + '</span>' + (d.tier ? '<small>Tier: ' + esc(d.tier) + '</small>' : ''));
            } else {
                escribir(caja, r.success ? 'ok' : 'err', esc(r.message || 'No se pudo completar la acción.'));
            }
            var c = document.getElementById('rf-canjear');
            if (c) {
                var sinCupo = d.cupo_restante !== undefined ? d.cupo_restante <= 0 : numero('cupo') <= 0;
                var cerrada = d.estado !== undefined && d.estado !== 'en_curso';
                c.disabled = !!(sinCupo || numero('papeletas') <= 0 || cerrada || ['not_started', 'paused', 'finished'].indexOf(r.code) >= 0);
                if (r.success && c.disabled) {
                    var aviso = document.getElementById('rf-motivo');
                    aviso.hidden = false;
                    aviso.textContent = cerrada ? 'La rifa terminó.' : sinCupo ? 'Ya usaste tus canjes de hoy.' : 'No tienes papeletas. Puedes comprarlas en la tienda.';
                    if (cerrada) { document.querySelector('.rf-estado').textContent = 'Terminada'; }
                }
            }
            var compra = document.getElementById('rf-comprar');
            if (compra) {
                var faltaSaldo = numero('nikas') < Number(compra.dataset.precio);
                var abierta = app.dataset.estado === 'en_curso' && r.code !== 'not_active';
                compra.disabled = faltaSaldo || !abierta;
                var motivo = document.getElementById('rf-motivo-compra');
                motivo.hidden = !compra.disabled;
                motivo.textContent = abierta ? 'No tienes Nikas suficientes.' : 'Solo puedes comprar durante la rifa.';
            }
            var dev = document.getElementById('rf-devolver');
            if (dev) { dev.disabled = numero('devolvible') <= 0; }
            if (!r.success && accion === 'canjear' && b) { b.disabled = ['quota_reached', 'no_tickets', 'not_started', 'paused', 'finished', 'not_eligible'].indexOf(r.code) >= 0; }
        }).catch(function () {
            ocupado = false;
            b.disabled = false;
            if (caja) { escribir(caja, 'err', 'No se pudo conectar. Inténtalo de nuevo.'); }
        });
    });
})();
