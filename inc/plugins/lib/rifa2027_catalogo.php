<?php
/**
 * Rifa de Año Nuevo 2027: acceso a datos del catálogo de premios (consola de staff).
 *
 * Las reglas viven en rifa2027.php (puras). Aquí solo se lee y escribe en la base.
 */

if (!defined('IN_MYBB')) {
    die('Direct access not allowed.');
}

require_once dirname(__FILE__) . '/rifa2027.php';

function opg_rifa_tabla($nombre)
{
    global $db;
    return $db->table_prefix . 'op_rifa2027_' . $nombre;
}

function opg_rifa_tabla_existe($nombre)
{
    global $db;
    $tabla = $db->escape_string(opg_rifa_tabla($nombre));
    $consulta = $db->write_query("SHOW TABLES LIKE '{$tabla}'", 1);
    return $consulta && $db->fetch_array($consulta) ? true : false;
}

function opg_rifa_tablas_listas()
{
    return opg_rifa_tabla_existe('config') && opg_rifa_tabla_existe('premios');
}

function opg_rifa_config()
{
    global $db;
    $tabla = opg_rifa_tabla('config');
    $consulta = $db->write_query("SELECT * FROM `{$tabla}` WHERE id = 1 LIMIT 1", 1);
    $fila = $consulta ? $db->fetch_array($consulta) : null;
    return $fila ?: null;
}

function opg_rifa_catalogo_bloqueado($config = null)
{
    $config = $config === null ? opg_rifa_config() : $config;
    return !$config || (int)$config['catalogo_bloqueado'] === 1 || $config['estado'] !== 'sin_iniciar';
}

/**
 * Modo del catálogo: 'libre' (sin iniciar: todo editable), 'pausa' (rifa pausada: se pueden añadir premios y tocar
 * los que nadie ha obtenido todavía) o 'cerrado' (en curso o terminada: solo lectura).
 */
function opg_rifa_catalogo_modo($config = null)
{
    $config = $config === null ? opg_rifa_config() : $config;
    if (!opg_rifa_catalogo_bloqueado($config)) {
        return 'libre';
    }
    return ($config && $config['estado'] === 'pausada') ? 'pausa' : 'cerrado';
}

/** ¿Ya se ha entregado (aunque se revirtiera) este premio alguna vez? Entonces queda fijo. */
function opg_rifa_premio_tiene_canjes($id)
{
    global $db;
    $tabla = opg_rifa_tabla('canjes');
    $consulta = $db->write_query("SELECT COUNT(*) AS n FROM `{$tabla}` WHERE premio_id = '" . (int)$id . "'", 1);
    $fila = $consulta ? $db->fetch_array($consulta) : null;
    return $fila && (int)$fila['n'] > 0;
}

/**
 * ¿Se puede cambiar el catálogo? $id = 0 es una alta. Devuelve '' si se puede, o el motivo.
 */
function opg_rifa_catalogo_motivo_bloqueo($id, $config = null)
{
    $modo = opg_rifa_catalogo_modo($config);
    if ($modo === 'libre') {
        return '';
    }
    if ($modo === 'cerrado') {
        return 'El catálogo está bloqueado: la rifa ya se inició. Solo se pueden hacer cambios con la rifa pausada.';
    }
    if ((int)$id > 0 && opg_rifa_premio_tiene_canjes($id)) {
        return 'Este premio ya se ha entregado: queda fijo y no se puede cambiar ni borrar.';
    }
    return '';
}

/** Premios ordenados por tier (orden de presentación), orden y id, con los extras ya decodificados. */
function opg_rifa_premios_listar()
{
    global $db;
    $tabla = opg_rifa_tabla('premios');
    $consulta = $db->write_query("SELECT * FROM `{$tabla}`", 1);
    $premios = array();
    while ($consulta && ($fila = $db->fetch_array($consulta))) {
        $fila['id'] = (int)$fila['id'];
        $fila['orden'] = (int)$fila['orden'];
        $fila['ilimitado'] = (int)$fila['ilimitado'];
        $fila['unidades_iniciales'] = (int)$fila['unidades_iniciales'];
        $fila['unidades_restantes'] = (int)$fila['unidades_restantes'];
        $fila['cantidad_entrega'] = (int)$fila['cantidad_entrega'];
        $fila['extras'] = opg_rifa_extras($fila);
        $premios[] = $fila;
    }
    $orden = array_flip(array_keys(opg_rifa_tiers()));
    usort($premios, function ($a, $b) use ($orden) {
        $ta = isset($orden[$a['tier']]) ? $orden[$a['tier']] : 99;
        $tb = isset($orden[$b['tier']]) ? $orden[$b['tier']] : 99;
        if ($ta !== $tb) {
            return $ta - $tb;
        }
        if ($a['orden'] !== $b['orden']) {
            return $a['orden'] - $b['orden'];
        }
        return $a['id'] - $b['id'];
    });
    return $premios;
}

