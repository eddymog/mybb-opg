<?php
/**
 * Catálogo unificado de objetos: reglas puras, parámetros y URL (#54, 215-DP secciones 3 y 5).
 *
 * Partes A (reglas) y B (parámetros y URL) de #54, C (catálogo en memoria) y D (consultas con $db inyectado) de #55.
 * Salvo la parte D, no hay consultas, ni sesión, ni globales de MyBB: solo funciones puras que se prueban sin base
 * de datos. Todo prefijo es `opg_oc_`.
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
 *       negro:       array() MARCADOR INTERNO (rediseño compacto, D-19): señala que el objeto cumple la regla del
 *                    mercado negro. Nunca se pinta, no es filtrable (no está en opg_oc_vias_filtro) y no da origen;
 *                    solo sirve para que un objeto cuya única vía era esa no se confunda con una recompensa.
 *       unica:       array('intercambio' => bool)
 *   origen           string  'unica' | 'material' | 'recompensa' | ''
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

/** Sitio al que pertenecen las imágenes locales (sus URL absolutas se acortan a ruta en el listado ligero, #64). */
const OPG_OC_SITIO = 'https://onepiecegaiden.com';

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
 * tiene la vía 'unica'; si no, pueden sumarse tienda y fabricación, más el marcador interno 'negro' (sin precio).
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
    // vende entre jugadores en el bazar). Solo es un marcador interno: no lleva precio ni se muestra (D-19).
    if (opg_oc_es_valor($g('negro'), '1') && $tier >= 1 && $tier <= 5
        && preg_match('/-\d+$/', (string) $g('objeto_id')) !== 1) {
        $precio = opg_oc_entero($g('negro_berries'));
        if ($precio > 0) {
            $vias['negro'] = array();
        }
    }
    return $vias;
}

/** Origen del objeto (D-1, requisito 4): 'unica', 'material', 'recompensa' o ''. Solo el marcador 'negro' da ''. */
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
        return '';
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
    return array('tienda' => 'Tienda', 'fabricacion' => 'Fabricación', 'ninguna' => 'Sin vía conocida');
}

