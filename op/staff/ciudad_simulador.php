<?php
/**
 * Staff - Simulador de islas
 *
 * Proyecta N semanas de una isla (copia de una real o sintética) con el mismo código del worldtick,
 * sin guardar nada (ver inc/plugins/lib/ciudades_simulador.php). Sirve para comprobar el balance:
 * felicidad, rebelión, tesoro, población, crimen, corrupción, inflación...
 */
define("IN_MYBB", 1);
define('THIS_SCRIPT', 'ciudad_simulador.php');
require_once "./../../global.php";
require_once "./../functions/op_functions.php";
require_once MYBB_ROOT . 'inc/plugins/lib/ciudades_simulador.php';

global $templates, $mybb, $db, $headerinclude, $header, $footer;
$uid = (int)$mybb->user['uid'];

if (!$uid || (!is_staff($uid) && !is_mod($uid))) {
    eval("\$page = \"" . $templates->get("sin_permisos") . "\";");
    output_page($page);
    exit;
}
ciudad_schema();

// ── Simulación (AJAX) ────────────────────────────────────────────────────────
if ($mybb->request_method === 'post' && $mybb->get_input('action') === 'simular') {
    header('Content-Type: application/json; charset=utf-8');
    if (!verify_post_check($mybb->get_input('my_post_key'), true)) { echo json_encode(array('error' => 'Token CSRF inválido')); exit; }
    $pp = ciudad_sim_presets_presupuesto();
    $pe = ciudad_sim_presets_edificios();
    $cfg = array(
        'origen'      => $mybb->get_input('origen', MyBB::INPUT_INT),
        'tamano'      => $mybb->get_input('tamano', MyBB::INPUT_INT),
        'edificios'   => isset($pe[$mybb->get_input('edificios')]) ? $mybb->get_input('edificios') : 'ninguno',
        'tributo'     => $mybb->get_input('tributo') === '' ? -1 : max(-1, min(3, $mybb->get_input('tributo', MyBB::INPUT_INT))),
        'presupuesto' => isset($pp[$mybb->get_input('presupuesto')]) ? $mybb->get_input('presupuesto') : '',
        'gobernador'  => $mybb->get_input('gobernador', MyBB::INPUT_INT) > 0 ? $mybb->get_input('gobernador', MyBB::INPUT_INT)
                         : ($mybb->get_input('origen', MyBB::INPUT_INT) > 0 ? 0 : $uid),   // sintética sin UID: el propio staff
        'af_gm'       => $mybb->get_input('af_gm', MyBB::INPUT_INT),
        'af_rev'      => $mybb->get_input('af_rev', MyBB::INPUT_INT),
        'af_ana'      => $mybb->get_input('af_ana', MyBB::INPUT_INT),
        'semanas'     => $mybb->get_input('semanas', MyBB::INPUT_INT),
        'semilla'     => $mybb->get_input('semilla', MyBB::INPUT_INT),
        'gobernada'   => $mybb->get_input('gobernada', MyBB::INPUT_INT) ? 1 : 0,
        'bolsillo'    => max(0, min(100000000000, (float)$mybb->get_input('bolsillo'))),
    );
    echo json_encode(ciudad_sim_ejecutar($uid, $cfg), JSON_UNESCAPED_UNICODE);
    exit;
}

// ── Página ──────────────────────────────────────────────────────────────────
$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$opt_islas = '<option value="0">— Isla sintética —</option>';
$q = $db->query("SELECT c.isla_id, c.owner_uid, f.name FROM " . TABLE_PREFIX . "op_ciudades c INNER JOIN " . TABLE_PREFIX . "forums f ON f.fid = c.isla_id ORDER BY (c.owner_uid > 0) DESC, f.name");
while ($r = $db->fetch_array($q)) {
    $opt_islas .= '<option value="' . (int)$r['isla_id'] . '">' . $h($r['name']) . ' (#' . (int)$r['isla_id'] . ($r['owner_uid'] ? ', con gobernador' : '') . ')</option>';
}
$opt_ed = ''; foreach (ciudad_sim_presets_edificios() as $k => $p) $opt_ed .= '<option value="' . $k . '">' . $h($p[0]) . '</option>';
$opt_pr = '<option value="">(el de la isla / sin presupuesto)</option>'; foreach (ciudad_sim_presets_presupuesto() as $k => $p) $opt_pr .= '<option value="' . $k . '">' . $h($p[0]) . '</option>';
$post_key = $h($mybb->post_code);

