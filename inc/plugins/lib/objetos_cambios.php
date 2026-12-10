<?php
/**
 * Registro y lectura del historial público de cambios de objetos (catálogo mybb_op_objetos).
 *
 * Los cambios se guardan en mybb_op_audit_consola_mod como JSON precedido por una marca estable
 * (mismo patrón que inc/plugins/lib/tecnicas_cambios.php). El esquema del JSON es la versión 1:
 *
 *   v, accion, id, objeto_id_antes, objeto_id, nombre, origen, autor, estado, vis_antes, vis_despues, cambios
 *
 * El UID del staff nunca va en el JSON (va solo en la columna `staff`). Los registros se escriben en dos
 * fases: abrir (estado "pendiente", antes de tocar el catálogo) y cerrar (payload real, "confirmado" o
 * "sin_cambios", tras releer la fila). Las funciones puras no necesitan base de datos.
 *
 * Esta librería no tiene consumidores hasta las issues #43 y #44. Los formatos antiguos y los renombres
 * llegan en #46 y las reglas de visibilidad en #47.
 */

const OPG_OBJETOS_CAMBIO_MARCA = '[CAMBIO_OBJETO] ';
const OPG_OBJETOS_CAMBIO_MAX_BYTES = 60000;
const OPG_OBJETOS_CAMBIO_RAZON = 'Cambio de objeto';

/** Los nueve grupos de campos (clave => etiqueta para el jugador), en el orden de la entrada. */
function opg_objetos_cambio_grupos()
{
    return array(
        'identidad' => 'Identidad',
        'combate' => 'Combate y uso',
        'precio' => 'Precio y comercio',
        'fabricacion' => 'Fabricación',
        'inventario' => 'Inventario',
        'presentacion' => 'Presentación',
        'disponibilidad' => 'Disponibilidad',
        'mercado_negro' => 'Mercado negro',
        'reservado' => 'Reservado',
    );
}

/**
 * Catálogo de los 32 campos registrados, en el orden de las filas de la entrada.
 *
 * Por columna: etiqueta (para el jugador), grupo (clave de opg_objetos_cambio_grupos), tipo (comparación:
 * texto, entero o lista), longitud (límite de abreviado: largo, corto o nombre) y visibilidad (clase que
 * usará #47: publica, imagen, transicion, privada, mercado_negro o solo_staff).
 */
function opg_objetos_cambio_campos()
{
    static $campos = null;
    if ($campos !== null) {
        return $campos;
    }
    $def = array(
        array('objeto_id', 'ID', 'identidad', 'texto', 'corto', 'publica'),
        array('nombre', 'Nombre', 'identidad', 'texto', 'nombre', 'publica'),
        array('categoria', 'Categoría', 'identidad', 'texto', 'corto', 'publica'),
        array('subcategoria', 'Subcategoría', 'identidad', 'texto', 'corto', 'publica'),
        array('tier', 'Tier', 'identidad', 'entero', 'corto', 'publica'),
        array('dano', 'Daño', 'combate', 'texto', 'corto', 'publica'),
        array('bloqueo', 'Bloqueo', 'combate', 'texto', 'corto', 'publica'),
        array('efecto', 'Efecto', 'combate', 'texto', 'largo', 'publica'),
        array('alcance', 'Alcance', 'combate', 'texto', 'corto', 'publica'),
        array('escalado', 'Escalado', 'combate', 'texto', 'largo', 'publica'),
        array('requisitos', 'Requisitos de uso', 'combate', 'texto', 'largo', 'publica'),
        array('berries', 'Valor en berries', 'precio', 'entero', 'corto', 'publica'),
        array('comerciable', 'Se puede intercambiar', 'precio', 'entero', 'corto', 'publica'),
        array('oficio', 'Oficio', 'fabricacion', 'texto', 'corto', 'publica'),
        array('nivel', 'Nivel de oficio', 'fabricacion', 'entero', 'corto', 'publica'),
        array('berriesCrafteo', 'Coste de fabricación', 'fabricacion', 'entero', 'corto', 'publica'),
        array('tiempo_creacion', 'Tiempo de fabricación', 'fabricacion', 'entero', 'corto', 'publica'),
        array('desbloquear', 'Puntos para desbloquear la receta', 'fabricacion', 'entero', 'corto', 'publica'),
        array('crafteo_usuarios', 'Quién puede fabricarlo', 'fabricacion', 'lista', 'corto', 'privada'),
        array('espacios', 'Espacios', 'inventario', 'entero', 'corto', 'publica'),
        array('cantidadMaxima', 'Cantidad máxima', 'inventario', 'entero', 'corto', 'publica'),
        array('descripcion', 'Descripción', 'presentacion', 'texto', 'largo', 'publica'),
        array('imagen', 'Imagen', 'presentacion', 'texto', 'largo', 'imagen'),
        array('imagen_avatar', 'Imagen de avatar', 'presentacion', 'texto', 'largo', 'imagen'),
        array('imagen_id', 'Color de rareza', 'presentacion', 'entero', 'corto', 'publica'),
        array('editable', 'Personalizable', 'presentacion', 'entero', 'corto', 'publica'),
        array('exclusivo', 'Se vende en la tienda', 'disponibilidad', 'entero', 'corto', 'publica'),
        array('invisible', 'Aparece en el catálogo', 'disponibilidad', 'entero', 'corto', 'transicion'),
        array('negro', 'En el mercado negro', 'mercado_negro', 'entero', 'corto', 'mercado_negro'),
        array('negro_berries', 'Precio en el mercado negro', 'mercado_negro', 'entero', 'corto', 'mercado_negro'),
        array('fusion_tipo', 'Tipo de fusión', 'reservado', 'texto', 'corto', 'solo_staff'),
        array('engastes', 'Engastes', 'reservado', 'entero', 'corto', 'solo_staff'),
    );
    $grupos = opg_objetos_cambio_grupos();
    $campos = array();
    foreach ($def as $d) {
        $campos[$d[0]] = array(
            'columna' => $d[0],
            'etiqueta' => $d[1],
            'grupo' => $d[2],
            'grupo_etiqueta' => $grupos[$d[2]],
            'tipo' => $d[3],
            'longitud' => $d[4],
            'visibilidad' => $d[5],
        );
    }
    return $campos;
}

function opg_objetos_cambio_acciones()
{
    return array('alta', 'actualizacion', 'renombrado', 'retirada', 'publicado');
}