/** Valores del filtro `origen` (clave => etiqueta). `sin` = sin etiqueta. */
function opg_oc_origenes()
{
    return array('unica' => 'Creación única', 'material' => 'Material de fabricación',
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

    // `pagina` se acepta y se ignora (#64): nunca marca el filtro como inválido; solo se conserva si es un entero corto.
    $p = isset($entrada['pagina']) && is_string($entrada['pagina']) ? trim($entrada['pagina']) : '';
    if ($p !== '' && ctype_digit($p) && strlen($p) <= 6) {
        $f['pagina'] = max(1, (int) $p);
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
 * URL de la página con los filtros $f más los cambios $sobre. Omite los parámetros neutros, `objeto` y `pagina` (#64: sin
 * paginación; `pagina` se acepta al leer pero ya no se emite). $html: con `&amp;` (para href) o con `&` (para pruebas). Orden fijo de parámetros.
 */
function opg_oc_url($f, $sobre = array(), $html = true)
{
    $f = array_merge(is_array($f) ? $f : array(), is_array($sobre) ? $sobre : array());
    $n = opg_oc_neutros();
    $params = array();
    foreach (array('q', 'categoria', 'subcategoria', 'tier_min', 'tier_max', 'rareza', 'via', 'origen', 'oficio',
        'comerciable', 'alcance', 'orden') as $k) {
        if (isset($f[$k]) && (string) $f[$k] !== (string) $n[$k]) {
            $params[$k] = (string) $f[$k];
        }
    }
    $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    if ($query === '') {
        return OPG_OC_URL;
    }
    return OPG_OC_URL . '?' . ($html ? str_replace('&', '&amp;', $query) : $query);
}

// ── C. Catálogo en memoria (#55) ──────────────────────────────────────────────────────────────────
//
// Todo lo de esta parte es puro: recibe filas ya leídas (parte D) y devuelve listas de elementos del catálogo
// (ver CONTRATO arriba). Filtros, recuentos, orden y paginación se hacen aquí, en PHP, sobre unas 1.200 filas.
//
// Dimensiones de filtro (claves de $ignorar y de los recuentos): q (siempre se aplica), categoria, subcategoria,
// tier (tier_min y tier_max juntos), rareza, via, origen, oficio, comerciable, alcance.

/** Dimensiones de filtro que cuentan en los recuentos (la búsqueda `q` no es una dimensión: siempre se aplica). */
function opg_oc_dimensiones()
{
    return array('categoria', 'subcategoria', 'tier', 'rareza', 'via', 'origen', 'oficio', 'comerciable', 'alcance');
}

/**
 * Alias del objeto: los ids que tuvo antes del actual (renombres), según el mapa de opg_objetos_alias_construir.
 * Devuelve una lista de cadenas, sin el id actual. Sin mapa o sin renombres: lista vacía.
 */
function opg_oc_alias_de($id, $objeto_id, $mapa)
{
    $res = array();
    if (!is_array($mapa) || !isset($mapa['por_id'][(int) $id]) || !is_array($mapa['por_id'][(int) $id])) {
        return $res;
    }
    $actual = opg_objetos_clave_id($objeto_id);
    foreach ($mapa['por_id'][(int) $id] as $a) {
        $a = (string) $a;
        if ($a !== '' && opg_objetos_clave_id($a) !== $actual && !in_array($a, $res, true)) {
            $res[] = $a;
        }
    }
    return $res;
}

/**
 * Convierte las filas de Q3 en elementos del catálogo (4.1 paso 1):
 *  - descarta lo que no es de catálogo (misma regla que Q3, por si llegan filas de más);
 *  - con `objeto_id` duplicado (sin distinguir mayúsculas) gana el `id` menor, en el sitio de la primera aparición;
 *  - `pos_sql` es la posición (desde 1) de la fila ganadora en el resultado, si la fila no la trae;
 *  - `coincide`: la columna `oc_coincide` o, con búsqueda, que algún id anterior (alias) contenga `$q` plegado;
 *  - `tuyo`, `cantidad` y `copias` salen del visor (opg_objetos_visor) y de las filas del inventario (`cantidad`).
 * $q es el texto ya saneado de la búsqueda ('' = sin búsqueda: todos coinciden).
 */
function opg_oc_preparar($filas, $q = '', $mapa = null, $visor = null, $inventario = array())
{
    $items = array();
    $slot = array();
    $pos = 0;
    foreach (is_array($filas) ? $filas : array() as $fila) {
        $pos++;
        if (!is_array($fila) || !opg_oc_en_catalogo($fila)) {
            continue;
        }
        if (!isset($fila['pos_sql'])) {
            $fila['pos_sql'] = $pos;
        }
        $item = opg_oc_preparar_item($fila);
        $clave = opg_objetos_clave_id($item['objeto_id']);
        if (isset($slot[$clave])) {
            if ($item['id'] < $items[$slot[$clave]]['id']) {
                $items[$slot[$clave]] = $item;
            }
            continue;
        }
        $slot[$clave] = count($items);
        $items[] = $item;
    }
    $q_plegada = opg_oc_plegar($q);
    $poseidos = is_array($visor) && isset($visor['poseidos']) && is_array($visor['poseidos']) ? $visor['poseidos'] : array();
    $bases = is_array($visor) && isset($visor['copias_base']) && is_array($visor['copias_base']) ? $visor['copias_base'] : array();
    $cantidades = array();
    foreach (is_array($inventario) ? $inventario : array() as $i) {
        if (is_array($i) && empty($i['custom'])) {
            $id = isset($i['id_objeto']) ? (int) $i['id_objeto'] : 0;
            if ($id > 0) {
                $cantidades[$id] = (isset($cantidades[$id]) ? $cantidades[$id] : 0) + max(0, opg_oc_entero(isset($i['cantidad']) ? $i['cantidad'] : 0));
            }
        }
    }
    foreach ($items as $k => $it) {
        if ($q_plegada === '') {
            $items[$k]['coincide'] = true;
        } elseif (!$it['coincide']) {
            foreach (opg_oc_alias_de($it['id'], $it['objeto_id'], $mapa) as $a) {
                if (strpos(opg_oc_plegar($a), $q_plegada) !== false) {
                    $items[$k]['coincide'] = true;
                    break;
                }
            }
        }
        $items[$k]['tuyo'] = isset($poseidos[$it['id']]);
        $items[$k]['cantidad'] = isset($cantidades[$it['id']]) ? $cantidades[$it['id']] : 0;
        $items[$k]['copias'] = isset($bases[$it['id']]) && is_array($bases[$it['id']]) ? count($bases[$it['id']]) : 0;
    }
    return $items;
}

/**
 * Qué dimensiones cumple un elemento con los filtros $f (dimensión => bool). `q` se evalúa con `coincide`.
 * Un valor neutro de filtro siempre cumple. `subcategoria` y `oficio` se comparan plegados (nunca llegan a SQL).
 * "Sin vía conocida" (via=ninguna) es no tener ninguna vía; origen=sin es no tener etiqueta; alcance=mios es tener el
 * objeto o una copia suya (las marcas "Lo tienes" y "Tienes una copia").
 */
function opg_oc_pasa($it, $f)
{
    $n = opg_oc_neutros();
    $v = function ($k) use ($f, $n) {
        return isset($f[$k]) ? (string) $f[$k] : (string) $n[$k];
    };
    $p = array('q' => !empty($it['coincide']));
    $p['categoria'] = $v('categoria') === '' || $it['categoria'] === $v('categoria');
    $p['subcategoria'] = $v('subcategoria') === '' || opg_oc_plegar($it['subcategoria']) === opg_oc_plegar($v('subcategoria'));
    $p['tier'] = ($v('tier_min') === '' || $it['tier'] >= (int) $v('tier_min')) && ($v('tier_max') === '' || $it['tier'] <= (int) $v('tier_max'));
    $p['rareza'] = $v('rareza') === '' || $it['rareza'] === $v('rareza');
    $via = $v('via');
    $p['via'] = $via === '' || ($via === 'ninguna' ? count($it['vias']) === 0 : isset($it['vias'][$via]));
    $origen = $v('origen');
    $p['origen'] = $origen === '' || ($origen === 'sin' ? $it['origen'] === '' : $it['origen'] === $origen);
    $p['oficio'] = $v('oficio') === '' || opg_oc_plegar($it['oficio']) === opg_oc_plegar($v('oficio'));
    $c = $v('comerciable');
    $p['comerciable'] = $c === '' || ($c === 'si' ? $it['intercambiable'] : !$it['intercambiable']);
    $p['alcance'] = $v('alcance') !== 'mios' || $it['tuyo'] || $it['copias'] > 0;
    return $p;
}

/**
 * Elementos que cumplen todos los filtros, en el mismo orden. $ignorar: dimensiones que no se aplican (para los
 * recuentos; ver opg_oc_dimensiones). La búsqueda `q` se aplica siempre.
 */
function opg_oc_filtrar($items, $f, $ignorar = array())
{
    $out = array();
    foreach (is_array($items) ? $items : array() as $it) {
        $ok = true;
        foreach (opg_oc_pasa($it, $f) as $dim => $pasa) {
            if (!$pasa && !in_array($dim, (array) $ignorar, true)) {
                $ok = false;
                break;
            }
        }
        if ($ok) {
            $out[] = $it;
        }
    }
    return $out;
}

/**
 * Recuentos para los filtros (requisito 15): cada dimensión se cuenta sobre la búsqueda y todos los demás filtros,
 * sin el suyo propio. Devuelve:
 *   total        int   elementos que cumplen todo
 *   categoria    clave => n (las seis categorías, con ceros)
 *   subcategoria plegado => array(nombre, n, categorias (lista)): todas las del catálogo (con ceros); `nombre` es el
 *                valor del filtro; `categorias` sirve para agrupar las opciones
 *   tier         entero => n (los tiers que existen, de menor a mayor)
 *   rareza       clave => n; via, origen, comerciable ('si'|'no'), alcance ('todos'|'mios'): todas las claves, con ceros
 *   oficio       plegado => array(nombre, n)
 * Un objeto con varias vías cuenta en cada una. `alcance.todos` es lo que habría sin el filtro de alcance.
 */
function opg_oc_recuentos($items, $f)
{
    $items = is_array($items) ? $items : array();
    $r = array('total' => 0, 'categoria' => array(), 'subcategoria' => array(), 'tier' => array(), 'rareza' => array(),
        'via' => array(), 'origen' => array(), 'oficio' => array(), 'comerciable' => array('si' => 0, 'no' => 0),
        'alcance' => array('todos' => 0, 'mios' => 0));
    foreach (opg_oc_categorias() as $c) {
        $r['categoria'][$c] = 0;
    }
    foreach (array_keys(opg_oc_rarezas()) as $c) {
        $r['rareza'][$c] = 0;
    }
    foreach (array_keys(opg_oc_vias_filtro()) as $c) {
        $r['via'][$c] = 0;
    }
    foreach (array_keys(opg_oc_origenes()) as $c) {
        $r['origen'][$c] = 0;
    }
    $dims = opg_oc_dimensiones();
    foreach ($items as $it) {
        // Se siembran las opciones dinámicas con todo el catálogo, para que las vacías salgan con 0.
        $ps = opg_oc_plegar($it['subcategoria']);
        if ($ps !== '') {
            if (!isset($r['subcategoria'][$ps])) {
                $r['subcategoria'][$ps] = array('nombre' => $it['subcategoria'], 'n' => 0, 'categorias' => array());
            }
            if (!in_array($it['categoria'], $r['subcategoria'][$ps]['categorias'], true)) {
                $r['subcategoria'][$ps]['categorias'][] = $it['categoria'];
            }
        }
        $po = opg_oc_plegar($it['oficio']);
        if ($po !== '' && !isset($r['oficio'][$po])) {
            $r['oficio'][$po] = array('nombre' => $it['oficio'], 'n' => 0);
        }
        if (!isset($r['tier'][$it['tier']])) {
            $r['tier'][$it['tier']] = 0;
        }
    }
    foreach ($items as $it) {
        $p = opg_oc_pasa($it, $f);
        if (!$p['q']) {
            continue;
        }
        $falla = array();
        foreach ($dims as $d) {
            if (!$p[$d]) {
                $falla[] = $d;
            }
        }
        $cuenta = function ($dim) use ($falla) {
            return count($falla) === 0 || (count($falla) === 1 && $falla[0] === $dim);
        };
        $mio = $it['tuyo'] || $it['copias'] > 0;
        if (count($falla) === 0) {
            $r['total']++;
        }
        if ($cuenta('categoria') && isset($r['categoria'][$it['categoria']])) {
            $r['categoria'][$it['categoria']]++;
        }
        if ($cuenta('subcategoria') && ($ps = opg_oc_plegar($it['subcategoria'])) !== '') {
            $r['subcategoria'][$ps]['n']++;
        }
        if ($cuenta('tier')) {
            $r['tier'][$it['tier']]++;
        }
        if ($cuenta('rareza') && isset($r['rareza'][$it['rareza']])) {
            $r['rareza'][$it['rareza']]++;
        }
        if ($cuenta('via')) {
            if (count($it['vias']) === 0) {
                $r['via']['ninguna']++;
            }
            foreach (array_keys($it['vias']) as $v) {
                if (isset($r['via'][$v])) {
                    $r['via'][$v]++;
                }
            }
        }
        if ($cuenta('origen')) {
            $r['origen'][$it['origen'] === '' ? 'sin' : $it['origen']]++;
        }
        if ($cuenta('oficio') && ($po = opg_oc_plegar($it['oficio'])) !== '') {
            $r['oficio'][$po]['n']++;
        }
        if ($cuenta('comerciable')) {
            $r['comerciable'][$it['intercambiable'] ? 'si' : 'no']++;
        }
        if ($cuenta('alcance')) {
            $r['alcance']['todos']++;
            if ($mio) {
                $r['alcance']['mios']++;
            }
        }
    }
    ksort($r['subcategoria']);
    ksort($r['oficio']);
    ksort($r['tier']);
    return $r;
}

/**
 * Ordena (estable, desempate por `id`). Órdenes de opg_oc_ordenes():
 *   categoria  categoría (orden de opg_oc_categorias), subcategoría, tier, nombre
 *   nombre     nombre; tier  tier y nombre
 *   precio_asc / precio_desc  precio de tienda; los que no se venden en tienda van al final en ambos sentidos
 *   recientes  fecha_creacion descendente y luego id descendente (sin fecha, al final)
 * Nombres y subcategorías se comparan plegados. Un orden desconocido se trata como 'categoria'.
 */
function opg_oc_ordenar($items, $orden)
{
    $items = is_array($items) ? array_values($items) : array();
    $cats = array_flip(opg_oc_categorias());
    $dec = array();
    foreach ($items as $it) {
        $dec[] = array('it' => $it, 'n' => opg_oc_plegar($it['nombre']), 's' => opg_oc_plegar($it['subcategoria']),
            'c' => isset($cats[$it['categoria']]) ? $cats[$it['categoria']] : 99,
            'p' => isset($it['vias']['tienda']) ? (int) $it['vias']['tienda']['berries'] : null);
    }
    $cmp = function ($a, $b) {
        return $a < $b ? -1 : ($a > $b ? 1 : 0);
    };
    usort($dec, function ($a, $b) use ($orden, $cmp) {
        $x = $a['it'];
        $y = $b['it'];
        $d = 0;
        switch ($orden) {
            case 'nombre':
                $d = strcmp($a['n'], $b['n']);
                break;
            case 'tier':
                $d = $cmp($x['tier'], $y['tier']) ?: strcmp($a['n'], $b['n']);
                break;
            case 'precio_asc':
            case 'precio_desc':
                if ($a['p'] === null || $b['p'] === null) {
                    $d = $a['p'] === $b['p'] ? 0 : ($a['p'] === null ? 1 : -1);
                } else {
                    $d = $cmp($a['p'], $b['p']);
                    $d = $orden === 'precio_desc' ? -$d : $d;
                }
                $d = $d ?: strcmp($a['n'], $b['n']);
                break;
            case 'recientes':
                if ($x['fecha'] === '' || $y['fecha'] === '') {
                    $d = $x['fecha'] === $y['fecha'] ? 0 : ($x['fecha'] === '' ? 1 : -1);
                } else {
                    $d = strcmp($y['fecha'], $x['fecha']);
                }
                return $d ?: $cmp($y['id'], $x['id']);
            default:
                $d = $cmp($a['c'], $b['c']) ?: strcmp($a['s'], $b['s']) ?: $cmp($x['tier'], $y['tier']) ?: strcmp($a['n'], $b['n']);
        }
        return $d ?: $cmp($x['id'], $y['id']);
    });
    $out = array();
    foreach ($dec as $d) {
        $out[] = $d['it'];
    }
    return $out;
}

/**
 * Página de resultados (todo el resultado en una por defecto) agrupada para pintar (requisito 17). $ordenados es la lista
 * completa ya filtrada y ordenada; la página se recorta al total (opg_objetos_vh_paginar). Devuelve
 *   pag     array(items, pagina, paginas, desde, hasta, total) de opg_objetos_vh_paginar
 *   grupos  lista de grupos, cada uno con: categoria, subcategoria, items, cat_nueva (hay que pintar el título de
 *           categoría antes de este grupo), cat_continuacion (esa categoría empezó en una página anterior: "(continuación)"),
 *           cat_continua (sigue en la página siguiente), cat_total (elementos de la categoría en todo el resultado),
 *           sub_continuacion, sub_continua, sub_total (idem para la subcategoría) y plano (false).
 * Con un orden distinto de 'categoria' hay un único grupo plano (plano true, sin título ni banderas).
 */
function opg_oc_grupos_pagina($ordenados, $pagina, $orden = 'categoria', $por_pagina = null)
{
    $ordenados = is_array($ordenados) ? array_values($ordenados) : array();
    $por_pagina = $por_pagina === null ? max(1, count($ordenados)) : (int) $por_pagina;
    $pag = opg_objetos_vh_paginar($ordenados, $pagina, $por_pagina);
    if ($orden !== 'categoria') {
        $g = array('categoria' => '', 'subcategoria' => '', 'items' => $pag['items'], 'cat_nueva' => false, 'cat_continuacion' => false,
            'cat_continua' => false, 'cat_total' => 0, 'sub_continuacion' => false, 'sub_continua' => false, 'sub_total' => 0, 'plano' => true);
        return array('pag' => $pag, 'grupos' => $pag['items'] ? array($g) : array());
    }
    $ksub = function ($it) {
        return $it['categoria'] . "\0" . opg_oc_plegar($it['subcategoria']);
    };
    $tot_cat = array();
    $tot_sub = array();
    foreach ($ordenados as $it) {
        $tot_cat[$it['categoria']] = (isset($tot_cat[$it['categoria']]) ? $tot_cat[$it['categoria']] : 0) + 1;
        $k = $ksub($it);
        $tot_sub[$k] = (isset($tot_sub[$k]) ? $tot_sub[$k] : 0) + 1;
    }
    $desde0 = ($pag['pagina'] - 1) * $por_pagina;
    $previo = $desde0 > 0 ? $ordenados[$desde0 - 1] : null;
    $siguiente = isset($ordenados[$desde0 + $por_pagina]) ? $ordenados[$desde0 + $por_pagina] : null;
    $grupos = array();
    $ult = null;
    foreach ($pag['items'] as $it) {
        $k = $ksub($it);
        if ($ult === null || $ult['k'] !== $k) {
            $grupos[] = array('k' => $k, 'categoria' => $it['categoria'], 'subcategoria' => $it['subcategoria'], 'items' => array(),
                'cat_nueva' => $ult === null || $ult['cat'] !== $it['categoria'], 'cat_continuacion' => false, 'cat_continua' => false,
                'cat_total' => $tot_cat[$it['categoria']], 'sub_continuacion' => false, 'sub_continua' => false, 'sub_total' => $tot_sub[$k], 'plano' => false);
        }
        $grupos[count($grupos) - 1]['items'][] = $it;
        $ult = array('k' => $k, 'cat' => $it['categoria']);
    }
    if ($grupos) {
        if ($previo !== null && $previo['categoria'] === $grupos[0]['categoria']) {
            $grupos[0]['cat_continuacion'] = true;
            $grupos[0]['sub_continuacion'] = $ksub($previo) === $grupos[0]['k'];
        }
        $n = count($grupos) - 1;
        if ($siguiente !== null && $siguiente['categoria'] === $grupos[$n]['categoria']) {
            $grupos[$n]['cat_continua'] = true;
            $grupos[$n]['sub_continua'] = $ksub($siguiente) === $grupos[$n]['k'];
        }
    }
    foreach ($grupos as $i => $g) {
        unset($grupos[$i]['k']);
    }
    return array('pag' => $pag, 'grupos' => $grupos);
}

/**
 * Todos los elementos del resultado en una sola página (#64, 215 sección 12.2): envoltorio de opg_oc_grupos_pagina sin
 * paginación. Devuelve array(total, grupos) con la misma forma de grupos, y las banderas de continuación siempre false.
 * Con orden por categoría, un grupo por categoría y subcategoría (con cat_total y sub_total); con otro orden, un único
 * grupo plano.
 */
function opg_oc_grupos_todos($ordenados, $orden = 'categoria')
{
    $ordenados = is_array($ordenados) ? array_values($ordenados) : array();
    $gp = opg_oc_grupos_pagina($ordenados, 1, $orden, max(1, count($ordenados)));
    foreach ($gp['grupos'] as $i => $g) {
        foreach (array('cat_continuacion', 'cat_continua', 'sub_continuacion', 'sub_continua') as $k) {
            $gp['grupos'][$i][$k] = false;
        }
    }
    return array('total' => count($ordenados), 'grupos' => $gp['grupos']);
}

/**
 * Dónde está el objeto de `objeto=ID` (requisito 8, 215 sección 6). $resultado: lista filtrada y ordenada;
 * $todos: el catálogo preparado completo; $objeto: texto del parámetro (id actual o anterior); $mapa: alias
 * (opg_objetos_alias_construir); $por_pagina: tamaño de página (null: todo en una sola).
 * Devuelve array(estado, pagina, id, objeto_id, por_alias):
 *   ninguno    no se pidió objeto
 *   en_pagina  está en el resultado: `pagina` es la que lo contiene
 *   oculto     existe pero los filtros lo ocultan (`pagina` null): avisar
 *   no_existe  no hay objeto con ese id ni renombre que lleve a uno (`id` 0)
 * `objeto_id` es el id actual; `por_alias` es true si se llegó por un id anterior.
 */
function opg_oc_localizar($resultado, $todos, $objeto, $mapa, $por_pagina = null)
{
    $res = function ($estado, $pagina = null, $item = null, $alias = false) {
        return array('estado' => $estado, 'pagina' => $pagina, 'id' => $item ? $item['id'] : 0,
            'objeto_id' => $item ? $item['objeto_id'] : '', 'por_alias' => $alias);
    };
    $clave = opg_objetos_clave_id($objeto);
    if ($clave === '') {
        return $res('ninguno');
    }
    $buscar = function ($c) use ($todos) {
        foreach (is_array($todos) ? $todos : array() as $it) {
            if (opg_objetos_clave_id($it['objeto_id']) === $c) {
                return $it;
            }
        }
        return null;
    };
    $item = $buscar($clave);
    $alias = false;
    if ($item === null) {
        $a = opg_objetos_alias_resolver($mapa, $objeto);
        if ($a['estado'] === 'resuelto') {
            $item = $buscar(opg_objetos_clave_id($a['objeto_id']));
            $alias = $item !== null;
        }
    }
    if ($item === null) {
        return $res('no_existe');
    }
    foreach (is_array($resultado) ? array_values($resultado) : array() as $i => $it) {
        if ($it['id'] === $item['id']) {
            return $res('en_pagina', $por_pagina === null ? 1 : intdiv($i, max(1, (int) $por_pagina)) + 1, $item, $alias);
        }
    }
    return $res('oculto', null, $item, $alias);
}

// ── D. Consultas con $db inyectado (#55, 215 sección 4) ───────────────────────────────────────────
//
// Como máximo cinco consultas por visita: Q1 inventario (con sesión), Q3 catálogo ligero (siempre), Q2 renombres
// (con búsqueda, con `objeto=` o con copias sin base en el catálogo), y Q4 detalle y Q5 nombres de la página
// (opg_oc_consultar_pagina). Todas con opg_objetos_vh_leer_filas: si una falla devuelve false y la página muestra
// el estado de error. A SQL solo llegan `q` (escape_string_like), el uid de la sesión y ids enteros.

/** Texto de búsqueda listo para SQL: UTF-8 válido, sin controles ni caracteres de 4 bytes, 120 caracteres como mucho. */
function opg_oc_q_para_sql($q)
{
    $q = (string) $q;
    if ($q === '' || !mb_check_encoding($q, 'UTF-8')) {
        return '';
    }
    $q = (string) preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $q);
    $q = trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $q));
    return rtrim(mb_substr($q, 0, 120, 'UTF-8'));
}

