<?php
/**
 * Catálogo unificado de objetos: reglas puras, parámetros y URL (#54, 215-DP secciones 3 y 5).
 *
 * Esta es la parte A (reglas) y B (parámetros y URL) de la librería. Las partes C (catálogo en memoria) y D
 * (consultas con $db inyectado) las añaden otras issues al final de este mismo archivo. Aquí no hay consultas, ni
 * sesión, ni globales de MyBB: solo funciones puras que se prueban sin base de datos. Todo prefijo es `opg_oc_`.
 *
 * Reutiliza sin modificar objetos_cambios.php (opg_objetos_clave_id, opg_objetos_cambio_utf8, opg_objetos_hist_uids)
 * y objetos_historial_vista.php (opg_objetos_vh_imagen_segura).
 *
 * CONTRATO (congelado en #54; #55, #56 y #57 dependen de él)
 * ----------------------------------------------------------
 * Fila de entrada: la que devuelve la consulta Q3 de 215 sección 4 (columnas de `mybb_op_objetos`, más la columna
 * calculada `oc_coincide` y, opcionalmente, `pos_sql`, la posición de la fila en el resultado). Todo valor puede
 * llegar como cadena, entero o null. La columna `custom` no se pide en Q3 (la consulta ya filtra `custom = 0`):
 * si la fila no la trae se entiende que es 0.
 *
 * Elemento del catálogo (opg_oc_preparar_item):
 *   id               int     `id` de la fila
 *   objeto_id        string  tal cual está en la base (sin escapar; quien pinta escapa)
 *   nombre           string
 *   categoria        string  forma canónica de opg_oc_categorias() (si no está en la lista, el texto recortado)
 *   subcategoria     string
 *   tier             int
 *   rareza           string  clave de opg_oc_rarezas()
 *   imagen           string  URL segura de `imagen_avatar` o, si no vale, de `imagen`; '' si ninguna vale
 *   berries          int     valor del objeto (columna `berries`)
 *   invisible        bool
 *   fecha            string  `fecha_creacion` tal cual ('' si no hay)
 *   pos_sql          int     posición en el resultado de Q3 (0 si no se informó)
 *   oficio           string  `oficio` recortado ('' si no se fabrica)
 *   intercambiable   bool    opg_oc_es_intercambiable
 *   vias             array   clave => datos; claves posibles 'tienda', 'fabricacion', 'negro', 'unica'
 *                            (vacío = sin vía):
 *       tienda:      array('berries' => int)
 *       fabricacion: array('oficio' => string, 'nivel' => int, 'berries' => int (coste), 'horas' => int|float|null
 *                          (null = no fijado), 'desbloquear' => string, 'uids' => lista de UID (cadenas),
 *                          'exclusiva' => bool (hay UID))
 *       negro:       array('berries' => int|null)   (null = sin precio, 9.999.999)
 *       unica:       array('intercambio' => bool)
 *   origen           string  'unica' | 'material' | 'negro' | 'recompensa' | ''
 *   uids_receta      array   UID de `crafteo_usuarios` (igual que vias.fabricacion.uids, o vacío): solo sirve para
 *                            consultar nombres; NUNCA se pinta
 *   coincide         bool    `oc_coincide` de la fila (true si la fila no la trae)
 *   tuyo             bool    false: lo rellena la parte C con opg_objetos_visor
 *   cantidad         int     0: lo rellena la parte C
 *   copias           int     0: lo rellena la parte C
 *
 * Parámetros (opg_oc_leer_parametros), con su valor neutro:
 *   q ''  categoria ''  subcategoria ''  tier_min ''  tier_max ''  rareza ''  via ''  origen ''  oficio ''
 *   comerciable ''  alcance 'todos'  orden 'categoria'  pagina 1  objeto ''
 * Los valores de texto se guardan como cadena; `pagina` es entero; los tier son '' o cadena de entero.
 */

require_once __DIR__ . '/objetos_historial_vista.php';

/** Dirección base de la página. */
const OPG_OC_URL = '/op/objetos.php';

/** Objetos por página (D-4). */
const OPG_OC_POR_PAGINA = 48;

// ── A. Reglas puras ───────────────────────────────────────────────────────────────────────────────

/**
 * Objetos excluidos a mano del catálogo (D-5, requisito 9): ids exactos y prefijos, en mayúsculas.
 * Se comparan sin distinguir mayúsculas (opg_objetos_clave_id).
 */
function opg_oc_excluidos()
{
    return array('ids' => array('LLST001', 'NEKA'), 'prefijos' => array('CFF010'));
}

