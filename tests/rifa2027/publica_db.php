<?php
/** Rifa 2027 (#72 y #73): página pública con MyBB simulado. Usa bootstrap_db (MySQL 5.7 de pruebas). */
require_once __DIR__ . '/harness_db.php';
$db = rf_preparar_base('opg_rifa2027_pub');
foreach (array(array('CFR001', 'Cofre <b>Básico</b>'), array('PPLT2027', 'Papeleta'), array('RARO01', 'Raro uno')) as $o) {
    $db->write_query("INSERT INTO mybb_op_objetos (objeto_id,nombre) VALUES ('{$o[0]}','" . $db->escape_string($o[1]) . "')");
}

class MyBB {
    const INPUT_INT = 1;
    public $user = array('uid' => 0, 'username' => '');
    public $post_code = 'clave-ok';
    public $input = array();
    public function get_input($k, $t = 0) { $v = isset($this->input[$k]) ? $this->input[$k] : ''; return $t === self::INPUT_INT ? (int)$v : (string)$v; }
}
function error_no_permission() { throw new RuntimeException('sin permiso'); }
function verify_post_check($c, $r = false) { return $c === 'clave-ok'; }
function output_page($html) { $GLOBALS['salida'] = $html; }
function is_staff($u) { return (int)$u === 2; }
function does_ficha_exist($uid) { global $db; $r = $db->fetch_array($db->write_query("SELECT fid FROM mybb_op_fichas WHERE fid=" . (int)$uid . " AND aprobada_por <> 'sin_aprobar'")); return (bool)$r; }

define('RIFA_PRUEBAS', 1);
$fuente = file_get_contents(MYBB_ROOT . 'op/rifa2027.php');
$fuente = str_replace(array("require_once './../global.php';", "require_once './functions/op_functions.php';", "define('IN_MYBB', 1);", "define('THIS_SCRIPT', 'rifa2027.php');"), '', $fuente);
$GLOBALS['fuente'] = $fuente;
$GLOBALS['corrida'] = 0;

function correr($uid, $metodo, $entrada)
{
    global $mybb, $db, $header, $headerinclude, $footer, $nav;
    $nav = "ruta del foro";
    $n = ++$GLOBALS['corrida'];
    $tmp = sys_get_temp_dir() . '/rf_publica_' . getmypid() . '_' . $n . '.php';
    file_put_contents($tmp, preg_replace('/\brf_(e|respuesta_json|http)\b/', 'rfp' . $n . '_$1', $GLOBALS['fuente']));
    $mybb = new MyBB();
    $mybb->user = array('uid' => $uid, 'username' => 'Jugador' . $uid);
    $mybb->input = $entrada;
    $_SERVER['REQUEST_METHOD'] = $metodo;
    $header = '<!--H-->'; $headerinclude = '<!--HI-->'; $footer = '<!--F-->';
    $GLOBALS['salida'] = null;
    ob_start();
    try { include $tmp; } finally { $GLOBALS['buffer'] = ob_get_clean(); unlink($tmp); }
    return $GLOBALS['salida'];
}
function json_de($uid, $entrada) { correr($uid, 'POST', $entrada); return json_decode($GLOBALS['buffer'], true); }
function q($sql) { global $db; return $db->write_query($sql); }
function una($sql) { global $db; $r = $db->fetch_array($db->write_query($sql)); return $r ? array_values($r)[0] : null; }
$k = 0;
function clave() { global $k; return sprintf('clave-pub-%06d', ++$k); }
$post = function ($a, $extra = array()) { return array_merge(array('my_post_key' => 'clave-ok', 'action' => $a, 'clave' => clave()), $extra); };

q("INSERT INTO mybb_op_fichas (fid,nombre,nika) VALUES (1,'Luffy <i>',20),(2,'Zoro',0)");
q("INSERT INTO mybb_op_fichas (fid,nombre,aprobada_por) VALUES (3,'Pendiente','sin_aprobar')");
rf_dar_actividad($db->link, 1, time() - 86400);
rf_dar_actividad($db->link, 2, time() - 86400);
q("INSERT INTO mybb_op_inventario (objeto_id,uid,cantidad) VALUES ('PPLT2027',1,3)");

