<?php
/**
 * Escaparates de los negocios de jugadores (locales comerciales de las ciudades).
 *
 * - Venta: el dueño pone objetos de su inventario con precio y cantidad. Los objetos quedan
 *   reservados (salen del inventario, con sus datos: apodo, imagen, autor...) hasta que se venden
 *   o se retiran.
 * - Compra: el dueño publica qué objeto compra, cuántos y a qué precio. Los berries (precio +
 *   impuesto) quedan reservados al publicar el pedido, así siempre puede pagar.
 * - Impuesto: 10% por defecto de cada operación, al tesoro de la isla, pagado siempre por el
 *   negocio (en la venta recibe precio − impuesto; en la compra paga precio + impuesto). El
 *   gobernador puede rebajarlo (subvención) a negocios concretos, entre 0 y 10%.
 * - Se comercia lo mismo que en el intercambio (comerciable < 1 y tier ≤ 5, o akuma no mi), salvo
 *   barcos (su traspaso arrastra tripulación y salas).
 * Todas las operaciones son atómicas: cantidades y berries se descuentan con condición, y si un
 * paso falla se deshace lo anterior.
 */
if (!defined('IN_MYBB')) die('Direct access not allowed.');

define('CIUDAD_NEG_IMPUESTO', 10);   // % por defecto en compra y venta