function opg_objetos_cambio_estados()
{
    return array('pendiente', 'confirmado', 'sin_cambios', 'fallido');
}

function opg_objetos_cambio_origenes()
{
    return array('objetos_modificar', 'barco_unico', 'objetos_crear', 'conciliacion');
}

/** Claves de la instantánea de disponibilidad, en orden. */
function opg_objetos_instantanea_claves()
{
    return array('custom', 'invisible', 'exclusivo', 'tier', 'comerciable', 'negro', 'oficio_vacio', 'crafteo_vacio', 'categoria');
}

/** Clave normalizada de un id para comparar renombres (214-DP 3.11). */
function opg_objetos_clave_id($id)
{
    return mb_strtoupper(trim((string) $id), 'UTF-8');
}

/** Limpia una cadena a UTF-8 válido (los bytes inválidos se descartan) sin avisos. */
function opg_objetos_cambio_utf8($texto)
{
    $texto = (string) $texto;
    if ($texto === '' || preg_match('//u', $texto)) {
        return $texto;
    }
    $limpio = @mb_convert_encoding($texto, 'UTF-8', 'UTF-8');
    return is_string($limpio) ? $limpio : '';
}

/**
 * Valor de un campo como lo guardaría MySQL, siempre como cadena: enteros con (int) (la cadena vacía es 0),
 * textos sin espacios en los extremos y con \n como salto de línea.
 */
function opg_objetos_cambio_normalizar_valor($columna, $valor)
{
    $campos = opg_objetos_cambio_campos();
    $tipo = isset($campos[$columna]) ? $campos[$columna]['tipo'] : 'texto';
    if ($valor === null || is_array($valor) || is_object($valor)) {
        $valor = '';
    }
    $valor = (string) $valor;
    if ($tipo === 'entero') {
        $valor = trim($valor);
        if (is_numeric($valor)) {
            return (string) (int) round((float) $valor);
        }
        return (string) (int) $valor;
    }
    return trim(str_replace(array("\r\n", "\r"), "\n", $valor));
}

/** Los dos valores (ya normalizados) son la misma cosa. Las listas ignoran espacios, comas sobrantes y orden. */
function opg_objetos_cambio_valores_iguales($columna, $antes, $despues)
{
    $campos = opg_objetos_cambio_campos();
    $antes = opg_objetos_cambio_normalizar_valor($columna, $antes);
    $despues = opg_objetos_cambio_normalizar_valor($columna, $despues);
    if (isset($campos[$columna]) && $campos[$columna]['tipo'] === 'lista') {
        return opg_objetos_cambio_lista($antes) === opg_objetos_cambio_lista($despues);
    }
    return $antes === $despues;
}

function opg_objetos_cambio_lista($texto)
{
    $items = array();
    foreach (explode(',', (string) $texto) as $item) {
        $item = trim($item);
        if ($item !== '') {
            $items[] = $item;
        }
    }
    sort($items, SORT_STRING);
    return $items;
}

/** Los 32 campos de una fila normalizados (columna => cadena). Una fila nula da los valores vacíos. */
function opg_objetos_cambio_fila_normalizada($fila)
{
    $salida = array();
    foreach (opg_objetos_cambio_campos() as $col => $info) {
        $salida[$col] = opg_objetos_cambio_normalizar_valor($col, is_array($fila) && isset($fila[$col]) ? $fila[$col] : '');
    }
    return $salida;
}

/** Instantánea de disponibilidad (nueve claves, sin UID). */
function opg_objetos_instantanea($fila)
{
    $fila = is_array($fila) ? $fila : array();
    $entero = function ($col) use ($fila) {
        return isset($fila[$col]) && !is_array($fila[$col]) ? (int) $fila[$col] : 0;
    };
    $vacio = function ($col) use ($fila) {
        return !isset($fila[$col]) || is_array($fila[$col]) || trim((string) $fila[$col]) === '' ? 1 : 0;
    };
    $categoria = isset($fila['categoria']) && !is_array($fila['categoria']) ? trim((string) $fila['categoria']) : '';
    return array(
        'custom' => $entero('custom'),
        'invisible' => $entero('invisible'),
        'exclusivo' => $entero('exclusivo'),
        'tier' => $entero('tier'),
        'comerciable' => $entero('comerciable'),
        'negro' => $entero('negro'),
        'oficio_vacio' => $vacio('oficio'),
        'crafteo_vacio' => $vacio('crafteo_usuarios'),
        'categoria' => mb_substr(opg_objetos_cambio_utf8($categoria), 0, 60, 'UTF-8'),
    );
}

/** Acción del cambio. $antes es una fila o null (alta); $despues es la fila resultante. */
function opg_objetos_cambio_accion($antes, $despues)
{
    if (!is_array($antes)) {
        return 'alta';
    }
    $id_antes = isset($antes['objeto_id']) ? trim((string) $antes['objeto_id']) : '';
    $id_despues = isset($despues['objeto_id']) ? trim((string) $despues['objeto_id']) : '';
    $cat_antes = strtolower(trim(isset($antes['categoria']) ? (string) $antes['categoria'] : ''));
    $cat_despues = strtolower(trim(isset($despues['categoria']) ? (string) $despues['categoria'] : ''));
    $era_retirado = strncmp(opg_objetos_clave_id($id_antes), 'BORR', 4) === 0 && $cat_antes === 'borrada';
    $es_retirado = strncmp(opg_objetos_clave_id($id_despues), 'BORR', 4) === 0 && $cat_despues === 'borrada';
    if ($es_retirado && !$era_retirado) {
        return 'retirada';
    }
    if (opg_objetos_clave_id($id_antes) !== opg_objetos_clave_id($id_despues)) {
        return 'renombrado';
    }
    $inv_antes = isset($antes['invisible']) ? (int) $antes['invisible'] : 0;
    $inv_despues = isset($despues['invisible']) ? (int) $despues['invisible'] : 0;
    if ($inv_antes === 1 && $inv_despues === 0) {
        return 'publicado';
    }
    return 'actualizacion';
}

/**
 * Construye el payload versión 1 (array con las claves en orden). Devuelve null si no hay diferencias
 * (salvo en un alta, o si $permitir_vacio es true: el cierre "sin_cambios").
 *
 * $antes: fila anterior (array) o null en un alta. $despues: fila resultante.
 * $meta: origen, autor, estado (por defecto confirmado) e id (por defecto el de la fila).
 */