/** ¿El id está excluido del catálogo? */
function opg_oc_es_excluido($objeto_id)
{
    $clave = opg_objetos_clave_id($objeto_id);
    $ex = opg_oc_excluidos();
    if (in_array($clave, $ex['ids'], true)) {
        return true;
    }
    foreach ($ex['prefijos'] as $p) {
        if ($p !== '' && strpos($clave, $p) === 0) {
            return true;
        }
    }
    return false;
}

/** Categorías del catálogo (lista blanca) en el orden de hoy. Transportes queda fuera (D-9). */
function opg_oc_categorias()
{
    return array('Consumibles', 'Armas', 'Utensilios', 'Estructuras', 'Materiales', 'Especiales');
}

/** Forma canónica de una categoría (sin distinguir mayúsculas ni espacios en los extremos), o '' si no es del catálogo. */
function opg_oc_categoria_canonica($categoria)
{
    $c = mb_strtolower(trim((string) $categoria), 'UTF-8');
    foreach (opg_oc_categorias() as $canon) {
        if (mb_strtolower($canon, 'UTF-8') === $c) {
            return $canon;
        }
    }
    return '';
}

/** Valor entero de una columna numérica (cadena, entero o null); lo no numérico es 0. */
function opg_oc_entero($v)
{
    if (is_int($v)) {
        return $v;
    }
    if (is_float($v)) {
        return (int) $v;
    }
    $s = trim((string) $v);
    return is_numeric($s) ? (int) $s : 0;
}

/** ¿La columna vale exactamente la cadena esperada? (como el `= '0'` de las consultas). */
function opg_oc_es_valor($v, $esperado)
{
    return trim((string) $v) === (string) $esperado;
}

/** Misma regla que la consulta Q3: `custom = 0`, categoría de la lista blanca y no excluido. */
function opg_oc_en_catalogo($fila)
{
    if (!is_array($fila)) {
        return false;
    }
    if (array_key_exists('custom', $fila) && !opg_oc_es_valor($fila['custom'], '0')) {
        return false;
    }
    if (opg_oc_categoria_canonica(isset($fila['categoria']) ? $fila['categoria'] : '') === '') {
        return false;
    }
    return !opg_oc_es_excluido(isset($fila['objeto_id']) ? $fila['objeto_id'] : '');
}

/** Creación única: el id empieza por un número. */
function opg_oc_es_creacion_unica($objeto_id)
{
    return preg_match('/^[0-9]/', trim((string) $objeto_id)) === 1;
}

/** Regla de `op/intercambio.php:203` (`comerciable` está invertido: 0 = se puede intercambiar). */
function opg_oc_es_intercambiable($fila)
{
    if (!is_array($fila)) {
        return false;
    }
    $comerciable = opg_oc_entero(isset($fila['comerciable']) ? $fila['comerciable'] : 0);
    if ($comerciable >= 1) {
        return false;
    }
    $tier = opg_oc_entero(isset($fila['tier']) ? $fila['tier'] : 0);
    $sub = mb_strtolower(trim((string) (isset($fila['subcategoria']) ? $fila['subcategoria'] : '')), 'UTF-8');
    return $tier <= 5 || $sub === 'akuma no mi';
}

/** Horas de fabricación (`tiempo_creacion` está en horas). Los valores de 999.999 o más (y lo no numérico) son "no fijado": null. */
function opg_oc_horas($valor)
{
    $s = trim((string) $valor);
    if (!is_numeric($s)) {
        return null;
    }
    $h = $s + 0;
    if ($h >= 999999) {
        return null;
    }
    return $h < 0 ? 0 : $h;
}

/**
 * Vías de obtención de una fila (D-11, D-12). Devuelve clave => datos (ver la cabecera). Una creación única solo
 * tiene la vía 'unica'; si no, pueden sumarse tienda, fabricación y mercado negro.
 */
