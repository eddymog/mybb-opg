<?php
/**
 * Rifa de Año Nuevo 2027: datos y reglas de presentación de la página pública.
 * Solo lectura. Las acciones (canjear, comprar, devolver) viven en rifa2027_store.php.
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
        'papeletas' => opg_rifa_papeletas($uid),
        'nikas' => opg_rifa_nikas($uid),
        'canjes_hoy' => $hechos,
        'cupo_restante' => opg_rifa_cupo_restante($hechos, $tope),
        'devolvible' => opg_rifa_devolvible_de($uid),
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
    if ($panel['cupo_restante'] <= 0) {
        return 'Hoy ya usaste tus ' . (int)$panel['tope'] . ' canjes. El cupo se reinicia a las 06:00 (hora de Madrid).';
    }
    if ($panel['papeletas'] <= 0) {
        return 'No tienes papeletas. Puedes comprarlas con Nikas en la pestaña Tienda.';
    }
    return '';
}

/** Premios con su disponibilidad y probabilidad actual, agrupados por tier, para mostrar al público. */
function opg_rifa_premios_publicos()
{
    $premios = opg_rifa_premios_listar();
    $prob = opg_rifa_probabilidades($premios);
    $grupos = array();
    foreach (opg_rifa_tiers() as $tier => $info) {
        $grupos[$tier] = array('nombre' => $info['nombre'], 'peso' => $info['peso'], 'premios' => array());
    }
    foreach ($premios as $p) {
        $agotado = !$p['ilimitado'] && $p['unidades_restantes'] <= 0;
        $grupos[$p['tier']]['premios'][] = array(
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
    $uno = function ($tipo, $id, $cant) use ($etiquetas, $n, $premio) {
        return $n($cant) . ' ' . ($tipo === 'objeto' ? $id : (isset($etiquetas[$tipo]) ? $etiquetas[$tipo] : $tipo));
    };
    $partes = array($uno($premio['tipo'], $premio['objeto_id'], $premio['cantidad_entrega']));
    foreach ($premio['extras'] as $extra) {
        $partes[] = $uno($extra['tipo'], isset($extra['id']) ? $extra['id'] : '', $extra['cantidad']);
    }
    return implode(' + ', $partes);
}

/** Estadísticas públicas de la rifa. Los canjes revertidos no cuentan. */
function opg_rifa_estadisticas($uid)
{
    global $db;
    $canjes = opg_rifa_tabla('canjes');
    $fichas = $db->table_prefix . 'op_fichas';
    $uid = (int)$uid;
    $fila = function ($sql) use ($db) {
        $c = opg_rifa_q($sql);
        return $c ? $db->fetch_array($c) : null;
    };
    $filas = function ($sql) use ($db) {
        $c = opg_rifa_q($sql);
        $r = array();
        while ($c && ($f = $db->fetch_array($c))) {
            $r[] = $f;
        }
        return $r;
    };
    $tot = $fila("SELECT COUNT(*) AS n, COUNT(DISTINCT uid) AS personas FROM `{$canjes}` WHERE revertido = 0");
    $porTier = array();
    foreach (opg_rifa_tiers() as $t => $i) {
        $porTier[$t] = 0;
    }
    foreach ($filas("SELECT tier, COUNT(*) AS n FROM `{$canjes}` WHERE revertido = 0 GROUP BY tier") as $f) {
        if (isset($porTier[$f['tier']])) {
            $porTier[$f['tier']] = (int)$f['n'];
        }
    }
    $mios = array();
    foreach (opg_rifa_tiers() as $t => $i) {
        $mios[$t] = 0;
    }
    foreach ($filas("SELECT tier, COUNT(*) AS n FROM `{$canjes}` WHERE revertido = 0 AND uid = '{$uid}' GROUP BY tier") as $f) {
        if (isset($mios[$f['tier']])) {
            $mios[$f['tier']] = (int)$f['n'];
        }
    }
    $ultimos = $filas("SELECT c.nombre, c.tier, c.fecha, f.nombre AS personaje FROM `{$canjes}` c LEFT JOIN `{$fichas}` f ON f.fid = c.uid WHERE c.revertido = 0 ORDER BY c.id DESC LIMIT 10");
    $ranking = $filas("SELECT c.uid, COUNT(*) AS n, MAX(f.nombre) AS personaje FROM `{$canjes}` c LEFT JOIN `{$fichas}` f ON f.fid = c.uid WHERE c.revertido = 0 GROUP BY c.uid ORDER BY n DESC, c.uid ASC LIMIT 10");
    $raros = $filas("SELECT c.nombre, c.tier, c.fecha, f.nombre AS personaje FROM `{$canjes}` c LEFT JOIN `{$fichas}` f ON f.fid = c.uid WHERE c.revertido = 0 AND c.tier IN ('mitico','legendario') ORDER BY c.id DESC LIMIT 10");
    return array(
        'canjes' => $tot ? (int)$tot['n'] : 0,
        'personas' => $tot ? (int)$tot['personas'] : 0,
        'por_tier' => $porTier,
        'mios' => $mios,
        'mis_canjes' => array_sum($mios),
        'ultimos' => $ultimos,
        'ranking' => $ranking,
        'raros' => $raros,
    );
}

/** Resumen de unidades: cuántas quedan de las limitadas. */
function opg_rifa_resumen_unidades()
{
    $restantes = 0;
    $iniciales = 0;
    foreach (opg_rifa_premios_listar() as $p) {
        if (!$p['ilimitado']) {
            $restantes += (int)$p['unidades_restantes'];
            $iniciales += (int)$p['unidades_iniciales'];
        }
    }
    return array('restantes' => $restantes, 'iniciales' => $iniciales);
}
