<?php
/**
 * Rifa de Año Nuevo 2027: reglas puras.
 *
 * Nada de este archivo consulta la base de datos ni lee el reloj por su cuenta:
 * el azar y la hora se reciben por parámetro para poder probarlo.
 */

if (!defined('IN_MYBB')) {
    die('Direct access not allowed.');
}

define('OPG_RIFA_OBJETO_PAPELETA', 'PPLT2027');
define('OPG_RIFA_ZONA', 'Europe/Madrid');
define('OPG_RIFA_MAX_NOMBRE', 120);
define('OPG_RIFA_MAX_CANTIDAD', 2000000000);

/** Tiers en orden de presentación, con su peso entero (porcentaje fijo). */
function opg_rifa_tiers()
{
    return array(
        'comun' => array('nombre' => 'Común', 'peso' => 40),
        'infrecuente' => array('nombre' => 'Infrecuente', 'peso' => 35),
        'raro' => array('nombre' => 'Raro', 'peso' => 18),
        'mitico' => array('nombre' => 'Mítico', 'peso' => 6),
        'legendario' => array('nombre' => 'Legendario', 'peso' => 1),
    );
}

function opg_rifa_tier_valido($tier)
{
    return is_string($tier) && array_key_exists($tier, opg_rifa_tiers());
}

/** Tipos de recurso que se entregan directamente (sin objeto). */
function opg_rifa_tipos_recurso()
{
    return array(
        'berries' => 'Berries',
        'experiencia' => 'Experiencia',
        'puntos_oficio' => 'Puntos de Oficio',
        'nikas' => 'Nikas',
    );
}

function opg_rifa_tipo_valido($tipo)
{
    return $tipo === 'objeto' || (is_string($tipo) && array_key_exists($tipo, opg_rifa_tipos_recurso()));
}

function opg_rifa_estados()
{
    return array('sin_iniciar', 'en_curso', 'pausada', 'terminada');
}

/** Entero positivo estricto o null. Acepta int o cadena de dígitos. */
function opg_rifa_entero_positivo($valor, $maximo = OPG_RIFA_MAX_CANTIDAD)
{
    if (is_int($valor)) {
        return ($valor > 0 && $valor <= $maximo) ? $valor : null;
    }
    if (!is_string($valor) || !preg_match('/^[1-9][0-9]{0,18}$/D', $valor)) {
        return null;
    }
    $n = (int)$valor;
    return ($n > 0 && $n <= $maximo) ? $n : null;
}

function opg_rifa_entero_no_negativo($valor, $maximo = OPG_RIFA_MAX_CANTIDAD)
{
    if ($valor === 0 || $valor === '0') {
        return 0;
    }
    return opg_rifa_entero_positivo($valor, $maximo);
}

function opg_rifa_longitud($texto)
{
    return function_exists('mb_strlen') ? mb_strlen($texto, 'UTF-8') : strlen($texto);
}

/* ------------------------------------------------------------------ */
/* Tiempo                                                              */
/* ------------------------------------------------------------------ */

/** Día lógico Y-m-d: la hora de Madrid menos 6 horas (el día cambia a las 06:00). */
function opg_rifa_dia_evento($timestamp)
{
    try {
        $fecha = new DateTime('@' . (int)$timestamp);
        $fecha->setTimezone(new DateTimeZone(OPG_RIFA_ZONA));
        $fecha->modify('-6 hours');
        return $fecha->format('Y-m-d');
    } catch (Exception $e) {
        return gmdate('Y-m-d', (int)$timestamp - 21600);
    }
}

/** Timestamp del próximo 06:00 de Madrid, estrictamente posterior a $timestamp. */
function opg_rifa_siguiente_reinicio($timestamp)
{
    $zona = new DateTimeZone(OPG_RIFA_ZONA);
    $dia = opg_rifa_dia_evento($timestamp);
    $inicio = new DateTime($dia . ' 06:00:00', $zona);
    $inicio->modify('+1 day');
    $inicio->setTime(6, 0, 0);
    return $inicio->getTimestamp();
}

