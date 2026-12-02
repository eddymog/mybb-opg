<?php
/** Calendario de Adviento 2026. */

define('IN_MYBB', 1);
define('THIS_SCRIPT', 'adviento2026.php');
require_once './../global.php';
require_once './functions/op_functions.php';
require_once MYBB_ROOT . 'inc/plugins/lib/adviento2026.php';

global $mybb, $db, $templates, $header, $headerinclude, $footer;

function opg_adviento2026_escape($valor)
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function opg_adviento2026_respuesta($success, $code, $message, $data = null)
{
    return array('success' => (bool)$success, 'code' => (string)$code, 'message' => (string)$message, 'data' => $data);
}

function opg_adviento2026_solicita_json()
{
    $xhr = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    $acepta = isset($_SERVER['HTTP_ACCEPT'])
        && strpos(strtolower((string)$_SERVER['HTTP_ACCEPT']), 'application/json') !== false;
    return $xhr || $acepta;
}

function opg_adviento2026_emitir_json($respuesta, $estado = 200)
{
    http_response_code((int)$estado);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE);
    exit;
}

function opg_adviento2026_estado_http($code)
{
    $estados = array(
        'login_required' => 401,
        'character_required' => 403,
        'invalid_csrf' => 403,
        'invalid_day' => 422,
        'event_inactive' => 409,
        'wrong_day' => 409,
        'already_claimed' => 409,
        'claim_pending' => 409,
        'delivery_failed' => 500,
    );
    return isset($estados[$code]) ? $estados[$code] : 400;
}

$uid = (int)$mybb->user['uid'];
$solicitaJson = opg_adviento2026_solicita_json();
if ($uid <= 0) {
    if ($solicitaJson) {
        opg_adviento2026_emitir_json(opg_adviento2026_respuesta(
            false,
            'login_required',
            'Debes iniciar sesion para abrir el calendario.'
        ), 401);
    }
    error_no_permission();
}
if (!does_ficha_exist($uid)) {
    if ($solicitaJson) {
        opg_adviento2026_emitir_json(opg_adviento2026_respuesta(
            false,
            'character_required',
            'Necesitas una ficha aprobada para abrir el calendario.'
        ), 403);
    }
    error_no_permission();
}

$mensaje_adviento = '';
$accion = $mybb->get_input('action');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $accion === 'reclamar') {
    $json = $solicitaJson;
    if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
        $respuesta = opg_adviento2026_respuesta(false, 'invalid_csrf', 'La sesion ha caducado. Recarga la pagina.');
        if ($json) {
            opg_adviento2026_emitir_json($respuesta, 403);
        }
        $mensaje_adviento = $respuesta['message'];
    } else {
        $diaEntrada = $mybb->get_input('dia');
        $dia = opg_adviento2026_dia_valido($diaEntrada) ? (int)$diaEntrada : 0;
        $contextoReclamo = opg_adviento2026_contexto_fecha();
        $validacion = opg_adviento2026_validar_reclamo($diaEntrada, $contextoReclamo);
        if ($validacion['success']) {
            $resultado = opg_adviento2026_entregar($uid, $dia, (string)$mybb->user['username']);
            $respuesta = opg_adviento2026_respuesta($resultado['success'], $resultado['code'], $resultado['message'],
                isset($resultado['data']) ? $resultado['data'] : null);
        } else {
            $respuesta = opg_adviento2026_respuesta(false, $validacion['code'], $validacion['message']);
        }
        if ($json) {
            opg_adviento2026_emitir_json(
                $respuesta,
                $respuesta['success'] ? 200 : opg_adviento2026_estado_http($respuesta['code'])
            );
        }
        $mensaje_adviento = $respuesta['message'];
    }
}