function opg_oc_vias($fila)
{
    $vias = array();
    if (!is_array($fila)) {
        return $vias;
    }
    $g = function ($k) use ($fila) {
        return isset($fila[$k]) ? $fila[$k] : '';
    };
    if (opg_oc_es_creacion_unica($g('objeto_id'))) {
        $vias['unica'] = array('intercambio' => opg_oc_es_intercambiable($fila));
        return $vias;
    }
    $tier = opg_oc_entero($g('tier'));
    if (opg_oc_es_valor($g('exclusivo'), '0') && $tier <= 3) {
        $vias['tienda'] = array('berries' => opg_oc_entero($g('berries')));
    }
    $oficio = trim((string) $g('oficio'));
    if ($oficio !== '') {
        $uids = opg_objetos_hist_uids($g('crafteo_usuarios'));
        $vias['fabricacion'] = array(
            'oficio' => $oficio,
            'nivel' => opg_oc_entero($g('nivel')),
            'berries' => opg_oc_entero($g('berriesCrafteo')),
            'horas' => opg_oc_horas($g('tiempo_creacion')),
            'desbloquear' => trim((string) $g('desbloquear')),
            'uids' => $uids,
            'exclusiva' => count($uids) > 0,
        );
    }
    // Mercado negro: misma regla que op/mercado_negro.php (lineas ~80-100 y ~160-172): negro = '1', tier 1 a 5, el id
    // no termina en -<cifras> (las creaciones unicas ya salieron arriba) y negro_berries > 0 (con 0 el objeto solo se
    // vende entre jugadores en el bazar). 9999999 sigue siendo via negro, sin precio fijado (berries null).
    if (opg_oc_es_valor($g('negro'), '1') && $tier >= 1 && $tier <= 5
        && preg_match('/-\d+$/', (string) $g('objeto_id')) !== 1) {
        $precio = opg_oc_entero($g('negro_berries'));
        if ($precio > 0) {
            $vias['negro'] = array('berries' => $precio >= 9999999 ? null : $precio);
        }
    }
    return $vias;
}

/** Origen del objeto (D-1, requisito 4): 'unica', 'material', 'negro', 'recompensa' o ''. */
function opg_oc_origen($fila, $vias)
{
    if (!is_array($fila)) {
        return '';
    }
    $vias = is_array($vias) ? $vias : array();
    if (opg_oc_es_creacion_unica(isset($fila['objeto_id']) ? $fila['objeto_id'] : '')) {
        return 'unica';
    }
    $cat = opg_oc_categoria_canonica(isset($fila['categoria']) ? $fila['categoria'] : '');
    if ($cat === 'Materiales' && opg_oc_plegar(isset($fila['subcategoria']) ? $fila['subcategoria'] : '') === 'partes') {
        return 'material';
    }
    if (array_keys($vias) === array('negro')) {
        return 'negro';
    }
    if (count($vias) === 0) {
        return 'recompensa';
    }
    return '';
}

/** Claves de rareza (clave => etiqueta), de la más baja a la más alta. */
function opg_oc_rarezas()
{
    return array('gris' => 'Gris', 'verde' => 'Verde', 'azul' => 'Azul', 'morado' => 'Morado', 'dorado' => 'Dorado',
        'arcoiris' => 'Arcoíris', 'naranja' => 'Naranja');
}

/** Clave de rareza de `imagen_id` (112-GD 3.1): 1 a 5 los cinco colores, 6 o más arcoíris, el resto naranja. */
function opg_oc_rareza($imagen_id)
{
    $n = opg_oc_entero($imagen_id);
    $mapa = array(1 => 'gris', 2 => 'verde', 3 => 'azul', 4 => 'morado', 5 => 'dorado');
    if (isset($mapa[$n])) {
        return $mapa[$n];
    }
    return $n >= 6 ? 'arcoiris' : 'naranja';
}

/** Texto plegado para comparar y ordenar: minúsculas, sin tildes, espacios colapsados y sin los de los extremos. */
function opg_oc_plegar($t)
{
    $t = opg_objetos_cambio_utf8($t);
    $t = mb_strtolower($t, 'UTF-8');
    $t = strtr($t, array(
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
        'ñ' => 'n', 'ç' => 'c',
    ));
    $t = preg_replace('/\s+/u', ' ', $t);
    return trim((string) $t);
}

/**
 * Elemento del catálogo en memoria (ver la cabecera). Los campos del visor (`tuyo`, `cantidad`, `copias`) salen en
 * su valor neutro; la parte C los rellena.
 */