/** IDs de objeto (principal y extras) citados por una lista de premios. */
function opg_rifa_ids_objetos_citados($premios)
{
    $ids = array();
    foreach ($premios as $premio) {
        if (isset($premio['tipo']) && $premio['tipo'] === 'objeto' && trim((string)($premio['objeto_id'] ?? '')) !== '') {
            $ids[strtolower(trim($premio['objeto_id']))] = trim($premio['objeto_id']);
        }
        foreach (opg_rifa_extras($premio) as $extra) {
            if (isset($extra['tipo']) && $extra['tipo'] === 'objeto' && trim((string)($extra['id'] ?? '')) !== '') {
                $ids[strtolower(trim($extra['id']))] = trim($extra['id']);
            }
        }
    }
    return array_values($ids);
}

/** Datos de los objetos que existen entre los IDs dados: mapa en minúsculas a (objeto_id, nombre, tier). */
function opg_rifa_objetos_info($ids)
{
    global $db;
    $ids = array_values(array_unique(array_filter(array_map('strval', (array)$ids), function ($id) {
        return $id !== '' && strlen($id) <= 255;
    })));
    if (!$ids) {
        return array();
    }
    $lista = array();
    foreach ($ids as $id) {
        $lista[] = "'" . $db->escape_string($id) . "'";
    }
    $tabla = $db->table_prefix . 'op_objetos';
    $consulta = $db->write_query("SELECT objeto_id, nombre, tier FROM `{$tabla}` WHERE objeto_id IN (" . implode(',', $lista) . ')', 1);
    $info = array();
    while ($consulta && ($fila = $db->fetch_array($consulta))) {
        $info[strtolower($fila['objeto_id'])] = $fila;
    }
    return $info;
}

/** Estado completo del catálogo para la consola: premios, errores, probabilidades y resumen. */
function opg_rifa_estado_catalogo()
{
    $premios = opg_rifa_premios_listar();
    $info = opg_rifa_objetos_info(opg_rifa_ids_objetos_citados($premios));
    $existentes = array();
    foreach ($info as $fila) {
        $existentes[] = $fila['objeto_id'];
    }
    return array(
        'premios' => $premios,
        'objetos' => $info,
        'errores' => $premios ? opg_rifa_validar_catalogo($premios, $existentes) : array('El catálogo está vacío: no hay ningún premio.'),
        'probabilidades' => opg_rifa_probabilidades($premios),
        'resumen' => opg_rifa_resumen_catalogo($premios),
        'faltantes' => opg_rifa_objetos_faltantes($premios, $existentes),
    );
}

/* ------------------------------------------------------------------ */
/* Lectura de formularios (puras)                                      */
/* ------------------------------------------------------------------ */

/**
 * Convierte el texto de extras de un pack en una lista. Una línea por extra:
 *   nikas 70 | berries 70000000 | puntos_oficio 2027 | experiencia 227 | objeto CFR001 2
 *
 * @return array array(extras, errores)
 */
function opg_rifa_parsear_extras($texto)
{
    $extras = array();
    $errores = array();
    $etiquetas = opg_rifa_tipos_recurso();
    foreach (preg_split('/\r\n|\r|\n/', (string)$texto) as $n => $linea) {
        $linea = trim($linea);
        if ($linea === '') {
            continue;
        }
        $partes = preg_split('/\s+/', $linea);
        $tipo = strtolower($partes[0]);
        if ($tipo === 'objeto') {
            if (count($partes) !== 3) {
                $errores[] = 'Extra línea ' . ($n + 1) . ': use "objeto ID cantidad".';
                continue;
            }
            $cantidad = opg_rifa_entero_positivo($partes[2]);
            if ($cantidad === null || !preg_match('/^[A-Za-z0-9_\-+]{1,64}$/D', $partes[1])) {
                $errores[] = 'Extra línea ' . ($n + 1) . ': ID o cantidad no válidos.';
                continue;
            }
            $extras[] = array('tipo' => 'objeto', 'id' => $partes[1], 'cantidad' => $cantidad, 'nombre' => $cantidad . ' x ' . $partes[1]);
            continue;
        }
        if (!isset($etiquetas[$tipo]) || count($partes) !== 2) {
            $errores[] = 'Extra línea ' . ($n + 1) . ': use "nikas|berries|experiencia|puntos_oficio cantidad" u "objeto ID cantidad".';
            continue;
        }
        $cantidad = opg_rifa_entero_positivo($partes[1]);
        if ($cantidad === null) {
            $errores[] = 'Extra línea ' . ($n + 1) . ': la cantidad debe ser un entero mayor que 0.';
            continue;
        }
        $extras[] = array('tipo' => $tipo, 'id' => '', 'cantidad' => $cantidad, 'nombre' => number_format($cantidad, 0, ',', '.') . ' ' . $etiquetas[$tipo]);
    }
    return array($extras, $errores);
}

