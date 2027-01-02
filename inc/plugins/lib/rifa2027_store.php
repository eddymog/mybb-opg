<?php
/**
 * Rifa de Año Nuevo 2027: almacén y transacciones (canje, papeletas, concesión inicial, inicio, reversión).
 *
 * Orden de bloqueos en todas las operaciones: ficha, configuración, premios, inventario.
 * Todo cambio de saldo o stock va dentro de una transacción y se comprueba con affected_rows.
 */

if (!defined('IN_MYBB')) {
    die('Direct access not allowed.');
}

require_once dirname(__FILE__) . '/rifa2027_catalogo.php';

define('OPG_RIFA_INTENTOS_SORTEO', 3);
define('OPG_RIFA_DIAS_ACTIVIDAD', 30);
define('OPG_RIFA_FORO_ROL', 10);

/* ------------------------------------------------------------------ */
/* Utilidades                                                          */
/* ------------------------------------------------------------------ */

function opg_rifa_q($sql)
{
    global $db;
    return $db->write_query($sql, 1);
}

function opg_rifa_respuesta($ok, $codigo, $mensaje, $datos = null)
{
    return array('success' => (bool)$ok, 'code' => (string)$codigo, 'message' => (string)$mensaje, 'data' => $datos);
}

function opg_rifa_clave_valida($clave)
{
    return is_string($clave) && preg_match('/^[A-Za-z0-9_\-]{8,64}$/D', $clave) === 1;
}

function opg_rifa_uid_valido($uid)
{
    return opg_rifa_entero_positivo($uid, 4294967295) !== null;
}

function opg_rifa_auditar($uid, $username, $texto)
{
    if (function_exists('log_audit')) {
        log_audit((int)$uid, (string)$username, '[Rifa 2027]', $texto);
    }
}

function opg_rifa_comenzar()
{
    return opg_rifa_q('START TRANSACTION') !== false;
}

function opg_rifa_confirmar()
{
    return opg_rifa_q('COMMIT') !== false;
}

function opg_rifa_deshacer()
{
    opg_rifa_q('ROLLBACK');
}

/** Ficha activa y aprobada, bloqueada para el resto de la transacción. Null si no puede participar. */
function opg_rifa_ficha_bloquear($uid)
{
    global $db;
    $uid = (int)$uid;
    if ($uid <= 0) {
        return null;
    }
    $tabla = $db->table_prefix . 'op_fichas';
    $consulta = opg_rifa_q("SELECT * FROM `{$tabla}` WHERE fid = '{$uid}' AND aprobada_por NOT IN ('sin_aprobar','pendiente_reset')"
        . " AND (muerto IS NULL OR muerto = '0') LIMIT 1 FOR UPDATE");
    $fila = $consulta ? $db->fetch_array($consulta) : null;
    return $fila ?: null;
}

function opg_rifa_ficha_elegible($uid)
{
    global $db;
    $uid = (int)$uid;
    $tabla = $db->table_prefix . 'op_fichas';
    $consulta = opg_rifa_q("SELECT fid FROM `{$tabla}` WHERE fid = '{$uid}' AND aprobada_por NOT IN ('sin_aprobar','pendiente_reset')"
        . " AND (muerto IS NULL OR muerto = '0') LIMIT 1");
    return $consulta && $db->fetch_array($consulta) ? true : false;
}

/** Configuración bloqueada en exclusiva. Serializa los canjes entre sí y con inicio, pausa y reversión. */
function opg_rifa_config_bloquear()
{
    global $db;
    $tabla = opg_rifa_tabla('config');
    $consulta = opg_rifa_q("SELECT * FROM `{$tabla}` WHERE id = 1 LIMIT 1 FOR UPDATE");
    $fila = $consulta ? $db->fetch_array($consulta) : null;
    return $fila ?: null;
}

/** Configuración en lectura compartida (espera si un canje o el staff la tienen bloqueada). */
function opg_rifa_config_compartida()
{
    global $db;
    $tabla = opg_rifa_tabla('config');
    $consulta = opg_rifa_q("SELECT * FROM `{$tabla}` WHERE id = 1 LIMIT 1 LOCK IN SHARE MODE");
    $fila = $consulta ? $db->fetch_array($consulta) : null;
    return $fila ?: null;
}

/**
 * Actividad en la zona de rol: al menos un post visible, en un tema visible del foro de rol o sus subforos,
 * en los últimos OPG_RIFA_DIAS_ACTIVIDAD días. Misma definición de "zona de rol" que op/estadisticas.php.
 */
function opg_rifa_activo_en_rol($uid, $ahora = null)
{
    global $db;
    $uid = (int)$uid;
    if ($uid <= 0) {
        return false;
    }
    $ahora = $ahora === null ? time() : (int)$ahora;
    $desde = $ahora - OPG_RIFA_DIAS_ACTIVIDAD * 86400;
    $p = $db->table_prefix;
    $foro = (int)OPG_RIFA_FORO_ROL;
    $consulta = opg_rifa_q("SELECT p.pid FROM `{$p}posts` p INNER JOIN `{$p}threads` t ON t.tid = p.tid INNER JOIN `{$p}forums` fo ON fo.fid = t.fid"
        . " WHERE p.uid = '{$uid}' AND p.dateline >= '{$desde}' AND p.dateline <= '{$ahora}' AND p.visible = '1' AND t.visible = '1'"
        . " AND (fo.fid = '{$foro}' OR FIND_IN_SET({$foro}, fo.parentlist)) LIMIT 1");
    return $consulta && $db->fetch_array($consulta) ? true : false;
}