/** Columna calculada `oc_coincide`: `1` sin búsqueda, o los cuatro LIKE (nombre, id, descripción y efecto). */
function opg_oc_sql_coincide($db, $q)
{
    $q = opg_oc_q_para_sql($q);
    if ($q === '') {
        return '1';
    }
    $l = $db->escape_string_like($q);
    return "`nombre` LIKE '%{$l}%' OR `objeto_id` LIKE '%{$l}%' OR `descripcion` LIKE '%{$l}%' OR `efecto` LIKE '%{$l}%'";
}

/**
 * El `WHERE` de la regla del catálogo (`custom = 0`, categoría de la lista blanca, sin excluidos), sin la palabra
 * WHERE. Lo comparten Q3 (el listado) y la consulta de la ficha (#63): así un objeto solo se puede abrir si también se lista.
 */
function opg_oc_sql_condicion_catalogo($db)
{
    $cats = array();
    foreach (opg_oc_categorias() as $c) {
        $cats[] = "'" . $db->escape_string($c) . "'";
    }
    $ex = opg_oc_excluidos();
    $ids = array();
    foreach ($ex['ids'] as $i) {
        $ids[] = "'" . $db->escape_string($i) . "'";
    }
    $cond = "`custom` = 0 AND `categoria` IN (" . implode(',', $cats) . ") AND `objeto_id` NOT IN (" . implode(',', $ids) . ")";
    foreach ($ex['prefijos'] as $p) {
        $cond .= " AND `objeto_id` NOT LIKE '" . $db->escape_string_like($p) . "%'";
    }
    return $cond;
}