function opg_rifa_extras_a_texto($extras)
{
    $lineas = array();
    foreach ((array)$extras as $extra) {
        if (!isset($extra['tipo'])) {
            continue;
        }
        $lineas[] = $extra['tipo'] === 'objeto'
            ? 'objeto ' . $extra['id'] . ' ' . (int)$extra['cantidad']
            : $extra['tipo'] . ' ' . (int)$extra['cantidad'];
    }
    return implode("\n", $lineas);
}

/**
 * Construye una fila de premio a partir del formulario. No consulta la base: el nombre de un objeto
 * sin nombre escrito lo completa el guardado.
 *
 * @param array $entrada Valores del formulario (cadenas).
 * @return array array(premio|null, errores)
 */
function opg_rifa_premio_desde_formulario($entrada)
{
    $errores = array();
    $tier = isset($entrada['tier']) ? trim((string)$entrada['tier']) : '';
    $tipo = isset($entrada['tipo']) ? trim((string)$entrada['tipo']) : '';
    if (!opg_rifa_tier_valido($tier)) {
        $errores[] = 'Elige un tier válido.';
    }
    if (!opg_rifa_tipo_valido($tipo)) {
        $errores[] = 'Elige un tipo de premio válido.';
    }
    $objeto = '';
    if ($tipo === 'objeto') {
        $objeto = trim(isset($entrada['objeto_id']) ? (string)$entrada['objeto_id'] : '');
        if (!preg_match('/^[A-Za-z0-9_\-+ ]{1,255}$/D', $objeto)) {
            $errores[] = 'El ID de objeto no es válido.';
        }
    }
    $cantidad = opg_rifa_entero_positivo(isset($entrada['cantidad_entrega']) ? trim((string)$entrada['cantidad_entrega']) : '');
    if ($cantidad === null) {
        $errores[] = 'La cantidad por canje debe ser un entero mayor que 0.';
    }
    $ilimitado = !empty($entrada['ilimitado']) ? 1 : 0;
    $unidades = 0;
    if (!$ilimitado) {
        $unidades = opg_rifa_entero_positivo(isset($entrada['unidades']) ? trim((string)$entrada['unidades']) : '');
        if ($unidades === null) {
            $errores[] = 'Las unidades deben ser un entero mayor que 0, o marca Ilimitado (solo en Común).';
            $unidades = 0;
        }
    }
    list($extras, $erroresExtras) = opg_rifa_parsear_extras(isset($entrada['extras']) ? $entrada['extras'] : '');
    $errores = array_merge($errores, $erroresExtras);
    if ($tipo === 'objeto' && $extras && false) {
        $errores[] = '';
    }

    $nombre = trim(isset($entrada['nombre']) ? (string)$entrada['nombre'] : '');
    if ($nombre === '' && opg_rifa_tipo_valido($tipo) && $tipo !== 'objeto' && $cantidad !== null) {
        $etiquetas = opg_rifa_tipos_recurso();
        $partes = array(number_format($cantidad, 0, ',', '.') . ' ' . $etiquetas[$tipo]);
        foreach ($extras as $extra) {
            $partes[] = $extra['nombre'];
        }
        $nombre = ($extras ? 'Pack: ' : '') . implode(', ', $partes);
    }
    if ($errores) {
        return array(null, $errores);
    }
    return array(array(
        'tier' => $tier,
        'nombre' => $nombre,
        'tipo' => $tipo,
        'objeto_id' => $objeto,
        'cantidad_entrega' => $cantidad,
        'extras' => $extras,
        'ilimitado' => $ilimitado,
        'unidades_iniciales' => $unidades,
        'unidades_restantes' => $unidades,
    ), array());
}

/* ------------------------------------------------------------------ */
/* Escritura                                                           */
/* ------------------------------------------------------------------ */

