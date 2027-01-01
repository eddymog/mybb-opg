<?php
/** Rifa de Año Nuevo 2027: página pública (canjear, premios, tienda y estadísticas). */

define('IN_MYBB', 1);
define('THIS_SCRIPT', 'rifa2027.php');
require_once './../global.php';
require_once './functions/op_functions.php';
require_once MYBB_ROOT . 'inc/plugins/lib/rifa2027_vista.php';

global $mybb, $db, $header, $headerinclude, $footer;

function rf_e($valor)
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function rf_respuesta_json($respuesta, $http)
{
    http_response_code((int)$http);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE);
    if (!defined('RIFA_PRUEBAS')) {
        exit;
    }
}

function rf_http($codigo)
{
    $mapa = array(
        'invalid_csrf' => 403, 'not_eligible' => 403, 'invalid_request' => 422,
        'not_started' => 409, 'paused' => 409, 'finished' => 409, 'quota_reached' => 409, 'no_tickets' => 409,
        'not_active' => 409, 'no_nikas' => 409, 'nothing_refundable' => 409,
        'delivery_failed' => 500, 'busy' => 503,
    );
    return isset($mapa[$codigo]) ? $mapa[$codigo] : 400;
}

$uid = (int)$mybb->user['uid'];
$pideJson = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($uid <= 0) {
    if ($pideJson) {
        rf_respuesta_json(opg_rifa_respuesta(false, 'not_eligible', 'Inicia sesión para participar.'), 401);
        return;
    }
    error_no_permission();
}
if (!does_ficha_exist($uid)) {
    if ($pideJson) {
        rf_respuesta_json(opg_rifa_respuesta(false, 'not_eligible', 'Necesitas una ficha aprobada para participar.'), 403);
        return;
    }
    error_no_permission();
}

if (!opg_rifa_tablas_listas()) {
    error_no_permission();
}

if ($pideJson) {
    if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
        rf_respuesta_json(opg_rifa_respuesta(false, 'invalid_csrf', 'La sesión caducó. Recarga la página.'), 403);
        return;
    }
    $accion = $mybb->get_input('action');
    $clave = $mybb->get_input('clave');
    $usuario = (string)$mybb->user['username'];
    if ($accion === 'canjear') {
        $r = opg_rifa_canjear($uid, $clave, $usuario);
    } elseif ($accion === 'comprar') {
        $r = opg_rifa_comprar_papeleta($uid, $clave, $usuario);
    } elseif ($accion === 'devolver') {
        $r = opg_rifa_devolver_papeleta($uid, $clave, $usuario);
    } else {
        $r = opg_rifa_respuesta(false, 'invalid_request', 'Acción no reconocida.');
    }
    if ($r['success'] && is_array($r['data'])) {
        $p = opg_rifa_panel_jugador($uid);
        $r['data']['cupo_restante'] = $p['cupo_restante'];
        $r['data']['devolvible'] = $p['devolvible'];
        $r['data']['nikas'] = $p['nikas'];
        $r['data']['estado'] = $p['estado'];
    }
    rf_respuesta_json($r, $r['success'] ? 200 : rf_http($r['code']));
    return;
}

// Iconos de la rifa, independientes de la versión de Font Awesome del foro.
$rfIcono = function ($tipo) {
    $trazos = array(
        'ticket' => 'M2 5H22V9A3 3 0 0 0 22 15V19H2V15A3 3 0 0 0 2 9Z M15 5V7 M15 11V13 M15 17V19',
        'regalo' => 'M2 8H22V12H2Z M4 12V21H20V12 M12 8V21 M12 8C1 8 5 -4 12 8C19 -4 23 8 12 8Z',
        'tienda' => 'M2 3H5L8 16H20L22 7H6 M10 20A1 1 0 1 1 8 20A1 1 0 1 1 10 20 M20 20A1 1 0 1 1 18 20A1 1 0 1 1 20 20',
        'grafico' => 'M3 3V21H22 M8 16V11 M14 16V5 M20 16V8',
        'moneda' => 'M22 12A10 10 0 1 1 2 12A10 10 0 1 1 22 12 M8 16V8L16 16V8',
    );
    return '<svg class="rf-icono" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"><path d="' . $trazos[$tipo] . '"/></svg>';
};
$secciones = array(
    'canjear' => array('Canjear', 'ticket', 'newyear4.png'),
    'premios' => array('Premios', 'regalo', 'newyear2.png'),
    'tienda' => array('Tienda', 'tienda', 'newyear3.png'),
    'estadisticas' => array('Estadísticas', 'grafico', 'newyear1.png'),
);
$seccion = $mybb->get_input('seccion');
if (!isset($secciones[$seccion])) {
    $seccion = 'canjear';
}