function ciudad_neg_schema()
{
    global $db;
    $p = TABLE_PREFIX;
    if (!$db->field_exists('impuesto', 'op_ciudad_negocios')) {
        $db->write_query("ALTER TABLE {$p}op_ciudad_negocios ADD impuesto DECIMAL(4,1) NULL DEFAULT NULL");
    }
    if (!$db->table_exists('op_ciudad_ofertas')) {
        $db->write_query("CREATE TABLE {$p}op_ciudad_ofertas (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            negocio_id INT UNSIGNED NOT NULL,
            isla_id INT UNSIGNED NOT NULL,
            tipo VARCHAR(6) NOT NULL,
            objeto_id VARCHAR(255) NOT NULL,
            cantidad INT UNSIGNED NOT NULL DEFAULT 0,
            precio INT UNSIGNED NOT NULL DEFAULT 0,
            impuesto DECIMAL(4,1) NOT NULL DEFAULT 10,
            reserva BIGINT UNSIGNED NOT NULL DEFAULT 0,
            datos TEXT NULL,
            creado INT UNSIGNED NOT NULL DEFAULT 0,
            KEY negocio (negocio_id), KEY isla (isla_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!$db->table_exists('op_ciudad_ventas')) {
        $db->write_query("CREATE TABLE {$p}op_ciudad_ventas (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            negocio_id INT UNSIGNED NOT NULL,
            isla_id INT UNSIGNED NOT NULL,
            tipo VARCHAR(6) NOT NULL,
            objeto_id VARCHAR(255) NOT NULL,
            nombre VARCHAR(255) NOT NULL DEFAULT '',
            cantidad INT UNSIGNED NOT NULL DEFAULT 0,
            total BIGINT UNSIGNED NOT NULL DEFAULT 0,
            impuesto BIGINT UNSIGNED NOT NULL DEFAULT 0,
            cliente_uid INT UNSIGNED NOT NULL DEFAULT 0,
            fecha INT UNSIGNED NOT NULL DEFAULT 0,
            KEY negocio (negocio_id, fecha)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

/** % de impuesto de un negocio (el de su subvención o el general). */
function ciudad_neg_impuesto($neg)
{
    return isset($neg['impuesto']) && $neg['impuesto'] !== null && $neg['impuesto'] !== '' ? (float)$neg['impuesto'] : (float)CIUDAD_NEG_IMPUESTO;
}

function ciudad_neg_objeto($objeto_id)
{
    global $db;
    return $db->fetch_array($db->simple_select('op_objetos', 'objeto_id, nombre, imagen, tier, comerciable, subcategoria, custom, berries',
        "objeto_id='" . $db->escape_string($objeto_id) . "'", array('limit' => 1)));
}

/** ¿Se puede comerciar en un negocio? Mismo criterio que el intercambio, sin barcos. */
function ciudad_neg_comerciable($o)
{
    if (!$o) return false;
    $sub = mb_strtolower((string)$o['subcategoria']);
    if ($sub === 'barcos') return false;
    return (int)$o['comerciable'] < 1 && ((int)$o['tier'] <= 5 || $sub === 'akuma no mi');
}

/** Saca $n unidades del inventario de $uid (atómico). Devuelve la fila original (datos del objeto) o null. */
function ciudad_inv_quitar($uid, $objeto_id, $n)
{
    global $db;
    $uid = (int)$uid; $n = (int)$n;
    $oid = $db->escape_string($objeto_id);
    $fila = $db->fetch_array($db->simple_select('op_inventario', '*', "uid='$uid' AND objeto_id='$oid'", array('limit' => 1)));
    if (!$fila || $n < 1) return null;
    $db->write_query("UPDATE " . TABLE_PREFIX . "op_inventario SET cantidad = cantidad - $n WHERE id = '" . (int)$fila['id'] . "' AND cantidad >= $n");
    if ($db->affected_rows() < 1) return null;
    $db->delete_query('op_inventario', "id='" . (int)$fila['id'] . "' AND cantidad <= 0");
    return $fila;
}

/** Mete $n unidades en el inventario de $uid conservando los datos del objeto ($datos = fila de origen). */
function ciudad_inv_dar($uid, $objeto_id, $n, $datos)
{
    global $db;
    $uid = (int)$uid; $n = (int)$n;
    if ($n < 1) return;
    $oid = $db->escape_string($objeto_id);
    $ya = $db->fetch_array($db->simple_select('op_inventario', 'id', "uid='$uid' AND objeto_id='$oid'", array('limit' => 1)));
    if ($ya) {
        $db->write_query("UPDATE " . TABLE_PREFIX . "op_inventario SET cantidad = cantidad + $n WHERE id = '" . (int)$ya['id'] . "'");
        return;
    }
    $ins = array('objeto_id' => $oid, 'uid' => $uid, 'cantidad' => $n);
    foreach (array('imagen', 'apodo', 'autor', 'autor_uid', 'especial', 'editado') as $k) {
        if (isset($datos[$k])) $ins[$k] = $db->escape_string((string)$datos[$k]);
    }
    if (isset($datos['bautizado']) && $db->field_exists('bautizado', 'op_inventario')) $ins['bautizado'] = (int)$datos['bautizado'];
    $db->insert_query('op_inventario', $ins);
    if (isset($datos['oficios']) && $datos['oficios'] !== null && $datos['oficios'] !== '') {
        $db->write_query("UPDATE " . TABLE_PREFIX . "op_inventario SET oficios = '" . $db->escape_string($datos['oficios']) . "' WHERE uid = '$uid' AND objeto_id = '$oid'");
    }
}

/** Objetos comerciables del inventario de un jugador (para poner a la venta). */
function ciudad_inv_comerciables($uid)
{
    global $db;
    $out = array();
    $q = $db->query("SELECT i.objeto_id, i.cantidad, i.apodo, i.imagen AS inv_imagen, o.nombre, o.imagen, o.tier, o.comerciable, o.subcategoria
        FROM " . TABLE_PREFIX . "op_inventario i INNER JOIN " . TABLE_PREFIX . "op_objetos o ON o.objeto_id = i.objeto_id
        WHERE i.uid = '" . (int)$uid . "' AND i.cantidad > 0 ORDER BY o.nombre LIMIT 400");
    while ($r = $db->fetch_array($q)) {
        if (!ciudad_neg_comerciable($r)) continue;
        $out[] = array('objeto_id' => $r['objeto_id'], 'nombre' => $r['apodo'] !== '' ? $r['apodo'] . ' (' . $r['nombre'] . ')' : $r['nombre'], 'cantidad' => (int)$r['cantidad']);
    }
    return $out;
}

/** Ofertas de una isla agrupadas por negocio, con nombre e imagen del objeto, y el historial reciente. */
function ciudad_neg_escaparates($isla_id)
{
    global $db;
    $p = TABLE_PREFIX;
    $out = array();
    $q = $db->query("SELECT f.*, o.nombre AS obj_nombre, o.imagen AS obj_imagen, o.tier
        FROM {$p}op_ciudad_ofertas f LEFT JOIN {$p}op_objetos o ON o.objeto_id = f.objeto_id
        WHERE f.isla_id = '" . (int)$isla_id . "' AND f.cantidad > 0 ORDER BY f.creado");
    while ($r = $db->fetch_array($q)) {
        $d = $r['datos'] ? json_decode($r['datos'], true) : array();
        $apodo = is_array($d) && !empty($d['apodo']) ? $d['apodo'] : '';
        $img = is_array($d) && !empty($d['imagen']) ? $d['imagen'] : (string)$r['obj_imagen'];
        $out[(int)$r['negocio_id']][$r['tipo']][] = array(
            'id' => (int)$r['id'], 'objeto_id' => $r['objeto_id'], 'nombre' => $apodo !== '' ? $apodo . ' (' . $r['obj_nombre'] . ')' : (string)$r['obj_nombre'],
            'imagen' => $img, 'tier' => (int)$r['tier'], 'cantidad' => (int)$r['cantidad'], 'precio' => (int)$r['precio'], 'impuesto' => (float)$r['impuesto'],
        );
    }
    $q = $db->simple_select('op_ciudad_ventas', '*', "isla_id='" . (int)$isla_id . "'", array('order_by' => 'fecha', 'order_dir' => 'DESC', 'limit' => 200));
    $hist = array();
    while ($r = $db->fetch_array($q)) {
        $nid = (int)$r['negocio_id'];
        if (isset($hist[$nid]) && count($hist[$nid]) >= 8) continue;
        $f = banda_ficha_principal((int)$r['cliente_uid']);
        $hist[$nid][] = array('tipo' => $r['tipo'], 'nombre' => $r['nombre'], 'cantidad' => (int)$r['cantidad'], 'total' => (int)$r['total'], 'impuesto' => (int)$r['impuesto'],
            'cliente' => $f && $f['nombre'] !== '' ? $f['nombre'] : ('#' . (int)$r['cliente_uid']), 'fecha' => my_date('relative', (int)$r['fecha']));
    }
    return array('ofertas' => $out, 'historial' => $hist);
}

/** Cuántas unidades tiene $uid de cada objeto pedido (para el botón «Vender»). */
function ciudad_inv_cuentas($uid, $objetos)
{
    global $db;
    $out = array();
    if (!$uid || !$objetos) return $out;
    $in = implode("','", array_map(array($db, 'escape_string'), array_unique($objetos)));
    $q = $db->simple_select('op_inventario', 'objeto_id, cantidad', "uid='" . (int)$uid . "' AND objeto_id IN ('$in')");
    while ($r = $db->fetch_array($q)) $out[$r['objeto_id']] = (int)$r['cantidad'];
    return $out;
}

/** Retira todas las ofertas de un negocio devolviendo al dueño los objetos y los berries reservados. */
function ciudad_neg_liquidar($negocio_id, $dueno)
{
    global $db;
    $q = $db->simple_select('op_ciudad_ofertas', '*', "negocio_id='" . (int)$negocio_id . "'");
    while ($of = $db->fetch_array($q)) {
        $db->delete_query('op_ciudad_ofertas', "id='" . (int)$of['id'] . "'");
        if ($db->affected_rows() < 1) continue;
        if ($of['tipo'] === 'venta') {
            ciudad_inv_dar($dueno, $of['objeto_id'], (int)$of['cantidad'], $of['datos'] ? (json_decode($of['datos'], true) ?: array()) : array());
        } elseif ((int)$of['reserva'] > 0) {
            ciudad_devolver($dueno, (int)$of['reserva']);
        }
    }
}

// ─── Ofertas de compra de parcelas y huecos entre jugadores ────────────────

function ciudad_ofl_schema()
{
    global $db;
    if ($db->table_exists('op_ciudad_ofertas_locales')) return;
    $db->write_query("CREATE TABLE " . TABLE_PREFIX . "op_ciudad_ofertas_locales (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        isla_id INT UNSIGNED NOT NULL,
        tipo VARCHAR(8) NOT NULL,
        local_id INT UNSIGNED NOT NULL,
        negocio_id INT UNSIGNED NOT NULL DEFAULT 0,
        comprador_uid INT UNSIGNED NOT NULL,
        precio BIGINT UNSIGNED NOT NULL DEFAULT 0,
        itp BIGINT UNSIGNED NOT NULL DEFAULT 0,
        mensaje VARCHAR(250) NOT NULL DEFAULT '',
        creado INT UNSIGNED NOT NULL DEFAULT 0,
        KEY isla (isla_id), KEY local (local_id), KEY comprador (comprador_uid)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Devuelve al comprador lo reservado y borra la oferta (atómico: solo una vez). */
function ciudad_ofl_devolver($of)
{
    global $db;
    $db->delete_query('op_ciudad_ofertas_locales', "id='" . (int)$of['id'] . "'");
    if ($db->affected_rows() > 0) ciudad_devolver((int)$of['comprador_uid'], (int)$of['precio'] + (int)$of['itp']);
}

/** Devuelve todas las ofertas pendientes sobre una parcela (y sus huecos) o sobre un hueco concreto. */
function ciudad_ofl_cancelar($local_id, $negocio_id = 0)
{
    global $db;
    $w = $negocio_id ? "negocio_id='" . (int)$negocio_id . "'" : "local_id='" . (int)$local_id . "'";
    $q = $db->simple_select('op_ciudad_ofertas_locales', '*', $w);
    while ($of = $db->fetch_array($q)) ciudad_ofl_devolver($of);
}

function ciudad_neg_registrar($neg, $tipo, $objeto_id, $nombre, $n, $total, $imp, $cliente)
{
    global $db;
    $db->insert_query('op_ciudad_ventas', array('negocio_id' => (int)$neg['id'], 'isla_id' => (int)$neg['isla_id'], 'tipo' => $db->escape_string($tipo),
        'objeto_id' => $db->escape_string($objeto_id), 'nombre' => $db->escape_string(mb_substr($nombre, 0, 250)), 'cantidad' => (int)$n,
        'total' => (int)$total, 'impuesto' => (int)$imp, 'cliente_uid' => (int)$cliente, 'fecha' => TIME_NOW));
}
