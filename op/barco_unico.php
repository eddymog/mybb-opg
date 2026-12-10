<?php
define("IN_MYBB", 1);
define('THIS_SCRIPT', 'barco_unico.php');
require_once "./../global.php";
require_once "./functions/op_functions.php";
require_once MYBB_ROOT . "inc/plugins/lib/objetos_cambios.php";

header('Content-Type: application/json; charset=utf-8');

$uid = (int)$mybb->user['uid'];
if (!$uid || (!is_staff($uid) && !is_mod($uid))) {
    echo json_encode(['error' => 'Sin permisos']); exit;
}

$action = trim($mybb->get_input('action'));

// ── Listar (no necesita CSRF) ─────────────────────────────────────────────────
if ($action === 'listar') {
    $q = $db->query("
        SELECT b.barco_id, b.nombre_barco, b.vitalidad, b.espacios, b.velocidad,
               b.tiempo_viaje, b.resistencia, b.espacios_mejora, b.ruputura,
               COALESCE(o.imagen, '')            AS imagen,
               COALESCE(o.descripcion, '')       AS descripcion,
               COALESCE(o.oficio, '')            AS oficio,
               COALESCE(o.nivel, 0)              AS nivel,
               COALESCE(o.berriesCrafteo, 0)     AS berriesCrafteo,
               COALESCE(o.crafteo_usuarios, '')  AS crafteo_usuarios,
               (SELECT GROUP_CONCAT(DISTINCT COALESCE(u.username, CONCAT('UID ', i.uid)) ORDER BY u.username SEPARATOR ', ')
                  FROM mybb_op_inventario i
                  LEFT JOIN mybb_users u ON u.uid = i.uid
                 WHERE i.objeto_id = b.barco_id COLLATE utf8_unicode_ci AND i.cantidad > 0) AS duenos
        FROM mybb_op_barcos b
        LEFT JOIN mybb_op_objetos o ON o.objeto_id = b.barco_id COLLATE utf8_unicode_ci
        WHERE b.barco_id NOT REGEXP '-[0-9]+-[0-9]+$'
        ORDER BY b.barco_id ASC
    ");
    $lista = [];
    while ($r = $db->fetch_array($q)) { $lista[] = $r; }
    echo json_encode(['ok' => true, 'barcos' => $lista], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── CSRF para acciones de escritura ───────────────────────────────────────────
if (!verify_post_check($mybb->get_input('post_code'), true)) {
    echo json_encode(['error' => 'Token CSRF inválido']); exit;
}

function _bu_int($key) { return max(0, (int)($_POST[$key] ?? 0)); }

/**
 * Valores del objeto de un barco SIN escapar (los que llegan del formulario). El historial compara con estos,
 * así una comilla en el nombre no genera un cambio fantasma (el escape solo se aplica al escribir).
 */
function _bu_objeto_valores($nombre, $imagen, $descripcion, $oficio, $crafteo_usuarios)
{
    return [
        'nombre'           => $nombre,
        'imagen'           => $imagen,
        'descripcion'      => $descripcion,
        'oficio'           => $oficio,
        'nivel'            => _bu_int('nivel'),
        'berriesCrafteo'   => _bu_int('berriesCrafteo'),
        'crafteo_usuarios' => $crafteo_usuarios,
    ];
}

/** Fila nueva del objeto de un barco (valores sin escapar). */
function _bu_objeto_alta($barco_id, $v)
{
    return array_merge(['objeto_id' => $barco_id, 'categoria' => 'Transportes', 'subcategoria' => 'barcos'], $v, [
        'cantidadMaxima' => 1, 'custom' => 0, 'tier' => 0, 'imagen_id' => 0, 'imagen_avatar' => '', 'berries' => 0,
        'dano' => '', 'bloqueo' => '', 'efecto' => '', 'alcance' => '', 'requisitos' => '', 'escalado' => '',
    ]);
}

/**
 * Fase 1 del historial: lee el antes (sustituye a la comprobación de existencia) y abre un registro pendiente por
 * fila con cambios. No escribe en el catálogo. Devuelve ['filas' => ..., 'auditorias' => id => registro, 'error' => ...].
 */
function _bu_objeto_preparar($db, $barco_id, $v)
{
    $meta = ['origen' => 'barco_unico'];
    $filas = opg_objetos_registro_filas($db, $barco_id);
    $prep = ['filas' => $filas, 'auditorias' => [], 'alta' => 0, 'error' => ''];
    if (!$filas) {
        $prep['alta'] = opg_objetos_registro_abrir($db, null, _bu_objeto_alta($barco_id, $v), $meta);
        if (!$prep['alta']) {
            $prep['error'] = 'No se pudo registrar el cambio en el historial';
        }
        return $prep;
    }
    foreach ($filas as $fila) {
        // abrir() devuelve 0 tanto sin cambios como si falla: se calcula antes si se esperan cambios
        $despues = array_merge($fila, $v);
        if (opg_objetos_cambio_construir($fila, $despues, ['id' => (int)$fila['id'], 'origen' => 'barco_unico', 'estado' => 'pendiente']) === null) {
            continue;
        }
        $aud = opg_objetos_registro_abrir($db, $fila, $v, $meta);
        if (!$aud) {
            $prep['error'] = 'No se pudo registrar el cambio en el historial';
            return $prep;
        }
        $prep['auditorias'][(int)$fila['id']] = $aud;
    }
    return $prep;
}

/** Fase 2: escribe el objeto (valores escapados) y cierra los registros. Sin cambios no hay UPDATE. */
function _bu_objeto_escribir($db, $barco_id, $v, $prep)
{
    $e = [];
    foreach ($v as $k => $val) { $e[$k] = is_int($val) ? $val : $db->escape_string($val); }
    if (!$prep['filas']) {
        $alta = _bu_objeto_alta($barco_id, $v);
        $fila = [];
        foreach ($alta as $k => $val) { $fila[$k] = is_int($val) ? $val : $db->escape_string($val); }
        $nuevo_id = (int)$db->insert_query('op_objetos', $fila);
        opg_objetos_registro_cerrar($db, $prep['alta'], null, $nuevo_id);
        return;
    }
    foreach ($prep['filas'] as $fila) {
        $id = (int)$fila['id'];
        if (empty($prep['auditorias'][$id])) { continue; }
        $db->update_query('op_objetos', $e, "id=$id");
        opg_objetos_registro_cerrar($db, $prep['auditorias'][$id], $fila, $id);
    }
}

// ── Crear ─────────────────────────────────────────────────────────────────────
if ($action === 'crear') {
    $barco_id         = trim($_POST['barco_id']         ?? '');
    $nombre           = trim($_POST['nombre']           ?? '');
    $imagen           = trim($_POST['imagen']           ?? '');
    $descripcion      = trim($_POST['descripcion']      ?? '');
    $oficio           = trim($_POST['oficio']           ?? '');
    $crafteo_usuarios = trim($_POST['crafteo_usuarios'] ?? '');

    if (!$barco_id || !$nombre) {
        echo json_encode(['error' => 'ID y nombre son obligatorios']); exit;
    }
    if (!preg_match('/^[A-Z0-9_\-]{1,60}$/i', $barco_id)) {
        echo json_encode(['error' => 'ID inválido (letras, números, guiones; máx 60 chars)']); exit;
    }
    if (mb_strlen($nombre) > 80) {
        echo json_encode(['error' => 'Nombre demasiado largo (máx 80 chars)']); exit;
    }

    // Barco único sin uid asignada: bloquear crafteo dejando oficio vacío
    if ($crafteo_usuarios === '' && preg_match('/^\d/', $barco_id)) {
        $oficio = '';
    }

    $id_safe  = $db->escape_string($barco_id);
    $nom_safe = $db->escape_string($nombre);

    $q = $db->simple_select('op_barcos', 'barco_id', "barco_id='$id_safe'");
    if ($db->fetch_array($q)) {
        echo json_encode(['error' => 'Ya existe un barco con ese ID']); exit;
    }

    $valores = _bu_objeto_valores($nombre, $imagen, $descripcion, $oficio, $crafteo_usuarios);
    $prep = _bu_objeto_preparar($db, $barco_id, $valores);
    if ($prep['error'] !== '') {
        echo json_encode(['error' => $prep['error']], JSON_UNESCAPED_UNICODE); exit;
    }

    $db->insert_query('op_barcos', [
        'barco_id'        => $id_safe,
        'nombre_barco'    => $nom_safe,
        'vitalidad'       => _bu_int('vitalidad'),
        'espacios'        => _bu_int('espacios'),
        'velocidad'       => _bu_int('velocidad'),
        'tiempo_viaje'    => _bu_int('tiempo_viaje'),
        'resistencia'     => _bu_int('resistencia'),
        'espacios_mejora' => _bu_int('espacios_mejora'),
        'ruputura'        => _bu_int('ruputura'),
    ]);

    _bu_objeto_escribir($db, $barco_id, $valores, $prep);

    echo json_encode(['ok' => true, 'barco_id' => $barco_id], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── Editar ────────────────────────────────────────────────────────────────────
if ($action === 'editar') {
    $barco_id         = trim($_POST['barco_id']         ?? '');
    $nombre           = trim($_POST['nombre']           ?? '');
    $imagen           = trim($_POST['imagen']           ?? '');
    $descripcion      = trim($_POST['descripcion']      ?? '');
    $oficio           = trim($_POST['oficio']           ?? '');
    $crafteo_usuarios = trim($_POST['crafteo_usuarios'] ?? '');

    // Barco único sin uid asignada: bloquear crafteo dejando oficio vacío
    if ($crafteo_usuarios === '' && preg_match('/^\d/', $barco_id)) {
        $oficio = '';
    }

    if (!$barco_id || !$nombre) {
        echo json_encode(['error' => 'Faltan parámetros']); exit;
    }

    $id_safe  = $db->escape_string($barco_id);
    $nom_safe = $db->escape_string($nombre);

    $q = $db->simple_select('op_barcos', 'barco_id', "barco_id='$id_safe'");
    if (!$db->fetch_array($q)) {
        echo json_encode(['error' => 'Barco no encontrado']); exit;
    }

    $valores = _bu_objeto_valores($nombre, $imagen, $descripcion, $oficio, $crafteo_usuarios);
    $prep = _bu_objeto_preparar($db, $barco_id, $valores);
    if ($prep['error'] !== '') {
        echo json_encode(['error' => $prep['error']], JSON_UNESCAPED_UNICODE); exit;
    }

    $db->update_query('op_barcos', [
        'nombre_barco'    => $nom_safe,
        'vitalidad'       => _bu_int('vitalidad'),
        'espacios'        => _bu_int('espacios'),
        'velocidad'       => _bu_int('velocidad'),
        'tiempo_viaje'    => _bu_int('tiempo_viaje'),
        'resistencia'     => _bu_int('resistencia'),
        'espacios_mejora' => _bu_int('espacios_mejora'),
        'ruputura'        => _bu_int('ruputura'),
    ], "barco_id='$id_safe'");

    _bu_objeto_escribir($db, $barco_id, $valores, $prep);

    echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode(['error' => 'Acción no reconocida']); exit;