function opg_objetos_cambio_construir($antes, $despues, $meta, $permitir_vacio = false)
{
    $es_alta = !is_array($antes);
    if (!is_array($despues)) {
        return null;
    }
    $norm_antes = opg_objetos_cambio_fila_normalizada($es_alta ? null : $antes);
    $norm_despues = opg_objetos_cambio_fila_normalizada($despues);

    $cambios = array();
    foreach (opg_objetos_cambio_campos() as $col => $info) {
        if ($es_alta) {
            $cambios[] = array('campo' => $col, 'antes' => '', 'despues' => $norm_despues[$col]);
        } elseif (!opg_objetos_cambio_valores_iguales($col, $norm_antes[$col], $norm_despues[$col])) {
            $cambios[] = array('campo' => $col, 'antes' => $norm_antes[$col], 'despues' => $norm_despues[$col]);
        }
    }
    if (!$cambios && !$es_alta && !$permitir_vacio) {
        return null;
    }

    $id = 0;
    if (isset($meta['id'])) {
        $id = (int) $meta['id'];
    } elseif (isset($despues['id'])) {
        $id = (int) $despues['id'];
    } elseif (!$es_alta && isset($antes['id'])) {
        $id = (int) $antes['id'];
    }

    return array(
        'v' => 1,
        'accion' => $cambios || $es_alta ? opg_objetos_cambio_accion($antes, $despues) : 'actualizacion',
        'id' => $id,
        'objeto_id_antes' => $norm_antes['objeto_id'],
        'objeto_id' => $norm_despues['objeto_id'],
        'nombre' => $norm_despues['nombre'],
        'origen' => isset($meta['origen']) ? (string) $meta['origen'] : 'objetos_modificar',
        'autor' => isset($meta['autor']) ? (string) $meta['autor'] : '',
        'estado' => isset($meta['estado']) ? (string) $meta['estado'] : 'confirmado',
        'vis_antes' => $es_alta ? null : opg_objetos_instantanea($antes),
        'vis_despues' => opg_objetos_instantanea($despues),
        'cambios' => $cambios,
    );
}

/** Corta a $max caracteres. Devuelve array(texto, cortado). */
function opg_objetos_cambio_cortar($texto, $max)
{
    $texto = opg_objetos_cambio_utf8($texto);
    if (mb_strlen($texto, 'UTF-8') <= $max) {
        return array($texto, false);
    }
    return array(mb_substr($texto, 0, $max, 'UTF-8'), true);
}

/** Límites por escalón de la escalera de abreviado (214-DP 3.7): largo, corto, nombre. */
function opg_objetos_cambio_escalones()
{
    return array(
        array('largo' => 3000, 'corto' => 500, 'nombre' => 255),
        array('largo' => 1500, 'corto' => 255, 'nombre' => 255),
        array('largo' => 500, 'corto' => 100, 'nombre' => 255),
        array('largo' => 200, 'corto' => 60, 'nombre' => 120),
    );
}

/** Aplica un escalón de límites al payload. $minimo vacía los valores de los cambios. */
function opg_objetos_cambio_recortar($payload, $limites, $minimo = false)
{
    $campos = opg_objetos_cambio_campos();
    $p = $payload;
    $p['objeto_id_antes'] = opg_objetos_cambio_cortar($p['objeto_id_antes'], 255)[0];
    $p['objeto_id'] = opg_objetos_cambio_cortar($p['objeto_id'], 255)[0];
    $p['nombre'] = opg_objetos_cambio_cortar($p['nombre'], $limites['nombre'])[0];
    $p['autor'] = opg_objetos_cambio_cortar($p['autor'], 100)[0];
    $p['origen'] = opg_objetos_cambio_cortar($p['origen'], 60)[0];
    $p['cambios'] = array();
    foreach ($payload['cambios'] as $c) {
        $tipo = isset($campos[$c['campo']]) ? $campos[$c['campo']]['longitud'] : 'corto';
        $max = $limites[$tipo];
        if ($minimo) {
            $p['cambios'][] = array('campo' => $c['campo'], 'antes' => '', 'despues' => '', 'abreviado' => true);
            continue;
        }
        $a = opg_objetos_cambio_cortar($c['antes'], $max);
        $d = opg_objetos_cambio_cortar($c['despues'], $max);
        $fila = array('campo' => $c['campo'], 'antes' => $a[0], 'despues' => $d[0]);
        if ($a[1] || $d[1]) {
            $fila['abreviado'] = true;
        }
        $p['cambios'][] = $fila;
    }
    return $p;
}

/** JSON del payload: sin escapar Unicode, con los caracteres de 4 bytes como pares sustitutos. */
function opg_objetos_cambio_json($payload)
{
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    $json = json_encode($payload, $flags);
    if ($json === false) {
        return false;
    }
    return preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', function ($m) {
        $cp = mb_ord($m[0], 'UTF-8') - 0x10000;
        return sprintf('\\u%04x\\u%04x', 0xD800 + ($cp >> 10), 0xDC00 + ($cp & 0x3FF));
    }, $json);
}

/**
 * Texto final del log (marca + JSON), de 60.000 bytes o menos. Baja por la escalera de abreviado y, como
 * último recurso, guarda una versión mínima. Devuelve false solo si ni siquiera esa cabe o no se puede
 * codificar. Nunca devuelve un JSON truncado.
 */
function opg_objetos_cambio_serializar($payload)
{
    if (!is_array($payload) || !isset($payload['cambios'])) {
        return false;
    }
    $escalones = opg_objetos_cambio_escalones();
    foreach ($escalones as $limites) {
        $json = opg_objetos_cambio_json(opg_objetos_cambio_recortar($payload, $limites));
        if ($json !== false && strlen(OPG_OBJETOS_CAMBIO_MARCA . $json) <= OPG_OBJETOS_CAMBIO_MAX_BYTES) {
            return OPG_OBJETOS_CAMBIO_MARCA . $json;
        }
    }
    $json = opg_objetos_cambio_json(opg_objetos_cambio_recortar($payload, end($escalones), true));
    if ($json !== false && strlen(OPG_OBJETOS_CAMBIO_MARCA . $json) <= OPG_OBJETOS_CAMBIO_MAX_BYTES) {
        return OPG_OBJETOS_CAMBIO_MARCA . $json;
    }
    return false;
}

// ── Registro en la base de datos ─────────────────────────────────────────────────────────────────