/* ------------------------------------------------------------------ */
/* Premios                                                             */
/* ------------------------------------------------------------------ */

/** Un premio está disponible si es ilimitado o le queda al menos 1 unidad. */
function opg_rifa_premio_disponible($premio)
{
    if (!empty($premio['ilimitado'])) {
        return true;
    }
    return isset($premio['unidades_restantes']) && (int)$premio['unidades_restantes'] > 0;
}

/** Decodifica los extras de un pack. Devuelve una lista (vacía si no hay o es inválido). */
function opg_rifa_extras($premio)
{
    $extras = isset($premio['extras']) ? $premio['extras'] : null;
    if ($extras === null && isset($premio['extras_json']) && $premio['extras_json'] !== '') {
        $extras = json_decode((string)$premio['extras_json'], true);
    }
    if (!is_array($extras)) {
        return array();
    }
    return array_values($extras);
}

/** Clave para detectar premios repetidos dentro de un tier. */
function opg_rifa_clave_premio($premio)
{
    $tipo = isset($premio['tipo']) ? (string)$premio['tipo'] : '';
    if ($tipo === 'objeto') {
        return 'objeto|' . strtolower((string)($premio['objeto_id'] ?? ''));
    }
    $extras = array();
    foreach (opg_rifa_extras($premio) as $extra) {
        $extras[] = (string)($extra['tipo'] ?? '') . ':' . strtolower((string)($extra['id'] ?? '')) . ':' . (string)($extra['cantidad'] ?? '');
    }
    sort($extras);
    return $tipo . '|' . (int)($premio['cantidad_entrega'] ?? 0) . '|' . implode(',', $extras);
}

/**
 * Errores de un premio suelto (sin reglas de conjunto: duplicados y ilimitado en Común).
 *
 * @param array  $existentes Mapa en minúsculas de IDs de objeto que existen.
 */
function opg_rifa_errores_premio($premio, $existentes, $etiqueta = 'Premio')
{
    $errores = array();
    $tier = isset($premio['tier']) ? $premio['tier'] : '';
    if (!opg_rifa_tier_valido($tier)) {
        return array($etiqueta . ': tier no válido.');
    }
    $nombre = isset($premio['nombre']) ? trim((string)$premio['nombre']) : '';
    if ($nombre === '' || opg_rifa_longitud($nombre) > OPG_RIFA_MAX_NOMBRE) {
        $errores[] = $etiqueta . ': el nombre es obligatorio y no puede superar ' . OPG_RIFA_MAX_NOMBRE . ' caracteres.';
    }
    $tipo = isset($premio['tipo']) ? $premio['tipo'] : '';
    if (!opg_rifa_tipo_valido($tipo)) {
        $errores[] = $etiqueta . ': tipo de premio no válido.';
        return $errores;
    }
    if ($tipo === 'objeto') {
        $id = isset($premio['objeto_id']) ? trim((string)$premio['objeto_id']) : '';
        if ($id === '') {
            $errores[] = $etiqueta . ': falta el ID de objeto.';
        } elseif (!isset($existentes[strtolower($id)])) {
            $errores[] = $etiqueta . ': el objeto "' . $id . '" no existe.';
        }
    }
    if (opg_rifa_entero_positivo(isset($premio['cantidad_entrega']) ? $premio['cantidad_entrega'] : null) === null) {
        $errores[] = $etiqueta . ': la cantidad por canje debe ser un entero mayor que 0.';
    }
    foreach (opg_rifa_extras($premio) as $k => $extra) {
        $e = $etiqueta . ', extra ' . ($k + 1);
        $tipoExtra = isset($extra['tipo']) ? $extra['tipo'] : '';
        if (!opg_rifa_tipo_valido($tipoExtra)) {
            $errores[] = $e . ': tipo no válido.';
            continue;
        }
        if ($tipoExtra === 'objeto') {
            $idExtra = isset($extra['id']) ? trim((string)$extra['id']) : '';
            if ($idExtra === '' || !isset($existentes[strtolower($idExtra)])) {
                $errores[] = $e . ': el objeto "' . $idExtra . '" no existe.';
            }
        }
        if (opg_rifa_entero_positivo(isset($extra['cantidad']) ? $extra['cantidad'] : null) === null) {
            $errores[] = $e . ': la cantidad debe ser un entero mayor que 0.';
        }
    }
    if (!empty($premio['ilimitado'])) {
        if ($tier !== 'comun') {
            $errores[] = $etiqueta . ': solo el tier Común admite premios ilimitados.';
        }
    } elseif (opg_rifa_entero_positivo(isset($premio['unidades_iniciales']) ? $premio['unidades_iniciales'] : null) === null) {
        $errores[] = $etiqueta . ': las unidades deben ser un entero mayor que 0 (o marcar ilimitado en Común).';
    }
    return $errores;
}