$panel = opg_rifa_panel_jugador($uid);
$postKey = rf_e($mybb->post_code);
$estadoTexto = array('sin_iniciar' => 'Sin iniciar', 'en_curso' => 'En curso', 'pausada' => 'En pausa', 'terminada' => 'Terminada');
$unidades = opg_rifa_resumen_unidades();
$acentos = array(
    'comun' => 'var(--opg-gris-bloqueado)', 'infrecuente' => 'var(--opg-verde-exito)', 'raro' => 'var(--opg-azul)',
    'mitico' => 'var(--opg-morado)', 'legendario' => 'var(--opg-dorado)',
);
$pct = function ($f) { return number_format($f * 100, 2, ',', '.') . ' %'; };

/* MyBB reserva $nav para la ruta del foro. */
$rfTabs = '';
foreach ($secciones as $clave => $info) {
    $actual = $clave === $seccion ? ' aria-current="page"' : '';
    $rfTabs .= '<a class="rf-tab" href="?seccion=' . $clave . '#rf-menu"' . $actual . '>' . $rfIcono($info[1]) . rf_e($info[0]) . '</a>';
}
$banner = '<img class="rf-banner" src="/images/op/eventos/' . rf_e($secciones[$seccion][2]) . '" width="1000" height="75" alt="' . rf_e($secciones[$seccion][0]) . '">';
$resumen = '<div class="barra-espacio-op rf-saldo"><span>' . $rfIcono('ticket') . ' Papeletas <strong data-rf="papeletas">' . (int)$panel['papeletas'] . '</strong></span>'
    . '<span>' . $rfIcono('moneda') . ' Nikas <strong data-rf="nikas">' . (int)$panel['nikas'] . '</strong></span>'
    . '<span>' . $rfIcono('regalo') . ' Cupo diario <strong><span data-rf="cupo">' . (int)$panel['cupo_restante'] . '</span> / ' . (int)$panel['tope'] . '</strong></span></div>';
