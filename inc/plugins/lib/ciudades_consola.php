<?php
/**
 * Consola de edición de islas dentro del registro de ciudades (op/ciudad.php).
 *
 * - Staff, moderadores y narradores editan los datos de la ficha de isla (mybb_op_islas),
 *   igual que op/staff/islas_modificar.php.
 * - Solo staff/moderadores: gobernador, tamaño forzado de la ciudad y dar de alta un
 *   foro como isla de rol (mybb_forums.isla_rol = 1).
 * Todo cambio queda en mybb_op_audit_consola_mod.
 */
if (!defined('IN_MYBB')) die('Direct access not allowed.');

require_once MYBB_ROOT . 'inc/plugins/lib/ciudades.php';

/** Campos de la ficha de isla editables desde la consola: columna => [etiqueta, máx. caracteres]. */
function ciudad_consola_campos()
{
    return array(
        // Sin límite propio: el tope es la columna TEXT de mybb_op_islas (65.535 bytes).
        'gobierno'   => array('Gobierno', 0),
        'faccion'    => array('Facción dominante', 0),
        'tamano'     => array('Tamaño (formato "3/5: descripción")', 0),
        'comercio'   => array('Actividad comercial', 0),
        'zonas'      => array('Zonas', 0),
        'habitantes' => array('Habitantes destacados (IDs de NPC separados por comas)', 0),
    );
}

function ciudad_consola_puede($uid)
{
    return banda_es_staff($uid) || (function_exists('is_narra') && is_narra($uid));
}

function ciudad_consola_audit($uid, $texto)
{
    global $db, $mybb;
    if (!$db->table_exists('op_audit_consola_mod')) return;
    $db->write_query("INSERT INTO " . TABLE_PREFIX . "op_audit_consola_mod (staff, username, razon, log) VALUES ('"
        . (int)$uid . "', '" . $db->escape_string($mybb->user['username']) . "', 'Islas', '" . $db->escape_string($texto) . "')");
}

