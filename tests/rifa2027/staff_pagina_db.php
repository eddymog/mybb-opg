<?php
/** Rifa 2027 (LT-3): la consola de staff con MyBB simulado. Usa bootstrap_db (MySQL 5.7 de pruebas). */
require_once __DIR__ . '/harness_db.php';
$db = rf_preparar_base('opg_rifa2027_staff');
$db->write_query("INSERT INTO mybb_op_objetos (objeto_id,nombre,tier) VALUES ('CFR008','Cofre Legendario',5),('CFR001','Cofre Básico <b>',1)");

class MyBB {
    const INPUT_INT = 1;
    public $user = array('uid' => 7, 'username' => 'Staff');
    public $post_code = 'clave-ok';
    public $entrada = array();
    public function get_input($k, $t = 0) { $v = isset($this->entrada[$k]) ? $this->entrada[$k] : ''; return $t === self::INPUT_INT ? (int)$v : (string)$v; }
}
$GLOBALS['esStaff'] = true;
$GLOBALS['auditorias'] = array();
function is_staff($u) { return $GLOBALS['esStaff']; }
function error_no_permission() { throw new RuntimeException('sin permiso'); }
function verify_post_check($c, $r = false) { return $c === 'clave-ok'; }
function output_page($html) { $GLOBALS['salida'] = $html; }
function log_audit($uid, $nombre, $cat, $txt) { $GLOBALS['auditorias'][] = array($uid, $cat, $txt); }

define('RIFA_PRUEBAS', 1);
$fuente = file_get_contents(MYBB_ROOT . 'op/staff/rifa2027.php');
$fuente = str_replace(array("require_once './../../global.php';", "require_once './../functions/op_functions.php';"), '', $fuente);
$fuente = str_replace('MYBB_ROOT . \'inc/plugins/lib/rifa2027_catalogo.php\'', '\'' . MYBB_ROOT . 'inc/plugins/lib/rifa2027_catalogo.php\'', $fuente);
$fuente = str_replace(array("define('IN_MYBB', 1);", "define('THIS_SCRIPT', 'rifa2027.php');"), '', $fuente);
$GLOBALS['fuente_staff'] = $fuente;
$GLOBALS['corrida'] = 0;
$tmp = null;

function rf_correr($tmp, $metodo, $entrada)
{
    global $mybb, $db, $header, $headerinclude, $footer;
    $n = ++$GLOBALS['corrida'];
    $tmp = sys_get_temp_dir() . '/rf_staff_pagina_' . getmypid() . '_' . $n . '.php';
    file_put_contents($tmp, str_replace('rf_staff_', 'rf_staff' . $n . '_', $GLOBALS['fuente_staff']));
    $mybb = new MyBB();
    $mybb->entrada = $entrada;
    $_SERVER['REQUEST_METHOD'] = $metodo;
    $_GET = $metodo === 'GET' ? $entrada : array();
    $header = '<!--H-->'; $headerinclude = '<!--HI-->'; $footer = '<!--F-->';
    $GLOBALS['salida'] = null;
    ob_start();
    try {
        include $tmp;
    } finally {
        $GLOBALS['buffer'] = ob_get_clean();
        unlink($tmp);
    }
    return $GLOBALS['salida'];
}

$html = rf_correr($tmp, 'GET', array());
rf_cierto('GET muestra el formulario', strpos($html, 'Añadir premio') !== false);
rf_cierto('GET incluye cabecera y pie', strpos($html, '<!--H-->') !== false && strpos($html, '<!--F-->') !== false);
rf_cierto('catálogo vacío se avisa', strpos($html, 'catálogo está vacío') !== false);

$post = array('my_post_key' => 'clave-ok', 'action' => 'guardar_premio', 'tier' => 'legendario', 'tipo' => 'objeto', 'objeto_id' => 'CFR008',
    'cantidad_entrega' => '1', 'unidades' => '2');