function opg_rifa_premio_por_id($id)
{
    global $db;
    $id = (int)$id;
    if ($id <= 0) {
        return null;
    }
    $tabla = opg_rifa_tabla('premios');
    $consulta = $db->write_query("SELECT * FROM `{$tabla}` WHERE id = '{$id}' LIMIT 1", 1);
    $fila = $consulta ? $db->fetch_array($consulta) : null;
    return $fila ?: null;
}

/**
 * Crea o edita un premio. $id = 0 crea.
 *
 * @return array array('ok' => bool, 'id' => int, 'errores' => array)
 */
function opg_rifa_guardar_premio($entrada, $id = 0)
{
    global $db;
    $id = (int)$id;
    $motivo = opg_rifa_catalogo_motivo_bloqueo($id);
    if ($motivo !== '') {
        return array('ok' => false, 'id' => $id, 'errores' => array($motivo));
    }
    list($premio, $errores) = opg_rifa_premio_desde_formulario($entrada);
    if ($premio === null) {
        return array('ok' => false, 'id' => $id, 'errores' => $errores);
    }
    if ($id > 0 && opg_rifa_premio_por_id($id) === null) {
        return array('ok' => false, 'id' => $id, 'errores' => array('El premio no existe.'));
    }

    $citados = opg_rifa_ids_objetos_citados(array($premio));
    $info = opg_rifa_objetos_info($citados);
    $existentes = array();
    foreach ($info as $fila) {
        $existentes[strtolower($fila['objeto_id'])] = true;
    }
    if ($premio['tipo'] === 'objeto') {
        $clave = strtolower($premio['objeto_id']);
        if (isset($info[$clave])) {
            $premio['objeto_id'] = $info[$clave]['objeto_id'];
            if ($premio['nombre'] === '') {
                $premio['nombre'] = trim((string)$info[$clave]['nombre']);
                if ($premio['cantidad_entrega'] > 1) {
                    $premio['nombre'] = $premio['cantidad_entrega'] . ' x ' . $premio['nombre'];
                }
            }
        }
    }
    $errores = opg_rifa_errores_premio($premio, $existentes, 'El premio');
    if ($errores) {
        return array('ok' => false, 'id' => $id, 'errores' => $errores);
    }

    foreach (opg_rifa_premios_listar() as $otro) {
        if ($otro['id'] !== $id && $otro['tier'] === $premio['tier']
            && opg_rifa_clave_premio($otro) === opg_rifa_clave_premio($premio)) {
            return array('ok' => false, 'id' => $id, 'errores' => array('Ese premio ya existe en el tier ' . opg_rifa_tiers()[$premio['tier']]['nombre'] . '.'));
        }
    }

    $tabla = opg_rifa_tabla('premios');
    $campos = array(
        'tier' => "'" . $db->escape_string($premio['tier']) . "'",
        'nombre' => "'" . $db->escape_string($premio['nombre']) . "'",
        'tipo' => "'" . $db->escape_string($premio['tipo']) . "'",
        'objeto_id' => "'" . $db->escape_string($premio['objeto_id']) . "'",
        'cantidad_entrega' => (int)$premio['cantidad_entrega'],
        'extras_json' => $premio['extras'] ? "'" . $db->escape_string(json_encode($premio['extras'], JSON_UNESCAPED_UNICODE)) . "'" : 'NULL',
        'ilimitado' => (int)$premio['ilimitado'],
        'unidades_iniciales' => (int)$premio['unidades_iniciales'],
        'unidades_restantes' => (int)$premio['unidades_iniciales'],
    );
    if ($id > 0) {
        $asignaciones = array();
        foreach ($campos as $k => $v) {
            $asignaciones[] = "`{$k}` = {$v}";
        }
        $db->write_query("UPDATE `{$tabla}` SET " . implode(', ', $asignaciones) . " WHERE id = '{$id}'", 1);
        return array('ok' => true, 'id' => $id, 'errores' => array());
    }

    $tierSql = $db->escape_string($premio['tier']);
    $consulta = $db->write_query("SELECT MAX(orden) AS m FROM `{$tabla}` WHERE tier = '{$tierSql}'", 1);
    $fila = $consulta ? $db->fetch_array($consulta) : null;
    $campos['orden'] = $fila && $fila['m'] !== null ? (int)$fila['m'] + 10 : 10;
    $db->write_query('INSERT INTO `' . $tabla . '` (`' . implode('`,`', array_keys($campos)) . '`) VALUES (' . implode(',', $campos) . ')', 1);
    return array('ok' => true, 'id' => (int)$db->insert_id(), 'errores' => array());
}