/** Lista de columnas a leer de mybb_op_objetos (las 32 más id y custom), ya entre comillas inversas. */
function opg_objetos_registro_columnas()
{
    $cols = array('`id`', '`custom`');
    foreach (array_keys(opg_objetos_cambio_campos()) as $c) {
        $cols[] = '`' . $c . '`';
    }
    return implode(', ', $cols);
}

/** Todas las filas con ese objeto_id (puede haber duplicados heredados), por id. */
function opg_objetos_registro_filas($db, $objeto_id)
{
    $filas = array();
    $q = $db->query('SELECT ' . opg_objetos_registro_columnas() . " FROM `mybb_op_objetos` WHERE `objeto_id` = '"
        . $db->escape_string((string) $objeto_id) . "' ORDER BY `id` ASC");
    while ($q && ($f = $db->fetch_array($q))) {
        $filas[] = $f;
    }
    return $filas;
}

/** Una fila por su id interno, o null. */
function opg_objetos_registro_fila($db, $id)
{
    $q = $db->query('SELECT ' . opg_objetos_registro_columnas() . ' FROM `mybb_op_objetos` WHERE `id` = ' . (int) $id . ' LIMIT 1');
    $f = $q ? $db->fetch_array($q) : null;
    return is_array($f) ? $f : null;
}

/** true si ya existe alguna fila con ese objeto_id (distinta de $excluir_id, si se indica). */
function opg_objetos_id_ocupado($db, $objeto_id, $excluir_id = 0)
{
    $sql = "SELECT `id` FROM `mybb_op_objetos` WHERE `objeto_id` = '" . $db->escape_string((string) $objeto_id) . "'";
    if ((int) $excluir_id > 0) {
        $sql .= ' AND `id` <> ' . (int) $excluir_id;
    }
    $q = $db->query($sql . ' LIMIT 1');
    return $q && $db->fetch_array($q) ? true : false;
}

/**
 * Fase 1: escribe el registro "pendiente" ANTES de tocar el catálogo.
 *
 * $antes: fila actual (leída de la base justo antes) o null en un alta.
 * $esperado: columna => valor que se quiere guardar (puede ser parcial; lo que falta se queda como estaba,
 * o vacío en un alta). Admite también 'custom'.
 * $meta: origen, uid (staff de la sesión; por defecto $mybb->user['uid']) y username (por defecto el de la sesión).
 * Devuelve el id del registro, o 0 si no hay cambios esperados (no escribe nada) o si falla la escritura.
 */
function opg_objetos_registro_abrir($db, $antes, $esperado, $meta)
{
    global $mybb;
    $uid = isset($meta['uid']) ? (int) $meta['uid'] : (isset($mybb->user['uid']) ? (int) $mybb->user['uid'] : 0);
    $username = isset($meta['username']) ? (string) $meta['username'] : (isset($mybb->user['username']) ? (string) $mybb->user['username'] : '');

    $es_alta = !is_array($antes);
    $despues = $es_alta ? array('id' => 0, 'custom' => 0) : $antes;
    foreach (opg_objetos_cambio_campos() as $col => $info) {
        if (is_array($esperado) && array_key_exists($col, $esperado)) {
            $despues[$col] = $esperado[$col];
        } elseif ($es_alta) {
            $despues[$col] = '';
        }
    }
    if (is_array($esperado) && array_key_exists('custom', $esperado)) {
        $despues['custom'] = $esperado['custom'];
    }

    $payload = opg_objetos_cambio_construir($antes, $despues, array(
        'id' => $es_alta ? 0 : (int) $antes['id'],
        'origen' => isset($meta['origen']) ? $meta['origen'] : 'objetos_modificar',
        'autor' => $username,
        'estado' => 'pendiente',
    ));
    if ($payload === null) {
        return 0;
    }
    $log = opg_objetos_cambio_serializar($payload);
    if ($log === false) {
        return 0;
    }
    $ok = $db->query('INSERT INTO `mybb_op_audit_consola_mod` (`staff`, `username`, `razon`, `log`) VALUES ('
        . "'" . $uid . "', '" . $db->escape_string($username) . "', '" . $db->escape_string(OPG_OBJETOS_CAMBIO_RAZON) . "', '"
        . $db->escape_string($log) . "')");
    return $ok ? (int) $db->insert_id() : 0;
}

/**
 * Fase 2: relee la fila del objeto por su id interno y sustituye el log por el payload real, con estado
 * "confirmado" o "sin_cambios" (si la relectura no muestra diferencias).
 *
 * $antes: la misma fila que se pasó a abrir (null en un alta). $id_objeto: id interno de la fila (en un alta,
 * el insert_id). $meta: opcional, origen y autor; si falta se toman del registro pendiente.
 * Devuelve el estado escrito o false (registro pendiente ilegible o fila no encontrada: el registro queda
 * "pendiente" para conciliarlo).
 */
function opg_objetos_registro_cerrar($db, $audit_id, $antes, $id_objeto, $meta = array())
{
    $q = $db->query('SELECT `log` FROM `mybb_op_audit_consola_mod` WHERE `id` = ' . (int) $audit_id . ' LIMIT 1');
    $pendiente = $q ? $db->fetch_array($q) : null;
    if (!is_array($pendiente)) {
        return false;
    }
    $previo = opg_objetos_interpretar_log($pendiente['log']);
    $origen = isset($meta['origen']) ? $meta['origen'] : ($previo ? $previo['origen'] : null);
    $autor = isset($meta['autor']) ? $meta['autor'] : ($previo ? $previo['autor'] : null);
    if ($origen === null || $autor === null) {
        return false;
    }

    $despues = opg_objetos_registro_fila($db, $id_objeto);
    if ($despues === null) {
        return false;
    }
    $payload = opg_objetos_cambio_construir($antes, $despues, array(
        'id' => (int) $despues['id'],
        'origen' => $origen,
        'autor' => $autor,
        'estado' => 'confirmado',
    ), true);
    if ($payload === null) {
        return false;
    }
    if (!$payload['cambios']) {
        $payload['estado'] = 'sin_cambios';
    }
    $log = opg_objetos_cambio_serializar($payload);
    if ($log === false) {
        return false;
    }
    $ok = $db->query("UPDATE `mybb_op_audit_consola_mod` SET `log` = '" . $db->escape_string($log) . "' WHERE `id` = " . (int) $audit_id);
    return $ok ? $payload['estado'] : false;
}