$contenido = <<<HTML
<style>
  .sim { max-width:1200px; margin:0 auto; background:#141a23; color:#dfe6ee; font-family:Arial, sans-serif; font-size:13px; padding:18px; border-radius:10px; }
  .sim h2 { margin:0 0 4px; color:#ffb74d; letter-spacing:1px; }
  .sim .nota { color:#8592a3; font-size:12px; }
  .sim .form { display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:10px; margin:14px 0; background:#1b2330; padding:12px; border-radius:8px; }
  .sim label { display:block; font-size:11px; color:#aeb7c4; margin-bottom:3px; letter-spacing:.5px; }
  .sim input, .sim select { width:100%; box-sizing:border-box; padding:6px; border-radius:5px; border:1px solid #3a4352; background:#0f141b; color:#e8eef5; }
  .sim button { padding:8px 16px; border:0; border-radius:6px; background:#ef6c00; color:#fff; font-weight:bold; cursor:pointer; margin-right:6px; }
  .sim button.sec { background:#37474f; }
  .sim button:disabled { opacity:.5; cursor:wait; }
  .sim .graficas { display:grid; grid-template-columns:repeat(auto-fit, minmax(360px, 1fr)); gap:12px; margin-top:12px; }
  .sim .graf { background:#1b2330; border-radius:8px; padding:10px; }
  .sim .graf h4 { margin:0 0 6px; font-size:12px; letter-spacing:1px; color:#aeb7c4; }
  .sim .ley { font-size:11px; display:flex; gap:10px; flex-wrap:wrap; margin-top:4px; }
  .sim .ley i { display:inline-block; width:10px; height:3px; vertical-align:middle; margin-right:3px; }
  .sim table { width:100%; border-collapse:collapse; font-size:11.5px; }
  .sim th, .sim td { padding:3px 6px; border-bottom:1px solid #283142; text-align:right; white-space:nowrap; }
  .sim th { color:#aeb7c4; position:sticky; top:0; background:#1b2330; }
  .sim .tabla { max-height:420px; overflow:auto; margin-top:12px; border-radius:8px; }
  .sim .mal { color:#ef5350; font-weight:bold; } .sim .ok { color:#66bb6a; }
  .sim .resumen { display:flex; flex-wrap:wrap; gap:10px; margin-top:12px; }
  .sim .resumen div { background:#1b2330; border-radius:8px; padding:8px 12px; min-width:120px; }
  .sim .resumen b { display:block; font-size:18px; color:#fff; }
</style>
<div class="sim">
  <h2>🧪 SIMULADOR DE ISLAS</h2>
  <div class="nota">Aplica semanas con el mismo código del worldtick sobre una copia temporal: no guarda nada ni toca islas, fichas ni berries reales.
  Las obras en curso no avanzan y los sucesos al azar dependen de la semilla (la misma semilla repite el mismo resultado).</div>
  <div class="form">
    <div><label>ISLA DE PARTIDA</label><select id="s-origen">$opt_islas</select></div>
    <div class="sint"><label>TAMAÑO (SINTÉTICA)</label><select id="s-tamano"><option value="1">1/5 · 2.000 hab.</option><option value="2">2/5 · 8.000</option><option value="3" selected>3/5 · 15.000</option><option value="4">4/5 · 30.000</option><option value="5">5/5 · 100.000</option></select></div>
    <div class="sint"><label>EDIFICIOS (SINTÉTICA)</label><select id="s-edificios">$opt_ed</select></div>
    <div><label>TRIBUTO</label><select id="s-tributo"><option value="">(el de la isla / medio)</option><option value="0">Sin tributo</option><option value="1">Bajo</option><option value="2">Medio</option><option value="3">Alto</option></select></div>
    <div><label>PRESUPUESTO</label><select id="s-presupuesto">$opt_pr</select></div>
    <div><label>UID DEL GOBERNADOR</label><input type="number" id="s-gobernador" value="" placeholder="el de la isla · sintética: tú (#$uid)" /></div>
    <div class="sint"><label>AFILIACIÓN GM / REV / PIRATAS (%)</label><div style="display:flex;gap:4px;"><input type="number" id="s-af-gm" value="34" /><input type="number" id="s-af-rev" value="33" /><input type="number" id="s-af-ana" value="33" /></div></div>
    <div><label>SEMANAS (MÁX. 104)</label><input type="number" id="s-semanas" value="52" min="1" max="104" /></div>
    <div><label>GOBERNADOR</label><select id="s-gobernada"><option value="0">Desatendida (no toca nada)</option><option value="1">Atento (atiende peticiones y coyunturas)</option></select></div>
    <div><label>SEMILLA (0 = AL AZAR)</label><input type="number" id="s-semilla" value="1" /></div>
    <div><label>BOLSILLO DEL GOBERNADOR (BERRIES)</label><input type="number" id="s-bolsillo" value="0" min="0" title="Lo que el gobernador «atento» está dispuesto a meter de su bolsillo en las malas rachas" /></div>
  </div>
  <button id="s-ir">▶ Simular</button>
  <button id="s-comparar" class="sec">📊 Comparar tamaños 1–5 (sintética)</button>
  <span id="s-estado" class="nota"></span>
  <div id="s-salida"></div>
</div>
<script>
(function () {
  var KEY = '$post_key';
  var \$ = function (id) { return document.getElementById(id); };
  var fmt = function (n) { return n === null || n === undefined ? '—' : Number(n).toLocaleString('es-ES'); };
  function sintetica() { var s = \$('s-origen').value === '0'; document.querySelectorAll('.sim .sint').forEach(function (e) { e.style.opacity = s ? 1 : .35; }); }
  \$('s-origen').addEventListener('change', sintetica); sintetica();

  function params(extra) {
    var p = { action: 'simular', my_post_key: KEY, origen: \$('s-origen').value, tamano: \$('s-tamano').value, edificios: \$('s-edificios').value,
      tributo: \$('s-tributo').value, presupuesto: \$('s-presupuesto').value, gobernador: \$('s-gobernador').value,
      af_gm: \$('s-af-gm').value, af_rev: \$('s-af-rev').value, af_ana: \$('s-af-ana').value, semanas: \$('s-semanas').value, semilla: \$('s-semilla').value, gobernada: \$('s-gobernada').value, bolsillo: \$('s-bolsillo').value };
    for (var k in extra) p[k] = extra[k];
    var fd = new FormData(); for (var k2 in p) fd.append(k2, p[k2]); return fd;
  }
  function pedir(extra) {
    return fetch(location.pathname, { method: 'POST', body: params(extra), credentials: 'same-origin' }).then(function (r) { return r.text(); })
      .then(function (t) { try { return JSON.parse(t); } catch (e) { return { error: 'Respuesta no válida: ' + t.slice(0, 300) }; } });
  }
  function ocupado(si, txt) { \$('s-ir').disabled = si; \$('s-comparar').disabled = si; \$('s-estado').textContent = txt || ''; }

  // Gráfica de líneas SVG: series = [[nombre, color, clave]]
  function grafica(titulo, filas, series, opts) {
    opts = opts || {};
    var W = 360, H = 120, pad = 4, vals = [];
    series.forEach(function (s) { filas.forEach(function (f) { if (f[s[2]] !== null && f[s[2]] !== undefined) vals.push(f[s[2]]); }); });
    if (!vals.length) return '';
    var min = opts.min !== undefined ? Math.min(opts.min, Math.min.apply(null, vals)) : Math.min.apply(null, vals);
    var max = opts.max !== undefined ? Math.max(opts.max, Math.max.apply(null, vals)) : Math.max.apply(null, vals);
    if (max === min) { max += 1; min -= 1; }
    var x = function (i) { return pad + i / Math.max(1, filas.length - 1) * (W - 2 * pad); };
    var y = function (v) { return H - pad - (v - min) / (max - min) * (H - 2 * pad); };
    var svg = '<svg viewBox="0 0 ' + W + ' ' + H + '" style="width:100%;height:auto;background:#0f141b;border-radius:6px;">';
    (opts.guias || []).forEach(function (g) { if (g[0] >= min && g[0] <= max) svg += '<line x1="0" x2="' + W + '" y1="' + y(g[0]) + '" y2="' + y(g[0]) + '" stroke="' + g[1] + '" stroke-dasharray="4 4" stroke-width="1"/>'; });
    series.forEach(function (s) {
      var pts = filas.map(function (f, i) { return f[s[2]] === null || f[s[2]] === undefined ? null : x(i).toFixed(1) + ',' + y(f[s[2]]).toFixed(1); }).filter(Boolean);
      svg += '<polyline fill="none" stroke="' + s[1] + '" stroke-width="2" points="' + pts.join(' ') + '"/>';
    });
    svg += '</svg>';
    var ley = series.map(function (s) { var u = filas[filas.length - 1][s[2]]; return '<span><i style="background:' + s[1] + ';"></i>' + s[0] + ': <b>' + fmt(u) + '</b></span>'; }).join('');
    return '<div class="graf"><h4>' + titulo + ' <span class="nota">(' + fmt(min) + ' – ' + fmt(max) + ')</span></h4>' + svg + '<div class="ley">' + ley + '</div></div>';
  }

  function sublevacion(F) { return F.filter(function (f, i) { return i > 0 && F[i - 1].gobernador > 0 && f.gobernador === 0; })[0]; }
  // Si hubo sublevación, «final» = la última semana con gobernador (lo de después es la isla ya reseteada)
  function ultimaGobernada(F, subl) { return subl ? F[F.indexOf(subl) - 1] : F[F.length - 1]; }

  function resumen(r) {
    var F = r.filas;
    var subl = sublevacion(F), u = ultimaGobernada(F, subl);
    var ug = u;
    var maxReb = Math.max.apply(null, F.map(function (f) { return f.rebelion; }));
    var deuda = F.filter(function (f) { return f.tesoro < 0; }).length;
    return '<div class="resumen">'
      + '<div>Felicidad final<b>' + fmt(u.fel_total) + '%</b><span class="nota">A ' + fmt(u.fel_alta) + ' · M ' + fmt(u.fel_media) + ' · B ' + fmt(u.fel_baja) + '</span></div>'
      + '<div>Rebelión máx.<b class="' + (maxReb >= 25 ? 'mal' : 'ok') + '">' + fmt(maxReb) + '%</b>' + (subl ? '<span class="mal">¡Sublevación en la semana ' + subl.semana + '!</span>' : '') + '</div>'
      + '<div>Tesoro final<b class="' + (u.tesoro < 0 ? 'mal' : '') + '">' + fmt(u.tesoro) + '</b><span class="nota">' + deuda + ' semanas en negativo</span></div>'
      + '<div>Población<b>' + fmt(u.poblacion) + '</b><span class="nota">de ' + fmt(F[0].poblacion) + ' · cap. ' + fmt(u.capacidad) + '</span></div>'
      + '<div>Crimen / corrupción<b>' + fmt(u.crimen) + ' / ' + fmt(u.corrupcion) + '</b></div>'
      + '<div>Índice de precios<b>' + fmt(u.precios) + '</b></div>'
      + '<div>Mano de obra / paro<b>' + fmt(ug.mano_obra) + '% / ' + fmt(ug.paro) + '%</b>' + (ug !== u ? '<span class="nota">sem. ' + ug.semana + '</span>' : '') + '</div>'
      + '<div>Edificios<b>' + fmt(ug.durabilidad) + '%</b><span class="nota">' + ug.ruinas + ' en ruinas · ' + u.brotes + ' brotes' + (ug !== u ? ' · sem. ' + ug.semana : '') + '</span></div>'
      + '<div>No censados / presos<b>' + fmt(u.ilegales) + ' / ' + fmt(u.presos) + '</b></div>'
      + (u.aportado ? '<div>Aportado del bolsillo<b>' + fmt(u.aportado) + '</b><span class="nota">por el gobernador</span></div>' : '')
      + '</div><div class="nota" style="margin-top:6px;">' + (subl ? 'Simulación detenida en la semana ' + subl.semana + ': la isla se sublevó. Los valores «finales» son los de la semana ' + u.semana + ', la última con gobernador.' : (F.length - 1) + ' semanas simuladas') + ' (' + r.segundos + ' s).</div>';
  }

  function pintar(r) {
    if (r.error) { \$('s-salida').innerHTML = '<p class="mal">' + r.error + '</p>'; return; }
    var F = r.filas;
    var h = resumen(r) + '<div class="graficas">'
      + grafica('FELICIDAD', F, [['Alta', '#ffd54f', 'fel_alta'], ['Media', '#4fc3f7', 'fel_media'], ['Baja', '#a1887f', 'fel_baja'], ['Total', '#fff', 'fel_total']], { min: 0, max: 100, guias: [[50, '#ef5350']] })
      + grafica('REBELIÓN', F, [['Rebelión', '#ef5350', 'rebelion']], { min: 0, max: 60, guias: [[25, '#ffa726'], [50, '#ef5350']] })
      + grafica('TESORO', F, [['Tesoro', '#66bb6a', 'tesoro']], { guias: [[0, '#ef5350']] })
      + grafica('SALDO SEMANAL', F, [['Ingresos', '#66bb6a', 'ingresos'], ['Gastos', '#ef5350', 'gastos'], ['Neto', '#fff', 'neto']], { guias: [[0, '#888']] })
      + grafica('POBLACIÓN', F, [['Censo', '#4fc3f7', 'poblacion'], ['Capacidad', '#546e7a', 'capacidad'], ['No censados', '#ffa726', 'ilegales']], { min: 0 })
      + grafica('CRIMEN Y CORRUPCIÓN', F, [['Crimen', '#ef5350', 'crimen'], ['Corrupción', '#ab47bc', 'corrupcion']], { min: 0 })
      + grafica('ÍNDICE DE PRECIOS', F, [['Precios', '#ffb74d', 'precios']], { guias: [[100, '#888']] })
      + grafica('RECURSOS Y TRABAJO (%)', F, [['Básicos', '#66bb6a', 'basicos'], ['Lujo', '#ffd54f', 'lujo'], ['Mano de obra', '#4fc3f7', 'mano_obra'], ['Paro', '#ef5350', 'paro']], { min: 0, max: 100 })
      + grafica('EDIFICIOS Y ENTORNO', F, [['Durabilidad', '#90a4ae', 'durabilidad'], ['Formación', '#4fc3f7', 'formacion'], ['Contaminación', '#8d6e63', 'contaminacion'], ['Ecosistema', '#66bb6a', 'ecosistema']], { min: 0, max: 100 })
      + '</div>';
    var cols = [['semana', 'Sem.'], ['poblacion', 'Pobl.'], ['fel_alta', 'F.alta'], ['fel_media', 'F.media'], ['fel_baja', 'F.baja'], ['fel_total', 'F.total'], ['rebelion', 'Rebel.'],
      ['tesoro', 'Tesoro'], ['neto', 'Neto'], ['crimen', 'Crimen'], ['corrupcion', 'Corrup.'], ['precios', 'Precios'], ['basicos', 'Básicos'], ['lujo', 'Lujo'],
      ['mano_obra', 'M.obra'], ['paro', 'Paro'], ['ilegales', 'No cens.'], ['presos', 'Presos'], ['durabilidad', 'Durab.'], ['brotes', 'Brotes'], ['coyunturas', 'Coyunt.'], ['racha', 'Pet. ignoradas'], ['aportado', 'Aportado']];
    h += '<div class="tabla"><table><tr>' + cols.map(function (c) { return '<th>' + c[1] + '</th>'; }).join('') + '</tr>'
      + F.map(function (f) { return '<tr>' + cols.map(function (c) { return '<td' + (c[0] === 'rebelion' && f.rebelion >= 25 ? ' class="mal"' : '') + '>' + fmt(f[c[0]]) + '</td>'; }).join('') + '</tr>'; }).join('') + '</table></div>';
    if (r.sucesos.length) h += '<div class="graf" style="margin-top:12px;"><h4>SUCESOS</h4>' + r.sucesos.map(function (s) { return '<div>Sem. ' + s.semana + ' · ' + s.texto.replace(/</g, '&lt;') + '</div>'; }).join('') + '</div>';
    \$('s-salida').innerHTML = h;
  }

  \$('s-ir').addEventListener('click', function () {
    ocupado(true, 'Simulando… (puede tardar un poco)');
    pedir({}).then(function (r) { ocupado(false); pintar(r); }).catch(function () { ocupado(false, 'Error de conexión'); });
  });

  \$('s-comparar').addEventListener('click', function () {
    var res = [], t = 1;
    ocupado(true);
    var sig = function () {
      if (t > 5) { ocupado(false); return comparativa(res); }
      \$('s-estado').textContent = 'Simulando tamaño ' + t + '/5…';
      pedir({ origen: 0, tamano: t }).then(function (r) { res.push([t, r]); t++; sig(); }).catch(function () { ocupado(false, 'Error de conexión'); });
    };
    sig();
  });

  function comparativa(res) {
    var h = '<h3 style="color:#ffb74d;margin:14px 0 6px;">Comparativa por tamaño (' + \$('s-semanas').value + ' semanas)</h3><div class="tabla"><table><tr><th>Tamaño</th><th>Población</th><th>Felicidad A/M/B</th><th>Total</th><th>Rebelión máx.</th><th>Sublevación</th><th>Tesoro final</th><th>Neto final</th><th>Sem. en negativo</th><th>Crimen</th><th>Corrup.</th><th>Precios</th><th>Durab.</th></tr>';
    res.forEach(function (x) {
      var r = x[1];
      if (r.error) { h += '<tr><td>' + x[0] + '/5</td><td colspan="12" class="mal" style="text-align:left;">' + r.error + '</td></tr>'; return; }
      var F = r.filas;
      var subl = sublevacion(F), u = ultimaGobernada(F, subl);
      var maxReb = Math.max.apply(null, F.map(function (f) { return f.rebelion; }));
      h += '<tr><td>' + x[0] + '/5</td><td>' + fmt(F[0].poblacion) + ' → ' + fmt(u.poblacion) + '</td><td>' + fmt(u.fel_alta) + ' / ' + fmt(u.fel_media) + ' / ' + fmt(u.fel_baja) + '</td><td>' + fmt(u.fel_total) + '</td>'
        + '<td class="' + (maxReb >= 25 ? 'mal' : 'ok') + '">' + fmt(maxReb) + '</td><td class="' + (subl ? 'mal' : '') + '">' + (subl ? 'sem. ' + subl.semana : '—') + '</td>'
        + '<td class="' + (u.tesoro < 0 ? 'mal' : '') + '">' + fmt(u.tesoro) + '</td><td>' + fmt(u.neto) + '</td><td>' + F.filter(function (f) { return f.tesoro < 0; }).length + '</td>'
        + '<td>' + fmt(u.crimen) + '</td><td>' + fmt(u.corrupcion) + '</td><td>' + fmt(u.precios) + '</td><td>' + fmt(u.durabilidad) + '</td></tr>';
    });
    \$('s-salida').innerHTML = h + '</table></div><div class="nota">Pulsa «Simular» con un tamaño concreto para ver sus gráficas semana a semana.</div>';
  }
})();
</script>
HTML;

add_breadcrumb('Simulador de islas');
$page = "<html><head><title>Simulador de islas</title>{$headerinclude}</head><body>{$header}{$contenido}{$footer}</body></html>";
output_page($page);