$contexto = opg_adviento2026_contexto_fecha();
$entregas = opg_adviento2026_entregas_completadas($uid);
$etiquetasEstado = array(
    'abierta' => array('texto' => 'Abierta', 'icono' => 'fa-gift'),
    'disponible' => array('texto' => 'Disponible', 'icono' => 'fa-star'),
    'perdida' => array('texto' => 'Pasada sin abrir', 'icono' => 'fa-calendar-times-o'),
    'futura' => array('texto' => 'Bloqueada', 'icono' => 'fa-lock'),
);
$adviento_dias = '';
$posicionesColumnas = array(70, 342, 613, 885, 1157, 1428, 1700);
$posicionesFilas = array(510, 677, 844, 1010, 1176);
for ($dia = 1; $dia <= 31; $dia++) {
    $estado = opg_adviento2026_estado_puerta($dia, $contexto, $entregas);
    $etiqueta = $etiquetasEstado[$estado];
    $rotulo = 'Casilla ' . $dia . ': ' . $etiqueta['texto'];
    $fila = $dia <= 28 ? intdiv($dia - 1, 7) : 4;
    $columna = $dia <= 28 ? ($dia - 1) % 7 : $dia - 27;
    $posicionX = number_format(($posicionesColumnas[$columna] / 2027) * 100, 3, '.', '');
    $posicionY = number_format(($posicionesFilas[$fila] / 1520) * 100, 3, '.', '');
    $interior = '<span class="adv-puerta__numero" aria-hidden="true">' . $dia . '</span>'
        . '<span class="adv-puerta__icono fa ' . $etiqueta['icono'] . '" aria-hidden="true"></span>';
    if ($estado !== 'abierta' && $estado !== 'futura') {
        $interior .= '<span class="adv-puerta__estado">'
            . opg_adviento2026_escape($etiqueta['texto']) . '</span>';
    }
    if ($estado === 'abierta') {
        $rotulo .= ': ' . $entregas[$dia]['nombre'];
        $interior .= '<span class="adv-puerta__premio">'
            . opg_adviento2026_escape($entregas[$dia]['nombre']) . '</span>';
        $contenido = '<button type="button" class="adv-puerta adv-puerta--consultar" data-premio="'
            . opg_adviento2026_escape($entregas[$dia]['nombre']) . '" aria-label="'
            . opg_adviento2026_escape($rotulo . '. Ver premio') . '">' . $interior . '</button>';
    } elseif ($estado === 'disponible') {
        $textoAccion = opg_adviento2026_dia_recuperable($dia)
            && (int)$contexto['dia_actual'] !== $dia ? 'Abrir' : 'Abrir hoy';
        $contenido = '<form method="post" class="adv-form"><input type="hidden" name="action" value="reclamar">'
            . '<input type="hidden" name="dia" value="' . $dia . '"><input type="hidden" name="my_post_key" value="'
            . opg_adviento2026_escape($mybb->post_code) . '"><button type="submit" '
            . 'class="btn-op btn-op--primario adv-abrir" aria-label="Abrir la casilla ' . $dia . '">'
            . $interior . '<span class="adv-abrir__accion">' . $textoAccion . '</span></button></form>';
    } else {
        $contenido = '<div class="adv-puerta" aria-label="' . opg_adviento2026_escape($rotulo) . '">'
            . $interior . '</div>';
    }
    $adviento_dias .= '<li class="adv-dia adv-dia--' . opg_adviento2026_escape($estado)
        . '" data-dia="' . $dia . '" data-estado="' . opg_adviento2026_escape($estado)
        . '" style="--adv-x:' . $posicionX . '%;--adv-y:' . $posicionY . '%">'
        . $contenido . '</li>';
}

$estadosEvento = array(
    'pendiente' => 'El Adviento comienza el 1 de diciembre',
    'activo' => 'El regalo de hoy te esta esperando',
    'terminado' => 'El calendario ha terminado',
);
$adviento_estado = opg_adviento2026_escape($estadosEvento[$contexto['estado_evento']]);
$adviento_estado_clase = opg_adviento2026_escape($contexto['estado_evento']);
$adviento_progreso = count($entregas);
$adviento_progreso_porcentaje = (int)round(($adviento_progreso / 31) * 100);
$adviento_mensaje = $mensaje_adviento !== ''
    ? '<p class="adv-mensaje" role="status">' . opg_adviento2026_escape($mensaje_adviento) . '</p>' : '';

eval('$pagina = "' . $templates->get('op_adviento2026') . '";');
output_page($pagina);