// ── Lectura ──────────────────────────────────────────────────────────────────────────────────────

/**
 * Interpreta un log. Para un registro estructurado válido devuelve el modelo común (214-DP 6.4); para cualquier
 * otra cosa con la marca (JSON roto, versión distinta de 1, claves ausentes o de tipo inesperado) devuelve null,
 * sin avisos de PHP. Un log sin la marca se prueba contra los formatos antiguos (opg_objetos_interpretar_antiguo).
 *
 * $username_columna (opcional): usuario de la columna `username`; con él se calcula autor_consistente.
 */
function opg_objetos_interpretar_log($log, $username_columna = null)
{
    if (!is_string($log)) {
        return null;
    }
    $log = trim($log);
    if (strncmp($log, OPG_OBJETOS_CAMBIO_MARCA, strlen(OPG_OBJETOS_CAMBIO_MARCA)) !== 0) {
        return opg_objetos_interpretar_antiguo($log, $username_columna);
    }
    $d = json_decode(substr($log, strlen(OPG_OBJETOS_CAMBIO_MARCA)), true);
    if (!is_array($d) || !isset($d['v']) || $d['v'] !== 1) {
        return null;
    }
    foreach (array('accion', 'objeto_id_antes', 'objeto_id', 'nombre', 'origen', 'autor', 'estado') as $k) {
        if (!isset($d[$k]) || !is_string($d[$k])) {
            return null;
        }
    }
    if (!isset($d['id']) || !is_int($d['id']) || $d['objeto_id'] === '') {
        return null;
    }
    if (!in_array($d['accion'], opg_objetos_cambio_acciones(), true)
        || !in_array($d['estado'], opg_objetos_cambio_estados(), true)
        || !in_array($d['origen'], opg_objetos_cambio_origenes(), true)) {
        return null;
    }
    if (!array_key_exists('vis_antes', $d) || !array_key_exists('vis_despues', $d) || !isset($d['cambios']) || !is_array($d['cambios'])) {
        return null;
    }
    $claves = opg_objetos_instantanea_claves();
    foreach (array('vis_antes', 'vis_despues') as $k) {
        if ($d[$k] === null && $k === 'vis_antes') {
            continue;
        }
        if (!is_array($d[$k])) {
            return null;
        }
        foreach ($claves as $c) {
            if (!array_key_exists($c, $d[$k])) {
                return null;
            }
        }
    }

    $campos = opg_objetos_cambio_campos();
    $cambios = array();
    $antes = array();
    $despues = array();
    foreach ($d['cambios'] as $i => $c) {
        if (!is_int($i) || !is_array($c) || !isset($c['campo'], $c['antes'], $c['despues'])
            || !is_string($c['campo']) || !is_string($c['antes']) || !is_string($c['despues']) || !isset($campos[$c['campo']])) {
            return null;
        }
        $fila = array('campo' => $c['campo'], 'antes' => $c['antes'], 'despues' => $c['despues']);
        if (!empty($c['abreviado'])) {
            $fila['abreviado'] = true;
        }
        $cambios[] = $fila;
        $antes[$c['campo']] = $c['antes'];
        $despues[$c['campo']] = $c['despues'];
    }

    return array(
        'audit_id' => 0, 'tiempo' => '', 'username' => $username_columna === null ? '' : (string) $username_columna,
        'formato' => 'estructurado',
        'accion' => $d['accion'], 'estado' => $d['estado'],
        'id_objeto' => $d['id'],
        'objeto_id_antes' => $d['objeto_id_antes'], 'objeto_id' => $d['objeto_id'],
        'nombre' => $d['nombre'], 'origen' => $d['origen'], 'autor' => $d['autor'],
        'vis_antes' => $d['vis_antes'], 'vis_despues' => $d['vis_despues'],
        'despues' => $despues, 'antes' => $antes,
        'cambios' => $cambios,
        'valores' => array(), 'estado_tras' => array(), 'dudoso' => false,
        'autor_consistente' => $username_columna === null ? true : strcasecmp(trim((string) $username_columna), $d['autor']) === 0,
    );
}

// ── Texto legible para el log del staff ───────────────────────────────────────────────────────────

/** Texto legible del modelo común (un registro estructurado) para op/staff/log_consola_mod.php. '' si no aplica. */
function opg_objetos_cambio_a_texto($modelo)
{
    if (!is_array($modelo) || !isset($modelo['formato']) || $modelo['formato'] !== 'estructurado') {
        return '';
    }
    $etiquetas = opg_objetos_cambio_campos();
    $vacio = function ($v) {
        $v = trim((string) $v);
        return $v === '' ? '(vacío)' : $v;
    };

    $objeto = 'Objeto ' . $modelo['objeto_id'];
    switch ($modelo['accion']) {
        case 'alta':
            $cabecera = $objeto . ' (creado por ' . $modelo['autor'] . ')';
            break;
        case 'renombrado':
            $cabecera = 'Objeto ' . $modelo['objeto_id_antes'] . ' renombrado a ' . $modelo['objeto_id'] . ' (por ' . $modelo['autor'] . ')';
            break;
        case 'retirada':
            $cabecera = 'Objeto ' . $modelo['objeto_id_antes'] . ' retirado como ' . $modelo['objeto_id'] . ' (por ' . $modelo['autor'] . ')';
            break;
        case 'publicado':
            $cabecera = $objeto . ' (publicado en el catálogo por ' . $modelo['autor'] . ')';
            break;
        default:
            $cabecera = $objeto . ' (modificado por ' . $modelo['autor'] . ')';
    }
    $cabecera .= $modelo['nombre'] !== '' ? ': ' . $modelo['nombre'] . '.' : '.';
    if ($modelo['estado'] === 'pendiente') {
        $cabecera = 'Cambio sin confirmar. ' . $cabecera;
    } elseif ($modelo['estado'] === 'fallido') {
        $cabecera = 'Cambio fallido (no se aplicó). ' . $cabecera;
    } elseif ($modelo['estado'] === 'sin_cambios') {
        $cabecera = 'Guardado sin cambios. ' . $cabecera;
    }

    $texto = $cabecera;
    if (!$modelo['cambios']) {
        return $texto;
    }
    $texto .= $modelo['accion'] === 'alta' ? "\nValores iniciales:" : "\nCambios:";
    foreach ($modelo['cambios'] as $c) {
        $etiqueta = isset($etiquetas[$c['campo']]) ? $etiquetas[$c['campo']]['etiqueta'] : $c['campo'];
        $nota = !empty($c['abreviado']) ? ' (abreviado)' : '';
        if ($modelo['accion'] === 'alta') {
            if (trim($c['despues']) === '') {
                continue;
            }
            $texto .= "\n- " . $etiqueta . ': ' . $c['despues'] . $nota;
        } else {
            $texto .= "\n- " . $etiqueta . ': ' . $vacio($c['antes']) . ' → ' . $vacio($c['despues']) . $nota;
        }
    }
    return $texto;
}