function opg_rifa_papeletas($uid)
{
    global $db;
    $uid = (int)$uid;
    $tabla = $db->table_prefix . 'op_inventario';
    $id = $db->escape_string(OPG_RIFA_OBJETO_PAPELETA);
    $consulta = opg_rifa_q("SELECT cantidad FROM `{$tabla}` WHERE uid = '{$uid}' AND objeto_id = '{$id}' LIMIT 1");
    $fila = $consulta ? $db->fetch_array($consulta) : null;
    return $fila ? (int)$fila['cantidad'] : 0;
}

function opg_rifa_consumir_papeleta($uid)
{
    global $db;
    $uid = (int)$uid;
    $tabla = $db->table_prefix . 'op_inventario';
    $id = $db->escape_string(OPG_RIFA_OBJETO_PAPELETA);
    $r = opg_rifa_q("UPDATE `{$tabla}` SET cantidad = cantidad - 1 WHERE uid = '{$uid}' AND objeto_id = '{$id}' AND cantidad > 0");
    return $r !== false && (int)$db->affected_rows() === 1;
}

function opg_rifa_dar_papeletas($uid, $cantidad)
{
    global $db;
    $uid = (int)$uid;
    $cantidad = (int)$cantidad;
    if ($uid <= 0 || $cantidad <= 0) {
        return false;
    }
    $tabla = $db->table_prefix . 'op_inventario';
    $id = $db->escape_string(OPG_RIFA_OBJETO_PAPELETA);
    $r = opg_rifa_q("INSERT INTO `{$tabla}` (`objeto_id`,`uid`,`cantidad`) VALUES ('{$id}','{$uid}','{$cantidad}')"
        . ' ON DUPLICATE KEY UPDATE cantidad = cantidad + VALUES(cantidad)');
    return $r !== false && (int)$db->affected_rows() > 0;
}

/** Campo de mybb_op_fichas (o users) que se modifica con cada recurso. */
function opg_rifa_mapa_recursos()
{
    return array(
        'berries' => array('op_fichas', 'berries', 'fid'),
        'nikas' => array('op_fichas', 'nika', 'fid'),
        'puntos_oficio' => array('op_fichas', 'puntos_oficio', 'fid'),
        'experiencia' => array('users', 'newpoints', 'uid'),
    );
}

/** Aplica una entrega simple (objeto o recurso). */
function opg_rifa_aplicar_una($uid, $tipo, $id, $cantidad)
{
    global $db;
    $uid = (int)$uid;
    $cantidad = (int)$cantidad;
    if ($uid <= 0 || $cantidad <= 0) {
        return false;
    }
    if ($tipo === 'objeto') {
        $idSql = $db->escape_string($id);
        $tablaObjetos = $db->table_prefix . 'op_objetos';
        $existe = opg_rifa_q("SELECT objeto_id FROM `{$tablaObjetos}` WHERE objeto_id = '{$idSql}' LIMIT 1");
        if (!$existe || !$db->fetch_array($existe)) {
            return false;
        }
        $tabla = $db->table_prefix . 'op_inventario';
        $r = opg_rifa_q("INSERT INTO `{$tabla}` (`objeto_id`,`uid`,`cantidad`) VALUES ('{$idSql}','{$uid}','{$cantidad}')"
            . ' ON DUPLICATE KEY UPDATE cantidad = cantidad + VALUES(cantidad)');
        return $r !== false && (int)$db->affected_rows() > 0;
    }
    $mapa = opg_rifa_mapa_recursos();
    if (!isset($mapa[$tipo])) {
        return false;
    }
    list($tabla, $campo, $clave) = $mapa[$tipo];
    $tabla = $db->table_prefix . $tabla;
    $r = opg_rifa_q("UPDATE `{$tabla}` SET {$campo} = {$campo} + {$cantidad} WHERE {$clave} = '{$uid}'");
    return $r !== false && (int)$db->affected_rows() === 1;
}