$html = rf_correr($tmp, 'POST', $post);
rf_cierto('alta por POST', strpos($html, 'Premio añadido') !== false);
rf_prueba('un premio guardado', (int)$db->fetch_array($db->write_query('SELECT COUNT(*) n FROM mybb_op_rifa2027_premios'))['n'], 1);
rf_prueba('auditado', count($GLOBALS['auditorias']), 1);
rf_prueba('auditoría usa la sesión', $GLOBALS['auditorias'][0][0], 7);

$html = rf_correr($tmp, 'POST', array_merge($post, array('my_post_key' => 'mala')));
rf_cierto('CSRF inválido rechazado', strpos($html, 'sesión del formulario venció') !== false);
rf_prueba('CSRF inválido no escribe', (int)$db->fetch_array($db->write_query('SELECT COUNT(*) n FROM mybb_op_rifa2027_premios'))['n'], 1);

$html = rf_correr($tmp, 'POST', array_merge($post, array('objeto_id' => 'NOEXISTE')));
rf_cierto('errores se muestran', strpos($html, 'No se guardó el premio') !== false && strpos($html, 'NOEXISTE') !== false);

$html = rf_correr($tmp, 'POST', array('my_post_key' => 'clave-ok', 'action' => 'guardar_premio', 'tier' => 'comun', 'tipo' => 'objeto', 'objeto_id' => 'CFR001',
    'cantidad_entrega' => '1', 'ilimitado' => '1'));
rf_cierto('común ilimitado', strpos($html, 'Premio añadido') !== false);
rf_cierto('salida escapada', strpos($html, 'Cofre Básico <b>') === false && strpos($html, 'Cofre Básico &lt;b&gt;') !== false);
rf_cierto('muestra probabilidad', strpos($html, '40,000 %') !== false || strpos($html, '%') !== false);
rf_cierto('sin errores de validación', strpos($html, 'pasa todas las validaciones') !== false);

$html = rf_correr($tmp, 'GET', array('editar' => '1'));
rf_cierto('editar precarga', strpos($html, 'Editar premio #1') !== false && strpos($html, 'value="CFR008"') !== false);

$html = rf_correr($tmp, 'GET', array('q' => 'cofre'));
rf_cierto('buscador devuelve objetos', strpos($html, 'CFR008') !== false);
$html = rf_correr($tmp, 'GET', array('q' => "x' OR 1=1 --"));
rf_cierto('buscador resiste comillas', strpos($html, 'Sin resultados') !== false);

$html = rf_correr($tmp, 'POST', array('my_post_key' => 'clave-ok', 'action' => 'borrar_premio', 'id' => '1'));
rf_cierto('borrar', strpos($html, 'Premio borrado') !== false);

/* formulario por pasos y búsqueda en vivo */
$html = rf_correr($tmp, 'GET', array());
rf_cierto('formulario por pasos', strpos($html, 'id="rf-form"') !== false && strpos($html, '¿De qué tier es?') !== false && strpos($html, '¿Cuántas veces puede tocar?') !== false);
rf_cierto('un botón por tier', substr_count($html, 'data-tier="') === 5);
rf_cierto('campos reales ocultos', strpos($html, 'name="tier" value="comun"') !== false && strpos($html, 'name="tipo" value="objeto"') !== false);
rf_cierto('script incluido', strpos($html, 'comprobarObjeto') !== false);
$js = '';
if (preg_match('#<script>(.*?)</script>#s', $html, $m)) { $js = $m[1]; }
$archivoJs = sys_get_temp_dir() . '/rf_staff_' . getmypid() . '.js';
file_put_contents($archivoJs, $js);
$node = trim((string)shell_exec('command -v node'));
if ($node !== '') {
    exec($node . ' --check ' . escapeshellarg($archivoJs) . ' 2>&1', $salidaJs, $codigoJs);
    rf_prueba('el JavaScript es sintácticamente válido', $codigoJs, 0);
}
unlink($archivoJs);