/** Atajo: texto legible directamente desde el log guardado ('' si no es un registro estructurado válido). */
function opg_objetos_log_a_texto($log)
{
    $modelo = opg_objetos_interpretar_log($log);
    return $modelo ? opg_objetos_cambio_a_texto($modelo) : '';
}

// ── Registros antiguos (#46) ──────────────────────────────────────────────────────────────────────

/** Modelo común (214-DP 6.4) de un registro antiguo; los campos propios de cada formato se pasan en $extra. */
function opg_objetos_modelo_antiguo($extra, $username_columna)
{
    $modelo = array(
        'audit_id' => 0, 'tiempo' => '', 'username' => $username_columna === null ? '' : (string) $username_columna,
        'formato' => 'legacy', 'accion' => 'actualizacion', 'estado' => 'confirmado',
        'id_objeto' => 0, 'objeto_id_antes' => '', 'objeto_id' => '',
        'nombre' => '', 'origen' => '', 'autor' => '',
        'vis_antes' => null, 'vis_despues' => null,
        'despues' => array(), 'antes' => array(), 'cambios' => array(),
        'valores' => array(), 'estado_tras' => array(), 'dudoso' => false,
        'autor_consistente' => true,
    );
    return array_merge($modelo, $extra);
}

/**
 * Interpreta un log sin la marca nueva (los 430 registros antiguos, 214-DP 5.1). Devuelve null si no encaja en
 * ninguno de los formatos conocidos. Solo recibe el texto del log: nunca la razón ni el staff. No aplica
 * stripslashes (MySQL ya consumió las barras al guardar, QA-22).
 */
function opg_objetos_interpretar_antiguo($log, $username_columna = null)
{
    if (!is_string($log)) {
        return null;
    }
    $log = trim($log);

    // 1. Alta de objetos_crear.php.
    if (strncmp($log, 'Nuevo objeto creado de objeto ID', 32) === 0) {
        if (preg_match('/^Nuevo objeto creado de objeto ID\s+(\S+)\s+\((.*?)\)\.\s*\nEl nuevo objeto posee:\s*\n(.*)$/su', $log, $m) !== 1) {
            return null;
        }
        $cuerpo = $m[3];
        $valores = array();
        // calidad y unidades se leen pero se descartan: nunca existieron en el formulario.
        $guardados = array('nombre', 'categoria', 'dano', 'berries', 'cantidadMaxima', 'imagen');
        $vistos = 0;
        while ($cuerpo !== '') {
            if (preg_match('/^descripcion=(.*)$/su', $cuerpo, $d) === 1) {
                $valores['descripcion'] = $d[1];
                $vistos++;
                break;
            }
            if (preg_match('/^(oid|nombre|categoria|calidad|dano|berries|cantidadMaxima|unidades|imagen)=([^\r\n]*)(?:\r\n|\n|\r|$)/u', $cuerpo, $l) !== 1) {
                // Línea que no encaja: se salta hasta el siguiente salto de línea.
                $cuerpo = ltrim(substr($cuerpo, strcspn($cuerpo, "\r\n")), "\r\n");
                continue;
            }
            $cuerpo = substr($cuerpo, strlen($l[0]));
            $v = $l[2];
            if (substr($v, -1) === ',') {
                $v = substr($v, 0, -1);
            }
            $vistos++;
            if (in_array($l[1], $guardados, true)) {
                $valores[$l[1]] = $v;
            }
        }
        if ($vistos === 0) {
            return null;
        }
        return opg_objetos_modelo_antiguo(array(
            'accion' => 'alta', 'origen' => 'objetos_crear',
            'objeto_id' => $m[1], 'nombre' => isset($valores['nombre']) ? $valores['nombre'] : '',
            'despues' => $valores, 'valores' => $valores,
        ), $username_columna);
    }

    // 2. Alta o edición de objetos_modificar.php.
    if (strncmp($log, 'Objeto', 6) === 0) {
        if (preg_match('/^Objeto\s+(\S+)\s+\((creado|modificado) por (.*?)\):\s*nombre=(.*), categoria=(.*?), subcategoria=(.*)\.\s*$/su', $log, $m) !== 1) {
            return null;
        }
        $tras = array('nombre' => $m[4], 'categoria' => $m[5], 'subcategoria' => $m[6]);
        $autor = trim($m[3]);
        return opg_objetos_modelo_antiguo(array(
            'accion' => $m[2] === 'creado' ? 'alta' : 'actualizacion', 'origen' => 'objetos_modificar',
            'objeto_id' => $m[1], 'nombre' => $m[4], 'autor' => $autor,
            'estado_tras' => $tras,
            'valores' => $m[2] === 'creado' ? $tras : array(),
            'autor_consistente' => $username_columna === null ? true : strcasecmp(trim((string) $username_columna), $autor) === 0,
        ), $username_columna);
    }

    // 3. Retirada antigua: el mismo texto que usan algunas técnicas, por eso va marcada como dudosa (solo staff).
    if (strncmp($log, 'Remover técnica ID', strlen('Remover técnica ID')) === 0) {
        if (preg_match('/^Remover técnica ID\s+(\S+)\s+\((.*)\)\. Nuevo ID de la técnica: BORR\1\. Tipo: borrada\.\s*$/su', $log, $m) !== 1) {
            return null;
        }
        return opg_objetos_modelo_antiguo(array(
            'accion' => 'retirada', 'origen' => 'objetos_crear',
            'objeto_id_antes' => $m[1], 'objeto_id' => 'BORR' . $m[1], 'dudoso' => true,
        ), $username_columna);
    }

    return null;
}

// ── Renombres y mapa de alias (#46) ───────────────────────────────────────────────────────────────

/**
 * Lee la cabecera de un registro estructurado de renombre o retirada confirmado (214-DP 3.2). Acepta el orden de
 * claves del diseño y el que escribe hoy la librería (el estado va después del autor, así que una cabecera cortada
 * antes de él no se acepta); con el log completo no importa el orden. Devuelve array(accion, id, objeto_id_antes, objeto_id) o null.
 */