/** Quita una entrega ya hecha (para revertir). Falla si la persona ya no tiene lo necesario. */
function opg_rifa_retirar_una($uid, $tipo, $id, $cantidad)
{
    global $db;
    $uid = (int)$uid;
    $cantidad = (int)$cantidad;
    if ($tipo === 'objeto') {
        $tabla = $db->table_prefix . 'op_inventario';
        $idSql = $db->escape_string($id);
        $r = opg_rifa_q("UPDATE `{$tabla}` SET cantidad = cantidad - {$cantidad} WHERE uid = '{$uid}' AND objeto_id = '{$idSql}' AND cantidad >= {$cantidad}");
        return $r !== false && (int)$db->affected_rows() === 1;
    }
    $mapa = opg_rifa_mapa_recursos();
    if (!isset($mapa[$tipo])) {
        return false;
    }
    list($tabla, $campo, $clave) = $mapa[$tipo];
    $tabla = $db->table_prefix . $tabla;
    $r = opg_rifa_q("UPDATE `{$tabla}` SET {$campo} = {$campo} - {$cantidad} WHERE {$clave} = '{$uid}' AND {$campo} >= {$cantidad}");
    return $r !== false && (int)$db->affected_rows() === 1;
}

/**
 * La experiencia vive en mybb_users.newpoints, que es MyISAM: un ROLLBACK no la deshace. Por eso nunca se aplica
 * dentro de la transacción "a ciegas": entregar() y retirar() la acumulan en $experiencia (por referencia) y quien
 * llama la aplica con opg_rifa_aplicar_experiencia() en el último paso, justo antes del COMMIT, o no la aplica
 * (prueba de staff).
 */
function opg_rifa_es_experiencia($tipo)
{
    return $tipo === 'experiencia';
}

/** Entrega completa de un premio normalizado (principal y extras): todo o nada dentro de la transacción. */
function opg_rifa_entregar($uid, $entrega, &$experiencia)
{
    $experiencia = 0;
    $partes = array_merge(array($entrega), $entrega['extras']);
    foreach ($partes as $parte) {
        if (opg_rifa_es_experiencia($parte['tipo'])) {
            $experiencia += (int)$parte['cantidad'];
        } elseif (!opg_rifa_aplicar_una($uid, $parte['tipo'], $parte['id'], $parte['cantidad'])) {
            return false;
        }
    }
    return true;
}

function opg_rifa_retirar($uid, $entrega, &$experiencia)
{
    $experiencia = 0;
    $partes = array_merge(array($entrega), $entrega['extras']);
    foreach ($partes as $parte) {
        if (opg_rifa_es_experiencia($parte['tipo'])) {
            $experiencia += (int)$parte['cantidad'];
        } elseif (!opg_rifa_retirar_una($uid, $parte['tipo'], $parte['id'], $parte['cantidad'])) {
            return false;
        }
    }
    return true;
}

function opg_rifa_premios_disponibles()
{
    global $db;
    $tabla = opg_rifa_tabla('premios');
    $consulta = opg_rifa_q("SELECT * FROM `{$tabla}` WHERE ilimitado = 1 OR unidades_restantes > 0");
    $filas = array();
    while ($consulta && ($fila = $db->fetch_array($consulta))) {
        $fila['id'] = (int)$fila['id'];
        $fila['ilimitado'] = (int)$fila['ilimitado'];
        $fila['unidades_restantes'] = (int)$fila['unidades_restantes'];
        $filas[] = $fila;
    }
    return $filas;
}

function opg_rifa_canje_por_clave($uid, $clave)
{
    global $db;
    $uid = (int)$uid;
    $tabla = opg_rifa_tabla('canjes');
    $claveSql = $db->escape_string($clave);
    $consulta = opg_rifa_q("SELECT * FROM `{$tabla}` WHERE uid = '{$uid}' AND clave = '{$claveSql}' LIMIT 1");
    $fila = $consulta ? $db->fetch_array($consulta) : null;
    return $fila ?: null;
}

function opg_rifa_canjes_del_dia($uid, $dia)
{
    global $db;
    $uid = (int)$uid;
    $tabla = opg_rifa_tabla('canjes');
    $diaSql = $db->escape_string($dia);
    $consulta = opg_rifa_q("SELECT COUNT(*) AS n FROM `{$tabla}` WHERE uid = '{$uid}' AND dia_evento = '{$diaSql}' AND revertido = 0");
    $fila = $consulta ? $db->fetch_array($consulta) : null;
    return $fila ? (int)$fila['n'] : 0;
}

/* ------------------------------------------------------------------ */
/* Canje                                                               */
/* ------------------------------------------------------------------ */

function opg_rifa_resultado_canje($canje, $uid, $tope, $dia)
{
    return array(
        'premio' => $canje['nombre'],
        'premio_id' => (int)$canje['premio_id'],
        'tier' => $canje['tier'],
        'canje_id' => (int)$canje['id'],
        'papeletas' => opg_rifa_papeletas($uid),
        'cupo_restante' => opg_rifa_cupo_restante(opg_rifa_canjes_del_dia($uid, $dia), $tope),
    );
}

/**
 * Canjea una papeleta por un premio de la tómbola. Transacción única: todo o nada.
 */