/** Q3: catálogo ligero completo (sin textos largos), con la búsqueda resuelta como columna `oc_coincide`. */
function opg_oc_sql_catalogo($db, $q)
{
    // `negro` y `negro_berries` siguen en la consulta: la regla interna del marcador 'negro' (opg_oc_vias) las necesita.
    return 'SELECT `id`, `objeto_id`, `nombre`, `categoria`, `subcategoria`, `tier`, `imagen_id`, `imagen_avatar`, `imagen`, `berries`, '
        . '`exclusivo`, `invisible`, `negro`, `negro_berries`, `oficio`, `nivel`, `comerciable`, `crafteo_usuarios`, `berriesCrafteo`, '
        . '`tiempo_creacion`, `desbloquear`, `fecha_creacion`, (' . opg_oc_sql_coincide($db, $q) . ') AS `oc_coincide` '
        . 'FROM `mybb_op_objetos` WHERE ' . opg_oc_sql_condicion_catalogo($db) . ' ORDER BY `categoria`, `subcategoria`, `tier`, `nombre`, `id`';
}

/** Q1: inventario del visor con el id interno de cada objeto, su `custom`, fecha y cantidad. */
function opg_oc_sql_inventario($uid)
{
    return 'SELECT i.`objeto_id`, i.`cantidad`, o.`id` AS `id_objeto`, o.`custom`, o.`fecha_creacion` FROM `mybb_op_inventario` i '
        . 'LEFT JOIN `mybb_op_objetos` o ON o.`objeto_id` = i.`objeto_id` WHERE i.`uid` = ' . (int) $uid . ' AND i.`cantidad` > 0';
}