/**
 * Cambia las unidades de un premio limitado, también si ya se ha entregado (solo con la rifa sin iniciar o en pausa).
 * El total no puede bajar de lo ya entregado. Las unidades restantes salen de: total menos canjes no revertidos.
 *
 * @return array array('ok' => bool, 'errores' => array, 'entregadas' => int)
 */
function opg_rifa_cambiar_unidades($id, $unidades)
{
    global $db;
    $id = (int)$id;
    $modo = opg_rifa_catalogo_modo();
    if ($modo === 'cerrado') {
        return array('ok' => false, 'errores' => array('El catálogo está bloqueado: la rifa ya se inició. Solo se pueden hacer cambios con la rifa pausada.'), 'entregadas' => 0);
    }
    $premio = opg_rifa_premio_por_id($id);
    if ($premio === null) {
        return array('ok' => false, 'errores' => array('El premio no existe.'), 'entregadas' => 0);
    }
    if (!empty($premio['ilimitado'])) {
        return array('ok' => false, 'errores' => array('Un premio ilimitado no tiene unidades.'), 'entregadas' => 0);
    }
    $n = opg_rifa_entero_positivo($unidades, 100000);
    if ($n === null) {
        return array('ok' => false, 'errores' => array('Las unidades deben ser un número entero entre 1 y 100000.'), 'entregadas' => 0);
    }
    $tablaCanjes = opg_rifa_tabla('canjes');
    $consulta = $db->write_query("SELECT COUNT(*) AS n FROM `{$tablaCanjes}` WHERE premio_id = '{$id}' AND revertido = 0", 1);
    $fila = $consulta ? $db->fetch_array($consulta) : null;
    $entregadas = $fila ? (int)$fila['n'] : 0;
    if ($n < $entregadas) {
        return array('ok' => false, 'errores' => array('Ya se han entregado ' . $entregadas . ' unidades: el total no puede ser menor.'), 'entregadas' => $entregadas);
    }
    $tabla = opg_rifa_tabla('premios');
    $db->write_query("UPDATE `{$tabla}` SET unidades_iniciales = '{$n}', unidades_restantes = '{$n}' - (SELECT COUNT(*) FROM `{$tablaCanjes}` WHERE premio_id = '{$id}' AND revertido = 0) WHERE id = '{$id}' AND ilimitado = 0", 1);
    return array('ok' => true, 'errores' => array(), 'entregadas' => $entregadas);
}

function opg_rifa_borrar_premio($id)
{
    global $db;
    $id = (int)$id;
    $motivo = opg_rifa_catalogo_motivo_bloqueo($id);
    if ($motivo !== '') {
        return array('ok' => false, 'errores' => array($motivo));
    }
    if (opg_rifa_premio_por_id($id) === null) {
        return array('ok' => false, 'errores' => array('El premio no existe.'));
    }
    $tabla = opg_rifa_tabla('premios');
    $db->write_query("DELETE FROM `{$tabla}` WHERE id = '{$id}'", 1);
    return array('ok' => true, 'errores' => array());
}

/** Sube o baja un premio dentro de su tier. $direccion es 'arriba' o 'abajo'. */
function opg_rifa_mover_premio($id, $direccion)
{
    global $db;
    $id = (int)$id;
    $motivo = opg_rifa_catalogo_motivo_bloqueo($id);
    if ($motivo !== '') {
        return array('ok' => false, 'errores' => array($motivo));
    }
    if ($direccion !== 'arriba' && $direccion !== 'abajo') {
        return array('ok' => false, 'errores' => array('Dirección no válida.'));
    }
    $premio = opg_rifa_premio_por_id($id);
    if ($premio === null) {
        return array('ok' => false, 'errores' => array('El premio no existe.'));
    }
    $mismos = array();
    foreach (opg_rifa_premios_listar() as $p) {
        if ($p['tier'] === $premio['tier']) {
            $mismos[] = $p['id'];
        }
    }
    $posicion = array_search($id, $mismos, true);
    $destino = $direccion === 'arriba' ? $posicion - 1 : $posicion + 1;
    if ($posicion === false || $destino < 0 || $destino >= count($mismos)) {
        return array('ok' => true, 'errores' => array());
    }
    $tmp = $mismos[$posicion];
    $mismos[$posicion] = $mismos[$destino];
    $mismos[$destino] = $tmp;
    $tabla = opg_rifa_tabla('premios');
    foreach ($mismos as $i => $pid) {
        $orden = ($i + 1) * 10;
        $db->write_query("UPDATE `{$tabla}` SET orden = '{$orden}' WHERE id = '" . (int)$pid . "'", 1);
    }
    return array('ok' => true, 'errores' => array());
}