function opg_rifa_canjear($uid, $clave, $username = '', $ahora = null, $azar = null)
{
    global $db;
    if (!opg_rifa_uid_valido($uid) || !opg_rifa_clave_valida($clave)) {
        return opg_rifa_respuesta(false, 'invalid_request', 'Petición no válida.');
    }
    $uid = (int)$uid;
    $ahora = $ahora === null ? time() : (int)$ahora;
    $azar = $azar === null ? 'random_int' : $azar;

    $previo = opg_rifa_canje_por_clave($uid, $clave);
    if ($previo) {
        $cfg = opg_rifa_config();
        return opg_rifa_respuesta(true, 'duplicate', 'Este canje ya se había hecho.',
            opg_rifa_resultado_canje($previo, $uid, $cfg ? (int)$cfg['tope_diario'] : 5, $previo['dia_evento']));
    }

    if (!opg_rifa_comenzar()) {
        return opg_rifa_respuesta(false, 'busy', 'Inténtalo de nuevo en unos segundos.');
    }
    if (opg_rifa_ficha_bloquear($uid) === null) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'not_eligible', 'Solo pueden participar personajes con ficha activa y aprobada.');
    }
    $config = opg_rifa_config_bloquear();
    if (!$config) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'not_started', 'La rifa no está disponible.');
    }
    if (!opg_rifa_estado_permite($config['estado'], 'canjear')) {
        opg_rifa_deshacer();
        $codigos = array('sin_iniciar' => array('not_started', 'La rifa todavía no ha empezado.'),
            'pausada' => array('paused', 'La rifa está en pausa.'), 'terminada' => array('finished', 'La rifa ya terminó.'));
        $c = isset($codigos[$config['estado']]) ? $codigos[$config['estado']] : array('not_started', 'La rifa no está disponible.');
        return opg_rifa_respuesta(false, $c[0], $c[1]);
    }

    if (!opg_rifa_activo_en_rol($uid, $ahora)) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'inactive', 'Para canjear necesitas haber publicado en la zona de rol en los últimos ' . OPG_RIFA_DIAS_ACTIVIDAD . ' días.');
    }

    $tope = (int)$config['tope_diario'];
    $dia = opg_rifa_dia_evento($ahora);
    if (opg_rifa_cupo_restante(opg_rifa_canjes_del_dia($uid, $dia), $tope) <= 0) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'quota_reached', 'Hoy ya usaste tus ' . $tope . ' canjes. El cupo se reinicia a las 06:00 (hora de Madrid).');
    }
    if (!opg_rifa_consumir_papeleta($uid)) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'no_tickets', 'No tienes papeletas.');
    }

    $premio = null;
    for ($intento = 0; $intento < OPG_RIFA_INTENTOS_SORTEO; $intento++) {
        $disponibles = opg_rifa_premios_disponibles();
        $elegido = opg_rifa_sortear($disponibles, $azar);
        if ($elegido === null) {
            opg_rifa_deshacer();
            return opg_rifa_respuesta(false, 'finished', 'No quedan premios disponibles.');
        }
        if ($elegido['ilimitado']) {
            $premio = $elegido;
            break;
        }
        $tablaPremios = opg_rifa_tabla('premios');
        $r = opg_rifa_q("UPDATE `{$tablaPremios}` SET unidades_restantes = unidades_restantes - 1 WHERE id = '" . (int)$elegido['id'] . "' AND unidades_restantes > 0");
        if ($r !== false && (int)$db->affected_rows() === 1) {
            $premio = $elegido;
            break;
        }
    }
    if ($premio === null) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'busy', 'Inténtalo de nuevo en unos segundos.');
    }

    $entrega = opg_rifa_normalizar_premio($premio);
    $experiencia = 0;
    if ($entrega === null || !opg_rifa_entregar($uid, $entrega, $experiencia)) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'delivery_failed', 'No se pudo entregar el premio. No se gastó tu papeleta.');
    }

    $tablaCanjes = opg_rifa_tabla('canjes');
    $nombreSql = $db->escape_string($premio['nombre']);
    $tierSql = $db->escape_string($premio['tier']);
    $diaSql = $db->escape_string($dia);
    $claveSql = $db->escape_string($clave);
    $r = opg_rifa_q("INSERT INTO `{$tablaCanjes}` (uid,premio_id,tier,nombre,dia_evento,clave,fecha,revertido) VALUES ('{$uid}','" . (int)$premio['id']
        . "','{$tierSql}','{$nombreSql}','{$diaSql}','{$claveSql}','{$ahora}',0)");
    if ($r === false) {
        opg_rifa_deshacer();
        $repetido = opg_rifa_canje_por_clave($uid, $clave);
        if ($repetido) {
            return opg_rifa_respuesta(true, 'duplicate', 'Este canje ya se había hecho.', opg_rifa_resultado_canje($repetido, $uid, $tope, $dia));
        }
        return opg_rifa_respuesta(false, 'busy', 'Inténtalo de nuevo en unos segundos.');
    }
    $canjeId = (int)$db->insert_id();

    if (!$premio['ilimitado']) {
        $tablaPremios = opg_rifa_tabla('premios');
        $consulta = opg_rifa_q("SELECT COUNT(*) AS n FROM `{$tablaPremios}` WHERE ilimitado = 0 AND unidades_restantes > 0");
        $fila = $consulta ? $db->fetch_array($consulta) : null;
        if ($fila && (int)$fila['n'] === 0) {
            $tablaConfig = opg_rifa_tabla('config');
            opg_rifa_q("UPDATE `{$tablaConfig}` SET estado = 'terminada', fecha_fin = '{$ahora}' WHERE id = 1 AND estado = 'en_curso'");
        }
    }

    // Experiencia (MyISAM, no transaccional): último paso antes del COMMIT y con compensación si el COMMIT falla.
    if ($experiencia > 0 && !opg_rifa_aplicar_una($uid, 'experiencia', '', $experiencia)) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'delivery_failed', 'No se pudo entregar el premio. No se gastó tu papeleta.');
    }
    if (!opg_rifa_confirmar()) {
        opg_rifa_deshacer();
        if ($experiencia > 0) {
            opg_rifa_retirar_una($uid, 'experiencia', '', $experiencia);
        }
        return opg_rifa_respuesta(false, 'busy', 'Inténtalo de nuevo en unos segundos.');
    }

    opg_rifa_auditar($uid, $username, 'Canje #' . $canjeId . ': ' . $premio['nombre'] . ' (' . $premio['tier'] . ').');
    $canje = array('id' => $canjeId, 'premio_id' => $premio['id'], 'nombre' => $premio['nombre'], 'tier' => $premio['tier']);
    return opg_rifa_respuesta(true, 'claimed', 'Has recibido: ' . $premio['nombre'], opg_rifa_resultado_canje($canje, $uid, $tope, $dia));
}

