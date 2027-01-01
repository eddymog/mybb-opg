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

    // Fuegos artificiales: decorativos, se apagan con "reducir movimiento" y solo animan mientras hay partículas.
    var sinMovimiento = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var movil = window.innerWidth < 700;
    var PALETA_FUEGOS = ['#ffd700', '#ffffff', '#1b93ed', '#8f59f7', '#ff5d7a', '#ff9f1c'];
    var COLORES_TIER = {
        comun: ['#7f9a9c', '#ffffff'],
        infrecuente: ['#ffffff', '#ffd700', '#1b93ed'],
        raro: ['#1b93ed', '#ffffff', '#ffd700', '#5ec8ff'],
        mitico: ['#8f59f7', '#ffd700', '#ffffff', '#ff5d7a'],
        legendario: ['#ffd700', '#fff3b0', '#ff9f1c', '#ffffff']
    };
    var FORMAS = ['esfera', 'esfera', 'esfera', 'anillo', 'anillo', 'palmera', 'palmera', 'chisporroteo'];
    var sprites = {};
    // Halo de luz precalculado por color: pintar una imagen es mucho más barato que un degradado por partícula.
    function sprite(color) {
        if (!sprites[color]) {
            var c = document.createElement('canvas');
            c.width = c.height = 48;
            var g = c.getContext('2d');
            var d = g.createRadialGradient(24, 24, 0, 24, 24, 24);
            d.addColorStop(0, '#ffffff');
            d.addColorStop(0.18, color);
            d.addColorStop(0.5, color + '66');
            d.addColorStop(1, color + '00');
            g.fillStyle = d;
            g.fillRect(0, 0, 48, 48);
            sprites[color] = c;
        }
        return sprites[color];
    }
    function Fuegos(canvas) {
        var ctx = canvas.getContext('2d');
        var particulas = [], cohetes = [], cuadro = 0, ancho = 0, alto = 0;
        var dpr = Math.min(window.devicePixelRatio || 1, movil ? 1.5 : 2);
        function medir() {
            var r = canvas.getBoundingClientRect();
            ancho = r.width; alto = r.height;
            canvas.width = Math.max(1, Math.round(ancho * dpr));
            canvas.height = Math.max(1, Math.round(alto * dpr));
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        }
        function ajustar(n) { return movil ? Math.max(12, Math.round(n * 0.6)) : n; }
        function estallar(x, y, colores, n, forma) {
            if (particulas.length > (movil ? 260 : 460)) { return; }
            n = ajustar(n);
            particulas.push({x: x, y: y, vx: 0, vy: 0, vida: 0.34, paso: 0.03, color: '#ffffff', radio: 26, destello: true});
            var i, ang, vel;
            if (forma === 'anillo') {
                var inclinacion = 0.35 + Math.random() * 0.65;
                for (i = 0; i < n; i++) {
                    ang = (i / n) * Math.PI * 2;
                    particulas.push({x: x, y: y, vx: Math.cos(ang) * 3.4, vy: Math.sin(ang) * 3.4 * inclinacion, vida: 1, paso: 0.012,
                        color: colores[i % colores.length], radio: 3.2, caida: 0.02});
                }
            } else if (forma === 'palmera') {
                for (i = 0; i < Math.round(n * 0.4); i++) {
                    ang = -Math.PI / 2 + (Math.random() - 0.5) * 2.6;
                    vel = 2.6 + Math.random() * 3.2;
                    particulas.push({x: x, y: y, vx: Math.cos(ang) * vel, vy: Math.sin(ang) * vel, vida: 1.25, paso: 0.01,
                        color: colores[i % colores.length], radio: 3.6, caida: 0.085});
                }
            } else if (forma === 'chisporroteo') {
                for (i = 0; i < Math.round(n * 0.8); i++) {
                    ang = Math.random() * Math.PI * 2;
                    vel = 0.6 + Math.random() * 2.4;
                    particulas.push({x: x, y: y, vx: Math.cos(ang) * vel, vy: Math.sin(ang) * vel, vida: 1 + Math.random() * 0.5, paso: 0.009,
                        color: colores[i % colores.length], radio: 2.6, caida: 0.03, titila: true});
                }
            } else {
                for (i = 0; i < n; i++) {
                    ang = Math.random() * Math.PI * 2;
                    vel = 1.2 + Math.random() * 4.4;
                    particulas.push({x: x, y: y, vx: Math.cos(ang) * vel, vy: Math.sin(ang) * vel, vida: 1, paso: 0.014,
                        color: colores[i % colores.length], radio: 2.8 + Math.random() * 2.2, caida: 0.045});
                }
            }
            arrancar();
        }
        function lanzar(colores, n, x, destino, forma) {
            if (!ancho) { medir(); }
            cohetes.push({x: x === undefined ? ancho * (0.06 + Math.random() * 0.88) : x, y: alto + 6,
                destino: destino === undefined ? alto * (0.1 + Math.random() * 0.5) : destino,
                colores: colores, n: n || 44, forma: forma || FORMAS[Math.floor(Math.random() * FORMAS.length)]});
            arrancar();
        }
        // Lluvia de chispas que cae desde arriba (final de los premios Legendarios)
        function lluvia(colores, n) {
            if (!ancho) { medir(); }
            n = ajustar(n);
            for (var i = 0; i < n; i++) {
                particulas.push({x: Math.random() * ancho, y: -10 - Math.random() * alto * 0.4, vx: (Math.random() - 0.5) * 0.5, vy: 1 + Math.random() * 1.6,
                    vida: 1.6, paso: 0.008, color: colores[i % colores.length], radio: 2.4 + Math.random() * 1.8, caida: 0.004, titila: true});
            }
            arrancar();
        }
        function pintar() {
            cuadro = 0;
            // Estela: en vez de borrar del todo, se desvanece lo dibujado en el cuadro anterior.
            ctx.globalCompositeOperation = 'destination-out';
            ctx.fillStyle = 'rgba(0,0,0,0.2)';
            ctx.fillRect(0, 0, ancho, alto);
            ctx.globalCompositeOperation = 'source-over';
            cohetes = cohetes.filter(function (c) {
                c.y -= 6.5;
                ctx.globalAlpha = 1;
                ctx.drawImage(sprite('#fff3b0'), c.x - 9, c.y - 9, 18, 18);
                if (c.y <= c.destino) { estallar(c.x, c.y, c.colores, c.n, c.forma); return false; }
                return true;
            });
            particulas = particulas.filter(function (p) {
                p.x += p.vx; p.y += p.vy;
                if (!p.destello) { p.vx *= 0.986; p.vy = p.vy * 0.986 + (p.caida || 0.045); }
                p.vida -= p.paso || 0.014;
                if (p.vida <= 0) { return false; }
                var a = Math.min(1, p.vida * 1.6);
                if (p.titila && Math.random() < 0.3) { a *= 0.35; }
                ctx.globalAlpha = Math.max(0, a);
                var t = p.destello ? p.radio * (2.4 - p.vida * 4) : p.radio * 2.6;
                ctx.drawImage(sprite(p.color), p.x - t / 2, p.y - t / 2, t, t);
                return true;
            });
            ctx.globalAlpha = 1;
            if (particulas.length || cohetes.length) { arrancar(); } else { ctx.clearRect(0, 0, ancho, alto); }
        }
        function arrancar() { if (!cuadro && !document.hidden) { cuadro = requestAnimationFrame(pintar); } }
        window.addEventListener('resize', medir);
        medir();
        return {lanzar: lanzar, lluvia: lluvia, medir: medir};
    }

    // Fondo: un estallido cada pocos segundos, en un sitio distinto de la ventana, mientras la pestaña está activa
    if (!sinMovimiento && window.requestAnimationFrame) {
        var fondo = document.createElement('canvas');
        fondo.id = 'rf-fuegos';
        fondo.setAttribute('aria-hidden', 'true');
        document.body.appendChild(fondo);
        var fuegosFondo = Fuegos(fondo);
        var ambiente = function () {
            if (!document.hidden) { fuegosFondo.lanzar(PALETA_FUEGOS, 40 + Math.floor(Math.random() * 20)); }
        };
        setTimeout(ambiente, 700);
        setInterval(ambiente, movil ? 3400 : 2300);
    }

    // Revelación de premio: más fuegos cuanto mejor es el tier
    var fuegosPremio = null;
    function celebrar(tier) {
        var plan = {
            infrecuente: {rafagas: 1, formas: ['esfera']},
            raro: {rafagas: 2, formas: ['esfera', 'anillo']},
            mitico: {rafagas: 4, formas: ['anillo', 'esfera', 'anillo', 'chisporroteo']},
            legendario: {rafagas: 8, formas: ['palmera', 'esfera', 'anillo', 'palmera', 'chisporroteo', 'esfera', 'palmera', 'anillo']}
        }[tier];
        if (sinMovimiento || !plan || !window.requestAnimationFrame) { return; }
        var dlg = document.getElementById('rf-dialogo');
        var lienzoPremio = document.getElementById('rf-fuegos-premio');
        if (!lienzoPremio) {
            lienzoPremio = document.createElement('canvas');
            lienzoPremio.id = 'rf-fuegos-premio';
            lienzoPremio.setAttribute('aria-hidden', 'true');
            dlg.appendChild(lienzoPremio);
            fuegosPremio = Fuegos(lienzoPremio);
        }
        fuegosPremio.medir();
        var colores = COLORES_TIER[tier] || PALETA_FUEGOS;
        var w = window.innerWidth, h = window.innerHeight;
        for (var i = 0; i < plan.rafagas; i++) {
            (function (k) {
                setTimeout(function () {
                    fuegosPremio.lanzar(colores, tier === 'legendario' ? 76 : 56, w * (0.1 + Math.random() * 0.8), h * (0.12 + Math.random() * 0.36), plan.formas[k % plan.formas.length]);
                }, k * 260);
            })(i);
        }
        if (tier === 'legendario') {
            setTimeout(function () { fuegosPremio.lluvia(colores, 70); }, 900);
            setTimeout(function () { fuegosPremio.lluvia(colores, 50); }, 1900);
        }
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
        celebrar(d.tier);
        modal.addEventListener('close', function () {
            // Actualizar el historial y el stock también al cerrar con Esc.
            if (!modal.open) { location.reload(); }
        });
    }

    // Vídeo de Año Nuevo: se reproduce (horizontal) mientras el servidor sortea; el premio se revela al terminar o saltarlo.
    function reproducirVideo() {
        var dlg = document.getElementById('rf-video-dialogo');
        var video = document.getElementById('rf-video');
        if (!dlg || !video || !dlg.showModal || (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) { return null; }
        var hecho = false, alFin;
        var fin = new Promise(function (ok) { alFin = ok; });
        function cerrar() {
            if (hecho) { return; }
            hecho = true;
            video.pause();
            if (dlg.open) { dlg.close(); }
            alFin();
        }
        video.addEventListener('ended', cerrar);
        video.addEventListener('error', cerrar);
        dlg.addEventListener('cancel', function () { cerrar(); });
        document.getElementById('rf-video-saltar').onclick = cerrar;
        video.currentTime = 0;
        dlg.showModal();
        var p = video.play();
        if (p && p.catch) {
            p.catch(function () {
                video.muted = true;
                var q = video.play();
                if (q && q.catch) { q.catch(cerrar); }
            });
        }
        return {fin: fin, cerrar: cerrar};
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
        var vid = campo ? null : reproducirVideo();
        fetch(location.pathname, {
            method: 'POST', credentials: 'same-origin', body: datos,
            headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}
        }).then(function (r) { return r.json(); }).then(function (r) {
            if (vid && r.success) { return vid.fin.then(function () { return r; }); }
            if (vid) { vid.cerrar(); }
            return r;
        }).then(function (r) {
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
            if (vid) { vid.cerrar(); }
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
            var vid = reproducirVideo();
            fetch(location.pathname, {
                method: 'POST', credentials: 'same-origin', body: datos,
                headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}
            }).then(function (r) { return r.json(); }).then(function (r) {
                if (vid && r.success) { return vid.fin.then(function () { return r; }); }
                if (vid) { vid.cerrar(); }
                return r;
            }).then(function (r) {
                ocupado = false;
                probar.disabled = false;
                var d = r.data || {};
                aviso.textContent = r.message || '';
                if (!r.success) { aviso.classList.add('err'); return; }
                revelar(d);
            }).catch(function () {
                if (vid) { vid.cerrar(); }
                ocupado = false;
                probar.disabled = false;
                aviso.classList.add('err');
                aviso.textContent = 'No se pudo completar la prueba.';
            });
        });
    }
})();