function opg_oc_preparar_item($fila)
{
    $fila = is_array($fila) ? $fila : array();
    $g = function ($k) use ($fila) {
        return isset($fila[$k]) ? $fila[$k] : '';
    };
    $categoria = opg_oc_categoria_canonica($g('categoria'));
    if ($categoria === '') {
        $categoria = trim(opg_objetos_cambio_utf8($g('categoria')));
    }
    $imagen = '';
    foreach (array('imagen_avatar', 'imagen') as $k) {
        $segura = opg_objetos_vh_imagen_segura($g($k));
        if ($segura !== '') {
            $imagen = $segura;
            break;
        }
    }
    $vias = opg_oc_vias($fila);
    $uids = isset($vias['fabricacion']) ? $vias['fabricacion']['uids'] : array();
    return array(
        'id' => opg_oc_entero($g('id')),
        'objeto_id' => opg_objetos_cambio_utf8($g('objeto_id')),
        'nombre' => opg_objetos_cambio_utf8($g('nombre')),
        'categoria' => $categoria,
        'subcategoria' => trim(opg_objetos_cambio_utf8($g('subcategoria'))),
        'tier' => opg_oc_entero($g('tier')),
        'rareza' => opg_oc_rareza($g('imagen_id')),
        'imagen' => $imagen,
        'berries' => opg_oc_entero($g('berries')),
        'invisible' => opg_oc_entero($g('invisible')) !== 0,
        'fecha' => trim((string) $g('fecha_creacion')),
        'pos_sql' => opg_oc_entero($g('pos_sql')),
        'oficio' => trim(opg_objetos_cambio_utf8($g('oficio'))),
        'intercambiable' => opg_oc_es_intercambiable($fila),
        'vias' => $vias,
        'origen' => opg_oc_origen($fila, $vias),
        'uids_receta' => $uids,
        'coincide' => !array_key_exists('oc_coincide', $fila) || opg_oc_es_valor($fila['oc_coincide'], '1'),
        'tuyo' => false,
        'cantidad' => 0,
        'copias' => 0,
    );
}

// ── B. Parámetros y URL ───────────────────────────────────────────────────────────────────────────

/** Valores neutros de todos los parámetros (215 sección 3.3). */
function opg_oc_neutros()
{
    return array('q' => '', 'categoria' => '', 'subcategoria' => '', 'tier_min' => '', 'tier_max' => '', 'rareza' => '',
        'via' => '', 'origen' => '', 'oficio' => '', 'comerciable' => '', 'alcance' => 'todos', 'orden' => 'categoria',
        'pagina' => 1, 'objeto' => '');
}

/** Valores del filtro `via` (clave => etiqueta). `ninguna` = sin vía conocida. */
function opg_oc_vias_filtro()
{
    return array('tienda' => 'Tienda', 'fabricacion' => 'Fabricación', 'negro' => 'Mercado negro', 'ninguna' => 'Sin vía conocida');
}

/** Valores del filtro `origen` (clave => etiqueta). `sin` = sin etiqueta. */
function opg_oc_origenes()
{
    return array('unica' => 'Creación única', 'material' => 'Material de fabricación', 'negro' => 'Mercado negro',
        'recompensa' => 'Recompensa o evento', 'sin' => 'Sin etiqueta');
}

/** Valores del filtro `comerciable`. */
function opg_oc_comerciables()
{
    return array('si' => 'Se puede intercambiar', 'no' => 'No se puede intercambiar');
}

/** Órdenes (requisito 16), clave => etiqueta. */
function opg_oc_ordenes()
{
    return array('categoria' => 'Por categoría', 'nombre' => 'Por nombre', 'tier' => 'Por tier',
        'precio_asc' => 'Precio de tienda, de menor a mayor', 'precio_desc' => 'Precio de tienda, de mayor a menor',
        'recientes' => 'Más recientes');
}

/**
 * Lee y valida los parámetros de la URL. $entrada: parámetro => valor crudo (por ejemplo $_GET; un array u objeto
 * cuenta como manipulado). Devuelve array('filtros' => ..., 'invalido' => bool, 'pide_sesion' => bool): un valor
 * que no vale vuelve a su neutro y marca `invalido`; `alcance=mios` sin sesión deja 'todos' y marca `pide_sesion`.
 * Solo `q` puede llegar a SQL (sin controles ni caracteres de 4 bytes, 120 caracteres como mucho); el resto son
 * listas fijas, enteros o texto que nunca se interpola en una consulta. Un rango tier_min > tier_max se descarta
 * entero (ambos neutros, `invalido`).
 */