/**
 * Prueba de canje para staff: ejecuta el mismo sorteo y la misma entrega que un canje real, pero dentro de una
 * transacción que SIEMPRE se revierte. No consume papeleta ni stock, no registra nada, no exige estado, cupo ni
 * actividad, y puede forzar el tier. Sirve para comprobar que cada premio se puede entregar (objetos que existen).
 */
function opg_rifa_probar_canje($uid, $tierForzado = null, $azar = null)
{
    if (!opg_rifa_uid_valido($uid)) {
        return opg_rifa_respuesta(false, 'invalid_request', 'Petición no válida.');
    }
    if ($tierForzado !== null && $tierForzado !== '' && !opg_rifa_tier_valido($tierForzado)) {
        return opg_rifa_respuesta(false, 'invalid_request', 'Tier no válido.');
    }
    $uid = (int)$uid;
    $azar = $azar === null ? 'random_int' : $azar;
    if (!opg_rifa_comenzar()) {
        return opg_rifa_respuesta(false, 'busy', 'Inténtalo de nuevo en unos segundos.');
    }
    $resultado = opg_rifa_respuesta(false, 'busy', 'No se pudo probar el canje.');
    if (opg_rifa_ficha_bloquear($uid) === null) {
        $resultado = opg_rifa_respuesta(false, 'not_eligible', 'Necesitas una ficha activa y aprobada para probar.');
    } elseif (($config = opg_rifa_config_bloquear()) === null) {
        $resultado = opg_rifa_respuesta(false, 'not_started', 'La rifa no está disponible.');
    } else {
        if ($config['estado'] === 'sin_iniciar') {
            // Antes de iniciar las unidades restantes aún están a 0: se rellenan solo dentro de esta transacción.
            opg_rifa_q('UPDATE `' . opg_rifa_tabla('premios') . '` SET unidades_restantes = unidades_iniciales WHERE ilimitado = 0');
        }
        $disponibles = opg_rifa_premios_disponibles();
        if ($tierForzado) {
            $disponibles = array_values(array_filter($disponibles, function ($p) use ($tierForzado) {
                return $p['tier'] === $tierForzado;
            }));
        }
        $elegido = opg_rifa_sortear($disponibles, $azar);
        $entrega = $elegido ? opg_rifa_normalizar_premio($elegido) : null;
        if ($elegido === null) {
            $resultado = opg_rifa_respuesta(false, 'finished', 'No hay premios disponibles' . ($tierForzado ? ' en ese tier.' : '.'));
        } elseif ($entrega === null || !opg_rifa_entregar($uid, $entrega, $experienciaPrueba)) {
            $resultado = opg_rifa_respuesta(false, 'delivery_failed', 'El premio "' . $elegido['nombre'] . '" NO se podría entregar (¿falta algún objeto?).');
        } else {
            $resultado = opg_rifa_respuesta(true, 'test', 'Prueba: saldría "' . $elegido['nombre'] . '". No se guardó nada.', array(
                'premio' => $elegido['nombre'], 'premio_id' => (int)$elegido['id'], 'tier' => $elegido['tier'],
                'papeletas' => opg_rifa_papeletas($uid), 'prueba' => true,
            ));
        }
    }
    opg_rifa_deshacer();
    return $resultado;
}

/* ------------------------------------------------------------------ */
/* Nikas y papeletas                                                   */
/* ------------------------------------------------------------------ */

function opg_rifa_cambio_por_clave($uid, $clave)
{
    global $db;
    $uid = (int)$uid;
    $tabla = opg_rifa_tabla('cambios');
    $claveSql = $db->escape_string($clave);
    $consulta = opg_rifa_q("SELECT * FROM `{$tabla}` WHERE uid = '{$uid}' AND clave = '{$claveSql}' LIMIT 1");
    $fila = $consulta ? $db->fetch_array($consulta) : null;
    return $fila ?: null;
}