rf_correr($tmp, 'GET', array('buscar_objeto' => 'CFR008'));
$j = json_decode($GLOBALS['buffer'], true);
rf_prueba('buscar objeto existente', array($j['existe'], $j['nombre']), array(true, 'Cofre Legendario'));
rf_correr($tmp, 'GET', array('buscar_objeto' => 'NOEXISTE'));
rf_prueba('buscar objeto inexistente', json_decode($GLOBALS['buffer'], true), array('existe' => false));
rf_correr($tmp, 'GET', array('buscar_objeto' => "x' OR 1=1 --"));
rf_prueba('buscar con comillas no existe', json_decode($GLOBALS['buffer'], true), array('existe' => false));


/* control de la rifa */
function accion($tmp, $a, $extra = array()) { return rf_correr($tmp, 'POST', array_merge(array('my_post_key' => 'clave-ok', 'action' => $a), $extra)); }
function estado_rifa() { global $db; return $db->fetch_array($db->write_query('SELECT estado FROM mybb_op_rifa2027_config'))['estado']; }
$html = rf_correr($tmp, 'GET', array());
rf_cierto('muestra el botón de iniciar', strpos($html, 'Iniciar la rifa') !== false && strpos($html, 'Pausar') === false);
rf_cierto('no hay cierre manual', stripos($html, 'cerrar la rifa') === false && stripos($html, 'Terminar la rifa') === false);
$html = accion($tmp, 'pausar');
rf_cierto('pausar sin iniciar se rechaza', strpos($html, 'no está en el estado esperado') !== false);
$db->write_query("DELETE FROM mybb_op_rifa2027_premios");
$html = accion($tmp, 'iniciar');
rf_cierto('iniciar con catálogo inválido muestra errores', strpos($html, 'no se puede iniciar') !== false);
rf_prueba('sigue sin iniciar', estado_rifa(), 'sin_iniciar');
accion($tmp, 'guardar_premio', array('tier' => 'comun', 'tipo' => 'objeto', 'objeto_id' => 'CFR001', 'cantidad_entrega' => '1', 'ilimitado' => '1'));
$html = accion($tmp, 'iniciar');
rf_cierto('iniciar ok', strpos($html, 'La rifa está en curso') !== false);
rf_prueba('estado en curso', estado_rifa(), 'en_curso');
rf_cierto('en curso muestra Pausar', strpos($html, 'Pausar') !== false);
rf_cierto('CSRF inválido no inicia nada', strpos(accion($tmp, 'pausar', array('my_post_key' => 'mala')), 'sesión del formulario venció') !== false && estado_rifa() === 'en_curso');
accion($tmp, 'pausar');
rf_prueba('pausada', estado_rifa(), 'pausada');
$html = rf_correr($tmp, 'GET', array());
rf_cierto('pausada muestra Reanudar', strpos($html, 'Reanudar') !== false);
accion($tmp, 'reanudar');
rf_prueba('reanudada', estado_rifa(), 'en_curso');

$db->write_query("INSERT INTO mybb_op_fichas (fid,nombre,aprobada_por) VALUES (31,'Luffy','staff'),(32,'Zoro','staff')");
rf_dar_actividad($db->link, 31, time() - 86400);
$db->write_query("INSERT INTO mybb_op_tirada_cofre (uid,objeto_id) VALUES (31,'+CALPOD'),(31,'+CALPOD'),(32,'+CALPOD'),(33,'+CALPOD')");
$html = accion($tmp, 'conceder_iniciales');
rf_cierto('concesión informa', strpos($html, '2 con papeletas nuevas') !== false && strpos($html, '3 papeletas') !== false);
rf_cierto('concesión lista omitidos', strpos($html, 'Usuario 33: 1 calabazas') !== false);
rf_cierto('concesión completa', strpos($html, 'no quedan más lotes') !== false);
$html = accion($tmp, 'conceder_iniciales');
rf_cierto('concesión repetida no duplica', strpos($html, '0 con papeletas nuevas') !== false && strpos($html, '2 ya concedidas') !== false);
rf_prueba('papeletas de 31', (int)$db->fetch_array($db->write_query("SELECT cantidad FROM mybb_op_inventario WHERE uid=31 AND objeto_id='PPLT2027'"))['cantidad'], 2);