function opg_objetos_leer_cabecera($texto)
{
    if (!is_string($texto)) {
        return null;
    }
    $cad = '"(?:[^"\\\\]|\\\\.)*"';
    $ini = '/^' . preg_quote(OPG_OBJETOS_CAMBIO_MARCA, '/') . '\{"v":1,"accion":"(renombrado|retirada)",';
    $texto = ltrim($texto);
    $antes = $despues = $id = $accion = null;
    // Orden del diseño (214-DP 3.2): accion, estado, id, ids, origen.
    $re_a = $ini . '"estado":"confirmado","id":(\d+),"objeto_id_antes":(' . $cad . '),"objeto_id":(' . $cad . '),"origen":"/';
    // Orden con el que escribe hoy opg_objetos_cambio_construir: accion, id, ids, nombre, origen, autor, estado.
    $re_b = $ini . '"id":(\d+),"objeto_id_antes":(' . $cad . '),"objeto_id":(' . $cad . '),"nombre":' . $cad . ',"origen":' . $cad . ',"autor":' . $cad . ',"estado":"confirmado",/';
    if (preg_match($re_a, $texto, $m) === 1 || preg_match($re_b, $texto, $m) === 1) {
        $accion = $m[1];
        $id = (int) $m[2];
        $antes = json_decode($m[3], true);
        $despues = json_decode($m[4], true);
    } else {
        // Último recurso, independiente del orden de claves: el log completo (no una cabecera cortada).
        $d = strncmp($texto, OPG_OBJETOS_CAMBIO_MARCA, strlen(OPG_OBJETOS_CAMBIO_MARCA)) === 0
            ? json_decode(substr($texto, strlen(OPG_OBJETOS_CAMBIO_MARCA)), true) : null;
        if (!is_array($d) || !isset($d['v'], $d['accion'], $d['estado'], $d['id'], $d['objeto_id_antes'], $d['objeto_id'])
            || $d['v'] !== 1 || $d['estado'] !== 'confirmado' || !in_array($d['accion'], array('renombrado', 'retirada'), true)
            || !is_int($d['id'])) {
            return null;
        }
        $accion = $d['accion'];
        $id = $d['id'];
        $antes = $d['objeto_id_antes'];
        $despues = $d['objeto_id'];
    }
    if (!is_string($antes) || !is_string($despues) || trim($antes) === '' || trim($despues) === '') {
        return null;
    }
    return array('accion' => $accion, 'id' => $id, 'objeto_id_antes' => $antes, 'objeto_id' => $despues);
}

/** Convierte una fecha (entero, número en texto o 'Y-m-d H:i:s') a entero; null si no se entiende. */
function opg_objetos_tiempo_entero($t)
{
    if (is_int($t)) {
        return $t;
    }
    if (!is_string($t) || trim($t) === '') {
        return null;
    }
    if (ctype_digit(trim($t))) {
        return (int) trim($t);
    }
    $v = strtotime($t);
    return $v === false ? null : $v;
}

/**
 * Mapa de alias a partir de las filas de la consulta de renombres (Q2: id, tiempo y cabecera, o log completo).
 * Solo cuentan los registros estructurados confirmados de renombre y retirada; el resto de filas se ignora.
 * No lee razón ni staff.
 *
 * Devuelve array(
 *   'por_antes' => clave normalizada del id viejo => lista (por audit_id) de array(id, audit_id, tiempo, objeto_id_antes, objeto_id),
 *   'por_id'    => id interno => lista ordenada de los ids que tuvo el objeto.
 * )
 */
function opg_objetos_alias_construir($filas)
{
    $mapa = array('por_antes' => array(), 'por_id' => array());
    if (!is_array($filas)) {
        return $mapa;
    }
    $entradas = array();
    foreach ($filas as $f) {
        if (!is_array($f) || !isset($f['id'])) {
            continue;
        }
        $texto = isset($f['cabecera']) ? $f['cabecera'] : (isset($f['log']) ? $f['log'] : null);
        $c = opg_objetos_leer_cabecera($texto);
        if ($c === null || opg_objetos_clave_id($c['objeto_id_antes']) === opg_objetos_clave_id($c['objeto_id'])) {
            continue;
        }
        $audit = (int) $f['id'];
        $entradas[$audit] = array('id' => $c['id'], 'audit_id' => $audit, 'tiempo' => isset($f['tiempo']) ? $f['tiempo'] : '',
            'objeto_id_antes' => $c['objeto_id_antes'], 'objeto_id' => $c['objeto_id']);
    }
    ksort($entradas);
    foreach ($entradas as $e) {
        $mapa['por_antes'][opg_objetos_clave_id($e['objeto_id_antes'])][] = $e;
        if (!isset($mapa['por_id'][$e['id']])) {
            $mapa['por_id'][$e['id']] = array($e['objeto_id_antes']);
        }
        $mapa['por_id'][$e['id']][] = $e['objeto_id'];
    }
    return $mapa;
}

/** Máximo de saltos al seguir una cadena de renombres. */
const OPG_OBJETOS_ALIAS_MAX_SALTOS = 20;

/**
 * Sigue la cadena de renombres de un id viejo. $tiempo_ref (fecha del registro antiguo o de la copia) solo se usa
 * cuando un id tiene varias entradas (id reutilizado, QA-12): se elige la de renombre posterior a esa fecha más
 * cercana a ella; sin fecha, o con empate entre destinos distintos, queda sin resolver. Un ciclo o una cadena de
 * más de 20 saltos también queda sin resolver.
 *
 * Devuelve array('estado' => sin_alias|resuelto|ambiguo|ciclo|largo, 'objeto_id' => ?string, 'id_objeto' => ?int, 'saltos' => int).
 * Solo 'resuelto' trae destino.
 */
