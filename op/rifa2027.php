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
        'not_started' => 409, 'inactive' => 403, 'paused' => 409, 'finished' => 409, 'quota_reached' => 409, 'no_tickets' => 409,
        'not_active' => 409, 'no_nikas' => 409,
        'delivery_failed' => 500, 'busy' => 503,
    );
    return isset($mapa[$codigo]) ? $mapa[$codigo] : 400;
}

$uid = (int)$mybb->user['uid'];
header('Cache-Control: no-store');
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
    } elseif ($accion === 'probar_canje') {
        if (!function_exists('is_staff') || !is_staff($uid)) {
            rf_respuesta_json(opg_rifa_respuesta(false, 'not_eligible', 'Solo el staff puede probar el canje.'), 403);
            return;
        }
        $r = opg_rifa_probar_canje($uid, $mybb->get_input('tier'));
    } elseif ($accion === 'comprar') {
        $cantidad = $mybb->get_input('cantidad');
        // Las páginas anteriores enviaban la compra individual sin cantidad.
        if ($cantidad === '' && !isset($mybb->input['cantidad'])) {
            $cantidad = 1;
        }
        $r = opg_rifa_comprar_papeleta($uid, $clave, $usuario, null, $cantidad);
    } else {
        $r = opg_rifa_respuesta(false, 'invalid_request', 'Acción no reconocida.');
    }
    if ($r['success'] && is_array($r['data'])) {
        $p = opg_rifa_panel_jugador($uid);
        if ($accion === 'canjear' || $accion === 'probar_canje') {
            $premios = opg_rifa_premios_listar();
            $arte = opg_rifa_ilustraciones($premios);
            $r['data']['imagen'] = $arte[$r['data']['premio_id']]['url'] ?? '';
            unset($r['data']['premio_id']);
            $r['data']['rareza'] = opg_rifa_tiers()[$r['data']['tier']]['nombre'];
        }
        $r['data']['cupo_restante'] = $p['cupo_restante'];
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
$catalogo = opg_rifa_premios_listar();
$unidades = opg_rifa_resumen_unidades($catalogo);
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
$rfArte = opg_rifa_ilustraciones($catalogo);
$rfImagen = function ($url, $alternativa) {
    return '<span class="rf-imagen">' . $alternativa . ($url === '' ? '' : '<img src="' . rf_e($url) . '" alt="" loading="lazy" referrerpolicy="no-referrer">') . '</span>';
};
$rfObjeto = function ($id) use ($rfArte, $rfImagen, $rfIcono) {
    $obj = $rfArte[$id] ?? array();
    $simbolo = array('nikas' => 'N', 'berries' => 'B', 'experiencia' => 'EXP', 'puntos_oficio' => 'PO');
    return $rfImagen($obj['url'] ?? '', $simbolo[$obj['tipo'] ?? ''] ?? $rfIcono('regalo'));
};
$rfAvatar = function ($fila) use ($rfImagen) {
    return $rfImagen(opg_rifa_url_imagen($fila['avatar1']), '★');
};
$rfBoleto = $rfImagen($rfArte[0]['url'], $rfIcono('ticket'));
$rfTiers = opg_rifa_tiers();
$rfLista = function ($filas, $vacio, $personal = false) use ($rfObjeto, $rfAvatar, $acentos, $rfTiers) {
    if (!$filas) {
        return '<p class="rf-vacio">' . rf_e($vacio) . '</p>';
    }
    $html = '<ul class="rf-lista">';
    foreach ($filas as $f) {
        $tier = $f['tier'];
        $autor = $personal ? '' : $rfAvatar($f) . '<strong>' . rf_e($f['personaje'] ?: 'Personaje') . '</strong>';
        $html .= '<li style="--rf-acento:' . $acentos[$tier] . '">' . $autor . $rfObjeto($f['premio_id'])
            . '<span><b>' . rf_e($f['nombre']) . '</b><small>' . rf_e($rfTiers[$tier]['nombre']) . '</small></span>'
            . '<time>' . date('d/m · H:i', (int)$f['fecha']) . '</time></li>';
    }
    return $html . '</ul>';
};
$resumen .= '<div class="rf-progreso"><b>Premios limitados disponibles</b>'
    . '<progress aria-label="Premios limitados disponibles" max="' . max(1, $unidades['iniciales']) . '" value="' . $unidades['restantes'] . '"></progress>'
    . '<strong>' . $unidades['restantes'] . ' de ' . $unidades['iniciales'] . '</strong></div>';
$resultado = '<div id="rf-resultado" class="rf-resultado" role="status"></div>';
$cuerpo = '';
if ($seccion === 'canjear') {
    $motivo = opg_rifa_motivo_sin_canje($panel);
    $rfHerramientasStaff = '';
    if (function_exists('is_staff') && is_staff($uid)) {
        $opcionesTier = '<option value="">Al azar</option>';
        foreach ($rfTiers as $claveTier => $infoTier) {
            $opcionesTier .= '<option value="' . rf_e($claveTier) . '">' . rf_e($infoTier['nombre']) . '</option>';
        }
        $rfHerramientasStaff = '<details class="rf-staff"><summary>Herramientas de staff: probar el canje</summary>'
            . '<p>Hace un canje de verdad (sorteo y entrega) y lo revierte al instante. No gasta papeletas ni stock y funciona aunque la rifa no haya empezado.</p>'
            . '<label for="rf-prueba-tier">Tier</label> <select id="rf-prueba-tier">' . $opcionesTier . '</select> '
            . '<button type="button" class="opg-chip" id="rf-probar">Probar (no guarda nada)</button></details>';
    }
    $cuerpo = '<section class="rf-billete"><div class="rf-sorteo"><div class="rf-deseo">' . $rfBoleto . '<b>Deseo · 2027</b></div>'
        . '<h2>Canjear una papeleta</h2><p>Cada papeleta te da un premio al azar.</p>'
        . '<button type="button" class="btn-op btn-op--primario" id="rf-canjear" data-accion="canjear"' . ($motivo !== '' ? ' disabled' : '') . '>' . $rfIcono('ticket') . ' Canjear 1 papeleta</button>'
        . '<p id="rf-motivo"' . ($motivo === '' ? ' hidden' : '') . '>' . rf_e($motivo) . '</p>' . $resultado . $rfHerramientasStaff . '</div>'
        . '<div class="rf-talon"><span>Canjes disponibles hoy</span><strong><span data-rf="cupo">' . (int)$panel['cupo_restante'] . '</span> de ' . (int)$panel['tope'] . '</strong>'
        . '<div class="rf-marcas" aria-hidden="true">';
    for ($i = 0; $i < $panel['tope']; $i++) {
        $cuerpo .= '<span data-disponible="' . (int)($i < $panel['cupo_restante']) . '">' . $rfIcono('ticket') . '</span>';
    }
    $cuerpo .= '</div><span>El cupo se renueva en</span><b id="rf-cuenta" data-reinicio="' . (int)$panel['reinicio'] . '" data-ahora="' . (int)$panel['ahora'] . '">--:--:--</b>'
        . '<small>06:00, hora de Madrid</small></div></section>'
        . '<p class="rf-nota">Los canjes diarios no se acumulan. Tus papeletas se conservan hasta que las uses. La rifa termina cuando se entrega el último premio limitado.</p>';
    $historial = opg_rifa_historial($uid);
    $cuerpo .= '<section class="rf-caja"><h2 class="rf-seccion-titulo">Mis premios</h2>'
        . $rfLista(array_slice($historial, 0, 5), 'Todavía no has canjeado ninguna papeleta.', true);
    if (count($historial) > 5) {
        $cuerpo .= '<details><summary>Ver premios anteriores</summary>' . $rfLista(array_slice($historial, 5), '', true) . '</details>';
    }
    $cuerpo .= '</section>';
} elseif ($seccion === 'premios') {
    $cuerpo = '<p>Primero se sortea la rareza y luego el premio. Cada porcentaje indica tu probabilidad por canje. Las rarezas agotadas salen del sorteo.</p>';
    if (!$catalogo) {
        $cuerpo .= '<p class="rf-vacio">Todavía no hay premios en el catálogo.</p>';
    }
    foreach (array_reverse(opg_rifa_premios_publicos($catalogo)) as $tier => $g) {
        if (!$g['premios']) {
            continue;
        }
        $peso = array_sum(array_column($g['premios'], 'probabilidad'));
        $cuerpo .= '<section class="rf-caja" style="--rf-acento:' . $acentos[$tier] . '"><h2 class="rf-seccion-titulo">'
            . rf_e($g['nombre']) . ' (' . $pct($peso) . ')</h2><div class="rf-coleccion">';
        foreach ($g['premios'] as $p) {
            $detalle = $rfArte[$p['id']]['texto'];
            $stock = $p['ilimitado'] ? 'Ilimitado' : 'Quedan ' . $p['restantes'] . ' de ' . $p['iniciales'];
            $cuerpo .= '<article class="rf-carta' . ($p['agotado'] ? ' rf-agotado' : '') . '"><div class="rf-arte">' . $rfObjeto($p['id'])
                . ($p['agotado'] ? '<b>Agotado</b>' : '') . '</div><h3>' . rf_e($p['nombre']) . '</h3>'
                . '<span>' . rf_e($p['entrega']) . '</span>'
                . ($detalle === '' ? '' : '<details><summary>Descripción</summary><p>' . rf_e($detalle) . '</p></details>')
                . '<div class="rf-stock"><span>' . $stock . '</span><b>' . $pct($p['probabilidad']) . '</b></div>'
                . ($p['ilimitado'] ? '' : '<progress aria-label="' . rf_e($stock) . '" max="' . max(1, $p['iniciales']) . '" value="' . $p['restantes'] . '"></progress>') . '</article>';
        }
        $cuerpo .= '</div></section>';
    }
} elseif ($seccion === 'tienda') {
    $precio = (int)$panel['precio'];
    $abierta = $panel['estado'] === 'en_curso' && $precio > 0;
    $maximo = $abierta ? intdiv(max(0, $panel['nikas']), $precio) : 0;
    $bloqueado = $maximo ? '' : ' disabled';
    $cuerpo = '<section class="rf-tienda opg-card"><h2>Comprar papeletas</h2>'
        . '<div class="rf-cambio"><div><b class="rf-moneda">N</b>' . $precio . ' Nikas</div><span aria-hidden="true">→</span><div>' . $rfBoleto . '1 papeleta</div></div>'
        . '<label for="rf-cantidad">Cantidad de papeletas</label><div class="rf-pasos">'
        . '<button type="button" data-paso="-1" aria-label="Restar una" disabled>−</button>'
        . '<input id="rf-cantidad" type="number" inputmode="numeric" min="1" max="' . max(1, $maximo) . '" value="1"' . $bloqueado . '>'
        . '<button type="button" data-paso="1" aria-label="Sumar una"' . ($maximo > 1 ? '' : ' disabled') . '>+</button></div>'
        . '<p id="rf-saldo-final" aria-live="polite"></p><p id="rf-motivo-compra"' . ($maximo ? ' hidden' : '') . '>'
        . ($abierta ? 'No tienes Nikas suficientes.' : 'Solo puedes comprar durante la rifa.') . '</p>'
        . '<button type="button" class="btn-op btn-op--primario" id="rf-comprar" data-accion="comprar" data-precio="' . $precio . '"' . $bloqueado . '>Comprar por ' . $precio . ' Nikas</button>'
        . '<small>La compra es definitiva. El cupo diario solo se aplica a los canjes.</small>' . $resultado . '</section>';
} else {
    $s = opg_rifa_estadisticas($uid, $mybb->get_input('pagina'));
    $cuerpo = '<div class="rf-chips"><span>Canjes totales: <strong>' . $s['canjes'] . '</strong></span>'
        . '<span>Participantes: <strong>' . $s['personas'] . '</strong></span><span>Tus canjes: <strong>' . $s['mis_canjes'] . '</strong></span>'
        . '<span>Tu puesto por canjes <strong>' . ($s['posicion'] ? '#' . $s['posicion'] : 'Sin puesto') . '</strong></span></div>'
        . '<h2 class="rf-seccion-titulo">Podio de premios legendarios</h2>';
    if (!$s['podio']) {
        $cuerpo .= '<p class="rf-vacio">El primer premio legendario abrirá el podio.</p>';
    } else {
        $cuerpo .= '<ol class="rf-podio">';
        foreach ($s['podio'] as $i => $jugador) {
            $cuerpo .= '<li><b>#' . ($i + 1) . '</b>' . $rfAvatar($jugador) . '<strong>' . rf_e($jugador['personaje'] ?: 'Personaje')
                . '</strong>' . (int)$jugador['legendarios'] . ((int)$jugador['legendarios'] === 1 ? ' legendario' : ' legendarios') . '</li>';
        }
        $cuerpo .= '</ol>';
    }
    $cuerpo .= '<section class="rf-caja"><h2 class="rf-seccion-titulo">Premios por rareza</h2><div class="rf-grafico">';
    foreach (array_reverse($rfTiers) as $tier => $info) {
        $cuerpo .= '<div style="--rf-acento:' . $acentos[$tier] . '"><b>' . rf_e($info['nombre']) . '</b>'
            . '<progress aria-label="' . rf_e($info['nombre']) . '" max="' . max(1, $s['canjes']) . '" value="' . $s['por_tier'][$tier] . '"></progress>'
            . '<span>' . $s['por_tier'][$tier] . ' en total · ' . $s['mios'][$tier] . ' tuyos</span></div>';
    }
    $cuerpo .= '</div></section><h2 class="rf-seccion-titulo">Clasificación por canjes</h2>';
    $cuerpo .= !$s['ranking'] ? '<p class="rf-vacio">Todavía no hay canjes.</p>' : '<ol class="rf-ranking">';
    foreach ($s['ranking'] as $i => $jugador) {
        $cuerpo .= '<li><b>#' . ($i + 1) . '</b>' . $rfAvatar($jugador) . '<strong>' . rf_e($jugador['personaje'] ?: 'Personaje') . '</strong><span>' . (int)$jugador['n'] . ' canjes</span></li>';
    }
    $cuerpo .= ($s['ranking'] ? '</ol>' : '') . '<h2 class="rf-seccion-titulo">Míticos y legendarios</h2>' . $rfLista($s['raros'], 'Aún no hay premios de estas rarezas.')
        . '<h2 class="rf-seccion-titulo" id="rf-ultimos">Últimos premios</h2>' . $rfLista($s['ultimos'], 'Todavía no hay canjes.');
    foreach (array(-1 => 'Anteriores', 1 => 'Siguientes') as $paso => $texto) {
        $paginaDestino = $s['pagina'] + $paso;
        if ($paginaDestino >= 1 && $paginaDestino <= ceil($s['canjes'] / 25)) {
            $cuerpo .= '<a class="opg-chip" href="?seccion=estadisticas&amp;pagina=' . $paginaDestino . '#rf-ultimos">' . $texto . '</a>';
        }
    }
}
if ($seccion === 'canjear' || $seccion === 'tienda') {
    $cuerpo .= '<dialog id="rf-dialogo" aria-labelledby="rf-pregunta"><form method="dialog"><div id="rf-emblema"></div>'
        . '<h2 id="rf-pregunta"></h2><p id="rf-detalle"></p><div class="rf-decision"><button value="cancelar" class="opg-chip">Cancelar</button>'
        . '<button value="aceptar" class="btn-op btn-op--primario">Confirmar</button></div></form></dialog>';
}
if ($seccion === 'canjear') {
    $cuerpo .= '<dialog id="rf-video-dialogo" aria-label="Vídeo de Año Nuevo"><div class="rf-video-marco"><video id="rf-video" src="/images/op/eventos/newyear6.mp4" playsinline preload="auto"></video></div>'
        . '<button type="button" class="opg-chip" id="rf-video-saltar">Saltar</button></dialog>';
}

$pagina = '<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Rifa de Año Nuevo 2027</title>' . $headerinclude
    . '<link rel="stylesheet" href="/jscripts/rifa2027.css?v=13"></head><body>' . $header
    . '<div class="indice rifa-publica"><div class="mainBackground"><div class="secondBackground"><div class="thirdBackground">'
    . '<div class="rf-felicitacion" role="note"><span aria-hidden="true">✦</span><div><strong>¡Feliz año nuevo!</strong><span>Muchas gracias por ser parte de One Piece Gaiden.</span></div><span aria-hidden="true">✦</span></div>'
    . '<div><div class="barra-op rf-titulo"><h1 class="barra-texto-op">Rifa de Año Nuevo 2027</h1>'
    . '<span class="rf-estado">' . rf_e($estadoTexto[$panel['estado']]) . '</span></div>' . $resumen . '</div>'
    . '<nav id="rf-menu" class="rf-tabs" aria-label="Secciones de la rifa">' . $rfTabs . '</nav>'
    . $banner . '<div id="rf-app" data-estado="' . rf_e($panel['estado']) . '" data-postkey="' . $postKey . '">' . $cuerpo . '</div>'
    . '</div></div></div></div><script src="/jscripts/rifa2027.js?v=8"></script>' . $footer . '</body></html>';
output_page($pagina);
