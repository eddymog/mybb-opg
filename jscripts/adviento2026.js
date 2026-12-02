(function () {
    'use strict';

    var app = document.getElementById('adviento2026');
    if (!app) {
        return;
    }

    var reducir = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var modal = document.getElementById('adv-modal');
    var panelModal = modal ? modal.querySelector('[role="dialog"]') : null;
    var cerrarModal = document.getElementById('adv-modal-cerrar');
    var premioModal = document.getElementById('adv-modal-premio');
    var videoOverlay = document.getElementById('adv-video');
    var videoPanel = videoOverlay ? videoOverlay.querySelector('[role="dialog"]') : null;
    var videoApertura = document.getElementById('adv-video-reproductor');
    var mensajes = document.getElementById('adv-mensajes');
    var celebracion = document.getElementById('adv-celebracion');
    var progreso = document.getElementById('adv-progreso');
    var progresoTexto = document.getElementById('adv-progreso-texto');
    var progresoBarra = document.getElementById('adv-progreso-barra');
    var devolverFoco = null;
    var temporizadorCelebracion = null;
    var recompensaPendiente = null;
    var videosApertura = [
        '/images/op/adviento2026/adviento1.mp4',
        '/images/op/adviento2026/adviento2.mp4'
    ];

    function crearNieve(contenedor, cantidad) {
        if (!contenedor || reducir) {
            return;
        }
        for (var i = 0; i < cantidad; i++) {
            var copo = document.createElement('i');
            copo.className = 'adv-copo fa fa-snowflake-o';
            copo.style.left = ((i * 37) % 101) + '%';
            copo.style.setProperty('--duracion', (7 + (i % 6)) + 's');
            copo.style.setProperty('--retraso', (-1 * (i % 8)) + 's');
            copo.style.setProperty('--deriva', ((i % 2 ? 1 : -1) * (12 + (i % 5) * 4)) + 'px');
            copo.style.fontSize = (7 + (i % 4) * 3) + 'px';
            contenedor.appendChild(copo);
        }
    }

    function limpiarCelebracion() {
        if (temporizadorCelebracion) {
            window.clearTimeout(temporizadorCelebracion);
            temporizadorCelebracion = null;
        }
        if (celebracion) {
            celebracion.textContent = '';
        }
    }

    function pausarCelebracion() {
        if (temporizadorCelebracion) {
            window.clearTimeout(temporizadorCelebracion);
            temporizadorCelebracion = null;
        }
    }

    function reanudarCelebracion() {
        if (!document.hidden && celebracion && celebracion.children.length && !temporizadorCelebracion) {
            temporizadorCelebracion = window.setTimeout(limpiarCelebracion, 1100);
        }
    }

    function celebrar() {
        limpiarCelebracion();
        if (!celebracion || reducir) {
            return;
        }
        for (var i = 0; i < 12; i++) {
            var destello = document.createElement('i');
            destello.className = 'adv-destello fa ' + (i % 2 ? 'fa-star' : 'fa-snowflake-o');
            var angulo = (Math.PI * 2 * i) / 12;
            destello.style.setProperty('--x', Math.cos(angulo) * (90 + (i % 3) * 20) + 'px');
            destello.style.setProperty('--y', Math.sin(angulo) * (70 + (i % 3) * 16) + 'px');
            celebracion.appendChild(destello);
        }
        temporizadorCelebracion = window.setTimeout(limpiarCelebracion, 1100);
    }

    function abrirDialogo(nombre, origen) {
        if (!modal || !panelModal || !premioModal) {
            return;
        }
        devolverFoco = origen || document.activeElement;
        premioModal.textContent = nombre;
        modal.hidden = false;
        document.body.style.overflow = 'hidden';
        panelModal.focus();
        celebrar();
    }

    function cerrarDialogo() {
        if (!modal || modal.hidden) {
            return;
        }
        limpiarCelebracion();
        modal.hidden = true;
        document.body.style.overflow = '';
        if (devolverFoco && document.contains(devolverFoco)) {
            devolverFoco.focus();
        }
        devolverFoco = null;
    }

    function terminarVideoApertura() {
        if ((!videoOverlay || videoOverlay.hidden) && !recompensaPendiente) {
            return;
        }
        if (videoApertura) {
            videoApertura.pause();
            videoApertura.removeAttribute('src');
            videoApertura.removeAttribute('controls');
            videoApertura.muted = false;
            videoApertura.load();
        }
        if (videoOverlay) {
            videoOverlay.hidden = true;
        }
        var recompensa = recompensaPendiente;
        recompensaPendiente = null;
        if (recompensa) {
            abrirDialogo(recompensa.nombre, recompensa.origen);
        } else {
            document.body.style.overflow = '';
        }
    }

    function mostrarVideoApertura(nombre, origen) {
        if (!videoOverlay || !videoPanel || !videoApertura || !videosApertura.length) {
            abrirDialogo(nombre, origen);
            return;
        }
        recompensaPendiente = {nombre: nombre, origen: origen};
        var indice = Math.floor(Math.random() * videosApertura.length);
        videoApertura.src = videosApertura[indice];
        videoOverlay.hidden = false;
        document.body.style.overflow = 'hidden';
        videoPanel.focus();
        var intento = videoApertura.play();
        if (intento && intento.catch) {
            intento.catch(function () {
                videoApertura.muted = true;
                videoApertura.controls = true;
                videoApertura.play().catch(terminarVideoApertura);
            });
        }
    }

    function anunciar(texto, error) {
        if (!mensajes) {
            return;
        }
        mensajes.textContent = '';
        var aviso = document.createElement('p');
        aviso.className = 'adv-mensaje' + (error ? ' adv-mensaje--error' : '');
        aviso.setAttribute('role', error ? 'alert' : 'status');
        aviso.textContent = texto;
        mensajes.appendChild(aviso);
    }

    function marcarAbierta(form, nombre) {
        var celda = form.closest('.adv-dia');
        if (!celda) {
            return;
        }
        var dia = celda.getAttribute('data-dia');
        var puerta = document.createElement('div');
        puerta.className = 'adv-puerta';
        puerta.tabIndex = -1;
        puerta.setAttribute('aria-label', 'Casilla ' + dia + ': Abierta');
        puerta.innerHTML = '<span class="adv-puerta__numero" aria-hidden="true"></span>'
            + '<span class="adv-puerta__icono fa fa-gift" aria-hidden="true"></span>'
            + '<span class="adv-puerta__premio"></span>';
        puerta.querySelector('.adv-puerta__numero').textContent = dia;
        puerta.querySelector('.adv-puerta__premio').textContent = nombre;
        form.replaceWith(puerta);
        celda.className = 'adv-dia adv-dia--abierta adv-dia--revelada';
        celda.setAttribute('data-estado', 'abierta');
        return puerta;
    }

    function actualizarProgreso() {
        if (!progreso || !progresoTexto || !progresoBarra) {
            return;
        }
        var valor = Math.min(31, (Number(progreso.getAttribute('data-valor')) || 0) + 1);
        progreso.setAttribute('data-valor', String(valor));
        progreso.setAttribute('aria-label', valor + ' de 31 casillas abiertas');
        progresoTexto.textContent = valor + ' de 31';
        progresoBarra.setAttribute('aria-valuenow', String(valor));
        var relleno = progresoBarra.querySelector('.adv-progreso__barra');
        if (relleno) {
            relleno.style.width = Math.round((valor / 31) * 100) + '%';
        }
    }

    function escribir(id, valor) {
        var elemento = document.getElementById(id);
        if (elemento) {
            elemento.textContent = String(valor);
        }
    }

    function actualizarEstadisticas(estadisticas) {
        if (!estadisticas || !estadisticas.resumen || !estadisticas.personal) {
            return;
        }
        escribir('adv-stat-regalos', estadisticas.resumen.regalos);
        escribir('adv-stat-participantes', estadisticas.resumen.participantes);
        escribir('adv-stat-hoy', estadisticas.resumen.hoy);
        escribir('adv-stat-perfectos', estadisticas.resumen.perfectos);
        escribir('adv-personal-abiertas', estadisticas.personal.abiertas);
        escribir('adv-personal-perdidas', estadisticas.personal.perdidas);
        escribir('adv-personal-asistencia', estadisticas.personal.asistencia === null
            ? 'Todavia sin dias cerrados' : estadisticas.personal.asistencia + '%');
        escribir('adv-personal-racha', estadisticas.personal.racha_actual);
        escribir('adv-personal-mejor-racha', estadisticas.personal.mejor_racha);
        escribir('adv-personal-posicion', estadisticas.personal.posicion === null
            ? 'Sin clasificar' : '#' + estadisticas.personal.posicion);

        if (estadisticas.dia) {
            var dia = app.querySelector('[data-dia-actividad="' + Number(estadisticas.dia.numero) + '"]');
            if (dia) {
                var valor = dia.querySelector('[data-aperturas-dia]');
                if (valor) {
                    valor.textContent = String(estadisticas.dia.aperturas);
                }
                dia.setAttribute('aria-label', 'Dia ' + Number(estadisticas.dia.numero) + ': '
                    + Number(estadisticas.dia.aperturas) + ' aperturas completadas');
            }
            var valores = Array.prototype.map.call(app.querySelectorAll('[data-aperturas-dia]'), function (nodo) {
                return Number(nodo.textContent) || 0;
            });
            var maximo = Math.max.apply(null, [1].concat(valores));
            app.querySelectorAll('[data-dia-actividad]').forEach(function (item, indice) {
                var barra = item.querySelector('[data-barra-dia]');
                if (barra) {
                    barra.style.height = Math.round((valores[indice] / maximo) * 100) + '%';
                }
            });
        }
    }

    function reclamar(event) {
        var form = event.currentTarget;
        if (!window.fetch || form.dataset.submitting === 'true') {
            return;
        }
        event.preventDefault();
        var button = form.querySelector('button[type="submit"]');
        var celda = form.closest('.adv-dia');
        form.dataset.submitting = 'true';
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        if (celda) {
            celda.classList.add('adv-dia--abriendo');
        }
        var accion = button.querySelector('.adv-abrir__accion');
        if (accion) {
            accion.textContent = 'Abriendo...';
        }

        window.fetch(window.location.href, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            body: new FormData(form)
        }).then(function (respuesta) {
            return respuesta.json().then(function (payload) {
                return {ok: respuesta.ok, payload: payload};
            });
        }).then(function (resultado) {
            var payload = resultado.payload || {};
            var recuperada = payload.code === 'already_claimed' && payload.data;
            if ((!resultado.ok && !recuperada) || !payload.data || !payload.data.nombre) {
                throw new Error(payload.message || 'No se pudo abrir la casilla. Intentalo de nuevo.');
            }
            var nombre = String(payload.data.nombre);
            var puertaAbierta = marcarAbierta(form, nombre);
            actualizarProgreso();
            actualizarEstadisticas(payload.data.estadisticas);
            anunciar(payload.message || 'Casilla abierta correctamente.', false);
            mostrarVideoApertura(nombre, puertaAbierta || celda);
        }).catch(function (error) {
            form.dataset.submitting = 'false';
            button.disabled = false;
            button.removeAttribute('aria-busy');
            if (celda) {
                celda.classList.remove('adv-dia--abriendo');
            }
            if (accion) {
                accion.textContent = 'Abrir hoy';
            }
            anunciar(error.message || 'No se pudo abrir la casilla.', true);
        });
    }

    app.querySelectorAll('.adv-form').forEach(function (form) {
        form.addEventListener('submit', reclamar);
    });
    if (cerrarModal) {
        cerrarModal.addEventListener('click', cerrarDialogo);
    }
    if (videoApertura) {
        videoApertura.addEventListener('ended', terminarVideoApertura);
        videoApertura.addEventListener('error', terminarVideoApertura);
    }
    document.addEventListener('keydown', function (event) {
        if (videoOverlay && !videoOverlay.hidden) {
            if (event.key === 'Tab') {
                event.preventDefault();
                videoPanel.focus();
            }
            return;
        }
        if (!modal || modal.hidden) {
            return;
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            cerrarDialogo();
            return;
        }
        if (event.key === 'Tab') {
            event.preventDefault();
            (document.activeElement === cerrarModal ? panelModal : cerrarModal).focus();
        }
    });
    document.addEventListener('visibilitychange', function () {
        app.classList.toggle('adv-is-paused', document.hidden);
        if (document.hidden) {
            pausarCelebracion();
        } else {
            reanudarCelebracion();
        }
    });
    app.querySelectorAll('[data-adv-nieve]').forEach(function (contenedor) {
        crearNieve(contenedor, Number(contenedor.getAttribute('data-cantidad')) || 10);
    });
}());