$resultado = '<div id="rf-resultado" class="rf-resultado" role="status"></div>';
$cuerpo = '';
if ($seccion === 'canjear') {
    $motivo = opg_rifa_motivo_sin_canje($panel);
    $cuerpo = '<section class="rf-billete"><div class="rf-sorteo">'
        . '<h2>Canjear una papeleta</h2><p>Cada papeleta te da un premio al azar.</p>'
        . '<button type="button" class="btn-op btn-op--primario" id="rf-canjear" data-accion="canjear"' . ($motivo !== '' ? ' disabled' : '') . '>' . $rfIcono('ticket') . ' Canjear 1 papeleta</button>'
        . '<p id="rf-motivo"' . ($motivo === '' ? ' hidden' : '') . '>' . rf_e($motivo) . '</p>' . $resultado . '</div>'
        . '<div class="rf-talon"><span>Canjes disponibles hoy</span><strong><span data-rf="cupo">' . (int)$panel['cupo_restante'] . '</span> de ' . (int)$panel['tope'] . '</strong>'
        . '<div class="rf-marcas" aria-hidden="true">';
    for ($i = 0; $i < $panel['tope']; $i++) {
        $cuerpo .= '<span data-disponible="' . (int)($i < $panel['cupo_restante']) . '">' . $rfIcono('ticket') . '</span>';
    }
    $cuerpo .= '</div><span>El cupo se renueva en</span><b id="rf-cuenta" data-reinicio="' . (int)$panel['reinicio'] . '" data-ahora="' . (int)$panel['ahora'] . '">--:--:--</b>'
        . '<small>06:00, hora de Madrid</small></div></section>'
        . '<p class="rf-nota">Los canjes diarios no se acumulan. Tus papeletas se conservan hasta que las uses. La rifa termina cuando se entrega el último premio limitado.</p>';
} elseif ($seccion === 'premios') {
    $cuerpo .= '<section class="rf-caja"><h2 class="rf-seccion-titulo">Premios y probabilidades</h2>'
        . '<p class="rf-nota">Primero se sortea el tier y luego el premio. Los tiers agotados salen del sorteo.'
        . ' Quedan <strong>' . (int)$unidades['restantes'] . '</strong> de <strong>' . (int)$unidades['iniciales'] . '</strong> premios limitados.</p>';
    foreach (opg_rifa_premios_publicos() as $tier => $g) {
        if (!$g['premios']) {
            continue;
        }
        $pesoActual = array_sum(array_column($g['premios'], 'probabilidad'));
        $filas = '';
        foreach ($g['premios'] as $p) {
            $disp = $p['ilimitado'] ? 'Ilimitado' : ($p['agotado'] ? '<span class="rf-mal">Agotado</span>' : 'Quedan ' . (int)$p['restantes'] . ' de ' . (int)$p['iniciales']);
            $filas .= '<tr' . ($p['agotado'] ? ' class="rf-agotado"' : '') . '><td><strong>' . rf_e($p['nombre']) . '</strong><br><small>' . rf_e($p['entrega']) . '</small></td><td>' . $disp . '</td><td>' . rf_e($pct($p['probabilidad'])) . '</td></tr>';
        }
        $cuerpo .= '<div class="rf-grupo" style="--rf-acento: ' . $acentos[$tier] . ';"><div class="barra-op bbox rf-grupo-barra"><span class="barra-texto-op">' . rf_e($g['nombre']) . ' (' . $pct($pesoActual) . ')</span></div>'
            . '<div class="barra-espacio-op bbox rf-grupo-cuerpo"><div class="rf-scroll"><table class="rf-tabla"><thead><tr><th>Premio</th><th>Disponibilidad</th><th>Probabilidad</th></tr></thead><tbody>' . $filas . '</tbody></table></div></div></div>';
    }
    if (empty($filas)) {
        $cuerpo .= '<p class="opg-vacio">Todavía no hay premios en el catálogo.</p>';
    }
    $cuerpo .= '</section>';
} elseif ($seccion === 'tienda') {
    $puedeComprar = opg_rifa_estado_permite($panel['estado'], 'comprar') && $panel['nikas'] >= $panel['precio'];
    $motivoCompra = !opg_rifa_estado_permite($panel['estado'], 'comprar') ? 'Las papeletas solo se pueden comprar mientras la rifa está en curso.'
        : ($panel['nikas'] < $panel['precio'] ? 'No tienes Nikas suficientes.' : '');
    $precio = (int)$panel['precio'];
    $cuerpo = '<div class="rf-tienda"><section class="opg-card"><h2>Comprar papeletas</h2>'
        . '<p>Por ' . $precio . ' Nikas recibes una papeleta. Puedes comprar tantas como quieras mientras dure la rifa.</p>'
        . '<p id="rf-motivo-compra"' . ($motivoCompra === '' ? ' hidden' : '') . '>' . rf_e($motivoCompra) . '</p>'
        . '<button type="button" class="btn-op btn-op--primario" id="rf-comprar" data-accion="comprar" data-precio="' . $precio . '"' . ($puedeComprar ? '' : ' disabled') . '>Comprar 1 por ' . $precio . ' Nikas</button></section>'
        . '<section class="opg-card"><h2>Devolver papeletas</h2><p>Solo puedes devolver las que compraste con Nikas, incluso después de la rifa.</p>'
        . '<p>Disponibles para devolver <strong data-rf="devolvible">' . (int)$panel['devolvible'] . '</strong></p>'
        . '<button type="button" class="btn-op btn-op--secundario" id="rf-devolver" data-accion="devolver"' . ($panel['devolvible'] > 0 ? '' : ' disabled') . '>Devolver 1 por ' . $precio . ' Nikas</button></section></div>' . $resultado;
} else {
    $s = opg_rifa_estadisticas($uid);
    $teselas = '';
    foreach (opg_rifa_tiers() as $tier => $info) {
        $teselas .= '<div class="rf-tier" style="--rf-acento: ' . $acentos[$tier] . ';"><span class="rf-tier-nombre">' . rf_e($info['nombre']) . '</span><span class="rf-tier-pct">' . (int)$s['por_tier'][$tier]
            . '</span><span class="rf-tier-dato">canjes (tuyos: ' . (int)$s['mios'][$tier] . ')</span></div>';
    }
    $lista = function ($filas, $vacio) use ($secciones) {
        if (!$filas) {
            return '<p class="opg-vacio">' . rf_e($vacio) . '</p>';
        }
        $html = '<ul class="rf-lista-plana">';
        foreach ($filas as $f) {
            $html .= '<li><strong>' . rf_e($f['personaje'] !== null && $f['personaje'] !== '' ? $f['personaje'] : 'Un personaje') . '</strong> obtuvo <strong>' . rf_e($f['nombre']) . '</strong> <small>(' . rf_e(date('d/m H:i', (int)$f['fecha'])) . ')</small></li>';
        }
        return $html . '</ul>';
    };
    $ranking = '';
    foreach ($s['ranking'] as $i => $f) {
        $ranking .= '<tr><td>' . ($i + 1) . '</td><td>' . rf_e($f['personaje'] !== null && $f['personaje'] !== '' ? $f['personaje'] : 'Un personaje') . '</td><td>' . (int)$f['n'] . '</td></tr>';
    }
    $cuerpo .= '<section class="rf-caja"><h2 class="rf-seccion-titulo">Resumen</h2><div class="rf-chips"><span class="rf-total">Canjes totales: <strong>' . (int)$s['canjes'] . '</strong></span>'
        . '<span class="rf-total">Participantes: <strong>' . (int)$s['personas'] . '</strong></span>'
        . '<span class="rf-total">Premios restantes: <strong>' . (int)$unidades['restantes'] . ' de ' . (int)$unidades['iniciales'] . '</strong></span>'
        . '<span class="rf-total">Tus canjes: <strong>' . (int)$s['mis_canjes'] . '</strong></span></div></section>'
        . '<section class="rf-caja"><h2 class="rf-seccion-titulo">Canjes por tier</h2><div class="rf-tiers">' . $teselas . '</div></section>'
        . '<section class="rf-caja"><h2 class="rf-seccion-titulo">Premios míticos y legendarios</h2>' . $lista($s['raros'], 'Todavía no ha salido ningún premio Mítico ni Legendario.') . '</section>'
        . '<section class="rf-caja"><h2 class="rf-seccion-titulo">Últimos premios</h2>' . $lista($s['ultimos'], 'Todavía no hay canjes.') . '</section>'
        . '<section class="rf-caja"><h2 class="rf-seccion-titulo">Clasificación por canjes</h2>' . ($ranking === '' ? '<p class="opg-vacio">Todavía no hay canjes.</p>'
            : '<div class="rf-scroll"><table class="rf-tabla"><thead><tr><th>#</th><th>Personaje</th><th>Canjes</th></tr></thead><tbody>' . $ranking . '</tbody></table></div>') . '</section>';
}

$pagina = '<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Rifa de Año Nuevo 2027</title>' . $headerinclude
    . '<link rel="stylesheet" href="/jscripts/rifa2027.css?v=2"></head><body>' . $header
    . '<div class="indice rifa-publica"><div class="mainBackground"><div class="secondBackground"><div class="thirdBackground">'
    . '<div><div class="barra-op rf-titulo"><h1 class="barra-texto-op">Rifa de Año Nuevo 2027</h1>'
    . '<span class="rf-estado">' . rf_e($estadoTexto[$panel['estado']]) . '</span></div>' . $resumen . '</div>'
    . '<nav id="rf-menu" class="rf-tabs" aria-label="Secciones de la rifa">' . $rfTabs . '</nav>'
    . $banner . '<div id="rf-app" data-estado="' . rf_e($panel['estado']) . '" data-postkey="' . $postKey . '">' . $cuerpo . '</div>'
    . '</div></div></div></div><script src="/jscripts/rifa2027.js?v=2"></script>' . $footer . '</body></html>';
output_page($pagina);