function opg_rifa_nikas($uid)
{
    global $db;
    $uid = (int)$uid;
    $tabla = $db->table_prefix . 'op_fichas';
    $consulta = opg_rifa_q("SELECT nika FROM `{$tabla}` WHERE fid = '{$uid}' LIMIT 1");
    $fila = $consulta ? $db->fetch_array($consulta) : null;
    return $fila ? (int)$fila['nika'] : 0;
}

function opg_rifa_insertar_compra($uid, $cantidad, $nikas, $clave, $ahora)
{
    global $db;
    $tabla = opg_rifa_tabla('cambios');
    $claveSql = $db->escape_string($clave);
    return opg_rifa_q("INSERT INTO `{$tabla}` (uid,sentido,papeletas,nikas,clave,fecha) VALUES ('" . (int)$uid . "','compra'," . (int)$cantidad . ",'" . (int)$nikas . "','{$claveSql}','" . (int)$ahora . "')") !== false;
}

/** Compra todas las papeletas en una sola transacción. Solo con la rifa en curso. */
function opg_rifa_comprar_papeleta($uid, $clave, $username = '', $ahora = null, $cantidad = 1)
{
    global $db;
    if (!opg_rifa_uid_valido($uid) || !opg_rifa_clave_valida($clave)) {
        return opg_rifa_respuesta(false, 'invalid_request', 'Petición no válida.');
    }
    if ((!is_int($cantidad) && !is_string($cantidad)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$cantidad) || $cantidad > 4294967295) {
        return opg_rifa_respuesta(false, 'invalid_request', 'Indica una cantidad entera positiva.');
    }
    $cantidad = (int)$cantidad;
    $uid = (int)$uid;
    $ahora = $ahora === null ? time() : (int)$ahora;
    $previo = opg_rifa_cambio_por_clave($uid, $clave);
    if ($previo) {
        return opg_rifa_respuesta(true, 'duplicate', 'Esta compra ya se había hecho.', array('papeletas' => opg_rifa_papeletas($uid), 'nikas' => opg_rifa_nikas($uid)));
    }
    if (!opg_rifa_comenzar()) {
        return opg_rifa_respuesta(false, 'busy', 'Inténtalo de nuevo en unos segundos.');
    }
    if (opg_rifa_ficha_bloquear($uid) === null) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'not_eligible', 'Solo pueden participar personajes con ficha activa y aprobada.');
    }
    $config = opg_rifa_config_compartida();
    if (!$config || !opg_rifa_estado_permite($config['estado'], 'comprar')) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'not_active', 'Las papeletas solo se pueden comprar mientras la rifa está en curso.');
    }
    $precio = (int)$config['precio_nikas'] * $cantidad;
    if ($precio <= 0 || $precio > 4294967295) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'invalid_request', 'Importe fuera de rango.');
    }
    $tablaFichas = $db->table_prefix . 'op_fichas';
    $r = opg_rifa_q("UPDATE `{$tablaFichas}` SET nika = nika - {$precio} WHERE fid = '{$uid}' AND nika >= {$precio}");
    if ($r === false || (int)$db->affected_rows() !== 1) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'no_nikas', 'No tienes Nikas suficientes.');
    }
    if (!opg_rifa_dar_papeletas($uid, $cantidad) || !opg_rifa_insertar_compra($uid, $cantidad, $precio, $clave, $ahora)) {
        opg_rifa_deshacer();
        $repetido = opg_rifa_cambio_por_clave($uid, $clave);
        if ($repetido) {
            return opg_rifa_respuesta(true, 'duplicate', 'Esta compra ya se había hecho.', array('papeletas' => opg_rifa_papeletas($uid), 'nikas' => opg_rifa_nikas($uid)));
        }
        return opg_rifa_respuesta(false, 'busy', 'Inténtalo de nuevo en unos segundos.');
    }
    if (!opg_rifa_confirmar()) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'busy', 'Inténtalo de nuevo en unos segundos.');
    }
    $texto = $cantidad === 1 ? '1 papeleta' : $cantidad . ' papeletas';
    opg_rifa_auditar($uid, $username, 'Compra ' . $texto . ' por ' . $precio . ' Nikas.');
    return opg_rifa_respuesta(true, 'bought', 'Has comprado ' . $texto . '.', array('papeletas' => opg_rifa_papeletas($uid), 'nikas' => opg_rifa_nikas($uid)));
}

/* ------------------------------------------------------------------ */
/* Concesión inicial                                                   */
/* ------------------------------------------------------------------ */

/**
 * Concede las papeletas iniciales: una por cada Calabaza Podrida de la tirada de cofre (objeto_id '+CALPOD',
 * todo el historial). Idempotente por uid. No toca la papeleta que ya tengan (la del Adviento).
 *
 * @return array procesados, concedidos, calabazas, papeletas, omitidos (uid => calabazas), siguiente (uid|null)
 */