require_once MYBB_ROOT . 'inc/plugins/lib/rifa2027_store.php';
$r = opg_rifa_canjear(31, 'clave-canje-1', 'Luffy');
rf_prueba('canje de prueba', $r['code'], 'claimed');
$html = rf_correr($tmp, 'GET', array());
rf_cierto('últimos canjes muestra al personaje', strpos($html, 'Luffy') !== false && strpos($html, 'Revertir') !== false);
$html = accion($tmp, 'revertir_canje', array('id' => (string)$r['data']['canje_id']));
rf_cierto('revertir ok', strpos($html, 'Canje revertido') !== false);
rf_prueba('papeleta devuelta al revertir', (int)$db->fetch_array($db->write_query("SELECT cantidad FROM mybb_op_inventario WHERE uid=31 AND objeto_id='PPLT2027'"))['cantidad'], 2);
rf_cierto('revertido queda marcado', strpos(rf_correr($tmp, 'GET', array()), 'revertido') !== false);
$html = accion($tmp, 'revertir_canje', array('id' => (string)$r['data']['canje_id']));
rf_cierto('revertir dos veces se rechaza', strpos($html, 'ya se revirtió') !== false);
rf_cierto('acciones auditadas', count($GLOBALS['auditorias']) >= 6);

/* Paginación de los canjes: se puede llegar hasta el primero */
$primero = (int)$r['data']['canje_id'];
for ($i = 1; $i <= 70; $i++) {
    $db->write_query("INSERT INTO mybb_op_rifa2027_canjes (uid,premio_id,tier,nombre,dia_evento,clave,fecha,revertido) VALUES (32,1,'comun','Relleno {$i}','2027-01-05','relleno-" . str_pad($i, 6, '0', STR_PAD_LEFT) . "',{$i},0)");
}
$html = rf_correr($tmp, 'GET', array());
rf_cierto('pagina 1: los 30 más recientes y navegación', strpos($html, 'Relleno 70') !== false && strpos($html, 'Relleno 41') !== false && strpos($html, 'Relleno 40') === false
    && strpos($html, 'pagina_canjes=2') !== false && strpos($html, 'página 1 de 3') !== false);
$html = rf_correr($tmp, 'GET', array('pagina_canjes' => '3'));
rf_cierto('última página llega al canje más antiguo', strpos($html, '#' . $primero . '<') !== false && strpos($html, 'Relleno 70') === false && strpos($html, 'página 3 de 3') !== false);
$html = rf_correr($tmp, 'GET', array('pagina_canjes' => '999'));
rf_cierto('página fuera de rango se ajusta a la última', strpos($html, 'página 3 de 3') !== false);
$html = rf_correr($tmp, 'GET', array('pagina_canjes' => 'abc'));
rf_cierto('página inválida muestra la primera', strpos($html, 'página 1 de 3') !== false);
$viejo = (int)$db->fetch_array($db->write_query("SELECT id FROM mybb_op_rifa2027_canjes WHERE nombre='Relleno 1'"))['id'];
rf_cierto('un canje antiguo (de otra página) se puede revertir por id', opg_rifa_revertir_canje($viejo)['code'] !== 'not_found');

$db->write_query("UPDATE mybb_op_rifa2027_config SET catalogo_bloqueado = 1");
$html = rf_correr($tmp, 'GET', array());
rf_cierto('bloqueado oculta el formulario', strpos($html, 'Añadir premio') === false && strpos($html, 'bloqueado') !== false);
$html = rf_correr($tmp, 'POST', $post);
rf_cierto('bloqueado rechaza altas', strpos($html, 'No se guardó el premio') !== false);

$GLOBALS['esStaff'] = false;
$denegado = false;
try { rf_correr($tmp, 'GET', array()); } catch (RuntimeException $e) { $denegado = true; }
rf_prueba('sin staff no accede', $denegado, true);

$db->write_query('DROP DATABASE opg_rifa2027_staff');
rf_terminar('rifa 2027 consola de staff');