/* Acceso */
$denegado = function ($uid, $m) { try { correr($uid, $m, array()); } catch (RuntimeException $e) { return true; } return false; };
rf_prueba('invitado sin acceso', $denegado(0, 'GET'), true);
rf_prueba('sin ficha sin acceso', $denegado(99, 'GET'), true);
rf_prueba('ficha sin aprobar sin acceso', $denegado(3, 'GET'), true);
$r = json_de(0, $post('canjear'));
rf_prueba('POST de invitado rechazado como JSON', $r['code'], 'not_eligible');

/* Lectura antes de iniciar */
$html = correr(1, 'GET', array());
rf_prueba('las pestañas no sobrescriben la ruta de MyBB', $GLOBALS['nav'], 'ruta del foro');
rf_prueba('una sola sección activa', substr_count($html, 'aria-current="page"'), 1);
rf_prueba('cuatro enlaces de sección', substr_count($html, 'class="rf-tab"'), 4);
rf_cierto('canjear: sin iniciar avisa', strpos($html, 'todavía no ha empezado') !== false);
rf_cierto('canjear: botón desactivado', preg_match('/id="rf-canjear"[^>]*disabled/', $html) === 1);
rf_cierto('muestra papeletas y Nikas', strpos($html, '<strong data-rf="papeletas">3</strong>') !== false && strpos($html, '<strong data-rf="nikas">20</strong>') !== false);
rf_cierto('cuenta atrás presente', strpos($html, 'id="rf-cuenta"') !== false && strpos($html, 'data-reinicio="') !== false);
rf_cierto('banner de la sección', strpos($html, 'newyear4.png') !== false);
$html = correr(1, 'GET', array('seccion' => 'tienda'));
rf_cierto('tienda: comprar desactivado sin iniciar', preg_match('/id="rf-comprar"[^>]*disabled/', $html) === 1 && strpos($html, 'newyear3.png') !== false);
rf_cierto('seccion inválida cae en canjear', strpos(correr(1, 'GET', array('seccion' => '../x')), 'Canjear una papeleta') !== false);

