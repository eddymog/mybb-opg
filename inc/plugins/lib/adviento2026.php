<?php
/**
 * Adviento 2026: persistencia idempotente de las entregas.
 */

if (!defined('IN_MYBB')) {
    die('Direct access not allowed.');
}

function opg_adviento2026_tabla_entregas()
{
    global $db;
    return $db->table_prefix . 'op_adviento2026_entregas';
}

function opg_adviento2026_dia_valido($dia)
{
    if (is_int($dia)) {
        return $dia >= 1 && $dia <= 31;
    }

    if (!is_string($dia) || !preg_match('/^(?:[1-9]|[12][0-9]|3[01])$/D', $dia)) {
        return false;
    }

    return true;
}

function opg_adviento2026_entero_positivo($valor)
{
    if (is_int($valor)) {
        return $valor > 0 ? $valor : null;
    }

    if (!is_string($valor) || !preg_match('/^[1-9][0-9]*$/D', $valor)) {
        return null;
    }

    $maximo = (string)PHP_INT_MAX;
    if (strlen($valor) > strlen($maximo)
        || (strlen($valor) === strlen($maximo) && strcmp($valor, $maximo) > 0)) {
        return null;
    }

    return (int)$valor;
}

function opg_adviento2026_estado_valido($estado)
{
    return in_array((string)$estado, array('reservada', 'completada', 'error'), true);
}

function opg_adviento2026_tipo_valido($tipo)
{
    return in_array(
        (string)$tipo,
        array('objeto', 'berries', 'experiencia', 'puntos_oficio', 'nikas'),
        true
    );
}

/**
 * Normaliza una recompensa definida por el catalogo del servidor.
 * Devuelve null si la instantanea no se puede persistir de forma segura.
 */
function opg_adviento2026_normalizar_recompensa($recompensa)
{
    if (!is_array($recompensa)) {
        return null;
    }

    $tipo = isset($recompensa['tipo']) ? trim((string)$recompensa['tipo']) : '';
    $recompensaId = isset($recompensa['id']) ? trim((string)$recompensa['id']) : '';
    $cantidad = isset($recompensa['cantidad'])
        ? opg_adviento2026_entero_positivo($recompensa['cantidad'])
        : null;
    $nombre = isset($recompensa['nombre']) ? trim((string)$recompensa['nombre']) : '';

    if (!opg_adviento2026_tipo_valido($tipo) || $cantidad === null || $nombre === '') {
        return null;
    }
    if ($tipo === 'objeto' && $recompensaId === '') {
        return null;
    }

    return array(
        'tipo' => $tipo,
        'id' => substr($recompensaId, 0, 32),
        'cantidad' => $cantidad,
        'nombre' => substr($nombre, 0, 120),
    );
}

function opg_adviento2026_entrega_por_uid_dia($uid, $dia)
{
    global $db;
    $uid = opg_adviento2026_entero_positivo($uid);
    if ($uid === null || !opg_adviento2026_dia_valido($dia)) {
        return null;
    }
    $dia = (int)$dia;

    $tabla = opg_adviento2026_tabla_entregas();
    $query = $db->write_query(
        "SELECT * FROM `{$tabla}` WHERE uid='{$uid}' AND dia='{$dia}' LIMIT 1"
    );
    $fila = $db->fetch_array($query);
    return $fila ?: null;
}

/**
 * Reserva una entrega. La clave unica (uid, dia) decide la idempotencia.
 */
function opg_adviento2026_reservar_entrega($uid, $dia, $recompensa, $fechaInicio = null)
{
    global $db;
    $uid = opg_adviento2026_entero_positivo($uid);
    $fechaInicio = opg_adviento2026_entero_positivo($fechaInicio === null ? time() : $fechaInicio);
    $recompensa = opg_adviento2026_normalizar_recompensa($recompensa);

    if ($uid === null || !opg_adviento2026_dia_valido($dia) || $fechaInicio === null || $recompensa === null) {
        return array('ok' => false, 'code' => 'invalid_claim');
    }
    $dia = (int)$dia;

    $tabla = opg_adviento2026_tabla_entregas();
    $tipo = $db->escape_string($recompensa['tipo']);
    $recompensaId = $db->escape_string($recompensa['id']);
    $nombre = $db->escape_string($recompensa['nombre']);
    $cantidad = (int)$recompensa['cantidad'];

    $db->write_query("INSERT IGNORE INTO `{$tabla}`
        (`uid`,`dia`,`tipo`,`recompensa_id`,`cantidad`,`nombre`,`estado`,`fecha_inicio`,`fecha_fin`,`error`)
        VALUES ('{$uid}','{$dia}','{$tipo}','{$recompensaId}','{$cantidad}','{$nombre}',
            'reservada','{$fechaInicio}','0','')");

    if ((int)$db->affected_rows() === 1) {
        $id = (int)$db->insert_id();
        return array(
            'ok' => true,
            'created' => true,
            'duplicate' => false,
            'id' => $id,
            'entrega' => opg_adviento2026_entrega_por_uid_dia($uid, $dia),
        );
    }

    $existente = opg_adviento2026_entrega_por_uid_dia($uid, $dia);
    if (!$existente) {
        return array('ok' => false, 'code' => 'reservation_failed');
    }

    return array(
        'ok' => true,
        'created' => false,
        'duplicate' => true,
        'id' => (int)$existente['id'],
        'entrega' => $existente,
    );
}

function opg_adviento2026_actualizar_estado($id, $estado, $fechaFin, $error = '')
{
    global $db;
    $id = opg_adviento2026_entero_positivo($id);
    $fechaFin = opg_adviento2026_entero_positivo($fechaFin);
    $estado = (string)$estado;

    if ($id === null || $fechaFin === null || !in_array($estado, array('completada', 'error'), true)) {
        return false;
    }

    $tabla = opg_adviento2026_tabla_entregas();
    $estadoSql = $db->escape_string($estado);
    $errorSql = $db->escape_string(substr((string)$error, 0, 255));
    $db->write_query("UPDATE `{$tabla}` SET estado='{$estadoSql}', fecha_fin='{$fechaFin}', error='{$errorSql}'
        WHERE id='{$id}' AND estado='reservada'");

    return (int)$db->affected_rows() === 1;
}

function opg_adviento2026_marcar_completada($id, $fechaFin = null)
{
    $fechaFin = $fechaFin === null ? time() : $fechaFin;
    return opg_adviento2026_actualizar_estado($id, 'completada', $fechaFin, '');
}

function opg_adviento2026_marcar_error($id, $error, $fechaFin = null)
{
    $fechaFin = $fechaFin === null ? time() : $fechaFin;
    return opg_adviento2026_actualizar_estado($id, 'error', $fechaFin, $error);
}

/**
 * Entregas completadas de un personaje, indexadas por dia y obtenidas con una consulta.
 */
function opg_adviento2026_entregas_completadas($uid)
{
    global $db;
    $uid = opg_adviento2026_entero_positivo($uid);
    if ($uid === null) {
        return array();
    }

    $tabla = opg_adviento2026_tabla_entregas();
    $query = $db->write_query(
        "SELECT * FROM `{$tabla}` WHERE uid='{$uid}' AND estado='completada' ORDER BY dia ASC"
    );
    $entregas = array();
    while ($fila = $db->fetch_array($query)) {
        $entregas[(int)$fila['dia']] = $fila;
    }
    return $entregas;
}
