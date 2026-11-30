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
    $maximo = '4294967295';

    if (is_int($valor)) {
        return $valor > 0 && $valor <= 4294967295 ? $valor : null;
    }

    if (!is_string($valor) || !preg_match('/^[1-9][0-9]*$/D', $valor)) {
        return null;
    }

    if (strlen($valor) > strlen($maximo)
        || (strlen($valor) === strlen($maximo) && strcmp($valor, $maximo) > 0)) {
        return null;
    }

    return (int)$valor;
}

function opg_adviento2026_longitud_texto($valor)
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($valor, 'UTF-8');
    }

    $resultado = preg_match_all('/./us', $valor, $coincidencias);
    return $resultado === false ? null : $resultado;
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
    $longitudId = opg_adviento2026_longitud_texto($recompensaId);
    $longitudNombre = opg_adviento2026_longitud_texto($nombre);

    if (!opg_adviento2026_tipo_valido($tipo)
        || $cantidad === null
        || $nombre === ''
        || $longitudId === null
        || $longitudNombre === null
        || $longitudId > 32
        || $longitudNombre > 120) {
        return null;
    }
    if ($tipo === 'objeto' && $recompensaId === '') {
        return null;
    }

    return array(
        'tipo' => $tipo,
        'id' => $recompensaId,
        'cantidad' => $cantidad,
        'nombre' => $nombre,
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

function opg_adviento2026_catalogo()
{
    return array(
        1 => array('dia' => 1, 'tipo' => 'objeto', 'id' => 'CFD002', 'cantidad' => 1, 'nombre' => 'Cofre Dial T2'),
        2 => array('dia' => 2, 'tipo' => 'berries', 'id' => '', 'cantidad' => 1000000, 'nombre' => '1 M de Berries'),
        3 => array('dia' => 3, 'tipo' => 'puntos_oficio', 'id' => '', 'cantidad' => 500, 'nombre' => '500 Puntos de oficio'),
        4 => array('dia' => 4, 'tipo' => 'objeto', 'id' => 'CFR003', 'cantidad' => 1, 'nombre' => 'Cofre Gigante'),
        5 => array('dia' => 5, 'tipo' => 'objeto', 'id' => 'INV001', 'cantidad' => 1, 'nombre' => 'Cofre Artefacto T1'),
        6 => array('dia' => 6, 'tipo' => 'objeto', 'id' => 'CFR001', 'cantidad' => 1, 'nombre' => 'Cofre Basico'),
        7 => array('dia' => 7, 'tipo' => 'nikas', 'id' => '', 'cantidad' => 10, 'nombre' => '10 Nikas'),
        8 => array('dia' => 8, 'tipo' => 'objeto', 'id' => 'INV002', 'cantidad' => 1, 'nombre' => 'Cofre Artefacto T2'),
        9 => array('dia' => 9, 'tipo' => 'experiencia', 'id' => '', 'cantidad' => 50, 'nombre' => '50 Exp'),
        10 => array('dia' => 10, 'tipo' => 'objeto', 'id' => 'NTC001', 'cantidad' => 1, 'nombre' => 'Nota de Crafteo T1'),
        11 => array('dia' => 11, 'tipo' => 'objeto', 'id' => 'RTO101', 'cantidad' => 1, 'nombre' => 'Manual de Crafteo'),
        12 => array('dia' => 12, 'tipo' => 'objeto', 'id' => 'TTUN101', 'cantidad' => 1, 'nombre' => 'Ticket de Tecnica Unica'),
        13 => array('dia' => 13, 'tipo' => 'puntos_oficio', 'id' => '', 'cantidad' => 1000, 'nombre' => '1.000 Puntos de oficio'),
        14 => array('dia' => 14, 'tipo' => 'objeto', 'id' => 'CFR004', 'cantidad' => 1, 'nombre' => 'Cofre Cobrizo'),
        15 => array('dia' => 15, 'tipo' => 'objeto', 'id' => 'CFR002', 'cantidad' => 1, 'nombre' => 'Cofre Decente'),
        16 => array('dia' => 16, 'tipo' => 'berries', 'id' => '', 'cantidad' => 2000000, 'nombre' => '2 M de Berries'),
        17 => array('dia' => 17, 'tipo' => 'objeto', 'id' => 'NTC002', 'cantidad' => 1, 'nombre' => 'Nota de Crafteo T2'),
        18 => array('dia' => 18, 'tipo' => 'objeto', 'id' => 'TMJT101', 'cantidad' => 1, 'nombre' => 'Ticket Mejora de Tecnica'),
        19 => array('dia' => 19, 'tipo' => 'objeto', 'id' => 'INV002', 'cantidad' => 1, 'nombre' => 'Cofre Artefacto T2'),
        20 => array('dia' => 20, 'tipo' => 'objeto', 'id' => 'CFR004', 'cantidad' => 1, 'nombre' => 'Cofre Cobrizo'),
        21 => array('dia' => 21, 'tipo' => 'experiencia', 'id' => '', 'cantidad' => 100, 'nombre' => '100 Exp'),
        22 => array('dia' => 22, 'tipo' => 'puntos_oficio', 'id' => '', 'cantidad' => 1000, 'nombre' => '1.000 Puntos de oficio'),
        23 => array('dia' => 23, 'tipo' => 'objeto', 'id' => 'NTC002', 'cantidad' => 1, 'nombre' => 'Nota de Crafteo T2'),
        24 => array('dia' => 24, 'tipo' => 'experiencia', 'id' => '', 'cantidad' => 50, 'nombre' => '50 Exp'),
        25 => array('dia' => 25, 'tipo' => 'objeto', 'id' => 'CFR005', 'cantidad' => 1, 'nombre' => 'Cofre Argenteo'),
        26 => array('dia' => 26, 'tipo' => 'nikas', 'id' => '', 'cantidad' => 20, 'nombre' => '20 Nikas'),
        27 => array('dia' => 27, 'tipo' => 'objeto', 'id' => 'CFD003', 'cantidad' => 1, 'nombre' => 'Cofre Dial T3'),
        28 => array('dia' => 28, 'tipo' => 'objeto', 'id' => 'RTO101', 'cantidad' => 1, 'nombre' => 'Manual de Crafteo'),
        29 => array('dia' => 29, 'tipo' => 'nikas', 'id' => '', 'cantidad' => 30, 'nombre' => '30 Nikas'),
        30 => array('dia' => 30, 'tipo' => 'objeto', 'id' => 'CFR006', 'cantidad' => 1, 'nombre' => 'Cofre Aureo'),
        31 => array('dia' => 31, 'tipo' => 'objeto', 'id' => 'THR001', 'cantidad' => 1, 'nombre' => 'Tirada de Haki del Rey'),
    );
}

function opg_adviento2026_recompensa($dia)
{
    if (!opg_adviento2026_dia_valido($dia)) {
        return null;
    }
    $catalogo = opg_adviento2026_catalogo();
    return $catalogo[(int)$dia];
}

function opg_adviento2026_contexto_fecha($ahora = null)
{
    $zona = new DateTimeZone('Europe/Madrid');
    if ($ahora === null) {
        $ahora = new DateTimeImmutable('now', $zona);
    } elseif ($ahora instanceof DateTimeInterface) {
        $ahora = DateTimeImmutable::createFromInterface($ahora)->setTimezone($zona);
    } else {
        return null;
    }

    $inicio = new DateTimeImmutable('2026-12-01 00:00:00', $zona);
    $fin = new DateTimeImmutable('2027-01-01 00:00:00', $zona);
    if ($ahora < $inicio) {
        return array('estado_evento' => 'pendiente', 'dia_actual' => 0, 'ahora' => $ahora->getTimestamp(),
            'inicio' => $inicio->getTimestamp(), 'fin' => $fin->getTimestamp(), 'siguiente_cambio' => $inicio->getTimestamp());
    }
    if ($ahora >= $fin) {
        return array('estado_evento' => 'terminado', 'dia_actual' => 0, 'ahora' => $ahora->getTimestamp(),
            'inicio' => $inicio->getTimestamp(), 'fin' => $fin->getTimestamp(), 'siguiente_cambio' => 0);
    }

    $siguiente = $ahora->setTime(0, 0, 0)->modify('+1 day');
    return array('estado_evento' => 'activo', 'dia_actual' => (int)$ahora->format('j'),
        'ahora' => $ahora->getTimestamp(), 'inicio' => $inicio->getTimestamp(), 'fin' => $fin->getTimestamp(),
        'siguiente_cambio' => min($siguiente->getTimestamp(), $fin->getTimestamp()));
}

function opg_adviento2026_estado_puerta($dia, $contexto, $completadas)
{
    if (!opg_adviento2026_dia_valido($dia) || !is_array($contexto) || !is_array($completadas)) {
        return null;
    }
    $dia = (int)$dia;
    if (isset($completadas[$dia])) {
        return 'abierta';
    }
    if ($contexto['estado_evento'] === 'activo' && (int)$contexto['dia_actual'] === $dia) {
        return 'disponible';
    }
    if ($contexto['estado_evento'] === 'terminado'
        || ($contexto['estado_evento'] === 'activo' && $dia < (int)$contexto['dia_actual'])) {
        return 'perdida';
    }
    return 'futura';
}

/**
 * Valida el dia solicitado contra el reloj de Madrid calculado por el servidor.
 */
function opg_adviento2026_validar_reclamo($dia, $contexto)
{
    if (!opg_adviento2026_dia_valido($dia) || !is_array($contexto)) {
        return array('success' => false, 'code' => 'invalid_day',
            'message' => 'La casilla solicitada no es valida.');
    }
    if (!isset($contexto['estado_evento'], $contexto['dia_actual'])
        || $contexto['estado_evento'] !== 'activo') {
        return array('success' => false, 'code' => 'event_inactive',
            'message' => 'El calendario no admite aperturas en este momento.');
    }
    if ((int)$dia !== (int)$contexto['dia_actual']) {
        return array('success' => false, 'code' => 'wrong_day',
            'message' => 'Solo puedes abrir la casilla de hoy.');
    }

    return array('success' => true, 'code' => 'claim_allowed', 'message' => '');
}

function opg_adviento2026_validar_objetos_catalogo($idsDisponibles)
{
    $disponibles = array_fill_keys(array_map('strval', $idsDisponibles), true);
    $faltantes = array();
    foreach (opg_adviento2026_catalogo() as $recompensa) {
        if ($recompensa['tipo'] === 'objeto' && !isset($disponibles[$recompensa['id']])) {
            $faltantes[$recompensa['id']] = true;
        }
    }
    return array_keys($faltantes);
}

function opg_adviento2026_texto_auditoria($dia, $recompensa)
{
    $id = $recompensa['id'] !== '' ? ' (' . $recompensa['id'] . ')' : '';
    return 'Dia ' . (int)$dia . ': ' . $recompensa['nombre'] . $id . ', tipo '
        . $recompensa['tipo'] . ', cantidad +' . (int)$recompensa['cantidad'] . '.';
}

function opg_adviento2026_aplicar_recompensa($uid, $recompensa)
{
    global $db;
    $uid = opg_adviento2026_entero_positivo($uid);
    $recompensa = opg_adviento2026_normalizar_recompensa($recompensa);
    if ($uid === null || $recompensa === null) {
        return false;
    }

    $cantidad = (int)$recompensa['cantidad'];
    if ($recompensa['tipo'] === 'objeto') {
        $id = $db->escape_string($recompensa['id']);
        $tablaObjetos = $db->table_prefix . 'op_objetos';
        $existe = $db->write_query("SELECT objeto_id FROM `{$tablaObjetos}` WHERE objeto_id='{$id}' LIMIT 1", 1);
        if (!$existe || !$db->fetch_array($existe)) {
            return false;
        }
        $tablaInventario = $db->table_prefix . 'op_inventario';
        $resultado = $db->write_query("INSERT INTO `{$tablaInventario}` (`objeto_id`,`uid`,`cantidad`)
            VALUES ('{$id}','{$uid}','{$cantidad}')
            ON DUPLICATE KEY UPDATE cantidad = cantidad + VALUES(cantidad)", 1);
        return $resultado !== false && (int)$db->affected_rows() > 0;
    }

    $mapa = array(
        'berries' => array('op_fichas', 'berries', 'fid'),
        'nikas' => array('op_fichas', 'nika', 'fid'),
        'puntos_oficio' => array('op_fichas', 'puntos_oficio', 'fid'),
        'experiencia' => array('users', 'newpoints', 'uid'),
    );
    if (!isset($mapa[$recompensa['tipo']])) {
        return false;
    }
    list($tabla, $campo, $clave) = $mapa[$recompensa['tipo']];
    $tabla = $db->table_prefix . $tabla;
    $resultado = $db->write_query("UPDATE `{$tabla}` SET {$campo} = {$campo} + {$cantidad} WHERE {$clave}='{$uid}'", 1);
    return $resultado !== false && (int)$db->affected_rows() === 1;
}

function opg_adviento2026_entregar($uid, $dia, $username = '', $fecha = null)
{
    global $db;
    $recompensa = opg_adviento2026_recompensa($dia);
    if ($recompensa === null) {
        return array('success' => false, 'code' => 'invalid_day', 'message' => 'El dia solicitado no es valido.');
    }

    $fecha = $fecha === null ? time() : $fecha;
    $reserva = opg_adviento2026_reservar_entrega($uid, $dia, $recompensa, $fecha);
    if (empty($reserva['ok'])) {
        return array('success' => false, 'code' => 'reservation_failed', 'message' => 'No se pudo reservar la entrega.');
    }
    if (!empty($reserva['duplicate'])) {
        $completada = $reserva['entrega']['estado'] === 'completada';
        return array('success' => false, 'code' => $completada ? 'already_claimed' : 'claim_pending',
            'message' => $completada ? 'Esta casilla ya fue abierta.' : 'Esta entrega ya esta siendo revisada.',
            'data' => $completada ? array(
                'dia' => (int)$reserva['entrega']['dia'],
                'nombre' => $reserva['entrega']['nombre'],
                'cantidad' => (int)$reserva['entrega']['cantidad'],
                'tipo' => $reserva['entrega']['tipo'],
                'id' => $reserva['entrega']['recompensa_id'],
            ) : null);
    }

    $db->write_query('START TRANSACTION');
    if (!opg_adviento2026_aplicar_recompensa($uid, $recompensa)
        || !opg_adviento2026_marcar_completada($reserva['id'], $fecha)) {
        $db->write_query('ROLLBACK');
        opg_adviento2026_marcar_error($reserva['id'], 'No se pudo aplicar la recompensa.', $fecha);
        return array('success' => false, 'code' => 'delivery_failed', 'message' => 'No se pudo entregar la recompensa.');
    }
    $db->write_query('COMMIT');

    $auditoria = opg_adviento2026_texto_auditoria($dia, $recompensa);
    if (function_exists('log_audit')) {
        log_audit((int)$uid, (string)$username, '[Adviento 2026]', $auditoria);
    }
    return array('success' => true, 'code' => 'claimed', 'message' => 'Has recibido: ' . $recompensa['nombre'],
        'data' => array('dia' => (int)$dia, 'nombre' => $recompensa['nombre'], 'cantidad' => (int)$recompensa['cantidad'],
            'tipo' => $recompensa['tipo'], 'id' => $recompensa['id']), 'audit' => $auditoria);
}
