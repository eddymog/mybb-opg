<?php
/**
 * Bandas: registro público (sin id), creación (?action=crear) y página de banda (?id=X).
 * Acciones AJAX en op/banda_miembros.php; modelo y privacidad en inc/plugins/lib/bandas.php.
 *
 * Las plantillas (op_banda, op_banda_crear, op_banda_registro) son solo el armazón; el
 * contenido de cada sección y el CSS común ($banda_css) se generan aquí.
 */
define("IN_MYBB", 1);
define('THIS_SCRIPT', 'banda.php');
$templatelist = 'op_banda,op_banda_crear,op_banda_registro';
require_once "./../global.php";
require_once "./functions/op_functions.php";
require_once MYBB_ROOT . "inc/plugins/lib/bandas.php";

banda_schema();
banda_plantillas(array('op_banda', 'op_banda_crear', 'op_banda_registro'));

$uid       = (int)$mybb->user['uid'];
$es_staff  = banda_es_staff($uid);
$banda_id  = (int)$mybb->get_input('id');
$action    = $mybb->get_input('action');
$post_code = generate_post_check();

function banda_boton($texto, $onclick, $color = '#5d4037')
{
    return "<button type='button' class='bnd-btn' style='background:$color;' onclick=\"$onclick\">$texto</button>";
}

function banda_select_identidad($libres, $id_html)
{
    $o = '';
    foreach ($libres as $k => $label) {
        $o .= "<option value='" . (int)$k . "'>" . banda_h($label) . "</option>";
    }
    return "<select id='$id_html' class='bnd-input' style='width:auto;'>$o</select>";
}