/**
 * Valida un catálogo completo. Devuelve una lista de errores en español (vacía si es válido).
 *
 * @param array $premios             Filas con tier, nombre, tipo, objeto_id, cantidad_entrega, extras, ilimitado, unidades_iniciales.
 * @param array $idsObjetosExistentes Lista de objeto_id que existen en mybb_op_objetos.
 */
function opg_rifa_validar_catalogo($premios, $idsObjetosExistentes)
{
    $errores = array();
    $existentes = array();
    foreach ((array)$idsObjetosExistentes as $id) {
        $existentes[strtolower((string)$id)] = true;
    }

    if (!is_array($premios) || count($premios) === 0) {
        return array('El catálogo está vacío: no hay ningún premio.');
    }

    $vistos = array();
    $comunConIlimitado = false;
    foreach (array_values($premios) as $i => $premio) {
        $etiqueta = 'Premio ' . ($i + 1) . (isset($premio['nombre']) && $premio['nombre'] !== '' ? ' (' . $premio['nombre'] . ')' : '');
        $erroresPremio = opg_rifa_errores_premio($premio, $existentes, $etiqueta);
        foreach ($erroresPremio as $e) {
            $errores[] = $e;
        }
        $tier = isset($premio['tier']) ? $premio['tier'] : '';
        if (!opg_rifa_tier_valido($tier) || !opg_rifa_tipo_valido(isset($premio['tipo']) ? $premio['tipo'] : '')) {
            continue;
        }
        if (!empty($premio['ilimitado']) && $tier === 'comun') {
            $comunConIlimitado = true;
        }
        $clave = $tier . '#' . opg_rifa_clave_premio($premio);
        if (isset($vistos[$clave])) {
            $errores[] = $etiqueta . ': está repetido dentro del tier ' . opg_rifa_tiers()[$tier]['nombre'] . '.';
        }
        $vistos[$clave] = true;
    }

    if (!$comunConIlimitado) {
        $errores[] = 'El tier Común necesita al menos un premio ilimitado.';
    }
    return $errores;
}

/**
 * Peso efectivo de cada tier con al menos un premio disponible.
 * Los tiers vacíos se excluyen, así que su porcentaje se reparte en proporción entre los demás.
 */
function opg_rifa_pesos_tiers($premios)
{
    $presentes = array();
    foreach ($premios as $premio) {
        if (isset($premio['tier']) && opg_rifa_tier_valido($premio['tier']) && opg_rifa_premio_disponible($premio)) {
            $presentes[$premio['tier']] = true;
        }
    }
    $pesos = array();
    foreach (opg_rifa_tiers() as $tier => $info) {
        if (isset($presentes[$tier])) {
            $pesos[$tier] = $info['peso'];
        }
    }
    return $pesos;
}

/** Peso de un premio dentro de su tier: sus unidades restantes, o 1 si es ilimitado. */
function opg_rifa_peso_premio($premio)
{
    if (!opg_rifa_premio_disponible($premio)) {
        return 0;
    }
    return !empty($premio['ilimitado']) ? 1 : (int)$premio['unidades_restantes'];
}

