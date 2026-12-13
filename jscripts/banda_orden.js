/**
 * Reordenar miembros de una tripulación arrastrándolos (líder y staff).
 * Ratón: mantener pulsado y mover. Táctil: mantener pulsado ~0,3 s y arrastrar.
 * El líder (tarjeta sin data-mid) se queda siempre el primero.
 */
(function () {
  var cont = document.querySelector('.bnd-miembros[data-ordenable]');
  if (!cont) return;
  var barra = document.getElementById('bnd-orden-barra');

  var css = document.createElement('style');
  css.textContent = '.bnd-miembros[data-ordenable] [data-mid]{cursor:grab;user-select:none;-webkit-user-select:none;-webkit-touch-callout:none;}'
    + '.bnd-miembros[data-ordenable] [data-mid] a,.bnd-miembros[data-ordenable] [data-mid] button{cursor:pointer;}'
    + '.bnd-miembro.bnd-arrastrando{opacity:.3;outline:3px dashed #ffc107;outline-offset:-3px;}'
    + '.bnd-miembro-fantasma{position:fixed;z-index:10000;pointer-events:none;opacity:.92;transform:rotate(2deg) scale(1.03);box-shadow:0 18px 40px rgba(0,0,0,.6);cursor:grabbing;margin:0;}'
    + '.bnd-orden-barra{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;position:sticky;top:8px;z-index:50;'
    + 'background:#3e2723;color:#ffe0b2;border:2px solid #ffc107;border-radius:10px;padding:10px 14px;margin-bottom:12px;box-shadow:0 6px 18px rgba(0,0,0,.5);}'
    + 'body.bnd-ordenando{cursor:grabbing;user-select:none;-webkit-user-select:none;}';
  document.head.appendChild(css);

  function tarjetas() { return Array.prototype.slice.call(cont.querySelectorAll('[data-mid]')); }
  function orden() { return tarjetas().map(function (e) { return e.getAttribute('data-mid'); }).join(','); }
  var inicial = orden();

  function actualizarBarra() { if (barra) barra.style.display = orden() !== inicial ? 'flex' : 'none'; }

  var card = null, fantasma = null, sx = 0, sy = 0, dx = 0, dy = 0, activo = false, timer = null, tipo = '';

  function empezar(x, y) {
    activo = true;
    var r = card.getBoundingClientRect();
    dx = x - r.left; dy = y - r.top;
    fantasma = card.cloneNode(true);
    fantasma.removeAttribute('data-mid');
    fantasma.classList.add('bnd-miembro-fantasma');
    fantasma.style.width = r.width + 'px';
    document.body.appendChild(fantasma);
    card.classList.add('bnd-arrastrando');
    document.body.classList.add('bnd-ordenando');
    mover(x, y);
    if (navigator.vibrate && tipo !== 'mouse') { try { navigator.vibrate(15); } catch (e) {} }
  }

  function mover(x, y) {
    fantasma.style.left = (x - dx) + 'px';
    fantasma.style.top = (y - dy) + 'px';
    var bajo = document.elementFromPoint(x, y);
    var obj = bajo && bajo.closest ? bajo.closest('[data-mid]') : null;
    if (!obj || obj === card || obj.parentNode !== cont) return;
    var r = obj.getBoundingClientRect();
    // Mitad izquierda de la tarjeta: se coloca delante; mitad derecha: detrás
    if (x < r.left + r.width / 2) { if (obj.previousElementSibling !== card) cont.insertBefore(card, obj); }
    else if (obj.nextElementSibling !== card) cont.insertBefore(card, obj.nextElementSibling);
    // Margen de auto-scroll cerca de los bordes
    if (y < 40) window.scrollBy(0, -12); else if (y > window.innerHeight - 40) window.scrollBy(0, 12);
  }

  function terminar() {
    clearTimeout(timer); timer = null;
    if (activo) {
      card.classList.remove('bnd-arrastrando');
      document.body.classList.remove('bnd-ordenando');
      if (fantasma && fantasma.parentNode) fantasma.parentNode.removeChild(fantasma);
      actualizarBarra();
    }
    card = null; fantasma = null; activo = false;
  }

  cont.addEventListener('pointerdown', function (e) {
    var c = e.target.closest ? e.target.closest('[data-mid]') : null;
    if (!c || c.parentNode !== cont || (e.pointerType === 'mouse' && e.button !== 0)) return;
    if (e.target.closest('a,button,input,select,textarea')) return;
    card = c; sx = e.clientX; sy = e.clientY; tipo = e.pointerType;
    if (tipo === 'mouse') e.preventDefault();   // sin selección de texto ni arrastre nativo de la imagen
    else timer = setTimeout(function () { if (card) empezar(sx, sy); }, 300);
  });

  document.addEventListener('pointermove', function (e) {
    if (!card) return;
    if (!activo) {
      var lejos = Math.abs(e.clientX - sx) > 6 || Math.abs(e.clientY - sy) > 6;
      if (tipo === 'mouse') { if (lejos) empezar(e.clientX, e.clientY); }
      else if (lejos) terminar();   // en móvil, moverse antes de mantener pulsado es hacer scroll
      return;
    }
    e.preventDefault();
    mover(e.clientX, e.clientY);
  });
  document.addEventListener('pointerup', terminar);
  document.addEventListener('pointercancel', terminar);
  // En táctil, una vez arrastrando, que el dedo no haga scroll de la página
  document.addEventListener('touchmove', function (e) { if (activo) e.preventDefault(); }, { passive: false });
  cont.addEventListener('contextmenu', function (e) { if (card || activo) e.preventDefault(); });

  var guardado = false;
  var guardar = document.getElementById('bnd-orden-guardar');
  if (guardar) guardar.addEventListener('click', function () {
    guardar.disabled = true; guardado = true;
    bandaAccion({ action: 'ordenar', orden: orden() }, 'Orden guardado.');
    setTimeout(function () { guardar.disabled = false; }, 3000);
  });
  var deshacer = document.getElementById('bnd-orden-deshacer');
  if (deshacer) deshacer.addEventListener('click', function () {
    var porId = {};
    tarjetas().forEach(function (e) { porId[e.getAttribute('data-mid')] = e; });
    inicial.split(',').forEach(function (id) { if (porId[id]) cont.appendChild(porId[id]); });
    actualizarBarra();
  });
  window.addEventListener('beforeunload', function (e) {
    if (barra && barra.style.display !== 'none' && !guardado) { e.preventDefault(); e.returnValue = ''; }
  });
})();
