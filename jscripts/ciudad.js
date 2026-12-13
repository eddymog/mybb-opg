/**
 * City builder de islas (op/ciudad.php). Pinta mapa, parcelas, panel y herramientas
 * de staff a partir del estado JSON que entrega el servidor; cada acción devuelve el
 * estado nuevo y se vuelve a pintar.
 */
(function () {
  'use strict';

  var datos = JSON.parse(document.getElementById('cdd-datos').textContent);
  var E = datos.estado;
  var POST_CODE = datos.post_code;
  var desfase = 0;          // reloj del servidor - reloj local (s)
  var seleccion = null;     // slot seleccionado
  var editando = false;     // staff colocando parcelas
  var ocupado = false;
  // Pestañas: ciudad | info | ministerios | tiendas | staff | registro (las dos últimas, solo staff)
  var vista = 'ciudad', ministerio = 'hacienda';
  try {
    var _h = (location.hash || '').replace('#', '').split('/');
    vista = _h[0] || localStorage.getItem('cdd_vista') || 'ciudad';
    ministerio = _h[1] || localStorage.getItem('cdd_min') || 'hacienda';
  } catch (e) {}
  function on(id, ev, fn) { var el = document.getElementById(id); if (el) el.addEventListener(ev, fn); }
  var filtroReg = '';       // origen del registro de staff ('' = todos)
  var fuentePago = 'ficha'; // 'ficha' (berries del gobernador) | 'tesoro' (tesoro de la isla)
  try { if (localStorage.getItem('cdd_fuente') === 'tesoro') fuentePago = 'tesoro'; } catch (e) {}

  /** Dinero disponible según con qué se paga. */
  function fondos() {
    if (fuentePago === 'tesoro' && E.finanzas) return E.finanzas.tesoro;
    return E.berries === null ? 0 : E.berries;
  }
  function textoFuente() { return fuentePago === 'tesoro' && E.finanzas ? 'el tesoro de la isla' : 'tus berries'; }
  function pagoTesoro() { return fuentePago === 'tesoro' && E.finanzas ? 'tesoro' : 'ficha'; }

  function ahora() { return Math.floor(Date.now() / 1000) + desfase; }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function berries(n) { return Number(n).toLocaleString('es-ES'); }
  function duracion(s) {
    s = Math.max(0, Math.floor(s));
    var d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60);
    if (d) return d + 'd ' + h + 'h';
    if (h) return h + 'h ' + m + 'm';
    if (m) return m + 'm ' + (s % 60) + 's';
    return (s % 60) + 's';
  }

  function post(params) {
    if (ocupado) return Promise.reject(new Error('Espera un momento...'));
    ocupado = true;
    var fd = new FormData();
    fd.append('post_code', POST_CODE);
    fd.append('isla_id', E.isla.id);
    Object.keys(params).forEach(function (k) { fd.append(k, params[k]); });
    return fetch('/op/ciudad.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        ocupado = false;
        if (res.error) throw new Error(res.error);
        cargar(res.estado);
        return res;
      }, function (err) { ocupado = false; throw err; });
  }
  function accion(params) {
    return post(params).catch(function (e) { alert(e.message); });
  }

  function cargar(estado) {
    E = estado;
    desfase = E.ahora - Math.floor(Date.now() / 1000);
    pintar();
  }

  // ─── Pintado ────────────────────────────────────────────────────────────
  function parcela(slot) {
    for (var i = 0; i < E.parcelas.length; i++) if (E.parcelas[i].slot === slot) return E.parcelas[i];
    return null;
  }
  function construidos() {
    var t = {};
    E.parcelas.forEach(function (p) { if (p.edificio) t[p.edificio.tipo] = true; });
    return t;
  }

  function islaSvg() {
    return '<svg class="cdd-isla-svg" viewBox="0 0 1000 640" xmlns="http://www.w3.org/2000/svg">'
      + '<defs><radialGradient id="cddMar" cx="50%" cy="50%" r="70%"><stop offset="0" stop-color="#1f6fa8"/><stop offset="1" stop-color="#0b3556"/></radialGradient>'
      + '<radialGradient id="cddTierra" cx="45%" cy="40%" r="60%"><stop offset="0" stop-color="#8fbf5a"/><stop offset=".75" stop-color="#5e8f3a"/><stop offset="1" stop-color="#4a7330"/></radialGradient></defs>'
      + '<rect width="1000" height="640" fill="url(#cddMar)"/>'
      + '<g stroke="rgba(255,255,255,.18)" stroke-width="3" fill="none" stroke-linecap="round">'
      + '<path d="M60 90 q20 -12 40 0 t40 0"/><path d="M840 110 q20 -12 40 0 t40 0"/><path d="M90 540 q20 -12 40 0 t40 0"/><path d="M820 560 q20 -12 40 0 t40 0"/><path d="M470 600 q20 -12 40 0 t40 0"/></g>'
      + '<path d="M210 300 C200 170 330 90 480 95 C640 100 800 150 815 290 C830 430 720 545 520 552 C330 560 220 450 210 300 Z" fill="#e9d29a" stroke="rgba(255,255,255,.35)" stroke-width="10"/>'
      + '<path d="M245 300 C240 190 350 125 485 128 C625 132 770 175 780 295 C790 415 690 510 515 517 C350 523 252 425 245 300 Z" fill="url(#cddTierra)"/>'
      + '<g fill="rgba(40,70,25,.35)"><circle cx="330" cy="230" r="26"/><circle cx="700" cy="250" r="30"/><circle cx="640" cy="440" r="22"/><circle cx="380" cy="430" r="24"/></g>'
      + '</svg>';
  }

  function colorDur(v) { return v >= 70 ? '#66bb6a' : v >= 40 ? '#ffa726' : v > 0 ? '#ef5350' : '#555'; }

  function pips(g, obra) {
    var h = '<span class="cdd-pips">';
    for (var i = 1; i <= 5; i++) h += '<i class="' + (i <= g ? 'on' : '') + '"' + (obra === i ? ' style="background:#f5c542"' : '') + '></i>';
    return h + '</span>';
  }

  function htmlParcela(p) {
    var cls = 'cdd-parcela', dentro = '', titulo = 'Parcela ' + (p.slot + 1);
    var e = p.edificio;
    if (!e) {
      cls += ' vacia' + (E.puede_construir || E.es_staff ? ' libre' : '');
      dentro = '+';
      titulo += ' (libre)';
    } else {
      var b = E.catalogo[e.tipo] || { nombre: e.tipo, icono: '?' };
      titulo = b.nombre + (e.grado ? ' · Grado ' + e.grado : '');
      if (e.obra_grado) {
        cls += ' obra';
        dentro = '<span class="cdd-ico">' + b.icono + '</span><span class="cdd-reloj" data-fin="' + e.obra_fin + '">' + duracion(e.obra_fin - ahora()) + '</span>';
        titulo += ' — en obras (Grado ' + e.obra_grado + ')';
      } else {
        cls += ' hecho' + (e.durabilidad <= 0 ? ' ruinas' : '');
        dentro = e.durabilidad <= 0 ? '🏚️' : b.icono;
        if (e.durabilidad <= 0) titulo += ' — EN RUINAS';
      }
      dentro += pips(e.grado, e.obra_grado);
      if (e.grado) {
        dentro += '<span class="cdd-durbar" title="Durabilidad ' + e.durabilidad + '%"><i style="width:' + e.durabilidad + '%;background:' + colorDur(e.durabilidad) + ';"></i></span>';
        titulo += ' · durabilidad ' + e.durabilidad + '%';
      }
    }
    if (seleccion === p.slot) cls += ' sel';
    return '<div class="' + cls + '" data-slot="' + p.slot + '" title="' + esc(titulo) + '" style="left:' + p.x + '%;top:' + p.y + '%;">'
      + '<span class="cdd-num">' + (p.slot + 1) + '</span>' + dentro + '</div>';
  }

  function chips() {
    var usadas = E.parcelas.filter(function (p) { return p.edificio; }).length;
    var h = '<span class="cdd-chip">Tamaño <b>' + (E.isla.tamano ? E.isla.tamano + '/5' : '?') + '</b></span>'
      + '<span class="cdd-chip">Parcelas <b>' + usadas + ' / ' + E.isla.parcelas + '</b></span>'
      + '<span class="cdd-chip">Obras <b>' + E.obras + ' / ' + E.max_obras + '</b></span>';
    if (E.berries !== null) h += '<span class="cdd-chip">Tus berries <b>' + berries(E.berries) + '</b></span>';
    if (E.finanzas) h += '<span class="cdd-chip">Tesoro <b style="color:' + (E.finanzas.tesoro < 0 ? '#ef5350' : 'inherit') + ';">' + berries(E.finanzas.tesoro) + '</b></span>';
    h += '<span class="cdd-chip"><a href="/showthread.php?tid=3752">Guía de edificios</a></span>';
    document.getElementById('cdd-chips').innerHTML = h;
  }

  function panelResumen() {
    var g = E.gobernador, h = '';
    if (g) {
      h += '<div class="cdd-gobernador"><img src="' + esc(g.avatar) + '" alt="" /><div><div style="font-size:11px;letter-spacing:2px;color:#7a6248;">GOBERNADOR</div>'
        + '<a href="' + esc(g.link) + '" style="font-weight:bold;color:var(--profundo);font-size:15px;">' + esc(g.nombre) + '</a>'
        + '<div style="font-size:12px;">' + esc(g.faccion) + '</div></div></div>';
    } else {
      h += '<h3>Isla sin gobernador</h3><div class="cdd-desc">Nadie controla esta isla. Solo quien la conquiste podrá levantar edificios en ella (el staff asigna al gobernador tras la Aventura de Conquista).</div>';
    }
    if (E.control) {
      h += '<div class="cdd-desc" style="background:rgba(142,42,42,.12);border:1px solid rgba(142,42,42,.4);padding:8px;border-radius:6px;">⚔️ <b>Isla sublevada.</b> Desde el '
        + esc(E.control.desde) + ' la controla <b>' + esc(E.control.nombre) + '</b>.</div>';
    }
    if (!E.isla.tamano) {
      h += '<div class="cdd-desc"><b>Falta el tamaño de la isla.</b> Se toma de su ficha (formato "3/5"); el staff también puede fijarlo aquí abajo.</div>';
    }
    if (E.puede_construir) {
      h += '<div class="cdd-desc">Pulsa una parcela libre (<b>+</b>) para construir, o un edificio para mejorarlo. '
        + 'Las obras se pagan al empezar y solo puede haber ' + E.max_obras + ' a la vez.</div>';
    } else {
      h += '<div class="cdd-desc">Pulsa una parcela para ver su edificio y sus grados de mejora.</div>';
    }
    var obras = E.parcelas.filter(function (p) { return p.edificio && p.edificio.obra_grado; });
    obras.forEach(function (p) {
      var b = E.catalogo[p.edificio.tipo];
      h += '<div class="cdd-dato"><b>' + b.icono + ' ' + esc(b.nombre) + '</b> → Grado ' + p.edificio.obra_grado + '</div>' + barra(p.edificio);
    });
    return h;
  }

  function barra(e) {
    var total = Math.max(1, e.obra_fin - e.obra_inicio);
    var pct = Math.min(100, Math.max(0, (ahora() - e.obra_inicio) / total * 100));
    return '<div class="cdd-barra"><i data-ini="' + e.obra_inicio + '" data-fin="' + e.obra_fin + '" style="width:' + pct.toFixed(1) + '%"></i></div>'
      + '<div class="cdd-dato" style="font-size:12px;">Termina en <b class="cdd-restante" data-fin="' + e.obra_fin + '">' + duracion(e.obra_fin - ahora()) + '</b></div>';
  }

  function tablaGrados(b, actual, obra) {
    var h = '<table class="cdd-grados">';
    b.grados.forEach(function (g, i) {
      var n = i + 1, cls = n <= actual ? 'hecho' : (n === (obra || actual + 1) ? 'actual' : '');
      h += '<tr class="' + cls + '"><td class="g">G' + n + (n <= actual ? ' ✔' : '') + '</td><td>' + esc(g.efecto)
        + '</td><td class="c">' + berries(g.coste) + '<br><span style="font-weight:normal;color:#7a6248;">' + g.dias + ' días</span></td></tr>';
    });
    return h + '</table>';
  }

  function panelParcela(p) {
    var e = p.edificio, h = '';
    if (!e) {
      h += '<h3>Parcela ' + (p.slot + 1) + '</h3>';
      if (!E.puede_construir) return h + (E.es_staff ? staffColocar() : '<div class="cdd-desc">Terreno libre.</div>');
      if (E.obras >= E.max_obras) h += '<div class="cdd-desc"><b>Ya hay una obra en curso.</b> Podrás construir cuando termine.</div>';
      var hechos = construidos(), grupo = '';
      h += '<div class="cdd-desc">Elige qué construir aquí (Grado 1). Se paga con <b>' + textoFuente() + '</b>' + (E.finanzas ? ' (cámbialo en el bloque Tesoro)' : '') + '.</div><div class="cdd-lista-edif">';
      Object.keys(E.catalogo).forEach(function (k) {
        var b = E.catalogo[k], g1 = b.grados[0];
        if (b.grupo !== grupo) { grupo = b.grupo; h += '<div class="cdd-grupo">EDIFICIOS ' + (grupo === 'General' ? 'GENERALES' : 'DEFENSIVOS') + '</div>'; }
        var no = hechos[k] || E.obras >= E.max_obras || fondos() < g1.coste;
        var motivo = hechos[k] ? 'Ya construido' : (fondos() < g1.coste ? 'Falta dinero' : '');
        h += '<div class="cdd-opcion' + (no ? ' no' : '') + '" data-construir="' + k + '" title="' + esc(b.desc) + '">'
          + '<span class="i">' + b.icono + '</span><div><div class="t">' + esc(b.nombre) + '</div>'
          + '<div class="s">' + berries(g1.coste) + ' berries · ' + g1.dias + ' días' + (motivo ? ' · <b>' + motivo + '</b>' : '') + '</div>'
          + '<div class="s">' + esc(g1.efecto) + '</div></div></div>';
      });
      return h + '</div>' + (E.es_staff ? staffColocar() : '');
    }
    var b = E.catalogo[e.tipo];
    h += '<h3>' + b.icono + ' ' + esc(b.nombre) + '</h3>'
      + '<div class="cdd-dato"><b>' + (e.grado ? 'Grado ' + e.grado : 'En construcción') + '</b> · Parcela ' + (p.slot + 1) + ' · ' + esc(b.grupo) + '</div>'
      + '<div class="cdd-desc">' + esc(b.desc) + '</div>';
    if (e.obra_grado) {
      h += '<div class="cdd-dato"><b>Obras → Grado ' + e.obra_grado + '</b></div>' + barra(e);
    }
    if (e.grado) {
      h += '<div class="cdd-dato" style="margin-top:6px;"><b>Durabilidad: <span style="color:' + colorDur(e.durabilidad) + ';">' + e.durabilidad + '%</span></b>'
        + (e.durabilidad <= 0 ? ' · <b style="color:#8e2a2a;">EN RUINAS: no da efectos ni fabrica</b>' : '') + '</div>'
        + '<div class="cdd-barra"><i style="width:' + e.durabilidad + '%;background:' + colorDur(e.durabilidad) + ';"></i></div>';
      if (E.puede_construir && e.reparacion > 0) {
        h += '<button class="cdd-btn" data-reparar="1"' + (fondos() < e.reparacion ? ' disabled' : '') + '>🔧 Reparar al 100% · ' + berries(e.reparacion) + '</button>'
          + '<div style="font-size:11px;color:#7a6248;">Con ' + textoFuente() + '. Cuanto más dañado, más cuesta repararlo y más cuesta su mantenimiento.</div>';
      }
    }
    if (E.recursos && e.grado) {
      var fs = E.recursos.fabricas.filter(function (f) { return f.edificio === e.tipo; });
      if (fs.length) h += '<div class="cdd-dato" style="margin:6px 0;"><b>Fabrica cada semana:</b></div>'
        + fs.map(function (f) { return '<div style="font-size:12px;margin:2px 0;">' + lineaFabrica(f) + '</div>'; }).join('');
    }
    h += tablaGrados(b, e.grado, e.obra_grado);
    if (E.puede_construir && !e.obra_grado && e.grado < 5) {
      var sig = b.grados[e.grado];
      var no = E.obras >= E.max_obras || fondos() < sig.coste;
      h += '<button class="cdd-btn" data-mejorar="1"' + (no ? ' disabled' : '') + '>Mejorar a Grado ' + (e.grado + 1) + ' · ' + berries(sig.coste) + '</button>';
      if (E.obras >= E.max_obras) h += '<div class="cdd-desc" style="font-size:12px;">Ya hay una obra en curso en la isla.</div>';
      else if (fondos() < sig.coste) h += '<div class="cdd-desc" style="font-size:12px;">No hay dinero suficiente en ' + textoFuente() + '.</div>';
    }
    if (E.es_staff) {
      h += '<div style="margin-top:10px;border-top:1px solid rgba(90,60,20,.25);padding-top:8px;font-size:11px;letter-spacing:2px;color:#7a6248;">STAFF</div>';
      if (e.obra_grado) {
        h += '<button class="cdd-btn sec" data-staff="terminar">Terminar ya</button>'
          + '<button class="cdd-btn sec" data-staff="cancelar">Cancelar y devolver</button>';
      }
      h += '<button class="cdd-btn peligro" data-staff="demoler">Demoler</button>';
      if (e.grado) {
        h += '<div style="margin-top:6px;display:flex;gap:6px;align-items:center;"><input id="cdd-st-dur" value="' + e.durabilidad + '" style="width:60px;padding:6px;border-radius:5px;" />%'
          + '<button class="cdd-btn sec" data-staff-dur="1">Fijar durabilidad</button></div>';
      }
      if (!e.obra_grado) {
        var og = '';
        for (var n = 1; n <= 5; n++) og += '<option value="' + n + '"' + (n === e.grado ? ' selected' : '') + '>Grado ' + n + '</option>';
        h += '<div style="margin-top:6px;display:flex;gap:6px;align-items:center;"><select id="cdd-st-grado" style="padding:6px;border-radius:5px;">' + og + '</select>'
          + '<button class="cdd-btn sec" data-staff-grado="1">Fijar grado</button></div>'
          + '<div style="font-size:11px;color:#7a6248;">Sin coste ni obra; no devuelve ni cobra berries.</div>';
      }
    }
    return h;
  }

  /** Staff: colocar un edificio terminado en una parcela libre, gratis y al instante. */
  function staffColocar() {
    var hechos = construidos(), ot = '', og = '';
    Object.keys(E.catalogo).forEach(function (k) {
      if (!hechos[k]) ot += '<option value="' + k + '">' + E.catalogo[k].icono + ' ' + esc(E.catalogo[k].nombre) + '</option>';
    });
    if (!ot) return '<div class="cdd-desc" style="margin-top:10px;">La isla ya tiene todos los edificios.</div>';
    for (var n = 1; n <= 5; n++) og += '<option value="' + n + '">Grado ' + n + '</option>';
    return '<div style="margin-top:10px;border-top:1px solid rgba(90,60,20,.25);padding-top:8px;font-size:11px;letter-spacing:2px;color:#7a6248;">STAFF · COLOCAR EDIFICIO</div>'
      + '<div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:6px;">'
      + '<select id="cdd-st-tipo" style="padding:6px;border-radius:5px;max-width:100%;">' + ot + '</select>'
      + '<select id="cdd-st-grado" style="padding:6px;border-radius:5px;">' + og + '</select>'
      + '<button class="cdd-btn" data-staff-colocar="1">Colocar</button></div>'
      + '<div style="font-size:11px;color:#7a6248;margin-top:3px;">Queda terminado al momento y sin coste para nadie.</div>';
  }

  function bloqueStaff() {
    if (!E.es_staff) return '';
    var g = E.gobernador;
    var opt = '<option value="0"' + (!E.isla.tamano_forzado ? ' selected' : '') + '>Según la ficha de la isla (' + (E.isla.tamano_ficha ? E.isla.tamano_ficha + '/5' : 'sin dato') + ')</option>';
    for (var t = 1; t <= 5; t++) opt += '<option value="' + t + '"' + (E.isla.tamano_forzado === t ? ' selected' : '') + '>' + t + '/5</option>';
    var mapas = '<option value="">Dibujo genérico / primer mapa</option>';
    E.isla.mapas.forEach(function (m) { mapas += '<option value="' + esc(m) + '"' + (E.isla.mapa_elegido === m ? ' selected' : '') + '>' + esc(m) + '</option>'; });
    return '<div class="cdd-bloque cdd-staff"><h4>HERRAMIENTAS DE STAFF</h4>'
      + '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:14px;">'
      + '<div><label>Gobernador (UID o nombre de usuario; 0 para quitarlo)</label>'
      + '<input class="cdd-input" id="cdd-gob" value="' + (g ? g.uid : '') + '" style="width:140px;" /> <button class="cdd-btn" id="cdd-gob-ok">Asignar</button></div>'
      + '<div><label>Tamaño de la isla</label><select class="cdd-input" id="cdd-tam">' + opt + '</select></div>'
      + '<div><label>Mapa de fondo (subidos en la ficha de la isla)</label><select class="cdd-input" id="cdd-mapa-sel" style="max-width:100%;">' + mapas + '</select></div>'
      + '<div><label>Parcelas</label><button class="cdd-btn' + (editando ? '' : ' sec') + '" id="cdd-editar">' + (editando ? 'Terminar de colocar' : 'Colocar parcelas en el mapa') + '</button>'
      + '<div style="font-size:12px;color:#8592a3;margin-top:4px;">Arrastra cada parcela a su sitio; se guarda al soltar.</div></div>'
      + '</div>' + formTerreno() + formPoblacion() + formRecursos() + formTesoro() + formEventos() + formEventosAf() + '</div>';
  }

  function formTerreno() {
    var T = E.terreno;
    if (!T || !T.biomas) return '';
    var opt = '<option value="">— Sin definir (neutra) —</option>' + Object.keys(T.biomas).map(function (k) { var b = T.biomas[k]; return '<option value="' + k + '"' + (T.bioma === k ? ' selected' : '') + '>' + b.icono + ' ' + esc(b.nombre) + '</option>'; }).join('');
    var ras = Object.keys(T.rasgos_cat).map(function (k) { var r = T.rasgos_cat[k]; return '<label style="display:inline-flex;gap:4px;align-items:center;font-size:12px;margin:2px 10px 2px 0;" title="' + esc(r.desc) + '"><input type="checkbox" data-ter-ras="' + k + '"' + (T.rasgos.indexOf(k) >= 0 ? ' checked' : '') + ' />' + r.icono + ' ' + esc(r.nombre) + '</label>'; }).join('');
    var S = T.sugerencia, sug = '';
    if (S) sug = '<div style="font-size:12px;color:#8592a3;margin-top:4px;">Sugerencia según la ficha de la isla: <b>' + esc(T.biomas[S.bioma].nombre) + '</b>' + (S.rasgos.length ? ' + ' + S.rasgos.map(function (r) { return esc(T.rasgos_cat[r].nombre); }).join(', ') : '')
      + (S.pistas.length ? ' <span title="Palabras encontradas: ' + esc(S.pistas.join(', ')) + '">(pistas: ' + esc(S.pistas.slice(0, 6).join(', ')) + ')</span>' : ' (sin pistas: revisa el lore)') + ' <button class="cdd-btn sec" id="cdd-ter-sug" style="padding:2px 8px;font-size:11px;">Usar sugerencia</button></div>';
    return '<div style="margin-top:14px;border-top:1px solid #2c3646;padding-top:10px;"><label>Terreno de la isla (bioma y rasgos: multiplican la producción, ponen techos y cambian desastres, epidemias, turismo y comercio)</label>'
      + '<div><select class="cdd-input" id="cdd-ter-bioma">' + opt + '</select></div><div style="margin-top:4px;">' + ras + '</div>' + sug
      + '<button class="cdd-btn" id="cdd-ter-ok" style="margin-top:6px;">Guardar terreno</button></div>';
  }

  var ORIGENES = { ciudad: ['Ciudad', '#4fc3f7'], consola: ['Consola', '#b388ff'], isla: ['Ficha de isla', '#66d066'], obras: ['Obras', '#f5c542'] };

  function valorCorto(v) {
    v = String(v == null ? '' : v);
    if (v === '') return '<i style="color:#6b7686;">(vacío)</i>';
    if (v.length <= 140 && v.indexOf('\n') < 0) return esc(v);
    return '<details><summary style="cursor:pointer;">' + esc(v.slice(0, 90).replace(/\n/g, ' ')) + '… <span style="color:#8592a3;">(' + v.length + ' caracteres)</span></summary>'
      + '<div style="white-space:pre-wrap;max-height:260px;overflow:auto;background:#0f141c;padding:6px;border-radius:4px;margin-top:4px;">' + esc(v) + '</div></details>';
  }

  function vistaRegistro() {
    var cuenta = {};
    E.registro.forEach(function (r) { cuenta[r.origen] = (cuenta[r.origen] || 0) + 1; });
    var chips = '<button class="cdd-btn' + (filtroReg ? ' sec' : '') + '" data-filtro="">Todo (' + E.registro.length + ')</button>';
    Object.keys(ORIGENES).forEach(function (o) {
      if (cuenta[o]) chips += '<button class="cdd-btn' + (filtroReg === o ? '' : ' sec') + '" data-filtro="' + o + '">' + ORIGENES[o][0] + ' (' + cuenta[o] + ')</button>';
    });
    var filas = E.registro.filter(function (r) { return !filtroReg || r.origen === filtroReg; }).map(function (r) {
      var o = ORIGENES[r.origen] || [r.origen, '#aeb7c4'];
      var h = '<div style="padding:10px 0;border-bottom:1px solid #262f3d;">'
        + '<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:baseline;font-size:13px;">'
        + '<span style="color:#8592a3;font-size:12px;min-width:130px;">' + esc(r.fecha_txt) + '</span>'
        + '<span style="border:1px solid ' + o[1] + ';color:' + o[1] + ';border-radius:10px;padding:0 8px;font-size:11px;">' + o[0] + '</span>'
        + '<b>' + esc(r.accion) + '</b>'
        + '<span style="color:#aeb7c4;">— ' + (r.uid ? '<a href="/member.php?action=profile&uid=' + r.uid + '">' + esc(r.quien) + '</a>' : esc(r.quien)) + '</span></div>';
      if (r.cambios && r.cambios.length) {
        h += '<table style="width:100%;border-collapse:collapse;font-size:12px;margin-top:6px;">';
        r.cambios.forEach(function (c) {
          h += '<tr><td style="color:#aeb7c4;padding:3px 8px 3px 0;vertical-align:top;width:150px;">' + esc(c[0]) + '</td>'
            + '<td style="padding:3px 8px;vertical-align:top;color:#ef9a9a;width:45%;">' + valorCorto(c[1]) + '</td>'
            + '<td style="padding:3px 4px;vertical-align:top;color:#8592a3;">→</td>'
            + '<td style="padding:3px 8px;vertical-align:top;color:#a5d6a7;width:45%;">' + valorCorto(c[2]) + '</td></tr>';
        });
        h += '</table>';
      }
      if (r.nota) h += '<div style="font-size:12px;color:#aeb7c4;margin-top:4px;">' + esc(r.nota) + '</div>';
      return h + '</div>';
    }).join('');
    return '<div class="cdd-bloque" style="margin-top:0;"><h4>REGISTRO DE CAMBIOS · SOLO STAFF</h4>'
      + '<div style="font-size:12px;color:#8592a3;margin-bottom:10px;">Ciudad (gobernador, tamaño, mapa, parcelas y herramientas de staff), consola del registro de ciudades, '
      + 'ediciones de la ficha de la isla (datos, habitantes, lore, eventos y mapas) y obras. Valores antes → después.</div>'
      + '<div style="display:flex;flex-wrap:wrap;gap:4px;margin-bottom:8px;">' + chips + '</div>'
      + (filas || '<div style="color:#8592a3;font-size:13px;padding:10px 0;">Sin cambios registrados todavía. Los cambios anteriores a este registro no aparecen.</div>')
      + '</div>';
  }

  var MINISTERIOS = [
    ['hacienda', '💰 Hacienda'], ['economia', '🛠️ Economía y Trabajo'], ['abastecimiento', '📦 Abastecimiento'], ['interior', '🏛️ Interior y Exterior'],
    ['defensa', '🛡️ Defensa'], ['sanidad', '⚕️ Sanidad'], ['cultura', '🎓 Educación y Cultura'], ['vivienda', '🏘️ Vivienda y Urbanismo'], ['ambiente', '🌳 Medioambiente'],
    ['mundo', '🌍 Exterior y Clima'],
  ];

  /** Desafíos de la semana: petición del pueblo y coyunturas (lo que cambia y exige reaccionar). */
  function avisoDesafios() {
    var D = E.desafios;
    var rica = D && D.riqueza && D.riqueza.w > 0.005;
    var MU = E.mundo, des = MU && MU.desastre, rep = MU && MU.bandera && MU.bandera.represalia;
    if (!D || (!D.peticion && !D.coyuntura.length && !D.compromiso && !rica && !des && !rep)) return '';
    var gob = E.puede_construir || E.es_staff;
    var h = '<div style="margin-bottom:10px;padding:10px 14px;border-radius:8px;border-left:4px solid #ffb74d;background:rgba(255,183,77,.07);font-size:13px;line-height:1.5;">';
    if (rica && gob) {
      var wr = D.riqueza.w;
      h += '<div>💰 <b>Isla rica</b> (el tesoro guarda ' + D.riqueza.semanas + ' semanas de ingresos; riqueza ' + Math.round(wr * 100) + '%): la riqueza atrae problemas. '
        + '<span style="color:#aeb7c4;">Más coyunturas (+' + Math.round(30 * wr) + '% de probabilidad) y piratas y escándalos ×' + (1 + 2 * wr).toFixed(1)
        + ' · la facción pide un ' + Math.round(wr * 100) + '% más de tributo · el pueblo pide más (+' + Math.round(2 * wr) + ' de radicalidad) y los desaires duelen ×' + (1 + 0.5 * wr).toFixed(2)
        + ' · la desigualdad agita ×' + (1 + wr).toFixed(1) + '.</span></div>';
    }
    if (D.peticion) {
      var P = D.peticion, fecha = new Date(P.vence * 1000).toLocaleDateString('es-ES', { day: 'numeric', month: 'long' });
      h += '<div>📜 <b>Petición del pueblo:</b> ' + esc(P.texto)
        + (D.escalada_max ? ' <span title="Cada petición nueva es más radical que la anterior, hasta el máximo: el pueblo pide cada vez más y hacia los extremos." style="color:#ffb74d;font-size:11px;white-space:nowrap;">🔥 radicalidad ' + D.escalada + '/' + D.escalada_max + '</span>' : '') + '</div>'
        + '<div style="margin:2px 0 6px 22px;">' + (P.cumplida ? '<span style="color:#81c784;">✅ ' + esc(P.pide) + ': cumplido, se agradecerá el lunes</span>' : '➡️ <b>' + esc(P.pide) + '</b> antes del lunes ' + fecha + '.')
        + (gob ? ' <span style="color:#aeb7c4;">Atenderla: +' + P.premio + ' de felicidad a esa clase. Ignorarla: ' + -P.castigo_fel + ' de felicidad a esa clase, +' + P.castigo_reb + ' de rebelión' + (P.castigo_imp > 0 ? ' y −' + P.castigo_imp + '% de impuestos (los ricos se llevan su dinero; entre todos los desaires, como mucho −20%)' : '') + (P.racha_clase > 0 ? ' (agravado: ' + P.racha_clase + ' desaire' + (P.racha_clase > 1 ? 's' : '') + ' seguido' + (P.racha_clase > 1 ? 's' : '') + ' a esta clase)' : '') + '.</span>' : '') + '</div>';
    }
    if (D.compromiso && gob) {
      var K = D.compromiso, fk = new Date(K.hasta * 1000).toLocaleDateString('es-ES', { day: 'numeric', month: 'long' });
      h += '<div>🤝 <b>Compromiso:</b> mantén «' + esc(K.pide) + '» hasta el lunes ' + fk + '. '
        + (K.cumplido ? '<span style="color:#aeb7c4;">Si lo deshaces antes, cuenta como promesa rota (mismo castigo que ignorar una petición).</span>' : '<span style="color:#ef9a9a;">⚠️ Ya no se cumple: si sigue así el lunes, será una promesa rota.</span>') + '</div>';
    }
    if (des) h += '<div>' + des.icono + ' <b>' + esc(des.nombre) + '</b> <span style="color:#aeb7c4;">(' + des.semanas + ' sem.)</span>: ' + esc(des.texto)
      + (des.respuesta ? ' ' + (des.respondida ? '<span style="color:#81c784;">✅ Alivio: ' + esc(des.respuesta) + '.</span>' : '<span style="color:#ef9a9a;">Sin alivio: ' + esc(des.respuesta) + ' evita el malestar.</span>') : '') + '</div>';
    if (rep) h += '<div>🏴‍☠️ <b>Represalia pirata</b> <span style="color:#aeb7c4;">(' + rep.semanas + ' sem.)</span>: atacarán la isla cada semana con ventaja. Refuerza la defensa.</div>';
    D.coyuntura.forEach(function (C) {
      h += '<div>' + C.icono + ' <b>' + esc(C.nombre) + '</b> <span style="color:#aeb7c4;">(' + C.semanas + ' sem.)</span>: ' + esc(C.texto)
        + (C.respuesta ? ' ' + (C.respondida ? '<span style="color:#81c784;">✅ Respondida (' + esc(C.respuesta) + ').</span>' : '<span style="color:#ef9a9a;">Sin respuesta: ' + esc(C.respuesta) + ' evita el malestar.</span>') : '') + '</div>';
    });
    return h + '</div>';
  }

  function pestanas() {
    var t = [['ciudad', '🗺️ Ciudad'], ['info', '📊 Información'], ['ministerios', '🏛️ Ministerios'], ['tiendas', '🛒 Tiendas']];
    if (E.es_staff) t.push(['staff', '🔧 Staff'], ['registro', '📜 Registro de cambios (' + E.registro.length + ')']);
    var h = avisoDesafios() + '<div style="display:flex;flex-wrap:wrap;gap:4px;margin-bottom:12px;border-bottom:2px solid #2c3646;padding-bottom:8px;">'
      + t.map(function (x) { return '<button class="cdd-btn' + (vista === x[0] ? '' : ' sec') + '" data-vista="' + x[0] + '">' + x[1] + '</button>'; }).join('') + '</div>';
    if (vista === 'ministerios') {
      h += '<div style="display:flex;flex-wrap:wrap;gap:4px;margin-bottom:12px;">'
        + MINISTERIOS.map(function (m) { return '<button class="cdd-btn' + (ministerio === m[0] ? '' : ' sec') + '" data-ministerio="' + m[0] + '" style="padding:5px 10px;font-size:12px;">' + m[1] + '</button>'; }).join('') + '</div>';
    }
    return h;
  }

  /** Contenido de la pestaña activa (bloques ya existentes, repartidos). */
  // ─── Descripción narrativa de cada ley (globo al pasar el ratón por su nombre) ───
  var NARRATIVA = {
    // Hacienda
    'Sin tributo': 'Los recaudadores se quedan en casa. El pueblo respira tranquilo y brinda en las tabernas, pero las arcas de la isla no reciben ni un berrie.',
    'Tributo bajo': 'Un pequeño diezmo que casi nadie discute. Da para mantener lo básico sin que nadie se sienta exprimido.',
    'Tributo medio': 'Lo que cualquier isla civilizada cobra. Algunos refunfuñan al pagar, pero el dinero llega y la isla funciona.',
    'Tributo alto': 'Los recaudadores llaman a cada puerta con el libro de cuentas bajo el brazo. El tesoro se llena, pero el descontento crece en los muelles y los mercados, sobre todo entre los más pobres.',
    // Trabajo
    'Trabajo infantil': 'Niños de diez años cargan redes en el puerto y barren talleres en lugar de ir a la escuela. Hay más manos para trabajar, pero las familias lo viven como una humillación.',
    'Jornadas extendidas': 'La campana del taller suena antes del alba y no calla hasta bien entrada la noche. Se produce más, a costa del cansancio y la paciencia de los trabajadores.',
    'Trabajadores envejecidos': 'Los abuelos no cuelgan las herramientas: siguen remendando velas y cosiendo redes diez años más, a cambio de quedarse sin pensión.',
    // Interior
    'Toque de queda': 'Al ponerse el sol, las campanas mandan a todos a casa y las calles quedan para las patrullas. Los ladrones lo tienen difícil, y los enamorados y los taberneros también.',
    'Censura': 'Los panfletos se queman en la plaza y los periódicos pasan por las manos del gobernador antes de imprimirse. Se oyen menos quejas, pero nadie vigila ya a los poderosos.',
    'Ley marcial': 'Soldados en cada esquina, juicios sumarísimos y bayonetas caladas. La isla está en calma, pero es la calma de un cuartel.',
    'Trabajos forzados': 'Los presos pican piedra y arrastran troncos encadenados. Sacan adelante el trabajo, pero muchos no sobreviven a la condena.',
    // Código penal
    'Indulgente': 'Una multa, una reprimenda y a casa. Las cárceles están casi vacías, pero los rateros saben que delinquir sale barato.',
    'Moderado': 'Penas proporcionadas a cada delito: el término medio que aplican casi todas las islas.',
    'Severo': 'Años de celda por un robo y castigos ejemplares en la plaza. El crimen se lo piensa dos veces, pero las cárceles se llenan y el pueblo empieza a temer a sus jueces.',
    'Draconiano': 'Cadena perpetua por casi cualquier cosa y horca para el resto. El miedo lo frena todo, incluido el cariño del pueblo hacia quien gobierna.',
    // Condiciones penitenciarias
    'Inhumanas': 'Mazmorras húmedas, pan mohoso y cadenas oxidadas. Sale barato, pero muchos no salen vivos y el pueblo murmura con horror.',
    'Duras': 'Celdas frías y raciones escasas. Nadie quiere volver, aunque tampoco sale nadie mejor de lo que entró.',
    'Dignas': 'Comida suficiente, un catre seco y algo de luz. Lo justo para que la condena sea castigo y no tortura.',
    'Buenas': 'Patios soleados, talleres y médicos. Cuesta más, pero los presos salen con oficio y el pueblo lo ve con buenos ojos.',
    'Reformadoras': 'Escuelas, bibliotecas y oficios dentro de los muros. Las cárceles intentan devolver ciudadanos y no solo encerrar criminales. Es caro, pero la reincidencia cae en picado.',
    // Comercio
    'Libre comercio': 'Muelles abiertos a cualquier bandera. Las mercancías llegan baratas y abundantes, aunque a los productores de la isla les cuesta competir.',
    'Comercio neutral': 'Ni puertas abiertas ni cerradas: los barcos atracan, pagan sus tasas y siguen su ruta.',
    'Proteccionismo': 'Aduanas estrictas y aranceles altos para proteger lo de casa. Los artesanos locales lo celebran; el resto paga más caro lo que viene de fuera.',
    'Sin socio preferente': 'La isla trata a todos los mercaderes por igual, sin alianzas ni favores.',
    'Gobierno Mundial': 'Contratos firmados con sello oficial: los convoyes de la Marina traen mercancía algo más barata y una moneda estable, a cambio de acercarse a la órbita del Gobierno.',
    'Ejército Revolucionario': 'Barcos sin bandera descargan de noche víveres y panfletos. Los pobres reciben ayuda y simpatizan con la causa, y la isla queda marcada a ojos del Gobierno.',
    'Mercado negro pirata': 'Ron, sedas y gemas a precio de saldo, descargados en calas escondidas. Es barato, pero trae contrabandistas, sobornos y algún cadáver flotando en el puerto.',
    // Migración
    'Puertas abiertas': 'Cualquier barco puede desembarcar a sus pasajeros. La isla crece deprisa y los recién llegados se registran sin esconderse, aunque los más pobres temen por sus empleos.',
    'Regulada': 'Los que llegan se registran en la capitanía y se quedan si la isla prospera. Es el equilibrio habitual.',
    'Selectiva': 'Solo desembarcan quienes traen oficio o dinero. Llega poca gente, pero bien acomodada.',
    'Cerrada': 'Cadenas en la bocana del puerto y nadie entra sin permiso. La isla se encierra en sí misma, el comercio se resiente y el ambiente se enrarece.',
    'Libre': 'Quien quiera probar suerte en otro mar puede subir a cualquier barco.',
    'Visados de salida': 'Para marcharse hace falta un papel sellado que rara vez llega. Muchos se quedan a la fuerza y lo llevan mal.',
    'Prohibida': 'Nadie sale de la isla. Las familias se separan, los descontentos se acumulan y los traficantes cobran fortunas por una plaza en un bote nocturno.',
    'Programa de repatriación': 'Agentes del puerto recorren los barrios pobres buscando a quien no tiene papeles para subirlo al primer barco. Hay menos no censados, pero el miedo se nota.',
    'Incentivos de asentamiento': 'Tierras, herramientas y una bolsa de berries para cada familia que venga a quedarse. Los colonos llegan en masa.',
    // Educación y cultura
    'Sin escuelas': 'Los niños aprenden lo que les enseñan en el muelle o en la granja. La isla se va quedando atrás generación tras generación. Hay más críos en la calle y más hurtos, pero un pueblo que no sabe leer tampoco lee panfletos.',
    'Escuelas básicas': 'Un maestro, una pizarra y un aula para cada barrio. Lo suficiente para leer los carteles de recompensa y llevar las cuentas.',
    'Educación obligatoria hasta los 14': 'Todos los niños a clase hasta los catorce, sin excepciones. Los talleres pierden aprendices, pero la isla gana una generación preparada.',
    'Academias y universidad': 'Navegantes, médicos e ingenieros se forman en la isla. Llegan estudiantes de otros mares y el saber se convierte en orgullo local. Eso sí: en las aulas se discute todo, también quién gobierna.',
    'Mecenazgo de las artes': 'El gobierno paga teatros, retratos y orquestas. La isla gana fama y atrae a gente de todos los mares.',
    'Festivales y tradiciones': 'Fiestas del patrón, regatas y hogueras en la playa. La gente se siente parte de algo y se aferra a su bandera.',
    'Propaganda cultural': 'Obras de teatro, canciones y carteles que alaban al gobernador y su causa. Poco a poco, el pueblo empieza a pensar como quien lo paga.',
    // Sanidad
    'Solo medicina privada': 'El que puede pagar al médico se cura y el que no, reza. Los barrios pobres entierran a los suyos en silencio.',
    'Beneficencia': 'Conventos, hermandades y algún médico de buen corazón atienden a los pobres como pueden.',
    'Sanidad pública básica': 'Dispensarios en cada barrio y médicos pagados por el tesoro. Ya nadie muere por no tener un berrie.',
    'Sanidad universal': 'Hospitales para todos, sin preguntar ni cobrar. Es caro, pero la isla es de las más sanas de los mares.',
    'Cuarentenas obligatorias': 'Cuando llega una epidemia, banderas amarillas en el puerto y barrios enteros cerrados. Frena el contagio, aunque nadie trabaja a gusto encerrado.',
    'Campañas de vacunación': 'Médicos casa por casa con jeringas y paciencia. Las epidemias encuentran poca gente a la que atacar.',
    'Higiene pública': 'Alcantarillas, agua limpia y basuras recogidas cada mañana. Las ratas y las fiebres pierden terreno.',
    // Defensa
    'Desmilitarizada': 'Sin un solo soldado. La isla vive en paz y sin miedo a las botas, hasta que aparece en el horizonte una bandera que no debería estar ahí.',
    'Guarnición mínima': 'Unos pocos soldados vigilan el puerto y los almacenes. Lo justo para disuadir a los ladrones de poca monta.',
    'Defensa reforzada': 'Más soldados, vigías en los acantilados y cañones engrasados. Los vecinos duermen tranquilos, aunque pagan su precio.',
    'Militarización': 'Cuarteles en cada colina, desfiles cada domingo y reclutas por todas partes. La isla es una fortaleza, y vivir en ella lo parece.',
    'Milicia ciudadana': 'Panaderos, pescadores y herreros con un mosquete bajo la cama, listos cuando suena la campana de alarma.',
    'Servicio militar obligatorio': 'Todo joven pasa un tiempo en el cuartel aprendiendo a marchar y disparar. La isla tiene reservistas, pero los talleres pierden brazos.',
    'Fortificaciones costeras': 'Murallas de piedra, baterías de cañones y torres de vigía rodean la costa. Cualquier invasor lo pagará caro.',
    'Contrainteligencia': 'Hombres de gabardina vigilan a los forasteros, interceptan cartas y siguen a los sospechosos. Los espías enemigos lo tienen muy difícil, y alguno inocente también.',
    'Patrullas navales': 'Balandras armadas recorren las aguas de la isla día y noche. Los contrabandistas y los polizones tienen que buscarse otro puerto.',
    // Economía
    'Libre mercado': 'Cada cual comercia como quiere y donde quiere. Los audaces se hacen ricos, la isla produce más, y los que se quedan atrás se quedan muy atrás.',
    'Economía mixta': 'Mercaderes libres con un Estado que vigila y pone orden cuando hace falta. El equilibrio que conoce casi todo el mundo.',
    'Intervencionismo': 'El gobierno fija normas, reparte licencias y vigila los precios. La economía va algo más despacio, pero los pobres respiran mejor.',
    'Economía planificada': 'Funcionarios con libros de cuentas deciden qué se produce, cuánto y quién lo hace. Hay trabajo para todos, pero sin ambición nadie se esfuerza de más.',
    'Control de precios': 'El pan, el pescado y el ron tienen precio por decreto. Los pobres lo agradecen, pero los mercaderes traen menos y las estanterías se vacían.',
    'Subvenciones agrícolas': 'El tesoro paga semillas, arados y bueyes a los granjeros. Los campos rebosan de grano y las mesas, de comida.',
    'Estanco de licores y especias': 'El ron y la pimienta solo se venden en tiendas del gobierno, que se queda su parte. Bueno para el tesoro y malo para el humor de las tabernas.',
    'Banco de la isla': 'Una casa de moneda con caja fuerte presta dinero para obras y negocios. Se construye más barato, pero el dinero fácil sube los precios y tienta a los corruptos.',
    'Salario mínimo': 'Nadie puede cobrar menos de lo que marca la ley. Los trabajadores lo celebran, y algunos patronos empiezan a contratar a escondidas.',
    'Sindicatos legales': 'Los trabajadores se organizan, negocian y de vez en cuando cruzan los brazos. Hay menos rabia en las calles, aunque alguna huelga para los talleres.',
    'Prohibición de huelgas': 'Quien deja de trabajar va al calabozo. Las fábricas no paran, pero el resentimiento se cuece a fuego lento.',
    'Subsidio de desempleo': 'El que se queda sin trabajo recibe cada semana unas monedas del tesoro. Menos desesperación, menos robos y menos rabia.',
    // Medio ambiente
    'Reforestación': 'Cuadrillas plantan árboles en las laderas peladas. En unos años, los bosques volverán a cantar.',
    'Gestión de residuos': 'Carros de basura, vertederos lejos de las casas y fosas sépticas. El aire huele mejor y las ratas pasan hambre.',
    'Vedas de pesca y caza': 'Ciertas temporadas, las redes y las escopetas se guardan. Los bancos de peces y los ciervos se recuperan, aunque la mesa se resiente.',
    'Zonas protegidas': 'Bosques y playas donde no se tala ni se construye. Los vecinos pasean los domingos y la naturaleza respira.',
    // Vivienda y urbanismo
    'Chabolismo tolerado': 'Cada cual levanta su choza con lo que encuentra: tablones de barco, lonas y chapas. Cabe más gente, pero los barrios de barro crecen entre el crimen y las fiebres.',
    'Mercado libre de vivienda': 'Las casas se compran, se venden y se alquilan al precio que marque el mercado. Quien puede pagar, vive bien.',
    'Vivienda social': 'El tesoro levanta casas sencillas para quien más lo necesita. Los barrios pobres se dignifican poco a poco.',
    'Vivienda pública universal': 'Un hogar digno para cada familia, pagado por la isla. Cuesta mucho, pero nadie duerme en la calle y nadie que tenga casa quiere arriesgarla en una revuelta. Repartir las llaves, eso sí, da para muchos favores.',
    'Plan de ensanche': 'Arquitectos trazan calles anchas y manzanas nuevas más allá de las murallas viejas. La ciudad crece ordenada y sus edificios sufren menos.',
    'Alumbrado y calles empedradas': 'Farolas de aceite en cada esquina y adoquines donde antes había barro. Pasear de noche ya no da miedo.',
    'Zonificación por barrios': 'Los ricos en la colina, los pobres junto al puerto. Cada clase en su sitio: unos encantados y otros encerrados en guetos.',
    'Control de alquileres': 'Los caseros no pueden subir el alquiler a su antojo. Las familias respiran, aunque se construye menos y algún inspector se deja sobornar.',
    'Expropiaciones para obra pública': 'Si una casa estorba a la nueva carretera, el gobierno la compra a la fuerza. Las obras salen baratas, pero los propietarios no lo perdonan.'
  };

  function narrativaDe(txt) {
    txt = String(txt || '').replace(/^[^A-Za-zÁÉÍÓÚÑáéíóúñ¡¿]+/, '').trim();
    if (NARRATIVA[txt]) return NARRATIVA[txt];
    var mejor = '';
    Object.keys(NARRATIVA).forEach(function (k) { if (txt.indexOf(k) === 0 && k.length > mejor.length) mejor = k; });
    return mejor ? NARRATIVA[mejor] : '';
  }

  // Marca los nombres de las leyes de la pestaña de ministerios y los selectores para mostrar su globo
  function narrarLeyes(raiz) {
    if (!raiz) return;
    raiz.querySelectorAll('label').forEach(function (l) {
      if (!l.querySelector('input[type="checkbox"],input[type="radio"]')) return;
      var b = l.querySelector('b');
      var t = b && narrativaDe(b.textContent);
      if (t) { b.setAttribute('data-narra', t); b.classList.add('cdd-ley'); }
    });
    raiz.querySelectorAll('select').forEach(function (s) {
      var alguna = false;
      Array.prototype.forEach.call(s.options, function (o) { var t = narrativaDe(o.textContent); if (t) { o.title = t; alguna = true; } });
      if (!alguna) return;
      var poner = function () { var o = s.options[s.selectedIndex]; var t = o ? narrativaDe(o.textContent) : ''; if (t) s.setAttribute('data-narra', t); else s.removeAttribute('data-narra'); };
      poner();
      s.addEventListener('change', poner);
    });
  }

  var globoNarra = null;
  function iniciarGloboNarra() {
    if (globoNarra) return;
    var css = document.createElement('style');
    css.textContent = '.cdd-ley{cursor:help;border-bottom:1px dotted rgba(255,255,255,.45);}'
      + '.cdd-narra-globo{position:fixed;z-index:10000;max-width:340px;background:#1b140f;color:#f3e9d8;border:1px solid #8d6e63;border-left:4px solid #ffb74d;'
      + 'border-radius:8px;padding:9px 12px;font-size:12.5px;line-height:1.45;font-style:italic;box-shadow:0 8px 24px rgba(0,0,0,.55);pointer-events:none;display:none;}';
    document.head.appendChild(css);
    globoNarra = document.createElement('div');
    globoNarra.className = 'cdd-narra-globo';
    document.body.appendChild(globoNarra);
    var colocar = function (e) {
      var w = globoNarra.offsetWidth, hh = globoNarra.offsetHeight;
      var x = Math.min(e.clientX + 14, window.innerWidth - w - 8), y = e.clientY + 18;
      if (y + hh > window.innerHeight - 8) y = e.clientY - hh - 12;
      globoNarra.style.left = Math.max(8, x) + 'px'; globoNarra.style.top = Math.max(8, y) + 'px';
    };
    document.addEventListener('mouseover', function (e) {
      var el = e.target && e.target.closest ? e.target.closest('[data-narra]') : null;
      if (!el) { globoNarra.style.display = 'none'; return; }
      globoNarra.textContent = el.getAttribute('data-narra');
      globoNarra.style.display = 'block';
      colocar(e);
    });
    document.addEventListener('mousemove', function (e) { if (globoNarra.style.display === 'block') colocar(e); });
    document.addEventListener('mousedown', function () { globoNarra.style.display = 'none'; });
  }

  function contenidoPestana() {
    var vacio = function (txt) { return '<div class="cdd-bloque"><div style="font-size:13px;color:#8592a3;">' + txt + '</div></div>'; };
    if (vista === 'info') return bloquePoblacion() + bloqueDemografia() + bloqueSalud() + bloqueEconomia() + bloqueRebelion() + bloqueLog();
    if (vista === 'tiendas') return bloqueLocales();
    if (vista === 'staff' && E.es_staff) return bloqueStaff();
    if (vista === 'ministerios') {
      var m = {
        hacienda: function () { return bloqueTesoro(); },
        economia: function () { return bloqueEconomiaPol() + bloqueTrabajo(); },
        abastecimiento: function () { return bloqueRecursos(); },
        interior: function () { return bloqueGobierno(); },
        defensa: function () { return bloqueDefensa(); },
        sanidad: function () { return bloqueSanidad(); },
        cultura: function () { return bloqueCultura(); },
        vivienda: function () { return bloqueVivienda(); },
        ambiente: function () { return bloqueAmbiente(); },
        mundo: function () { return bloqueMundo(); },
      }[ministerio];
      var html = m ? m() : '';
      return html || vacio('Los ministerios solo funcionan en islas con gobernador: aquí no hay nada que gestionar.');
    }
    return '';
  }

  function barraAfiliacion(af, alto) {
    var h = '<div style="display:flex;height:' + alto + 'px;border-radius:' + (alto / 2) + 'px;overflow:hidden;background:#2c3646;">';
    Object.keys(E.afiliaciones).forEach(function (k) {
      if (af[k] > 0) h += '<i title="' + esc(E.afiliaciones[k].nombre) + ' ' + af[k] + '%" style="display:block;width:' + af[k] + '%;background:' + E.afiliaciones[k].color + ';"></i>';
    });
    return h + '</div>';
  }

  function colorFelicidad(v) { return v >= 70 ? '#66bb6a' : v >= 50 ? '#c0ca33' : v >= 30 ? '#ffa726' : '#ef5350'; }
  function caraFelicidad(v) { return v >= 70 ? '😄' : v >= 50 ? '🙂' : v >= 30 ? '😐' : '😠'; }

  function medidorFelicidad(v) {
    return '<div style="display:flex;align-items:center;gap:6px;margin:4px 0 8px;font-size:12px;"><span>' + caraFelicidad(v) + '</span>'
      + '<div style="flex:1;height:8px;border-radius:4px;background:#2c3646;overflow:hidden;"><i style="display:block;height:100%;width:' + v + '%;background:' + colorFelicidad(v) + ';"></i></div>'
      + '<b style="color:' + colorFelicidad(v) + ';min-width:42px;text-align:right;">' + v + '%</b></div>';
  }

  function graficoFelicidad(hist) {
    if (hist.length < 2) return '';
    var w = 260, h = 60, pad = 4, pts = [];
    hist.forEach(function (r, i) {
      pts.push((pad + i * (w - 2 * pad) / (hist.length - 1)).toFixed(1) + ',' + (h - pad - r.total / 100 * (h - 2 * pad)).toFixed(1));
    });
    return '<svg viewBox="0 0 ' + w + ' ' + h + '" style="width:100%;max-width:320px;height:auto;display:block;">'
      + '<line x1="0" x2="' + w + '" y1="' + (h / 2) + '" y2="' + (h / 2) + '" stroke="#2c3646" stroke-dasharray="3 3"/>'
      + '<polyline fill="none" stroke="var(--acento)" stroke-width="2" points="' + pts.join(' ') + '"/></svg>';
  }

  function bloqueFelicidad() {
    var F = E.felicidad, hist = F.historial, ult = hist.length ? hist[hist.length - 1] : null, ant = hist.length > 1 ? hist[hist.length - 2] : null;
    var tend = '';
    if (ult && ant) {
      var d = Math.round((ult.total - ant.total) * 10) / 10;
      tend = d > 0 ? '<span style="color:#66bb6a;">▲ +' + d + '</span>' : d < 0 ? '<span style="color:#ef5350;">▼ ' + d + '</span>' : '<span style="color:#8592a3;">= sin cambios</span>';
      tend += ' <span style="color:#8592a3;">respecto a la semana anterior</span>';
    }
    var h = '<div style="margin-top:16px;"><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">FELICIDAD</div>'
      + '<div style="display:flex;flex-wrap:wrap;gap:18px;align-items:center;">'
      + '<div><div style="font-size:30px;color:' + colorFelicidad(F.total) + ';font-weight:bold;">' + caraFelicidad(F.total) + ' ' + F.total + '%</div>'
      + '<div style="font-size:12px;">' + (tend || '<span style="color:#8592a3;">Media de la isla, ponderada por habitantes.</span>') + '</div>'
      + '<div style="font-size:12px;color:#8592a3;margin-top:4px;">Se actualiza cada lunes a las 00:00 (hora de España). Próxima: <b class="cdd-restante" data-fin="' + F.proxima + '">' + duracion(F.proxima - ahora()) + '</b></div></div>'
      + '<div style="flex:1;min-width:220px;">' + graficoFelicidad(hist) + '</div></div>';
    h += previsionFelicidad();   // el tributo se decide en Ministerios → Hacienda
    return h + '</div>';
  }

  var NOMBRE_CLASE = { alta: 'Alta', media: 'Media', baja: 'Baja', todas: 'Todas' };
  function signo(n) { n = Math.round(n * 100) / 100; return (n > 0 ? '+' : '') + n; }

  function previsionFelicidad() {
    var F = E.felicidad, P = F.prevision;
    var neto = { alta: 0, media: 0, baja: 0 };
    P.forEach(function (e) {
      Object.keys(neto).forEach(function (k) { if (e.clase === 'todas' || e.clase === k) neto[k] += e.puntos; });
    });
    var h = '<div style="margin-top:12px;background:#141a24;border:1px solid #2c3646;border-radius:8px;padding:10px 12px;">'
      + '<div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">PREVISIÓN PARA EL PRÓXIMO LUNES</div>'
      + '<div style="display:flex;gap:14px;flex-wrap:wrap;font-size:13px;margin-bottom:6px;">';
    Object.keys(neto).forEach(function (k) {
      var n = Math.round(neto[k] * 100) / 100;
      h += '<span>Clase ' + NOMBRE_CLASE[k].toLowerCase() + ': <b style="color:' + (n > 0 ? '#66bb6a' : n < 0 ? '#ef5350' : '#8592a3') + ';">' + signo(n) + '</b></span>';
    });
    h += '</div>';
    if (!P.length) return h + '<div style="font-size:12px;color:#8592a3;">Nada afecta a la felicidad esta semana.</div></div>';
    h += '<table style="width:100%;border-collapse:collapse;font-size:12px;">';
    P.forEach(function (e) {
      h += '<tr><td style="padding:3px 0;color:#d5dbe3;">' + esc(e.motivo) + '</td><td style="padding:3px 8px;color:#8592a3;">' + NOMBRE_CLASE[e.clase] + '</td>'
        + '<td style="padding:3px 0;text-align:right;font-weight:bold;color:' + (e.puntos > 0 ? '#66bb6a' : '#ef5350') + ';">' + signo(e.puntos) + '</td></tr>';
    });
    return h + '</table><div style="font-size:11px;color:#8592a3;margin-top:4px;">Puntos que se sumarán al ajuste de cada clase. La vuelta al equilibrio quita cada semana un 20% de lo acumulado, así que los efectos constantes se estabilizan en lugar de crecer sin fin.</div></div>';
  }

  function selectorTributo() {
    var F = E.felicidad, actual = F.tributos[F.tributo];
    var pc = F.tributo_clases;
    var desc = actual.puntos ? ' (' + ['alta', 'media', 'baja'].map(function (k) { return NOMBRE_CLASE[k].toLowerCase() + ' ' + signo(actual.puntos * pc[k]); }).join(', ') + ' por semana)' : '';
    var h = '<div style="margin-top:10px;font-size:13px;">💰 <b>' + esc(actual.nombre) + '</b><span style="color:#8592a3;">' + desc + '</span>';
    if (E.puede_construir || E.es_staff) {
      h += ' <select class="cdd-input" id="cdd-tributo" style="margin-left:8px;">';
      F.tributos.forEach(function (t) { h += '<option value="' + t.nivel + '"' + (t.nivel === F.tributo ? ' selected' : '') + '>' + esc(t.nombre) + (t.puntos ? ' (' + t.puntos + '/sem.)' : '') + '</option>'; });
      h += '</select>';
    }
    return h + '<div style="font-size:11px;color:#8592a3;">El tributo pesa más sobre la clase baja (×1,5) que sobre la media (×1) y la alta (×0,5). La cuantía la decide el narrador según la guía.</div></div>';
  }

  function formEventosAf() {
    var A = E.afiliaciones, optA = '';
    Object.keys(A).forEach(function (a) { optA += '<option value="' + a + '">' + esc(A[a].nombre) + '</option>'; });
    var lista = (E.af_eventos || []).map(function (ev) {
      return '<div style="display:flex;justify-content:space-between;gap:8px;align-items:center;padding:4px 0;border-bottom:1px solid #262f3d;font-size:13px;">'
        + '<span><b>' + esc(ev.motivo) + '</b> · ' + signo(ev.puntos) + '/sem. hacia ' + esc(A[ev.hacia] ? A[ev.hacia].nombre : ev.hacia) + ' · ' + NOMBRE_CLASE[ev.clase] + ' · quedan ' + ev.semanas + ' de ' + ev.semanas_total + '</span>'
        + '<button class="cdd-btn peligro" data-quitar-evaf="' + ev.id + '" style="padding:4px 8px;">Quitar</button></div>';
    }).join('');
    return '<div style="margin-top:14px;border-top:1px solid #2c3646;padding-top:10px;"><div style="font-size:12px;letter-spacing:2px;color:var(--acento);font-weight:bold;">EVENTOS DE AFILIACIÓN</div>'
      + (lista || '<div style="font-size:12px;color:#8592a3;margin:4px 0;">No hay eventos activos.</div>')
      + '<div style="display:flex;flex-wrap:wrap;gap:6px;align-items:flex-end;margin-top:8px;">'
      + '<div><label>Motivo</label><input class="cdd-input" id="cdd-ea-motivo" placeholder="Propaganda, represión, discurso..." style="width:220px;" /></div>'
      + '<div><label>Clase</label><select class="cdd-input" id="cdd-ea-clase"><option value="todas">Todas</option><option value="alta">Alta</option><option value="media">Media</option><option value="baja">Baja</option></select></div>'
      + '<div><label>Hacia</label><select class="cdd-input" id="cdd-ea-hacia">' + optA + '</select></div>'
      + '<div><label>Puntos/semana</label><input class="cdd-input" id="cdd-ea-puntos" placeholder="3" style="width:80px;" /></div>'
      + '<div><label>Semanas</label><input class="cdd-input" id="cdd-ea-semanas" type="number" min="1" max="52" value="1" style="width:70px;" /></div>'
      + '<button class="cdd-btn" id="cdd-ea-ok">Añadir evento</button></div>'
      + '<div style="font-size:11px;color:#8592a3;">Puntos negativos: la clase se aleja de esa ideología. Se multiplican por la tolerancia de cada clase.</div></div>';
  }

  function formEventos() {
    var F = E.felicidad;
    var lista = F.eventos.map(function (ev) {
      return '<div style="display:flex;justify-content:space-between;gap:8px;align-items:center;padding:4px 0;border-bottom:1px solid #262f3d;font-size:13px;">'
        + '<span><b>' + esc(ev.motivo) + '</b> · ' + signo(ev.puntos) + '/sem. · ' + NOMBRE_CLASE[ev.clase] + ' · quedan ' + ev.semanas + ' de ' + ev.semanas_total + '</span>'
        + '<button class="cdd-btn peligro" data-quitar-evento="' + ev.id + '" style="padding:4px 8px;">Quitar</button></div>';
    }).join('');
    return '<div style="margin-top:14px;border-top:1px solid #2c3646;padding-top:10px;"><div style="font-size:12px;letter-spacing:2px;color:var(--acento);font-weight:bold;">EVENTOS DE FELICIDAD</div>'
      + (lista || '<div style="font-size:12px;color:#8592a3;margin:4px 0;">No hay eventos activos.</div>')
      + '<div style="display:flex;flex-wrap:wrap;gap:6px;align-items:flex-end;margin-top:8px;">'
      + '<div><label>Motivo</label><input class="cdd-input" id="cdd-ev-motivo" placeholder="Ataque pirata, festival..." style="width:220px;" /></div>'
      + '<div><label>Clase</label><select class="cdd-input" id="cdd-ev-clase"><option value="todas">Todas</option><option value="alta">Alta</option><option value="media">Media</option><option value="baja">Baja</option></select></div>'
      + '<div><label>Puntos/semana</label><input class="cdd-input" id="cdd-ev-puntos" placeholder="-3" style="width:80px;" /></div>'
      + '<div><label>Semanas</label><input class="cdd-input" id="cdd-ev-semanas" type="number" min="1" max="52" value="1" style="width:70px;" /></div>'
      + '<button class="cdd-btn" id="cdd-ev-ok">Añadir evento</button></div></div>';
  }

  function colorCobertura(v) { return v >= 100 ? '#66bb6a' : v >= 90 ? '#c0ca33' : v >= 50 ? '#ffa726' : '#ef5350'; }

  var COLOR_CLASE = { alta: '#ffd54f', media: '#4fc3f7', baja: '#a1887f' };

  function bloqueIlegales() {
    var I = E.ilegales;
    if (!I) return '';
    var lo = Math.round(I.estimacion / (1 + I.error) / 10) * 10, hi = Math.round(I.estimacion / (1 - I.error) / 10) * 10;
    var h = '<div style="margin-top:8px;padding:8px;border-radius:6px;background:#141a24;border:1px dashed #5d6b80;font-size:12px;">'
      + '👤❓ <b>Población no censada (estimación): ~' + berries(I.estimacion) + '</b> <span style="color:#8592a3;">(±' + Math.round(I.error * 100) + '%: probablemente entre ' + berries(lo) + ' y ' + berries(hi) + ')</span>'
      + '<div style="color:#8592a3;">Inmigrantes sin censar: trabajan en negro (no tributan), comen y ocupan espacio. La vigilancia (Centro de Comunicaciones, Puesto de Guardia y presupuesto de seguridad) frena su llegada.</div>';
    if (I.real) {
      var R = I.real;
      h += '<div style="margin-top:4px;color:#ffd54f;">Staff · cifra real: <b>' + berries(R.actual) + '</b> · el lunes llegan ' + R.llegan + ' y se van ' + R.se_van + ' → ' + Math.round(R.nuevo)
        + ' (atractivo ×' + R.atractivo + ', vigilancia ' + Math.round(R.vigilancia * 100) + '%, salida ' + Math.round(R.salida * 100) + '%/sem.) · trabajan en negro ' + berries(I.empleo_negro) + ' (' + Math.round(I.cuota_negra * 100) + '% de los puestos)'
        + ' <input class="cdd-input" id="cdd-ileg-val" value="' + R.actual + '" style="width:80px;" /> <button class="cdd-btn sec" id="cdd-ileg-ok" style="padding:3px 8px;">Fijar</button></div>';
    }
    if ((E.puede_construir || E.es_staff) && I.estimacion > 0) {
      h += '<button class="cdd-btn sec" id="cdd-regularizar" style="margin-top:6px;padding:5px 10px;">📋 Regularizar (censarlos a todos)</button>'
        + '<span style="color:#8592a3;margin-left:6px;">Entran en el censo como clase baja y empiezan a tributar.</span>';
    }
    return h + '</div>';
  }

  function ocupacionHtml() {
    var P = E.poblacion, o = Math.round(P.ocupacion * 100), e = P.exceso;
    var col = e > 0 ? '#ef5350' : o >= 90 ? '#ffa726' : '#66bb6a';
    var h = '<div style="margin-top:4px;"><div style="height:8px;border-radius:4px;background:#2c3646;overflow:hidden;position:relative;">'
      + '<i style="display:block;height:100%;width:' + Math.min(100, o / 1.2) + '%;background:' + col + ';"></i>'
      + '<span style="position:absolute;top:0;bottom:0;left:' + (100 / 1.2) + '%;width:2px;background:#fff;opacity:.7;" title="Capacidad"></span></div>'
      + '<div style="font-size:12px;">Ocupación: <b style="color:' + col + ';">' + o + '%</b>'
      + (o >= 90 && !e ? ' · cerca del límite: nacen menos niños' : '') + '</div></div>';
    if (e > 0) {
      var x = Math.round(e * 1000) / 10;
      h += '<div style="margin-top:6px;padding:8px;border-radius:6px;background:rgba(239,83,80,.1);border:1px solid rgba(239,83,80,.4);font-size:12px;">'
        + '<b style="color:#ef5350;">🏚️ Sobrepoblación: ' + x + '% por encima de la capacidad.</b><br>'
        + 'Felicidad ' + signo(-Math.round(10 * e * 100) / 100) + ' alta, ' + signo(-Math.round(20 * e * 100) / 100) + ' media, ' + signo(-Math.round(30 * e * 100) / 100) + ' baja · '
        + 'rebelión ' + signo(Math.round(20 * e * 100) / 100) + ' · mortalidad ×' + (Math.round((1 + 3 * e) * 100) / 100) + ' · '
        + 'riesgo de epidemia +' + (Math.round(30 * e * 10) / 10) + '% · emigración ' + x + '% de los adultos · desgaste de edificios +' + (Math.round(5 * e * 100) / 100) + '% (por semana).</div>';
    }
    return h;
  }

  function bloqueDemografia() {
    var D = E.demografia;
    if (!D) return '';
    var max = 1;
    D.grupos.forEach(function (g) { max = Math.max(max, g.alta + g.media + g.baja); });
    var h = '<div class="cdd-bloque"><h4>DEMOGRAFÍA</h4><div style="display:flex;flex-wrap:wrap;gap:20px;">'
      + '<div style="flex:1;min-width:260px;">';
    D.grupos.slice().reverse().forEach(function (g) {
      var t = g.alta + g.media + g.baja, w = function (n, col, cl) { return '<i title="Clase ' + cl + ': ' + berries(n) + '" style="display:block;height:100%;width:' + (n / max * 100).toFixed(2) + '%;background:' + col + ';"></i>'; };
      h += '<div style="display:flex;align-items:center;gap:6px;font-size:10px;height:13px;margin-bottom:1px;">'
        + '<span style="width:38px;text-align:right;color:#8592a3;">' + g.edad + '</span>'
        + '<div style="flex:1;display:flex;height:11px;">' + w(g.baja, COLOR_CLASE.baja, 'baja') + w(g.media, COLOR_CLASE.media, 'media') + w(g.alta, COLOR_CLASE.alta, 'alta') + '</div>'
        + '<span style="width:52px;color:#aeb7c4;">' + berries(t) + '</span></div>';
    });
    h += '<div style="display:flex;gap:12px;font-size:11px;margin-top:4px;color:#aeb7c4;">'
      + ['baja', 'media', 'alta'].map(function (c) { return '<span><i style="display:inline-block;width:9px;height:9px;background:' + COLOR_CLASE[c] + ';margin-right:4px;"></i>Clase ' + c + '</span>'; }).join('') + '</div></div>';
    h += '<div style="flex:1;min-width:240px;font-size:13px;">'
      + '<div>Población censada: <b>' + berries(E.poblacion.total) + '</b> de una capacidad de <b>' + berries(D.capacidad) + '</b></div>'
      + ocupacionHtml() + bloqueIlegales();
    if (!D.activa) {
      h += '<div style="color:#8592a3;margin-top:6px;">La población solo cambia en islas con gobernador: aquí está congelada.</div>';
    } else if (D.prevision) {
      var R = D.prevision.resumen, F = D.prevision.factores;
      h += '<div style="margin-top:8px;font-size:12px;letter-spacing:2px;color:#aeb7c4;">PREVISIÓN PARA EL LUNES</div>'
        + '<div>👶 Nacimientos: <b style="color:#66bb6a;">+' + berries(R.nacimientos) + '</b></div>'
        + '<div>⚰️ Muertes: <b style="color:#ef5350;">−' + berries(R.muertes + R.vejez) + '</b> <span style="color:#8592a3;font-size:12px;">(' + berries(R.vejez) + ' de vejez)</span></div>'
        + (R.emigrantes ? '<div>🧳 Se marchan: <b style="color:#ef5350;">−' + berries(R.emigrantes) + '</b> <span style="color:#8592a3;font-size:12px;">(felicidad por debajo de 35)</span></div>' : '')
        + (R.inmigrantes ? '<div>⛵ Llegan: <b style="color:#66bb6a;">+' + berries(R.inmigrantes) + '</b> <span style="color:#8592a3;font-size:12px;">(felicidad por encima de 65)</span></div>' : '')
        + '<div style="margin-top:4px;">Saldo: <b style="color:' + (R.neto >= 0 ? '#66bb6a' : '#ef5350') + ';">' + (R.neto >= 0 ? '+' : '') + berries(R.neto) + '</b> → ' + berries(R.total_nuevo) + '</div>'
        + '<div style="margin-top:8px;font-size:11px;color:#8592a3;">Natalidad ×' + ['alta', 'media', 'baja'].map(function (c) { return F.natalidad[c] + ' (' + c + ')'; }).join(', ')
        + ' · comida ' + F.comida + '% · freno por densidad ×' + F.densidad
        + '<br>Mortalidad ×' + F.mortalidad + ' (básicos ' + F.basicos + '%, medicinas ' + F.medicinas + '%, asistencia sanitaria ' + Math.round(F.asistencia * 100) + '%)</div>';
    }
    if (D.ultima) {
      var U = D.ultima;
      h += '<div style="margin-top:8px;font-size:12px;color:#aeb7c4;">Última semana: +' + berries(U.nacimientos) + ' nacimientos, −' + berries(U.muertes + U.vejez) + ' muertes'
        + (U.emigrantes ? ', −' + berries(U.emigrantes) + ' emigrantes' : '') + (U.inmigrantes ? ', +' + berries(U.inmigrantes) + ' inmigrantes' : '') + '.</div>';
    }
    var hist = E.felicidad.historial.filter(function (r) { return r.poblacion > 0; });
    if (hist.length > 1) {
      var mn = Math.min.apply(null, hist.map(function (r) { return r.poblacion; })), mx = Math.max.apply(null, hist.map(function (r) { return r.poblacion; }));
      var pts = hist.map(function (r, i) { return (4 + i * 252 / (hist.length - 1)).toFixed(1) + ',' + (56 - (mx > mn ? (r.poblacion - mn) / (mx - mn) : 0.5) * 52).toFixed(1); });
      h += '<svg viewBox="0 0 260 60" style="width:100%;max-width:300px;margin-top:8px;"><polyline fill="none" stroke="var(--acento)" stroke-width="2" points="' + pts.join(' ') + '"/></svg>';
    }
    return h + '</div></div><div style="font-size:11px;color:#8592a3;margin-top:8px;">Capacidad: 1,5 × la población de partida, +4% por grado de la Base General. Se puede superar (la natalidad no baja del 15% y la prosperidad atrae gente hasta el 120%), con penalizaciones. Escala: ' + D.semanas_ano + ' semanas reales = 1 año de la isla (una semana, una estación). '
      + 'Nacen niños de los adultos de 15-44 años (menos en la clase alta), más con felicidad y comida y menos cerca de la capacidad; la mortalidad depende de la edad, los básicos, las medicinas y la sanidad. '
      + 'Los niños de hoy serán los trabajadores de mañana.</div></div>';
  }

  function bloqueTrabajo() {
    if (!E.recursos) return '';
    var T = E.recursos.trabajo, J = E.jubilacion, editable = E.puede_construir || E.es_staff;
    var tot = Math.max(1, T.ninos + T.activos + T.jubilados);
    var barra = function (n, col, txt) { return '<i title="' + txt + '" style="display:block;width:' + (n / tot * 100).toFixed(1) + '%;background:' + col + ';"></i>'; };
    var h = '<div class="cdd-bloque"><h4>TRABAJO</h4>'
      + '<div style="display:flex;height:12px;border-radius:6px;overflow:hidden;background:#2c3646;">'
      + barra(T.ninos, '#4fc3f7', 'Niños') + barra(T.activos, '#66bb6a', 'Edad de trabajar') + barra(T.jubilados, '#b0a28c', 'Jubilados') + '</div>'
      + '<div style="display:flex;flex-wrap:wrap;gap:16px;font-size:13px;margin-top:6px;">'
      + '<span>🧒 Niños (0-14): <b>' + berries(T.ninos) + '</b></span><span>🧑 Edad de trabajar (15-' + (T.edad_jubilacion - 1) + '): <b>' + berries(T.activos) + '</b></span>'
      + '<span>👴 Jubilados (' + T.edad_jubilacion + '+): <b>' + berries(T.jubilados) + '</b></span></div>';
    var ok = T.factor >= 1;
    var fila = function (txt, n, tip) { return '<div style="font-size:12px;display:flex;justify-content:space-between;gap:8px;"' + (tip ? ' title="' + esc(tip) + '"' : '') + '><span>' + txt + '</span><b>' + berries(n) + '</b></div>'; };
    // Puestos desglosados: cada recurso que se produce en la isla y el personal de los edificios
    var RR = E.recursos.recursos || {}, puestos = '';
    Object.keys(T.sectores || {}).forEach(function (k) {
      if (k === 'edificios') return;
      var r = RR[k];
      puestos += fila((r ? r.icono + ' ' + esc(r.nombre) : esc(k)) + ' <span style="color:#8592a3;">(producción)</span>', T.sectores[k], 'Gente necesaria para producir este recurso cada semana');
    });
    if (T.sectores && T.sectores.edificios) puestos += fila('🏛️ Personal de los edificios', T.sectores.edificios, 'Cada edificio en funcionamiento necesita 100 trabajadores por grado');
    if (!puestos) puestos = Object.keys(T.demanda_desglose).map(function (k) { return fila(esc(k), T.demanda_desglose[k]); }).join('');
    h += '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px;margin-top:12px;">'
      + '<div><div style="font-size:12px;letter-spacing:2px;color:#66bb6a;">GENTE QUE PUEDE TRABAJAR · ' + berries(T.oferta) + '</div>'
      + Object.keys(T.fuentes).map(function (k) { var n = T.fuentes[k]; return n < 0 ? '<div style="font-size:12px;display:flex;justify-content:space-between;gap:8px;color:#ef9a9a;"><span>' + esc(k) + '</span><b>−' + berries(-n) + '</b></div>' : fila(esc(k), n); }).join('') + '</div>'
      + '<div><div style="font-size:12px;letter-spacing:2px;color:#ffa726;">PUESTOS QUE HAY QUE CUBRIR · ' + berries(T.demanda) + '</div>' + puestos + '</div></div>';
    if (ok) {
      h += '<div style="margin-top:10px;font-size:14px;">✅ Todos los puestos están cubiertos: la isla produce al 100%.'
        + (T.paro > 0 ? ' Sin trabajo se queda el <b style="color:' + (T.paro > 0.10 ? '#ef5350' : '#c0ca33') + ';">' + Math.round(T.paro * 100) + '%</b> de la gente censada que podría trabajar'
          + (T.paro > 0.10 ? ' (por encima del 10%, el paro baja la felicidad de las clases baja y media).' : '.') : '') + '</div>';
    } else {
      var faltan = Math.max(1, Math.round(T.demanda * (1 - T.factor))), pct = Math.round(T.factor * 100);
      h += '<div style="margin-top:10px;font-size:14px;background:rgba(239,83,80,.08);border-left:3px solid #ef5350;padding:8px 12px;border-radius:0 6px 6px 0;">'
        + '⚠️ <b>Falta mano de obra.</b> Hay <b>' + berries(T.demanda) + '</b> puestos y solo se cubren unos <b>' + berries(T.demanda - faltan) + '</b>: quedan <b style="color:#ef5350;">' + berries(faltan) + '</b> vacíos.'
        + '<div style="font-size:13px;margin-top:4px;">Por eso los recursos que produce la isla (y lo que fabrican sus edificios) salen al <b style="color:#ef5350;">' + pct + '%</b>: '
        + 'de cada 100 unidades posibles solo se hacen ' + pct + '. Los edificios siguen abiertos; lo que baja es lo que producen.</div>'
        + '<div style="font-size:12px;color:#aeb7c4;margin-top:4px;">Para cubrir puestos: retrasar la edad de jubilación, aprobar alguna ley laboral de abajo (jornadas extendidas, trabajo infantil, trabajadores envejecidos), '
        + 'mejorar la formación, atraer población (Ministerio de Interior) o producir menos de los recursos que más gente piden.</div></div>';
    }

    if (E.ilegales && E.ilegales.cuota_negra_estimada > 0) {
      h += '<div style="font-size:12px;color:#ffa726;margin-top:4px;">🕶️ Trabajo en negro estimado: ~' + Math.round(E.ilegales.cuota_negra_estimada * 100) + '% de los puestos los ocupan no censados (no tributan, la economía sumergida reduce la recaudación y quitan empleo a los censados).</div>';
    }

    // Leyes laborales
    var dis = editable ? '' : ' disabled';
    h += '<div style="margin-top:14px;border-top:1px solid #2c3646;padding-top:10px;"><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">LEYES LABORALES</div>'
      + '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;">'
      + '<div><label style="font-size:13px;">Edad de jubilación: <b id="cdd-jub-v">' + T.edad_jubilacion + '</b> años</label>'
      + '<input type="range" id="cdd-jub" min="' + J.min + '" max="' + J.max + '" step="1" value="' + T.edad_jubilacion + '" style="width:100%;accent-color:var(--acento);"' + dis + ' />'
      + '<div style="font-size:11px;color:#8592a3;" id="cdd-jub-ef"></div>'
      + '<label style="font-size:13px;display:block;margin-top:8px;">Pensión por jubilado y semana</label>'
      + '<input class="cdd-input" type="number" min="0" id="cdd-pension" value="' + T.pension + '" style="width:120px;"' + dis + ' /> berries'
      + '<div style="font-size:11px;color:#8592a3;" id="cdd-pension-ef"></div></div><div>';
    Object.keys(E.politicas).forEach(function (k) {
      var p = E.politicas[k], ef = ['alta', 'media', 'baja'].map(function (c, i) { return p.felicidad[i] ? NOMBRE_CLASE[c].toLowerCase() + ' ' + signo(p.felicidad[i]) : null; }).filter(Boolean).join(', ');
      h += '<label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;margin-bottom:8px;"><input type="checkbox" data-pol="' + k + '"' + (T.politicas[k] ? ' checked' : '') + dis + ' style="margin-top:3px;" />'
        + '<span><b>' + esc(p.nombre) + '</b><br><span style="font-size:11px;color:#8592a3;">' + esc(p.desc) + ' Felicidad/sem.: ' + ef + '.</span></span></label>';
    });
    h += '</div></div>' + (editable ? '<button class="cdd-btn" id="cdd-trab-ok" style="margin-top:6px;">Guardar leyes laborales</button><div id="cdd-sim-trab" style="margin-top:8px;"></div>' : '') + '</div>';
    var SN = E.siniestralidad;
    if (SN) {
      h += '<div style="margin-top:14px;border-top:1px solid #2c3646;padding-top:10px;"><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">⛑️ SINIESTRALIDAD LABORAL</div>'
        + '<div style="font-size:14px;">Muertes previstas el lunes: <b style="color:' + (SN.muertes_exactas >= 5 ? '#ef5350' : SN.muertes_exactas >= 1 ? '#ffa726' : '#66bb6a') + ';">' + SN.muertes_exactas + '</b>'
        + ' <span style="font-size:12px;color:#8592a3;">(' + SN.por_mil + ' por cada 1.000 de ' + berries(SN.ocupados) + ' trabajadores; la parte decimal se sortea)</span></div>'
        + '<div style="font-size:12px;margin-top:4px;">' + SN.sectores.slice(0, 6).map(function (s) {
          return esc(s.sector) + ': ' + berries(s.trabajadores) + ' trab. × ' + (Math.round(s.peligrosidad * 1000) / 10) + '%/año';
        }).join(' · ') + '</div>'
        + '<div style="font-size:12px;margin-top:4px;">Por edad: ' + SN.por_edad.map(function (g) {
          return esc(g.grupo) + ' ' + berries(g.trabajadores) + ' trab. (riesgo ×' + g.factor + ', ' + (Math.round(g.muertes_ano / (E.demografia ? E.demografia.semanas_ano : 4) * 100) / 100) + ' muertes/sem.)';
        }).join(' · ') + '</div>'
        + '<div style="font-size:12px;color:#8592a3;">Multiplicador ×' + SN.multiplicador + (Object.keys(SN.agravantes).length ? ' (' + Object.keys(SN.agravantes).map(function (k) { return esc(k) + ' ×' + SN.agravantes[k]; }).join(', ') + ')' : '') + '</div>'
        + '<div style="font-size:11px;color:#8592a3;">La minería de gemas y la tala son lo más peligroso. Los niños (×2), los jóvenes (×1,4) y los mayores (×1,2 a ×2) tienen más accidentes que los adultos de 20-49; las jornadas extendidas y las epidemias lo agravan; el presupuesto de seguridad laboral lo reduce hasta un 70%. Los accidentes restan felicidad a las clases baja y media.</div></div>';
    }
    return h + '<div style="font-size:11px;color:#8592a3;margin-top:8px;">Trabajan los adultos según su clase (alta 20%, media 80%, baja 90%). La producción propia de cada recurso necesita trabajadores y cada edificio 100 por grado; '
      + 'sin bastantes, toda la producción baja en proporción. Las pensiones se pagan cada lunes desde el tesoro.</div></div>';
  }

  function enlazarTrabajo() {
    var jub = document.getElementById('cdd-jub');
    if (!jub) return;
    var T = E.recursos.trabajo, J = E.jubilacion;
    var refrescar = function () {
      var v = parseInt(jub.value, 10), d = Math.round((J.defecto - v) * J.felicidad * 100) / 100;
      document.getElementById('cdd-jub-v').textContent = v;
      document.getElementById('cdd-jub-ef').textContent = d ? 'Felicidad/sem. ' + signo(d) + ' (respecto a jubilarse a los ' + J.defecto + ')' : 'Jubilación estándar: sin efecto en la felicidad';
      var pen = parseInt(document.getElementById('cdd-pension').value, 10) || 0;
      var pf = Math.round((2 * (1 - Math.exp(-pen / J.pension_ref)) - 1) * (T.jubilados / Math.max(1, E.poblacion.total) / 0.10) * 100) / 100;
      document.getElementById('cdd-pension-ef').textContent = 'Coste aprox.: ' + berries(T.pensionistas * pen) + ' /sem. · Felicidad/sem.: ' + signo(pf) + (pen ? '' : ' (jubilados sin pensión)');
    };
    var cambio = function () { trabajoCambiado = true; refrescar(); pedirSimulacion('cdd-sim-trab'); };
    jub.addEventListener('input', cambio);
    on('cdd-pension', 'input', cambio);
    document.querySelectorAll('#cdd-app [data-pol]').forEach(function (c) { c.addEventListener('change', cambio); });
    refrescar();
    if (trabajoCambiado) pedirSimulacion('cdd-sim-trab');
    var ok = document.getElementById('cdd-trab-ok');
    if (ok) ok.addEventListener('click', function () {
      var p = { action: 'trabajo', edad: jub.value, pension: document.getElementById('cdd-pension').value || '0' };
      document.querySelectorAll('#cdd-app [data-pol]').forEach(function (c) { p['pol_' + c.getAttribute('data-pol')] = c.checked ? '1' : '0'; });
      accion(p).then(function () { trabajoCambiado = false; });
    });
  }

  function bloqueSalud() {
    var S = E.salud;
    if (!S) return '';
    var R = E.recursos ? E.recursos.recursos : {};
    var h = '<div class="cdd-bloque"><h4>SALUD Y PLAGAS</h4>';

    if (S.activos.length) {
      S.activos.forEach(function (b) {
        var sube = b.siguiente > b.severidad, col = b.tipo === 'enfermedad' ? '#ef5350' : '#ffa726';
        var efectos = [];
        Object.keys(b.efectos.produccion).forEach(function (r) { efectos.push('producción de ' + (R[r] ? R[r].nombre.toLowerCase() : r) + ' −' + Math.round(b.efectos.produccion[r] * b.severidad / 100) + '%'); });
        Object.keys(b.efectos.almacen).forEach(function (r) { efectos.push('se come un ' + Math.round(b.efectos.almacen[r] * b.severidad / 100) + '% del almacén de ' + (R[r] ? R[r].nombre.toLowerCase() : r)); });
        if (b.tipo === 'enfermedad') efectos.push('unos ' + berries(b.muertes_semana) + ' muertos/semana', 'más consumo de medicinas', 'menos impuestos');
        var cont = Object.keys(b.contencion.partes).map(function (k) { return esc(k) + ' ' + Math.round(b.contencion.partes[k] * 100) + '%'; });
        h += '<div style="background:#141a24;border:1px solid ' + col + ';border-radius:8px;padding:10px 12px;margin-bottom:10px;">'
          + '<div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;"><b style="font-size:15px;color:#fff;">' + b.icono + ' ' + esc(b.nombre) + '</b>'
          + '<span style="font-size:12px;color:#8592a3;">' + (b.tipo === 'enfermedad' ? 'Enfermedad' : 'Plaga') + ' · desde el ' + esc(b.desde) + (b.muertes ? ' · ' + berries(b.muertes) + ' muertos' : '') + '</span></div>'
          + '<div style="display:flex;align-items:center;gap:8px;margin:6px 0;"><div style="flex:1;height:10px;border-radius:5px;background:#2c3646;overflow:hidden;"><i style="display:block;height:100%;width:' + b.severidad + '%;background:' + col + ';"></i></div>'
          + '<b style="min-width:120px;text-align:right;">' + b.severidad + '% → <span style="color:' + (sube ? '#ef5350' : '#66bb6a') + ';">' + (b.siguiente ? b.siguiente + '%' : 'se extingue') + '</span></b></div>'
          + '<div style="font-size:12px;color:#d5dbe3;">Efectos: ' + efectos.join(' · ') + '</div>'
          + (b.inmunes !== null && b.inmunes !== undefined ? '<div style="font-size:12px;color:#d5dbe3;">🛡️ Inmunes (la han pasado y sobrevivido): ' + b.inmunes + '% · el contagio se frena un ' + Math.round(b.inmunes) + '%</div>' : '')
          + '<div style="font-size:12px;color:#8592a3;">Contagio ×' + b.contagio + ' · contención ' + Math.round(b.contencion.total * 100) + '%' + (cont.length ? ' (' + cont.join(', ') + ')' : ' (ninguna)') + '</div>';
        if (E.es_staff) {
          h += '<div style="margin-top:6px;display:flex;gap:6px;align-items:center;font-size:12px;">Staff: <input class="cdd-input" data-brote-sev="' + b.id + '" value="' + b.severidad + '" style="width:60px;" />%'
            + '<button class="cdd-btn sec" data-brote-ajustar="' + b.id + '" style="padding:4px 8px;">Ajustar</button>'
            + '<button class="cdd-btn peligro" data-brote-fin="' + b.id + '" style="padding:4px 8px;">Cortar</button></div>';
        }
        h += '</div>';
      });
    } else {
      h += '<div style="font-size:13px;color:#66bb6a;margin-bottom:8px;">Sin brotes activos.</div>';
    }
    [['enfermedad', 'Enfermedad'], ['plaga', 'Plaga']].forEach(function (t) {
      var r = S.riesgo[t[0]];
      if (!r) return;
      var partes = Object.keys(r.partes).map(function (k) { var v = r.partes[k] * 100; return esc(k) + ' ' + (v > 0 ? '+' : '') + (Math.round(v * 10) / 10) + '%'; });
      h += '<div style="font-size:12px;padding:2px 0;">Riesgo de ' + t[1].toLowerCase() + ' nueva el lunes: <b style="color:' + (r.total >= 0.08 ? '#ef5350' : r.total >= 0.04 ? '#ffa726' : '#66bb6a') + ';">'
        + (Math.round(r.total * 1000) / 10) + '%</b> <span style="color:#8592a3;">(' + partes.join(', ') + ')</span></div>';
    });
    if (E.es_staff) {
      var opt = '';
      Object.keys(S.catalogo).forEach(function (k) { opt += '<option value="' + k + '">' + S.catalogo[k].icono + ' ' + esc(S.catalogo[k].nombre) + '</option>'; });
      h += '<div style="margin-top:10px;display:flex;flex-wrap:wrap;gap:6px;align-items:center;font-size:12px;">Staff: provocar <select class="cdd-input" id="cdd-br-clave">' + opt + '</select>'
        + ' con intensidad <input class="cdd-input" id="cdd-br-sev" value="10" style="width:60px;" />% <button class="cdd-btn sec" id="cdd-br-ok" style="padding:5px 10px;">Provocar brote</button>'
        + '</div>';
    }
    return h + '<div style="font-size:11px;color:#8592a3;margin-top:8px;">Cada semana la intensidad se multiplica por el contagio y se reduce con la contención; por debajo del 2% el brote se extingue. '
      + 'Enfermedades: Hospital, medicinas y sanidad. Plagas: Base General, obras públicas y sanidad. Como mucho hay un brote de cada tipo a la vez.</div></div>';
  }

  function bloqueEconomia() {
    var X = E.economia;
    if (!X) return '';
    var medidor = function (titulo, d, umbrales) {
      var v = d.actual, col = v >= umbrales[1] ? '#ef5350' : v >= umbrales[0] ? '#ffa726' : '#66bb6a';
      var partes = Object.keys(d.partes).map(function (k) {
        var p = d.partes[k];
        return '<div style="display:flex;justify-content:space-between;font-size:11px;"><span>' + esc(k) + '</span><b style="color:' + (p > 0 ? '#ef5350' : '#66bb6a') + ';">' + signo(p) + '</b></div>';
      }).join('');
      return '<div style="background:#141a24;border:1px solid #2c3646;border-radius:8px;padding:10px 12px;">'
        + '<div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;">' + titulo + '</div>'
        + '<div style="font-size:24px;font-weight:bold;color:' + col + ';">' + v + '%</div>'
        + '<div style="height:6px;border-radius:3px;background:#2c3646;overflow:hidden;margin:4px 0;"><i style="display:block;height:100%;width:' + Math.min(100, v) + '%;background:' + col + ';"></i></div>'
        + '<div style="font-size:12px;">El lunes: <b style="color:' + (d.delta > 0 ? '#ef5350' : d.delta < 0 ? '#66bb6a' : '#8592a3') + ';">' + signo(d.delta) + '</b> → ' + d.nuevo + '%</div>' + partes + '</div>';
    };
    var I = X.inflacion, icol = I.tasa > X.tolerable ? '#ef5350' : I.tasa > 0.2 ? '#ffa726' : '#66bb6a';
    var h = '<div class="cdd-bloque"><h4>CRIMEN, CORRUPCIÓN E INFLACIÓN</h4><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:12px;">'
      + medidor('🕶️ CRIMEN ORGANIZADO', X.crimen, [20, 50]) + medidor('💼 CORRUPCIÓN', X.corrupcion, [20, 50])
      + '<div style="background:#141a24;border:1px solid #2c3646;border-radius:8px;padding:10px 12px;"><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;">📈 INFLACIÓN</div>'
      + '<div style="font-size:24px;font-weight:bold;color:' + icol + ';">' + signo(I.tasa) + '% <span style="font-size:12px;color:#8592a3;">/sem.</span></div>'
      + '<div style="font-size:12px;">Índice de precios: <b>' + I.indice + '</b> → ' + Math.round(I.nuevo * 100) / 100 + ' <span style="color:#8592a3;">(100 = precios de partida)</span></div>'
      + Object.keys(I.partes).map(function (k) { var p = I.partes[k]; return '<div style="display:flex;justify-content:space-between;font-size:11px;"><span>' + esc(k) + '</span><b style="color:' + (p > 0 ? '#ef5350' : '#66bb6a') + ';">' + signo(p) + '%</b></div>'; }).join('')
      + '</div></div>';
    if (E.es_staff) {
      h += '<div style="margin-top:10px;display:flex;flex-wrap:wrap;gap:6px;align-items:center;font-size:12px;">Staff: crimen <input class="cdd-input" id="cdd-eco-cr" value="' + X.crimen.actual + '" style="width:60px;" />%'
        + ' corrupción <input class="cdd-input" id="cdd-eco-co" value="' + X.corrupcion.actual + '" style="width:60px;" />%'
        + ' índice <input class="cdd-input" id="cdd-eco-ix" value="' + I.indice + '" style="width:80px;" /> <button class="cdd-btn sec" id="cdd-eco-ok" style="padding:5px 10px;">Fijar</button></div>';
    }
    return h + '<div style="font-size:11px;color:#8592a3;margin-top:8px;">Crimen: se queda hasta un 30% de los impuestos (extorsión), roba lujo del almacén, resta felicidad (más a los ricos) y trae más no censados. '
      + 'Corrupción: desvía hasta un 40% de los impuestos, el presupuesto rinde hasta un 50% menos y alimenta la rebelión. '
      + 'Inflación: encarece obras, reparaciones, importaciones y mantenimiento; los impuestos solo suben a medias y las pensiones pierden valor; por encima del ' + X.tolerable + '% semanal resta felicidad. '
      + 'Se combaten con la partida ⚖️ Justicia y policía, seguridad, educación, el Puesto de Guardia, el Centro de Comunicaciones y manteniendo la isla abastecida.</div></div>';
  }

  var COLOR_OFICIO = { 'Artesano': '#a1887f', 'Médico': '#66bb6a', 'Navegante': '#29b6f6', 'Inventor': '#ffa726', 'Carpintero': '#8d6e63', 'Cocinero': '#ef5350',
    'Mercader': '#fbc02d', 'Investigador': '#9575cd', 'Aventurero': '#43a047', 'Recolector': '#9ccc65', '': '#78909c' };

  function bloqueLocales() {
    var L = E.locales;
    if (!L) return '';
    var huecos = '';
    for (var i = 0; i < L.huecos; i++) huecos += '<i class="' + (i < L.usados ? 'on' : '') + '" title="' + (i < L.usados ? 'Ocupado' : 'Libre') + '"></i>';
    var h = '<div class="tnd-hero"><div style="flex:1;min-width:220px;"><div class="sub">GREMIO DE MERCADERES</div><h3>🏪 DISTRITO COMERCIAL</h3>'
      + '<div style="font-size:12px;color:#d7ccc8;margin-top:4px;">Tiendas, talleres y negocios de los vecinos de ' + esc(E.isla.nombre) + '.</div></div>'
      + '<div class="tnd-stat">Huecos libres<b>' + L.libres + ' / ' + L.huecos + '</b>' + (L.huecos ? '<div class="tnd-huecos">' + huecos + '</div>' : '') + '</div>'
      + '<div class="tnd-stat">Negocios<b>' + L.usados + '</b>en ' + L.locales.length + ' parcela' + (L.locales.length === 1 ? '' : 's') + '</div>'
      + '<div class="tnd-stat">Impuesto de ventas<b>' + L.impuesto_general + '%</b>salvo subvención</div></div>';
    if (L.puede_fijar) {
      h += '<div class="tnd-form" style="margin-top:12px;">🏛️ <b>Gobierno</b> · precio de la parcela comercial (0 = no se venden): '
        + '<input class="cdd-input" type="number" min="0" id="cdd-loc-precio" value="' + L.precio + '" style="width:140px;" /> '
        + '<button class="tnd-btn" id="cdd-loc-precio-ok">Fijar precio</button> <span style="color:#8592a3;">El precio y el ' + (L.itp * 100).toFixed(1).replace('.', ',') + '% de impuesto de transmisión van al tesoro.</span></div>';
    }
    if (L.puede_comprar) {
      h += '<div class="tnd-sevende"><span class="cartel">SE VENDE</span>'
        + '<div style="flex:1;min-width:220px;"><b style="font-size:15px;">Parcela comercial</b><div style="font-size:12px;">' + berries(L.precio) + ' + ' + berries(L.impuesto)
        + ' de impuesto de transmisión = <b>' + berries(L.precio + L.impuesto) + ' berries</b>. Dentro podrás abrir uno o varios negocios (cada uno ocupa un hueco del Gremio).</div></div>'
        + '<input class="cdd-input" id="cdd-loc-nombre" maxlength="80" placeholder="Nombre de tu parcela (opcional)" style="width:200px;background:#fff8ec;color:#3e2723;border-color:#8d6e63;" />'
        + '<button class="tnd-btn" id="cdd-loc-comprar" style="padding:8px 16px;font-size:13px;">Comprar</button></div>';
    } else if (L.motivo_no_compra) {
      h += '<div class="tnd-aviso">🛈 ' + esc(L.motivo_no_compra) + '</div>';
    }
    h += bloqueOfertasLocales();
    var optT = Object.keys(L.tipos).map(function (k) { var t = L.tipos[k]; return '<option value="' + k + '">' + t.icono + ' ' + esc(t.nombre) + (t.oficio ? ' (' + esc(t.oficio) + ')' : '') + '</option>'; }).join('');
    if (!L.locales.length) h += '<div class="tnd-aviso" style="color:#aeb7c4;border-color:#3a4352;background:none;">Todavía no hay ningún negocio en la isla.</div>';
    L.locales.forEach(function (l) {
      var gestiona = l.mio || E.es_staff;
      h += '<div class="tnd-calle"><div class="tnd-calle-cab"><span class="nombre">📍 ' + esc(l.nombre || 'Parcela comercial') + '</span>'
        + '<span class="tnd-dueno"><img src="' + esc(l.dueno.avatar) + '" alt="" /><span>de <a href="' + esc(l.dueno.link) + '">' + esc(l.dueno.nombre) + '</a><br><span style="font-size:10px;">desde el ' + esc(l.comprado) + '</span></span>'
        + (gestiona ? ' <button class="tnd-btn peligro" data-loc-abandonar="' + l.id + '" style="font-size:11px;">Abandonar</button>' : '')
        + (L.cliente && !l.mio ? ' <button class="tnd-btn" data-ofl-parcela="' + l.id + '" style="font-size:11px;" title="Ofrece al dueño comprarle la parcela entera">💰 Ofertar</button>' : '') + '</span></div>'
        + '<div class="tnd-escaparates">';
      l.negocios.forEach(function (n) {
        var color = COLOR_OFICIO[n.oficio] || COLOR_OFICIO[''];
        h += '<div class="tnd-tienda' + (n.cerrado ? ' tnd-cerrado' : '') + (escAbiertos[n.id] ? ' abierta' : '') + '" style="--c:' + color + ';">'
          + '<div class="tnd-toldo"></div><div class="tnd-cartel">' + esc(n.nombre) + '</div>'
          + '<div class="tnd-icono">' + n.icono + '</div><div class="tnd-tipo">' + esc(n.tipo_nombre) + '</div>'
          + (n.descripcion ? '<div class="tnd-desc">' + esc(n.descripcion) + '</div>' : '<div class="tnd-desc"></div>')
          + '<div class="tnd-pie"><span>' + (n.subvencionado ? '🏷️ ' + n.impuesto + '% imp.' : 'desde ' + esc(n.abierto)) + '</span>'
          + '<span>' + (gestiona ? '<button class="tnd-btn peligro" data-neg-cerrar="' + n.id + '" style="padding:4px 8px;" title="Cerrar el negocio">✕</button> ' : '')
          + (L.cliente && !l.mio ? '<button class="tnd-btn" data-ofl-hueco="' + n.id + '" data-local="' + l.id + '" style="padding:4px 8px;" title="Ofrece comprar este hueco (el negocio cierra si se acepta)">💰</button> ' : '')
          + '<button class="tnd-btn claro" data-esc-toggle="' + n.id + '">🛒 ' + (n.venta.length + n.compra.length) + (escAbiertos[n.id] ? ' ▲' : ' ▼') + '</button></span></div></div>';
      });
      if (gestiona) {
        var gratis = l.negocios.length < l.pagados, coste = L.precio + L.impuesto;
        var txtAbrir = gratis ? 'Abrir (incluido en tu parcela)' : (L.precio ? 'Abrir por ' + berries(coste) + ' berries' : 'Venta cerrada por el gobernador');
        h += L.libres > 0
          ? '<div class="tnd-nuevo"><span class="t">＋ Abrir negocio</span>'
            + '<span style="color:#aeb7c4;">' + (gratis ? 'Tienes un hueco pagado libre en esta parcela.' : 'Cada negocio más cuesta lo mismo que una parcela: ' + berries(L.precio) + ' + ' + berries(L.impuesto) + ' de impuesto.') + '</span>'
            + '<select class="cdd-input" data-neg-tipo="' + l.id + '" style="max-width:100%;">' + optT + '</select>'
            + '<input class="cdd-input" data-neg-nombre="' + l.id + '" maxlength="80" placeholder="Nombre del negocio" />'
            + '<textarea class="cdd-input" data-neg-desc="' + l.id + '" maxlength="400" placeholder="Descripción (opcional)" style="min-height:44px;"></textarea>'
            + '<button class="tnd-btn" data-neg-abrir="' + l.id + '" data-coste="' + (gratis ? 0 : coste) + '"' + (!gratis && !L.precio && !E.es_staff ? ' disabled' : '') + '>' + txtAbrir + '</button></div>'
          : '<div class="tnd-nuevo" style="justify-content:center;color:#8592a3;">No quedan huecos en el Gremio para abrir más negocios.</div>';
      }
      if (!l.negocios.length && !gestiona) h += '<div style="color:#8592a3;font-size:13px;">Parcela sin negocios todavía.</div>';
      h += '</div>';
      l.negocios.forEach(function (n) { if (escAbiertos[n.id]) h += panelEscaparate(n, l); });
      h += '</div>';
    });
    return h + '<div style="font-size:11px;color:#8592a3;margin-top:10px;">Huecos por grado del Gremio de Mercaderes: '
      + L.por_grado.slice(1).map(function (n, i) { return 'G' + (i + 1) + ' ' + n; }).join(' · ') + '. Si el Gremio baja de grado o queda en ruinas, los negocios que no quepan quedan cerrados hasta que haya sitio.</div>';
  }

  function bloqueOfertasLocales() {
    var O = E.locales.ofertas_locales;
    if (!O || (!O.recibidas.length && !O.enviadas.length)) return '';
    var fila = function (o, botones) {
      return '<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;padding:6px 0;border-top:1px solid rgba(255,255,255,.08);">'
        + '<span style="flex:1;min-width:220px;">' + (o.tipo === 'parcela' ? '📍 Parcela' : '🏪 Hueco') + ' <b>' + esc(o.objetivo) + '</b> · '
        + '<a href="' + esc(o.comprador_link) + '">' + esc(o.comprador) + '</a> ofrece <b>' + berries(o.precio) + ' berries</b>'
        + ' <span style="color:#8592a3;font-size:11px;">(' + esc(o.fecha) + ')</span>'
        + (o.mensaje ? '<div style="font-size:12px;color:#d7ccc8;font-style:italic;">«' + esc(o.mensaje) + '»</div>' : '') + '</span>'
        + '<span>' + botones + '</span></div>';
    };
    var h = '';
    if (O.recibidas.length) {
      h += '<div class="tnd-form" style="margin-top:12px;">📨 <b>Ofertas recibidas</b>' + O.recibidas.map(function (o) {
        return fila(o, '<button class="tnd-btn" data-ofl-aceptar="' + o.id + '" data-tipo="' + o.tipo + '" data-precio="' + o.precio + '">Aceptar</button> '
          + '<button class="tnd-btn peligro" data-ofl-rechazar="' + o.id + '">Rechazar</button>');
      }).join('') + '</div>';
    }
    if (O.enviadas.length) {
      h += '<div class="tnd-form" style="margin-top:12px;">📤 <b>Tus ofertas</b> <span style="color:#8592a3;font-size:11px;">(el precio y el impuesto de transmisión quedan reservados hasta que se resuelva)</span>'
        + O.enviadas.map(function (o) { return fila(o, '<button class="tnd-btn peligro" data-ofl-retirar="' + o.id + '">Retirar</button>'); }).join('') + '</div>';
    }
    return h;
  }

  function pedirOfertaLocal(params, que) {
    var L = E.locales, pct = (L.itp * 100).toFixed(1).replace('.', ',');
    var v = prompt('¿Cuántos berries ofreces por ' + que + '?\nSe reservan de tus berries junto con un ' + pct + '% de impuesto de transmisión hasta que el dueño acepte o rechace (o la retires).\nSi acepta, ' + (params.tipo === 'parcela' ? 'todos sus negocios cierran y la parcela pasa a ser tuya.' : 'ese negocio cierra y su hueco pasa a ser tuyo.'));
    if (v === null) return;
    var precio = parseInt(String(v).replace(/[^\d]/g, ''), 10);
    if (!precio || precio < 1) { alert('Precio no válido'); return; }
    var itp = Math.round(precio * L.itp);
    var msg = prompt('Mensaje para el dueño (opcional):', '');
    if (msg === null) return;
    if (!confirm('Ofrecer ' + berries(precio) + ' berries (+ ' + berries(itp) + ' de impuesto) = se reservan ' + berries(precio + itp) + ' berries. ¿Continuar?')) return;
    params.action = 'ofl_crear'; params.precio = precio; params.mensaje = msg.slice(0, 250);
    accion(params);
  }

  var escAbiertos = {};   // escaparates desplegados (se mantienen al repintar)

  function panelEscaparate(n, l) {
    var L = E.locales, mio = l.mio, cliente = L.cliente && !mio && !n.cerrado;
    var img = function (o) { return '<div class="img">' + (o.imagen ? '<img src="' + esc(o.imagen) + '" alt="" />' : '📦') + '</div>'; };
    var h = '<div class="tnd-vitrina" style="--c:' + (COLOR_OFICIO[n.oficio] || COLOR_OFICIO['']) + ';">'
      + '<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">'
      + '<span style="font-family:moonGetHeavy,sans-serif;font-size:20px;color:#fff;">' + n.icono + ' ' + esc(n.nombre) + '</span>'
      + '<span style="font-size:11px;color:#8592a3;">Impuesto: <b style="color:' + (n.subvencionado ? '#66bb6a' : '#d5dbe3') + ';">' + n.impuesto + '%</b>' + (n.subvencionado ? ' (subvencionado)' : '') + ' · lo paga el negocio</span></div>';
    if (L.puede_fijar) {
      h += '<div style="font-size:11px;margin:6px 0;">🏛️ Subvención: impuesto <input class="cdd-input" data-neg-imp="' + n.id + '" value="' + (n.subvencionado ? n.impuesto : '') + '" placeholder="' + L.impuesto_general + '" style="width:50px;padding:2px 4px;" />% '
        + '<button class="tnd-btn" data-neg-imp-ok="' + n.id + '" style="padding:2px 8px;font-size:11px;">Fijar</button> <span style="color:#8592a3;">(vacío = el general del ' + L.impuesto_general + '%)</span></div>';
    }
    h += '<h5>🏷️ A LA VENTA</h5>';
    h += n.venta.length ? '<div class="tnd-productos">' + n.venta.map(function (o) {
      return '<div class="tnd-producto"><span class="tnd-cant">× ' + o.cantidad + '</span>' + img(o) + '<div class="nom">' + esc(o.nombre) + '</div>'
        + '<span class="tnd-precio">' + berries(o.precio) + '</span>'
        + (cliente ? '<div class="tnd-accion"><input type="number" min="1" max="' + o.cantidad + '" value="1" data-of-n="' + o.id + '" /><button class="tnd-btn" data-of-comprar="' + o.id + '" data-precio="' + o.precio + '">Comprar</button></div>' : '')
        + (mio || E.es_staff ? '<div class="tnd-accion"><button class="tnd-btn peligro" data-of-retirar="' + o.id + '" style="font-size:11px;">Retirar</button></div>' : '') + '</div>';
    }).join('') + '</div>' : '<div style="font-size:12px;color:#8592a3;">El escaparate está vacío.</div>';
    h += '<h5 class="compra" style="margin-top:14px;">💰 COMPRAMOS</h5>';
    h += n.compra.length ? '<div class="tnd-productos">' + n.compra.map(function (o) {
      var tengo = L.mis_cuentas[o.objeto_id] || 0;
      return '<div class="tnd-producto"><span class="tnd-cant">quiere ' + o.cantidad + '</span>' + img(o) + '<div class="nom">' + esc(o.nombre) + '</div>'
        + '<span class="tnd-precio compra">' + berries(o.precio) + '</span>'
        + (cliente && tengo ? '<div style="font-size:11px;color:#66bb6a;margin-top:2px;">tienes ' + tengo + '</div><div class="tnd-accion"><input type="number" min="1" max="' + Math.min(tengo, o.cantidad) + '" value="1" data-of-n="' + o.id + '" /><button class="tnd-btn" data-of-vender="' + o.id + '" data-precio="' + o.precio + '">Vender</button></div>' : '')
        + (mio || E.es_staff ? '<div class="tnd-accion"><button class="tnd-btn peligro" data-of-retirar="' + o.id + '" style="font-size:11px;">Retirar</button></div>' : '') + '</div>';
    }).join('') + '</div>' : '<div style="font-size:12px;color:#8592a3;">No busca nada ahora mismo.</div>';
    if (!L.cliente && !mio) h += '<div style="font-size:11px;color:#8592a3;margin-top:8px;">Inicia sesión con una ficha aprobada para comprar o vender.</div>';
    if (n.cerrado) h += '<div style="font-size:12px;color:#ef5350;margin-top:8px;">Negocio cerrado: no hay hueco para él en el Gremio. No se puede comerciar.</div>';
    if (mio && !n.cerrado) {
      var optInv = L.mi_inventario.map(function (o) { return '<option value="' + esc(o.objeto_id) + '">' + esc(o.nombre) + ' (tienes ' + o.cantidad + ')</option>'; }).join('');
      h += '<div class="tnd-form"><b>🏷️ Poner a la venta</b><br>'
        + (optInv ? '<select class="cdd-input" data-nv-obj="' + n.id + '" style="max-width:100%;margin-top:4px;">' + optInv + '</select> '
          + '<input class="cdd-input" type="number" min="1" value="1" data-nv-n="' + n.id + '" style="width:60px;" title="Cantidad" /> × '
          + '<input class="cdd-input" type="number" min="1" data-nv-p="' + n.id + '" placeholder="precio por unidad" style="width:130px;" /> '
          + '<button class="tnd-btn" data-nv-ok="' + n.id + '">Publicar</button>'
          + '<div style="font-size:11px;color:#8592a3;margin-top:2px;">Los objetos salen de tu inventario mientras estén a la venta; si los retiras, vuelven.</div>'
          : '<span style="color:#8592a3;">No tienes objetos que se puedan comerciar.</span>') + '</div>'
        + '<div class="tnd-form"><b style="color:#4fc3f7;">💰 Publicar un pedido de compra</b><br>'
        + '<input class="cdd-input" data-nc-q="' + n.id + '" placeholder="Busca el objeto por nombre..." style="width:200px;margin-top:4px;" /> '
        + '<select class="cdd-input" data-nc-obj="' + n.id + '" style="max-width:100%;"><option value="">—</option></select> '
        + '<input class="cdd-input" type="number" min="1" value="1" data-nc-n="' + n.id + '" style="width:60px;" title="Cantidad" /> × '
        + '<input class="cdd-input" type="number" min="1" data-nc-p="' + n.id + '" placeholder="precio por unidad" style="width:130px;" /> '
        + '<button class="tnd-btn" data-nc-ok="' + n.id + '" data-imp="' + n.impuesto + '">Publicar</button>'
        + '<div style="font-size:11px;color:#8592a3;margin-top:2px;">Se reservan de tus berries cantidad × precio + ' + n.impuesto + '% de impuesto; lo que no se use vuelve al retirar el pedido.</div></div>';
    }
    if (n.historial.length) {
      h += '<h5 style="margin-top:14px;color:#aeb7c4;font-size:13px;">📜 ÚLTIMAS OPERACIONES</h5>'
        + n.historial.map(function (v) {
          return '<div style="font-size:11px;color:#aeb7c4;padding:2px 0;">' + esc(v.fecha) + ' · ' + esc(v.cliente) + (v.tipo === 'venta' ? ' compró ' : ' vendió ') + v.cantidad + ' × ' + esc(v.nombre)
            + ' por ' + berries(v.total) + (v.impuesto ? ' (impuesto ' + berries(v.impuesto) + ')' : '') + '</div>';
        }).join('');
    }
    return h + '</div>';
  }

  function buscarObjetos(q, cb) {
    var fd = new FormData();
    fd.append('post_code', POST_CODE); fd.append('isla_id', E.isla.id); fd.append('action', 'buscar_objeto'); fd.append('q', q);
    fetch('/op/ciudad.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (res) { cb(res.objetos || []); }).catch(function () { cb([]); });
  }

  function enlazarLocales() {
    var qa = function (attr, id) { return document.querySelector('#cdd-app [' + attr + '="' + id + '"]'); };
    document.querySelectorAll('#cdd-app [data-esc-toggle]').forEach(function (b) {
      b.addEventListener('click', function () { var id = b.getAttribute('data-esc-toggle'); escAbiertos[id] = !escAbiertos[id]; pintar(); });
    });
    document.querySelectorAll('#cdd-app [data-of-comprar]').forEach(function (b) {
      b.addEventListener('click', function () {
        var id = b.getAttribute('data-of-comprar'), n = parseInt(qa('data-of-n', id).value, 10) || 0;
        if (n < 1) return;
        if (confirm('¿Comprar ' + n + ' por ' + berries(n * parseInt(b.getAttribute('data-precio'), 10)) + ' berries?')) accion({ action: 'comprar_oferta', oferta: id, cantidad: n });
      });
    });
    document.querySelectorAll('#cdd-app [data-of-vender]').forEach(function (b) {
      b.addEventListener('click', function () {
        var id = b.getAttribute('data-of-vender'), n = parseInt(qa('data-of-n', id).value, 10) || 0;
        if (n < 1) return;
        if (confirm('¿Vender ' + n + ' por ' + berries(n * parseInt(b.getAttribute('data-precio'), 10)) + ' berries?')) accion({ action: 'vender_oferta', oferta: id, cantidad: n });
      });
    });
    document.querySelectorAll('#cdd-app [data-of-retirar]').forEach(function (b) {
      b.addEventListener('click', function () { if (confirm('¿Retirar esta oferta? Lo que quede vuelve al dueño.')) accion({ action: 'oferta_retirar', oferta: b.getAttribute('data-of-retirar') }); });
    });
    document.querySelectorAll('#cdd-app [data-neg-imp-ok]').forEach(function (b) {
      b.addEventListener('click', function () { var id = b.getAttribute('data-neg-imp-ok'); accion({ action: 'negocio_impuesto', negocio: id, impuesto: qa('data-neg-imp', id).value.trim() }); });
    });
    document.querySelectorAll('#cdd-app [data-nv-ok]').forEach(function (b) {
      b.addEventListener('click', function () {
        var id = b.getAttribute('data-nv-ok');
        accion({ action: 'oferta_venta', negocio: id, objeto: qa('data-nv-obj', id).value, cantidad: qa('data-nv-n', id).value, precio: qa('data-nv-p', id).value });
      });
    });
    document.querySelectorAll('#cdd-app [data-nc-q]').forEach(function (inp) {
      var t = null, id = inp.getAttribute('data-nc-q');
      inp.addEventListener('input', function () {
        clearTimeout(t);
        t = setTimeout(function () {
          if (inp.value.trim().length < 2) return;
          buscarObjetos(inp.value.trim(), function (lista) {
            var sel = qa('data-nc-obj', id);
            sel.innerHTML = lista.length ? lista.map(function (o) { return '<option value="' + esc(o.objeto_id) + '">' + esc(o.nombre) + ' (T' + o.tier + ')</option>'; }).join('') : '<option value="">Sin resultados</option>';
          });
        }, 300);
      });
    });
    document.querySelectorAll('#cdd-app [data-nc-ok]').forEach(function (b) {
      b.addEventListener('click', function () {
        var id = b.getAttribute('data-nc-ok'), obj = qa('data-nc-obj', id).value, n = parseInt(qa('data-nc-n', id).value, 10) || 0, pr = parseInt(qa('data-nc-p', id).value, 10) || 0;
        if (!obj) { alert('Busca y elige un objeto'); return; }
        var res = Math.ceil(n * pr * (1 + parseFloat(b.getAttribute('data-imp')) / 100));
        if (confirm('Se reservarán ' + berries(res) + ' de tus berries (precio + impuesto). ¿Publicar el pedido?')) accion({ action: 'oferta_compra', negocio: id, objeto: obj, cantidad: n, precio: pr });
      });
    });
    var pr = document.getElementById('cdd-loc-precio-ok');
    if (pr) pr.addEventListener('click', function () { accion({ action: 'local_precio', precio: document.getElementById('cdd-loc-precio').value || '0' }); });
    var co = document.getElementById('cdd-loc-comprar');
    if (co) co.addEventListener('click', function () {
      var L = E.locales;
      if (confirm('¿Comprar una parcela comercial por ' + berries(L.precio) + ' + ' + berries(L.impuesto) + ' de impuesto de transmisión (' + berries(L.precio + L.impuesto) + ' en total, de tus berries)?')) {
        accion({ action: 'local_comprar', nombre: document.getElementById('cdd-loc-nombre').value.trim() });
      }
    });
    document.querySelectorAll('#cdd-app [data-neg-abrir]').forEach(function (b) {
      b.addEventListener('click', function () {
        var id = b.getAttribute('data-neg-abrir');
        var q = function (a) { return document.querySelector('#cdd-app [' + a + '="' + id + '"]'); };
        var coste = parseInt(b.getAttribute('data-coste'), 10) || 0;
        if (coste && !confirm('Abrir otro negocio cuesta lo mismo que una parcela: ' + berries(coste) + ' berries (precio + impuesto de transmisión), de tus berries al tesoro de la isla. ¿Continuar?')) return;
        accion({ action: 'negocio_abrir', local: id, tipo: q('data-neg-tipo').value, nombre: q('data-neg-nombre').value.trim(), descripcion: q('data-neg-desc').value.trim() });
      });
    });
    document.querySelectorAll('#cdd-app [data-neg-cerrar]').forEach(function (b) {
      b.addEventListener('click', function () { if (confirm('¿Cerrar este negocio? Se libera su hueco en el Gremio.')) accion({ action: 'negocio_cerrar', negocio: b.getAttribute('data-neg-cerrar') }); });
    });
    document.querySelectorAll('#cdd-app [data-loc-abandonar]').forEach(function (b) {
      b.addEventListener('click', function () { if (confirm('¿Abandonar la parcela? Se cierran todos sus negocios y no se devuelve nada.')) accion({ action: 'local_abandonar', local: b.getAttribute('data-loc-abandonar') }); });
    });
    document.querySelectorAll('#cdd-app [data-ofl-parcela]').forEach(function (b) {
      b.addEventListener('click', function () { pedirOfertaLocal({ tipo: 'parcela', local: b.getAttribute('data-ofl-parcela') }, 'la parcela entera'); });
    });
    document.querySelectorAll('#cdd-app [data-ofl-hueco]').forEach(function (b) {
      b.addEventListener('click', function () { pedirOfertaLocal({ tipo: 'hueco', local: b.getAttribute('data-local'), negocio: b.getAttribute('data-ofl-hueco') }, 'el hueco de este negocio'); });
    });
    document.querySelectorAll('#cdd-app [data-ofl-aceptar]').forEach(function (b) {
      b.addEventListener('click', function () {
        var parcela = b.getAttribute('data-tipo') === 'parcela';
        if (confirm('¿Aceptar ' + berries(parseInt(b.getAttribute('data-precio'), 10)) + ' berries? ' + (parcela
          ? 'Se cierran TODOS los negocios de la parcela (lo de sus escaparates vuelve a ti) y la parcela pasa al comprador.'
          : 'Se cierra ese negocio (lo de su escaparate vuelve a ti) y su hueco pasa al comprador.'))) accion({ action: 'ofl_aceptar', oferta: b.getAttribute('data-ofl-aceptar') });
      });
    });
    document.querySelectorAll('#cdd-app [data-ofl-rechazar]').forEach(function (b) {
      b.addEventListener('click', function () { if (confirm('¿Rechazar la oferta? Se le devuelven los berries al comprador.')) accion({ action: 'ofl_rechazar', oferta: b.getAttribute('data-ofl-rechazar') }); });
    });
    document.querySelectorAll('#cdd-app [data-ofl-retirar]').forEach(function (b) {
      b.addEventListener('click', function () { if (confirm('¿Retirar tu oferta? Recuperas lo reservado.')) accion({ action: 'ofl_retirar', oferta: b.getAttribute('data-ofl-retirar') }); });
    });
  }

  function bloqueVivienda() {
    var V = E.vivienda;
    if (!V) return '';
    var ed = E.puede_construir || E.es_staff, dis = ed ? '' : ' disabled';
    var efFel = function (arr) { return ['alta', 'media', 'baja'].map(function (c, i) { return arr[i] ? c + ' ' + signo(arr[i]) : null; }).filter(Boolean).join(', '); };
    var optV = V.opciones.map(function (o) { return '<option value="' + o.nivel + '"' + (V.nivel === o.nivel ? ' selected' : '') + '>' + esc(o.nombre) + '</option>'; }).join('');
    var o = V.opciones[V.nivel], det = [];
    if (o.capacidad !== 1) det.push('capacidad ' + signo(Math.round((o.capacidad - 1) * 100)) + '%');
    if (o.coste) det.push(berries(o.coste) + '/sem.');
    if (o.crimen) det.push('crimen ' + signo(o.crimen) + '/sem.');
    if (o.contaminacion) det.push('contaminación ' + signo(o.contaminacion) + '/sem.');
    if (o.riesgo_enf) det.push('riesgo de epidemia ' + signo(Math.round(o.riesgo_enf * 1000) / 10) + '%');
    if (efFel(o.felicidad)) det.push('felicidad ' + efFel(o.felicidad));
    var oc = Math.round(V.ocupacion * 100);
    var h = '<div class="cdd-bloque"><h4>VIVIENDA Y URBANISMO</h4>'
      + '<div style="font-size:13px;margin-bottom:8px;">🏘️ Capacidad: <b>' + berries(V.capacidad) + '</b> habitantes (×' + V.mult_capacidad + ' por vivienda y urbanismo) · ocupación <b style="color:' + (oc > 100 ? '#ef5350' : oc >= 90 ? '#ffa726' : '#66bb6a') + ';">' + oc + '%</b></div>'
      + '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;"><div>'
      + '<label style="font-size:13px;">Política de vivienda <select class="cdd-input" id="cdd-viv-nivel"' + dis + '>' + optV + '</select></label>'
      + '<div style="font-size:11px;color:#8592a3;">' + esc(o.desc) + (det.length ? ' ' + det.join(' · ') + '.' : '') + '</div></div>'
      + '<div><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">🏗️ URBANISMO</div>';
    Object.keys(V.medidas).forEach(function (k) {
      var x = V.medidas[k];
      h += '<label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;margin-bottom:8px;"><input type="checkbox" data-urb="' + k + '"' + (x.activa ? ' checked' : '') + dis + ' style="margin-top:3px;" />'
        + '<span><b>' + esc(x.nombre) + '</b>' + (x.coste ? ' <span style="font-size:11px;color:#8592a3;">(' + berries(x.coste) + '/sem.)</span>' : '') + '<br><span style="font-size:11px;color:#8592a3;">' + esc(x.desc) + '</span></span></label>';
    });
    h += '</div></div>';
    if (ed) h += '<button class="cdd-btn" id="cdd-viv-ok" style="margin-top:6px;">Guardar vivienda y urbanismo</button><div id="cdd-sim-viv" style="margin-top:8px;"></div>';
    return h + '<div style="font-size:11px;color:#8592a3;margin-top:8px;">La capacidad se multiplica con la de la Base General: es la herramienta contra la sobrepoblación.</div></div>';
  }

  function enlazarVivienda() {
    var ok = document.getElementById('cdd-viv-ok');
    if (!ok) return;
    var cambio = function () { viviendaCambiada = true; pedirSimulacion('cdd-sim-viv'); };
    document.querySelectorAll('#cdd-viv-nivel, #cdd-app [data-urb]').forEach(function (el) { el.addEventListener('change', cambio); });
    ok.addEventListener('click', function () {
      var p = viviendaFormulario(); p.action = 'vivienda';
      accion(p).then(function () { viviendaCambiada = false; });
    });
  }

  function bloqueAmbiente() {
    var A = E.ambiente;
    if (!A) return '';
    var ed = E.puede_construir || E.es_staff, dis = ed ? '' : ' disabled', P = A.prevision, X = A.efectos;
    var efFel = function (arr) { return ['alta', 'media', 'baja'].map(function (c, i) { return arr[i] ? c + ' ' + signo(arr[i]) : null; }).filter(Boolean).join(', '); };
    var medidor = function (titulo, d, malo) {
      var v = d.actual, peor = malo ? v : 100 - v, col = peor >= 50 ? '#ef5350' : peor >= 25 ? '#ffa726' : '#66bb6a';
      return '<div style="background:#141a24;border:1px solid #2c3646;border-radius:8px;padding:10px 12px;"><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;">' + titulo + '</div>'
        + '<div style="font-size:24px;font-weight:bold;color:' + col + ';">' + v + ' <span style="font-size:12px;color:#8592a3;">/ 100</span></div>'
        + '<div style="height:6px;border-radius:3px;background:#2c3646;overflow:hidden;margin:4px 0;"><i style="display:block;height:100%;width:' + v + '%;background:' + col + ';"></i></div>'
        + '<div style="font-size:12px;">El lunes: <b style="color:' + (d.delta * (malo ? 1 : -1) > 0 ? '#ef5350' : d.delta ? '#66bb6a' : '#8592a3') + ';">' + signo(d.delta) + '</b> → ' + d.nuevo + '</div>'
        + Object.keys(d.partes).map(function (k) { var p = d.partes[k]; return '<div style="display:flex;justify-content:space-between;font-size:11px;"><span>' + esc(k) + '</span><b style="color:' + (p * (malo ? 1 : -1) > 0 ? '#ef5350' : '#66bb6a') + ';">' + signo(p) + '</b></div>'; }).join('')
        + '</div>';
    };
    var h = '<div class="cdd-bloque"><h4>MEDIOAMBIENTE</h4><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:12px;">'
      + medidor('🏭 CONTAMINACIÓN', P.contaminacion, true) + medidor('🌳 SALUD DEL ECOSISTEMA', P.ecosistema, false) + '</div>'
      + '<div style="font-size:12px;margin-top:8px;">Efectos ahora: mortalidad natural ' + signo(X.mortalidad) + '% · riesgo de epidemia ' + signo(X.riesgo_enf) + '% · producción de recursos naturales ' + signo(X.produccion) + '%</div>';
    if (E.es_staff) h += '<div style="margin-top:6px;font-size:12px;">Staff: contaminación <input class="cdd-input" id="cdd-amb-co" value="' + P.contaminacion.actual + '" style="width:60px;" /> ecosistema <input class="cdd-input" id="cdd-amb-ec" value="' + P.ecosistema.actual + '" style="width:60px;" /> <button class="cdd-btn sec" id="cdd-amb-st" style="padding:3px 8px;">Fijar</button></div>';
    var optA = A.posturas.map(function (o) { return '<option value="' + o.nivel + '"' + (A.nivel === o.nivel ? ' selected' : '') + '>' + esc(o.nombre) + '</option>'; }).join('');
    var o = A.posturas[A.nivel], det = [];
    if (o.extraccion !== 1) det.push('madera y gemas ' + signo(Math.round((o.extraccion - 1) * 100)) + '%');
    if (o.contaminacion !== 1) det.push('contaminación ×' + o.contaminacion);
    if (o.presion !== 1) det.push('desgaste del ecosistema ×' + o.presion);
    if (o.coste) det.push(berries(o.coste) + '/sem.');
    if (efFel(o.felicidad)) det.push('felicidad ' + efFel(o.felicidad));
    h += '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;margin-top:10px;"><div>'
      + '<label style="font-size:13px;">Postura medioambiental <select class="cdd-input" id="cdd-amb-postura"' + dis + '>' + optA + '</select></label>'
      + '<div style="font-size:11px;color:#8592a3;">' + esc(o.desc) + (det.length ? ' ' + det.join(' · ') + '.' : '') + '</div></div><div>';
    Object.keys(A.medidas).forEach(function (k) {
      var x = A.medidas[k];
      h += '<label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;margin-bottom:8px;"><input type="checkbox" data-amb="' + k + '"' + (x.activa ? ' checked' : '') + dis + ' style="margin-top:3px;" />'
        + '<span><b>' + esc(x.nombre) + '</b>' + (x.coste ? ' <span style="font-size:11px;color:#8592a3;">(' + berries(x.coste) + '/sem.)</span>' : '') + '<br><span style="font-size:11px;color:#8592a3;">' + esc(x.desc) + '</span></span></label>';
    });
    h += '</div></div>';
    if (ed) h += '<button class="cdd-btn" id="cdd-amb-ok" style="margin-top:6px;">Guardar medioambiente</button><div id="cdd-sim-amb" style="margin-top:8px;"></div>';
    return h + '<div style="font-size:11px;color:#8592a3;margin-top:8px;">La contaminación sube la mortalidad, el riesgo de epidemia y resta felicidad (más a la clase baja). Un ecosistema dañado produce menos comida, madera, hierbas, grano, fibras y gemas (hasta −40%).</div></div>';
  }

  function enlazarAmbiente() {
    var st = document.getElementById('cdd-amb-st');
    if (st) st.addEventListener('click', function () { accion({ action: 'ambiente_staff', contaminacion: document.getElementById('cdd-amb-co').value.trim(), ecosistema: document.getElementById('cdd-amb-ec').value.trim() }); });
    var ok = document.getElementById('cdd-amb-ok');
    if (!ok) return;
    var cambio = function () { ambienteCambiado = true; pedirSimulacion('cdd-sim-amb'); };
    document.querySelectorAll('#cdd-amb-postura, #cdd-app [data-amb]').forEach(function (el) { el.addEventListener('change', cambio); });
    ok.addEventListener('click', function () {
      var p = ambienteFormulario(); p.action = 'ambiente';
      accion(p).then(function () { ambienteCambiado = false; });
    });
  }

  function bloqueEconomiaPol() {
    var X = E.eco_politica;
    if (!X) return '';
    var ed = E.puede_construir || E.es_staff, dis = ed ? '' : ' disabled';
    var efFel = function (arr) { return ['alta', 'media', 'baja'].map(function (c, i) { return arr[i] ? c + ' ' + signo(arr[i]) : null; }).filter(Boolean).join(', '); };
    var optM = X.modelos.map(function (o) { return '<option value="' + o.nivel + '"' + (X.nivel === o.nivel ? ' selected' : '') + '>' + esc(o.nombre) + '</option>'; }).join('');
    var o = X.modelos[X.nivel], det = [];
    if (o.produccion !== 1) det.push('producción ' + signo(Math.round((o.produccion - 1) * 100)) + '%');
    if (o.inflacion) det.push('inflación ' + signo(o.inflacion) + '%/sem.');
    if (o.corrupcion) det.push('corrupción ' + signo(o.corrupcion) + '/sem.');
    if (o.crimen) det.push('crimen ' + signo(o.crimen) + '/sem.');
    if (efFel(o.felicidad)) det.push('felicidad ' + efFel(o.felicidad));
    var med = function (grupo) {
      return Object.keys(X.medidas).filter(function (k) { return X.medidas[k].grupo === grupo; }).map(function (k) {
        var x = X.medidas[k];
        return '<label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;margin-bottom:8px;"><input type="checkbox" data-ecop="' + k + '"' + (x.activa ? ' checked' : '') + dis + ' style="margin-top:3px;" />'
          + '<span><b>' + esc(x.nombre) + '</b>' + (x.coste ? ' <span style="font-size:11px;color:#8592a3;">(' + berries(x.coste) + '/sem.)</span>' : '')
          + '<br><span style="font-size:11px;color:#8592a3;">' + esc(x.desc) + '</span></span></label>';
      }).join('');
    };
    var h = '<div class="cdd-bloque"><h4>ECONOMÍA Y TRABAJO</h4><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;"><div>'
      + '<label style="font-size:13px;">Modelo económico <select class="cdd-input" id="cdd-eco-modelo"' + dis + '>' + optM + '</select></label>'
      + '<div style="font-size:11px;color:#8592a3;margin:2px 0 10px;">' + esc(o.desc) + (det.length ? ' ' + det.join(' · ') + '.' : '') + '</div>'
      + '<div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">💹 MEDIDAS ECONÓMICAS</div>' + med('economia') + '</div>'
      + '<div><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">🛠️ MEDIDAS LABORALES</div>' + med('trabajo')
      + '<div style="font-size:11px;color:#8592a3;">El subsidio de desempleo cuesta ' + berries(X.subsidio_paro) + ' por parado y semana. La jubilación, las pensiones y el resto de leyes laborales están en el bloque Trabajo.</div></div></div>';
    if (ed) h += '<button class="cdd-btn" id="cdd-ecop-ok" style="margin-top:6px;">Guardar economía y trabajo</button><div id="cdd-sim-ecop" style="margin-top:8px;"></div>';
    return h + '</div>';
  }

  function enlazarEconomiaPol() {
    var ok = document.getElementById('cdd-ecop-ok');
    if (!ok) return;
    var cambio = function () { economiaCambiada = true; pedirSimulacion('cdd-sim-ecop'); };
    document.querySelectorAll('#cdd-eco-modelo, #cdd-app [data-ecop]').forEach(function (el) { el.addEventListener('change', cambio); });
    ok.addEventListener('click', function () {
      var p = economiaFormulario(); p.action = 'economia_pol';
      accion(p).then(function () { economiaCambiada = false; });
    });
  }

  function bloqueDefensa() {
    var D = E.defensa;
    if (!D) return '';
    var ed = E.puede_construir || E.es_staff, dis = ed ? '' : ' disabled', V = D.valor;
    var efFel = function (arr) { return ['alta', 'media', 'baja'].map(function (c, i) { return arr[i] ? c + ' ' + signo(arr[i]) : null; }).filter(Boolean).join(', '); };
    var col = V.inmune || V.total >= 70 ? '#66bb6a' : V.total >= 50 ? '#c0ca33' : V.total >= 35 ? '#ffa726' : '#ef5350';
    var h = '<div class="cdd-bloque"><h4>SEGURIDAD Y DEFENSA</h4><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;"><div>'
      + '<div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;">🛡️ DEFENSA ANTE EVENTOS DE CONQUISTA</div>'
      + (V.inmune ? '<div style="font-size:22px;font-weight:bold;color:#66bb6a;">Inexpugnable</div><div style="font-size:12px;">La Base General a grado 5 impide la conquista por eventos (guía).</div>'
        : '<div style="font-size:28px;font-weight:bold;color:' + col + ';">' + V.total + '% <span style="font-size:13px;color:#8592a3;">de victoria</span></div>')
      + Object.keys(V.partes).map(function (k) { var p = V.partes[k]; return '<div style="display:flex;justify-content:space-between;font-size:12px;"><span>' + esc(k) + '</span><b style="color:' + (k === 'Base' ? '#d5dbe3' : p > 0 ? '#66bb6a' : '#ef5350') + ';">' + (k === 'Base' ? p : signo(p)) + '%</b></div>'; }).join('')
      + '<div style="font-size:11px;color:#8592a3;margin-top:4px;">Para la tirada de 1D100 de la guía. A esta cifra se suma el modificador de reputación, que pone el narrador.</div>';
    var optP = D.posturas.map(function (o) { return '<option value="' + o.nivel + '"' + (D.nivel === o.nivel ? ' selected' : '') + '>' + esc(o.nombre) + '</option>'; }).join('');
    var o = D.posturas[D.nivel], det = [];
    if (o.defensa) det.push('defensa ' + signo(o.defensa) + '%');
    if (o.trabajo !== 1) det.push('mano de obra ' + signo(Math.round((o.trabajo - 1) * 100)) + '%');
    if (o.crimen) det.push('crimen ' + signo(o.crimen) + '/sem.');
    if (o.rebelion) det.push('rebelión ' + signo(o.rebelion) + '/sem.');
    if (efFel(o.felicidad)) det.push('felicidad ' + efFel(o.felicidad));
    h += '<label style="font-size:13px;display:block;margin-top:10px;">Postura defensiva <select class="cdd-input" id="cdd-def-nivel"' + dis + '>' + optP + '</select></label>'
      + '<div style="font-size:11px;color:#8592a3;">' + esc(o.desc) + ' Coste ' + berries(o.coste) + '/sem.' + (det.length ? ' · ' + det.join(' · ') : '') + '</div></div>'
      + '<div><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">⚔️ MEDIDAS</div>';
    Object.keys(D.medidas).forEach(function (k) {
      var x = D.medidas[k], d2 = [];
      if (x.defensa) d2.push('defensa +' + x.defensa + '%');
      if (x.trabajo !== 1) d2.push('mano de obra ' + signo(Math.round((x.trabajo - 1) * 100)) + '%');
      if (x.crimen) d2.push('crimen ' + signo(x.crimen) + '/sem.');
      if (x.corrupcion) d2.push('corrupción ' + signo(x.corrupcion) + '/sem.');
      if (efFel(x.felicidad)) d2.push('felicidad ' + efFel(x.felicidad));
      h += '<label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;margin-bottom:8px;"><input type="checkbox" data-def="' + k + '"' + (x.activa ? ' checked' : '') + dis + ' style="margin-top:3px;" />'
        + '<span><b>' + esc(x.nombre) + '</b>' + (x.coste ? ' <span style="font-size:11px;color:#8592a3;">(' + berries(x.coste) + '/sem.)</span>' : '')
        + '<br><span style="font-size:11px;color:#8592a3;">' + esc(x.desc) + (d2.length ? ' ' + d2.join(' · ') + '.' : '') + '</span></span></label>';
    });
    h += '</div></div>';
    if (ed) h += '<button class="cdd-btn" id="cdd-def-ok" style="margin-top:6px;">Guardar defensa</button><div id="cdd-sim-def" style="margin-top:8px;"></div>';
    return h + '</div>';
  }

  // ─── Exterior y clima: estaciones, desastres, almacenes, bandera, consejeros, contrabando, turismo y vecinas ───
  function bloqueMundo() {
    var M = E.mundo;
    if (!M) return '';
    var ed = E.puede_construir || E.es_staff, dis = ed ? '' : ' disabled';
    var sub = function (t) { return '<div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin:4px 0 6px;">' + t + '</div>'; };
    var nota = function (t) { return '<div style="font-size:11px;color:#8592a3;">' + t + '</div>'; };
    var mult = function (o) { return Object.keys(o).map(function (k) { var v = o[k]; return k + ' ' + (v >= 1 ? '+' : '−') + Math.round(Math.abs(v - 1) * 100) + '%'; }).join(', '); };
    var sel = function (id, ops, actual) { return '<select class="cdd-input" id="' + id + '"' + dis + '>' + ops.map(function (o) { return '<option value="' + o.nivel + '"' + (o.nivel === actual ? ' selected' : '') + '>' + esc(o.nombre) + (o.coste ? ' (' + berries(o.coste) + '/sem.)' : '') + '</option>'; }).join('') + '</select>'; };
    var S = M.estacion, h = '<div class="cdd-bloque"><h4>EXTERIOR Y CLIMA</h4><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:18px;">';
    // Clima
    h += '<div>' + sub('🌦️ ESTACIÓN Y DESASTRES')
      + '<div style="font-size:20px;font-weight:bold;">' + S.icono + ' ' + esc(S.nombre) + '</div>'
      + nota('Una semana real es una estación de la isla. La próxima: ' + S.siguiente_icono + ' ' + esc(S.siguiente) + '.')
      + (Object.keys(S.produccion).length ? '<div style="font-size:12px;">Producción: ' + esc(mult(S.produccion)) + '</div>' : '')
      + (Object.keys(S.consumo).length ? '<div style="font-size:12px;">Consumo: ' + esc(mult(S.consumo)) + '</div>' : '')
      + '<div style="font-size:12px;margin-top:4px;">Riesgo esta estación: ' + S.riesgos.map(function (r) { return r.icono + ' ' + esc(r.nombre) + ' ' + r.pct + '%'; }).join(' · ') + ' (por semana)</div>'
      + nota('Mitigación de daños y muertes: ' + M.mitigacion + '% (Base General, presupuesto de obras' + '; fortificaciones costeras ante huracanes y maremotos; Puesto de Guardia ante incendios).');
    if (M.desastre) {
      var D = M.desastre;
      h += '<div style="margin-top:6px;padding:6px 8px;border-left:3px solid #ef5350;background:rgba(239,83,80,.08);font-size:12px;">' + D.icono + ' <b>' + esc(D.nombre) + '</b> (' + D.semanas + ' sem.): ' + esc(D.texto)
        + (D.respuesta ? ' ' + (D.respondida ? '<span style="color:#81c784;">✅ Alivio: ' + esc(D.respuesta) + '.</span>' : '<span style="color:#ef9a9a;">Sin alivio: ' + esc(D.respuesta) + ' evita el malestar.</span>') : '') + '</div>';
    }
    // Almacenes
    var C = M.conservacion;
    h += '<div style="margin-top:12px;">' + sub('🧂 CONSERVACIÓN DE LOS ALMACENES')
      + '<label style="font-size:13px;">Almacenes ' + sel('cdd-mu-cons', C.opciones, C.nivel) + '</label>' + nota(esc(C.opciones[C.nivel].desc))
      + (C.sal ? '<div style="font-size:12px;">🧂 Gastan ' + berries(C.sal) + ' de sal por semana' + (C.sal_cob < 100 ? ' <span style="color:#ef9a9a;">(la última semana solo hubo un ' + C.sal_cob + '%: conservan peor)</span>' : '') + '.</div>' : '')
      + '<div style="font-size:12px;margin-top:4px;">Se pierde cada semana: ' + C.perdidas.map(function (p) { return p.icono + ' ' + p.pct + '%' + (p.ultima ? ' <span style="color:#8592a3;">(' + berries(p.ultima) + ' la última)</span>' : ''); }).join(' · ') + '</div></div>';
    h += '</div>';
    // Bandera
    var B = M.bandera, bo = B.opciones[B.nivel];
    h += '<div>' + sub('🏴‍☠️ BANDERA PROTECTORA')
      + '<label style="font-size:13px;">Protección <select class="cdd-input" id="cdd-mu-ban"' + dis + '>' + B.opciones.map(function (o) { return '<option value="' + o.nivel + '"' + (o.nivel === B.nivel ? ' selected' : '') + '>' + esc(o.nombre) + (o.pct ? ' (' + o.pct + '% de los ingresos)' : '') + '</option>'; }).join('') + '</select></label>'
      + nota(esc(bo.desc) + (B.nivel ? ' Inspecciones de la Marina: ' + bo.inspeccion + '%/sem. (multa de una semana de ingresos; el doble si el gobernador es de la Marina o el Gobierno). Clase alta ' + signo(bo.fel_alta) + '/sem. Romper el pacto trae 2 semanas de represalia (defensa −' + bo.represalia + '%).' : ' Saqueo: ' + B.saqueo_pct + '%/sem. (sube con la riqueza). Si llegan, la defensa (' + B.defensa + '%) decide: si falla, roban un 10-20% del tesoro y un 40% del lujo, matan y dañan edificios.'));
    if (B.represalia) h += '<div style="font-size:12px;color:#ef9a9a;margin-top:4px;">⚠️ Represalia pirata: ' + B.represalia.semanas + ' semana(s) más de ataques seguros.</div>';
    // Contrabando
    var K = M.contrabando;
    h += '<div style="margin-top:12px;">' + sub('📦 CONTRABANDO')
      + '<div style="font-size:13px;">Volumen <b>' + K.nivel + '</b>/100 · presión <b>' + K.presion + '</b>/100</div>'
      + '<div style="height:8px;background:#1c2330;border-radius:4px;overflow:hidden;margin:3px 0;"><i style="display:block;height:100%;width:' + K.nivel + '%;background:#ab47bc;"></i></div>'
      + nota('Cubre un ' + K.suministro + '% de lo que falta de básicos y lujo, pero los impuestos pierden un ' + K.evasion + '% y suben el crimen y la corrupción. Presión: '
        + (Object.keys(K.partes).length ? Object.keys(K.partes).map(function (k) { return esc(k) + ' ' + signo(K.partes[k]); }).join(', ') : 'ninguna') + '.')
      + '<label style="font-size:13px;display:block;margin-top:4px;">Postura ' + sel('cdd-mu-cb', K.posturas, K.postura) + '</label>' + nota(esc(K.posturas[K.postura].desc)) + '</div>';
    h += '</div>';
    // Turismo y vecinas
    var T = M.turismo;
    h += '<div>' + sub('🧳 TURISMO')
      + '<div style="font-size:13px;"><b>' + berries(T.visitantes) + '</b> visitantes esta semana (dejan ' + berries(T.gasto) + ' cada uno)</div>'
      + nota('Factores: ' + Object.keys(T.factores).map(function (k) { return esc(k) + ' ×' + T.factores[k]; }).join(', ') + '. Los turistas comen, beben y consumen lujo; con promoción, suben el crimen, la inflación y el riesgo de epidemia, y la clase baja sufre los precios.')
      + '<label style="font-size:13px;display:block;margin-top:4px;">Política ' + sel('cdd-mu-tur', T.opciones, T.nivel) + '</label>' + nota(esc(T.opciones[T.nivel].desc));
    var V = M.vecinas;
    h += '<div style="margin-top:12px;">' + sub('🧭 ISLAS VECINAS')
      + (V.lista.length ? V.lista.map(function (x) { var c = { prospera: '#66bb6a', normal: '#c0ca33', crisis: '#ffa726', caida: '#ef5350' }[x.estado]; return '<div style="font-size:12px;"><span style="color:' + c + ';">●</span> ' + esc(x.nombre) + ' <span style="color:#8592a3;">(' + { prospera: 'próspera', normal: 'normal', crisis: 'en crisis', caida: 'caída' }[x.estado] + (x.brotes ? ', con epidemia' : '') + ')</span></div>'; }).join('')
        + nota('Comercio con las vecinas: impuestos ' + signo(Math.round((V.impuestos - 1) * 100)) + '%.' + (V.riesgo_enf ? ' Sus epidemias suben el riesgo aquí (+' + Math.round(V.riesgo_enf * 1000) / 10 + ' puntos).' : '') + (V.refugiados ? ' Llegan refugiados de las caídas.' : ''))
        : nota('No hay otras islas gobernadas en este mar.')) + '</div>';
    h += '</div></div>';
    if (ed) h += '<button class="cdd-btn" id="cdd-mu-ok" style="margin-top:8px;">Guardar política exterior</button>';
    // Consejeros
    h += '<h4 style="margin-top:16px;">CONSEJO DEL GOBERNADOR</h4>' + nota('Cada consejero cobra cada semana según su habilidad (★). Su lealtad sube si se le paga y la isla va bien, y baja con deudas, rebelión o descontento. Por debajo de 30 empieza a fallar (robos, sobornos, ventas bajo mano); por debajo de 10 puede traicionar. Su carácter se descubre tras un mes en el puesto. Los candidatos se renuevan cada mes.')
      + '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px;margin-top:8px;">';
    var estrellas = function (n) { return '<span style="color:#ffd54f;">' + '★'.repeat(n) + '</span><span style="color:#4a5566;">' + '★'.repeat(5 - n) + '</span>'; };
    Object.keys(M.consejeros).forEach(function (k) {
      var P = M.consejeros[k], A = P.actual;
      h += '<div style="border:1px solid #2c3646;border-radius:6px;padding:8px;"><div style="font-weight:bold;">' + P.icono + ' ' + esc(P.nombre) + '</div>' + nota(esc(P.efecto));
      if (A) {
        var lc = A.lealtad >= 60 ? '#66bb6a' : A.lealtad >= 30 ? '#ffa726' : '#ef5350';
        h += '<div style="font-size:13px;margin-top:4px;"><b>' + esc(A.nombre) + '</b> ' + estrellas(A.hab) + '</div>'
          + '<div style="font-size:12px;">Lealtad <b style="color:' + lc + ';">' + A.lealtad + '</b> · ' + berries(A.sueldo) + '/sem. · ' + A.semanas + ' sem. · ' + (A.rasgo ? '<span title="' + esc(A.rasgo_desc) + '">' + esc(A.rasgo) + '</span>' : 'carácter desconocido') + '</div>'
          + (ed ? '<button class="cdd-btn sec" data-mu-desp="' + k + '" style="padding:3px 8px;font-size:11px;margin-top:4px;">Destituir</button>' : '');
      } else h += '<div style="font-size:12px;color:#8592a3;margin-top:4px;">Puesto vacío.</div>';
      if (ed && P.candidatos.length) {
        h += '<div style="font-size:11px;color:#aeb7c4;margin-top:6px;">Candidatos:</div>' + P.candidatos.map(function (x, i) {
          return '<div style="font-size:12px;display:flex;justify-content:space-between;gap:6px;align-items:center;margin-top:2px;"><span>' + esc(x.nombre) + ' ' + estrellas(x.hab) + ' <span style="color:#8592a3;">' + berries(x.sueldo) + '/sem.</span></span>'
            + '<button class="cdd-btn" data-mu-contr="' + k + '" data-mu-cand="' + i + '" style="padding:3px 8px;font-size:11px;">' + (A ? 'Sustituir' : 'Nombrar') + '</button></div>';
        }).join('');
      }
      h += '</div>';
    });
    return h + '</div></div>';
  }

  function enlazarMundo() {
    var ok = document.getElementById('cdd-mu-ok');
    if (ok) ok.addEventListener('click', function () {
      var b = document.getElementById('cdd-mu-ban').value;
      if (E.mundo && E.mundo.bandera.nivel > 0 && parseInt(b, 10) < E.mundo.bandera.nivel && !confirm('Romper el pacto con los piratas traerá 2 semanas de represalia. ¿Seguro?')) return;
      accion({ action: 'mundo', conservacion: document.getElementById('cdd-mu-cons').value, bandera: b,
        contrabando: document.getElementById('cdd-mu-cb').value, turismo: document.getElementById('cdd-mu-tur').value });
    });
    document.querySelectorAll('#cdd-app [data-mu-contr]').forEach(function (el) {
      el.addEventListener('click', function () { accion({ action: 'consejero_contratar', puesto: el.getAttribute('data-mu-contr'), candidato: el.getAttribute('data-mu-cand') }); });
    });
    document.querySelectorAll('#cdd-app [data-mu-desp]').forEach(function (el) {
      el.addEventListener('click', function () { if (confirm('¿Destituir a este consejero? El resto del consejo lo tendrá en cuenta (lealtad −5).')) accion({ action: 'consejero_despedir', puesto: el.getAttribute('data-mu-desp') }); });
    });
  }

  function enlazarDefensa() {
    var ok = document.getElementById('cdd-def-ok');
    if (!ok) return;
    var cambio = function () { defensaCambiada = true; pedirSimulacion('cdd-sim-def'); };
    document.querySelectorAll('#cdd-def-nivel, #cdd-app [data-def]').forEach(function (el) { el.addEventListener('change', cambio); });
    ok.addEventListener('click', function () {
      var p = defensaFormulario(); p.action = 'defensa';
      accion(p).then(function () { defensaCambiada = false; });
    });
  }

  function bloqueSanidad() {
    var S = E.sanidad;
    if (!S) return '';
    var ed = E.puede_construir || E.es_staff, dis = ed ? '' : ' disabled';
    var efFel = function (arr) { return ['alta', 'media', 'baja'].map(function (c, i) { return arr[i] ? c + ' ' + signo(arr[i]) : null; }).filter(Boolean).join(', '); };
    var optS = S.sistemas.map(function (o) { return '<option value="' + o.nivel + '"' + (S.nivel === o.nivel ? ' selected' : '') + '>' + esc(o.nombre) + '</option>'; }).join('');
    var o = S.sistemas[S.nivel];
    var mort = ['alta', 'media', 'baja'].map(function (c) { var v = o.mortalidad[c]; return v !== 1 ? c + ' ' + signo(Math.round((v - 1) * 100)) + '%' : null; }).filter(Boolean).join(', ');
    var h = '<div class="cdd-bloque"><h4>SANIDAD</h4><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;"><div>'
      + '<label style="font-size:13px;">Sistema sanitario <select class="cdd-input" id="cdd-san-nivel"' + dis + '>' + optS + '</select></label>'
      + '<div style="font-size:11px;color:#8592a3;margin-top:2px;">' + esc(o.desc) + ' Coste: ' + berries(o.coste) + '/sem.'
      + (mort ? ' · mortalidad ' + mort : '') + (o.contencion ? ' · contención de epidemias +' + Math.round(o.contencion * 100) + '%' : '')
      + (o.natalidad !== 1 ? ' · natalidad ' + signo(Math.round((o.natalidad - 1) * 100)) + '%' : '') + (efFel(o.felicidad) ? ' · felicidad ' + efFel(o.felicidad) : '') + '</div>'
      + '<div style="font-size:12px;margin-top:8px;">Riesgo de epidemia nueva: <b>' + (Math.round(S.riesgo_enf * 1000) / 10) + '%</b> · de plaga: <b>' + (Math.round(S.riesgo_pla * 1000) / 10) + '%</b> por semana</div>'
      + (S.cuarentena_activa ? '<div style="font-size:12px;color:#ffa726;">🚧 Cuarentena en vigor (hay una enfermedad activa).</div>' : '')
      + '</div><div><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">🧼 SALUD PÚBLICA</div>';
    Object.keys(S.medidas).forEach(function (k) {
      var x = S.medidas[k];
      h += '<label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;margin-bottom:8px;"><input type="checkbox" data-san="' + k + '"' + (x.activa ? ' checked' : '') + dis + ' style="margin-top:3px;" />'
        + '<span><b>' + esc(x.nombre) + '</b>' + (x.coste ? ' <span style="font-size:11px;color:#8592a3;">(' + berries(x.coste) + '/sem.)</span>' : '')
        + '<br><span style="font-size:11px;color:#8592a3;">' + esc(x.desc) + (efFel(x.felicidad) ? ' Felicidad: ' + efFel(x.felicidad) + '.' : '') + '</span></span></label>';
    });
    h += '</div></div>';
    if (ed) h += '<button class="cdd-btn" id="cdd-san-ok" style="margin-top:6px;">Guardar sanidad</button><div id="cdd-sim-san" style="margin-top:8px;"></div>';
    return h + '<div style="font-size:11px;color:#8592a3;margin-top:8px;">El sistema sanitario cambia la mortalidad natural de cada clase y la contención de las epidemias; se suma al Hospital, a las medicinas y al presupuesto de sanidad.</div></div>';
  }

  function enlazarSanidad() {
    var ok = document.getElementById('cdd-san-ok');
    if (!ok) return;
    var cambio = function () { sanidadCambiada = true; pedirSimulacion('cdd-sim-san'); };
    document.querySelectorAll('#cdd-san-nivel, #cdd-app [data-san]').forEach(function (el) { el.addEventListener('change', cambio); });
    ok.addEventListener('click', function () {
      var p = sanidadFormulario(); p.action = 'sanidad';
      accion(p).then(function () { sanidadCambiada = false; });
    });
  }

  function bloqueCultura() {
    var C = E.cultura;
    if (!C) return '';
    var ed = E.puede_construir || E.es_staff, dis = ed ? '' : ' disabled', P = C.prevision, X = C.efectos;
    var efFel = function (arr) { return ['alta', 'media', 'baja'].map(function (c, i) { return arr[i] ? c + ' ' + signo(arr[i]) : null; }).filter(Boolean).join(', '); };
    var col = function (v, bueno) { return v * bueno > 0 ? '#66bb6a' : v * bueno < 0 ? '#ef5350' : '#8592a3'; };
    var h = '<div class="cdd-bloque"><h4>EDUCACIÓN Y CULTURA</h4><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;">'
      + '<div><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;">🎓 FORMACIÓN DE LA POBLACIÓN</div>'
      + '<div style="font-size:26px;font-weight:bold;color:var(--acento);">' + P.actual + ' <span style="font-size:13px;color:#8592a3;">/ 100</span></div>'
      + '<div style="height:8px;border-radius:4px;background:#2c3646;overflow:hidden;position:relative;"><i style="display:block;height:100%;width:' + P.actual + '%;background:var(--acento);"></i>'
      + '<span style="position:absolute;top:-2px;bottom:-2px;left:' + P.objetivo + '%;width:2px;background:#fff;" title="Objetivo"></span></div>'
      + '<div style="font-size:12px;margin-top:4px;">El lunes: <b>' + P.nueva + '</b> (se acerca un ' + Math.round(P.ritmo * 100) + '% por semana al objetivo de ' + P.objetivo + '; el presupuesto de educación lo acelera)</div>'
      + '<div style="font-size:12px;margin-top:6px;">Productividad <b style="color:' + col(X.productividad, 1) + ';">' + signo(X.productividad) + '%</b> · accidentes <b style="color:' + col(X.accidentes, -1) + ';">' + signo(X.accidentes) + '%</b> · '
      + 'natalidad ' + signo(X.natalidad) + '% · crimen <b style="color:' + col(X.crimen, -1) + ';">' + signo(X.crimen) + '/sem.</b> · corrupción <b style="color:' + col(X.corrupcion, -1) + ';">' + signo(X.corrupcion) + '/sem.</b></div>';
    if (E.es_staff) h += '<div style="margin-top:6px;font-size:12px;">Staff: <input class="cdd-input" id="cdd-form-val" value="' + P.actual + '" style="width:60px;" /> <button class="cdd-btn sec" id="cdd-form-ok" style="padding:3px 8px;">Fijar formación</button></div>';
    var optE = C.educacion.map(function (o) { return '<option value="' + o.nivel + '"' + (C.nivel === o.nivel ? ' selected' : '') + '>' + esc(o.nombre) + '</option>'; }).join('');
    var oe = C.educacion[C.nivel];
    h += '<label style="font-size:13px;display:block;margin-top:10px;">Sistema educativo <select class="cdd-input" id="cdd-edu-nivel"' + dis + '>' + optE + '</select></label>'
      + '<div style="font-size:11px;color:#8592a3;">' + esc(oe.desc) + ' Coste: ' + berries(oe.coste) + ' por niño y semana (' + berries(oe.coste * C.ninos) + '/sem. con ' + berries(C.ninos) + ' niños).'
      + (efFel(oe.felicidad) ? ' Felicidad: ' + efFel(oe.felicidad) + '.' : '') + '</div></div>';
    h += '<div><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">🎭 CULTURA</div>';
    Object.keys(C.cultura).forEach(function (k) {
      var x = C.cultura[k];
      h += '<label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;margin-bottom:8px;"><input type="checkbox" data-cul="' + k + '"' + (x.activa ? ' checked' : '') + dis + ' style="margin-top:3px;" />'
        + '<span><b>' + esc(x.nombre) + '</b> <span style="font-size:11px;color:#8592a3;">(' + berries(x.coste) + '/sem.)</span><br><span style="font-size:11px;color:#8592a3;">' + esc(x.desc) + ' Felicidad: ' + efFel(x.felicidad) + '.</span></span></label>';
    });
    h += '</div></div>';
    if (ed) h += '<button class="cdd-btn" id="cdd-cul-ok" style="margin-top:6px;">Guardar educación y cultura</button><div id="cdd-sim-cul" style="margin-top:8px;"></div>';
    return h + '<div style="font-size:11px;color:#8592a3;margin-top:8px;">La formación cambia despacio, como una generación: un sistema educativo mejor tarda semanas en notarse. Los costes se pagan cada lunes desde el tesoro.</div></div>';
  }

  function enlazarCultura() {
    var ok = document.getElementById('cdd-cul-ok');
    var fs = document.getElementById('cdd-form-ok');
    if (fs) fs.addEventListener('click', function () { accion({ action: 'formacion_staff', formacion: document.getElementById('cdd-form-val').value.trim() }); });
    if (!ok) return;
    var cambio = function () { culturaCambiada = true; pedirSimulacion('cdd-sim-cul'); };
    document.querySelectorAll('#cdd-edu-nivel, #cdd-app [data-cul]').forEach(function (el) { el.addEventListener('change', cambio); });
    ok.addEventListener('click', function () {
      var p = culturaFormulario(); p.action = 'cultura';
      accion(p).then(function () { culturaCambiada = false; });
    });
  }

  function bloqueGobierno() {
    var G = E.gobierno;
    if (!G) return '';
    var P = G.politica, Pn = G.penal, ed = E.puede_construir || E.es_staff, dis = ed ? '' : ' disabled';
    var efFel = function (arr) { return ['alta', 'media', 'baja'].map(function (c, i) { return arr[i] ? c + ' ' + signo(arr[i]) : null; }).filter(Boolean).join(', '); };
    var h = '<div class="cdd-bloque"><h4>INTERIOR, EXTERIOR Y JUSTICIA</h4><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;">';
    // Interior
    h += '<div><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">🏛️ POLÍTICA INTERIOR</div>';
    Object.keys(G.interior).forEach(function (k) {
      var x = G.interior[k];
      h += '<label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;margin-bottom:6px;"><input type="checkbox" data-int="' + k + '"' + (x.activa ? ' checked' : '') + dis + ' style="margin-top:3px;" />'
        + '<span><b>' + esc(x.nombre) + '</b><br><span style="font-size:11px;color:#8592a3;">' + esc(x.desc) + ' Felicidad/sem.: ' + efFel(x.felicidad) + '.</span></span></label>';
    });
    // Exterior
    h += '</div><div><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">⚓ POLÍTICA EXTERIOR</div>';
    G.comercio.forEach(function (o) {
      var d = [];
      if (o.importacion !== 1) d.push('importar ×' + o.importacion);
      if (o.venta !== 1) d.push('vender excedentes ×' + o.venta);
      if (o.produccion !== 1) d.push('producción propia ×' + o.produccion);
      if (o.inflacion) d.push('inflación ' + signo(o.inflacion) + '%/sem.');
      if (o.felicidad_alta) d.push('felicidad alta ' + signo(o.felicidad_alta));
      h += '<label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;margin-bottom:6px;"><input type="radio" name="cdd-comercio" value="' + o.nivel + '"' + (P.comercio === o.nivel ? ' checked' : '') + dis + ' style="margin-top:3px;" />'
        + '<span><b>' + esc(o.nombre) + '</b>' + (d.length ? '<br><span style="font-size:11px;color:#8592a3;">' + d.join(' · ') + '</span>' : '') + '</span></label>';
    });
    // Comercio exterior: arancel, socio y exportaciones
    var CX = G.comercio_ext, socio = G.socios[CX.socio];
    var optS = G.socios.map(function (s, i) { return '<option value="' + i + '"' + (CX.socio === i ? ' selected' : '') + '>' + esc(s.nombre) + '</option>'; }).join('');
    var dSoc = function (s) {
      var d = [];
      Object.keys(s.precios).forEach(function (t) { d.push(({ basico: 'básicos', lujo: 'lujo', materia: 'materias' })[t] + ' ×' + s.precios[t]); });
      if (s.apertura) d.push('apertura +' + Math.round(s.apertura * 100) + '%');
      if (s.inflacion) d.push('inflación ' + signo(s.inflacion) + '%/sem.');
      if (s.crimen) d.push('crimen ' + signo(s.crimen) + '/sem.');
      if (s.corrupcion) d.push('corrupción ' + signo(s.corrupcion) + '/sem.');
      if (s.felicidad_baja) d.push('felicidad baja ' + signo(s.felicidad_baja));
      if (s.ideologia) d.push('acerca la afiliación a ' + (E.afiliaciones[s.ideologia] ? E.afiliaciones[s.ideologia].nombre : s.ideologia));
      return d.join(' · ');
    };
    var expBox = '';
    if (E.recursos) Object.keys(E.recursos.recursos).forEach(function (k) {
      var r = E.recursos.recursos[k];
      expBox += '<label style="display:inline-flex;gap:3px;align-items:center;font-size:12px;margin:0 8px 4px 0;"><input type="checkbox" data-exp="' + k + '"' + (CX.exporta.indexOf(k) >= 0 ? ' checked' : '') + dis + ' />' + r.icono + ' ' + esc(r.nombre) + '</label>';
    });
    h += '<div style="margin-top:10px;border-top:1px solid #2c3646;padding-top:8px;font-size:12px;letter-spacing:2px;color:#aeb7c4;">🌐 COMERCIO EXTERIOR</div>'
      + '<div style="font-size:12px;color:#8592a3;">Apertura a los mercaderes extranjeros: <b>' + Math.round(CX.apertura * 100) + '%</b> del déficit de básicos y lujo lo cubren ellos (lo paga la población).</div>'
      + '<label style="font-size:13px;display:block;margin-top:6px;">Arancel: <b id="cdd-gob-ar-v">' + Math.round(CX.arancel * 100) + '%</b></label>'
      + '<input type="range" id="cdd-gob-ar" min="0" max="' + G.arancel_max + '" step="1" value="' + Math.round(CX.arancel * 100) + '" style="width:100%;accent-color:var(--acento);"' + dis + ' />'
      + '<div style="font-size:11px;color:#8592a3;">Ingresos por lo que importan los mercaderes, pero entra menos mercancía, sube la inflación y todo es más caro (felicidad).</div>'
      + '<label style="font-size:13px;display:block;margin-top:6px;">Socio preferente <select class="cdd-input" id="cdd-gob-socio"' + dis + '>' + optS + '</select></label>'
      + '<div style="font-size:11px;color:#8592a3;" id="cdd-gob-socio-d">' + dSoc(socio) + '</div>'
      + '<div style="font-size:13px;margin-top:6px;">Contratos de exportación <span style="font-size:11px;color:#8592a3;">(se vende lo que pase de medio almacén al 70% del precio)</span></div>'
      + '<div style="margin-top:3px;">' + (expBox || '<span style="font-size:11px;color:#8592a3;">Sin recursos.</span>') + '</div>';
    var optI = G.inmigracion.map(function (o) { return '<option value="' + o.nivel + '"' + (P.inmigracion === o.nivel ? ' selected' : '') + '>' + esc(o.nombre) + '</option>'; }).join('');
    var optE = G.emigracion.map(function (o) { return '<option value="' + o.nivel + '"' + (P.emigracion === o.nivel ? ' selected' : '') + '>' + esc(o.nombre) + '</option>'; }).join('');
    var oi = G.inmigracion[P.inmigracion], oe = G.emigracion[P.emigracion], MP = G.migracion_prevista, CM = G.costes_migracion;
    h += '<div style="margin-top:10px;border-top:1px solid #2c3646;padding-top:8px;font-size:12px;letter-spacing:2px;color:#aeb7c4;">🧳 MIGRACIÓN</div>'
      + '<label style="font-size:13px;display:block;margin-top:4px;">Inmigración <select class="cdd-input" id="cdd-gob-inm"' + dis + '>' + optI + '</select></label>'
      + '<div style="font-size:11px;color:#8592a3;">' + esc(oi.desc) + '</div>'
      + '<label style="font-size:13px;display:block;margin-top:6px;">Emigración <select class="cdd-input" id="cdd-gob-emi"' + dis + '>' + optE + '</select></label>'
      + '<div style="font-size:11px;color:#8592a3;">' + esc(oe.desc) + (oe.felicidad ? ' Felicidad ' + signo(oe.felicidad) + ', rebelión ' + signo(oe.rebelion) + '/sem.' : '') + (oe.crimen ? ', crimen ' + signo(oe.crimen) + '/sem.' : '') + '</div>'
      + '<label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;margin-top:6px;"><input type="checkbox" id="cdd-gob-rep"' + (P.migracion.repatriacion ? ' checked' : '') + dis + ' style="margin-top:3px;" />'
      + '<span><b>Programa de repatriación</b><br><span style="font-size:11px;color:#8592a3;">Expulsa cada semana un 20% más de no censados (' + berries(CM.repatriacion) + ' por expulsado); felicidad −0,3.</span></span></label>'
      + '<label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;margin-top:4px;"><input type="checkbox" id="cdd-gob-inc"' + (P.migracion.incentivos ? ' checked' : '') + dis + ' style="margin-top:3px;" />'
      + '<span><b>Incentivos de asentamiento</b><br><span style="font-size:11px;color:#8592a3;">Llega el doble de inmigrantes y con 10 puntos menos de felicidad exigida (' + berries(CM.incentivo) + ' por colono).</span></span></label>'
      + '<div style="font-size:12px;margin-top:6px;">Previsión del lunes: <b style="color:#66bb6a;">+' + berries(MP.inmigrantes) + '</b> inmigrantes · <b style="color:#ef5350;">−' + berries(MP.emigrantes) + '</b> emigrantes</div></div>';
    // Justicia
    var optC = G.codigos.map(function (o) { return '<option value="' + o.nivel + '"' + (P.codigo === o.nivel ? ' selected' : '') + '>' + esc(o.nombre) + '</option>'; }).join('');
    var optN = G.condiciones.map(function (o) { return '<option value="' + o.nivel + '"' + (P.condiciones === o.nivel ? ' selected' : '') + '>' + esc(o.nombre) + '</option>'; }).join('');
    var cod = G.codigos[P.codigo], cnd = G.condiciones[P.condiciones];
    h += '<div><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">⚖️ JUSTICIA</div>'
      + '<label style="font-size:13px;">Código penal <select class="cdd-input" id="cdd-gob-codigo"' + dis + '>' + optC + '</select></label>'
      + '<div style="font-size:11px;color:#8592a3;margin:2px 0 6px;">Detenciones ×' + cod.detenciones + ' · condenas de ' + cod.condena + ' semanas · crimen ' + signo(cod.disuasion) + '/sem.'
      + (cod.felicidad ? ' · felicidad ' + signo(cod.felicidad) : '') + (cod.ejecuciones ? ' · ejecuta al ' + Math.round(cod.ejecuciones * 100) + '% de los detenidos' : '') + '</div>'
      + '<label style="font-size:13px;">Condiciones penitenciarias <select class="cdd-input" id="cdd-gob-cond"' + dis + '>' + optN + '</select></label>'
      + '<div style="font-size:11px;color:#8592a3;margin-top:2px;">' + berries(cnd.coste) + ' por preso y semana · comida ×' + cnd.comida + ' · felicidad general ' + signo(cnd.felicidad)
      + ' · muertes ' + (Math.round(cnd.mortalidad * 1000) / 10) + '%/sem. · reincidencia ' + signo(cnd.reincidencia) + '</div></div></div>';
    // Prisiones
    var oc = Pn.capacidad > 0 ? Math.round(Pn.presos / Pn.capacidad * 100) : 0;
    h += '<div style="margin-top:12px;background:#141a24;border:1px solid #2c3646;border-radius:8px;padding:10px 12px;font-size:13px;">'
      + '<div>⛓️ Presos: <b>' + berries(Math.round(Pn.presos)) + '</b> de ' + berries(Pn.capacidad) + ' plazas (<b style="color:' + (Pn.saturacion > 0 ? '#ef5350' : oc >= 80 ? '#ffa726' : '#66bb6a') + ';">' + oc + '%</b>)'
      + ' · coste ' + berries(Pn.coste) + '/sem. · eficacia policial ' + Math.round(Pn.policia * 100) + '%</div>'
      + '<div style="font-size:12px;color:#aeb7c4;">El lunes: +' + Pn.detenciones + ' detenidos' + (Pn.ejecuciones ? ', ' + Pn.ejecuciones + ' ejecutados' : '') + ', −' + Pn.liberados + ' cumplen condena, −' + Pn.muertes + ' mueren'
      + (Pn.fugas ? ', <b style="color:#ef5350;">' + Pn.fugas + ' se fugan</b>' : '') + ' → ' + Math.round(Pn.nuevo) + ' presos.</div>'
      + (Pn.saturacion > 0 ? '<div style="font-size:12px;color:#ef5350;">Prisiones saturadas: motines (felicidad), más muertes y fugas. Construye o mejora la Penitenciaría.</div>' : '')
      + (Object.keys(Pn.crimen).length ? '<div style="font-size:11px;color:#8592a3;">Sobre el crimen: ' + Object.keys(Pn.crimen).map(function (k) { return esc(k) + ' ' + signo(Pn.crimen[k]); }).join(' · ') + '</div>' : '')
      + (E.es_staff ? '<div style="margin-top:6px;font-size:12px;">Staff: presos <input class="cdd-input" id="cdd-presos-val" value="' + Math.round(Pn.presos) + '" style="width:80px;" /> <button class="cdd-btn sec" id="cdd-presos-ok" style="padding:3px 8px;">Fijar</button></div>' : '')
      + '</div>';
    if (ed) h += '<button class="cdd-btn" id="cdd-gob-ok" style="margin-top:8px;">Guardar política</button><div id="cdd-sim-gob" style="margin-top:8px;"></div>';
    return h + '<div style="font-size:11px;color:#8592a3;margin-top:8px;">Los detenidos salen del censo (adultos de 15-44, sobre todo de clase baja) mientras cumplen condena: no trabajan (salvo trabajos forzados) pero comen y ocupan espacio. '
      + 'Sin Penitenciaría solo hay calabozos para el ' + (G.calabozos * 100) + '% de la población. La policía depende de los presupuestos de justicia y seguridad.</div></div>';
  }

  function enlazarGobierno() {
    var ok = document.getElementById('cdd-gob-ok');
    if (!ok) return;
    var cambio = function () { gobiernoCambiado = true; pedirSimulacion('cdd-sim-gob'); };
    var ar = document.getElementById('cdd-gob-ar');
    if (ar) ar.addEventListener('input', function () { document.getElementById('cdd-gob-ar-v').textContent = ar.value + '%'; });
    document.querySelectorAll('#cdd-app [data-exp], #cdd-gob-ar, #cdd-gob-socio, #cdd-app [data-int], #cdd-app input[name="cdd-comercio"], #cdd-gob-inm, #cdd-gob-emi, #cdd-gob-rep, #cdd-gob-inc, #cdd-gob-codigo, #cdd-gob-cond').forEach(function (el) { el.addEventListener('change', cambio); });
    ok.addEventListener('click', function () {
      var p = gobiernoFormulario(); p.action = 'gobierno';
      accion(p).then(function () { gobiernoCambiado = false; });
    });
    var pr = document.getElementById('cdd-presos-ok');
    if (pr) pr.addEventListener('click', function () { accion({ action: 'presos_staff', presos: document.getElementById('cdd-presos-val').value.trim() }); });
  }

  function bloqueRebelion() {
    var R = E.rebelion;
    if (!R) return '';
    var nivel = R.actual > R.umbral_sublevacion ? ['SUBLEVACIÓN', '#e53935'] : R.actual >= R.umbral_disturbios ? ['DISTURBIOS', '#ffa726'] : R.actual >= 10 ? ['TENSIÓN', '#c0ca33'] : ['CALMA', '#66bb6a'];
    var h = '<div class="cdd-bloque"><h4>REBELIÓN</h4>'
      + '<div style="display:flex;flex-wrap:wrap;gap:20px;align-items:center;">'
      + '<div><div style="font-size:30px;font-weight:bold;color:' + nivel[1] + ';">' + R.actual + '%</div><div style="font-size:12px;letter-spacing:2px;color:' + nivel[1] + ';">' + nivel[0] + '</div></div>'
      + '<div style="flex:1;min-width:240px;"><div class="cdd-rebmeter">'
      + '<span class="marca" style="left:' + R.umbral_disturbios + '%;" title="Disturbios"></span><span class="marca" style="left:' + R.umbral_sublevacion + '%;" title="Sublevación"></span>'
      + '<span class="prev" style="left:' + R.prevista + '%;" title="Previsión del lunes"></span><span class="aguja" style="left:' + R.actual + '%;"></span></div>'
      + '<div style="display:flex;justify-content:space-between;font-size:11px;color:#8592a3;margin-top:6px;"><span>0%</span><span>' + R.umbral_disturbios + '% disturbios</span><span>' + R.umbral_sublevacion + '% sublevación</span><span>100%</span></div></div></div>'
      + '<div style="margin-top:12px;font-size:13px;">Previsión para el lunes: <b style="color:' + (R.delta > 0 ? '#ef5350' : R.delta < 0 ? '#66bb6a' : '#8592a3') + ';">' + signo(R.delta) + '</b> → <b>' + R.prevista + '%</b></div>';
    if (R.lineas.length) {
      h += R.lineas.map(function (l) {
        return '<div style="display:flex;justify-content:space-between;gap:10px;font-size:12px;padding:2px 0;"><span>' + esc(l.motivo) + '</span><b style="color:' + (l.puntos > 0 ? '#ef5350' : '#66bb6a') + ';">' + signo(l.puntos) + '</b></div>';
      }).join('');
    } else {
      h += '<div style="font-size:12px;color:#8592a3;">Nada mueve la rebelión esta semana (felicidad entre 50 y 55 y sin presupuesto de seguridad).</div>';
    }
    if (R.disturbios.edificios) {
      h += '<div style="margin-top:8px;font-size:13px;color:#ffa726;">🔥 Con esa rebelión habrá disturbios: ' + R.disturbios.edificios + ' edificio(s) al azar perderán un ' + R.disturbios.dano + '% de durabilidad.</div>';
    }
    if (R.prevista > R.umbral_sublevacion) {
      h += '<div style="margin-top:8px;font-size:13px;color:#ef5350;font-weight:bold;">⚔️ ¡Si nada cambia, el lunes la isla se sublevará! Caerá el gobernador, tomará el control la ideología mayoritaria y se destruirán todos los edificios.</div>';
    }
    if (E.es_staff) {
      h += '<div style="margin-top:10px;display:flex;gap:6px;align-items:center;font-size:12px;">Staff: <input class="cdd-input" id="cdd-reb-val" value="' + R.actual + '" style="width:70px;" />%'
        + '<button class="cdd-btn sec" id="cdd-reb-ok" style="padding:5px 10px;">Fijar rebelión</button></div>';
    }
    return h + '<div style="font-size:11px;color:#8592a3;margin-top:8px;">Sube con el descontento (felicidad por debajo de 50), más si la población no es afín al gobernador; baja con la felicidad alta y con el presupuesto de seguridad. '
      + 'Además, cada edificio pierde un ' + (E.finanzas ? E.finanzas.desgaste : 1) + '% de durabilidad por semana; obras públicas lo repara.</div></div>';
  }

  function bloqueRecursos() {
    var R = E.recursos;
    if (!R) {
      return E.poblacion.total ? '<div class="cdd-bloque"><h4>RECURSOS</h4><div style="font-size:13px;color:#8592a3;">Los recursos (producción, consumo, almacén y su efecto en la felicidad) solo funcionan en islas con gobernador.</div></div>' : '';
    }
    var TR = E.terreno, terr = '';
    if (TR) terr = TR.definido
      ? '<div style="font-size:12px;margin:-4px 0 8px;padding:6px 10px;border-left:3px solid var(--acento);background:rgba(255,255,255,.03);">' + TR.bioma_icono + ' <b>Isla ' + esc(TR.bioma_nombre.toLowerCase()) + '</b>'
        + (TR.rasgos.length ? ' · ' + TR.rasgos.map(function (r) { var x = TR.rasgos_cat[r]; return '<span title="' + esc(x.desc) + '">' + x.icono + ' ' + esc(x.nombre) + '</span>'; }).join(' · ') : '')
        + '<div style="color:#8592a3;">' + esc(TR.bioma_desc) + (TR.factores.length ? ' Producción: ' + TR.factores.map(function (f) { return f.icono + ' ×' + f.factor + (f.techo !== null ? ' (techo ' + f.techo + '%)' : ''); }).join(', ') + '.' : '') + '</div></div>'
      : '<div style="font-size:12px;color:#8592a3;margin:-4px 0 8px;">🗺️ Terreno sin definir: la isla no tiene ventajas ni penurias por su tierra.</div>';
    var h = '<div class="cdd-bloque"><h4>RECURSOS</h4>' + terr
      + '<div style="display:flex;gap:18px;flex-wrap:wrap;font-size:13px;margin:-4px 0 10px;">';
    [['basico', 'Básicos'], ['lujo', 'Lujo']].forEach(function (t) {
      var v = R.tipos[t[0]];
      if (v !== null && v !== undefined) h += '<span>' + t[1] + ': cobertura prevista <b style="color:' + colorCobertura(v) + ';">' + v + '%</b></span>';
    });
    h += '</div><div style="overflow-x:auto;"><table class="cdd-tabla" style="font-size:13px;"><tr><th>RECURSO</th><th>CONSUMO/SEM.</th><th>PRODUCCIÓN/SEM.</th><th>ALMACÉN</th><th>COBERTURA</th>'
      + (E.puede_construir ? '<th>IMPORTAR</th>' : '') + '</tr>';
    var tipo = '';
    Object.keys(R.recursos).forEach(function (k) {
      var r = R.recursos[k];
      if (r.tipo !== tipo) {
        tipo = r.tipo;
        h += '<tr><td colspan="' + (E.puede_construir ? 6 : 5) + '" style="color:var(--acento);font-size:11px;letter-spacing:2px;padding-top:12px;">'
          + ({ basico: 'BÁSICOS', lujo: 'LUJO', materia: 'MATERIAS PRIMAS <span style="color:#8592a3;letter-spacing:0;">· las consumen los edificios para fabricar</span>' })[tipo] + '</td></tr>';
      }
      var llen = r.max ? Math.min(100, r.almacen / r.max * 100) : 0;
      h += '<tr><td>' + r.icono + ' <b>' + esc(r.nombre) + '</b></td>'
        + '<td>' + berries(r.consumo) + '</td>'
        + '<td>' + berries(r.produccion) + ' <span style="color:#8592a3;font-size:11px;">(' + (r.fabricado ? 'propia ' + berries(r.produccion_propia) + ' + fabricado ' + berries(r.fabricado) : 'propia, ' + r.prod_pct + '%') + ')</span></td>'
        + '<td style="min-width:120px;">' + berries(r.almacen) + ' / ' + berries(r.max)
        + '<div style="height:5px;background:#2c3646;border-radius:3px;margin-top:3px;"><i style="display:block;height:100%;width:' + llen.toFixed(0) + '%;background:var(--acento);border-radius:3px;"></i></div>'
        + (r.perdido ? '<div style="font-size:11px;color:#ffa726;">Sobran ' + berries(r.perdido) + ' (se venden a saldo)</div>' : '')
        + (r.exportado ? '<div style="font-size:11px;color:#66bb6a;">Se exportan ' + berries(r.exportado) + '</div>' : '')
        + (r.importado_privado ? '<div style="font-size:11px;color:#4fc3f7;">Los mercaderes traen ' + berries(r.importado_privado) + '</div>' : '')
        + (r.contrabando ? '<div style="font-size:11px;color:#ce93d8;">Los contrabandistas traen ' + berries(r.contrabando) + '</div>' : '')
        + (r.recorte_techo ? '<div style="font-size:11px;color:#ef9a9a;">Techo del terreno (' + r.techo + '% del consumo): se pierden ' + berries(r.recorte_techo) + '</div>' : '') + '</td>'
        + '<td><b style="color:' + colorCobertura(r.cobertura) + ';">' + (r.consumo ? r.cobertura + '%' : '—') + '</b></td>';
      if (E.puede_construir) {
        var hueco = Math.max(0, r.max - r.almacen);
        h += '<td>' + (hueco ? '<input class="cdd-input" type="number" min="1" max="' + hueco + '" data-imp-uds="' + k + '" placeholder="uds." style="width:70px;" /> '
          + '<button class="cdd-btn sec" data-importar="' + k + '" style="padding:5px 8px;">Comprar</button>'
          + '<div style="font-size:11px;color:#8592a3;">' + berries(r.precio) + ' / ud. · caben ' + berries(hueco) + '</div>' : '<span style="font-size:12px;color:#8592a3;">Almacén lleno</span>') + '</td>';
      }
      h += '</tr>';
    });
    h += '</table></div>' + tablaFabricas();
    return h + '<div style="font-size:11px;color:#8592a3;margin-top:6px;">Cada lunes el almacén y la producción cubren el consumo de la semana; lo que sobra se guarda hasta ' + 4 + ' semanas de consumo. '
      + 'La cobertura de básicos afecta sobre todo a la clase baja y la de lujo sobre todo a la alta.</div></div>';
  }

  function lineaFabrica(f) {
    var R = E.recursos.recursos, sale = R[f.sale], mat = f.materia ? R[f.materia] : null;
    // Capacidad = lo que haría con todos los puestos cubiertos y materia prima de sobra; el % es sobre eso
    var capacidad = f.quiere_pleno && f.quiere_pleno > f.quiere ? f.quiere_pleno : f.quiere;
    var pct = capacidad > 0 ? Math.round(f.fabrica / capacidad * 100) : 100;
    var causas = [];
    if (capacidad > f.quiere) causas.push('−' + berries(capacidad - f.quiere) + ' por falta de trabajadores');
    if (f.quiere > f.fabrica) causas.push('−' + berries(f.quiere - f.fabrica) + ' por falta de ' + (mat ? mat.icono + ' ' + esc(mat.nombre) : 'materia prima'));
    return '<b>' + sale.icono + ' ' + esc(sale.nombre) + '</b>: ' + berries(f.fabrica) + ' de ' + berries(capacidad) + '/sem.'
      + ' · <b style="color:' + colorCobertura(pct) + ';">' + pct + '%</b>'
      + (causas.length ? ' <span style="color:#ffa726;">(' + causas.join(', ') + ')</span>' : '')
      + (mat ? ' · usa ' + berries(f.usa) + ' ' + mat.icono + ' ' + esc(mat.nombre) + ' (' + f.ratio + ' por unidad)' : ' · no necesita materia prima');
  }

  function tablaFabricas() {
    var F = E.recursos.fabricas;
    if (!F.length) return '<div style="font-size:12px;color:#8592a3;margin-top:10px;">Ningún edificio fabrica recursos todavía (Hospital, Posadas, Gremio de Mercaderes y Base General lo hacen).</div>';
    return '<div style="margin-top:12px;font-size:12px;letter-spacing:2px;color:#aeb7c4;">FABRICACIÓN DE LOS EDIFICIOS</div>'
      + F.map(function (f) { return '<div style="font-size:13px;padding:4px 0;border-bottom:1px solid #262f3d;">' + esc(f.nombre) + ' → ' + lineaFabrica(f) + '</div>'; }).join('')
      + '<div style="font-size:11px;color:#8592a3;margin-top:4px;">Si no hay materia prima suficiente, el edificio fabrica en proporción a la que haya.</div>';
  }

  function bloqueTesoro() {
    var F = E.finanzas;
    if (!F) return '';
    var trib = E.felicidad ? '<div class="cdd-bloque"><h4>TRIBUTO A LA POBLACIÓN</h4>' + selectorTributo() + '</div>' : '';
    var lista = function (arr, signo, color) {
      if (!arr.length) return '<div style="font-size:12px;color:#8592a3;">Nada.</div>';
      return arr.map(function (x) {
        return '<div style="display:flex;justify-content:space-between;gap:10px;font-size:13px;padding:2px 0;"><span>' + esc(x.concepto) + '</span><b style="color:' + color + ';white-space:nowrap;">' + signo + berries(x.berries) + '</b></div>';
      }).join('');
    };
    var h = '<div class="cdd-bloque"><h4>TESORO DE LA ISLA</h4>'
      + '<div style="display:flex;flex-wrap:wrap;gap:24px;align-items:flex-start;">'
      + '<div><div style="font-size:30px;font-weight:bold;color:' + (F.tesoro < 0 ? '#ef5350' : '#ffd54f') + ';">' + berries(F.tesoro) + ' <span style="font-size:14px;">berries</span></div>'
      + '<div style="font-size:13px;">Previsión para el lunes: <b style="color:' + (F.neto >= 0 ? '#66bb6a' : '#ef5350') + ';">' + (F.neto >= 0 ? '+' : '') + berries(F.neto) + '</b></div>'
      + (F.tesoro < 0 ? '<div style="font-size:12px;color:#ef9a9a;margin-top:4px;">En números rojos: la felicidad baja 1 punto por semana en todas las clases.</div>' : '');
    var TF = F.tributo_faccion;
    if (TF && TF.pct > 0) {
      h += '<div style="margin-top:8px;font-size:13px;">🏛️ Tributo a ' + esc(TF.nombre) + ': <b>' + Math.round(TF.pct * 100) + '%</b> de los ingresos cada semana'
        + (TF.suspendido ? ' · <b style="color:#ffa726;">SUSPENDIDO</b>' : '') + '</div>';
      if (TF.suspendible) {
        if (TF.puede_suspender && (E.puede_construir || E.es_staff)) {
          h += '<label style="display:flex;gap:6px;align-items:center;font-size:12px;margin-top:4px;"><input type="checkbox" id="cdd-trib-susp"' + (TF.pedido ? ' checked' : '') + ' /> '
            + 'Política especial: suspender el tributo mientras la felicidad siga por debajo del ' + TF.umbral + '%</label>';
        } else {
          h += '<div style="font-size:11px;color:#8592a3;">Se puede suspender como política especial si la felicidad baja del ' + TF.umbral + '% (ahora ' + TF.felicidad + '%).</div>';
        }
      }
    }
    if (E.puede_construir) {
      h += '<div style="margin-top:10px;font-size:13px;">Pagar obras e importaciones con: '
        + '<select class="cdd-input" id="cdd-fuente"><option value="ficha"' + (fuentePago === 'ficha' ? ' selected' : '') + '>Mis berries</option>'
        + '<option value="tesoro"' + (fuentePago === 'tesoro' ? ' selected' : '') + '>El tesoro de la isla</option></select></div>'
        + '<div style="margin-top:8px;font-size:13px;">Ingresar en el tesoro: <input class="cdd-input" type="number" min="1" id="cdd-dep" style="width:130px;" placeholder="berries" /> '
        + '<button class="cdd-btn sec" id="cdd-dep-ok" style="padding:5px 10px;">Ingresar</button>'
        + (E.aporte ? ' <span style="color:#aeb7c4;font-size:12px;" title="Cuanto más y más seguido se ingresa, más se pierde por el camino (intermediarios, sobornos), y mientras dura el dinero fácil suben la inflación y la corrupción. Lo ingresado se va olvidando un 25% cada semana.">Ahora llegaría el ' + E.aporte.eficiencia + '% de lo primero que ingreses, y menos cuanto más pongas.</span>' : '') + '</div>'
        + '<div style="font-size:11px;color:#8592a3;margin-top:3px;">El tesoro no se puede retirar: solo paga la isla. El tributo personal lo decide el narrador.</div>';
    }
    h += '</div><div style="flex:1;min-width:260px;display:grid;grid-template-columns:1fr 1fr;gap:16px;">'
      + '<div><div style="font-size:12px;letter-spacing:2px;color:#66bb6a;margin-bottom:4px;">INGRESOS · +' + berries(F.total_ingresos) + '</div>' + lista(F.ingresos, '+', '#66bb6a')
      + (F.bono_gremio ? '<div style="font-size:11px;color:#8592a3;">Impuestos con +' + F.bono_gremio + '% del Gremio de Mercaderes.</div>' : '')
      + (F.tributo ? '' : '<div style="font-size:11px;color:#8592a3;">Sin tributo no se recaudan impuestos.</div>') + '</div>'
      + '<div><div style="font-size:12px;letter-spacing:2px;color:#ef5350;margin-bottom:4px;">GASTOS · −' + berries(F.total_gastos) + '</div>' + lista(F.gastos, '−', '#ef5350') + '</div>'
      + '</div></div>';
    if (F.historial.length) {
      h += '<div style="margin-top:12px;overflow-x:auto;"><table class="cdd-tabla" style="font-size:12px;"><tr><th>SEMANA</th><th>INGRESOS</th><th>GASTOS</th><th>SALDO</th></tr>'
        + F.historial.slice().reverse().map(function (r) {
          return '<tr><td>' + esc(r.fecha) + '</td><td style="color:#66bb6a;">+' + berries(r.ingresos) + '</td><td style="color:#ef5350;">−' + berries(r.gastos) + '</td><td><b>' + berries(r.saldo) + '</b></td></tr>';
        }).join('') + '</table></div>';
    }
    h += bloquePresupuesto();
    return trib + h + '<div style="font-size:11px;color:#8592a3;margin-top:6px;">Cada lunes: impuestos según población y tributo, venta de los excedentes que no caben en el almacén (a mitad de precio) y mantenimiento de los edificios (0,1% de lo invertido por semana' + (F.mant_tamano && F.mant_tamano < 1 ? ', ×' + String(F.mant_tamano).replace('.', ',') + ' por ser una isla pequeña' : '') + ').</div></div>';
  }

  // ─── Presupuesto ──────────────────────────────────────────────────────────
  var presBorrador = null;   // reparto que se está editando (sin guardar)
  var trabajoCambiado = false;   // leyes laborales tocadas sin guardar
  var gobiernoCambiado = false;  // política interior/exterior/justicia tocada sin guardar
  var culturaCambiada = false;   // educación y cultura tocadas sin guardar
  var sanidadCambiada = false;   // sanidad tocada sin guardar
  var defensaCambiada = false;   // defensa tocada sin guardar
  var economiaCambiada = false;  // economía y trabajo tocados sin guardar
  var ambienteCambiado = false;  // medioambiente tocado sin guardar
  var viviendaCambiada = false;  // vivienda y urbanismo tocados sin guardar

  function curvaPres(gasto, hab) { return gasto > 0 && hab > 0 ? 1 - Math.exp(-(gasto / hab) / E.finanzas.ref) : 0; }

  function efectoPartida(k, pct) {
    var F = E.finanzas, pt = F.partidas[k], gasto = Math.floor(F.total_ingresos * pct / 100), f = curvaPres(gasto, F.habitantes);
    var partes = [];
    ['alta', 'media', 'baja'].forEach(function (cl, i) { if (pt.max[i] > 0 && f > 0) partes.push(NOMBRE_CLASE[cl].toLowerCase() + ' ' + signo(Math.round(pt.max[i] * f * 100) / 100)); });
    var txt = partes.length ? 'Felicidad/sem.: ' + partes.join(', ') : 'Sin efecto';
    if (k === 'obras' && f > 0) txt += ' · mantenimiento −' + Math.round(F.obras_max * f * 100) + '% · repara +' + (Math.round(F.obras_repara * f * 10) / 10) + '% durabilidad/sem.';
    if (k === 'justicia' && f > 0) txt += ' · crimen ' + signo(-Math.round(10 * f * 100) / 100) + '/sem. · corrupción ' + signo(-Math.round(6 * f * 100) / 100) + '/sem.';
    if (k === 'laboral' && f > 0) txt += ' · accidentes laborales −' + Math.round(70 * f) + '%';
    if (k === 'seguridad' && f > 0) txt += ' · rebelión ' + signo(-Math.round(F.reb_seguridad * f * 100) / 100) + '/sem. · disturbios −' + Math.round(50 * f) + '% daño';
    return { gasto: gasto, texto: txt };
  }

  function bloquePresupuesto() {
    var F = E.finanzas, editable = E.puede_construir || E.es_staff;
    var rep = presBorrador || F.reparto, suma = 0;
    Object.keys(rep).forEach(function (k) { suma += rep[k]; });
    var h = '<div style="margin-top:16px;border-top:1px solid #2c3646;padding-top:12px;">'
      + '<div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:2px;">PRESUPUESTO</div>'
      + '<div style="font-size:12px;color:#8592a3;margin-bottom:10px;">Reparto de los ingresos de cada semana (' + berries(F.total_ingresos) + ' previstos). Lo que no se asigna se queda en el tesoro como ahorro.</div>';
    Object.keys(F.partidas).forEach(function (k) {
      var pt = F.partidas[k], ef = efectoPartida(k, rep[k]);
      h += '<div style="display:grid;grid-template-columns:190px 1fr 150px;gap:10px;align-items:center;margin-bottom:8px;" title="' + esc(pt.desc) + '">'
        + '<div style="font-size:13px;">' + pt.icono + ' <b>' + esc(pt.nombre) + '</b></div>'
        + '<div><input type="range" min="0" max="100" step="1" value="' + rep[k] + '" data-pres="' + k + '" style="width:100%;accent-color:var(--acento);"' + (editable ? '' : ' disabled') + ' />'
        + '<div style="font-size:11px;color:#8592a3;" data-pres-ef="' + k + '">' + ef.texto + '</div></div>'
        + '<div style="text-align:right;font-size:13px;"><b data-pres-pct="' + k + '">' + rep[k] + '%</b><div style="font-size:11px;color:#8592a3;" data-pres-gasto="' + k + '">' + berries(ef.gasto) + ' /sem.</div></div></div>';
    });
    h += '<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;font-size:13px;margin-top:4px;">'
      + '<span>💰 Ahorro: <b id="cdd-pres-ahorro">' + (100 - suma) + '%</b> <span style="color:#8592a3;" id="cdd-pres-ahorro-b">(' + berries(Math.floor(F.total_ingresos * (100 - suma) / 100)) + ' /sem.)</span></span>';
    if (editable) {
      h += '<span><button class="cdd-btn sec" id="cdd-pres-reset" style="padding:5px 10px;"' + (presBorrador ? '' : ' disabled') + '>Deshacer</button>'
        + '<button class="cdd-btn" id="cdd-pres-ok"' + (presBorrador ? '' : ' disabled') + '>Guardar presupuesto</button></span>';
    }
    h += '</div>';
    if (!F.total_ingresos) h += '<div style="font-size:12px;color:#ffa726;margin-top:6px;">Sin ingresos esta semana no hay nada que repartir: sube el tributo para recaudar impuestos.</div>';
    h += '<div id="cdd-sim" style="margin-top:10px;"></div>';
    return h + '<div style="font-size:11px;color:#8592a3;margin-top:6px;">El efecto depende del gasto por habitante, con rendimientos decrecientes: repartir suele rendir más que volcarlo todo en una partida.</div></div>';
  }

  // Vista previa en el servidor de todo lo que cambia con el reparto propuesto (sin guardar)
  var simTimer = null, simSeq = 0, simCaja = 'cdd-sim';
  /** Parámetros de las leyes laborales tal como están en el formulario (sin guardar). */
  function trabajoFormulario() {
    var jub = document.getElementById('cdd-jub');
    if (!jub) return null;
    var p = { edad: jub.value, pension: document.getElementById('cdd-pension').value || '0' };
    document.querySelectorAll('#cdd-app [data-pol]').forEach(function (c) { p['pol_' + c.getAttribute('data-pol')] = c.checked ? '1' : '0'; });
    return p;
  }
  function viviendaFormulario() {
    var s = document.getElementById('cdd-viv-nivel');
    if (!s) return null;
    var p = { vivienda: s.value };
    document.querySelectorAll('#cdd-app [data-urb]').forEach(function (c) { p['urb_' + c.getAttribute('data-urb')] = c.checked ? '1' : '0'; });
    return p;
  }

  function ambienteFormulario() {
    var s = document.getElementById('cdd-amb-postura');
    if (!s) return null;
    var p = { postura: s.value };
    document.querySelectorAll('#cdd-app [data-amb]').forEach(function (c) { p['amb_' + c.getAttribute('data-amb')] = c.checked ? '1' : '0'; });
    return p;
  }

  function economiaFormulario() {
    var s = document.getElementById('cdd-eco-modelo');
    if (!s) return null;
    var p = { modelo: s.value };
    document.querySelectorAll('#cdd-app [data-ecop]').forEach(function (c) { p['eco_' + c.getAttribute('data-ecop')] = c.checked ? '1' : '0'; });
    return p;
  }

  function defensaFormulario() {
    var s = document.getElementById('cdd-def-nivel');
    if (!s) return null;
    var p = { defensa: s.value };
    document.querySelectorAll('#cdd-app [data-def]').forEach(function (c) { p['def_' + c.getAttribute('data-def')] = c.checked ? '1' : '0'; });
    return p;
  }

  function sanidadFormulario() {
    var s = document.getElementById('cdd-san-nivel');
    if (!s) return null;
    var p = { sanidad: s.value };
    document.querySelectorAll('#cdd-app [data-san]').forEach(function (c) { p['san_' + c.getAttribute('data-san')] = c.checked ? '1' : '0'; });
    return p;
  }

  function culturaFormulario() {
    var ed = document.getElementById('cdd-edu-nivel');
    if (!ed) return null;
    var p = { educacion: ed.value };
    document.querySelectorAll('#cdd-app [data-cul]').forEach(function (c) { p['cul_' + c.getAttribute('data-cul')] = c.checked ? '1' : '0'; });
    return p;
  }

  /** Política interior/exterior y justicia tal como están en el formulario (sin guardar). */
  function gobiernoFormulario() {
    var cod = document.getElementById('cdd-gob-codigo');
    if (!cod) return null;
    var p = { codigo: cod.value, condiciones: document.getElementById('cdd-gob-cond').value,
      comercio: (document.querySelector('#cdd-app input[name="cdd-comercio"]:checked') || { value: '1' }).value,
      arancel: document.getElementById('cdd-gob-ar').value, socio: document.getElementById('cdd-gob-socio').value,
      exporta: Array.prototype.map.call(document.querySelectorAll('#cdd-app [data-exp]:checked'), function (c) { return c.getAttribute('data-exp'); }).join(','),
      inmigracion: document.getElementById('cdd-gob-inm').value, emigracion: document.getElementById('cdd-gob-emi').value,
      repatriacion: document.getElementById('cdd-gob-rep').checked ? '1' : '0', incentivos: document.getElementById('cdd-gob-inc').checked ? '1' : '0' };
    document.querySelectorAll('#cdd-app [data-int]').forEach(function (c) { p['int_' + c.getAttribute('data-int')] = c.checked ? '1' : '0'; });
    return p;
  }

  function pedirSimulacion(destino) {
    clearTimeout(simTimer);
    simCaja = destino || 'cdd-sim';
    var caja = document.getElementById(simCaja);
    if (!caja) return;
    caja.innerHTML = '<div style="font-size:12px;color:#8592a3;">Calculando la previsión…</div>';
    simTimer = setTimeout(function () {
      var seq = ++simSeq, fd = new FormData();
      fd.append('post_code', POST_CODE); fd.append('isla_id', E.isla.id); fd.append('action', 'simular');
      // Se simulan a la vez el presupuesto y las leyes laborales que estén sin guardar
      if (presBorrador) { fd.append('con_presupuesto', '1'); Object.keys(presBorrador).forEach(function (k) { fd.append('p_' + k, presBorrador[k]); }); }
      var tf = trabajoFormulario();
      if (tf && trabajoCambiado) { fd.append('con_trabajo', '1'); Object.keys(tf).forEach(function (k) { fd.append(k, tf[k]); }); }
      var vf = viviendaFormulario();
      if (vf && viviendaCambiada) { fd.append('con_vivienda', '1'); Object.keys(vf).forEach(function (k) { fd.append(k, vf[k]); }); }
      var af = ambienteFormulario();
      if (af && ambienteCambiado) { fd.append('con_ambiente', '1'); Object.keys(af).forEach(function (k) { fd.append(k, af[k]); }); }
      var ef = economiaFormulario();
      if (ef && economiaCambiada) { fd.append('con_economia', '1'); Object.keys(ef).forEach(function (k) { fd.append(k, ef[k]); }); }
      var dff = defensaFormulario();
      if (dff && defensaCambiada) { fd.append('con_defensa', '1'); Object.keys(dff).forEach(function (k) { fd.append(k, dff[k]); }); }
      var sf = sanidadFormulario();
      if (sf && sanidadCambiada) { fd.append('con_sanidad', '1'); Object.keys(sf).forEach(function (k) { fd.append(k, sf[k]); }); }
      var cf = culturaFormulario();
      if (cf && culturaCambiada) { fd.append('con_cultura', '1'); Object.keys(cf).forEach(function (k) { fd.append(k, cf[k]); }); }
      var gf = gobiernoFormulario();
      if (gf && gobiernoCambiado) { fd.append('con_gobierno', '1'); Object.keys(gf).forEach(function (k) { fd.append(k, gf[k]); }); }
      fetch('/op/ciudad.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (res) {
        if (seq !== simSeq) return;
        var c = document.getElementById(simCaja);
        if (!c) return;
        if (res.error) { c.innerHTML = '<div style="font-size:12px;color:#ef9a9a;">' + esc(res.error) + '</div>'; return; }
        c.innerHTML = tablaSimulacion(res.antes, res.despues);
      }).catch(function () {});
    }, 350);
  }

  function tablaSimulacion(a, d) {
    var filas = Object.keys(d).map(function (k) {
      var x = a[k] ? a[k][0] : 0, y = d[k][0], dir = d[k][3], uni = d[k][2];
      var dif = Math.round((y - x) * 100) / 100, mejor = dif * dir > 0, peor = dif * dir < 0;
      var fmt = function (v) { return (Math.abs(v) >= 1000 ? berries(Math.round(v)) : (Math.round(v * 100) / 100)) + uni; };
      return '<tr style="' + (dif ? '' : 'opacity:.55;') + '"><td style="padding:2px 8px 2px 0;">' + esc(d[k][1]) + '</td><td style="text-align:right;color:#aeb7c4;">' + fmt(x) + '</td><td style="padding:0 6px;color:#8592a3;">→</td>'
        + '<td style="text-align:right;font-weight:bold;color:' + (mejor ? '#66bb6a' : peor ? '#ef5350' : '#d5dbe3') + ';">' + fmt(y) + '</td></tr>';
    }).join('');
    return '<div style="background:#141a24;border:1px solid #2c3646;border-radius:8px;padding:10px 12px;"><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">VISTA PREVIA DEL CAMBIO (sin guardar)</div>'
      + '<table style="width:100%;border-collapse:collapse;font-size:12px;">' + filas + '</table>'
      + '<div style="font-size:11px;color:#8592a3;margin-top:4px;">Verde: mejora · rojo: empeora. Es la previsión del lunes con el reparto de los deslizables.</div></div>';
  }

  function enlazarPresupuesto() {
    var sliders = document.querySelectorAll('#cdd-app [data-pres]');
    if (!sliders.length) return;
    var F = E.finanzas;
    sliders.forEach(function (sl) {
      sl.addEventListener('input', function () {
        if (!presBorrador) presBorrador = JSON.parse(JSON.stringify(F.reparto));
        var k = sl.getAttribute('data-pres'), otros = 0;
        Object.keys(presBorrador).forEach(function (o) { if (o !== k) otros += presBorrador[o]; });
        var v = Math.min(parseInt(sl.value, 10), 100 - otros);
        sl.value = v;
        presBorrador[k] = v;
        var ef = efectoPartida(k, v), suma = otros + v;
        document.querySelector('#cdd-app [data-pres-pct="' + k + '"]').textContent = v + '%';
        document.querySelector('#cdd-app [data-pres-gasto="' + k + '"]').textContent = berries(ef.gasto) + ' /sem.';
        document.querySelector('#cdd-app [data-pres-ef="' + k + '"]').textContent = ef.texto;
        document.getElementById('cdd-pres-ahorro').textContent = (100 - suma) + '%';
        document.getElementById('cdd-pres-ahorro-b').textContent = '(' + berries(Math.floor(F.total_ingresos * (100 - suma) / 100)) + ' /sem.)';
        var ok = document.getElementById('cdd-pres-ok'), rs = document.getElementById('cdd-pres-reset');
        if (ok) ok.disabled = false;
        if (rs) rs.disabled = false;
        pedirSimulacion();
      });
    });
    var ok = document.getElementById('cdd-pres-ok');
    if (ok) ok.addEventListener('click', function () {
      var p = { action: 'presupuesto' };
      Object.keys(presBorrador).forEach(function (k) { p['p_' + k] = presBorrador[k]; });
      post(p).then(function () { presBorrador = null; pintar(); }).catch(function (e) { alert(e.message); });
    });
    var rs = document.getElementById('cdd-pres-reset');
    if (rs) rs.addEventListener('click', function () { presBorrador = null; pintar(); });
    if (presBorrador) pedirSimulacion('cdd-sim');
  }

  function formTesoro() {
    if (!E.finanzas) return '';
    return '<div style="margin-top:14px;border-top:1px solid #2c3646;padding-top:10px;"><div style="font-size:12px;letter-spacing:2px;color:var(--acento);font-weight:bold;">TESORO</div>'
      + '<div style="display:flex;flex-wrap:wrap;gap:6px;align-items:flex-end;">'
      + '<div><label>Nuevo saldo (berries)</label><input class="cdd-input" id="cdd-tes-val" value="' + E.finanzas.tesoro + '" style="width:150px;" /></div>'
      + '<div><label>Motivo</label><input class="cdd-input" id="cdd-tes-mot" placeholder="Tributo de la aventura, saqueo..." style="width:240px;" /></div>'
      + '<button class="cdd-btn" id="cdd-tes-ok">Fijar saldo</button></div></div>';
  }

  function formRecursos() {
    var R = E.recursos;
    if (!R) return '';
    var h = '<div style="margin-top:14px;border-top:1px solid #2c3646;padding-top:10px;"><div style="font-size:12px;letter-spacing:2px;color:var(--acento);font-weight:bold;">RECURSOS</div>'
      + '<div style="font-size:12px;color:#8592a3;margin:2px 0 6px;">Producción propia de la isla (sin contar edificios): básicos y lujo en % del consumo de la población de referencia: empieza en la inicial, no crece con la isla y, si la población cae por debajo, baja con ella para siempre; materias primas en % de su base por esos mismos habitantes (100% = normal). Almacén en unidades.</div>'
      + '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:6px;">';
    Object.keys(R.recursos).forEach(function (k) {
      var r = R.recursos[k];
      h += '<div style="display:flex;align-items:center;gap:6px;font-size:12px;"><span style="width:96px;">' + r.icono + ' ' + esc(r.nombre) + '</span>'
        + '<input class="cdd-input" data-rec-prod="' + k + '" value="' + r.prod_pct + '" style="width:58px;" title="Producción %" />%'
        + '<input class="cdd-input" data-rec-stock="' + k + '" value="' + r.almacen + '" style="width:72px;" title="Almacén" /> uds.</div>';
    });
    return h + '</div><button class="cdd-btn" id="cdd-rec-ok" style="margin-top:8px;">Guardar recursos</button></div>';
  }

  function bloquePoblacion() {
    var P = E.poblacion;
    if (!P.total) {
      return '<div class="cdd-bloque"><h4>POBLACIÓN</h4><div style="font-size:13px;color:#8592a3;">Sin datos: la isla no tiene tamaño, así que no hay población estándar.</div></div>';
    }
    var h = '<div class="cdd-bloque"><h4>POBLACIÓN · ' + berries(P.total) + ' HABITANTES</h4>'
      + '<div style="font-size:12px;color:#8592a3;margin:-6px 0 12px;">' + (P.forzado ? 'Cifra fijada por el staff (la estándar para su tamaño sería ' + berries(P.estandar) + ').' : 'Población estándar para una isla de tamaño ' + E.isla.tamano + '/5.') + '</div>'
      + '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:12px;">';
    P.clases.forEach(function (c) {
      h += '<div style="background:#141a24;border:1px solid #2c3646;border-radius:8px;padding:10px 12px;">'
        + '<div style="display:flex;justify-content:space-between;align-items:baseline;"><b style="color:#fff;">' + esc(c.nombre) + '</b><span style="color:var(--acento);font-weight:bold;">' + c.pct + '%</span></div>'
        + '<div style="font-size:20px;color:#fff;margin:2px 0 6px;">' + berries(c.n) + ' <span style="font-size:12px;color:#8592a3;">habitantes</span></div>'
        + '<div style="display:flex;gap:6px;flex-wrap:wrap;font-size:11px;margin-bottom:6px;">'
        + '<span class="cdd-chip" title="Bono de felicidad de la clase sobre la base del ' + E.felicidad.base + '%">😊 Bono ' + (c.felicidad >= 0 ? '+' : '') + c.felicidad + '%</span>'
        + '<span class="cdd-chip" title="Tolerancia al cambio de afiliación">🔄 Tolerancia ' + c.tolerancia + '%</span></div>'
        + medidorFelicidad(E.felicidad.clases[c.clave])
        + (c.afiliacion ? barraAfiliacion(c.afiliacion, 6) : '')
        + '</div>';
    });
    h += '</div>' + bloqueFelicidad() + '<div style="margin-top:14px;"><div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">AFILIACIÓN</div>';
    if (P.afiliacion) {
      h += barraAfiliacion(P.afiliacion, 14) + '<div style="display:flex;flex-wrap:wrap;gap:14px;margin-top:6px;font-size:13px;">';
      Object.keys(E.afiliaciones).forEach(function (k) {
        h += '<span><i style="display:inline-block;width:10px;height:10px;border-radius:50%;background:' + E.afiliaciones[k].color + ';margin-right:5px;"></i>'
          + esc(E.afiliaciones[k].nombre) + ' <b>' + P.afiliacion[k] + '%</b> <span style="color:#8592a3;">(' + berries(Math.round(P.total * P.afiliacion[k] / 100)) + ')</span></span>';
      });
      h += '</div>';
    } else {
      h += '<div style="font-size:13px;color:#8592a3;">Sin definir. La establece el staff según la isla.</div>';
    }
    h += previsionAfiliacion();
    return h + '</div></div>';
  }

  function previsionAfiliacion() {
    var P = E.af_prevision;
    if (!P) return '';
    var A = E.afiliaciones, nombreAf = function (k) { return A[k] ? A[k].nombre : k; };
    var h = '<div style="margin-top:12px;background:#141a24;border:1px solid #2c3646;border-radius:8px;padding:10px 12px;">'
      + '<div style="font-size:12px;letter-spacing:2px;color:#aeb7c4;margin-bottom:6px;">AFILIACIÓN · PREVISIÓN PARA EL LUNES</div>';
    Object.keys(P).forEach(function (k) {
      var x = P[k], cab = '';
      Object.keys(A).forEach(function (a) {
        var d = x.cambio[a];
        cab += '<span style="margin-right:12px;"><i style="display:inline-block;width:8px;height:8px;border-radius:50%;background:' + A[a].color + ';margin-right:4px;"></i>'
          + (Math.round(x.nueva[a] * 10) / 10) + '% <b style="color:' + (d > 0.05 ? '#66bb6a' : d < -0.05 ? '#ef5350' : '#8592a3') + ';">' + (Math.abs(d) >= 0.05 ? signo(Math.round(d * 10) / 10) : '=') + '</b></span>';
      });
      var mot = x.presiones.map(function (p) { return esc(p.motivo) + ' → ' + esc(nombreAf(p.hacia)) + ' ' + signo(p.puntos); });
      if (Object.keys(x.arraigo).length) mot.push('Arraigo hacia la afiliación de partida');
      h += '<div style="padding:5px 0;border-bottom:1px solid #262f3d;font-size:13px;"><b>Clase ' + NOMBRE_CLASE[k].toLowerCase() + '</b> <span style="font-size:11px;color:#8592a3;">(se mueve ×' + x.multiplicador + ')</span><div>' + cab + '</div>'
        + (mot.length ? '<div style="font-size:11px;color:#8592a3;">' + mot.join(' · ') + '</div>' : '<div style="font-size:11px;color:#8592a3;">Sin presiones esta semana.</div>') + '</div>';
    });
    return h + '<div style="font-size:11px;color:#8592a3;margin-top:6px;">Cada clase se mueve según su tolerancia al cambio: la baja es la más volátil y la alta la más estable. '
      + 'Con felicidad por encima de 50 se acerca a la ideología del gobernador y por debajo se aleja; la rebelión la radicaliza; y sin presiones vuelve poco a poco a su afiliación de partida.</div></div>';
  }

  function formPoblacion() {
    var P = E.poblacion, h = '<div style="margin-top:14px;border-top:1px solid #2c3646;padding-top:10px;"><div style="font-size:12px;letter-spacing:2px;color:var(--acento);font-weight:bold;">POBLACIÓN</div>'
      + '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;">'
      + '<div><label>Habitantes (vacío = estándar: ' + berries(P.estandar) + ')</label><input class="cdd-input" id="cdd-p-total" type="number" min="0" value="' + (P.forzado || '') + '" style="width:150px;" /></div>'
      + '<div><label>Clases en % (deben sumar 100)</label>';
    P.clases.forEach(function (c) {
      h += '<div style="display:flex;align-items:center;gap:6px;margin-bottom:3px;"><input class="cdd-input" id="cdd-p-' + c.clave + '" value="' + (Math.round(c.pct * 10) / 10) + '" style="width:64px;" /> <span style="font-size:12px;">' + esc(c.nombre) + '</span></div>';
    });
    if (P.dinamica) {
      h += '<label style="display:flex;gap:6px;align-items:center;font-size:12px;margin-top:6px;"><input type="checkbox" id="cdd-p-reset" /> Reiniciar la pirámide con estos habitantes y clases</label>'
        + '<div style="font-size:11px;color:#8592a3;">La población ya es dinámica: sin marcar esto, habitantes y clases no cambian (los habitantes solo fijan la base de la capacidad).</div>';
    }
    h += '</div><div><label>Afiliación en % (suman 100, o todas vacías)</label>';
    Object.keys(E.afiliaciones).forEach(function (k) {
      h += '<div style="display:flex;align-items:center;gap:6px;margin-bottom:3px;"><input class="cdd-input" id="cdd-p-af-' + k + '" value="' + (P.afiliacion ? P.afiliacion[k] : '') + '" style="width:64px;" /> <span style="font-size:12px;">' + esc(E.afiliaciones[k].nombre) + '</span></div>';
    });
    return h + '</div></div><button class="cdd-btn" id="cdd-p-ok" style="margin-top:8px;">Guardar población</button>'
      + '<div style="font-size:11px;color:#8592a3;">La afiliación se aplica igual a las tres clases.</div></div>';
  }

  function bloqueLog() {
    if (!E.log.length) return '';
    return '<div class="cdd-bloque"><h4>REGISTRO DE OBRAS</h4><ul class="cdd-log">'
      + E.log.map(function (l) { return '<li><span>' + l.fecha + '</span>' + esc(l.texto) + '</li>'; }).join('') + '</ul></div>';
  }

  function pintar() {
    chips();
    var p = seleccion !== null ? parcela(seleccion) : null;
    if (!p) seleccion = null;
    if (vista === 'registro' && !E.es_staff || vista === 'staff' && !E.es_staff) vista = 'ciudad';
    if (['ciudad', 'info', 'ministerios', 'tiendas', 'staff', 'registro'].indexOf(vista) < 0) vista = 'ciudad';
    if (!MINISTERIOS.some(function (m) { return m[0] === ministerio; })) ministerio = 'hacienda';
    try { localStorage.setItem('cdd_vista', vista); localStorage.setItem('cdd_min', ministerio); history.replaceState(null, '', '#' + vista + (vista === 'ministerios' ? '/' + ministerio : '')); } catch (e) {}
    if (vista === 'registro') {
      document.getElementById('cdd-app').innerHTML = pestanas() + vistaRegistro();
      enlazarPestanas();
      return;
    }
    if (vista !== 'ciudad') {
      document.getElementById('cdd-app').innerHTML = pestanas() + contenidoPestana();
      enlazar();
      if (vista === 'ministerios') { try { iniciarGloboNarra(); narrarLeyes(document.getElementById('cdd-app')); } catch (e) {} }   // los globos nunca deben romper la página
      return;
    }
    var fondo = E.isla.mapa ? '<img class="cdd-fondo" src="' + esc(E.isla.mapa) + '" alt="" draggable="false" />' : islaSvg();
    document.getElementById('cdd-app').innerHTML = pestanas()
      + '<div class="cdd-grid"><div>'
      + '<div class="cdd-mapa' + (editando ? ' editando' : '') + '" id="cdd-mapa">' + fondo + E.parcelas.map(htmlParcela).join('') + '</div>'
      + '<div class="cdd-leyenda"><span>＋ parcela libre</span><span>🚧 en obras</span><span>● grados de mejora</span>'
      + (E.isla.parcelas ? '' : '<span style="color:#f5c542;">Sin tamaño: 0 parcelas</span>') + '</div>'
      + '</div><div class="cdd-panel" id="cdd-panel">' + (p ? panelParcela(p) : panelResumen()) + '</div></div>';
    enlazar();
  }

  // ─── Eventos ────────────────────────────────────────────────────────────
  function enlazarPestanas() {
    document.querySelectorAll('#cdd-app [data-vista]').forEach(function (b) {
      b.addEventListener('click', function () { vista = b.getAttribute('data-vista'); editando = false; seleccion = null; pintar(); window.scrollTo({ top: document.getElementById('cdd-app').offsetTop - 80, behavior: 'smooth' }); });
    });
    document.querySelectorAll('#cdd-app [data-ministerio]').forEach(function (b) {
      b.addEventListener('click', function () { ministerio = b.getAttribute('data-ministerio'); pintar(); });
    });
    document.querySelectorAll('#cdd-app [data-filtro]').forEach(function (b) {
      b.addEventListener('click', function () { filtroReg = b.getAttribute('data-filtro'); pintar(); });
    });
  }

  function enlazar() {
    enlazarPestanas();
    var mapa = document.getElementById('cdd-mapa');
    if (mapa) mapa.querySelectorAll('.cdd-parcela').forEach(function (el) {
      var slot = parseInt(el.getAttribute('data-slot'), 10);
      if (editando) { arrastrable(el, slot, mapa); return; }
      el.addEventListener('click', function (ev) {
        ev.stopPropagation();
        seleccion = seleccion === slot ? null : slot;
        pintar();
        var pn = document.getElementById('cdd-panel');
        if (seleccion !== null && pn && pn.scrollIntoView) pn.scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
    });
    if (mapa) mapa.addEventListener('click', function () { if (!editando && seleccion !== null) { seleccion = null; pintar(); } });

    var panel = document.getElementById('cdd-panel') || document.createElement('div');   // sin mapa (otras pestañas) no hay panel
    panel.querySelectorAll('[data-construir]').forEach(function (el) {
      if (el.classList.contains('no')) return;
      el.addEventListener('click', function () {
        var b = E.catalogo[el.getAttribute('data-construir')], g = b.grados[0];
        if (!confirm('¿Construir ' + b.nombre + ' (Grado 1) en la parcela ' + (seleccion + 1) + '?\n\nCoste: ' + berries(g.coste) + ' berries (con ' + textoFuente() + ')\nDuración: ' + g.dias + ' días')) return;
        accion({ action: 'construir', slot: seleccion, tipo: el.getAttribute('data-construir'), fuente: pagoTesoro() });
      });
    });
    panel.querySelectorAll('[data-mejorar]').forEach(function (el) {
      el.addEventListener('click', function () {
        var e = parcela(seleccion).edificio, b = E.catalogo[e.tipo], g = b.grados[e.grado];
        if (!confirm('¿Mejorar ' + b.nombre + ' a Grado ' + (e.grado + 1) + '?\n\n' + g.efecto + '\n\nCoste: ' + berries(g.coste) + ' berries (con ' + textoFuente() + ')\nDuración: ' + g.dias + ' días')) return;
        accion({ action: 'mejorar', slot: seleccion, fuente: pagoTesoro() });
      });
    });
    panel.querySelectorAll('[data-staff]').forEach(function (el) {
      el.addEventListener('click', function () {
        var a = el.getAttribute('data-staff');
        var txt = { terminar: '¿Terminar la obra ahora?', cancelar: '¿Cancelar la obra y devolver lo pagado al que la pagó?', demoler: '¿Demoler el edificio? No se devuelve nada.' }[a];
        if (confirm(txt)) accion({ action: a, slot: seleccion });
      });
    });

    panel.querySelectorAll('[data-reparar]').forEach(function (el) {
      el.addEventListener('click', function () {
        var e = parcela(seleccion).edificio, b = E.catalogo[e.tipo];
        if (confirm('¿Reparar ' + b.nombre + ' (' + e.durabilidad + '% → 100%) por ' + berries(e.reparacion) + ' berries (con ' + textoFuente() + ')?')) accion({ action: 'reparar', slot: seleccion, fuente: pagoTesoro() });
      });
    });
    panel.querySelectorAll('[data-staff-dur]').forEach(function (el) {
      el.addEventListener('click', function () { accion({ action: 'durabilidad_staff', slot: seleccion, durabilidad: document.getElementById('cdd-st-dur').value.trim() }); });
    });
    panel.querySelectorAll('[data-staff-colocar]').forEach(function (el) {
      el.addEventListener('click', function () {
        var tipo = document.getElementById('cdd-st-tipo').value, g = document.getElementById('cdd-st-grado').value;
        if (confirm('¿Colocar ' + E.catalogo[tipo].nombre + ' (Grado ' + g + ') en la parcela ' + (seleccion + 1) + '? No cuesta nada ni pasa por obra.')) {
          accion({ action: 'staff_colocar', slot: seleccion, tipo: tipo, grado: g });
        }
      });
    });
    panel.querySelectorAll('[data-staff-grado]').forEach(function (el) {
      el.addEventListener('click', function () {
        var g = document.getElementById('cdd-st-grado').value;
        if (confirm('¿Fijar el edificio en Grado ' + g + '? No se cobra ni se devuelve nada.')) accion({ action: 'staff_grado', slot: seleccion, grado: g });
      });
    });

    document.querySelectorAll('#cdd-app [data-importar]').forEach(function (b) {
      b.addEventListener('click', function () {
        var k = b.getAttribute('data-importar'), r = E.recursos.recursos[k];
        var uds = parseInt(document.querySelector('#cdd-app [data-imp-uds="' + k + '"]').value, 10);
        if (!uds || uds < 1) { alert('Indica cuántas unidades'); return; }
        if (confirm('¿Importar ' + uds + ' de ' + r.nombre + ' por ' + berries(uds * r.precio) + ' berries (con ' + textoFuente() + ')?')) accion({ action: 'importar', recurso: k, unidades: uds, fuente: pagoTesoro() });
      });
    });

    enlazarPresupuesto();
    enlazarTrabajo();
    enlazarGobierno();
    enlazarCultura();
    enlazarSanidad();
    enlazarDefensa();
    enlazarMundo();
    var terOk = document.getElementById('cdd-ter-ok');
    if (terOk) terOk.addEventListener('click', function () {
      var ras = []; document.querySelectorAll('#cdd-app [data-ter-ras]').forEach(function (el) { if (el.checked) ras.push(el.getAttribute('data-ter-ras')); });
      accion({ action: 'terreno_staff', bioma: document.getElementById('cdd-ter-bioma').value, rasgos: ras.join(',') });
    });
    var terSug = document.getElementById('cdd-ter-sug');
    if (terSug) terSug.addEventListener('click', function () {
      var S = E.terreno.sugerencia;
      document.getElementById('cdd-ter-bioma').value = S.bioma;
      document.querySelectorAll('#cdd-app [data-ter-ras]').forEach(function (el) { el.checked = S.rasgos.indexOf(el.getAttribute('data-ter-ras')) >= 0; });
    });
    enlazarEconomiaPol();
    enlazarAmbiente();
    enlazarVivienda();
    enlazarLocales();
    var fsel = document.getElementById('cdd-fuente');
    if (fsel) fsel.addEventListener('change', function () {
      fuentePago = this.value;
      try { localStorage.setItem('cdd_fuente', fuentePago); } catch (e) {}
      pintar();
    });
    var susp = document.getElementById('cdd-trib-susp');
    if (susp) susp.addEventListener('change', function () {
      if (confirm(this.checked ? '¿Suspender el tributo a la facción? Se levanta solo cuando la felicidad vuelva al 25%.' : '¿Reanudar el tributo a la facción?')) accion({ action: 'tributo_faccion', suspender: this.checked ? '1' : '0' });
      else pintar();
    });
    var dep = document.getElementById('cdd-dep-ok');
    if (dep) dep.addEventListener('click', function () {
      var v = parseInt(document.getElementById('cdd-dep').value, 10);
      if (!v || v < 1) { alert('Indica cuántos berries'); return; }
      var llega = v;
      if (E.aporte) llega = Math.floor(E.aporte.ref * Math.log(1 + v / (E.aporte.ref + E.aporte.acumulado)));
      if (confirm('¿Ingresar ' + berries(v) + ' de tus berries en el tesoro de la isla? Llegarán ' + berries(llega) + ' (' + Math.round(100 * llega / v) + '%): cuanto más y más seguido se ingresa, más se pierde por el camino. Además, mientras dure el dinero fácil subirán la inflación y la corrupción. No se pueden retirar después.')) accion({ action: 'depositar', cantidad: v });
    });

    var brOk = document.getElementById('cdd-br-ok');
    if (brOk) brOk.addEventListener('click', function () {
      var sel = document.getElementById('cdd-br-clave');
      if (confirm('¿Provocar un brote de ' + sel.options[sel.selectedIndex].text + '?')) accion({ action: 'brote_iniciar', clave: sel.value, severidad: document.getElementById('cdd-br-sev').value.trim() });
    });
    document.querySelectorAll('#cdd-app [data-brote-ajustar]').forEach(function (b) {
      b.addEventListener('click', function () { var id = b.getAttribute('data-brote-ajustar'); accion({ action: 'brote_ajustar', brote: id, severidad: document.querySelector('#cdd-app [data-brote-sev="' + id + '"]').value.trim() }); });
    });
    document.querySelectorAll('#cdd-app [data-brote-fin]').forEach(function (b) {
      b.addEventListener('click', function () { if (confirm('¿Dar el brote por terminado?')) accion({ action: 'brote_ajustar', brote: b.getAttribute('data-brote-fin'), severidad: 0 }); });
    });


    var regOk = document.getElementById('cdd-regularizar');
    if (regOk) regOk.addEventListener('click', function () {
      if (confirm('¿Regularizar a toda la población no censada? Pasarán al censo como clase baja y empezarán a pagar impuestos.')) accion({ action: 'regularizar' });
    });
    var ilOk = document.getElementById('cdd-ileg-ok');
    if (ilOk) ilOk.addEventListener('click', function () { accion({ action: 'ilegales_staff', ilegales: document.getElementById('cdd-ileg-val').value.trim() }); });

    var ecoOk = document.getElementById('cdd-eco-ok');
    if (ecoOk) ecoOk.addEventListener('click', function () {
      accion({ action: 'economia_staff', crimen: document.getElementById('cdd-eco-cr').value.trim(), corrupcion: document.getElementById('cdd-eco-co').value.trim(), indice: document.getElementById('cdd-eco-ix').value.trim() });
    });

    var rebOk = document.getElementById('cdd-reb-ok');
    if (rebOk) rebOk.addEventListener('click', function () { accion({ action: 'rebelion_staff', rebelion: document.getElementById('cdd-reb-val').value.trim() }); });

    var trib = document.getElementById('cdd-tributo');
    if (trib) trib.addEventListener('change', function () {
      if (confirm('¿Cambiar el tributo a "' + this.options[this.selectedIndex].text + '"?')) accion({ action: 'tributo', nivel: this.value });
      else pintar();
    });

    if (!E.es_staff) return;
    var tesOk = document.getElementById('cdd-tes-ok');
    if (tesOk) tesOk.addEventListener('click', function () {
      accion({ action: 'tesoro_staff', tesoro: document.getElementById('cdd-tes-val').value.trim(), motivo: document.getElementById('cdd-tes-mot').value.trim() });
    });
    var recOk = document.getElementById('cdd-rec-ok');
    if (recOk) recOk.addEventListener('click', function () {
      var p = { action: 'recursos_staff' };
      document.querySelectorAll('#cdd-app [data-rec-prod]').forEach(function (i) { p['prod_' + i.getAttribute('data-rec-prod')] = i.value.trim(); });
      document.querySelectorAll('#cdd-app [data-rec-stock]').forEach(function (i) { p['stock_' + i.getAttribute('data-rec-stock')] = i.value.trim(); });
      accion(p);
    });
    on('cdd-ea-ok', 'click', function () {
      accion({ action: 'evento_af', motivo: document.getElementById('cdd-ea-motivo').value.trim(), clase: document.getElementById('cdd-ea-clase').value,
        hacia: document.getElementById('cdd-ea-hacia').value, puntos: document.getElementById('cdd-ea-puntos').value.trim(), semanas: document.getElementById('cdd-ea-semanas').value });
    });
    document.querySelectorAll('#cdd-app [data-quitar-evaf]').forEach(function (b) {
      b.addEventListener('click', function () { if (confirm('¿Quitar este evento? Lo ya aplicado se queda.')) accion({ action: 'evento_af_quitar', evento: b.getAttribute('data-quitar-evaf') }); });
    });
    on('cdd-ev-ok', 'click', function () {
      accion({ action: 'evento_fel', motivo: document.getElementById('cdd-ev-motivo').value.trim(), clase: document.getElementById('cdd-ev-clase').value,
        puntos: document.getElementById('cdd-ev-puntos').value.trim(), semanas: document.getElementById('cdd-ev-semanas').value });
    });
    document.querySelectorAll('#cdd-app [data-quitar-evento]').forEach(function (b) {
      b.addEventListener('click', function () { if (confirm('¿Quitar este evento? Lo ya aplicado se queda.')) accion({ action: 'evento_fel_quitar', evento: b.getAttribute('data-quitar-evento') }); });
    });
    on('cdd-gob-ok', 'click', function () {
      accion({ action: 'gobernador', quien: document.getElementById('cdd-gob').value.trim() || '0' });
    });
    on('cdd-p-ok', 'click', function () {
      var p = { action: 'poblacion', total: document.getElementById('cdd-p-total').value.trim() || '0' };
      var rs = document.getElementById('cdd-p-reset');
      if (rs && rs.checked) {
        if (!confirm('¿Reiniciar la pirámide? Se pierde la estructura de edades actual y la población vuelve a la cifra indicada.')) return;
        p.reiniciar = '1';
      }
      E.poblacion.clases.forEach(function (c) { p['pct_' + c.clave] = document.getElementById('cdd-p-' + c.clave).value.trim(); });
      Object.keys(E.afiliaciones).forEach(function (k) { p['af_' + k] = document.getElementById('cdd-p-af-' + k).value.trim(); });
      accion(p);
    });
    on('cdd-tam', 'change', function () { accion({ action: 'tamano', tamano: this.value }); });
    on('cdd-mapa-sel', 'change', function () { accion({ action: 'mapa', mapa: this.value }); });
    on('cdd-editar', 'click', function () { editando = !editando; seleccion = null; pintar(); });
  }

  function arrastrable(el, slot, mapa) {
    el.style.cursor = 'grab';
    el.addEventListener('pointerdown', function (ev) {
      ev.preventDefault();
      el.setPointerCapture(ev.pointerId);
      el.style.cursor = 'grabbing';
      var r = mapa.getBoundingClientRect(), x = null, y = null;
      function mover(m) {
        x = Math.max(2, Math.min(98, (m.clientX - r.left) / r.width * 100));
        y = Math.max(2, Math.min(98, (m.clientY - r.top) / r.height * 100));
        el.style.left = x + '%';
        el.style.top = y + '%';
      }
      function soltar() {
        el.removeEventListener('pointermove', mover);
        el.removeEventListener('pointerup', soltar);
        el.style.cursor = 'grab';
        if (x !== null) accion({ action: 'parcela', slot: slot, x: x.toFixed(2), y: y.toFixed(2) });
      }
      el.addEventListener('pointermove', mover);
      el.addEventListener('pointerup', soltar);
    });
  }

  // ─── Relojes ────────────────────────────────────────────────────────────
  var recargando = false;
  setInterval(function () {
    var t = ahora(), vencida = false;
    document.querySelectorAll('#cdd-app [data-fin]').forEach(function (el) {
      var fin = parseInt(el.getAttribute('data-fin'), 10);
      if (fin <= t) vencida = true;
      if (el.tagName === 'I') {
        var ini = parseInt(el.getAttribute('data-ini'), 10);
        el.style.width = Math.min(100, (t - ini) / Math.max(1, fin - ini) * 100).toFixed(1) + '%';
      } else {
        el.textContent = duracion(fin - t);
      }
    });
    if (vencida && !recargando && !editando) {
      recargando = true;
      // si falla no se reintenta cada segundo: queda parado hasta recargar la página
      post({ action: 'estado' }).then(function () { recargando = false; }, function () {});
    }
  }, 1000);

  cargar(E);
})();