/**
 * Sortea un premio en dos pasos: tier con peso fijo y premio por unidades restantes.
 *
 * @param array    $premios Filas con id, tier, ilimitado y unidades_restantes.
 * @param callable $azar    function ($min, $max): entero inclusive (en producción, random_int).
 * @return array|null       La fila elegida, o null si no hay premios disponibles.
 */
function opg_rifa_sortear($premios, $azar)
{
    $pesos = opg_rifa_pesos_tiers($premios);
    if (!$pesos) {
        return null;
    }
    $r = (int)call_user_func($azar, 1, array_sum($pesos));
    $tierElegido = null;
    $acumulado = 0;
    foreach ($pesos as $tier => $peso) {
        $acumulado += $peso;
        if ($r <= $acumulado) {
            $tierElegido = $tier;
            break;
        }
    }
    if ($tierElegido === null) {
        $tierElegido = key(array_slice($pesos, -1, 1, true));
    }

    $candidatos = array();
    $total = 0;
    foreach ($premios as $premio) {
        if (isset($premio['tier']) && $premio['tier'] === $tierElegido) {
            $peso = opg_rifa_peso_premio($premio);
            if ($peso > 0) {
                $candidatos[] = array($premio, $peso);
                $total += $peso;
            }
        }
    }
    if ($total <= 0) {
        return null;
    }
    $r2 = (int)call_user_func($azar, 1, $total);
    $acumulado = 0;
    foreach ($candidatos as $c) {
        $acumulado += $c[1];
        if ($r2 <= $acumulado) {
            return $c[0];
        }
    }
    return $candidatos[count($candidatos) - 1][0];
}

/**
 * Probabilidad actual de cada premio en un canje (fracción entre 0 y 1), indexada por id.
 * Un premio no disponible tiene 0.
 */
function opg_rifa_probabilidades($premios)
{
    $pesos = opg_rifa_pesos_tiers($premios);
    $sumaTiers = array_sum($pesos);
    $totalPorTier = array();
    foreach ($premios as $premio) {
        if (isset($premio['tier'])) {
            $t = $premio['tier'];
            $totalPorTier[$t] = (isset($totalPorTier[$t]) ? $totalPorTier[$t] : 0) + opg_rifa_peso_premio($premio);
        }
    }
    $resultado = array();
    foreach ($premios as $indice => $premio) {
        $id = isset($premio['id']) ? $premio['id'] : $indice;
        $tier = isset($premio['tier']) ? $premio['tier'] : '';
        $peso = opg_rifa_peso_premio($premio);
        if ($sumaTiers <= 0 || !isset($pesos[$tier]) || $peso <= 0 || empty($totalPorTier[$tier])) {
            $resultado[$id] = 0.0;
            continue;
        }
        $resultado[$id] = ($pesos[$tier] / $sumaTiers) * ($peso / $totalPorTier[$tier]);
    }
    return $resultado;
}

/** Resumen por tier para la consola: premios, unidades y porcentaje del tier. */
function opg_rifa_resumen_catalogo($premios)
{
    $resumen = array();
    foreach (opg_rifa_tiers() as $tier => $info) {
        $resumen[$tier] = array('nombre' => $info['nombre'], 'peso' => $info['peso'], 'premios' => 0, 'unidades' => 0, 'ilimitados' => 0);
    }
    foreach ($premios as $premio) {
        $t = isset($premio['tier']) ? $premio['tier'] : '';
        if (!isset($resumen[$t])) {
            continue;
        }
        $resumen[$t]['premios']++;
        if (!empty($premio['ilimitado'])) {
            $resumen[$t]['ilimitados']++;
        } else {
            $resumen[$t]['unidades'] += (int)(isset($premio['unidades_iniciales']) ? $premio['unidades_iniciales'] : 0);
        }
    }
    return $resumen;
}

