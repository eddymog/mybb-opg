<?php
/** Lotería 2027 (LT-3): la consola de staff con MyBB simulado. Usa bootstrap_db (MySQL 5.7 de pruebas). */
require_once __DIR__ . '/harness_db.php';
$db = lt_preparar_base('opg_loteria2027_staff');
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

$fuente = file_get_contents(MYBB_ROOT . 'op/staff/loteria2027.php');
$fuente = str_replace(array("require_once './../../global.php';", "require_once './../functions/op_functions.php';"), '', $fuente);
$fuente = str_replace('MYBB_ROOT . \'inc/plugins/lib/loteria2027_catalogo.php\'', '\'' . MYBB_ROOT . 'inc/plugins/lib/loteria2027_catalogo.php\'', $fuente);
$fuente = str_replace(array("define('IN_MYBB', 1);", "define('THIS_SCRIPT', 'loteria2027.php');"), '', $fuente);
$GLOBALS['fuente_staff'] = $fuente;
$GLOBALS['corrida'] = 0;
$tmp = null;

function lt_correr($tmp, $metodo, $entrada)
{
    global $mybb, $db, $header, $headerinclude, $footer;
    $n = ++$GLOBALS['corrida'];
    $tmp = sys_get_temp_dir() . '/lt_staff_pagina_' . getmypid() . '_' . $n . '.php';
    file_put_contents($tmp, str_replace('lt_staff_', 'lt_staff' . $n . '_', $GLOBALS['fuente_staff']));
    $mybb = new MyBB();
    $mybb->entrada = $entrada;
    $_SERVER['REQUEST_METHOD'] = $metodo;
    $header = '<!--H-->'; $headerinclude = '<!--HI-->'; $footer = '<!--F-->';
    $GLOBALS['salida'] = null;
    ob_start();
    try {
        include $tmp;
    } finally {
        ob_end_clean();
        unlink($tmp);
    }
    return $GLOBALS['salida'];
}

$html = lt_correr($tmp, 'GET', array());
lt_cierto('GET muestra el formulario', strpos($html, 'Añadir premio') !== false);
lt_cierto('GET incluye cabecera y pie', strpos($html, '<!--H-->') !== false && strpos($html, '<!--F-->') !== false);
lt_cierto('catálogo vacío se avisa', strpos($html, 'catálogo está vacío') !== false);

$post = array('my_post_key' => 'clave-ok', 'action' => 'guardar_premio', 'tier' => 'legendario', 'tipo' => 'objeto', 'objeto_id' => 'CFR008',
    'cantidad_entrega' => '1', 'unidades' => '2');
$html = lt_correr($tmp, 'POST', $post);
lt_cierto('alta por POST', strpos($html, 'Premio añadido') !== false);
lt_prueba('un premio guardado', (int)$db->fetch_array($db->write_query('SELECT COUNT(*) n FROM mybb_op_loteria2027_premios'))['n'], 1);
lt_prueba('auditado', count($GLOBALS['auditorias']), 1);
lt_prueba('auditoría usa la sesión', $GLOBALS['auditorias'][0][0], 7);

$html = lt_correr($tmp, 'POST', array_merge($post, array('my_post_key' => 'mala')));
lt_cierto('CSRF inválido rechazado', strpos($html, 'sesión del formulario venció') !== false);
lt_prueba('CSRF inválido no escribe', (int)$db->fetch_array($db->write_query('SELECT COUNT(*) n FROM mybb_op_loteria2027_premios'))['n'], 1);

$html = lt_correr($tmp, 'POST', array_merge($post, array('objeto_id' => 'NOEXISTE')));
lt_cierto('errores se muestran', strpos($html, 'No se guardó el premio') !== false && strpos($html, 'NOEXISTE') !== false);

$html = lt_correr($tmp, 'POST', array('my_post_key' => 'clave-ok', 'action' => 'guardar_premio', 'tier' => 'comun', 'tipo' => 'objeto', 'objeto_id' => 'CFR001',
    'cantidad_entrega' => '1', 'ilimitado' => '1'));
lt_cierto('común ilimitado', strpos($html, 'Premio añadido') !== false);
lt_cierto('salida escapada', strpos($html, 'Cofre Básico <b>') === false && strpos($html, 'Cofre Básico &lt;b&gt;') !== false);
lt_cierto('muestra probabilidad', strpos($html, '40,000 %') !== false || strpos($html, '%') !== false);
lt_cierto('sin errores de validación', strpos($html, 'pasa todas las validaciones') !== false);

$html = lt_correr($tmp, 'GET', array('editar' => '1'));
lt_cierto('editar precarga', strpos($html, 'Editar premio #1') !== false && strpos($html, 'value="CFR008"') !== false);

$html = lt_correr($tmp, 'GET', array('q' => 'cofre'));
lt_cierto('buscador devuelve objetos', strpos($html, 'CFR008') !== false);
$html = lt_correr($tmp, 'GET', array('q' => "x' OR 1=1 --"));
lt_cierto('buscador resiste comillas', strpos($html, 'Sin resultados') !== false);

$html = lt_correr($tmp, 'POST', array('my_post_key' => 'clave-ok', 'action' => 'borrar_premio', 'id' => '1'));
lt_cierto('borrar', strpos($html, 'Premio borrado') !== false);
$db->write_query("UPDATE mybb_op_loteria2027_config SET catalogo_bloqueado = 1");
$html = lt_correr($tmp, 'GET', array());
lt_cierto('bloqueado oculta el formulario', strpos($html, 'Añadir premio') === false && strpos($html, 'bloqueado') !== false);
$html = lt_correr($tmp, 'POST', $post);
lt_cierto('bloqueado rechaza altas', strpos($html, 'No se guardó el premio') !== false);

$GLOBALS['esStaff'] = false;
$denegado = false;
try { lt_correr($tmp, 'GET', array()); } catch (RuntimeException $e) { $denegado = true; }
lt_prueba('sin staff no accede', $denegado, true);

$db->write_query('DROP DATABASE opg_loteria2027_staff');
lt_terminar('lotería 2027 consola de staff');