/* Preparar y arrancar */
q("INSERT INTO mybb_op_rifa2027_premios (tier,orden,nombre,tipo,objeto_id,cantidad_entrega,ilimitado,unidades_iniciales,unidades_restantes) VALUES
   ('comun',10,'Cofre <b>Básico</b>','objeto','CFR001',1,1,0,0), ('raro',10,'Raro uno','objeto','RARO01',2,0,400,400)");
$html = correr(1, 'GET', array('seccion' => 'premios'));
rf_cierto('premios: muestra el tier y la disponibilidad', strpos($html, 'Quedan 400 de 400') !== false && strpos($html, 'Ilimitado') !== false);
rf_cierto('premios: escapa nombres', strpos($html, 'Cofre <b>') === false && strpos($html, 'Cofre &lt;b&gt;') !== false);
rf_cierto('premios: porcentaje del tier con solo dos tiers activos', strpos($html, 'Común (68,97 %)') !== false);
opg_rifa_iniciar();

$html = correr(1, 'GET', array());
rf_cierto('en curso: botón activo', preg_match('/id="rf-canjear"[^>]*disabled/', $html) !== 1);

/* Acciones */
$r = json_de(1, $post('canjear', array('my_post_key' => 'mala')));
rf_prueba('CSRF inválido', $r['code'], 'invalid_csrf');
rf_prueba('CSRF inválido no consume', (int)una("SELECT cantidad FROM mybb_op_inventario WHERE uid=1 AND objeto_id='PPLT2027'"), 3);
$c1 = clave();
$r = json_de(1, array('my_post_key' => 'clave-ok', 'action' => 'canjear', 'clave' => $c1, 'uid' => '2'));
rf_prueba('canjear ok', $r['success'], true);
rf_prueba('canje de la sesión, no del parámetro uid', array((int)una('SELECT COUNT(*) FROM mybb_op_rifa2027_canjes WHERE uid=1'), (int)una('SELECT COUNT(*) FROM mybb_op_rifa2027_canjes WHERE uid=2')), array(1, 0));
rf_prueba('respuesta trae cupo y papeletas', array($r['data']['cupo_restante'], $r['data']['papeletas']), array(4, 2));
$r = json_de(1, array('my_post_key' => 'clave-ok', 'action' => 'canjear', 'clave' => $c1));
rf_prueba('misma clave: duplicado sin consumir', array($r['code'], (int)una("SELECT cantidad FROM mybb_op_inventario WHERE uid=1 AND objeto_id='PPLT2027'")), array('duplicate', 2));
rf_prueba('clave inválida', json_de(1, $post('canjear', array('clave' => 'x')))['code'], 'invalid_request');
rf_prueba('acción desconocida', json_de(1, $post('regalar'))['code'], 'invalid_request');
$r = json_de(2, $post('canjear'));
rf_prueba('sin papeletas', $r['code'], 'no_tickets');

$r = json_de(1, $post('comprar'));
rf_prueba('comprar', array($r['code'], $r['data']['nikas'], $r['data']['papeletas']), array('bought', 15, 3));
rf_cierto('sin saldo devolvible', !array_key_exists('devolvible', $r['data']));
$html = correr(1, 'GET', array('seccion' => 'tienda'));
rf_cierto('tienda solo ofrece la compra', strpos($html, 'id="rf-comprar"') !== false && strpos($html, 'devolver') === false);
rf_prueba('rechaza la acción antigua', json_de(1, $post('devolver'))['code'], 'invalid_request');
rf_prueba('mantiene las Nikas', opg_rifa_nikas(1), 15);
rf_prueba('mantiene las papeletas', opg_rifa_papeletas(1), 3);
rf_prueba('solo se registra la compra', (int)una('SELECT COUNT(*) FROM mybb_op_rifa2027_cambios WHERE uid=1'), 1);
rf_prueba('comprar sin Nikas', json_de(2, $post('comprar'))['code'], 'no_nikas');

$lote = $post('comprar', array('cantidad' => '3'));
foreach (array('', '0', '-2', '1.5', '1e1', '90000000000000000000') as $cantidad) {
    rf_prueba('cantidad inválida ' . $cantidad, json_de(1, $post('comprar', array('cantidad' => $cantidad)))['code'], 'invalid_request');
}
rf_prueba('sin saldo para el lote', json_de(1, $post('comprar', array('cantidad' => '4')))['code'], 'no_nikas');
rf_prueba('compra en lote', json_de(1, $lote)['code'], 'bought');
rf_prueba('repetir compra en lote', json_de(1, $lote)['code'], 'duplicate');
rf_prueba('saldo tras el lote', array(opg_rifa_nikas(1), opg_rifa_papeletas(1)), array(0, 6));
rf_prueba('registro del lote', una("SELECT CONCAT(papeletas, '/', nikas) FROM mybb_op_rifa2027_cambios ORDER BY id DESC LIMIT 1"), '3/15');
rf_cierto('historial personal', strpos(correr(1, 'GET', array()), 'Mis premios') !== false);
rf_cierto('historial privado', strpos(correr(2, 'GET', array()), 'Todavía no has canjeado') !== false);

/* Estadísticas */
$html = correr(1, 'GET', array('seccion' => 'estadisticas'));
rf_cierto('estadísticas: ranking con el personaje escapado', strpos($html, 'Luffy &lt;i&gt;') !== false && strpos($html, 'Luffy <i>') === false);
rf_cierto('estadísticas: totales', strpos($html, 'Canjes totales: <strong>1</strong>') !== false && strpos($html, 'Tus canjes: <strong>1</strong>') !== false);
rf_cierto('estadísticas: banner', strpos($html, 'newyear1.png') !== false);
$html2 = correr(2, 'GET', array('seccion' => 'estadisticas'));
rf_cierto('estadísticas: "tus canjes" es por persona', strpos($html2, 'Tus canjes: <strong>0</strong>') !== false);
$cid = (int)una('SELECT id FROM mybb_op_rifa2027_canjes LIMIT 1');
opg_rifa_revertir_canje($cid);
$html = correr(1, 'GET', array('seccion' => 'estadisticas'));
rf_cierto('estadísticas excluyen revertidos', strpos($html, 'Canjes totales: <strong>0</strong>') !== false);

/* Cupo agotado */
q("UPDATE mybb_op_inventario SET cantidad=20 WHERE uid=1 AND objeto_id='PPLT2027'");
for ($i = 0; $i < 5; $i++) { json_de(1, $post('canjear')); }
$r = json_de(1, $post('canjear'));
rf_prueba('sexto canje del día rechazado', $r['code'], 'quota_reached');
$html = correr(1, 'GET', array());
rf_cierto('página avisa del cupo agotado', strpos($html, 'ya usaste tus 5 canjes') !== false && preg_match('/id="rf-canjear"[^>]*disabled/', $html) === 1);

/* Volcado opcional del HTML real para revisarlo en un navegador (RF_VOLCAR=/ruta) */
if (getenv('RF_VOLCAR')) {
    foreach (array('canjear', 'premios', 'tienda', 'estadisticas') as $sec) {
        file_put_contents(getenv('RF_VOLCAR') . "/$sec.html", correr(1, 'GET', array('seccion' => $sec)));
    }
}

/* Felicitación y vídeo del canje */
foreach (array('canjear', 'premios', 'tienda', 'estadisticas') as $sec) {
    $h = correr(1, 'GET', array('seccion' => $sec));
    rf_cierto("$sec: mensaje de felicitación arriba", strpos($h, '¡Feliz año nuevo!') !== false && strpos($h, 'Muchas gracias por ser parte de One Piece Gaiden') !== false);
    rf_cierto("$sec: la felicitación va antes del contenido", strpos($h, 'rf-felicitacion') < strpos($h, 'rf-titulo'));
    rf_cierto("$sec: sin iframe de YouTube", strpos($h, 'youtube') === false && strpos($h, '<iframe') === false);
    rf_cierto("$sec: vídeo del canje solo en la pestaña Canjear", ($sec === 'canjear') === (strpos($h, 'src="/images/op/eventos/newyear6.mp4"') !== false));
}

/* Prueba de canje solo para staff */
$antesInv = una("SELECT SUM(cantidad) FROM mybb_op_inventario");
$antesCanjes = una("SELECT COUNT(*) FROM mybb_op_rifa2027_canjes");
$r = json_de(1, array('my_post_key' => 'clave-ok', 'action' => 'probar_canje'));
rf_prueba('probar_canje: una persona normal recibe 403', array($r['success'], $r['code']), array(false, 'not_eligible'));
$r = json_de(2, array('my_post_key' => 'clave-ok', 'action' => 'probar_canje', 'tier' => 'raro'));
rf_prueba('probar_canje: staff ok y con arte y rareza', array($r['success'], $r['data']['tier'], $r['data']['rareza'], $r['data']['prueba']), array(true, 'raro', 'Raro', true));
rf_prueba('probar_canje: sin CSRF rechazado', json_de(2, array('my_post_key' => 'mala', 'action' => 'probar_canje'))['code'], 'invalid_csrf');
rf_prueba('probar_canje: no cambia inventario ni canjes', array(una("SELECT SUM(cantidad) FROM mybb_op_inventario"), una("SELECT COUNT(*) FROM mybb_op_rifa2027_canjes")), array($antesInv, $antesCanjes));
rf_cierto('staff ve las herramientas de prueba', strpos(correr(2, 'GET', array()), 'id="rf-probar"') !== false);
rf_cierto('un jugador normal no las ve', strpos(correr(1, 'GET', array()), 'rf-probar') === false);

/* Sin actividad en la zona de rol */
q("INSERT INTO mybb_op_fichas (fid,nombre) VALUES (6,'Dormido')");
q("INSERT INTO mybb_op_inventario (objeto_id,uid,cantidad) VALUES ('PPLT2027',6,4)");
$r = json_de(6, $post('canjear'));
rf_prueba('sin actividad: canje rechazado', array($r['success'], $r['code']), array(false, 'inactive'));
rf_prueba('sin actividad: no se gasta la papeleta', (int)una("SELECT cantidad FROM mybb_op_inventario WHERE uid=6 AND objeto_id='PPLT2027'"), 4);
$html = correr(6, 'GET', array());
rf_cierto('sin actividad: la página lo explica y bloquea el botón', strpos($html, 'zona de rol en los últimos 30 días') !== false && preg_match('/id="rf-canjear"[^>]*disabled|disabled[^>]*id="rf-canjear"/', $html) === 1);
rf_dar_actividad($db->link, 6, time() - 3600);
rf_prueba('al publicar en rol ya puede canjear', json_de(6, $post('canjear'))['success'], true);

/* Pausa y fin */
opg_rifa_pausar();
rf_prueba('pausada: no canjea', json_de(1, $post('canjear'))['code'], 'paused');
$html = correr(1, 'GET', array());
rf_cierto('pausada: aviso', strpos($html, 'en pausa') !== false);

/* Clasificación, paginación y arte del catálogo. Aislar los canjes del caso de cupo. */
q("UPDATE mybb_op_rifa2027_canjes SET revertido=1");
q("INSERT INTO mybb_op_fichas (fid,nombre,muerto) VALUES (4,'Inactivo','1'),(5,'Marina','0')");
foreach (array(1 => 2, 2 => 1, 3 => 6, 4 => 5, 5 => 3) as $persona => $total) {
    for ($i = 0; $i < $total; $i++) {
        q("INSERT INTO mybb_op_rifa2027_canjes(uid,premio_id,tier,nombre,dia_evento,clave,fecha)
            VALUES ($persona,1,'legendario','Premio','2027-01-01','podio-$persona-$i',100)");
    }
}
q("UPDATE mybb_op_rifa2027_canjes SET revertido=1 WHERE clave='podio-1-0'");
$stats = opg_rifa_estadisticas(1);
rf_prueba('podio sin inactivos ni revertidos', array_map('intval', array_column($stats['podio'], 'uid')), array(5, 1, 2));
rf_prueba('posición personal', $stats['posicion'], 2);
rf_prueba('premios legendarios activos', $stats['por_tier']['legendario'], 5);
for ($i = 0; $i < 21; $i++) {
    q("INSERT INTO mybb_op_rifa2027_canjes(uid,premio_id,tier,nombre,dia_evento,clave,fecha)
        VALUES (5,1,'comun','Premio','2027-01-01','pagina-$i',101)");
}
rf_prueba('primera página de premios', count(opg_rifa_estadisticas(1)['ultimos']), 25);
rf_prueba('segunda página de premios', count(opg_rifa_estadisticas(1, 2)['ultimos']), 1);
q("UPDATE mybb_op_objetos SET imagen='images/cofre.png', descripcion='<b>Especial</b> & raro' WHERE objeto_id='CFR001'");
q("UPDATE mybb_op_rifa2027_premios SET unidades_restantes=0 WHERE tier='raro'");
$html = correr(1, 'GET', array('seccion' => 'premios'));
rf_cierto('imagen y descripción segura', strpos($html, '/images/cofre.png') !== false && strpos($html, 'Especial &amp; raro') !== false);
rf_cierto('sello agotado', strpos($html, '<b>Agotado</b>') !== false);
rf_prueba('rechaza esquema inválido', opg_rifa_url_imagen('javascript:alert(1)'), '');
rf_prueba('rechaza URL sin protocolo', opg_rifa_url_imagen('//otro.test/x'), '');
rf_prueba('normaliza ruta del foro', opg_rifa_url_imagen('../images/op/a.png'), '/images/op/a.png');

/* JavaScript */
$js = MYBB_ROOT . 'jscripts/rifa2027.js';
$node = trim((string)shell_exec('command -v node'));
if ($node !== '') { exec($node . ' --check ' . escapeshellarg($js) . ' 2>&1', $o, $codigo); rf_prueba('JS válido', $codigo, 0); }

$db->write_query('DROP DATABASE opg_rifa2027_pub');
rf_terminar('rifa 2027 página pública');
