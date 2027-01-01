<?php
/**
 * Rifa de Año Nuevo 2027: datos y reglas de presentación de la página pública.
 * Solo lectura. Las acciones (canjear y comprar) viven en rifa2027_store.php.
 */

if (!defined('IN_MYBB')) {
    die('Direct access not allowed.');
}

require_once dirname(__FILE__) . '/rifa2027_store.php';

/** Estado del jugador para pintar la página. */
function opg_rifa_panel_jugador($uid, $ahora = null)
{
    $ahora = $ahora === null ? time() : (int)$ahora;
    $config = opg_rifa_config();
    $tope = $config ? (int)$config['tope_diario'] : 5;
    $dia = opg_rifa_dia_evento($ahora);
    $hechos = opg_rifa_canjes_del_dia($uid, $dia);
    return array(
        'estado' => $config ? $config['estado'] : 'sin_iniciar',
        'tope' => $tope,
        'precio' => $config ? (int)$config['precio_nikas'] : 5,
        'activo_rol' => opg_rifa_activo_en_rol($uid, $ahora),
        'papeletas' => opg_rifa_papeletas($uid),
        'nikas' => opg_rifa_nikas($uid),
        'canjes_hoy' => $hechos,
        'cupo_restante' => opg_rifa_cupo_restante($hechos, $tope),
        'reinicio' => opg_rifa_siguiente_reinicio($ahora),
        'ahora' => $ahora,
    );
}

/** Texto que explica por qué no se puede canjear, o '' si se puede. */
function opg_rifa_motivo_sin_canje($panel)
{
    if ($panel['estado'] === 'sin_iniciar') {
        return 'La rifa todavía no ha empezado.';
    }
    if ($panel['estado'] === 'pausada') {
        return 'La rifa está en pausa.';
    }
    if ($panel['estado'] === 'terminada') {
        return 'La rifa terminó: se agotaron los premios.';
    }
    if (empty($panel['activo_rol'])) {
        return 'Para canjear necesitas haber publicado en la zona de rol en los últimos ' . OPG_RIFA_DIAS_ACTIVIDAD . ' días.';
    }
    if ($panel['cupo_restante'] <= 0) {
        return 'Hoy ya usaste tus ' . (int)$panel['tope'] . ' canjes. El cupo se reinicia a las 06:00 (hora de Madrid).';
    }
    if ($panel['papeletas'] <= 0) {
        return 'No tienes papeletas. Puedes comprarlas con Nikas en la pestaña Tienda.';
    }
    return '';
}

/** Premios con su disponibilidad y probabilidad actual, agrupados por tier, para mostrar al público. */
function opg_rifa_premios_publicos($premios = null)
{
    $premios = $premios === null ? opg_rifa_premios_listar() : $premios;
    $prob = opg_rifa_probabilidades($premios);
    $grupos = array();
    foreach (opg_rifa_tiers() as $tier => $info) {
        $grupos[$tier] = array('nombre' => $info['nombre'], 'peso' => $info['peso'], 'premios' => array());
    }
    foreach ($premios as $p) {
        $agotado = !$p['ilimitado'] && $p['unidades_restantes'] <= 0;
        $grupos[$p['tier']]['premios'][] = array(
            'id' => $p['id'],
            'nombre' => $p['nombre'],
            'entrega' => opg_rifa_texto_entrega($p),
            'ilimitado' => (bool)$p['ilimitado'],
            'restantes' => (int)$p['unidades_restantes'],
            'iniciales' => (int)$p['unidades_iniciales'],
            'agotado' => $agotado,
            'probabilidad' => isset($prob[$p['id']]) ? $prob[$p['id']] : 0.0,
        );
    }
    return $grupos;
}

function opg_rifa_texto_entrega($premio)
{
    $etiquetas = opg_rifa_tipos_recurso();
    $n = function ($x) { return number_format((int)$x, 0, ',', '.'); };
    $uno = function ($tipo, $id, $cant) use ($etiquetas, $n) {
        return $n($cant) . ' ' . ($tipo === 'objeto' ? $id : (isset($etiquetas[$tipo]) ? $etiquetas[$tipo] : $tipo));
    };
    $cantidad = (int)$premio['cantidad_entrega'];
    $partes = array($premio['tipo'] === 'objeto'
        ? ($cantidad === 1 ? '1 unidad por canje' : $n($cantidad) . ' unidades por canje')
        : $uno($premio['tipo'], '', $cantidad));
    foreach ($premio['extras'] as $extra) {
        $partes[] = $uno($extra['tipo'], isset($extra['id']) ? $extra['id'] : '', $extra['cantidad']);
    }
    return implode(' + ', $partes);
}

function opg_rifa_filas($sql)
{
    global $db;
    $consulta = opg_rifa_q($sql);
    $filas = array();
    while ($consulta && ($fila = $db->fetch_array($consulta))) {
        $filas[] = $fila;
    }
    return $filas;
}