/** CSS común a las tres páginas. $acento/$profundo según la facción; $fondo = textura de la cabecera. */
function banda_css($acento, $profundo, $fondo)
{
    return "<style>
  .bnd { width:1000px; background:#17110d; border:2px solid #000; color:#f3e9d8; font-family:InterRegular, Arial, sans-serif; font-size:14px; box-shadow:0 0 30px rgba(0,0,0,.6); }
  .bnd a { color:inherit; }
  .bnd-volver { display:inline-block; margin:0 0 8px; color:#fff; text-decoration:none; font-weight:bold; text-shadow:1px 1px 0 #000; }
  .bnd-hero { position:relative; display:flex; gap:28px; align-items:center; padding:34px 40px 30px;
              background:linear-gradient(180deg, rgba(14,9,6,.55) 0%, rgba(14,9,6,.93) 100%), url('$fondo') center 30% / cover;
              border-bottom:4px solid $acento; }
  .bnd-hero-bandera { width:170px; height:170px; flex:0 0 170px; border:4px solid $acento; border-radius:14px; background:rgba(0,0,0,.55);
                      overflow:hidden; display:flex; align-items:center; justify-content:center; font-size:80px; box-shadow:0 8px 26px rgba(0,0,0,.75); }
  .bnd-hero-bandera img { width:100%; height:100%; object-fit:cover; }
  .bnd-hero-sub { font-family:moonGetHeavy; letter-spacing:2px; color:$acento; font-size:15px; text-shadow:1px 1px 0 #000; }
  .bnd-hero-nombre { font-family:moonGetHeavy; font-size:44px; line-height:1.05; color:#fff; letter-spacing:1px; margin:2px 0 12px;
                     text-shadow:3px 3px 0 $profundo, 0 0 20px rgba(0,0,0,.9); word-break:break-word; }
  .bnd-chips { display:flex; flex-wrap:wrap; gap:8px; }
  .bnd-chip { background:rgba(0,0,0,.6); border:1px solid $acento; color:#fff; padding:5px 12px; border-radius:20px; font-size:13px; }
  .bnd-chip-on { background:#43a047; border-color:#43a047; color:#fff; font-weight:bold; }
  .bnd-tabs { display:flex; background:#0e0a07; border-bottom:1px solid #3b2d21; }
  .bnd-tab { flex:1; text-align:center; padding:13px 4px 11px; font-family:moonGetHeavy; letter-spacing:.5px; font-size:14px; color:#b9a88f; white-space:nowrap;
             cursor:pointer; border-bottom:4px solid transparent; user-select:none; }
  .bnd-tab:hover { color:#fff; background:#1b140f; }
  .bnd-tab.activa { color:#fff; border-bottom-color:$acento; background:#211912; }
  .bnd-seccion { padding:28px 36px 36px; min-height:360px; }
  .bnd-vacio { text-align:center; color:#b9a88f; padding:50px 20px; font-size:15px; line-height:1.7; }
  .bnd-papel { background:#fbf1de; color:#2c1810; border-radius:12px; padding:18px 22px; box-shadow:0 6px 20px rgba(0,0,0,.5); margin-bottom:18px; border-top:5px solid $acento; }
  .bnd-papel h3 { font-family:moonGetHeavy; color:$profundo; margin:0 0 12px; font-size:20px; letter-spacing:1px; font-weight:normal;
                  border-bottom:2px solid rgba(44,24,16,.12); padding-bottom:6px; }
  .bnd-papel a { color:$profundo; font-weight:bold; }
  .bnd-nota { font-size:12px; color:#6d5a48; margin-top:6px; }
  .bnd-portada { display:grid; grid-template-columns:290px 1fr; gap:26px; align-items:start; }
  .bnd-lider { background:#fbf1de; color:#2c1810; border-radius:12px; padding:12px 12px 16px; text-align:center; box-shadow:0 6px 20px rgba(0,0,0,.5); border-top:5px solid $acento; }
  .bnd-lider img { width:100%; height:340px; object-fit:cover; object-position:top; border-radius:8px; display:block; }
  .bnd-lider-nombre { font-family:moonGetHeavy; font-size:22px; letter-spacing:1px; margin:10px 0 6px; }
  .bnd-lider-nombre a, .bnd-lider-nombre span { color:$profundo !important; text-decoration:none; }
  .bnd-rango { display:inline-block; background:$profundo; color:#fff; padding:3px 12px; border-radius:14px; font-size:12px; font-weight:bold; letter-spacing:.5px; }
  .bnd-desc { font-size:14px; line-height:1.6; }
  .bnd-tripu { display:flex; flex-wrap:wrap; gap:10px; }
  .bnd-tripu-item { width:72px; text-align:center; font-size:11px; color:#4a3a2c; line-height:1.2; }
  .bnd-tripu-item img { width:60px; height:60px; border-radius:50%; object-fit:cover; object-position:top; border:3px solid $acento; display:block; margin:0 auto 4px; }
  .bnd-barco-mini { display:flex; gap:14px; align-items:center; }
  .bnd-barco-mini img { width:120px; height:80px; object-fit:cover; border-radius:8px; border:2px solid $acento; }
  .bnd-acciones { text-align:center; }
  .bnd-miembros { display:grid; grid-template-columns:repeat(4, 1fr); gap:18px; }
  .bnd-miembro { background:#fbf1de; color:#2c1810; border-radius:12px; overflow:hidden; text-align:center; box-shadow:0 6px 18px rgba(0,0,0,.5); padding-bottom:12px; }
  .bnd-miembro img { width:100%; height:230px; object-fit:cover; object-position:top; display:block; border-bottom:5px solid $acento; }
  .bnd-miembro.lider img { border-bottom-color:#ffc107; }
  .bnd-miembro-nombre { font-weight:bold; font-size:15px; margin:10px 8px 6px; }
  .bnd-miembro-nombre a, .bnd-miembro-nombre span { color:$profundo !important; }
  .bnd .bnd-cuenta { color:#ffd54f !important; background:#2c1810 !important; }   /* cuenta real de identidades secretas: que no la pisen los colores de nombre */
  .bnd-miembro-fac { font-size:11px; color:#7a6552; margin-top:5px; }
  .bnd-miembro-gest { margin-top:8px; display:flex; flex-wrap:wrap; justify-content:center; gap:4px; padding:0 6px; }
  .bnd-miembro-gest .bnd-btn { font-size:11px; padding:4px 8px; }
  .bnd-barco { display:flex; gap:26px; align-items:flex-start; }
  .bnd-barco-img { width:380px; max-height:300px; object-fit:cover; border-radius:10px; border:3px solid $acento; }
  .bnd-barco-nombre { font-family:moonGetHeavy; font-size:30px; letter-spacing:1px; color:$profundo; line-height:1.1; }
  .bnd-barco-stats { display:grid; grid-template-columns:repeat(2, 1fr); gap:8px; margin-top:12px; }
  .bnd-barco-stat { background:rgba(44,24,16,.07); border-radius:8px; padding:8px 10px; }
  .bnd-barco-stat b { display:block; font-size:20px; color:$profundo; }
  .bnd-btn { border:0; border-radius:6px; padding:7px 14px; color:#fff; font-weight:bold; cursor:pointer; font-size:13px; margin:2px; box-shadow:0 2px 0 rgba(0,0,0,.35); }
  .bnd-btn:hover { filter:brightness(1.12); }
  .bnd-btn:disabled { opacity:.5; cursor:not-allowed; }
  .bnd-input { width:100%; padding:7px 9px; border:1px solid #c9b48f; border-radius:6px; background:#fffaf0; color:#2c1810; font-size:13px; box-sizing:border-box; }
  .bnd-form td { padding:6px 4px; vertical-align:top; }
  .bnd-form td:first-child { width:170px; font-weight:bold; padding-top:12px; }
  .bnd-fila { display:flex; justify-content:space-between; align-items:center; gap:10px; background:rgba(44,24,16,.06); border-radius:8px; padding:7px 10px; margin:5px 0; }
  .bnd-peligro { border-top-color:#c62828; }
  .bnd-msg { margin-top:8px; font-weight:bold; color:#c62828; }
  .bnd-filtros { display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
  .bnd-pills { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:16px; }
  .bnd-pill { padding:6px 14px; border-radius:20px; background:#2a2019; color:#e8dcc8; text-decoration:none; font-weight:bold; font-size:13px; border:2px solid transparent; }
  .bnd-pill:hover, .bnd-pill.activa { color:#fff; text-decoration:none; }
  .bnd-reg { display:grid; grid-template-columns:repeat(2, 1fr); gap:16px; }
  .bnd-reg-card { display:flex; gap:14px; align-items:center; background:#fbf1de; color:#2c1810; border-radius:12px; padding:12px; text-decoration:none;
                  box-shadow:0 6px 18px rgba(0,0,0,.5); border-left:7px solid; transition:transform .12s; }
  .bnd-reg-card:hover { transform:translateY(-2px); text-decoration:none; }
  .bnd-reg-bandera { width:92px; height:92px; flex:0 0 92px; border-radius:10px; overflow:hidden; display:flex; align-items:center; justify-content:center;
                     background:#2a2019; font-size:44px; }
  .bnd-reg-bandera img { width:100%; height:100%; object-fit:cover; }
  .bnd-reg-nombre { font-family:moonGetHeavy; letter-spacing:1px; font-size:20px; line-height:1.1; }
  .bnd-reg-meta { display:flex; flex-wrap:wrap; gap:5px; margin:6px 0 4px; }
  .bnd-reg-chip { background:rgba(44,24,16,.08); border-radius:12px; padding:2px 9px; font-size:12px; color:#4a3a2c; }
  .bnd-reg-lider { font-size:13px; color:#5c4a3a; }
  .bnd-badge { display:inline-block; min-width:18px; padding:1px 6px; border-radius:10px; background:#e53935; color:#fff; font-family:Arial, sans-serif; font-size:11px; font-weight:bold; letter-spacing:0; vertical-align:middle; }
  .bnd-cron { position:relative; padding-left:4px; }
  .bnd-cron-grupo { font-family:moonGetHeavy; letter-spacing:1px; color:$profundo; font-size:16px; margin:18px 0 8px; padding-bottom:4px; border-bottom:2px dashed rgba(44,24,16,.18); }
  .bnd-cron-grupo:first-child { margin-top:0; }
  .bnd-cron-item { display:flex; gap:14px; align-items:flex-start; padding:8px 0 8px 0; border-left:3px solid $acento; margin-left:22px; padding-left:16px; position:relative; }
  .bnd-cron-item:before { content:''; position:absolute; left:-9px; top:16px; width:13px; height:13px; border-radius:50%; background:#fbf1de; border:3px solid $profundo; }
  .bnd-cron-dia { width:46px; flex:0 0 46px; text-align:center; font-size:10px; text-transform:uppercase; color:#7a6552; line-height:1; }
  .bnd-cron-dia b { display:block; font-family:moonGetHeavy; font-size:24px; color:$profundo; font-weight:normal; }
  .bnd-cron-cuerpo { flex:1; min-width:0; }
  .bnd-cron-titulo { font-size:15px; font-weight:bold; text-decoration:none; }
  .bnd-cron-titulo:hover { text-decoration:underline; }
  .bnd-cron-meta { display:flex; flex-wrap:wrap; gap:5px; align-items:center; margin-top:5px; }
  .bnd-cron-quien { font-size:11px; color:#7a6552; }
  .bnd-cron-nota { margin-top:6px; font-style:italic; color:#4a3a2c; background:rgba(44,24,16,.05); border-left:3px solid $acento; padding:5px 10px; border-radius:0 6px 6px 0; }
  .bnd-chat-cab { background:$profundo; color:#fff; padding:10px 16px; font-family:moonGetHeavy; letter-spacing:1px; font-size:16px; }
  .bnd-chat-log { height:430px; overflow-y:auto; padding:14px 16px; background:#f6ead3; }
  .bnd-chat-mas { text-align:center; margin-bottom:8px; }
  .bnd-chat-msg { display:flex; gap:10px; margin-bottom:12px; align-items:flex-start; }
  .bnd-chat-msg img { width:40px; height:40px; border-radius:50%; object-fit:cover; object-position:top; border:2px solid $acento; flex:0 0 40px; }
  .bnd-chat-burbuja { background:#fffaf0; border-radius:4px 12px 12px 12px; padding:7px 12px; box-shadow:0 1px 3px rgba(0,0,0,.15); max-width:78%; word-wrap:break-word; }
  .bnd-chat-msg.propio { flex-direction:row-reverse; }
  .bnd-chat-msg.propio .bnd-chat-burbuja { background:#fde7c2; border-radius:12px 4px 12px 12px; }
  .bnd-chat-autor { font-weight:bold; font-size:12px; color:$profundo; }
  .bnd-chat-autor a { color:$profundo; }
  .bnd-chat-hora { font-size:10px; color:#8d7a66; margin-left:6px; font-weight:normal; }
  .bnd-chat-borrar { cursor:pointer; color:#a1887f; margin-left:6px; font-weight:normal; }
  .bnd-chat-borrar:hover { color:#c62828; }
  .bnd-chat-texto { font-size:13px; line-height:1.45; color:#2c1810; margin-top:2px; }
  .bnd-chat-texto a { color:$profundo; }
  .bnd-chat-form { display:flex; gap:8px; align-items:flex-end; padding:10px 14px; background:#fbf1de; border-top:1px solid #e2d2b4; }
  .bnd-chat-form textarea { resize:none; }
  .bnd-com { background:rgba(44,24,16,.04); border:1px solid #e2d2b4; border-left:5px solid $acento; border-radius:8px; padding:12px 14px; margin-bottom:12px; }
  .bnd-com.fijado { border-left-color:#b8860b; background:rgba(184,134,11,.07); }
  .bnd-com-cab { display:flex; justify-content:space-between; align-items:flex-start; gap:10px; }
  .bnd-com-titulo { font-family:moonGetHeavy; letter-spacing:.5px; font-size:17px; color:$profundo; }
  .bnd-com-cuerpo { margin-top:8px; font-size:14px; line-height:1.55; word-wrap:break-word; }
  .bnd-com-cuerpo img { max-width:100%; }
  .bnd-com-corto { max-height:150px; overflow:hidden; -webkit-mask-image:linear-gradient(180deg,#000 70%,transparent); mask-image:linear-gradient(180deg,#000 70%,transparent); }
  .bnd-com-acc { margin-top:8px; text-align:right; }
  .bnd-com-acc .bnd-btn { font-size:11px; padding:4px 9px; }
  .bnd-com-portada { border-top-color:#b8860b; }
  .bnd-vot { border:1px solid #e2d2b4; border-radius:8px; padding:12px 14px; margin-bottom:12px; background:rgba(44,24,16,.03); }
  .bnd-vot-op { position:relative; border:2px solid #d9c7a5; border-radius:8px; margin:5px 0; overflow:hidden; background:#fffaf0; transition:border-color .15s; }
  .bnd-vot-op[onclick]:hover { border-color:$acento; }
  .bnd-vot-op.mio { border-color:$profundo; }
  .bnd-vot-op.gana { border-color:#b8860b; }
  .bnd-vot-barra { position:absolute; top:0; left:0; bottom:0; background:$acento; opacity:.35; transition:width .4s; }
  .bnd-vot-op.mio .bnd-vot-barra { opacity:.55; }
  .bnd-vot-txt { position:relative; display:flex; justify-content:space-between; gap:10px; padding:7px 12px; font-size:14px; }
  .bnd-vot-txt b { color:$profundo; white-space:nowrap; }
  .bnd-vot-txt { align-items:center; }
  .bnd-vot-der { display:flex; align-items:center; gap:8px; flex-shrink:0; }
  .bnd-vot-avs { display:flex; flex-wrap:wrap; justify-content:flex-end; max-width:320px; }
  .bnd-vot-avs img { width:26px; height:26px; border-radius:50%; object-fit:cover; object-position:top; border:2px solid #fffaf0; margin-left:-7px; box-shadow:0 1px 3px rgba(0,0,0,.35); background:#2c1810; transition:transform .12s; }
  .bnd-vot-avs img:first-child { margin-left:0; }
  .bnd-vot-avs img:hover { transform:scale(1.35); position:relative; z-index:2; }
  .bnd-bs-logo { width:200px; height:40px; cursor:pointer; filter:drop-shadow(2px 2px 3px rgba(0,0,0,.8)); transition:transform .15s; align-self:flex-end; }
  .bnd-bs-logo:hover { transform:scale(1.05); }
  .bnd-modal { display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,.7); z-index:9999; align-items:center; justify-content:center; }
  .bnd-modal.abierto { display:flex; }
  .bnd-modal-caja { width:640px; max-width:94vw; background:#fbf1de; color:#2c1810; border-radius:12px; border-top:5px solid $acento; padding:18px 22px; box-shadow:0 10px 40px rgba(0,0,0,.7); position:relative; }
  .bnd-modal-cerrar { position:absolute; top:8px; right:12px; font-size:22px; cursor:pointer; color:#7a6552; }
  .bnd-bs-player { width:100%; height:330px; background:#000; border-radius:8px; overflow:hidden; display:flex; align-items:center; justify-content:center; color:#bfae96; }
</style>";
}

// ═════════════════════════════════════════════════════════════════════════════
// Crear
// ═════════════════════════════════════════════════════════════════════════════
if (!$banda_id && $action === 'crear') {
    if (!$uid) {
        redirect($mybb->settings['bburl'] . '/op/banda.php');
        exit;
    }
    $libres = banda_identidades_libres($uid);
    $f = banda_ficha_principal($uid);
    list($acento, $profundo, $fondo) = banda_paleta($f ? $f['faccion'] : 'Civil');
    $banda_css = banda_css($acento, $profundo, $fondo);

    if ($libres) {
        $identidad_html = banda_select_identidad($libres, 'bc_identidad')
            . (count($libres) > 1 ? "<div class='bnd-nota'>Con la ficha secreta, la tripulación mostrará a tu personaje secreto como líder; tu cuenta no aparece.</div>" : '');
        $crear_bloqueado = '';
    } else {
        $identidad_html = "<div class='bnd-msg'>Tus personajes ya pertenecen a una tripulación (o no tienes ficha aprobada).</div>";
        $crear_bloqueado = 'disabled';
    }

    eval("\$page = \"" . $templates->get("op_banda_crear") . "\";");
    output_page($page);
    exit;
}

// ═════════════════════════════════════════════════════════════════════════════
// Registro público
// ═════════════════════════════════════════════════════════════════════════════
if (!$banda_id) {
    $f_faccion = trim($mybb->get_input('faccion')) === '' ? '' : banda_faccion_norm($mybb->get_input('faccion'));
    $f_recluta = $mybb->get_input('reclutando') ? 1 : 0;
    $f_buscar  = trim($mybb->get_input('q'));

    $where = '1=1';
    if ($f_recluta) $where .= " AND reclutando='1'";
    if ($f_buscar !== '') $where .= " AND nombre LIKE '%" . $db->escape_string_like($f_buscar) . "%'";

    $conteos = array();
    $q = $db->query("SELECT banda_id, COUNT(*) AS c FROM " . TABLE_PREFIX . "op_banda_miembros GROUP BY banda_id");
    while ($r = $db->fetch_array($q)) $conteos[(int)$r['banda_id']] = (int)$r['c'];

    $tarjetas = '';
    $total = 0;
    $q = $db->simple_select('op_bandas', '*', $where, array('order_by' => 'nombre', 'order_dir' => 'ASC'));
    while ($b = $db->fetch_array($q)) {
        $lider = banda_persona((int)$b['owner_uid'], (int)$b['owner_identidad'], $uid);
        $fac = $lider['faccion'];
        if ($f_faccion !== '' && $fac !== $f_faccion) continue;
        $total++;
        list($ac, $pr) = banda_paleta($fac);
        $bandera = banda_url_imagen($b['bandera']);
        $n = 1 + (isset($conteos[(int)$b['id']]) ? $conteos[(int)$b['id']] : 0);
        $tarjetas .= "<a href='/op/banda.php?id=" . (int)$b['id'] . "' class='bnd-reg-card' style='border-left-color:$ac;'>"
            . "<div class='bnd-reg-bandera' style='border:3px solid $ac;'>" . ($bandera ? "<img src='" . banda_h($bandera) . "' alt='' />" : "🏴") . "</div>"
            . "<div><div class='bnd-reg-nombre' style='color:$pr;'>" . banda_h($b['nombre']) . "</div>"
            . "<div class='bnd-reg-meta'><span class='bnd-reg-chip'>" . banda_h(banda_etiqueta($b)) . "</span><span class='bnd-reg-chip' style='background:$pr;color:#fff;'>" . banda_h(banda_faccion_label($fac)) . "</span>"
            . "<span class='bnd-reg-chip'>👥 $n " . ($n === 1 ? 'miembro' : 'miembros') . "</span>"
            . (!empty($b['reclutando']) ? "<span class='bnd-reg-chip' style='background:#43a047;color:#fff;font-weight:bold;'>Reclutando</span>" : '') . "</div>"
            . "<div class='bnd-reg-lider'>" . banda_h($b['owner_rango'] !== '' ? $b['owner_rango'] : 'Capitán') . ": <b>" . banda_h($lider['nombre']) . "</b></div>"
            . "</div></a>";
    }
    if ($tarjetas === '') {
        $tarjetas = "<div class='bnd-vacio' style='grid-column:1/-1;'>No hay tripulaciones que coincidan con el filtro.</div>";
    }

    // Filtro por facción: pastillas con el color de cada una
    $base_q = ($f_buscar !== '' ? '&q=' . rawurlencode($f_buscar) : '') . ($f_recluta ? '&reclutando=1' : '');
    $pills = "<a class='bnd-pill" . ($f_faccion === '' ? " activa' style='background:#5d4037;border-color:#ffb74d;'" : "'")
        . " href='/op/banda.php" . ($base_q !== '' ? '?' . ltrim($base_q, '&') : '') . "'>Todas</a>";
    foreach (array('Pirata', 'Marina', 'CipherPol', 'Revolucionario', 'Cazadores', 'Civil') as $fo) {
        list($ac, $pr) = banda_paleta($fo);
        $act = ($fo === $f_faccion);
        $pills .= "<a class='bnd-pill" . ($act ? ' activa' : '') . "' style='" . ($act ? "background:$pr;border-color:$ac;" : "border-color:$pr;")
            . "' href='/op/banda.php?faccion=$fo" . banda_h($base_q) . "'>" . banda_h(banda_faccion_label($fo)) . "</a>";
    }
    $faccion_hidden  = banda_h($f_faccion);
    $recluta_checked = $f_recluta ? 'checked' : '';
    $buscar_h        = banda_h($f_buscar);

    // Panel personal
    $mi_panel = '';
    if ($uid) {
        $filas = '';
        $identidades = array(BANDA_ID_PRINCIPAL => 'Personaje principal');
        if (banda_ficha_secreta($uid)) $identidades[BANDA_ID_SECRETA] = 'Ficha secreta';
        foreach ($identidades as $idn => $lbl) {
            $p = banda_persona($uid, $idn, $uid);
            $bid = banda_de($uid, $idn);
            $bb = $bid ? banda_get($bid) : null;
            $filas .= "<div class='bnd-fila'><span><b>$lbl</b> · " . banda_h($p['nombre']) . "</span><span>"
                . ($bb ? "<a href='/op/banda.php?id=$bid'>" . banda_h($bb['nombre']) . " &raquo;</a>" : "<i style='color:#7a6552;'>Sin tripulación</i>")
                . "</span></div>";
        }

        $libres = banda_identidades_libres($uid);
        $q = $db->query("
            SELECT i.id, i.tipo, i.identidad, b.id AS bid, b.nombre
            FROM " . TABLE_PREFIX . "op_banda_invitaciones i
            INNER JOIN " . TABLE_PREFIX . "op_bandas b ON b.id = i.banda_id
            WHERE i.miembro_uid = '$uid'
            ORDER BY i.fecha DESC
        ");
        $pend = '';
        $hay_invitacion = false;
        while ($i = $db->fetch_array($q)) {
            $iid = (int)$i['id'];
            $link = "<a href='/op/banda.php?id=" . (int)$i['bid'] . "'>" . banda_h($i['nombre']) . "</a>";
            if ($i['tipo'] === 'invitacion') {
                $hay_invitacion = true;
                $acc = $libres
                    ? banda_select_identidad($libres, "inv_ident_$iid")
                      . banda_boton('Aceptar', "bandaAccion({action:'aceptar',inv_id:$iid,identidad:document.getElementById('inv_ident_$iid').value},'¡Te has unido!')", '#2e7d32')
                    : "<span style='font-size:12px;color:#7a6552;'>No tienes personajes libres</span>";
                $acc .= banda_boton('Rechazar', "bandaAccion({action:'rechazar',inv_id:$iid})", '#c62828');
                $pend .= "<div class='bnd-fila'><span>📨 Invitación de $link</span><span>$acc</span></div>";
            } else {
                $pend .= "<div class='bnd-fila'><span>⏳ Solicitud enviada a $link (" . ((int)$i['identidad'] === 1 ? 'ficha secreta' : 'principal') . ")</span><span>"
                    . banda_boton('Retirar', "bandaAccion({action:'retirar',inv_id:$iid})", '#6d5a48') . "</span></div>";
            }
        }
        if ($hay_invitacion) {
            $pend .= "<div class='bnd-nota'>Si aceptas una invitación con tu ficha secreta, el líder sabrá qué cuenta la ha aceptado. Para mantenerlo en secreto, recházala y envía una solicitud desde su página.</div>";
        }

        $crear = $libres ? "<div style='margin-top:12px;'><a class='bnd-btn' style='background:#2e7d32;display:inline-block;text-decoration:none;color:#fff;' href='/op/banda.php?action=crear'>➕ Registrar una tripulación</a></div>" : '';
        $mi_panel = "<div class='bnd-papel' style='border-top-color:#ffb74d;'><h3>Tus tripulaciones</h3>$filas$pend$crear</div>";
    }

    list($acento, $profundo, $fondo) = banda_paleta($f_faccion !== '' ? $f_faccion : 'Civil');
    if ($f_faccion === '') { $acento = '#ffb74d'; $profundo = '#5d3a00'; }
    $banda_css = banda_css($acento, $profundo, $fondo);
    eval("\$page = \"" . $templates->get("op_banda_registro") . "\";");
    output_page($page);
    exit;
}

// ═════════════════════════════════════════════════════════════════════════════
// Página de banda
// ═════════════════════════════════════════════════════════════════════════════
$banda = banda_get($banda_id);
if (!$banda) {
    redirect($mybb->settings['bburl'] . '/op/banda.php');
    exit;
}

$owner_uid = (int)$banda['owner_uid'];
$relacion  = banda_relacion($banda, $uid);
$es_lider  = ($uid && $uid === $owner_uid) || $es_staff;
$miembros  = banda_miembros($banda, $uid);
$lider     = $miembros[0]['persona'];
$faccion   = $lider['faccion'];
list($acento, $profundo, $fondo) = banda_paleta($faccion);
$banda_css = banda_css($acento, $profundo, $fondo);
$flota     = banda_flota($banda, $uid);

$banda_nombre_h = banda_h($banda['nombre']);
$banda_total    = count($miembros);
$bandera        = banda_url_imagen($banda['bandera']);

// ── Cabecera ─────────────────────────────────────────────────────────────────
$hero_bandera = $bandera ? "<img src='" . banda_h($bandera) . "' alt='' />" : "🏴";
$hero_sub     = banda_h(mb_strtoupper(banda_etiqueta($banda) . ' · ' . banda_faccion_label($faccion)));
$banda_etiqueta_h = banda_h(banda_etiqueta($banda));
// Nombre seguro dentro de un onclick="...('...')": JSON (comillas dobles escapadas como \u0022) sin las comillas exteriores, y luego HTML.
$banda_nombre_js = banda_h(str_replace("'", "\\'", trim(json_encode($banda['nombre'], JSON_UNESCAPED_UNICODE | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), '"')));
$hero_chips   = "<span class='bnd-chip'>👥 $banda_total " . ($banda_total === 1 ? 'miembro' : 'miembros') . "</span>"
    . "<span class='bnd-chip'>📅 Fundada el " . my_date($mybb->settings['dateformat'], (int)$banda['fecha']) . "</span>"
    . ($flota ? "<span class='bnd-chip'>⛵ " . count($flota) . (count($flota) === 1 ? ' barco' : ' barcos') . "</span>" : '')
    . (!empty($banda['reclutando']) ? "<span class='bnd-chip bnd-chip-on'>Reclutando</span>" : '');

// ── PORTADA ──────────────────────────────────────────────────────────────────
$acciones = '';
if ($relacion === 'miembro') {
    $acciones = banda_boton('Abandonar', "if(confirm('¿Seguro que quieres irte de " . $banda_nombre_js . "?'))bandaAccion({action:'abandonar'},'Te has ido de " . $banda_nombre_js . ".')", '#c62828');
} elseif ($relacion === '' && $uid) {
    $pendiente = $db->fetch_array($db->simple_select('op_banda_invitaciones', 'id, tipo', "banda_id='$banda_id' AND miembro_uid='$uid'"));
    $libres = banda_identidades_libres($uid);
    if ($pendiente) {
        $acciones = $pendiente['tipo'] === 'solicitud'
            ? "<span style='margin-right:8px;'>⏳ Solicitud enviada al líder.</span>" . banda_boton('Retirar', "bandaAccion({action:'retirar',inv_id:" . (int)$pendiente['id'] . "})", '#6d5a48')
            : "📨 Tienes una invitación pendiente aquí: acéptala desde el <a href='/op/banda.php'>registro de tripulaciones</a>.";
    } elseif ($libres) {
        $acciones = "<span style='margin-right:6px;'>Unirse como</span>" . banda_select_identidad($libres, 'sol_identidad')
            . banda_boton('Solicitar unirse', "bandaAccion({action:'solicitar',identidad:document.getElementById('sol_identidad').value},'Solicitud enviada al líder.')", '#2e7d32');
    }
}

$desc = trim((string)$banda['descripcion']) !== ''
    ? nl2br(banda_h($banda['descripcion']))
    : "<i style='color:#7a6552;'>Todavía no hay ninguna historia escrita.</i>";

$tripu_mini = '';
foreach ($miembros as $m) {
    $tripu_mini .= "<div class='bnd-tripu-item'><img src='" . banda_h($m['persona']['avatar']) . "' alt='' />" . banda_h($m['persona']['nombre']) . "</div>";
}

$barco_mini = '';
if ($flota) {
    $barco_mini = "<div class='bnd-papel'><h3>Flota</h3>";
    foreach (array_slice($flota, 0, 3) as $fb) {
        $barco_mini .= "<div class='bnd-barco-mini' style='margin-bottom:8px;'>"
            . ($fb['imagen'] ? "<img src='" . banda_h($fb['imagen']) . "' alt='' />" : '')
            . "<div><b style='font-size:16px;'>" . banda_h($fb['nombre_visible']) . "</b><div class='bnd-nota'>" . banda_h($fb['nombre'])
            . ((int)$fb['tier'] ? ' · Tier ' . (int)$fb['tier'] : '') . " · de " . banda_h($fb['dueno']['nombre']) . "</div></div></div>";
    }
    $barco_mini .= "<div class='bnd-nota'><a href='#barco' onclick=\"clickPestanaBanda('barco');return false;\">"
        . (count($flota) > 3 ? 'Ver los ' . count($flota) . ' barcos' : 'Ver la flota') . " &raquo;</a></div></div>";
}

$portada_html = "<div class='bnd-portada'>"
    . "<div class='bnd-lider'><img src='" . banda_h($lider['avatar']) . "' alt='' />"
    . "<div class='bnd-lider-nombre'>" . banda_persona_html($lider, '') . "</div>"
    . "<span class='bnd-rango'>👑 " . banda_h($miembros[0]['rango']) . "</span></div>"
    . "<div>"
    . '%%ULTIMO_COMUNICADO%%'
    . "<div class='bnd-papel'><h3>Historia</h3><div class='bnd-desc'>$desc</div></div>"
    . "<div class='bnd-papel'><h3>Tripulación</h3><div class='bnd-tripu'>$tripu_mini</div>"
    . "<div class='bnd-nota'><a href='#miembros' onclick=\"clickPestanaBanda('miembros');return false;\">Ver todos los miembros &raquo;</a></div></div>"
    . $barco_mini
    . ($acciones !== '' ? "<div class='bnd-papel bnd-acciones'>$acciones</div>" : '')
    . "<div class='bnd-nota' style='color:#b9a88f;'>BBCode para mostrarla en un post: <code style='color:$acento;'>[banda=$banda_id]</code></div>"
    . "</div></div>";

// ── MIEMBROS ─────────────────────────────────────────────────────────────────
$miembros_html = '';
foreach ($miembros as $m) {
    $p = $m['persona'];
    $mid = (int)$m['miembro_id'];
    $gest = '';
    if ($es_lider && !$m['lider']) {
        $nombre_js = banda_h(addslashes($p['nombre']));
        $gest = "<div class='bnd-miembro-gest'>"
            . banda_boton('Rango', "bandaRango($mid,'" . banda_h(addslashes($m['rango'])) . "')", '#1565c0')
            . banda_boton('Ceder mando', "if(confirm('¿Ceder el liderazgo a $nombre_js? Pasarás a ser miembro.'))bandaAccion({action:'ceder',miembro_id:$mid},'Liderazgo cedido.')", '#6a1b9a')
            . banda_boton('Expulsar', "if(confirm('¿Expulsar a $nombre_js?'))bandaAccion({action:'expulsar',miembro_id:$mid})", '#c62828')
            . "</div>";
    }
    $miembros_html .= "<div class='bnd-miembro" . ($m['lider'] ? ' lider' : '') . "'" . ($es_lider && !$m['lider'] ? " data-mid='$mid'" : '') . ">"
        . "<img src='" . banda_h($p['avatar']) . "' alt='' draggable='false' />"
        . "<div class='bnd-miembro-nombre'>" . banda_persona_html($p, '') . "</div>"
        . "<span class='bnd-rango'" . ($m['lider'] ? " style='background:#b8860b;'" : '') . ">" . ($m['lider'] ? '👑 ' : '') . banda_h($m['rango']) . "</span>"
        . "<div class='bnd-miembro-fac'>" . banda_h(banda_faccion_label($p['faccion'])) . "</div>"
        . $gest . "</div>";
}
if ($es_lider && $banda_total > 2) {
    // El líder (y el staff) puede reordenar a los miembros arrastrándolos; el líder queda siempre el primero
    $orden_v = (int)@filemtime(MYBB_ROOT . 'jscripts/banda_orden.js');
    $miembros_html = "<div class='bnd-nota' style='margin-bottom:10px;'>✋ Mantén pulsado un miembro y arrástralo para cambiar su posición; luego pulsa «Guardar orden».</div>"
        . "<div id='bnd-orden-barra' class='bnd-orden-barra' style='display:none;'><span>Has cambiado el orden de los miembros.</span> "
        . "<span><button type='button' class='bnd-btn' id='bnd-orden-guardar' style='background:#2e7d32;'>💾 Guardar orden</button> "
        . "<button type='button' class='bnd-btn' id='bnd-orden-deshacer' style='background:#6d4c41;'>↺ Deshacer</button></span></div>"
        . "<div class='bnd-miembros' data-ordenable='1'>$miembros_html</div>"
        . "<script src='/jscripts/banda_orden.js?v=$orden_v'></script>";
} else {
    $miembros_html = "<div class='bnd-miembros'>$miembros_html</div>";
}

// ── FLOTA (cualquier número de barcos de los miembros) ───────────────────────
$barco_html = '';
foreach ($flota as $fb) {
    $fo = (int)$fb['owner_uid'];
    $acceso = ($uid === $fo) || $es_staff
        || ($uid && $db->fetch_array($db->simple_select('op_barco_tripulacion', 'id',
            "barco_id='" . $db->escape_string($fb['objeto_id']) . "' AND owner_uid='$fo' AND miembro_uid='$uid'")));
    $stats = '';
    foreach (array(array('❤️ Vitalidad', $fb['vitalidad']), array('🛡️ Resistencia', $fb['resistencia']),
                   array('💨 Velocidad', $fb['velocidad']), array('👥 Espacios', $fb['espacios'])) as $s) {
        $stats .= "<div class='bnd-barco-stat'>{$s[0]}<b>" . (int)$s[1] . "</b></div>";
    }
    $quitar = ($es_lider || $uid === $fo)
        ? banda_boton('Quitar de la flota', "if(confirm('¿Quitar este barco de la flota? El barco sigue siendo de su dueño.'))bandaAccion({action:'barco_quitar',barco_id:'" . banda_h(addslashes($fb['objeto_id'])) . "',dueno:$fo},'Barco quitado.')", '#8e2a2a')
        : '';
    $barco_html .= "<div class='bnd-papel'><div class='bnd-barco'>"
        . ($fb['imagen'] ? "<img src='" . banda_h($fb['imagen']) . "' class='bnd-barco-img' alt='' />" : '')
        . "<div style='flex:1;'><div class='bnd-barco-nombre'>" . banda_h($fb['nombre_visible']) . "</div>"
        . "<div class='bnd-nota'>" . banda_h($fb['nombre']) . ((int)$fb['tier'] ? ' · Tier ' . (int)$fb['tier'] : '') . " · Dueño: " . banda_persona_html($fb['dueno'], '') . "</div>"
        . "<div class='bnd-barco-stats'>$stats</div>"
        . "<div class='bnd-nota' style='margin-top:12px;'>Código para posts: <code>[barco=" . banda_h($fb['objeto_id']) . "]</code></div>"
        . "<div style='margin-top:12px;'>"
        . ($acceso ? "<a class='bnd-btn' href='" . banda_h($fb['url']) . "' style='background:$profundo;display:inline-block;color:#fff;text-decoration:none;'>⛵ Abrir el barco</a> " : '')
        . $quitar . "</div>"
        . "</div></div></div>";
}
if ($barco_html === '') {
    $barco_html = "<div class='bnd-vacio'>⛵ La flota está vacía.</div>";
}
// Añadir barcos: cada miembro los suyos (con su personaje principal); el líder y el staff, los de cualquiera
$flota_ident = banda_identidad_en($banda, $uid);
if ($es_lider || $flota_ident === BANDA_ID_PRINCIPAL) {
    $opts = '';
    foreach (banda_barcos_vinculables($banda, $uid, $es_lider) as $vb) {
        $opts .= "<option value='" . banda_h($vb['owner_uid'] . '|' . $vb['barco_id']) . "'>" . banda_h($vb['nombre'])
            . ($es_lider ? ' — de ' . banda_h($vb['dueno']) : '') . "</option>";
    }
    $barco_html = "<div class='bnd-papel'><h3>Añadir a la flota</h3>"
        . ($opts !== ''
            ? "<div class='bnd-filtros'><select id='f_barco' class='bnd-input' style='width:auto;min-width:320px;'>$opts</select>"
              . banda_boton('Añadir', "var v=document.getElementById('f_barco').value.split('|');bandaAccion({action:'barco_vincular',dueno:v[0],barco_id:v.slice(1).join('|')},'Barco añadido a la flota.')", '#1565c0') . "</div>"
            : "<div class='bnd-nota'>" . ($es_lider ? 'Ningún miembro tiene barcos sin añadir.' : 'No tienes barcos sin añadir.') . "</div>")
        . "<div class='bnd-nota'>" . ($es_lider ? 'Puedes añadir los barcos de cualquier miembro.' : 'Puedes añadir tus propios barcos.')
        . " Los barcos de quien está con su ficha secreta no pueden entrar: su página mostraría la cuenta del dueño.</div></div>"
        . $barco_html;
} elseif ($flota_ident === BANDA_ID_SECRETA) {
    $barco_html = "<div class='bnd-nota' style='margin-bottom:10px;'>Estás con tu ficha secreta: tus barcos no pueden entrar en la flota (su página mostraría tu cuenta).</div>" . $barco_html;
}

// ── CRÓNICA (pública; añadir/sugerencias solo miembros) ──────────────────────
$mi_identidad = banda_identidad_en($banda, $uid);
$es_de_banda  = ($mi_identidad !== null);
$estaciones   = array('Primavera', 'Verano', 'Otoño', 'Invierno');
$iconos_est   = array('🌸', '☀️', '🍂', '❄️');

$cronica_items = '';
$ultimo_grupo  = null;
$temas = banda_temas($banda, $uid);
foreach ($temas as $t) {
    $fj = $t['fecha_juego'];
    $grupo = $fj ? ($fj[0] . '-' . $fj[1]) : 'sin';
    if ($grupo !== $ultimo_grupo) {
        $cronica_items .= "<div class='bnd-cron-grupo'>"
            . ($fj ? $iconos_est[$fj[1]] . ' ' . $estaciones[$fj[1]] . ' del año ' . $fj[0] : '📜 Sin fecha de juego') . "</div>";
        $ultimo_grupo = $grupo;
    }
    $tipo = banda_tipo_tema($t['prefix']);
    $quitar = (($uid && (int)$t['add_uid'] === $uid) || $es_lider)
        ? banda_boton('✕', "if(confirm('¿Quitar este tema de la crónica?'))bandaAccion({action:'tema_quitar',tema_id:" . (int)$t['bt_id'] . "})", '#8d6e63')
        : '';
    $cronica_items .= "<div class='bnd-cron-item'>"
        . "<div class='bnd-cron-dia'>" . ($fj ? "<b>" . $fj[2] . "</b>día" : "<b>—</b>") . "</div>"
        . "<div class='bnd-cron-cuerpo'>"
        . "<a class='bnd-cron-titulo' href='/showthread.php?tid=" . (int)$t['tid'] . "'>" . banda_h($t['subject']) . "</a>"
        . "<div class='bnd-cron-meta'>"
        . ($tipo !== '' ? "<span class='bnd-reg-chip' style='background:$profundo;color:#fff;'>" . banda_h($tipo) . "</span>" : '')
        . ((string)$t['closed'] === '1' ? "<span class='bnd-reg-chip'>🔒 Cerrado</span>" : "<span class='bnd-reg-chip' style='background:#43a047;color:#fff;'>En curso</span>")
        . "<span class='bnd-reg-chip'>💬 " . ((int)$t['replies'] + 1) . "</span>"
        . "<span class='bnd-cron-quien'>Añadido por " . banda_h($t['quien']['nombre']) . "</span></div>"
        . ($t['nota'] !== '' ? "<div class='bnd-cron-nota'>" . banda_h($t['nota']) . "</div>" : '')
        . "</div>$quitar</div>";
}
if ($cronica_items === '') {
    $cronica_items = "<div class='bnd-vacio' style='padding:30px;color:#7a6552;'>📜 La crónica está en blanco.<br>"
        . ($es_de_banda ? "Añade los temas que habéis vivido juntos para que quede constancia de vuestras andanzas." : "Sus miembros todavía no han registrado ninguna aventura.") . "</div>";
}

$cronica_form = '';
if ($es_de_banda || $es_staff) {
    $sug_html = '';
    foreach (banda_temas_sugeridos($banda, $miembros) as $s) {
        $fj = banda_fecha_tema($s['year'], $s['estacion'], $s['day']);
        $sug_html .= "<div class='bnd-fila'><span><a href='/showthread.php?tid=" . (int)$s['tid'] . "'>" . banda_h($s['subject']) . "</a>"
            . " <span class='bnd-nota'>" . ($fj ? $fj[2] . ' de ' . $estaciones[$fj[1]] . ', ' . $fj[0] : 'sin fecha') . " · " . (int)$s['n'] . " miembros</span></span>"
            . banda_boton('➕ Añadir', "bandaAccion({action:'tema_anadir',tid:" . (int)$s['tid'] . "})", '#2e7d32') . "</div>";
    }
    $cronica_form = "<div class='bnd-papel'><h3>Añadir a la crónica</h3>"
        . "<div class='bnd-filtros'><input type='text' id='cr_tema' class='bnd-input' style='flex:1;min-width:260px;' placeholder='Enlace del tema o su número (tid)' />"
        . "<input type='text' id='cr_nota' class='bnd-input' style='flex:1;min-width:200px;' maxlength='255' placeholder='Nota (opcional): «El día que conocimos a...»' />"
        . banda_boton('Añadir tema', "bandaAnadirTema()", '#2e7d32') . "</div>"
        . ($sug_html !== '' ? "<div style='margin-top:14px;'><b>Sugerencias</b> <span class='bnd-nota'>— temas de rol donde habéis coincidido varios miembros con vuestro personaje principal</span>$sug_html</div>" : '')
        . "</div>";
}
$cronica_html = $cronica_form . "<div class='bnd-papel'><h3>Crónica</h3><div class='bnd-cron'>$cronica_items</div></div>";
$banda_temas_total = count($temas);

// ── COMUNICADOS DEL CAPITÁN (públicos para todos; internos solo miembros) ────
$ve_internos = $es_de_banda || $es_staff;
$comunicados = banda_comunicados($banda, $ve_internos);
$com_items = '';
foreach ($comunicados as $c) {
    $cid = (int)$c['id'];
    $autor = banda_persona((int)$c['uid'], (int)$c['identidad'], $uid);
    $etq = (!empty($c['fijado']) ? "<span class='bnd-reg-chip' style='background:#b8860b;color:#fff;'>📌 Fijado</span>" : '')
        . (!empty($c['publico']) ? "<span class='bnd-reg-chip'>🌐 Público</span>" : "<span class='bnd-reg-chip' style='background:$profundo;color:#fff;'>🔒 Interno</span>");
    $acc = $es_lider
        ? "<div class='bnd-com-acc'>"
          . banda_boton(!empty($c['fijado']) ? 'Desfijar' : 'Fijar', "bandaAccion({action:'com_fijar',comunicado_id:$cid})", '#8d6e63')
          . banda_boton(!empty($c['publico']) ? 'Hacer interno' : 'Hacer público', "bandaAccion({action:'com_publico',comunicado_id:$cid})", '#5d4037')
          . banda_boton('Borrar', "if(confirm('¿Borrar este comunicado?'))bandaAccion({action:'com_borrar',comunicado_id:$cid})", '#c62828')
          . "</div>"
        : '';
    $com_items .= "<div class='bnd-com" . (!empty($c['fijado']) ? ' fijado' : '') . "'>"
        . "<div class='bnd-com-cab'><div><div class='bnd-com-titulo'>📣 " . banda_h($c['titulo']) . "</div>"
        . "<div class='bnd-nota' style='margin-top:2px;'>" . banda_h($autor['nombre']) . " · " . my_date('relative', (int)$c['fecha']) . "</div></div>"
        . "<div class='bnd-reg-meta' style='margin:0;'>$etq</div></div>"
        . "<div class='bnd-com-cuerpo'>" . banda_bbcode($c['contenido']) . "</div>$acc</div>";
}
if ($com_items === '') {
    $com_items = "<div class='bnd-vacio' style='padding:30px;color:#7a6552;'>📣 " . ($ve_internos ? 'El capitán todavía no ha dado ningún comunicado.' : 'No hay comunicados públicos.') . "</div>";
}
$com_form = '';
if ($es_lider) {
    $com_form = "<div class='bnd-papel'><h3>Nuevo comunicado</h3>"
        . "<input type='text' id='com_titulo' class='bnd-input' maxlength='150' placeholder='Título: «Zarpamos al amanecer»' />"
        . "<textarea id='com_contenido' class='bnd-input' rows='6' style='margin-top:8px;' placeholder='Texto del comunicado. Admite BBCode: [b], [i], [url], [img]...'></textarea>"
        . "<div class='bnd-filtros' style='margin-top:8px;justify-content:space-between;'>"
        . "<span><label style='margin-right:14px;'><input type='checkbox' id='com_publico' /> Público (lo ve cualquiera)</label>"
        . "<label><input type='checkbox' id='com_fijado' /> Fijar arriba</label></span>"
        . banda_boton('📣 Publicar', "bandaComunicado()", $profundo) . "</div></div>";
}
$comunicados_html = $com_form . "<div class='bnd-papel'><h3>Comunicados del capitán</h3>$com_items</div>";

// Último comunicado visible, destacado en la portada
$ultimo_com_html = '';
if ($comunicados) {
    $c = $comunicados[0];
    $ultimo_com_html = "<div class='bnd-papel bnd-com-portada'><h3>📣 " . (!empty($c['fijado']) ? 'Comunicado fijado' : 'Último comunicado') . "</h3>"
        . "<div class='bnd-com-titulo'>" . banda_h($c['titulo']) . "</div>"
        . "<div class='bnd-com-cuerpo bnd-com-corto'>" . banda_bbcode($c['contenido']) . "</div>"
        . "<div class='bnd-nota'><a href='#comunicados' onclick=\"clickPestanaBanda('comunicados');return false;\">Ver todos los comunicados &raquo;</a></div></div>";
}

$portada_html = str_replace('%%ULTIMO_COMUNICADO%%', $ultimo_com_html, $portada_html);

// ── VOTACIONES (solo miembros y staff) ───────────────────────────────────────
$pestana_votaciones = '';
$votaciones_html = '';
$votaciones_abiertas = 0;
if ($es_de_banda || $es_staff) {
    $vot_items = '';
    // Identidad actual de cada miembro en la banda (manda sobre la guardada en el voto)
    $ident_actual = array();
    foreach ($miembros as $m) $ident_actual[(int)$m['uid']] = (int)$m['identidad'];
    $personas_voto = array();
    foreach (banda_votaciones($banda, $uid) as $v) {
        $vid = (int)$v['id'];
        if ($v['abierta']) $votaciones_abiertas++;
        $max = $v['total'] ? max($v['recuento']) : 0;
        $filas = '';
        foreach ($v['opciones'] as $i => $op) {
            $n = $v['recuento'][$i];
            $pct = $v['total'] ? round($n * 100 / $v['total']) : 0;
            $mio = ($v['mi_voto'] === $i);
            $gana = (!$v['abierta'] && $v['total'] && $n === $max);
            $click = ($v['abierta'] && $es_de_banda) ? " onclick=\"bandaAccion({action:'vot_votar',votacion_id:$vid,opcion:$i})\" style='cursor:pointer;'" : '';
            $avatares = '';
            foreach ($v['votantes'][$i] as $vt) {
                $idn = isset($ident_actual[$vt['uid']]) ? $ident_actual[$vt['uid']] : $vt['identidad'];
                $k = $vt['uid'] . '-' . $idn;
                if (!isset($personas_voto[$k])) $personas_voto[$k] = banda_persona($vt['uid'], $idn, $uid);
                $pv = $personas_voto[$k];
                $avatares .= "<img src='" . banda_h($pv['avatar']) . "' alt='' title='" . banda_h($pv['nombre']) . "' />";
            }
            $filas .= "<div class='bnd-vot-op" . ($mio ? ' mio' : '') . ($gana ? ' gana' : '') . "'$click title='" . ($click ? 'Votar esta opción' : '') . "'>"
                . "<div class='bnd-vot-barra' style='width:$pct%;'></div>"
                . "<div class='bnd-vot-txt'><span>" . ($mio ? '✔ ' : '') . ($gana ? '🏆 ' : '') . banda_h($op) . "</span>"
                . "<span class='bnd-vot-der'>" . ($avatares !== '' ? "<span class='bnd-vot-avs'>$avatares</span>" : '') . "<b>$n · $pct%</b></span></div></div>";
        }
        $creador = banda_persona((int)$v['uid'], (int)$v['identidad'], $uid);
        $estado = $v['abierta']
            ? "<span class='bnd-reg-chip' style='background:#43a047;color:#fff;'>Abierta</span>" . ((int)$v['cierre'] ? "<span class='bnd-nota' style='margin:0;'>Cierra el " . my_date('normal', (int)$v['cierre']) . "</span>" : '')
            : "<span class='bnd-reg-chip'>🔒 Cerrada</span>";
        $puede = ($uid && (int)$v['uid'] === $uid) || $es_lider;
        $acc = $puede
            ? ($v['abierta'] ? banda_boton('Cerrar', "if(confirm('¿Cerrar la votación?'))bandaAccion({action:'vot_cerrar',votacion_id:$vid})", '#8d6e63') : '')
              . banda_boton('Borrar', "if(confirm('¿Borrar la votación y sus votos?'))bandaAccion({action:'vot_borrar',votacion_id:$vid})", '#c62828')
            : '';
        $vot_items .= "<div class='bnd-vot'>"
            . "<div class='bnd-com-cab'><div class='bnd-com-titulo'>🗳️ " . banda_h($v['pregunta']) . "</div><div class='bnd-reg-meta' style='margin:0;align-items:center;'>$estado</div></div>"
            . "<div class='bnd-nota' style='margin:2px 0 8px;'>Propuesta por " . banda_h($creador['nombre']) . " · " . (int)$v['total'] . " " . ((int)$v['total'] === 1 ? 'voto' : 'votos') . " de $banda_total miembros"
            . ($v['abierta'] && $es_de_banda ? ($v['mi_voto'] >= 0 ? ' · Puedes cambiar tu voto pulsando otra opción' : ' · Pulsa una opción para votar') : '') . "</div>"
            . $filas . ($acc !== '' ? "<div class='bnd-com-acc'>$acc</div>" : '') . "</div>";
    }
    if ($vot_items === '') {
        $vot_items = "<div class='bnd-vacio' style='padding:30px;color:#7a6552;'>🗳️ No hay votaciones. ¿Rumbo, botín, nuevo nombre? Propón la primera.</div>";
    }
    $vot_form = $es_de_banda
        ? "<div class='bnd-papel'><h3>Proponer votación</h3>"
          . "<input type='text' id='vot_pregunta' class='bnd-input' maxlength='255' placeholder='Pregunta: «¿Hacia qué isla zarpamos?»' />"
          . "<div id='vot_opciones' style='display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-top:8px;'>"
          . "<input type='text' class='bnd-input vot-op' maxlength='100' placeholder='Opción 1' />"
          . "<input type='text' class='bnd-input vot-op' maxlength='100' placeholder='Opción 2' /></div>"
          . "<div class='bnd-filtros' style='margin-top:8px;justify-content:space-between;'>"
          . "<span>" . banda_boton('+ Opción', "bandaVotOpcion()", '#8d6e63')
          . " <label style='margin-left:10px;'>Cierra en <select id='vot_dias' class='bnd-input' style='width:auto;'>"
          . "<option value='0'>sin fecha</option><option value='1'>1 día</option><option value='3'>3 días</option><option value='7' selected>7 días</option><option value='14'>14 días</option><option value='30'>30 días</option></select></label></span>"
          . banda_boton('🗳️ Proponer', "bandaVotCrear()", $profundo) . "</div></div>"
        : '';
    $votaciones_html = "<div id='banda-votaciones' class='bnd-seccion' style='display:none;'>$vot_form<div class='bnd-papel'><h3>Votaciones</h3>$vot_items</div></div>";
    $pestana_votaciones = "<div class='bnd-tab' id='bpestana_votaciones' onclick=\"clickPestanaBanda('votaciones');\">VOTACIONES"
        . ($votaciones_abiertas ? " <span class='bnd-badge'>$votaciones_abiertas</span>" : '') . "</div>";
}

// ── BANDA SONORA (mismo reproductor que la ficha: jscripts/ficha/bandaSonora.js) ──
$banda_sonora_js = json_encode((string)$banda['banda_sonora'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
$bs_version = @filemtime(MYBB_ROOT . 'jscripts/ficha/bandaSonora.js') ?: 1;
$bs_boton = ($banda['banda_sonora'] !== '' || $es_lider)
    ? "<img class='bnd-bs-logo' src='/images/op/uploads/BandaSonora_One_Piece_Gaiden_Foro_Rol.webp' alt='Banda sonora' title='Banda sonora' onclick='bandaBsAbrir()' />"
    : '';
$bs_editor = $es_lider
    ? "<div style='margin-top:12px;border-top:1px solid #e2d2b4;padding-top:10px;'><b>Cambiar la canción</b> <span class='bnd-nota'>(solo el líder)</span>"
      . "<div class='bnd-filtros' style='margin-top:6px;'><input type='text' id='bs_url' class='bnd-input' style='flex:1;' placeholder='https://www.youtube.com/watch?v=...' value='" . banda_h($banda['banda_sonora']) . "' />"
      . banda_boton('Probar', "bandaBsProbar()", '#8d6e63') . banda_boton('Guardar', "bandaBsGuardar()", '#2e7d32') . "</div>"
      . "<div class='bnd-nota'>Déjalo vacío y guarda para quitar la banda sonora.</div></div>"
    : '';

// ── CHAT (solo miembros y staff) ─────────────────────────────────────────────
$pestana_chat = '';
$chat_html = '';
if ($es_de_banda || $es_staff) {
    $pestana_chat = "<div class='bnd-tab' id='bpestana_chat' onclick=\"clickPestanaBanda('chat');\">CHAT <span id='bnd-chat-badge' class='bnd-badge' style='display:none;'></span></div>";
    $ultimo_chat = $db->fetch_array($db->simple_select('op_banda_chat', 'MAX(id) AS m', "banda_id='$banda_id'"));
    $chat_ultimo_id = (int)($ultimo_chat ? $ultimo_chat['m'] : 0);
    $chat_html = "<div id='banda-chat' class='bnd-seccion' style='display:none;'>"
        . "<div class='bnd-papel' style='padding:0;overflow:hidden;'>"
        . "<div class='bnd-chat-cab'>💬 Chat privado <span class='bnd-nota' style='color:#e8dcc8;margin:0;'>— solo lo ven sus miembros</span></div>"
        . "<div id='bnd-chat-log' class='bnd-chat-log'><div class='bnd-nota' style='text-align:center;'>Cargando mensajes…</div></div>"
        . ($es_de_banda
            ? "<div class='bnd-chat-form'><textarea id='bnd-chat-input' class='bnd-input' rows='2' maxlength='1000' placeholder='Escribe al resto… (Enter envía, Mayús+Enter salto de línea)'></textarea>"
              . banda_boton('Enviar', "bandaChatEnviar()", $profundo) . "</div>"
            : "<div class='bnd-chat-form bnd-nota'>Estás viendo el chat como staff; no puedes escribir.</div>")
        . "</div></div>";
} else {
    $chat_ultimo_id = 0;
}

// ── GESTIÓN (líder / staff) ──────────────────────────────────────────────────
$gestion_html = '';
$pestana_gestion = '';
if ($es_lider) {
    $pestana_gestion = "<div class='bnd-tab' id='bpestana_gestion' onclick=\"clickPestanaBanda('gestion');\">GESTIÓN</div>";


    $pend_html = '';
    $q = $db->simple_select('op_banda_invitaciones', '*', "banda_id='$banda_id'", array('order_by' => 'fecha', 'order_dir' => 'DESC'));
    while ($i = $db->fetch_array($q)) {
        $iid = (int)$i['id'];
        if ($i['tipo'] === 'solicitud') {
            $p = banda_persona((int)$i['miembro_uid'], (int)$i['identidad'], $uid);
            $pend_html .= "<div class='bnd-fila'><span>🙋 Solicitud de " . banda_persona_html($p, '') . "</span><span>"
                . banda_boton('Aceptar', "bandaAccion({action:'aceptar_solicitud',inv_id:$iid})", '#2e7d32')
                . banda_boton('Rechazar', "bandaAccion({action:'rechazar_solicitud',inv_id:$iid})", '#c62828') . "</span></div>";
        } else {
            $u = $db->fetch_array($db->simple_select('users', 'username', "uid='" . (int)$i['miembro_uid'] . "'"));
            $pend_html .= "<div class='bnd-fila'><span>📨 Invitación enviada a <b>" . banda_h($u ? $u['username'] : 'UID ' . (int)$i['miembro_uid']) . "</b></span><span>"
                . banda_boton('Cancelar', "bandaAccion({action:'cancelar_invitacion',inv_id:$iid})", '#6d5a48') . "</span></div>";
        }
    }
    if ($pend_html === '') $pend_html = "<div class='bnd-nota'>Sin invitaciones ni solicitudes pendientes.</div>";

    $g_nombre  = banda_h($banda['nombre']);
    $g_desc    = banda_h($banda['descripcion']);
    $g_bandera = banda_h($banda['bandera']);
    $g_rango   = banda_h($banda['owner_rango']);
    $g_recluta = !empty($banda['reclutando']) ? 'checked' : '';

    $gestion_html = "<div id='banda-gestion' class='bnd-seccion' style='display:none;'>"
        . "<div class='bnd-papel'><h3>Datos</h3><table class='bnd-form' style='width:100%;'>"
        . "<tr><td>Nombre</td><td><input type='text' id='g_nombre' class='bnd-input' maxlength='100' value='$g_nombre' /></td></tr>"
        . "<tr><td>Etiqueta</td><td><input type='text' id='g_etiqueta' class='bnd-input' maxlength='40' value='" . banda_h(banda_etiqueta($banda)) . "' placeholder='Tripulación, Escuadrón, Familia, Banda...' />"
        . "<div class='bnd-nota'>Cómo os llamáis: se muestra en la página, en el registro, en el BBCode y en la bandera de la ficha.</div></td></tr>"
        . "<tr><td>Historia</td><td><textarea id='g_descripcion' class='bnd-input' rows='6'>$g_desc</textarea></td></tr>"
        . "<tr><td>Bandera (URL)</td><td><input type='text' id='g_bandera' class='bnd-input' maxlength='500' value='$g_bandera' placeholder='https://i.imgur.com/....png' />"
        . "<div class='bnd-nota'>Enlace directo a la imagen (termina en .png, .jpg o .gif).</div></td></tr>"
        . "<tr><td>Rango del líder</td><td><input type='text' id='g_owner_rango' class='bnd-input' maxlength='50' value='$g_rango' placeholder='Capitán, Almirante, Jefe...' /></td></tr>"
        . "<tr><td>Reclutando</td><td><label style='display:inline-flex;gap:6px;align-items:center;padding-top:6px;'><input type='checkbox' id='g_reclutando' $g_recluta /> Mostrar «Reclutando» en el registro</label></td></tr>"
        . "</table><div style='text-align:right;'>" . banda_boton('Guardar cambios', "bandaGuardar()", '#2e7d32') . "</div></div>"


        . "<div class='bnd-papel'><h3>Reclutamiento</h3>"
        . "<div class='bnd-filtros'><input type='text' id='g_invitar' class='bnd-input' style='width:280px;' placeholder='Nombre de usuario o UID' />"
        . banda_boton('Invitar', "bandaAccion({action:'invitar',miembro:document.getElementById('g_invitar').value},'Invitación enviada.')", '#2e7d32') . "</div>"
        . "<div style='margin-top:10px;'>$pend_html</div></div>"

        . "<div class='bnd-papel bnd-peligro'><h3 style='color:#c62828;'>Zona peligrosa</h3>"
        . banda_boton('Disolver', "if(confirm('¿Disolver " . $banda_nombre_js . "? Se borrarán sus miembros e invitaciones. No se puede deshacer.'))bandaAccion({action:'disolver'},'Se ha disuelto " . $banda_nombre_js . ".','/op/banda.php')", '#c62828')
        . "</div></div>";
}

eval("\$page = \"" . $templates->get("op_banda") . "\";");
output_page($page);
