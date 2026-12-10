<?php
/**
 * Historial público de cambios del catálogo de objetos (#50).
 *
 * Solo lectura y solo GET: no lee $_POST, no escribe en ninguna tabla y no necesita clave CSRF. Todo el trabajo
 * (parámetros, consultas, visibilidad por visor, filtros, paginación y HTML) está en
 * inc/plugins/lib/objetos_historial_vista.php; esta página solo pasa la petición y pinta la plantilla
 * `op_historial_objetos`. Subir la plantilla ANTES que este archivo: sin ella la página sale en blanco.
 */
define('IN_MYBB', 1);
define('THIS_SCRIPT', 'historial_objetos.php');
require_once './../global.php';
require_once MYBB_ROOT . 'op/functions/op_functions.php';
require_once MYBB_ROOT . 'inc/plugins/lib/objetos_historial_vista.php';

global $templates, $mybb, $db;

$metodo = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';
if ($metodo !== 'GET' && $metodo !== 'HEAD') {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

$uid = (int) $mybb->user['uid'];
$es_staff = $uid > 0 && (is_staff($uid) || is_mod($uid));

$pagina_objetos = opg_objetos_vh_construir($db, $_GET, array('uid' => $uid, 'es_staff' => $es_staff), TIME_NOW);
foreach ($pagina_objetos['vars'] as $nombre_variable => $valor_variable) {
    $$nombre_variable = $valor_variable;
}

eval("\$page = \"" . $templates->get('op_historial_objetos') . "\";");
output_page($page);
