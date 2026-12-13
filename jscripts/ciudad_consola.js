/**
 * Consola de edición de islas en el registro de ciudades (op/ciudad.php sin isla_id).
 * Datos en #cdd-consola-datos; acciones consola_* en inc/plugins/lib/ciudades_consola.php.
 */
(function () {
  'use strict';

  var D = JSON.parse(document.getElementById('cdd-consola-datos').textContent);

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function post(params) {
    var fd = new FormData();
    fd.append('post_code', D.post_code);
    Object.keys(params).forEach(function (k) { fd.append(k, params[k]); });
    return fetch('/op/ciudad.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) {
        if (r.status === 406) throw new Error('El servidor ha bloqueado el texto por su contenido (suele pasar con enlaces http://). Quítalo y prueba otra vez.');
        return r.json();
      })
      .then(function (res) { if (res.error) throw new Error(res.error); return res; });
  }

  // ─── Editar isla ─────────────────────────────────────────────────────────
  function cerrar() {
    var m = document.getElementById('cdd-modal');
    if (m) m.parentNode.removeChild(m);
  }

  function abrir(fid) {
    var isla = D.islas[fid];
    if (!isla) return;
    cerrar();
    var h = '<div class="cdd-modal"><h3>' + esc(isla.nombre) + '</h3>'
      + '<div style="font-size:12px;color:#7a6248;">Foro ' + isla.fid + (isla.ficha ? '' : ' · <b>todavía sin ficha de isla</b>')
      + ' · <a href="/op/isla.php?isla_id=' + isla.fid + '" target="_blank">ficha</a>'
      + ' · <a href="/op/ciudad.php?isla_id=' + isla.fid + '" target="_blank">ciudad</a></div>'
      + '<div class="sep">FICHA DE LA ISLA</div>';
    Object.keys(D.campos).forEach(function (c) {
      var largo = c === 'comercio' || c === 'zonas';
      h += '<label for="cdd-c-' + c + '">' + esc(D.campos[c]) + '</label>'
        + (c !== 'tamano'
          ? '<textarea id="cdd-c-' + c + '"' + (largo || String(isla[c]).length > 200 ? ' style="min-height:90px;"' : '') + '>' + esc(isla[c]) + '</textarea>'
          : '<input id="cdd-c-' + c + '" value="' + esc(isla[c]) + '" />')
        + (c === 'habitantes' && isla[c] && !/^\s*[A-Za-z0-9_]+(\s*,\s*[A-Za-z0-9_]+)*\s*$/.test(isla[c])
          ? '<div style="font-size:11px;color:#8e2a2a;">Ojo: esto no parece una lista de IDs de NPC; la ficha de la isla no podrá mostrar estos habitantes.</div>' : '');
    });
    if (D.es_staff) {
      var opt = '<option value="0">Según la ficha de la isla</option>';
      for (var t = 1; t <= 5; t++) opt += '<option value="' + t + '"' + (isla.t_forzado === t ? ' selected' : '') + '>' + t + '/5</option>';
      h += '<div class="sep">CIUDAD (SOLO STAFF)</div>'
        + '<label for="cdd-c-quien">Gobernador: UID o nombre de usuario (vacío o 0 = sin gobernador)'
        + (isla.gobernador ? ' · ahora: ' + esc(isla.gobernador_nombre) : '') + '</label>'
        + '<input id="cdd-c-quien" value="' + (isla.gobernador || '') + '" />'
        + '<label for="cdd-c-tf">Tamaño de la ciudad</label><select id="cdd-c-tf">' + opt + '</select>';
    }
    h += '<div style="margin-top:16px;display:flex;gap:6px;justify-content:flex-end;">'
      + '<button type="button" class="cdd-btn sec" id="cdd-m-cancelar">Cancelar</button>'
      + '<button type="button" class="cdd-btn" id="cdd-m-guardar">Guardar</button></div></div>';

    var fondo = document.createElement('div');
    fondo.className = 'cdd-modal-fondo';
    fondo.id = 'cdd-modal';
    fondo.innerHTML = h;
    document.body.appendChild(fondo);
    fondo.addEventListener('mousedown', function (ev) { if (ev.target === fondo) cerrar(); });
    document.getElementById('cdd-m-cancelar').addEventListener('click', cerrar);
    document.getElementById('cdd-m-guardar').addEventListener('click', function () {
      var btn = this;
      var p = { action: 'consola_guardar', isla_id: fid };
      Object.keys(D.campos).forEach(function (c) { p[c] = document.getElementById('cdd-c-' + c).value; });
      if (D.es_staff) {
        p.gobernador_enviado = '1';
        p.quien = document.getElementById('cdd-c-quien').value.trim();
        p.t_forzado = document.getElementById('cdd-c-tf').value;
      }
      btn.disabled = true;
      post(p).then(function (res) {
        D.islas[fid] = res.isla;
        location.reload();
      }).catch(function (e) { btn.disabled = false; alert(e.message); });
    });
  }

  document.querySelectorAll('[data-editar-isla]').forEach(function (b) {
    b.addEventListener('click', function () { abrir(parseInt(b.getAttribute('data-editar-isla'), 10)); });
  });
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') cerrar(); });

  // ─── Alta de islas (staff) ─────────────────────────────────────────────────
  var q = document.getElementById('cdd-alta-q');
  if (!q) return;
  var res = document.getElementById('cdd-alta-res'), temporizador = null, ultima = '';
  q.addEventListener('input', function () {
    clearTimeout(temporizador);
    temporizador = setTimeout(buscar, 300);
  });
  function buscar() {
    var texto = q.value.trim();
    if (texto === ultima) return;
    ultima = texto;
    if (texto.length < 2) { res.innerHTML = ''; return; }
    post({ action: 'consola_buscar', q: texto }).then(function (r) {
      if (texto !== ultima) return;
      if (!r.foros.length) { res.innerHTML = '<div style="font-size:13px;color:#8592a3;">Ningún foro sin marcar coincide.</div>'; return; }
      res.innerHTML = r.foros.map(function (f) {
        return '<div class="cdd-alta-item"><span><b>' + esc(f.nombre) + '</b> <span style="color:#8592a3;">· foro ' + f.fid
          + (f.padre ? ' · en ' + esc(f.padre) : '') + '</span></span>'
          + '<button type="button" class="cdd-btn" data-alta="' + f.fid + '" data-nombre="' + esc(f.nombre) + '">Dar de alta como isla</button></div>';
      }).join('');
      res.querySelectorAll('[data-alta]').forEach(function (b) {
        b.addEventListener('click', function () {
          if (!confirm('¿Marcar "' + b.getAttribute('data-nombre') + '" como isla de rol?\n\nAparecerá en este registro, tendrá ficha de isla y ciudad.')) return;
          b.disabled = true;
          post({ action: 'consola_alta', fid: b.getAttribute('data-alta') }).then(function () {
            location.reload();
          }).catch(function (e) { b.disabled = false; alert(e.message); });
        });
      });
    }).catch(function (e) { res.innerHTML = '<div style="color:#ef9a9a;font-size:13px;">' + esc(e.message) + '</div>'; });
  }
})();