/** Datos de consola de todas las islas de rol (o de una): fid => fila. */
function ciudad_consola_datos($solo_fid = 0)
{
    global $db;
    $p = TABLE_PREFIX;
    $campos = array_keys(ciudad_consola_campos());
    $sel = array();
    foreach ($campos as $c) $sel[] = "i.`$c` AS `i_$c`";
    $where = 'f.isla_rol = 1' . ($solo_fid ? " AND f.fid = '" . (int)$solo_fid . "'" : '');
    $q = $db->query("SELECT f.fid, f.name, f.active, " . implode(', ', $sel) . ", i.isla_id AS tiene_ficha,
            c.owner_uid, c.tamano AS t_forzado
        FROM {$p}forums f
        LEFT JOIN {$p}op_islas i ON i.isla_id = f.fid
        LEFT JOIN {$p}op_ciudades c ON c.isla_id = f.fid
        WHERE $where ORDER BY f.name ASC");
    $out = array();
    while ($r = $db->fetch_array($q)) {
        $fila = array(
            'fid' => (int)$r['fid'], 'nombre' => $r['name'], 'activo' => (int)$r['active'],
            'ficha' => $r['tiene_ficha'] !== null, 'gobernador' => (int)$r['owner_uid'],
            'gobernador_nombre' => '', 't_forzado' => (int)$r['t_forzado'],
        );
        foreach ($campos as $c) $fila[$c] = (string)$r["i_$c"];
        if ($fila['gobernador']) {
            $f = banda_ficha_principal($fila['gobernador']);
            $fila['gobernador_nombre'] = $f && $f['nombre'] !== '' ? $f['nombre'] : ('#' . $fila['gobernador']);
        }
        $out[(int)$r['fid']] = $fila;
    }
    return $out;
}

/** Acciones consola_* (POST, JSON). Siempre termina la petición. */
function ciudad_consola_accion($action, $uid, $responder, $error)
{
    global $db, $mybb, $cache;
    if (!$uid || !ciudad_consola_puede($uid)) $error('Sin permisos');
    $es_staff = banda_es_staff($uid);
    $p = TABLE_PREFIX;

    if ($action === 'consola_guardar') {
        $isla = ciudad_isla((int)$mybb->get_input('isla_id', MyBB::INPUT_INT));
        if (!$isla) $error('Esa isla no existe o no es una isla de rol');
        $fid = (int)$isla['fid'];

        // Solo se validan los campos que cambian: lo ya guardado (aunque sea muy largo o no
        // cumpla el formato) se respeta tal cual.
        $actual = isla_registro_fila_isla($fid);
        $norm = function ($v) { return trim(str_replace("\r\n", "\n", (string)$v)); };
        $valores = array();
        foreach (ciudad_consola_campos() as $col => $info) {
            $v = $norm($mybb->get_input($col));
            $cambia = $v !== $norm(isset($actual[$col]) ? $actual[$col] : '');
            if ($cambia && strlen($v) > 65000) $error("{$info[0]}: demasiado largo (máx. unos 65.000 caracteres)");
            if ($cambia && $col === 'tamano' && $v !== '' && !preg_match('/^\s*[1-5]\s*\/\s*5/', $v)) {
                $error('El tamaño debe empezar por "N/5" (de 1/5 a 5/5) para que la ciudad sepa cuántas parcelas tiene');
            }
            $valores[$col] = $cambia ? $v : (isset($actual[$col]) ? (string)$actual[$col] : '');
        }

        $antes_isla = isla_registro_fila_isla($fid);
        $antes_t = (int)ciudad_get($fid)['tamano'];
        $set = array('nombre' => $db->escape_string($isla['name']));
        foreach ($valores as $col => $v) $set[$col] = $db->escape_string($v);
        $existe = $db->fetch_field($db->simple_select('op_islas', 'isla_id', "isla_id='$fid'", array('limit' => 1)), 'isla_id');
        if ($existe !== null && $existe !== false) {
            $db->update_query('op_islas', $set, "isla_id='$fid'");
        } else {
            $set['isla_id'] = $fid;
            $set['facilities'] = '';
            $db->insert_query('op_islas', $set);
        }
        $cambios = "datos de la ficha";

        if ($es_staff) {
            if ($mybb->get_input('gobernador_enviado') === '1') {
                if ($err = ciudad_asignar_gobernador($isla, trim($mybb->get_input('quien')), $uid)) $error($err);
            }
            $t = (int)$mybb->get_input('t_forzado', MyBB::INPUT_INT);
            if ($t < 0 || $t > 5) $error('Tamaño de ciudad no válido');
            ciudad_asegurar($fid);
            $db->update_query('op_ciudades', array('tamano' => $t), "isla_id='$fid'");
            $cambios .= ", gobernador y tamaño de ciudad";
        }
        $etq = array();
        foreach (ciudad_consola_campos() as $col => $info) $etq[$col] = preg_replace('/\s*\(.*$/', '', $info[0]);
        $dif = isla_registro_diff($antes_isla, isla_registro_fila_isla($fid), $etq);
        if ($es_staff && $antes_t !== $t) {
            $txt = function ($v) { return $v ? "$v/5" : 'según la ficha de la isla'; };
            $dif[] = array('Tamaño forzado de la ciudad', $txt($antes_t), $txt($t));
        }
        if ($dif) {
            isla_registro($fid, 'consola', 'Edición desde el registro de ciudades', $dif);
            $cambios .= ': ' . implode(', ', array_map(function ($d) { return $d[0]; }, $dif));
        } else {
            $cambios .= ' (sin cambios)';
        }
        ciudad_consola_audit($uid, "Isla {$isla['name']} ($fid) editada desde el registro de ciudades por {$mybb->user['username']}: $cambios.");
        $filas = ciudad_consola_datos($fid);
        $responder(array('ok' => 1, 'isla' => $filas[$fid]));
    }

    if (!$es_staff) $error('Solo el staff puede hacer eso');

    if ($action === 'consola_buscar') {
        $q = trim($mybb->get_input('q'));
        if (mb_strlen($q) < 2) $responder(array('ok' => 1, 'foros' => array()));
        $like = $db->escape_string_like($q);
        $res = array();
        $r = $db->query("SELECT f.fid, f.name, f.parentlist, pf.name AS padre
            FROM {$p}forums f
            LEFT JOIN {$p}forums pf ON pf.fid = f.pid
            WHERE f.type = 'f' AND (f.isla_rol IS NULL OR f.isla_rol <> 1)
              AND (f.name LIKE '%$like%'" . (ctype_digit($q) ? " OR f.fid = '" . (int)$q . "'" : '') . ")
            ORDER BY f.name ASC LIMIT 15");
        while ($f = $db->fetch_array($r)) {
            $res[] = array('fid' => (int)$f['fid'], 'nombre' => $f['name'], 'padre' => (string)$f['padre']);
        }
        $responder(array('ok' => 1, 'foros' => $res));
    }

    if ($action === 'consola_alta') {
        $fid = (int)$mybb->get_input('fid', MyBB::INPUT_INT);
        $f = $db->fetch_array($db->simple_select('forums', 'fid, name, type, isla_rol', "fid='$fid'", array('limit' => 1)));
        if (!$f || $f['type'] !== 'f') $error('Ese foro no existe');
        if ((int)$f['isla_rol'] === 1) $error('Ese foro ya es una isla de rol');
        $db->update_query('forums', array('isla_rol' => 1), "fid='$fid'");
        $cache->update_forums();
        isla_registro($fid, 'consola', 'Alta como isla de rol', array(array('Isla de rol', 'No', 'Sí')));
        ciudad_consola_audit($uid, "Foro {$f['name']} ($fid) marcado como isla de rol desde el registro de ciudades por {$mybb->user['username']}.");
        $responder(array('ok' => 1));
    }

    $error('Acción desconocida');
}
