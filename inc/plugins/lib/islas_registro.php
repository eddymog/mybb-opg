<?php
/**
 * Registro de cambios por isla (solo staff): quién cambió qué y cuándo, con valores
 * antes/después. Lo alimentan:
 *   - op/ciudad.php (gobernador, tamaño, mapa, parcelas y herramientas de staff),
 *   - la consola del registro de ciudades (inc/plugins/lib/ciudades_consola.php),
 *   - op/isla.php (ficha, habitantes, lore, eventos y mapas) vía isla_registro_instrumentar().
 * Se muestra en la pestaña de staff de cada ciudad, mezclado con el historial público de obras.
 */
if (!defined('IN_MYBB')) die('Direct access not allowed.');

function isla_registro_schema()
{
    global $db;
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;
    if ($db->table_exists('op_isla_registro')) return;
    $db->write_query("CREATE TABLE " . TABLE_PREFIX . "op_isla_registro (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        isla_id INT UNSIGNED NOT NULL,
        uid INT UNSIGNED NOT NULL DEFAULT 0,
        username VARCHAR(120) NOT NULL DEFAULT '',
        origen VARCHAR(20) NOT NULL DEFAULT '',
        accion VARCHAR(120) NOT NULL DEFAULT '',
        detalle MEDIUMTEXT NULL,
        fecha INT UNSIGNED NOT NULL,
        KEY isla_fecha (isla_id, fecha)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/**
 * Apunta un cambio. $cambios = lista de [campo, antes, después]; $nota = texto libre opcional.
 * origen: 'ciudad' | 'consola' | 'isla'.
 */
function isla_registro($isla_id, $origen, $accion, $cambios = array(), $nota = '')
{
    global $db, $mybb;
    isla_registro_schema();
    $det = array();
    if ($cambios) $det['cambios'] = array_values($cambios);
    if ($nota !== '') $det['nota'] = $nota;
    $db->insert_query('op_isla_registro', array(
        'isla_id'  => (int)$isla_id,
        'uid'      => (int)$mybb->user['uid'],
        'username' => $db->escape_string(mb_substr((string)$mybb->user['username'], 0, 120)),
        'origen'   => $db->escape_string($origen),
        'accion'   => $db->escape_string(mb_substr($accion, 0, 120)),
        'detalle'  => $db->escape_string($det ? json_encode($det, JSON_UNESCAPED_UNICODE) : ''),
        'fecha'    => TIME_NOW,
    ));
}

/** Campos que cambian entre dos filas: [etiqueta, antes, después]. $etiquetas = columna => etiqueta. */
function isla_registro_diff($antes, $despues, $etiquetas)
{
    $out = array();
    foreach ($etiquetas as $col => $label) {
        $a = isset($antes[$col]) ? str_replace("\r\n", "\n", (string)$antes[$col]) : '';
        $d = isset($despues[$col]) ? str_replace("\r\n", "\n", (string)$despues[$col]) : '';
        if ($a !== $d) $out[] = array($label, $a, $d);
    }
    return $out;
}

/** Entradas del registro de una isla, más recientes primero. */
function isla_registro_lista($isla_id, $limite = 150)
{
    global $db;
    isla_registro_schema();
    $out = array();
    $q = $db->simple_select('op_isla_registro', '*', "isla_id='" . (int)$isla_id . "'", array('order_by' => 'fecha DESC, id', 'order_dir' => 'DESC', 'limit' => (int)$limite));
    while ($r = $db->fetch_array($q)) {
        $d = $r['detalle'] !== '' && $r['detalle'] !== null ? json_decode($r['detalle'], true) : array();
        $out[] = array(
            'fecha' => (int)$r['fecha'], 'uid' => (int)$r['uid'], 'quien' => $r['username'],
            'origen' => $r['origen'], 'accion' => $r['accion'],
            'cambios' => isset($d['cambios']) ? $d['cambios'] : array(),
            'nota' => isset($d['nota']) ? $d['nota'] : '',
        );
    }
    return $out;
}

// ─── op/isla.php ─────────────────────────────────────────────────────────────

function isla_registro_etiquetas_isla()
{
    return array('gobierno' => 'Gobierno', 'faccion' => 'Facción dominante', 'tamano' => 'Tamaño',
        'comercio' => 'Actividad comercial', 'zonas' => 'Zonas', 'habitantes' => 'Habitantes', 'lore' => 'Lore');
}

function isla_registro_etiquetas_evento()
{
    return array('titulo' => 'Título', 'descripcion' => 'Descripción', 'ano' => 'Año', 'estacion' => 'Estación',
        'dia' => 'Día', 'impacto' => 'Impacto', 'tema_url' => 'Tema', 'narrador_uid' => 'Narrador (uid)', 'personajes' => 'Personajes');
}

function isla_registro_fila_isla($isla_id)
{
    global $db;
    if (!$db->table_exists('op_islas')) return array();
    $r = $db->fetch_array($db->query("SELECT * FROM " . TABLE_PREFIX . "op_islas WHERE isla_id = '" . (int)$isla_id . "' LIMIT 1"));
    return $r ? $r : array();
}

function isla_registro_eventos($isla_id)
{
    global $db;
    $out = array();
    if (!$db->table_exists('op_isla_eventos')) return $out;
    $q = $db->query("SELECT * FROM " . TABLE_PREFIX . "op_isla_eventos WHERE isla_id = '" . (int)$isla_id . "'");
    while ($r = $db->fetch_array($q)) $out[(int)$r['evento_id']] = $r;
    return $out;
}

function isla_registro_mapas($isla_id)
{
    $dir = MYBB_ROOT . 'images/op/islas/' . (int)$isla_id . '/';
    $out = array();
    if (is_dir($dir)) {
        foreach (scandir($dir) as $f) if ($f !== '.' && $f !== '..') $out[] = $f;
    }
    return $out;
}

/**
 * Llamar en op/isla.php antes de atender la acción. Si es una edición, guarda el estado
 * previo y, al terminar la petición, apunta en el registro lo que haya cambiado de verdad
 * (si la acción falla, no cambia nada y no se apunta nada).
 */
function isla_registro_instrumentar($action, $uid)
{
    global $mybb, $db;
    if ($mybb->request_method !== 'post' || !$uid) return;
    $acciones = array('guardar_isla', 'guardar_habitantes', 'guardar_lore', 'crear_evento', 'editar_evento', 'eliminar_evento', 'subir_mapa', 'eliminar_mapa');
    if (!in_array($action, $acciones, true)) return;

    $isla_id = (int)$mybb->get_input('isla_id', MyBB::INPUT_INT);
    $evento_id = (int)$mybb->get_input('evento_id', MyBB::INPUT_INT);
    if (($action === 'editar_evento' || $action === 'eliminar_evento') && $evento_id > 0) {
        $ev = $db->fetch_array($db->query("SELECT isla_id FROM " . TABLE_PREFIX . "op_isla_eventos WHERE evento_id = '$evento_id' LIMIT 1"));
        if ($ev) $isla_id = (int)$ev['isla_id'];
    }
    if ($isla_id <= 0) return;

    if (strpos($action, 'guardar_') === 0) {
        $antes = isla_registro_fila_isla($isla_id);
    } elseif (strpos($action, '_evento') !== false) {
        $antes = isla_registro_eventos($isla_id);
    } else {
        $antes = isla_registro_mapas($isla_id);
    }

    register_shutdown_function(function () use ($action, $isla_id, $antes) {
        try {
            if (strpos($action, 'guardar_') === 0) {
                $c = isla_registro_diff($antes, isla_registro_fila_isla($isla_id), isla_registro_etiquetas_isla());
                if ($c) isla_registro($isla_id, 'isla', $action === 'guardar_lore' ? 'Lore editado' : ($action === 'guardar_habitantes' ? 'Habitantes editados' : 'Ficha de isla editada'), $c);
            } elseif (strpos($action, '_evento') !== false) {
                $despues = isla_registro_eventos($isla_id);
                $et = isla_registro_etiquetas_evento();
                foreach ($despues as $id => $e) {
                    if (!isset($antes[$id])) {
                        isla_registro($isla_id, 'isla', 'Evento creado: ' . $e['titulo'], isla_registro_diff(array(), $e, $et));
                    } elseif ($c = isla_registro_diff($antes[$id], $e, $et)) {
                        isla_registro($isla_id, 'isla', 'Evento editado: ' . $e['titulo'], $c);
                    }
                }
                foreach ($antes as $id => $e) {
                    if (!isset($despues[$id])) isla_registro($isla_id, 'isla', 'Evento eliminado: ' . $e['titulo'], isla_registro_diff($e, array(), $et));
                }
            } else {
                $despues = isla_registro_mapas($isla_id);
                foreach (array_diff($despues, $antes) as $f) isla_registro($isla_id, 'isla', 'Mapa subido', array(), $f);
                foreach (array_diff($antes, $despues) as $f) isla_registro($isla_id, 'isla', 'Mapa eliminado', array(), $f);
            }
        } catch (Throwable $e) {
            error_log('[isla_registro] ' . $e->getMessage());
        }
    });
}