function opg_objetos_alias_resolver($mapa, $objeto_id, $tiempo_ref = null)
{
    $res = function ($estado, $dest = null, $id = null, $saltos = 0) {
        return array('estado' => $estado, 'objeto_id' => $dest, 'id_objeto' => $id, 'saltos' => $saltos);
    };
    if (!is_array($mapa) || !isset($mapa['por_antes']) || !is_array($mapa['por_antes'])) {
        return $res('sin_alias');
    }
    $actual = opg_objetos_clave_id($objeto_id);
    $ref = opg_objetos_tiempo_entero($tiempo_ref);
    $visitados = array($actual => true);
    $saltos = 0;
    $destino = null;
    $id_destino = null;
    while (true) {
        if (empty($mapa['por_antes'][$actual])) {
            return $saltos === 0 ? $res('sin_alias') : $res('resuelto', $destino, $id_destino, $saltos);
        }
        $entradas = $mapa['por_antes'][$actual];
        if (count($entradas) === 1) {
            $elegida = $entradas[0];
        } else {
            $mejor = array();
            $mejor_t = null;
            foreach ($entradas as $e) {
                $t = opg_objetos_tiempo_entero($e['tiempo']);
                if ($ref === null) {
                    $mejor[] = $e;
                } elseif ($t !== null && $t >= $ref) {
                    if ($mejor_t === null || $t < $mejor_t) {
                        $mejor_t = $t;
                        $mejor = array($e);
                    } elseif ($t === $mejor_t) {
                        $mejor[] = $e;
                    }
                }
            }
            $destinos = array();
            foreach ($mejor as $e) {
                $destinos[opg_objetos_clave_id($e['objeto_id'])] = $e;
            }
            if (count($destinos) !== 1) {
                return $res('ambiguo', null, null, $saltos);
            }
            $elegida = reset($destinos);
        }
        $saltos++;
        if ($saltos > OPG_OBJETOS_ALIAS_MAX_SALTOS) {
            return $res('largo', null, null, $saltos);
        }
        $destino = $elegida['objeto_id'];
        $id_destino = $elegida['id'];
        $siguiente = opg_objetos_clave_id($destino);
        if (isset($visitados[$siguiente])) {
            return $res('ciclo', null, null, $saltos);
        }
        $visitados[$siguiente] = true;
        $t = opg_objetos_tiempo_entero($elegida['tiempo']);
        if ($t !== null) {
            $ref = $t;
        }
        $actual = $siguiente;
    }
}

/**
 * Une un registro antiguo (modelo de opg_objetos_interpretar_antiguo, con 'tiempo' ya puesto por el llamador) con
 * su objeto actual (214-DP 5.2). $filas_actuales: filas de mybb_op_objetos (como Q3: al menos id y objeto_id).
 * Primero el mapa de alias (con la fecha del registro); si no hay alias, las filas con ese objeto_id. Con alias
 * dudoso, o resuelto pero sin fila viva, queda sin objeto (solo staff); no se vuelve al id viejo.
 *
 * Devuelve array('estado' => resuelto|sin_objeto, 'via' => alias|objeto_id|null, 'filas' => lista, 'alias' => estado del alias).
 */
function opg_objetos_resolver_antiguo($modelo, $mapa, $filas_actuales)
{
    $vacio = array('estado' => 'sin_objeto', 'via' => null, 'filas' => array(), 'alias' => 'sin_alias');
    if (!is_array($modelo) || !isset($modelo['objeto_id']) || !is_array($filas_actuales)) {
        return $vacio;
    }
    $tiempo = isset($modelo['tiempo']) ? $modelo['tiempo'] : null;
    $alias = opg_objetos_alias_resolver($mapa, $modelo['objeto_id'], $tiempo);
    $vacio['alias'] = $alias['estado'];
    if ($alias['estado'] === 'sin_alias') {
        $clave = opg_objetos_clave_id($modelo['objeto_id']);
        $via = 'objeto_id';
    } elseif ($alias['estado'] === 'resuelto') {
        $clave = opg_objetos_clave_id($alias['objeto_id']);
        $via = 'alias';
    } else {
        return $vacio;
    }
    $filas = array();
    foreach ($filas_actuales as $f) {
        if (is_array($f) && isset($f['objeto_id']) && opg_objetos_clave_id($f['objeto_id']) === $clave) {
            $filas[] = $f;
        }
    }
    if (!$filas) {
        $vacio['via'] = $via;
        return $vacio;
    }
    return array('estado' => 'resuelto', 'via' => $via, 'filas' => $filas, 'alias' => $alias['estado']);
}

// ── Base de una copia (#46) ───────────────────────────────────────────────────────────────────────

/** Prefijo (id del objeto base) del id de una copia: BASE-uid-n o BASE-n. null si no tiene ese patrón. */
function opg_objetos_copia_prefijo($objeto_id)
{
    $id = trim((string) $objeto_id);
    if (preg_match('/^(.+)-\d+-\d+$/u', $id, $m) === 1 || preg_match('/^(.+)-\d+$/u', $id, $m) === 1) {
        return $m[1];
    }
    return null;
}

/**
 * Objeto base de una copia, siguiendo los renombres (112-GD 5.4.3). El llamador ya sabe que es una copia
 * (custom = 1 en la base: un id como BARCO-2 con custom = 0 no es una copia, QA-26).
 * Si el prefijo existe hoy como objeto de catálogo (custom = 0), gana esa fila; si no, el mapa de alias
 * ($fecha_copia = fecha_creacion de la copia, para ids reutilizados); si no, sin base.
 *
 * Devuelve null si el id no tiene patrón de copia, o array('prefijo', 'base_objeto_id' (?string), 'base_id' (?int),
 * 'via' (catalogo|alias|null)).
 */
function opg_objetos_copia_base($objeto_id, $mapa, $filas_catalogo, $fecha_copia = null)
{
    $prefijo = opg_objetos_copia_prefijo($objeto_id);
    if ($prefijo === null) {
        return null;
    }
    $clave = opg_objetos_clave_id($prefijo);
    if (is_array($filas_catalogo)) {
        foreach ($filas_catalogo as $f) {
            if (is_array($f) && isset($f['objeto_id']) && empty($f['custom']) && opg_objetos_clave_id($f['objeto_id']) === $clave) {
                return array('prefijo' => $prefijo, 'base_objeto_id' => (string) $f['objeto_id'],
                    'base_id' => isset($f['id']) ? (int) $f['id'] : null, 'via' => 'catalogo');
            }
        }
    }
    $alias = opg_objetos_alias_resolver($mapa, $prefijo, $fecha_copia);
    if ($alias['estado'] === 'resuelto') {
        return array('prefijo' => $prefijo, 'base_objeto_id' => $alias['objeto_id'], 'base_id' => $alias['id_objeto'], 'via' => 'alias');
    }
    return array('prefijo' => $prefijo, 'base_objeto_id' => null, 'base_id' => null, 'via' => null);
}