/** Q2: cabeceras de renombres y retiradas (no lee la razón ni el staff de la auditoría). */
function opg_oc_sql_renombres($db)
{
    $p = OPG_OBJETOS_CAMBIO_MARCA . '{"v":1,"accion":"';
    $l1 = $db->escape_string_like($p . 'renombrado",');
    $l2 = $db->escape_string_like($p . 'retirada",');
    return "SELECT `id`, `tiempo`, LEFT(`log`, 2000) AS `cabecera` FROM `mybb_op_audit_consola_mod` "
        . "WHERE `log` LIKE '{$l1}%' OR `log` LIKE '{$l2}%' ORDER BY `id` ASC";
}

/** Q4: detalle de los objetos de la página; `fusion_tipo` y `engastes` solo se seleccionan para el staff. */
function opg_oc_sql_detalle($ids, $es_staff)
{
    $enteros = array();
    foreach (is_array($ids) ? $ids : array() as $i) {
        if ((int) $i > 0) {
            $enteros[(int) $i] = true;
        }
    }
    $lista = implode(',', array_slice(array_keys($enteros), 0, 200));
    return 'SELECT `id`, `descripcion`, `efecto`, `dano`, `bloqueo`, `alcance`, `escalado`, `requisitos`, `espacios`, `cantidadMaxima`, `editable`'
        . ($es_staff ? ', `fusion_tipo`, `engastes`' : '') . ' FROM `mybb_op_objetos` WHERE `id` IN (' . ($lista === '' ? '0' : $lista) . ')';
}