/** IDs de objeto del catálogo que no están en la lista de existentes (principal y extras). */
function opg_rifa_objetos_faltantes($premios, $idsObjetosExistentes)
{
    $existentes = array();
    foreach ((array)$idsObjetosExistentes as $id) {
        $existentes[strtolower((string)$id)] = true;
    }
    $faltan = array();
    foreach ($premios as $premio) {
        if (isset($premio['tipo']) && $premio['tipo'] === 'objeto') {
            $id = trim((string)($premio['objeto_id'] ?? ''));
            if ($id !== '' && !isset($existentes[strtolower($id)])) {
                $faltan[$id] = true;
            }
        }
        foreach (opg_rifa_extras($premio) as $extra) {
            if (isset($extra['tipo']) && $extra['tipo'] === 'objeto') {
                $id = trim((string)($extra['id'] ?? ''));
                if ($id !== '' && !isset($existentes[strtolower($id)])) {
                    $faltan[$id] = true;
                }
            }
        }
    }
    return array_keys($faltan);
}

/**
 * Normaliza una fila de premio al contrato de entrega:
 * array(tipo, id, cantidad, nombre, extras[]). Devuelve null si no es válida.
 */
function opg_rifa_normalizar_premio($fila)
{
    $tipo = isset($fila['tipo']) ? $fila['tipo'] : '';
    if (!opg_rifa_tipo_valido($tipo)) {
        return null;
    }
    $cantidad = opg_rifa_entero_positivo(isset($fila['cantidad_entrega']) ? $fila['cantidad_entrega'] : null);
    if ($cantidad === null) {
        return null;
    }
    $id = '';
    if ($tipo === 'objeto') {
        $id = trim((string)($fila['objeto_id'] ?? ''));
        if ($id === '') {
            return null;
        }
    }
    $entrega = array(
        'tipo' => $tipo,
        'id' => $id,
        'cantidad' => $cantidad,
        'nombre' => trim((string)($fila['nombre'] ?? '')),
        'extras' => array(),
    );
    foreach (opg_rifa_extras($fila) as $extra) {
        $tipoExtra = isset($extra['tipo']) ? $extra['tipo'] : '';
        $cantidadExtra = opg_rifa_entero_positivo(isset($extra['cantidad']) ? $extra['cantidad'] : null);
        if (!opg_rifa_tipo_valido($tipoExtra) || $cantidadExtra === null) {
            return null;
        }
        $idExtra = $tipoExtra === 'objeto' ? trim((string)($extra['id'] ?? '')) : '';
        if ($tipoExtra === 'objeto' && $idExtra === '') {
            return null;
        }
        $entrega['extras'][] = array(
            'tipo' => $tipoExtra,
            'id' => $idExtra,
            'cantidad' => $cantidadExtra,
            'nombre' => trim((string)($extra['nombre'] ?? '')),
        );
    }
    return $entrega;
}

/* ------------------------------------------------------------------ */
/* Cupo, devolución y estados                                          */
/* ------------------------------------------------------------------ */

/** Canjes que quedan hoy, nunca negativo. */
function opg_rifa_cupo_restante($canjesHoy, $tope)
{
    return max(0, (int)$tope - max(0, (int)$canjesHoy));
}

/**
 * Papeletas que se pueden devolver por Nikas: solo las compradas con Nikas y no devueltas aún,
 * y nunca más de las que hay en el inventario.
 */
function opg_rifa_devolvible($inventario, $compradas, $devueltas)
{
    $pendientes = max(0, (int)$compradas - (int)$devueltas);
    return max(0, min((int)$inventario, $pendientes));
}

/** Acciones permitidas por estado. */
function opg_rifa_estado_permite($estado, $accion)
{
    $matriz = array(
        'sin_iniciar' => array('devolver' => true, 'consultar' => true),
        'en_curso' => array('canjear' => true, 'comprar' => true, 'devolver' => true, 'consultar' => true),
        'pausada' => array('devolver' => true, 'consultar' => true),
        'terminada' => array('devolver' => true, 'consultar' => true),
    );
    return isset($matriz[$estado][$accion]);
}
