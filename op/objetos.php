<?php
/**
 * Catálogo unificado de objetos (#57).
 *
 * Solo lectura y solo GET: no lee $_POST, no escribe en ninguna tabla y no necesita clave CSRF. Todo el trabajo
 * (parámetros, consultas, filtros, orden y HTML; todos los objetos en una sola página desde la #64) está en inc/plugins/lib/objetos_catalogo.php y
 * inc/plugins/lib/objetos_catalogo_vista.php; esta página solo pasa la petición y pinta la plantilla `op_objetos`.
 * Desde la #64 el PHP es compatible hacia atrás con la plantilla publicada antes de la #65: define todas las variables
 * que esa plantilla usa (las retiradas, vacías), así que se puede subir antes que la plantilla nueva.
 */
define('IN_MYBB', 1);
define('THIS_SCRIPT', 'objetos.php');
require_once './../global.php';
require_once MYBB_ROOT . 'op/functions/op_functions.php';
require_once MYBB_ROOT . 'inc/plugins/lib/objetos_catalogo_vista.php';

global $templates, $mybb, $db;

$metodo = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';
// Ficha bajo demanda (#63): HTML suelto, sin plantilla. Si llega `ficha`, gana sobre cualquier otro parámetro.
if (array_key_exists('ficha', $_GET)) {
    $uid_ficha = (int) $mybb->user['uid'];
    $respuesta_ficha = opg_oc_construir_ficha($db, $_GET['ficha'], array('uid' => $uid_ficha, 'metodo' => $metodo,
        'es_staff' => $uid_ficha > 0 && (is_staff($uid_ficha) || is_mod($uid_ficha))));
    http_response_code($respuesta_ficha['estado']);
    foreach ($respuesta_ficha['cabeceras'] as $cabecera_ficha) {
        header($cabecera_ficha);
    }
    echo $respuesta_ficha['html'];
    exit;
}

if ($metodo !== 'GET' && $metodo !== 'HEAD') {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

$uid = (int) $mybb->user['uid'];
$es_staff = $uid > 0 && (is_staff($uid) || is_mod($uid));

$pagina_catalogo = opg_oc_construir($db, $_GET, array('uid' => $uid, 'es_staff' => $es_staff,
    'sitio' => isset($mybb->settings['bburl']) ? $mybb->settings['bburl'] : ''));
foreach ($pagina_catalogo['vars'] as $nombre_variable => $valor_variable) {
    $$nombre_variable = $valor_variable;
}

eval("\$page = \"" . $templates->get('op_objetos') . "\";");
output_page($page);