/**
 * Lee lo que el catálogo necesita en cada visita (Q1, Q3 y, si hace falta, Q2) y lo deja preparado.
 * $f: filtros (opg_oc_leer_parametros); solo `q` y `objeto` influyen en las consultas. $uid: sesión (0 = sin sesión).
 * Q2 se hace con búsqueda, con `objeto=`, o si el visor tiene copias cuya base no está en el catálogo.
 * Devuelve array(error, items (opg_oc_preparar), mapa (alias), visor, consultas (cuántas se hicieron)).
 * Con error true no hay datos.
 */
function opg_oc_consultar($db, $f, $uid, $es_staff)
{
    $r = array('error' => false, 'items' => array(), 'mapa' => opg_objetos_alias_construir(array()),
        'visor' => opg_objetos_visor(0, false), 'consultas' => 0);
    $fallo = function () use (&$r) {
        $r['error'] = true;
        $r['items'] = array();
        return $r;
    };
    $uid = max(0, (int) $uid);
    $q = opg_oc_q_para_sql(isset($f['q']) ? $f['q'] : '');
    $inv = array();
    if ($uid > 0) {
        $r['consultas']++;
        $inv = opg_objetos_vh_leer_filas($db, opg_oc_sql_inventario($uid));
        if ($inv === false) {
            return $fallo();
        }
    }
    $r['consultas']++;
    $filas = opg_objetos_vh_leer_filas($db, opg_oc_sql_catalogo($db, $q));
    if ($filas === false) {
        return $fallo();
    }
    $en_catalogo = array();
    foreach ($filas as $fila) {
        $en_catalogo[opg_objetos_clave_id($fila['objeto_id'])] = true;
    }
    $necesita_alias = $q !== '' || (isset($f['objeto']) && trim((string) $f['objeto']) !== '');
    foreach ($inv as $i) {
        if (!empty($i['custom']) && ($p = opg_objetos_copia_prefijo($i['objeto_id'])) !== null && !isset($en_catalogo[opg_objetos_clave_id($p)])) {
            $necesita_alias = true;
        }
    }
    $filas_alias = array();
    if ($necesita_alias) {
        $r['consultas']++;
        $filas_alias = opg_objetos_vh_leer_filas($db, opg_oc_sql_renombres($db));
        if ($filas_alias === false) {
            return $fallo();
        }
    }
    $r['mapa'] = opg_objetos_alias_construir($filas_alias);
    $r['visor'] = opg_objetos_visor($uid, $es_staff, $inv, $r['mapa'], $filas);
    $r['items'] = opg_oc_preparar($filas, $q, $r['mapa'], $r['visor'], $inv);
    return $r;
}

/**
 * Q4 y Q5 para los elementos de la página: detalle (por id) y nombres de personaje de las recetas exclusivas.
 * Devuelve array(error, detalle (id => fila), nombres (uid en texto => nombre), consultas). Sin elementos no
 * consulta nada; sin recetas exclusivas no hace Q5.
 */
function opg_oc_consultar_pagina($db, $items_pagina, $es_staff)
{
    $r = array('error' => false, 'detalle' => array(), 'nombres' => array(), 'consultas' => 0);
    $ids = array();
    $uids = array();
    foreach (is_array($items_pagina) ? $items_pagina : array() as $it) {
        $ids[] = $it['id'];
        foreach ($it['uids_receta'] as $u) {
            $uids[] = $u;
        }
    }
    if (!$ids) {
        return $r;
    }
    $r['consultas']++;
    $filas = opg_objetos_vh_leer_filas($db, opg_oc_sql_detalle($ids, $es_staff));
    if ($filas === false) {
        $r['error'] = true;
        return $r;
    }
    foreach ($filas as $fila) {
        $r['detalle'][(int) $fila['id']] = $fila;
    }
    if ($uids) {
        $r['consultas']++;
        $nombres = opg_objetos_vh_consultar_nombres($db, $uids);
        if ($nombres === false) {
            $r['error'] = true;
            $r['detalle'] = array();
            return $r;
        }
        $r['nombres'] = $nombres;
    }
    return $r;
}

// ── E. Kits de fabricación (#61, 215-DP D-8 y D-14) ───────────────────────────────────────────────
//
// Fabricar solo cuesta berries; un kit (categoría Materiales) es opcional, gasta una unidad y abarata coste y tiempo
// un `tier × 10` % (op/crafteo.php). Un kit vale para una receta si su subcategoría coincide, sin tildes ni
// mayúsculas, con el `oficio` del objeto o con su familia (op_crafteo.html, getOficioBaseParaKit).

/**
 * Copia pura del mapa de op/functions/op_functions.php (oficioFamilia). No se puede cargar ese archivo en las pruebas;
 * tests/objetos_catalogo/kits.php compara esta copia con el original para que no se desincronicen.
 */
function opg_oc_familias_oficio()
{
    return array(
        'Artesano' => 'Artesano', 'Herrero' => 'Artesano', 'Modista' => 'Artesano',
        'Médico' => 'Médico', 'Farmacólogo' => 'Médico', 'Doctor' => 'Médico',
        'Navegante' => 'Navegante', 'Cartógrafo' => 'Navegante', 'Timonel' => 'Navegante',
        'Inventor' => 'Inventor', 'Biólogo' => 'Inventor', 'Ingeniero' => 'Inventor',
        'Carpintero' => 'Carpintero', 'Astillero' => 'Carpintero', 'Constructor' => 'Carpintero',
        'Cocinero' => 'Cocinero', 'Chef' => 'Cocinero', 'Aprovisionador' => 'Cocinero',
        'Mercader' => 'Mercader', 'Comerciante' => 'Mercader', 'Contrabandista' => 'Mercader',
        'Investigador' => 'Investigador', 'Periodista' => 'Investigador', 'Arqueólogo' => 'Investigador',
        'Aventurero' => 'Aventurero', 'Cazador' => 'Aventurero', 'Domador' => 'Aventurero',
        'Recolector' => 'Recolector', 'Agreste' => 'Recolector', 'Mayorista' => 'Recolector',
    );
}

/** Familia de un oficio (comparación plegada: "medico" es Médico). Un oficio que no está en el mapa es su propia familia. */
function opg_oc_familia_de($oficio)
{
    $oficio = trim((string) $oficio);
    $clave = opg_oc_plegar($oficio);
    foreach (opg_oc_familias_oficio() as $nombre => $familia) {
        if (opg_oc_plegar($nombre) === $clave) {
            return $familia;
        }
    }
    return $oficio;
}

