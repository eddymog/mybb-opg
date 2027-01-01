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

    function respaldo(img) {
        img.addEventListener('error', function () { img.remove(); });
        if (img.complete && !img.naturalWidth) { img.remove(); }
    }
    app.querySelectorAll('.rf-imagen img').forEach(respaldo);

    var modal = document.getElementById('rf-dialogo');
    if (!modal) { return; }
    var boton = app.querySelector('[data-accion]');
    var accion = boton.dataset.accion;
    var campo = document.getElementById('rf-cantidad');
    var precio = Number(boton.dataset.precio);
    var aviso = document.getElementById('rf-resultado');
    var titulo = document.getElementById('rf-pregunta');
    var detalle = document.getElementById('rf-detalle');
    var confirmar = modal.querySelector('.btn-op');
    var pasos = app.querySelectorAll('[data-paso]');
    var intento = null;
    var ocupado = false;

    function calcular() {
        var saldo = numero('nikas');
        var max = app.dataset.estado === 'en_curso' && precio > 0 ? Math.floor(saldo / precio) : 0;
        var n = campo.valueAsNumber;
        campo.max = Math.max(1, max);
        campo.disabled = ocupado || !max;
        var valido = /^[1-9][0-9]*$/.test(campo.value) && n <= max;
        boton.disabled = ocupado || !valido;
        pasos[0].disabled = campo.disabled || !(n > 1);
        pasos[1].disabled = campo.disabled || !(n < max);
        boton.textContent = valido ? 'Comprar por ' + n * precio + ' Nikas' : 'Comprar papeletas';
        document.getElementById('rf-saldo-final').textContent = valido ?
            'Te quedarán ' + (saldo - n * precio) + ' Nikas y ' + (numero('papeletas') + n) + (numero('papeletas') + n === 1 ? ' papeleta.' : ' papeletas.') : '';
        var motivo = document.getElementById('rf-motivo-compra');
        motivo.hidden = valido;
        motivo.textContent = max ? 'Elige una cantidad entre 1 y ' + max + '.' :
            app.dataset.estado === 'en_curso' ? 'No tienes Nikas suficientes.' : 'Solo puedes comprar durante la rifa.';
    }
    if (campo) {
        campo.addEventListener('input', calcular);
        pasos.forEach(function (paso) {
            paso.addEventListener('click', function () {
                campo.value = Math.min(Number(campo.max), Math.max(1, campo.valueAsNumber + Number(paso.dataset.paso)));
                calcular();
            });
        });
        calcular();
    }

    function revelar(d) {
        modal.dataset.tier = d.tier;
        titulo.textContent = d.premio;
        detalle.textContent = d.rareza + (d.prueba ? ' · Prueba: no se guardó nada' : ' · Premio recibido');
        var emblema = document.getElementById('rf-emblema');
        emblema.appendChild(document.querySelector('.rf-saldo > span:last-child svg').cloneNode(true));
        if (d.imagen) {
            var img = new Image();
            img.alt = '';
            img.referrerPolicy = 'no-referrer';
            img.src = d.imagen;
            emblema.appendChild(img);
            respaldo(img);
        }
        if (d.tier === 'mitico' || d.tier === 'legendario') {
            for (var i = 0; i < 20; i++) {
                var chispa = document.createElement('i');
                chispa.setAttribute('aria-hidden', 'true');
                chispa.style.setProperty('--angulo', i * 18 + 'deg');
                chispa.style.animationDelay = (i % 4) * 0.08 + 's';
                emblema.appendChild(chispa);
            }
        }
        modal.querySelector('[value="cancelar"]').hidden = true;
        confirmar.textContent = 'Continuar';
        modal.showModal();
        modal.addEventListener('close', function () {
            // Actualizar el historial y el stock también al cerrar con Esc.
            if (!modal.open) { location.reload(); }
        });
    }

    boton.addEventListener('click', function () {
        if (ocupado || boton.disabled) { return; }
        if (campo) { calcular(); }
        if (boton.disabled) { return; }
        titulo.textContent = campo ? 'Comprar ' + campo.value + (campo.value === '1' ? ' papeleta' : ' papeletas') : '¿Canjear una papeleta?';
        detalle.textContent = campo ? 'Gastarás ' + campo.valueAsNumber * precio + ' Nikas. Te quedarán ' +
            (numero('nikas') - campo.valueAsNumber * precio) + ' Nikas. La compra es definitiva.' :
            'Recibirás un premio al azar. ' + (numero('cupo') === 1 ? 'Es tu último canje de hoy.' : 'Usarás uno de tus ' + numero('cupo') + ' canjes restantes.');
        modal.returnValue = '';
        modal.showModal();
    });

    modal.querySelector('form').addEventListener('submit', function (e) {
        if (modal.dataset.tier || e.submitter !== confirmar || ocupado) { return; }
        e.preventDefault();
        modal.close();
        var cantidad = campo ? campo.value : '1';
        if (!intento || intento.cantidad !== cantidad) {
            intento = {clave: nueva(), cantidad: cantidad};
        }
        ocupado = true;
        boton.disabled = true;
        if (campo) { calcular(); }
        app.setAttribute('aria-busy', 'true');
        aviso.className = 'rf-resultado';
        aviso.textContent = campo ? 'Procesando la compra…' : 'Sorteando tu premio…';
        var datos = new URLSearchParams({action: accion, clave: intento.clave, my_post_key: postKey});
        if (campo) { datos.set('cantidad', cantidad); }
        fetch(location.pathname, {
            method: 'POST', credentials: 'same-origin', body: datos,
            headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}
        }).then(function (r) { return r.json(); }).then(function (r) {
            intento = null;
            ocupado = false;
            app.removeAttribute('aria-busy');
            var d = r.data || {};
            if (!r.success) {
                aviso.classList.add('err');
                aviso.textContent = r.message || 'No se pudo completar la acción.';
                if (r.code === 'not_active') { app.dataset.estado = 'pausada'; }
                boton.disabled = ['not_started', 'paused', 'finished', 'no_tickets', 'quota_reached', 'inactive', 'not_eligible'].includes(r.code);
                if (campo) { calcular(); }
                return;
            }
            poner('papeletas', d.papeletas);
            poner('nikas', d.nikas);
            poner('cupo', d.cupo_restante);
            app.dataset.estado = d.estado;
            if (campo) {
                campo.value = 1;
                calcular();
                aviso.textContent = r.message;
            } else {
                aviso.textContent = 'Has recibido ' + d.premio + '.';
                app.querySelectorAll('[data-disponible]').forEach(function (marca, i) {
                    marca.dataset.disponible = i < d.cupo_restante ? '1' : '0';
                });
                revelar(d);
            }
        }).catch(function () {
            ocupado = false;
            app.removeAttribute('aria-busy');
            aviso.classList.add('err');
            aviso.textContent = 'No se pudo confirmar el resultado. Recarga la página para comprobar tu saldo.';
            boton.disabled = false;
            if (campo) { calcular(); }
        });
    });

    // Staff: probar el canje sin guardar nada (el servidor revierte la transacción)
    var probar = document.getElementById('rf-probar');
    if (probar) {
        probar.addEventListener('click', function () {
            if (ocupado) { return; }
            ocupado = true;
            probar.disabled = true;
            aviso.className = 'rf-resultado';
            aviso.textContent = 'Probando…';
            var datos = new URLSearchParams({action: 'probar_canje', tier: document.getElementById('rf-prueba-tier').value, my_post_key: postKey});
            fetch(location.pathname, {
                method: 'POST', credentials: 'same-origin', body: datos,
                headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}
            }).then(function (r) { return r.json(); }).then(function (r) {
                ocupado = false;
                probar.disabled = false;
                var d = r.data || {};
                aviso.textContent = r.message || '';
                if (!r.success) { aviso.classList.add('err'); return; }
                revelar(d);
            }).catch(function () {
                ocupado = false;
                probar.disabled = false;
                aviso.classList.add('err');
                aviso.textContent = 'No se pudo completar la prueba.';
            });
        });
    }
})();