function opg_oc_leer_parametros($entrada, $con_sesion = false)
{
    $f = opg_oc_neutros();
    $invalido = false;
    $pide_sesion = false;
    $entrada = is_array($entrada) ? $entrada : array();
    $leer = function ($k) use ($entrada, &$invalido) {
        if (!array_key_exists($k, $entrada) || $entrada[$k] === null) {
            return '';
        }
        $v = $entrada[$k];
        if (is_array($v) || is_object($v)) {
            $invalido = true;
            return '';
        }
        return trim((string) $v);
    };
    $lista = function ($k, $permitidos) use ($leer, &$f, &$invalido) {
        $v = $leer($k);
        if ($v === '') {
            return;
        }
        if (in_array($v, $permitidos, true)) {
            $f[$k] = $v;
        } else {
            $invalido = true;
        }
    };
    $forma = function ($k, $max) use ($leer, &$f, &$invalido) {
        $v = $leer($k);
        if ($v === '') {
            return;
        }
        if (!mb_check_encoding($v, 'UTF-8') || preg_match('/[\x00-\x1f\x7f]|[\x{10000}-\x{10FFFF}]/u', $v) === 1
            || mb_strlen($v, 'UTF-8') > $max) {
            $invalido = true;
            return;
        }
        $f[$k] = $v;
    };
    $entero = function ($k, $digitos) use ($leer, &$invalido) {
        $v = $leer($k);
        if ($v === '') {
            return null;
        }
        if (!ctype_digit($v) || strlen($v) > $digitos) {
            $invalido = true;
            return null;
        }
        return (int) $v;
    };

    // q: el único texto que puede llegar a SQL.
    $q = $leer('q');
    if ($q !== '') {
        if (!mb_check_encoding($q, 'UTF-8')) {
            $invalido = true;
        } else {
            $q = (string) preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $q);
            $q = trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $q));
            $f['q'] = rtrim(mb_substr($q, 0, 120, 'UTF-8'));
        }
    }

    $cat = $leer('categoria');
    if ($cat !== '') {
        $canon = opg_oc_categoria_canonica($cat);
        if ($canon === '') {
            $invalido = true;
        } else {
            $f['categoria'] = $canon;
        }
    }
    $forma('subcategoria', 80);
    $forma('oficio', 80);
    $lista('rareza', array_keys(opg_oc_rarezas()));
    $lista('via', array_keys(opg_oc_vias_filtro()));
    $lista('origen', array_keys(opg_oc_origenes()));
    $lista('comerciable', array_keys(opg_oc_comerciables()));
    $lista('orden', array_keys(opg_oc_ordenes()));

    $min = $entero('tier_min', 2);
    $max = $entero('tier_max', 2);
    if ($min !== null && $max !== null && $min > $max) {
        $invalido = true;
    } else {
        $f['tier_min'] = $min === null ? '' : (string) $min;
        $f['tier_max'] = $max === null ? '' : (string) $max;
    }

    $a = $leer('alcance');
    if ($a !== '') {
        if ($a === 'todos') {
            $f['alcance'] = 'todos';
        } elseif ($a === 'mios') {
            if ($con_sesion) {
                $f['alcance'] = 'mios';
            } else {
                $pide_sesion = true;
            }
        } else {
            $invalido = true;
        }
    }

    $p = $entero('pagina', 6);
    if ($p !== null) {
        $f['pagina'] = max(1, $p);
    }
    $forma('objeto', 255);

    return array('filtros' => $f, 'invalido' => $invalido, 'pide_sesion' => $pide_sesion);
}

/** ¿Hay algún filtro o búsqueda que recorte resultados? (el orden, la página y `objeto` no cuentan). */
function opg_oc_hay_filtros($f)
{
    $n = opg_oc_neutros();
    foreach (array('q', 'categoria', 'subcategoria', 'tier_min', 'tier_max', 'rareza', 'via', 'origen', 'oficio', 'comerciable', 'alcance') as $k) {
        if (isset($f[$k]) && (string) $f[$k] !== (string) $n[$k]) {
            return true;
        }
    }
    return false;
}

/**
 * URL de la página con los filtros $f más los cambios $sobre. Omite los parámetros neutros y `objeto`; `pagina` solo
 * va si es mayor que 1. $html: con `&amp;` (para href) o con `&` (para pruebas). Orden fijo de parámetros.
 */
function opg_oc_url($f, $sobre = array(), $html = true)
{
    $f = array_merge(is_array($f) ? $f : array(), is_array($sobre) ? $sobre : array());
    $n = opg_oc_neutros();
    $params = array();
    foreach (array('q', 'categoria', 'subcategoria', 'tier_min', 'tier_max', 'rareza', 'via', 'origen', 'oficio',
        'comerciable', 'alcance', 'orden', 'pagina') as $k) {
        if (isset($f[$k]) && (string) $f[$k] !== (string) $n[$k]) {
            $params[$k] = (string) $f[$k];
        }
    }
    if (isset($params['pagina']) && (int) $params['pagina'] <= 1) {
        unset($params['pagina']);
    }
    $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    if ($query === '') {
        return OPG_OC_URL;
    }
    return OPG_OC_URL . '?' . ($html ? str_replace('&', '&amp;', $query) : $query);
}