/** Solo rutas del sitio e imágenes web, nunca HTML ni esquemas ejecutables. */
function opg_rifa_url_imagen($url)
{
    $url = trim((string)$url);
    if (preg_match('~^(?:\./|\.\./)?(images/|uploads/)~', $url)) {
        $url = '/' . preg_replace('~^\.\.?/~', '', $url);
    }
    if (strpos($url, chr(92)) !== false || preg_match('/[[:cntrl:]]/', $url)) {
        return '';
    }
    return preg_match('~^(?:/(?!/)|https?://[^/]+/)~i', $url) ? $url : '';
}

/** Una consulta para todas las imágenes, incluida la papeleta. */
function opg_rifa_ilustraciones($premios)
{
    global $db;
    $ids = array(OPG_RIFA_OBJETO_PAPELETA);
    foreach ($premios as $p) {
        if ($p['tipo'] === 'objeto') {
            $ids[] = $p['objeto_id'];
        }
    }
    $lista = array_map(function ($id) use ($db) {
        return "'" . $db->escape_string($id) . "'";
    }, array_unique($ids));
    $objetos = array();
    foreach (opg_rifa_filas("SELECT objeto_id, imagen, descripcion FROM {$db->table_prefix}op_objetos WHERE objeto_id IN (" . implode(',', $lista) . ")") as $fila) {
        $objetos[$fila['objeto_id']] = array('url' => opg_rifa_url_imagen($fila['imagen']), 'texto' => trim(strip_tags((string)$fila['descripcion'])));
    }
    $vacio = array('url' => '', 'texto' => '');
    $arte = array(0 => $objetos[OPG_RIFA_OBJETO_PAPELETA] ?? $vacio);
    foreach ($premios as $p) {
        $arte[$p['id']] = ($objetos[$p['objeto_id']] ?? $vacio) + array('tipo' => $p['tipo']);
    }
    return $arte;
}

function opg_rifa_historial($uid)
{
    $tabla = opg_rifa_tabla('canjes');
    return opg_rifa_filas("SELECT premio_id, nombre, tier, fecha FROM {$tabla} WHERE uid=" . (int)$uid . " AND revertido=0 ORDER BY id DESC");
}

/** Clasificaciones de fichas activas. Los empates se ordenan por uid. */
function opg_rifa_estadisticas($uid, $pagina = 1)
{
    global $db;
    $canjes = opg_rifa_tabla('canjes');
    $fichas = $db->table_prefix . 'op_fichas';
    $uid = (int)$uid;
    $desde = " FROM {$canjes} c JOIN {$fichas} f ON f.fid=c.uid WHERE c.revertido=0
        AND f.aprobada_por NOT IN ('sin_aprobar','pendiente_reset') AND (f.muerto IS NULL OR f.muerto='0')";
    $porTier = $mios = array_fill_keys(array_keys(opg_rifa_tiers()), 0);
    foreach (opg_rifa_filas("SELECT c.tier, COUNT(*) n, SUM(c.uid={$uid}) m {$desde} GROUP BY c.tier") as $fila) {
        $porTier[$fila['tier']] = (int)$fila['n'];
        $mios[$fila['tier']] = (int)$fila['m'];
    }
    $total = array_sum($porTier);
    $pagina = max(1, min((int)$pagina, (int)ceil($total / 25)));
    $consulta = "SELECT c.nombre,c.premio_id,c.tier,c.fecha,f.nombre personaje,f.avatar1 {$desde}";
    $ultimos = opg_rifa_filas($consulta . " ORDER BY c.id DESC LIMIT " . (($pagina - 1) * 25) . ",25");
    $raros = opg_rifa_filas($consulta . " AND c.tier IN ('mitico','legendario') ORDER BY c.id DESC LIMIT 10");
    $ranking = opg_rifa_filas("SELECT c.uid, COUNT(*) n, MAX(f.nombre) personaje, MAX(f.avatar1) avatar1,
        SUM(c.tier='legendario') legendarios {$desde} GROUP BY c.uid ORDER BY n DESC, c.uid ASC");
    $posicion = null;
    $podio = array();
    foreach ($ranking as $i => $fila) {
        if ((int)$fila['uid'] === $uid) {
            $posicion = $i + 1;
        }
        if ($fila['legendarios'] > 0) {
            $podio[] = $fila;
        }
    }
    usort($podio, function ($a, $b) {
        return ($b['legendarios'] <=> $a['legendarios']) ?: ($a['uid'] <=> $b['uid']);
    });
    return array(
        'canjes' => $total, 'personas' => count($ranking), 'por_tier' => $porTier, 'mios' => $mios,
        'mis_canjes' => array_sum($mios), 'posicion' => $posicion, 'pagina' => $pagina,
        'ultimos' => $ultimos, 'raros' => $raros, 'ranking' => array_slice($ranking, 0, 10),
        'podio' => array_slice($podio, 0, 3),
    );
}

/** Resumen de unidades: cuántas quedan de las limitadas. */
function opg_rifa_resumen_unidades($premios = null)
{
    $restantes = 0;
    $iniciales = 0;
    foreach (($premios === null ? opg_rifa_premios_listar() : $premios) as $p) {
        if (!$p['ilimitado']) {
            $restantes += (int)$p['unidades_restantes'];
            $iniciales += (int)$p['unidades_iniciales'];
        }
    }
    return array('restantes' => $restantes, 'iniciales' => $iniciales);
}