function opg_rifa_conceder_iniciales($desdeUid = 0, $limite = 200, $ahora = null)
{
    global $db;
    $ahora = $ahora === null ? time() : (int)$ahora;
    $desdeUid = max(0, (int)$desdeUid);
    $limite = max(1, min(1000, (int)$limite));
    $tablaTirada = $db->table_prefix . 'op_tirada_cofre';
    $tablaConcesiones = opg_rifa_tabla('concesiones');
    $resumen = array('procesados' => 0, 'concedidos' => 0, 'ya_concedidos' => 0, 'calabazas' => 0, 'papeletas' => 0, 'omitidos' => array(), 'siguiente' => null);

    $consulta = opg_rifa_q("SELECT uid, COUNT(*) AS n FROM `{$tablaTirada}` WHERE objeto_id = '+CALPOD' AND uid > '{$desdeUid}' GROUP BY uid ORDER BY uid ASC LIMIT " . ($limite + 1));
    $filas = array();
    while ($consulta && ($fila = $db->fetch_array($consulta))) {
        $filas[] = array('uid' => (int)$fila['uid'], 'n' => (int)$fila['n']);
    }
    if (count($filas) > $limite) {
        array_pop($filas);
        $resumen['siguiente'] = $filas[count($filas) - 1]['uid'];
    }

    foreach ($filas as $fila) {
        $uid = $fila['uid'];
        $n = $fila['n'];
        $resumen['procesados']++;
        $existe = opg_rifa_q("SELECT uid FROM `{$tablaConcesiones}` WHERE uid = '{$uid}' LIMIT 1");
        if ($existe && $db->fetch_array($existe)) {
            $resumen['ya_concedidos']++;
            continue;
        }
        if (!opg_rifa_comenzar()) {
            continue;
        }
        if (opg_rifa_ficha_bloquear($uid) === null) {
            opg_rifa_deshacer();
            $resumen['omitidos'][$uid] = $n;
            continue;
        }
        $r = opg_rifa_q("INSERT INTO `{$tablaConcesiones}` (uid,calabazas,papeletas,fecha) VALUES ('{$uid}','{$n}','{$n}','{$ahora}')");
        if ($r === false || !opg_rifa_dar_papeletas($uid, $n) || !opg_rifa_confirmar()) {
            opg_rifa_deshacer();
            continue;
        }
        $resumen['concedidos']++;
        $resumen['calabazas'] += $n;
        $resumen['papeletas'] += $n;
    }
    return $resumen;
}

/* ------------------------------------------------------------------ */
/* Inicio, pausa y reversión (staff)                                   */
/* ------------------------------------------------------------------ */

/** Inicia la rifa: exige catálogo válido, lo bloquea y deja las unidades restantes iguales a las iniciales. */
function opg_rifa_iniciar($ahora = null)
{
    global $db;
    $ahora = $ahora === null ? time() : (int)$ahora;
    if (!opg_rifa_comenzar()) {
        return opg_rifa_respuesta(false, 'busy', 'Inténtalo de nuevo.');
    }
    $config = opg_rifa_config_bloquear();
    if (!$config || $config['estado'] !== 'sin_iniciar') {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'invalid_state', 'La rifa ya se inició.');
    }
    $estado = opg_rifa_estado_catalogo();
    if ($estado['errores']) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'invalid_catalog', 'El catálogo tiene errores y no se puede iniciar.', $estado['errores']);
    }
    $tablaConfig = opg_rifa_tabla('config');
    $tablaPremios = opg_rifa_tabla('premios');
    $r1 = opg_rifa_q("UPDATE `{$tablaConfig}` SET estado = 'en_curso', fecha_inicio = '{$ahora}', fecha_fin = 0, catalogo_bloqueado = 1 WHERE id = 1 AND estado = 'sin_iniciar'");
    $ok1 = $r1 !== false && (int)$db->affected_rows() === 1;
    $r2 = opg_rifa_q("UPDATE `{$tablaPremios}` SET unidades_restantes = unidades_iniciales WHERE ilimitado = 0");
    if (!$ok1 || $r2 === false || !opg_rifa_confirmar()) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'busy', 'Inténtalo de nuevo.');
    }
    return opg_rifa_respuesta(true, 'started', 'La rifa está en curso.');
}

function opg_rifa_cambiar_estado($desde, $hacia)
{
    global $db;
    if (!in_array($desde, opg_rifa_estados(), true) || !in_array($hacia, opg_rifa_estados(), true)) {
        return opg_rifa_respuesta(false, 'invalid_request', 'Estado no válido.');
    }
    if (!opg_rifa_comenzar()) {
        return opg_rifa_respuesta(false, 'busy', 'Inténtalo de nuevo.');
    }
    $config = opg_rifa_config_bloquear();
    $tabla = opg_rifa_tabla('config');
    $r = $config && $config['estado'] === $desde
        ? opg_rifa_q("UPDATE `{$tabla}` SET estado = '{$hacia}' WHERE id = 1 AND estado = '{$desde}'") : false;
    if ($r === false || (int)$db->affected_rows() !== 1 || !opg_rifa_confirmar()) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'invalid_state', 'La rifa no está en el estado esperado.');
    }
    return opg_rifa_respuesta(true, 'ok', 'Estado actualizado.');
}

