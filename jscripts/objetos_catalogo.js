/*
 * Catálogo de objetos (/op/objetos.php), rediseño compacto (#65, 215 sección 12.3).
 * Panel flotante con la ficha de cada icono, pedida bajo demanda a `?ficha=<id interno>`. Sin JavaScript, cada icono es un
 * enlace a `?objeto=ID#ID`, que muestra la ficha completa en la propia página. Este archivo no ejecuta texto como código, no usa manejadores
 * en línea ni almacenamiento del navegador. El HTML de la ficha lo genera y escapa el servidor; aun así se interpreta en un
 * <template> (inerte) antes de insertarlo.
 */
(function () {
    'use strict';

    var RETARDO_ABRIR = 250;
    var RETARDO_CERRAR = 200;
    var MARGEN = 8;
    var HUECO = 4;

    // Enlace antiguo `objetos.php#ID` cuyo objeto no está en la lista (filtros activos): se pide una vez con objeto=ID.
    function idDelHash() {
        var marca = window.location.hash || '';
        if (marca.length < 2) { return ''; }
        try { return decodeURIComponent(marca.slice(1)); } catch (error) { return marca.slice(1); }
    }
    function localizarHash() {
        var id = idDelHash();
        if (!/^[A-Za-z0-9_-]{1,40}$/.test(id)) { return; }
        var elemento = document.getElementById(id);
        if (elemento) { return; }
        if (/[?&]objeto=/.test(window.location.search)) { return; }
        var union = window.location.search ? '&' : '?';
        window.location.replace(window.location.pathname + window.location.search + union + 'objeto=' + encodeURIComponent(id) + window.location.hash);
    }

    // Contador de la pestaña "Filtros": cuántos filtros avanzados hay activos.
    function iniciarContador() {
        var detalles = document.querySelector('details.oc-avanzados');
        var contador = document.querySelector('.oc-filtros-n');
        if (!detalles || !contador) { return; }
        function contar() {
            var n = 0;
            var campos = detalles.querySelectorAll('select');
            for (var i = 0; i < campos.length; i++) {
                var v = campos[i].value;
                if (v !== '' && !(campos[i].name === 'alcance' && v === 'todos')) { n++; }
            }
            contador.textContent = String(n);
            contador.hidden = n === 0;
        }
        contar();
        detalles.addEventListener('change', contar);
    }

    iniciarContador();
    localizarHash();

    if (!window.fetch || !window.AbortController || !document.createElement('template').content || !window.matchMedia) { return; }
    var grid = document.querySelector('.oc-listado');
    if (!grid) { return; }

    var panel = null;
    var cuerpo = null;
    var cerrarBoton = null;
    var disparador = null;       // el enlace a.oc-icono al que está ligado el panel
    var fijo = false;            // abierto con clic o toque: no se cierra al sacar el ratón
    var temporizadorAbrir = 0;
    var temporizadorCerrar = 0;
    var peticion = null;         // AbortController de la petición en curso
    var devolviendoFoco = false; // true mientras cerrar() devuelve el foco al icono (ese foco no debe reabrir el panel)
    var cache = {};              // id -> { estado: 'ok' | 'ausente', html: string }

    function esTactil() { return window.matchMedia('(hover: none)').matches; }

    function crearPanel() {
        if (panel) { return; }
        panel = document.createElement('div');
        panel.className = 'oc-panel';
        panel.id = 'oc-panel';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', 'Ficha del objeto');
        panel.hidden = true;
        cuerpo = document.createElement('div');
        cuerpo.className = 'oc-panel__cuerpo';
        cuerpo.setAttribute('aria-live', 'polite');
        cerrarBoton = document.createElement('button');
        cerrarBoton.type = 'button';
        cerrarBoton.className = 'oc-panel__cerrar';
        cerrarBoton.innerHTML = '<i class="fa-solid fa-xmark" aria-hidden="true"></i> Cerrar';
        panel.appendChild(cuerpo);
        panel.appendChild(cerrarBoton);
        // Fuera de las cuadrículas: content-visibility las contiene y recortaría o desplazaría un panel `fixed` que
        // estuviera dentro. Tab llega a sus enlaces desde el icono con el manejador de teclado de más abajo.
        grid.appendChild(panel);
        cerrarBoton.addEventListener('click', function () { cerrar(true); });
        panel.addEventListener('mouseenter', function () { clearTimeout(temporizadorCerrar); });
        panel.addEventListener('mouseleave', function () { if (!fijo) { programarCierre(); } });
        panel.addEventListener('focusout', function (evento) { alSalirElFoco(evento); });
    }

    function idInterno(enlace) {
        var bruto = enlace.getAttribute('data-id') || '';
        var n = parseInt(bruto, 10);
        if (!isFinite(n) || n < 1 || n > 999999999) { return ''; }
        return String(n);
    }

    function iconoDe(nodo) {
        return nodo && nodo.closest ? nodo.closest('a.oc-icono') : null;
    }

    function vaciar() {
        while (cuerpo.firstChild) { cuerpo.removeChild(cuerpo.firstChild); }
    }

    function esqueleto() {
        vaciar();
        var caja = document.createElement('div');
        caja.className = 'oc-panel__cargando';
        caja.setAttribute('aria-hidden', 'true');
        var clases = ['oc-panel__esqueleto--titulo', '', '', 'oc-panel__esqueleto--corto'];
        for (var i = 0; i < clases.length; i++) {
            var barra = document.createElement('span');
            barra.className = 'oc-panel__esqueleto' + (clases[i] ? ' ' + clases[i] : '');
            caja.appendChild(barra);
        }
        cuerpo.appendChild(caja);
        panel.setAttribute('aria-busy', 'true');
        var aviso = document.createElement('span');
        aviso.className = 'oc-sr';
        aviso.textContent = 'Cargando ficha';
        cuerpo.appendChild(aviso);
    }

    // Inserta el HTML recibido. Se interpreta en un <template>: nada se ejecuta ni se carga hasta que se mueve al panel.
    function insertarHtml(html) {
        var plantilla = document.createElement('template');
        plantilla.innerHTML = html;
        vaciar();
        cuerpo.appendChild(plantilla.content);
        panel.removeAttribute('aria-busy');
    }

    function mostrarAusente(texto) {
        vaciar();
        var p = document.createElement('p');
        p.className = 'oc-panel__error';
        p.textContent = texto || 'Este objeto ya no está en el catálogo.';
        cuerpo.appendChild(p);
        panel.removeAttribute('aria-busy');
    }

    function mostrarFallo(id, texto) {
        vaciar();
        var caja = document.createElement('div');
        caja.className = 'oc-panel__fallo';
        caja.setAttribute('role', 'alert');
        var p = document.createElement('p');
        p.textContent = texto || 'No se pudo cargar la ficha.';
        var boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'ct-btn ct-btn--secundario';
        boton.textContent = 'Reintentar';
        boton.addEventListener('click', function () { cargar(id, disparador); });
        caja.appendChild(p);
        caja.appendChild(boton);
        cuerpo.appendChild(caja);
        panel.removeAttribute('aria-busy');
        posicionar();
    }

    function cargar(id, enlace) {
        if (!enlace || !id) { return; }
        if (peticion) { peticion.abort(); peticion = null; }
        if (cache[id]) {
            pintarCache(cache[id]);
            return;
        }
        esqueleto();
        posicionar();
        var control = new AbortController();
        peticion = control;
        var url = enlace.pathname + '?ficha=' + encodeURIComponent(id);
        fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'text/html' }, signal: control.signal })
            .then(function (respuesta) {
                return respuesta.text().then(function (texto) { return { ok: respuesta.ok, estado: respuesta.status, texto: texto }; });
            })
            .then(function (r) {
                if (peticion !== control) { return; }
                peticion = null;
                if (disparador !== enlace) { return; }
                var prueba = document.createElement('template');
                prueba.innerHTML = r.texto;
                var hayCabecera = !!prueba.content.querySelector('.oc-panel__cabecera');
                if (r.ok || hayCabecera) {
                    if (!hayCabecera) { mostrarFallo(id); return; }
                    cache[id] = { estado: 'ok', html: r.texto };
                    insertarHtml(r.texto);
                    posicionar();
                    return;
                }
                var error = prueba.content.querySelector('p.oc-panel__error');
                if (r.estado === 404 && error) {
                    cache[id] = { estado: 'ausente', html: error.textContent };
                    mostrarAusente(error.textContent);
                    posicionar();
                    return;
                }
                // 400, 405 o 500 con su error, o una respuesta ajena (mantenimiento, baneo, Cloudflare): error propio.
                mostrarFallo(id, error ? error.textContent : '');
            })
            .catch(function (error) {
                if (error && error.name === 'AbortError') { return; }
                if (peticion === control) { peticion = null; }
                if (disparador === enlace) { mostrarFallo(id); }
            });
    }

    function pintarCache(dato) {
        if (dato.estado === 'ok') { insertarHtml(dato.html); } else { mostrarAusente(dato.html); }
        posicionar();
    }

    // Escritorio: a la derecha del icono; si no cabe, a la izquierda; y siempre dentro de la pantalla.
    function posicionar() {
        if (!panel || panel.hidden || !disparador) { return; }
        if (esTactil()) {
            panel.style.left = '';
            panel.style.top = '';
            return;
        }
        var r = disparador.getBoundingClientRect();
        var ancho = panel.offsetWidth;
        var alto = panel.offsetHeight;
        var vw = document.documentElement.clientWidth;
        var vh = window.innerHeight;
        var izquierda = r.right + HUECO;
        if (izquierda + ancho > vw - MARGEN) { izquierda = r.left - HUECO - ancho; }
        izquierda = Math.max(MARGEN, Math.min(izquierda, vw - MARGEN - ancho));
        var arriba = r.top;
        if (arriba + alto > vh - MARGEN) { arriba = r.bottom - alto; }
        arriba = Math.max(MARGEN, Math.min(arriba, vh - MARGEN - alto));
        panel.style.left = Math.round(izquierda) + 'px';
        panel.style.top = Math.round(arriba) + 'px';
    }

    function abrir(enlace, fijar) {
        var id = idInterno(enlace);
        if (!id) { return; }
        crearPanel();
        clearTimeout(temporizadorAbrir);
        clearTimeout(temporizadorCerrar);
        if (disparador && disparador !== enlace) {
            disparador.setAttribute('aria-expanded', 'false');
        }
        var mismo = disparador === enlace && !panel.hidden;
        disparador = enlace;
        fijo = !!fijar || (mismo && fijo);
        enlace.setAttribute('aria-expanded', 'true');
        enlace.setAttribute('aria-controls', 'oc-panel');
        panel.classList.toggle('oc-panel--fijo', fijo);
        var nombre = enlace.querySelector('.oc-nombre');
        panel.setAttribute('aria-label', 'Ficha: ' + (nombre ? nombre.textContent : 'objeto'));
        panel.hidden = false;
        if (!mismo) { cargar(id, enlace); }
        posicionar();
    }

    function cerrar(devolverFoco) {
        clearTimeout(temporizadorAbrir);
        clearTimeout(temporizadorCerrar);
        if (peticion) { peticion.abort(); peticion = null; }
        if (!panel || panel.hidden) { return; }
        var enlace = disparador;
        panel.hidden = true;
        panel.removeAttribute('aria-busy');
        panel.classList.remove('oc-panel--fijo');
        fijo = false;
        if (enlace) {
            enlace.setAttribute('aria-expanded', 'false');
            if (devolverFoco) { devolviendoFoco = true; enlace.focus(); devolviendoFoco = false; }
        }
        disparador = null;
    }

    function programarCierre() {
        clearTimeout(temporizadorCerrar);
        temporizadorCerrar = setTimeout(function () { if (!fijo) { cerrar(false); } }, RETARDO_CERRAR);
    }

    function alSalirElFoco(evento) {
        if (fijo || !panel || panel.hidden) { return; }
        var destino = evento.relatedTarget;
        if (destino && (panel.contains(destino) || (disparador && disparador.contains(destino)))) { return; }
        // Con el ratón encima no se cierra: lo decide mouseleave.
        if (panel.matches(':hover') || (disparador && disparador.matches(':hover'))) { return; }
        cerrar(false);
    }

    // Ratón: abre a los 250 ms y mantiene el panel mientras el ratón esté sobre el icono o sobre el panel.
    document.addEventListener('mouseover', function (evento) {
        if (esTactil()) { return; }
        var enlace = iconoDe(evento.target);
        if (!enlace || (evento.relatedTarget && enlace.contains(evento.relatedTarget))) { return; }
        clearTimeout(temporizadorCerrar);
        clearTimeout(temporizadorAbrir);
        if (enlace === disparador && panel && !panel.hidden) { return; }
        if (fijo) { return; }
        temporizadorAbrir = setTimeout(function () { abrir(enlace, false); }, RETARDO_ABRIR);
    });
    document.addEventListener('mouseout', function (evento) {
        if (esTactil()) { return; }
        var enlace = iconoDe(evento.target);
        if (!enlace || (evento.relatedTarget && enlace.contains(evento.relatedTarget))) { return; }
        clearTimeout(temporizadorAbrir);
        if (panel && evento.relatedTarget && panel.contains(evento.relatedTarget)) { return; }
        if (!fijo) { programarCierre(); }
    });

    // Teclado: el foco abre el panel; Escape lo cierra y devuelve el foco al icono.
    document.addEventListener('focusin', function (evento) {
        var enlace = iconoDe(evento.target);
        if (!enlace || devolviendoFoco) { return; }
        // Solo el foco de teclado abre el panel: el foco de un clic o un toque lo abre el propio clic.
        var porTeclado = true;
        try { porTeclado = enlace.matches(':focus-visible'); } catch (error) { porTeclado = true; }
        if (!porTeclado) { return; }
        if (enlace === disparador && panel && !panel.hidden) { return; }
        if (fijo) { cerrar(false); }
        abrir(enlace, false);
    });
    document.addEventListener('focusout', function (evento) {
        var enlace = iconoDe(evento.target);
        if (enlace) { alSalirElFoco(evento); }
    });
    // Tab desde el icono entra en los enlaces del panel; Tab fuera de su último enlace sigue con el icono siguiente.
    function enlacesDelPanel() {
        return panel.querySelectorAll('a[href], button:not([disabled])');
    }
    function alPulsarTab(evento) {
        if (!panel || panel.hidden || !disparador) { return false; }
        var activo = document.activeElement;
        if (activo === disparador && !evento.shiftKey) {
            var propios = enlacesDelPanel();
            if (!propios.length) { return false; }
            evento.preventDefault();
            propios[0].focus();
            return true;
        }
        if (panel.contains(activo)) {
            var lista = enlacesDelPanel();
            if (evento.shiftKey && activo === lista[0]) {
                evento.preventDefault();
                disparador.focus();
                return true;
            }
            if (!evento.shiftKey && activo === lista[lista.length - 1]) {
                var iconos = document.querySelectorAll('a.oc-icono');
                var siguiente = null;
                for (var i = 0; i < iconos.length; i++) {
                    if (iconos[i] === disparador) { siguiente = iconos[i + 1] || null; break; }
                }
                if (siguiente) { evento.preventDefault(); siguiente.focus(); return true; }
            }
        }
        return false;
    }
    document.addEventListener('keydown', function (evento) {
        if (evento.key === 'Tab') { alPulsarTab(evento); return; }
        if (evento.key !== 'Escape' && evento.key !== 'Esc') { return; }
        if (!panel || panel.hidden) { return; }
        evento.preventDefault();
        cerrar(true);
    });

    // Clic o toque: un clic sin modificadores fija el panel y deja ?objeto=ID#ID en la dirección; otro clic lo cierra.
    document.addEventListener('click', function (evento) {
        var enlace = iconoDe(evento.target);
        if (!enlace) {
            if (panel && !panel.hidden && !panel.contains(evento.target)) { cerrar(false); }
            return;
        }
        if (evento.defaultPrevented || evento.button !== 0 || evento.metaKey || evento.ctrlKey || evento.shiftKey || evento.altKey) { return; }
        if (!idInterno(enlace)) { return; }
        evento.preventDefault();
        if (panel && !panel.hidden && disparador === enlace && fijo) {
            cerrar(false);
            return;
        }
        abrir(enlace, true);
        try { window.history.replaceState(null, '', enlace.getAttribute('href')); } catch (error) { /* sin historial: no importa */ }
    });

    window.addEventListener('scroll', posicionar, { passive: true });
    window.addEventListener('resize', posicionar);
    window.addEventListener('pageshow', function (evento) {
        if (evento.persisted) { cache = {}; cerrar(false); }
    });
})();