/** Nombre canónico de un oficio o familia conocidos ('' si no lo es). Sirve para decidir si una subcategoría es un oficio. */
function opg_oc_oficio_conocido($nombre)
{
    $clave = opg_oc_plegar($nombre);
    if ($clave === '') {
        return '';
    }
    foreach (opg_oc_familias_oficio() as $oficio => $familia) {
        if (opg_oc_plegar($oficio) === $clave) {
            return $oficio;
        }
    }
    return '';
}

/** Especialidades de una familia, sin la propia familia (Artesano: Herrero, Modista). */
function opg_oc_especialidades($familia)
{
    $r = array();
    $clave = opg_oc_plegar($familia);
    foreach (opg_oc_familias_oficio() as $oficio => $f) {
        if (opg_oc_plegar($f) === $clave && opg_oc_plegar($oficio) !== $clave) {
            $r[] = $oficio;
        }
    }
    return $r;
}

/** Un kit es un elemento de Materiales cuya subcategoría es un oficio o familia conocidos y cuyo tier es mayor que 0. */
function opg_oc_es_kit($item)
{
    return is_array($item) && isset($item['categoria'], $item['subcategoria'], $item['tier'])
        && $item['categoria'] === 'Materiales' && (int) $item['tier'] > 0
        && opg_oc_oficio_conocido($item['subcategoria']) !== '';
}

/** Subcategorías de kit que hay en el catálogo (plegada => nombre tal cual), a partir de los elementos preparados. */
function opg_oc_kits_existentes($items)
{
    $r = array();
    foreach (is_array($items) ? $items : array() as $it) {
        if (opg_oc_es_kit($it)) {
            $r[opg_oc_plegar($it['subcategoria'])] = $it['subcategoria'];
        }
    }
    return $r;
}

/**
 * Datos de un kit para la ficha: array(oficio (nombre canónico), tier, pct (tier × 10), especialidades) o null si
 * el elemento no es un kit. Las especialidades solo salen si la subcategoría es una familia.
 */
function opg_oc_datos_kit($item)
{
    if (!opg_oc_es_kit($item)) {
        return null;
    }
    $oficio = opg_oc_oficio_conocido($item['subcategoria']);
    $familia = opg_oc_familia_de($oficio);
    $esp = opg_oc_plegar($familia) === opg_oc_plegar($oficio) ? opg_oc_especialidades($familia) : array();
    return array('oficio' => $oficio, 'tier' => (int) $item['tier'], 'pct' => (int) $item['tier'] * 10, 'especialidades' => $esp);
}

/**
 * Kit que sirve a un objeto fabricable: array(familia, subcategoria) o null. `subcategoria` es la subcategoría de kit
 * a la que enlazar (la familia, o el oficio si solo hay kits con ese nombre). $kits: salida de opg_oc_kits_existentes;
 * con null no se comprueba (siempre hay nota y se enlaza a la familia); con un array, sin kits no hay nota.
 */
function opg_oc_kits_para($item, $kits = null)
{
    if (!is_array($item) || !isset($item['vias']['fabricacion'])) {
        return null;
    }
    $oficio = isset($item['vias']['fabricacion']['oficio']) ? trim((string) $item['vias']['fabricacion']['oficio']) : '';
    if ($oficio === '') {
        return null;
    }
    $familia = opg_oc_familia_de($oficio);
    if ($kits === null) {
        return array('familia' => $familia, 'subcategoria' => $familia);
    }
    foreach (array($familia, $oficio) as $sub) {
        if (isset($kits[opg_oc_plegar($sub)])) {
            return array('familia' => $familia, 'subcategoria' => $kits[opg_oc_plegar($sub)]);
        }
    }
    return null;
}

/** Lista "A", "A y B" o "A, B y C". */
function opg_oc_texto_lista($nombres)
{
    $ultimo = array_pop($nombres);
    return $nombres ? implode(', ', $nombres) . ' y ' . $ultimo : (string) $ultimo;
}

/**
 * Textos de los kits, en un solo sitio para ajustarlos (validados por el Game Designer). Devuelve texto plano, sin
 * escapar. Claves: 'titulo_fabricable', 'titulo_kit', 'fabricable' (v: familia), 'kit' (v: oficio, pct, especialidades),
 * 'enlace_fabricable' (v: familia), 'enlace_kit' (v: oficio).
 */
function opg_oc_texto_kits($clave, $v = array())
{
    $g = function ($k) use ($v) {
        return isset($v[$k]) ? $v[$k] : '';
    };
    switch ($clave) {
        case 'titulo_fabricable':
            return 'Kits de fabricación';
        case 'titulo_kit':
            return 'Kit de fabricación';
        case 'fabricable':
            return 'Puedes abaratar su fabricación con un kit de ' . $g('familia')
                . ': reduce el coste y el tiempo un 10 % por cada tier del kit (de T1 a T5, hasta un 50 %). '
                . 'El kit se consume al fabricar y su descuento se acumula con los demás.';
        case 'kit':
            $esp = isset($v['especialidades']) && is_array($v['especialidades']) ? $v['especialidades'] : array();
            $de = $g('oficio') . ($esp ? ' (y de sus especialidades, ' . opg_oc_texto_lista($esp) . ')' : '');
            return 'Con este kit, fabricar objetos de ' . $de . ' cuesta un ' . (int) $g('pct') . ' % menos y tarda un '
                . (int) $g('pct') . ' % menos. Se consume al fabricar y su descuento se acumula con los demás.';
        case 'enlace_fabricable':
            return 'Ver los kits de ' . $g('familia');
        case 'enlace_kit':
            return 'Ver los objetos de ' . $g('oficio');
    }
    return '';
}

// ── F. Ficha bajo demanda (#63, 215 sección 12.3) ─────────────────────────────────────────────────
//
// `GET /op/objetos.php?ficha=<id interno>` devuelve el panel de un objeto. Como máximo seis consultas: inventario del
// visor (con sesión), la ficha (siempre), bases de las copias del visor (solo si tiene copias de otros objetos),
// renombres (solo si alguna base no se resuelve), nombres de las recetas exclusivas y kits (solo si hacen falta).

/** Id interno pedido en `ficha`: entero de 1 a 9 cifras mayor que 0, o null (array, vacío, signo, espacios, no numérico). */
function opg_oc_id_ficha($valor)
{
    if (!is_string($valor) || $valor === '' || strlen($valor) > 9 || !ctype_digit($valor) || (int) $valor <= 0) {
        return null;
    }
    return (int) $valor;
}

