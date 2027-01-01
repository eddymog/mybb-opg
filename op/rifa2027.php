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
        $r['data']['estado'] = $p['estado'];
    }
    rf_respuesta_json($r, $r['success'] ? 200 : rf_http($r['code']));
    return;
}

$secciones = array(
    'canjear' => array('Canjear', 'fa-ticket', 'newyear4.png'),
    'premios' => array('Premios', 'fa-gift', 'newyear2.png'),
    'tienda' => array('Tienda', 'fa-shopping-cart', 'newyear3.png'),
    'estadisticas' => array('Estadísticas', 'fa-bar-chart', 'newyear1.png'),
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

/* Pestañas */
$nav = '';
foreach ($secciones as $clave => $info) {
    $nav .= '<a class="opg-chip rf-tab' . ($clave === $seccion ? ' activo' : '') . '" href="?seccion=' . $clave . '"><span class="fa ' . $info[1] . '" aria-hidden="true"></span> ' . rf_e($info[0]) . '</a>';
}

$cuerpo = '';
$banner = '<div class="rf-banner"><img src="/images/op/eventos/' . rf_e($secciones[$seccion][2]) . '" alt="' . rf_e($secciones[$seccion][0]) . '" onerror="this.parentNode.style.display=\'none\'"></div>';

$resumen = '<div class="rf-chips"><span class="opg-chip">Rifa: <strong>' . rf_e($estadoTexto[$panel['estado']]) . '</strong></span>'
    . '<span class="opg-chip">Tus papeletas: <strong data-rf="papeletas">' . (int)$panel['papeletas'] . '</strong></span>'
    . '<span class="opg-chip">Tus Nikas: <strong data-rf="nikas">' . (int)$panel['nikas'] . '</strong></span></div>';

if ($seccion === 'canjear') {
    $motivo = opg_rifa_motivo_sin_canje($panel);
    $cuerpo .= '<section class="rf-caja"><h2 class="rf-seccion-titulo">Canjear una papeleta</h2>'
        . '<p class="rf-nota">Cada papeleta se canjea por un premio al azar. Puedes hacer hasta ' . (int)$panel['tope'] . ' canjes al día. El día cambia a las 06:00 (hora de Madrid) y los canjes no usados no se acumulan.</p>'
        . '<div class="rf-cifras"><div class="rf-cifra"><span class="rf-cifra-n" data-rf="cupo">' . (int)$panel['cupo_restante'] . '</span><span>canjes disponibles hoy</span></div>'
        . '<div class="rf-cifra"><span class="rf-cifra-n" id="rf-cuenta" data-reinicio="' . (int)$panel['reinicio'] . '" data-ahora="' . (int)$panel['ahora'] . '">--:--:--</span><span>para el próximo reinicio</span></div></div>'
        . '<p class="aviso alerta" id="rf-motivo"' . ($motivo === '' ? ' hidden' : '') . '>' . rf_e($motivo) . '</p>'
        . '<div class="rf-botones"><button type="button" class="btn-op btn-op--primario" id="rf-canjear" data-accion="canjear"' . ($motivo !== '' ? ' disabled' : '') . '>Canjear 1 papeleta</button></div>'
        . '<div id="rf-resultado" class="rf-resultado" aria-live="polite"></div></section>';
} elseif ($seccion === 'premios') {
    $cuerpo .= '<section class="rf-caja"><h2 class="rf-seccion-titulo">Premios y probabilidades</h2>'
        . '<p class="rf-nota">Cada tier tiene una probabilidad fija. Dentro del tier, cada premio pesa según las unidades que le quedan, así que su probabilidad cambia a medida que se agotan. La rifa termina cuando se agota el último premio limitado.'
        . ' Quedan <strong>' . (int)$unidades['restantes'] . '</strong> de <strong>' . (int)$unidades['iniciales'] . '</strong> premios limitados.</p>';
    foreach (opg_rifa_premios_publicos() as $tier => $g) {
        if (!$g['premios']) {
            continue;
        }
        $filas = '';
        foreach ($g['premios'] as $p) {
            $disp = $p['ilimitado'] ? 'Ilimitado' : ($p['agotado'] ? '<span class="rf-mal">Agotado</span>' : 'Quedan ' . (int)$p['restantes'] . ' de ' . (int)$p['iniciales']);
            $filas .= '<tr' . ($p['agotado'] ? ' class="rf-agotado"' : '') . '><td><strong>' . rf_e($p['nombre']) . '</strong><br><small>' . rf_e($p['entrega']) . '</small></td><td>' . $disp . '</td><td>' . rf_e($pct($p['probabilidad'])) . '</td></tr>';
        }
        $cuerpo .= '<div class="rf-grupo" style="--rf-acento: ' . $acentos[$tier] . ';"><div class="barra-op bbox rf-grupo-barra"><span class="barra-texto-op">' . rf_e($g['nombre']) . ' (' . (int)$g['peso'] . ' %)</span></div>'
            . '<div class="barra-espacio-op bbox rf-grupo-cuerpo"><div class="rf-scroll"><table class="rf-tabla"><thead><tr><th>Premio</th><th>Disponibilidad</th><th>Probabilidad por canje</th></tr></thead><tbody>' . $filas . '</tbody></table></div></div></div>';
    }
    $cuerpo .= '</section>';
} elseif ($seccion === 'tienda') {
    $puedeComprar = opg_rifa_estado_permite($panel['estado'], 'comprar') && $panel['nikas'] >= $panel['precio'];
    $motivoCompra = !opg_rifa_estado_permite($panel['estado'], 'comprar') ? 'Las papeletas solo se pueden comprar mientras la rifa está en curso.'
        : ($panel['nikas'] < $panel['precio'] ? 'No tienes Nikas suficientes.' : '');
    $cuerpo .= '<section class="rf-caja"><h2 class="rf-seccion-titulo">Tienda de papeletas</h2>'
        . '<p class="rf-nota">Cada papeleta cuesta <strong>' . (int)$panel['precio'] . ' Nikas</strong>. No hay límite de compra. Puedes devolver las papeletas que compraste con Nikas y recuperar su precio, en cualquier momento, aunque la rifa esté en pausa o haya terminado.</p>'
        . '<p class="aviso alerta" id="rf-motivo-compra"' . ($motivoCompra === '' ? ' hidden' : '') . '>' . rf_e($motivoCompra) . '</p>'
        . '<div class="rf-botones"><button type="button" class="btn-op btn-op--primario" id="rf-comprar" data-accion="comprar" data-precio="' . (int)$panel['precio'] . '"' . ($puedeComprar ? '' : ' disabled') . '>Comprar 1 papeleta (' . (int)$panel['precio'] . ' Nikas)</button>'
        . '<button type="button" class="btn-op btn-op--secundario" id="rf-devolver" data-accion="devolver"' . ($panel['devolvible'] > 0 ? '' : ' disabled') . '>Devolver 1 papeleta (+' . (int)$panel['precio'] . ' Nikas)</button></div>'
        . '<p class="rf-nota">Papeletas que puedes devolver ahora: <strong data-rf="devolvible">' . (int)$panel['devolvible'] . '</strong></p>'
        . '<div id="rf-resultado" class="rf-resultado" aria-live="polite"></div></section>';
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
    $cuerpo .= '<section class="rf-caja"><h2 class="rf-seccion-titulo">Resumen</h2><div class="rf-chips"><span class="opg-chip">Canjes totales: <strong>' . (int)$s['canjes'] . '</strong></span>'
        . '<span class="opg-chip">Personas participando: <strong>' . (int)$s['personas'] . '</strong></span>'
        . '<span class="opg-chip">Premios limitados que quedan: <strong>' . (int)$unidades['restantes'] . ' de ' . (int)$unidades['iniciales'] . '</strong></span>'
        . '<span class="opg-chip">Tus canjes: <strong>' . (int)$s['mis_canjes'] . '</strong></span></div></section>'
        . '<section class="rf-caja"><h2 class="rf-seccion-titulo">Canjes por tier</h2><div class="rf-tiers">' . $teselas . '</div></section>'
        . '<section class="rf-caja"><h2 class="rf-seccion-titulo">Últimos premios raros</h2>' . $lista($s['raros'], 'Todavía no ha salido ningún premio Mítico ni Legendario.') . '</section>'
        . '<section class="rf-caja"><h2 class="rf-seccion-titulo">Últimos premios</h2>' . $lista($s['ultimos'], 'Todavía no hay canjes.') . '</section>'
        . '<section class="rf-caja"><h2 class="rf-seccion-titulo">Quién más ha canjeado</h2>' . ($ranking === '' ? '<p class="opg-vacio">Todavía no hay canjes.</p>'
            : '<div class="rf-scroll"><table class="rf-tabla"><thead><tr><th>#</th><th>Personaje</th><th>Canjes</th></tr></thead><tbody>' . $ranking . '</tbody></table></div>') . '</section>';
}

$estilos = '<style>
.rifa-publica .thirdBackground { width: 100%; max-width: 1030px; gap: var(--opg-espacio-5); text-align: left; min-width: 0; }
.rifa-publica .thirdBackground > * { min-width: 0; max-width: 100%; }
.rifa-publica .secondBackground, .rifa-publica .mainBackground { max-width: 100%; box-sizing: border-box; }
.rifa-publica .barra-espacio-op { height: auto; }
.rf-titulo { padding: var(--opg-espacio-2); }
.rf-titulo .barra-texto-op { font-size: 26px; letter-spacing: 2px; text-shadow: 2px 2px 0 black; }
.rf-descripcion { font-family: var(--opg-fuente-cuerpo); font-size: 13px; color: var(--opg-marron); padding: 10px 14px; line-height: 1.5; }
.rf-banner img { display: block; width: 100%; height: auto; border: 2px solid var(--opg-tinta); border-radius: var(--opg-radio-md); box-shadow: var(--opg-sombra-offset); }
.rf-chips, .rf-tabs { display: flex; flex-wrap: wrap; gap: var(--opg-espacio-2); }
.rifa-publica .opg-chip { font-size: 12px; }
.rf-tab.activo { background: var(--opg-naranja); color: #fff; }
.aviso.alerta { background: var(--opg-naranja-accion); }
.rf-caja { display: flex; flex-direction: column; gap: var(--opg-espacio-3); }
.rf-seccion-titulo { display: flex; align-items: center; margin: 0; font-family: var(--opg-fuente-titular); font-weight: normal; font-size: 18px; letter-spacing: 1px; text-transform: uppercase; color: var(--opg-ciruela); padding-bottom: 4px; border-bottom: 5px solid var(--opg-naranja); }
.rf-nota { font-family: var(--opg-fuente-cuerpo); font-size: 13px; color: var(--opg-marron); margin: 0; line-height: 1.5; }
.opg-vacio { font-family: var(--opg-fuente-cuerpo); font-size: 13px; color: var(--opg-gris-texto); margin: 0; }
.rf-cifras { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(200px, 100%), 1fr)); gap: var(--opg-espacio-3); }
.rf-cifra { display: flex; flex-direction: column; gap: 2px; padding: var(--opg-espacio-3); background: var(--opg-crema-clara); border: 2px solid var(--opg-tinta); border-radius: var(--opg-radio-md); box-shadow: var(--opg-sombra-offset); font-family: var(--opg-fuente-cuerpo); font-size: 12px; color: var(--opg-marron); }
.rf-cifra-n { font-family: var(--opg-fuente-titular); font-size: 30px; color: var(--opg-ciruela); line-height: 1.1; }
.rf-botones { display: flex; flex-wrap: wrap; gap: var(--opg-espacio-3); align-items: center; }
.rf-botones button[disabled] { opacity: .5; cursor: not-allowed; }
.rf-resultado:empty { display: none; }
.rf-resultado { padding: var(--opg-espacio-3); background: var(--opg-crema-clara); border: 2px solid var(--opg-tinta); border-radius: var(--opg-radio-md); font-family: var(--opg-fuente-cuerpo); color: var(--opg-marron); }
.rf-resultado .rf-premio { font-family: var(--opg-fuente-titular); font-size: 22px; color: var(--opg-ciruela); display: block; margin-top: 4px; }
.rf-resultado.err { border-color: var(--opg-rojo-error); }
.rf-tiers { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(150px, 100%), 1fr)); gap: var(--opg-espacio-3); }
.rf-tier { display: flex; flex-direction: column; gap: 2px; padding: var(--opg-espacio-3); padding-top: calc(var(--opg-espacio-3) + 5px); background: linear-gradient(var(--rf-acento), var(--rf-acento)) top / 100% 5px no-repeat, var(--opg-crema-clara); border: 2px solid var(--opg-tinta); border-radius: var(--opg-radio-md); box-shadow: var(--opg-sombra-offset); }
.rf-tier-nombre { font-family: var(--opg-fuente-titular); font-size: 14px; color: var(--opg-ciruela); }
.rf-tier-pct { font-family: var(--opg-fuente-titular); font-size: 26px; color: var(--opg-ciruela); line-height: 1.1; }
.rf-tier-dato { font-family: var(--opg-fuente-cuerpo); font-size: 12px; color: var(--opg-marron); }
.rf-grupo { margin-bottom: var(--opg-espacio-3); }
.rf-grupo-barra { padding: 4px 10px; border-left: 8px solid var(--rf-acento); }
.rf-grupo-cuerpo { padding: 0; }
.rf-scroll { overflow-x: auto; }
.rf-tabla { width: 100%; border-collapse: collapse; font-family: var(--opg-fuente-cuerpo); font-size: 13px; color: var(--opg-marron); }
.rf-tabla th { font-family: var(--opg-fuente-titular); font-weight: normal; font-size: 12px; text-align: left; padding: 6px 8px; color: var(--opg-ciruela); border-bottom: 2px solid var(--opg-tinta); }
.rf-tabla td { padding: 6px 8px; vertical-align: top; }
.rf-tabla tbody tr:nth-child(odd) { background: var(--opg-crema-dorada); }
.rf-tabla tbody tr:nth-child(even) { background: var(--opg-crema); }
.rf-agotado { opacity: .55; }
.rf-mal { color: var(--opg-rojo-error); font-weight: bold; }
.rf-lista-plana { margin: 0; padding-left: 18px; font-family: var(--opg-fuente-cuerpo); font-size: 13px; color: var(--opg-marron); line-height: 1.7; }
</style>';

$pagina = '<html><head><title>Rifa de Año Nuevo 2027</title>' . $headerinclude . $estilos . '</head><body>' . $header
    . '<div class="indice rifa-publica"><div class="mainBackground"><div class="secondBackground"><div class="thirdBackground">'
    . '<div><div class="barra-op bbox rf-titulo"><span class="barra-texto-op">Rifa de Año Nuevo 2027</span></div>'
    . '<div class="barra-espacio-op bbox rf-descripcion">Canjea tus papeletas por premios. Los premios limitados se agotan y, cuando salga el último, la rifa termina.</div></div>'
    . $banner . $resumen . '<nav class="rf-tabs" aria-label="Secciones de la rifa">' . $nav . '</nav>'
    . '<div id="rf-app" data-postkey="' . $postKey . '">' . $cuerpo . '</div>'
    . '</div></div></div></div><script src="/jscripts/rifa2027.js?v=1"></script>' . $footer . '</body></html>';
output_page($pagina);