function opg_rifa_pausar()
{
    return opg_rifa_cambiar_estado('en_curso', 'pausada');
}

function opg_rifa_reanudar()
{
    return opg_rifa_cambiar_estado('pausada', 'en_curso');
}

/**
 * Revierte un canje: devuelve la papeleta y la unidad del premio, y retira lo entregado.
 * Si la persona ya no tiene el premio, no se completa nada y se avisa.
 */
function opg_rifa_revertir_canje($canjeId, $ahora = null)
{
    global $db;
    $canjeId = (int)$canjeId;
    if ($canjeId <= 0) {
        return opg_rifa_respuesta(false, 'invalid_request', 'Canje no válido.');
    }
    if (!opg_rifa_comenzar()) {
        return opg_rifa_respuesta(false, 'busy', 'Inténtalo de nuevo.');
    }
    opg_rifa_config_bloquear();
    $tablaCanjes = opg_rifa_tabla('canjes');
    $consulta = opg_rifa_q("SELECT * FROM `{$tablaCanjes}` WHERE id = '{$canjeId}' LIMIT 1 FOR UPDATE");
    $canje = $consulta ? $db->fetch_array($consulta) : null;
    if (!$canje) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'not_found', 'El canje no existe.');
    }
    if ((int)$canje['revertido'] === 1) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'already_reverted', 'Este canje ya se revirtió.');
    }
    $uid = (int)$canje['uid'];
    opg_rifa_ficha_bloquear($uid);
    $premio = opg_rifa_premio_por_id((int)$canje['premio_id']);
    $entrega = $premio ? opg_rifa_normalizar_premio($premio) : null;
    if (!$entrega) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'not_reversible', 'No se pudo leer el premio entregado.');
    }
    $experiencia = 0;
    if (!opg_rifa_retirar($uid, $entrega, $experiencia)) {
        opg_rifa_deshacer();
        return opg_rifa_respuesta(false, 'not_reversible', 'La persona ya no tiene todo lo que recibió. Hay que resolverlo a mano.');
    }
    $r = opg_rifa_q("UPDATE `{$tablaCanjes}` SET revertido = 1 WHERE id = '{$canjeId}' AND revertido = 0");
    $ok = $r !== false && (int)$db->affected_rows() === 1 && opg_rifa_dar_papeletas($uid, 1);
    if ($ok && !(int)$premio['ilimitado']) {
        $tablaPremios = opg_rifa_tabla('premios');
        $r = opg_rifa_q("UPDATE `{$tablaPremios}` SET unidades_restantes = unidades_restantes + 1 WHERE id = '" . (int)$premio['id'] . "' AND unidades_restantes < unidades_iniciales");
        $ok = $r !== false && (int)$db->affected_rows() === 1;
    }
    // Experiencia (MyISAM): último paso antes del COMMIT, con compensación si el COMMIT falla.
    $expRetirada = false;
    if ($ok && $experiencia > 0) {
        $expRetirada = opg_rifa_retirar_una($uid, 'experiencia', '', $experiencia);
        $ok = $expRetirada;
    }
    if (!$ok || !opg_rifa_confirmar()) {
        opg_rifa_deshacer();
        if ($expRetirada) {
            opg_rifa_aplicar_una($uid, 'experiencia', '', $experiencia);
        }
        return opg_rifa_respuesta(false, 'not_reversible', 'No se pudo revertir el canje.');
    }
    return opg_rifa_respuesta(true, 'reverted', 'Canje revertido: se devolvió la papeleta y el premio.', array('uid' => $uid, 'premio' => $canje['nombre']));
}

/** Últimos canjes para la consola de staff. */
function opg_rifa_total_canjes()
{
    global $db;
    $tabla = opg_rifa_tabla('canjes');
    $consulta = opg_rifa_q("SELECT COUNT(*) AS n FROM `{$tabla}`");
    $fila = $consulta ? $db->fetch_array($consulta) : null;
    return $fila ? (int)$fila['n'] : 0;
}

/** Canjes del más reciente al más antiguo. $desplazamiento sirve para paginar. */
function opg_rifa_ultimos_canjes($limite = 50, $desplazamiento = 0)
{
    global $db;
    $limite = max(1, min(200, (int)$limite));
    $desplazamiento = max(0, (int)$desplazamiento);
    $tabla = opg_rifa_tabla('canjes');
    $fichas = $db->table_prefix . 'op_fichas';
    $consulta = opg_rifa_q("SELECT c.*, f.nombre AS personaje FROM `{$tabla}` c LEFT JOIN `{$fichas}` f ON f.fid = c.uid ORDER BY c.id DESC LIMIT {$desplazamiento}, {$limite}");
    $filas = array();
    while ($consulta && ($fila = $db->fetch_array($consulta))) {
        $filas[] = $fila;
    }
    return $filas;
}