/**
 * Consulta de la ficha: columnas explícitas (nunca `SELECT *`), un solo id entero y la misma condición que Q3.
 * `fusion_tipo` y `engastes` solo se seleccionan para el staff.
 */
function opg_oc_sql_ficha($db, $id, $es_staff)
{
    return 'SELECT `id`, `objeto_id`, `nombre`, `categoria`, `subcategoria`, `tier`, `imagen_id`, `imagen_avatar`, `imagen`, `berries`, '
        . '`exclusivo`, `invisible`, `negro`, `negro_berries`, `oficio`, `nivel`, `comerciable`, `crafteo_usuarios`, `berriesCrafteo`, '
        . '`tiempo_creacion`, `desbloquear`, `fecha_creacion`, '
        . '`descripcion`, `efecto`, `dano`, `bloqueo`, `alcance`, `escalado`, `requisitos`, `espacios`, `cantidadMaxima`, `editable`'
        . ($es_staff ? ', `fusion_tipo`, `engastes`' : '')
        . ' FROM `mybb_op_objetos` WHERE `id` = ' . (int) $id . ' AND ' . opg_oc_sql_condicion_catalogo($db) . ' LIMIT 1';
}

/** Objetos base (de catálogo) con esos ids de objeto, para resolver las copias del visor sin cargar el catálogo. */
function opg_oc_sql_bases($db, $prefijos)
{
    $lista = array();
    foreach (array_slice(array_values(array_unique(array_map('strval', is_array($prefijos) ? $prefijos : array()))), 0, 200) as $p) {
        $lista[] = "'" . $db->escape_string($p) . "'";
    }
    return 'SELECT `id`, `objeto_id`, `custom` FROM `mybb_op_objetos` WHERE `objeto_id` IN (' . ($lista ? implode(',', $lista) : "''")
        . ') AND ' . opg_oc_sql_condicion_catalogo($db);
}

/** Subcategorías y tiers de los materiales del catálogo (los kits que existen), sin cargar el catálogo entero. */
function opg_oc_sql_kits($db)
{
    return "SELECT DISTINCT `subcategoria`, `tier` FROM `mybb_op_objetos` WHERE " . opg_oc_sql_condicion_catalogo($db)
        . " AND `categoria` = 'Materiales' AND `tier` > 0";
}

/**
 * Lee y prepara la ficha de un objeto. Devuelve array(estado ('ok', 'no_existe' o 'error'), item (con `detalle`),
 * nombres (uid => nombre), kits (opg_oc_kits_existentes), consultas).
 * Con sesión resuelve "Lo tienes" y "Tienes una copia" como la página: las copias propias se asignan a su objeto base
 * por prefijo (el propio objeto, un objeto del catálogo o, como último recurso, un renombre).
 */
function opg_oc_consultar_ficha($db, $id, $uid, $es_staff)
{
    $r = array('estado' => 'ok', 'item' => null, 'nombres' => array(), 'kits' => array(), 'consultas' => 0);
    $error = function () use (&$r) {
        $r['estado'] = 'error';
        $r['item'] = null;
        return $r;
    };
    $uid = max(0, (int) $uid);
    $es_staff = $uid > 0 && (bool) $es_staff;
    $r['consultas']++;
    $filas = opg_objetos_vh_leer_filas($db, opg_oc_sql_ficha($db, $id, $es_staff));
    if ($filas === false) {
        return $error();
    }
    if (!$filas || (int) $filas[0]['id'] !== (int) $id || !opg_oc_en_catalogo($filas[0])) {
        $r['estado'] = 'no_existe';
        return $r;
    }
    $fila = $filas[0];
    $inv = array();
    $mapa = opg_objetos_alias_construir(array());
    $catalogo = array($fila);
    if ($uid > 0) {
        $r['consultas']++;
        $inv = opg_objetos_vh_leer_filas($db, opg_oc_sql_inventario($uid));
        if ($inv === false) {
            return $error();
        }
        // Prefijos de las copias del visor que no son de este objeto.
        $propio = opg_objetos_clave_id($fila['objeto_id']);
        $ajenos = array();
        foreach ($inv as $i) {
            if (!empty($i['custom']) && ($p = opg_objetos_copia_prefijo($i['objeto_id'])) !== null && opg_objetos_clave_id($p) !== $propio) {
                $ajenos[opg_objetos_clave_id($p)] = $p;
            }
        }
        if ($ajenos) {
            $r['consultas']++;
            $bases = opg_objetos_vh_leer_filas($db, opg_oc_sql_bases($db, array_values($ajenos)));
            if ($bases === false) {
                return $error();
            }
            foreach ($bases as $b) {
                unset($ajenos[opg_objetos_clave_id($b['objeto_id'])]);
                $catalogo[] = $b;
            }
            if ($ajenos) {
                $r['consultas']++;
                $alias = opg_objetos_vh_leer_filas($db, opg_oc_sql_renombres($db));
                if ($alias === false) {
                    return $error();
                }
                $mapa = opg_objetos_alias_construir($alias);
            }
        }
    }
    $visor = opg_objetos_visor($uid, $es_staff, $inv, $mapa, $catalogo);
    $items = opg_oc_preparar(array($fila), '', $mapa, $visor, $inv);
    if (!$items) {
        $r['estado'] = 'no_existe';
        return $r;
    }
    $item = $items[0];
    $detalle = $fila;
    if (!$es_staff) {
        unset($detalle['fusion_tipo'], $detalle['engastes']);
    }
    $item['detalle'] = $detalle;
    $r['item'] = $item;
    if ($item['uids_receta']) {
        $r['consultas']++;
        $nombres = opg_objetos_vh_consultar_nombres($db, $item['uids_receta']);
        if ($nombres === false) {
            return $error();
        }
        $r['nombres'] = $nombres;
    }
    if (opg_oc_kits_para($item, null) !== null) {
        $r['consultas']++;
        $kits = opg_objetos_vh_leer_filas($db, opg_oc_sql_kits($db));
        if ($kits === false) {
            return $error();
        }
        $its = array();
        foreach ($kits as $k) {
            $its[] = opg_oc_preparar_item(array('categoria' => 'Materiales', 'subcategoria' => $k['subcategoria'], 'tier' => $k['tier']));
        }
        $r['kits'] = opg_oc_kits_existentes($its);
    }
    return $r;
}
