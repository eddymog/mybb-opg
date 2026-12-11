<?php
/**
 * Catálogo unificado de objetos: HTML puro (#56, 215-DP sección 9).
 *
 * Sin base de datos, sin sesión y sin globales de MyBB: cada función recibe datos ya preparados (los elementos de
 * opg_oc_preparar_item() de objetos_catalogo.php) y devuelve HTML escapado. La página (#57) las compone; aquí no
 * está `opg_oc_construir`. El CSS lo escribe la plantilla de #57: este HTML usa las clases `oc-*` de 215 sección 9 y
 * las `ct-*` / `ho-*` que ya usa el historial de objetos. Nunca hay `style=""` en línea.
 *
 * Reutiliza sin modificar objetos_catalogo.php, objetos_cambios.php (etiquetas de campos) y
 * objetos_historial_vista.php (escape, miles, tiempo, imágenes, miniaturas, chips, nombres, opciones y paginación).
 *
 * CONTEXTO DE UNA TARJETA ($ctx, todas las claves opcionales)
 *   es_staff   bool   enlace "Editar" y grupo "Reservado" (fusion_tipo y engastes). Sin él, esos valores no se pintan
 *                     aunque lleguen en el detalle.
 *   con_sesion bool   marcas personales "Lo tienes" y "Tienes una copia" (con los campos tuyo, cantidad y copias del elemento)
 *   abierto    bool   la ficha sale desplegada (`open`), por ejemplo el objeto localizado con `objeto=ID`
 *   destacado  bool   añade la clase `oc-objeto--destacado` (el objeto localizado)
 *   nombres    array  UID => nombre de personaje, para "Quién puede fabricarlo" (nunca se pinta un UID)
 *
 * DETALLE DE UN OBJETO ($item['detalle'], opcional, columnas de la consulta Q4): descripcion, efecto, dano, bloqueo,
 * alcance, escalado, requisitos, espacios, cantidadMaxima, editable y, solo si el visor es staff, fusion_tipo y
 * engastes. Un campo vacío no se pinta.
 *
 * GRUPOS DE LA PÁGINA ($grupos de opg_oc_html_listado_grupos): lista de array(
 *   'categoria' => string, 'categoria_total' => int|null (objetos de la categoría; se pinta "Armas · 126"),
 *   'subcategoria' => string ('' = sin h3), 'items' => elementos del catálogo,
 *   'continuacion' => bool (el grupo viene de la página anterior), 'continua' => bool (sigue en la página siguiente)).
 */

require_once __DIR__ . '/objetos_catalogo.php';

// ── Textos y piezas pequeñas ──────────────────────────────────────────────────────────────────────

/** Rareza válida (clave de opg_oc_rarezas) o 'naranja'. */
function opg_oc_html_clave_rareza($clave)
{
    $r = opg_oc_rarezas();
    return isset($r[$clave]) ? (string) $clave : 'naranja';
}

/** Etiquetas de origen (215 sección 9.5): clave => array(clase, icono, texto). */
function opg_oc_html_origenes_def()
{
    return array(
        'unica' => array('oc-origen--unica', 'fa-wand-magic-sparkles', 'Creación única'),
        'material' => array('oc-origen--material', 'fa-cubes', 'Material de fabricación'),
        'recompensa' => array('oc-origen--recompensa', 'fa-gift', 'Recompensa o evento'),
    );
}

/** Etiqueta de origen (`span.ct-chip`) con icono y texto; '' si el origen no lleva etiqueta. */
function opg_oc_html_origen($origen)
{
    $def = opg_oc_html_origenes_def();
    $origen = (string) $origen;
    if (!isset($def[$origen])) {
        return '';
    }
    return '<span class="ct-chip oc-origen ' . $def[$origen][0] . '"><i class="fa-solid ' . $def[$origen][1] . '" aria-hidden="true"></i> '
        . opg_objetos_vh_h($def[$origen][2]) . '</span>';
}

/** Chip de rareza: punto de color (con borde) y nombre en texto (el color nunca va solo, requisito 42). */
function opg_oc_html_rareza($clave)
{
    $clave = opg_oc_html_clave_rareza($clave);
    $r = opg_oc_rarezas();
    return '<span class="ct-chip oc-rareza"><span class="oc-punto oc-punto--' . $clave . '" aria-hidden="true"></span>'
        . opg_objetos_vh_h($r[$clave]) . '</span>';
}

/** "1.500 B": precio de tienda de la tarjeta; '' si el objeto no se vende en la tienda. */
function opg_oc_html_precio($item)
{
    if (!is_array($item) || !isset($item['vias']['tienda'])) {
        return '';
    }
    return '<span class="ct-chip oc-precio" title="Precio en la tienda"><i class="fa-solid fa-store" aria-hidden="true"></i> '
        . opg_objetos_vh_h(opg_objetos_vh_miles(isset($item['vias']['tienda']['berries']) ? $item['vias']['tienda']['berries'] : 0)) . ' B</span>';
}

/** Marcas personales de la tarjeta (solo con sesión): "Lo tienes" y "Tienes una copia". */
function opg_oc_html_marcas($item, $ctx)
{
    if (empty($ctx['con_sesion']) || !is_array($item)) {
        return '';
    }
    $html = '';
    if (!empty($item['tuyo'])) {
        $html .= opg_objetos_vh_chip_marca('tuyo');
    }
    if (!empty($item['copias'])) {
        $html .= opg_objetos_vh_chip_marca('copia');
    }
    return $html;
}

/** Texto del tiempo de fabricación: `horas` null es "no fijado" (nunca "0 h"); 0 es sin tiempo. */
function opg_oc_html_texto_tiempo($horas)
{
    if ($horas === null) {
        return 'Tiempo de fabricación no fijado';
    }
    if ((float) $horas <= 0) {
        return 'Sin tiempo de fabricación';
    }
    $h = (float) $horas;
    if ($h == floor($h)) {
        return opg_objetos_vh_horas((int) $h);
    }
    return opg_objetos_vh_tiempo((int) round($h * 3600));
}

// ── Cómo conseguirlo ──────────────────────────────────────────────────────────────────────────────

/** Una banda de vía: clase, icono, título y contenido HTML ya escapado. */
function opg_oc_html_banda($clave, $icono, $titulo, $contenido)
{
    return '<div class="oc-via oc-via--' . $clave . '"><span class="oc-via__icono"><i class="fa-solid ' . $icono . '" aria-hidden="true"></i></span>'
        . '<div class="oc-via__texto"><strong class="oc-via__titulo">' . opg_objetos_vh_h($titulo) . '</strong>' . $contenido . '</div></div>';
}

/**
 * Sección "Cómo conseguirlo" (215 sección 9.4): una banda por vía con los textos exactos. $nombres: UID => nombre
 * (solo para las recetas exclusivas). Sin vías, la banda de "no se puede conseguir".
 */
function opg_oc_html_vias($item, $nombres = array(), $ctx = array())
{
    $vias = is_array($item) && isset($item['vias']) && is_array($item['vias']) ? $item['vias'] : array();
    $nombres = is_array($nombres) ? $nombres : array();
    $bandas = '';
    if (isset($vias['unica'])) {
        $txt = '<p>Solo la puede fabricar su creador.</p>';
        if (!empty($vias['unica']['intercambio'])) {
            $txt .= '<p>Se puede conseguir por intercambio.</p>';
        }
        $bandas .= opg_oc_html_banda('unica', 'fa-wand-magic-sparkles', 'Creación única', $txt);
    }
    if (isset($vias['tienda'])) {
        $bandas .= opg_oc_html_banda('tienda', 'fa-store', 'Tienda', '<p>Se vende en la tienda por '
            . opg_objetos_vh_h(opg_objetos_vh_miles(isset($vias['tienda']['berries']) ? $vias['tienda']['berries'] : 0)) . ' berries.</p>');
    }
    if (isset($vias['fabricacion'])) {
        $fa = $vias['fabricacion'];
        $lista = '<ul class="oc-via__lista">';
        $lista .= '<li><span class="oc-via__etiqueta">Oficio</span> ' . opg_objetos_vh_h(isset($fa['oficio']) ? $fa['oficio'] : '') . '</li>';
        $lista .= '<li><span class="oc-via__etiqueta">Nivel de oficio</span> ' . opg_objetos_vh_h(opg_objetos_vh_miles(isset($fa['nivel']) ? $fa['nivel'] : 0)) . '</li>';
        $lista .= '<li><span class="oc-via__etiqueta">Coste de fabricación</span> '
            . opg_objetos_vh_h(opg_objetos_vh_miles(isset($fa['berries']) ? $fa['berries'] : 0)) . ' berries</li>';
        $lista .= '<li><span class="oc-via__etiqueta">Tiempo</span> '
            . opg_objetos_vh_h(array_key_exists('horas', $fa) && $fa['horas'] !== null ? opg_oc_html_texto_tiempo($fa['horas']) : 'No fijado') . '</li>';
        $des = isset($fa['desbloquear']) ? trim((string) $fa['desbloquear']) : '';
        if ($des !== '' && is_numeric($des) && (int) $des > 0) {
            $n = (int) $des;
            $lista .= '<li>Se desbloquea con ' . opg_objetos_vh_h(opg_objetos_vh_miles($n)) . ($n === 1 ? ' punto' : ' puntos') . '</li>';
        }
        $lista .= '</ul>';
        $uids = isset($fa['uids']) && is_array($fa['uids']) ? $fa['uids'] : array();
        if ($uids) {
            $quien = opg_objetos_vh_nombres($uids, $nombres);
        } else {
            $quien = '<p>Cualquier personaje con el oficio y nivel indicados.</p>';
        }
        $bandas .= opg_oc_html_banda('fabricacion', 'fa-hammer', 'Fabricación', $lista
            . '<span class="oc-via__etiqueta">Quién puede fabricarlo</span>' . $quien);
    }
    // La vía 'negro' es un marcador interno: nunca se pinta (D-19).
    if ($bandas === '' && !isset($vias['negro'])) {
        $bandas = opg_oc_html_banda('ninguna', 'fa-circle-question', 'Sin vía conocida',
            '<p>No se puede conseguir por las vías habituales (recompensa o evento).</p>');
    }
    $bandas .= opg_oc_html_kits($item, $ctx);
    if ($bandas === '') {
        return ''; // única vía era el marcador interno 'negro' y sin kits: la sección se omite
    }
    return '<section class="oc-vias" aria-label="Cómo conseguirlo"><span class="oc-ficha__titulo">Cómo conseguirlo</span>' . $bandas . '</section>';
}

/**
 * Banda de kits de fabricación (#61, D-14) o ''. En un objeto fabricable: que un kit abarata su fabricación, con
 * enlace al filtro de esos kits. En un kit: cuánto abarata, con enlace al filtro por oficio. Una subcategoría de
 * Materiales que no es un oficio (Partes) no pinta nada. $ctx['kits']: salida de opg_oc_kits_existentes; sin ella
 * (o si el oficio no tiene kits en el catálogo) un objeto fabricable no pinta la nota. Los textos están en opg_oc_texto_kits().
 */
function opg_oc_html_kits($item, $ctx = array())
{
    $kits = is_array($ctx) && isset($ctx['kits']) && is_array($ctx['kits']) ? $ctx['kits'] : null;
    $enlace = function ($url, $texto) {
        return '<a class="oc-enlace" href="' . $url . '"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> '
            . opg_objetos_vh_h($texto) . '</a>';
    };
    $kit = opg_oc_datos_kit($item);
    if ($kit !== null) {
        // Un enlace por oficio al que sirve el kit: el filtro `oficio` es exacto, así que la familia no recoge a sus especialidades.
        $enlaces = '';
        foreach (array_merge(array($kit['oficio']), $kit['especialidades']) as $of) {
            $enlaces .= $enlace(opg_oc_url(array(), array('oficio' => $of)), opg_oc_texto_kits('enlace_kit', array('oficio' => $of)));
        }
        return opg_oc_html_banda('kit', 'fa-screwdriver-wrench', opg_oc_texto_kits('titulo_kit'),
            '<p>' . opg_objetos_vh_h(opg_oc_texto_kits('kit', $kit)) . '</p>'
            . $enlaces);
    }
    // La nota de un objeto fabricable solo sale cuando la página aporta los kits que hay (así no enlaza a un filtro vacío).
    $para = $kits === null ? null : opg_oc_kits_para($item, $kits);
    if ($para === null) {
        return '';
    }
    return opg_oc_html_banda('kit', 'fa-screwdriver-wrench', opg_oc_texto_kits('titulo_fabricable'),
        '<p>' . opg_objetos_vh_h(opg_oc_texto_kits('fabricable', $para)) . '</p>'
        . $enlace(opg_oc_url(array(), array('categoria' => 'Materiales', 'subcategoria' => $para['subcategoria'])),
            opg_oc_texto_kits('enlace_fabricable', $para)));
}

// ── Datos del objeto ──────────────────────────────────────────────────────────────────────────────

/**
 * Una fila `dl` ya pintada o ''. $html_valor ya está escapado. Una fila vacía no se pinta.
 */
function opg_oc_html_dato($etiqueta, $html_valor, $extra = '')
{
    if (trim((string) $html_valor) === '') {
        return '';
    }
    return '<div class="oc-dato"><dt>' . opg_objetos_vh_h($etiqueta) . $extra . '</dt><dd class="ct-valor">' . $html_valor . '</dd></div>';
}

/** Valor de un campo del detalle: '' si falta o está vacío; si no, el HTML de opg_objetos_vh_valor_html. */
function opg_oc_html_valor_detalle($detalle, $campo, $largo = false)
{
    if (!is_array($detalle) || !isset($detalle[$campo]) || is_array($detalle[$campo])) {
        return '';
    }
    $v = trim((string) $detalle[$campo]);
    if ($v === '') {
        return '';
    }
    return opg_objetos_vh_valor_html($campo, $v, false, $largo);
}

/**
 * "Datos del objeto": grupos de 112-GD con las filas no vacías y sus etiquetas (opg_objetos_cambio_campos). El grupo
 * "Reservado" (fusion_tipo, engastes) solo existe con `es_staff`.
 */
function opg_oc_html_datos($item, $ctx = array())
{
    $campos = opg_objetos_cambio_campos();
    $grupos = opg_objetos_cambio_grupos();
    $es_staff = !empty($ctx['es_staff']);
    $det = is_array($item) && isset($item['detalle']) && is_array($item['detalle']) ? $item['detalle'] : array();
    $e = function ($campo) use ($campos) {
        return opg_objetos_vh_etiqueta($campo, $campos[$campo]['etiqueta']);
    };
    $sino = function ($b) {
        return $b ? 'Sí' : 'No';
    };
    $id = is_array($item) && isset($item['objeto_id']) ? (string) $item['objeto_id'] : '';
    $tier = is_array($item) && isset($item['tier']) ? (int) $item['tier'] : 0;
    $rarezas = opg_oc_rarezas();
    $clave = opg_oc_html_clave_rareza(is_array($item) && isset($item['rareza']) ? $item['rareza'] : '');
    $vende = is_array($item) && isset($item['vias']['tienda']);

    $filas = array();
    $filas['identidad'] = opg_oc_html_dato($e('objeto_id'), opg_objetos_vh_h($id))
        . opg_oc_html_dato($e('categoria'), opg_objetos_vh_h(is_array($item) && isset($item['categoria']) ? $item['categoria'] : ''))
        . opg_oc_html_dato($e('subcategoria'), opg_objetos_vh_h(is_array($item) && isset($item['subcategoria']) ? $item['subcategoria'] : ''))
        . opg_oc_html_dato($e('tier'), opg_objetos_vh_h('Tier ' . $tier))
        . opg_oc_html_dato($e('imagen_id'), opg_objetos_vh_h($rarezas[$clave]));
    $filas['combate'] = opg_oc_html_dato($e('requisitos'), opg_oc_html_valor_detalle($det, 'requisitos', true))
        . opg_oc_html_dato($e('escalado'), opg_oc_html_valor_detalle($det, 'escalado', true))
        . opg_oc_html_dato($e('dano'), opg_oc_html_valor_detalle($det, 'dano'))
        . opg_oc_html_dato($e('efecto'), opg_oc_html_valor_detalle($det, 'efecto', true))
        . opg_oc_html_dato($e('bloqueo'), opg_oc_html_valor_detalle($det, 'bloqueo'))
        . opg_oc_html_dato($e('alcance'), opg_oc_html_valor_detalle($det, 'alcance'));
    $filas['precio'] = opg_oc_html_dato($e('berries'), opg_objetos_vh_h(opg_objetos_vh_miles(is_array($item) && isset($item['berries']) ? $item['berries'] : 0)))
        . opg_oc_html_dato($e('comerciable'), opg_objetos_vh_h($sino(is_array($item) && !empty($item['intercambiable']))))
        . opg_oc_html_dato($e('exclusivo'), opg_objetos_vh_h($sino($vende)));
    $filas['inventario'] = opg_oc_html_dato($e('espacios'), opg_oc_html_valor_detalle($det, 'espacios'))
        . opg_oc_html_dato($e('cantidadMaxima'), opg_oc_html_valor_detalle($det, 'cantidadMaxima'));
    $filas['presentacion'] = opg_oc_html_dato($e('editable'), opg_oc_html_valor_detalle($det, 'editable'));
    $filas['reservado'] = '';
    if ($es_staff) {
        $filas['reservado'] = opg_oc_html_dato($e('fusion_tipo'), opg_oc_html_valor_detalle($det, 'fusion_tipo'), ' ' . opg_objetos_vh_chip_staff())
            . opg_oc_html_dato($e('engastes'), opg_oc_html_valor_detalle($det, 'engastes'), ' ' . opg_objetos_vh_chip_staff());
    }
    $html = '';
    foreach (array('identidad', 'combate', 'precio', 'inventario', 'presentacion', 'reservado') as $g) {
        if ($filas[$g] === '') {
            continue;
        }
        $html .= '<div class="oc-grupo oc-grupo--' . $g . '"><span class="oc-grupo__titulo">' . opg_objetos_vh_h($grupos[$g]) . '</span>'
            . '<dl class="oc-datos">' . $filas[$g] . '</dl></div>';
    }
    return '<section class="oc-datos-seccion" aria-label="Datos del objeto"><span class="oc-ficha__titulo">Datos del objeto</span>' . $html . '</section>';
}

// ── Ficha y tarjeta ───────────────────────────────────────────────────────────────────────────────

/** Enlace "Ver historial" de un objeto (`/op/historial_objetos.php?q=ID&periodo=todo`). */
function opg_oc_html_url_historial($objeto_id)
{
    return '/op/historial_objetos.php?q=' . rawurlencode((string) $objeto_id) . '&amp;periodo=todo';
}

/** Avisos personales de la ficha (solo con sesión): "Lo tienes en tu inventario (N copias)." y "Tienes una copia de este objeto.". */
function opg_oc_html_avisos($item, $ctx)
{
    if (empty($ctx['con_sesion']) || !is_array($item)) {
        return '';
    }
    $html = '';
    if (!empty($item['tuyo'])) {
        $n = isset($item['cantidad']) ? (int) $item['cantidad'] : 0;
        $cuantas = $n > 0 ? ' (' . opg_objetos_vh_miles($n) . ($n === 1 ? ' copia' : ' copias') . ')' : '';
        $html .= '<p class="ho-nota ho-nota--copia"><i class="fa-solid fa-check" aria-hidden="true"></i> Lo tienes en tu inventario' . $cuantas . '.</p>';
    }
    if (!empty($item['copias'])) {
        $html .= '<p class="ho-nota ho-nota--copia"><i class="fa-solid fa-clone" aria-hidden="true"></i> Tienes una copia de este objeto.</p>';
    }
    return $html;
}

/** Cuerpo desplegable `div.oc-ficha`: descripción, "Cómo conseguirlo", "Datos del objeto", avisos y pie. */
function opg_oc_html_ficha($item, $ctx = array())
{
    $ctx = is_array($ctx) ? $ctx : array();
    $id = is_array($item) && isset($item['objeto_id']) ? (string) $item['objeto_id'] : '';
    $det = is_array($item) && isset($item['detalle']) && is_array($item['detalle']) ? $item['detalle'] : array();
    $desc = opg_oc_html_valor_detalle($det, 'descripcion', true);
    $html = '<div class="oc-ficha">';
    if ($desc !== '') {
        $html .= '<div class="ct-valor oc-descripcion">' . $desc . '</div>';
    }
    $html .= '<div class="oc-ficha__columnas">' . opg_oc_html_vias($item, isset($ctx['nombres']) ? $ctx['nombres'] : array(), $ctx)
        . opg_oc_html_datos($item, $ctx) . '</div>';
    $html .= opg_oc_html_avisos($item, $ctx);
    $pie = '<a class="ct-btn ct-btn--secundario oc-enlace" href="' . opg_oc_html_url_historial($id)
        . '"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Ver historial</a>';
    if (!empty($ctx['es_staff']) && $id !== '') {
        $pie .= '<a class="ct-btn ct-btn--secundario oc-enlace" href="/op/staff/objetos_modificar.php?objeto_id=' . opg_objetos_vh_h(rawurlencode($id))
            . '"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Editar</a>';
    }
    return $html . '<div class="oc-ficha__pie">' . $pie . '</div></div>';
}

/**
 * Insignia de 16 px (`i.oc-marca`) con icono, `title` y `aria-label` (la información nunca va solo en el color). Es un
 * `<i role="img">` directo (sin envoltorio) para que las 1.191 tarjetas pesen lo menos posible.
 */
function opg_oc_html_marca_icono($clase, $icono, $texto)
{
    $t = opg_objetos_vh_h($texto);
    return '<i class="oc-marca ' . $clase . ' fa-solid ' . $icono . '" role="img" title="' . $t . '" aria-label="' . $t . '"></i>';
}

/**
 * Insignias de la tarjeta ligera: el origen va como hijo directo del enlace (arriba a la derecha) y, dentro de
 * `span.oc-marcas` (arriba a la izquierda), las marcas personales ("Lo tienes", "Tienes una copia", solo con sesión) y el
 * ojo tachado de un objeto invisible (solo staff).
 */
function opg_oc_html_insignias($item, $ctx)
{
    $html = '';
    $def = opg_oc_html_origenes_def();
    $origen = isset($item['origen']) ? (string) $item['origen'] : '';
    if (isset($def[$origen])) {
        $html .= opg_oc_html_marca_icono('oc-marca--' . $origen, $def[$origen][1], $def[$origen][2]);
    }
    $izq = '';
    if (!empty($ctx['con_sesion'])) {
        if (!empty($item['tuyo'])) {
            $izq .= opg_oc_html_marca_icono('oc-marca--tuyo', 'fa-check', 'Lo tienes');
        }
        if (!empty($item['copias'])) {
            $izq .= opg_oc_html_marca_icono('oc-marca--copia', 'fa-clone', 'Tienes una copia');
        }
    }
    if (!empty($ctx['es_staff']) && !empty($item['invisible'])) {
        $izq .= opg_oc_html_marca_icono('oc-marca--invisible', 'fa-eye-slash', 'Objeto invisible (solo staff)');
    }
    return $html . ($izq !== '' ? '<span class="oc-marcas">' . $izq . '</span>' : '');
}

/**
 * Miniatura de la tarjeta ligera: `img` de 56 px directa (sin envoltorio ni clase) o, sin imagen segura, el icono de la
 * categoría (`i.oc-miniatura`). Una imagen del propio sitio ($ctx['sitio'], por defecto OPG_OC_SITIO) va como ruta
 * relativa para ahorrar unos 26 bytes por objeto.
 */
function opg_oc_html_miniatura_ligera($url, $categoria, $ctx = array())
{
    $src = opg_objetos_vh_imagen_segura($url);
    if ($src === '') {
        return '<i class="oc-miniatura fa-solid ' . opg_objetos_vh_icono_categoria($categoria) . '" aria-hidden="true"></i>';
    }
    $sitio = isset($ctx['sitio']) ? (string) $ctx['sitio'] : OPG_OC_SITIO;
    if ($sitio !== '' && strncasecmp($src, $sitio . '/', strlen($sitio) + 1) === 0) {
        $src = substr($src, strlen($sitio));
    }
    return '<img src="' . opg_objetos_vh_h($src) . '" alt="" width="56" height="56" loading="lazy" decoding="async">';
}

/** Sitio para acortar imágenes: `$bburl` sin barra final si es una URL http o https válida; si no, OPG_OC_SITIO. */
function opg_oc_sitio($bburl)
{
    $u = rtrim(trim((string) $bburl), '/');
    if ($u !== '' && preg_match('#^https?://[A-Za-z0-9.-]+(:[0-9]{1,5})?(/[A-Za-z0-9._~/-]*)?$#', $u)) {
        return $u;
    }
    return OPG_OC_SITIO;
}

/** Enlace de un objeto: conserva los filtros y apunta a `?objeto=ID#ID`. $ctx['url_base'] (opcional) es opg_oc_url($f). */
function opg_oc_html_url_objeto($id, $ctx = array())
{
    $base = isset($ctx['url_base']) ? (string) $ctx['url_base'] : OPG_OC_URL;
    $id = trim((string) $id);
    if ($id === '') {
        return $base; // sin id válido: la misma lista, sin `objeto` ni fragmento
    }
    return $base . (strpos($base, '?') === false ? '?' : '&amp;') . 'objeto=' . opg_objetos_vh_h(rawurlencode((string) $id))
        . '#' . opg_objetos_vh_h(rawurlencode((string) $id));
}

/**
 * Tarjeta ligera del listado (215 sección 12.2): `li.oc-item > a.oc-icono.oc-icono--RAREZA#ID[data-id]` con la
 * miniatura de 56 px, `span.oc-nombre`, `span.oc-sr` ("Rareza X, Tier N") y las insignias. La franja de rareza la pinta
 * el CSS (`a.oc-icono::after` con el color de `oc-icono--RAREZA`), sin elemento propio. Nunca usa
 * `.item-outer`, `.tooltip` ni `.tooltiptext` (las captura el manejador global de headerinclude). Si es el objeto de
 * `$ctx['objeto_abierto']` (el elemento con su `detalle`), el icono sale destacado y con `aria-expanded="true"`, y
 * justo después va `li.oc-ficha-fila` con el panel completo.
 */
function opg_oc_html_objeto($item, $ctx = array())
{
    $ctx = is_array($ctx) ? $ctx : array();
    if (!is_array($item)) {
        return '';
    }
    $id = isset($item['objeto_id']) ? trim((string) $item['objeto_id']) : '';
    $rareza = opg_oc_html_clave_rareza(isset($item['rareza']) ? $item['rareza'] : '');
    $rar = opg_oc_rarezas();
    $cat = isset($item['categoria']) ? (string) $item['categoria'] : '';
    $nombre = isset($item['nombre']) ? (string) $item['nombre'] : '';
    $abierto = isset($ctx['objeto_abierto']) && is_array($ctx['objeto_abierto']) && isset($ctx['objeto_abierto']['id'])
        && isset($item['id']) && (int) $ctx['objeto_abierto']['id'] === (int) $item['id'];
    $tier = (int) (isset($item['tier']) ? $item['tier'] : 0);
    $enlace = '<a class="oc-icono oc-icono--' . $rareza . ($abierto ? ' oc-icono--destacado' : '') . '"'
        . ($id !== '' ? ' id="' . opg_objetos_vh_h($id) . '"' : '') . ' data-id="' . (int) (isset($item['id']) ? $item['id'] : 0) . '"'
        . ' href="' . opg_oc_html_url_objeto($id, $ctx) . '"' . ($abierto ? ' aria-expanded="true"' : '') . '>'
        . opg_oc_html_miniatura_ligera(isset($item['imagen']) ? $item['imagen'] : '', $cat, $ctx)
        . '<span class="oc-nombre">' . opg_objetos_vh_h($nombre) . '</span>'
        . '<span class="oc-sr">' . opg_objetos_vh_h('Rareza ' . $rar[$rareza] . ', Tier ' . $tier) . '</span>'
        . opg_oc_html_insignias($item, $ctx) . '</a>';
    $html = '<li class="oc-item">' . $enlace . '</li>';
    if ($abierto) {
        $cierre = isset($ctx['url_base']) ? (string) $ctx['url_base'] : OPG_OC_URL;
        $html .= '<li class="oc-ficha-fila">' . opg_oc_html_panel($ctx['objeto_abierto'], $ctx)
            . '<div class="oc-cierre-ficha"><a href="' . $cierre . '"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Cerrar ficha</a></div></li>';
    }
    return $html;
}

/** Cuadrícula `ul.oc-grid` de tarjetas. Sin elementos, ''. */
function opg_oc_html_grid($items, $ctx = array())
{
    $li = '';
    foreach (is_array($items) ? $items : array() as $it) {
        $li .= opg_oc_html_objeto($it, $ctx);
    }
    return $li === '' ? '' : '<ul class="oc-grid">' . $li . '</ul>';
}

/** Listado plano (órdenes distintos de "por categoría"): una sola cuadrícula, sin encabezados. */
function opg_oc_html_listado_plano($items, $ctx = array())
{
    return '<section class="oc-listado" aria-label="Objetos del catálogo">' . opg_oc_html_grid($items, $ctx) . '</section>';
}

/**
 * Listado agrupado por categoría y subcategoría: `h2.oc-categoria` ("Armas · 126"), `h3.oc-subcategoria`
 * ("Espadas · 40") y una cuadrícula por grupo. Sin paginación no hay continuaciones.
 */
function opg_oc_html_listado_grupos($grupos, $ctx = array())
{
    $html = '';
    $ultima = null;
    foreach (is_array($grupos) ? $grupos : array() as $g) {
        if (!is_array($g)) {
            continue;
        }
        $cat = isset($g['categoria']) ? (string) $g['categoria'] : '';
        $sub = isset($g['subcategoria']) ? trim((string) $g['subcategoria']) : '';
        if ($cat !== $ultima) {
            $texto = $cat;
            if (isset($g['categoria_total']) && $g['categoria_total'] !== null) {
                $texto .= ' · ' . opg_objetos_vh_miles($g['categoria_total']);
            }
            $html .= '<h2 class="oc-categoria">' . opg_objetos_vh_h($texto) . '</h2>';
            $ultima = $cat;
        }
        if ($sub !== '') {
            $texto = $sub;
            if (isset($g['subcategoria_total']) && $g['subcategoria_total'] !== null) {
                $texto .= ' · ' . opg_objetos_vh_miles($g['subcategoria_total']);
            }
            $html .= '<h3 class="oc-subcategoria">' . opg_objetos_vh_h($texto) . '</h3>';
        }
        $html .= opg_oc_html_grid(isset($g['items']) ? $g['items'] : array(), $ctx);
    }
    return '<section class="oc-listado" aria-label="Objetos del catálogo">' . $html . '</section>';
}

// ── Controles del formulario ──────────────────────────────────────────────────────────────────────

/**
 * `<option>`s con recuento. $lista: valor => array('etiqueta' => texto, 'n' => int|null). Con n = 0 y sin ser la
 * opción elegida, la opción sale `disabled`. Un valor elegido que no está en la lista se añade (no se pierde).
 */
function opg_oc_html_select_opciones($lista, $elegido, $primera = null)
{
    $elegido = (string) $elegido;
    $html = $primera !== null ? '<option value="">' . opg_objetos_vh_h($primera) . '</option>' : '';
    $visto = false;
    foreach (is_array($lista) ? $lista : array() as $valor => $d) {
        $valor = (string) $valor;
        $et = is_array($d) && isset($d['etiqueta']) ? (string) $d['etiqueta'] : (is_array($d) ? $valor : (string) $d);
        $n = is_array($d) && isset($d['n']) && $d['n'] !== null ? (int) $d['n'] : null;
        $sel = $elegido !== '' && $valor === $elegido;
        $visto = $visto || $sel;
        $texto = $n === null ? $et : $et . ' (' . opg_objetos_vh_miles($n) . ')';
        $html .= '<option value="' . opg_objetos_vh_h($valor) . '"' . ($sel ? ' selected' : '') . ($n === 0 && !$sel ? ' disabled' : '') . '>'
            . opg_objetos_vh_h($texto) . '</option>';
    }
    if ($elegido !== '' && !$visto) {
        $html .= '<option value="' . opg_objetos_vh_h($elegido) . '" selected>' . opg_objetos_vh_h($elegido) . '</option>';
    }
    return $html;
}

/** Lista para opg_oc_html_select_opciones a partir de etiquetas fijas y recuentos (clave => n; sin recuento: sin cifra). */
function opg_oc_html_lista_fija($etiquetas, $recuentos)
{
    $lista = array();
    foreach ($etiquetas as $k => $et) {
        $lista[$k] = array('etiqueta' => $et, 'n' => is_array($recuentos) && isset($recuentos[$k]) ? (int) $recuentos[$k] : (is_array($recuentos) ? 0 : null));
    }
    return $lista;
}

/** Opciones de categoría con recuento ("Armas (126)"). $recuentos: categoría => n. */
function opg_oc_html_opciones_categoria($recuentos, $elegido)
{
    $et = array();
    foreach (opg_oc_categorias() as $c) {
        $et[$c] = $c;
    }
    return opg_oc_html_select_opciones(opg_oc_html_lista_fija($et, $recuentos), $elegido, 'Todas las categorías');
}

/** Opciones de orden. */
function opg_oc_html_opciones_orden($elegido)
{
    return opg_objetos_vh_html_opciones(opg_oc_ordenes(), $elegido);
}

/** Subcategorías por categoría (`optgroup`). $grupos: categoría => (subcategoría => n|null). Con n = 0, deshabilitada. */
function opg_oc_html_opciones_subcategoria($grupos, $elegido)
{
    $elegido = (string) $elegido;
    $html = '<option value="">Todas las subcategorías</option>';
    $visto = false;
    foreach (is_array($grupos) ? $grupos : array() as $cat => $subs) {
        $html .= '<optgroup label="' . opg_objetos_vh_h($cat) . '">';
        foreach (is_array($subs) ? $subs : array() as $sub => $n) {
            if (is_int($sub) && !is_int($n) && !is_null($n)) {
                $sub = $n;
                $n = null;
            }
            $sub = (string) $sub;
            $sel = $elegido !== '' && opg_oc_plegar($sub) === opg_oc_plegar($elegido);
            $visto = $visto || $sel;
            $texto = $n === null ? $sub : $sub . ' (' . opg_objetos_vh_miles($n) . ')';
            $html .= '<option value="' . opg_objetos_vh_h($sub) . '"' . ($sel ? ' selected' : '') . ((int) $n === 0 && $n !== null && !$sel ? ' disabled' : '')
                . '>' . opg_objetos_vh_h($texto) . '</option>';
        }
        $html .= '</optgroup>';
    }
    if ($elegido !== '' && !$visto) {
        $html .= '<option value="' . opg_objetos_vh_h($elegido) . '" selected>' . opg_objetos_vh_h($elegido) . '</option>';
    }
    return $html;
}

/** Opciones de tier (desde o hasta). $tiers: lista de enteros. $primera: "Cualquiera" o similar. */
function opg_oc_html_opciones_tier($tiers, $elegido, $primera)
{
    $lista = array();
    foreach (is_array($tiers) ? $tiers : array() as $t) {
        $lista[(string) (int) $t] = array('etiqueta' => 'Tier ' . (int) $t, 'n' => null);
    }
    return opg_oc_html_select_opciones($lista, $elegido, $primera);
}

/** Opciones de rareza con recuento. $recuentos: clave de rareza => n. */
function opg_oc_html_opciones_rareza($recuentos, $elegido)
{
    return opg_oc_html_select_opciones(opg_oc_html_lista_fija(opg_oc_rarezas(), $recuentos), $elegido, 'Todas las rarezas');
}

/** Opciones de vía de obtención con recuento. */
function opg_oc_html_opciones_via($recuentos, $elegido)
{
    return opg_oc_html_select_opciones(opg_oc_html_lista_fija(opg_oc_vias_filtro(), $recuentos), $elegido, 'Cualquier vía');
}

/**
 * Opciones del `select` de origen (#64): Todos y las cuatro de opg_oc_origenes, con recuento (las vacías `disabled`).
 * $recuentos: clave (unica, material, recompensa, sin) => n, o null (sin cifras, como antes de las consultas).
 */
function opg_oc_html_opciones_origen($recuentos, $elegido)
{
    return opg_oc_html_select_opciones(opg_oc_html_lista_fija(opg_oc_origenes(), $recuentos), $elegido, 'Todos');
}

/** Opciones de oficio. $oficios: nombre => n|null. */
function opg_oc_html_opciones_oficio($oficios, $elegido)
{
    $lista = array();
    foreach (is_array($oficios) ? $oficios : array() as $o => $n) {
        $lista[(string) $o] = array('etiqueta' => (string) $o, 'n' => $n === null ? null : (int) $n);
    }
    return opg_oc_html_select_opciones($lista, $elegido, 'Cualquier oficio');
}

/** Opciones de "Se puede intercambiar" con recuento. */
function opg_oc_html_opciones_comerciable($recuentos, $elegido)
{
    return opg_oc_html_select_opciones(opg_oc_html_lista_fija(opg_oc_comerciables(), $recuentos), $elegido, 'Indiferente');
}

/** Campo "Relación con mi personaje" (solo con sesión; sin ella, ''). */
function opg_oc_html_campo_alcance($f, $con_sesion)
{
    if (!$con_sesion) {
        return '';
    }
    $alcance = is_array($f) && isset($f['alcance']) ? $f['alcance'] : 'todos';
    return '<div class="ct-campo"><label for="oc-alcance">Relación con mi personaje</label><select id="oc-alcance" name="alcance">'
        . opg_objetos_vh_html_opciones(array('todos' => 'Todos los objetos', 'mios' => 'Mis objetos'), $alcance)
        . '</select></div>';
}

/** ' open' si algún filtro avanzado está activo (subcategoría, tier, rareza, vía, oficio, comerciable o alcance). */
function opg_oc_html_avanzados_open($f)
{
    $n = opg_oc_neutros();
    foreach (array('subcategoria', 'tier_min', 'tier_max', 'rareza', 'via', 'oficio', 'comerciable', 'alcance') as $k) {
        if (isset($f[$k]) && (string) $f[$k] !== (string) $n[$k]) {
            return ' open';
        }
    }
    return '';
}

/**
 * Chips de origen (`nav.ho-chips`). $recuentos: 'todos', 'unica', 'material', 'recompensa', 'sin' => n. Cada
 * chip es el enlace que da el resultado (conserva los demás filtros, página 1); activo con `aria-current`; con 0 y sin
 * estar activo, sin enlace y con `aria-disabled`.
 */
function opg_oc_html_chips_origen($recuentos, $f)
{
    $def = array(
        array('todos', '', 'Todos', 'fa-layer-group', 'todos'),
        array('unica', 'unica', 'Creación única', 'fa-wand-magic-sparkles', 'unica'),
        array('material', 'material', 'Material de fabricación', 'fa-cubes', 'material'),
        array('recompensa', 'recompensa', 'Recompensa o evento', 'fa-gift', 'recompensa'),
        array('sin', 'sin', 'Sin etiqueta', 'fa-tag', 'sin'),
    );
    $actual = is_array($f) && isset($f['origen']) ? (string) $f['origen'] : '';
    $html = '<nav class="ho-chips" aria-label="Filtrar por origen"><span class="ho-chips__titulo">Origen</span>';
    foreach ($def as $d) {
        $n = is_array($recuentos) && isset($recuentos[$d[0]]) ? (int) $recuentos[$d[0]] : 0;
        $activo = $actual === $d[1];
        $interior = '<span class="ho-insignia oc-insignia oc-insignia--' . $d[4] . '"><i class="fa-solid ' . $d[3] . '" aria-hidden="true"></i></span>'
            . opg_objetos_vh_h($d[2]) . ' <span class="ho-chip-accion__n">' . opg_objetos_vh_miles($n) . '</span>';
        if ($n === 0 && !$activo) {
            $html .= '<span class="ho-chip-accion ho-chip-accion--vacia" aria-disabled="true">' . $interior . '</span>';
        } else {
            $html .= '<a class="ho-chip-accion' . ($activo ? ' ho-chip-accion--activa' : '') . '"' . ($activo ? ' aria-current="true"' : '')
                . ' href="' . opg_oc_url($f, array('origen' => $d[1], 'pagina' => 1)) . '">' . $interior . '</a>';
        }
    }
    return $html . '</nav>';
}

// ── Filtros activos, resumen y paginación ─────────────────────────────────────────────────────────

/** Filtros activos: clave => array(texto visible, nombre accesible), para quitarlos uno a uno. */
function opg_oc_filtros_activos_lista($f)
{
    $n = opg_oc_neutros();
    $f = array_merge($n, is_array($f) ? $f : array());
    $l = array();
    if ($f['q'] !== '') {
        $l['q'] = array('Búsqueda: ' . $f['q'], 'Búsqueda ' . $f['q']);
    }
    foreach (array('categoria' => 'Categoría', 'subcategoria' => 'Subcategoría', 'oficio' => 'Oficio') as $k => $et) {
        if ((string) $f[$k] !== '') {
            $l[$k] = array($et . ': ' . $f[$k], $et . ' ' . $f[$k]);
        }
    }
    if ((string) $f['tier_min'] !== '') {
        $l['tier_min'] = array('Tier desde: ' . $f['tier_min'], 'Tier desde ' . $f['tier_min']);
    }
    if ((string) $f['tier_max'] !== '') {
        $l['tier_max'] = array('Tier hasta: ' . $f['tier_max'], 'Tier hasta ' . $f['tier_max']);
    }
    $rar = opg_oc_rarezas();
    if ($f['rareza'] !== '' && isset($rar[$f['rareza']])) {
        $l['rareza'] = array('Rareza: ' . $rar[$f['rareza']], 'Rareza ' . $rar[$f['rareza']]);
    }
    $vias = opg_oc_vias_filtro();
    if ($f['via'] !== '' && isset($vias[$f['via']])) {
        $l['via'] = array('Vía: ' . $vias[$f['via']], 'Vía ' . $vias[$f['via']]);
    }
    $ori = opg_oc_origenes();
    if ($f['origen'] !== '' && isset($ori[$f['origen']])) {
        $l['origen'] = array('Origen: ' . $ori[$f['origen']], 'Origen ' . $ori[$f['origen']]);
    }
    $com = opg_oc_comerciables();
    if ($f['comerciable'] !== '' && isset($com[$f['comerciable']])) {
        $l['comerciable'] = array($com[$f['comerciable']], $com[$f['comerciable']]);
    }
    if ($f['alcance'] === 'mios') {
        $l['alcance'] = array('Mis objetos', 'Mis objetos');
    }
    $ord = opg_oc_ordenes();
    if ($f['orden'] !== $n['orden'] && isset($ord[$f['orden']])) {
        $l['orden'] = array('Orden: ' . $ord[$f['orden']], 'Orden ' . $ord[$f['orden']]);
    }
    return $l;
}

/** Chips de filtros activos (`a.ct-filtro-chip`) más "Limpiar todos"; '' si no hay ninguno. */
function opg_oc_html_filtros_activos($f)
{
    $lista = opg_oc_filtros_activos_lista($f);
    if (!$lista) {
        return '';
    }
    $n = opg_oc_neutros();
    $html = '<div class="ct-filtros-activos" role="group" aria-label="Filtros activos">';
    foreach ($lista as $k => $d) {
        $html .= '<a class="ct-filtro-chip" href="' . opg_oc_url($f, array($k => $n[$k], 'pagina' => 1))
            . '" aria-label="' . opg_objetos_vh_h('Quitar filtro: ' . $d[1]) . '"><span>' . opg_objetos_vh_h($d[0])
            . '</span><i class="fa-solid fa-xmark" aria-hidden="true"></i></a>';
    }
    return $html . '<a class="ct-limpiar" href="' . OPG_OC_URL . '">Limpiar todos</a></div>';
}

/**
 * Texto del resumen: "1.191 objetos" (con filtros, "312 de 1.191 objetos"). $pag: array con `total` (objetos del
 * resultado); $total_catalogo: objetos del catálogo sin filtros.
 */
function opg_oc_texto_resumen($f, $pag, $total_catalogo)
{
    $total = (int) $pag['total'];
    $palabra = function ($n) {
        return opg_objetos_vh_miles($n) . ($n === 1 ? ' objeto' : ' objetos');
    };
    if (!opg_oc_hay_filtros($f)) {
        return $palabra($total);
    }
    return opg_objetos_vh_miles($total) . ' de ' . $palabra((int) $total_catalogo);
}

/** Barra del resumen (`div.ct-resultados-barra > p.ct-total`). */
function opg_oc_html_resumen($f, $pag, $total_catalogo)
{
    return '<div class="ct-resultados-barra"><p class="ct-total">' . opg_objetos_vh_h(opg_oc_texto_resumen($f, $pag, $total_catalogo)) . '</p></div>';
}

/** Paginación (solo con más de una página; conserva búsqueda, filtros y orden). La página se recorta a [1, paginas]. */
function opg_oc_html_paginacion($f, $pagina, $paginas)
{
    $paginas = max(1, (int) $paginas);
    if ($paginas <= 1) {
        return '';
    }
    $pagina = min(max(1, (int) $pagina), $paginas);
    $ant = $pagina > 1
        ? '<a class="ct-btn ct-btn--secundario" rel="prev" href="' . opg_oc_url($f, array('pagina' => $pagina - 1))
            . '"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Anterior</a>'
        : '<span></span>';
    $sig = $pagina < $paginas
        ? '<a class="ct-btn ct-btn--secundario" rel="next" href="' . opg_oc_url($f, array('pagina' => $pagina + 1))
            . '">Siguiente <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>'
        : '<span></span>';
    return '<nav class="ct-paginacion" aria-label="Páginas del catálogo">' . $ant . '<span>Página ' . $pagina . ' de ' . $paginas . '</span>' . $sig . '</nav>';
}

// ── Notas y estados ───────────────────────────────────────────────────────────────────────────────

/**
 * Notas de filtro (`p.ho-nota`): filtro no válido, "Inicia sesión para ver tus objetos." y el aviso del objeto
 * pedido con `objeto=ID`. $objeto: null o array('id' => ID, 'estado' => 'no_existe' | 'oculto').
 */
function opg_oc_html_nota($invalido, $pide_sesion, $objeto = null)
{
    $nota = function ($texto_html) {
        return '<p class="ho-nota"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <span>' . $texto_html . '</span></p>';
    };
    $html = '';
    if ($invalido) {
        $html .= $nota('Algún filtro de la dirección no era válido y se ha restablecido.');
    }
    if ($pide_sesion) {
        $html .= $nota('<a href="/member.php?action=login">Inicia sesión</a> para ver tus objetos.');
    }
    if (is_array($objeto) && isset($objeto['id']) && trim((string) $objeto['id']) !== '') {
        $id = trim((string) $objeto['id']);
        $estado = isset($objeto['estado']) ? $objeto['estado'] : 'no_existe';
        if ($estado === 'oculto') {
            $enlace = OPG_OC_URL . '?objeto=' . rawurlencode($id) . '#' . rawurlencode($id);
            $html .= $nota('El objeto «' . opg_objetos_vh_h($id) . '» está oculto por los filtros actuales. <a href="' . opg_objetos_vh_h($enlace)
                . '">Mostrarlo sin filtros</a>');
        } else {
            $html .= $nota('El objeto «' . opg_objetos_vh_h($id) . '» no está en el catálogo.');
        }
    }
    return $html;
}

/** Estado sin resultados (`div.ct-sin-resultados`). $pide_sesion: "Mis objetos" sin sesión. */
function opg_oc_html_estado($f, $pide_sesion = false)
{
    $caja = function ($icono, $titulo, $texto, $boton) {
        return '<div class="ct-sin-resultados"><i class="fa-solid ' . $icono . '" aria-hidden="true"></i><strong>' . opg_objetos_vh_h($titulo) . '</strong>'
            . ($texto !== '' ? '<span>' . opg_objetos_vh_h($texto) . '</span>' : '') . $boton . '</div>';
    };
    $limpiar = '<a class="ct-btn ct-btn--primario" href="' . OPG_OC_URL . '">Limpiar filtros</a>';
    if ($pide_sesion) {
        return $caja('fa-right-to-bracket', 'Inicia sesión para ver tus objetos.', '',
            '<a class="ct-btn ct-btn--primario" href="/member.php?action=login">Iniciar sesión</a>');
    }
    if (is_array($f) && isset($f['alcance']) && $f['alcance'] === 'mios') {
        $otros = $f;
        $otros['alcance'] = 'todos';
        if (opg_oc_hay_filtros($otros)) {
            return $caja('fa-briefcase', 'No tienes ningún objeto que coincida con estos filtros.', '', $limpiar);
        }
        return $caja('fa-briefcase', 'Todavía no tienes objetos del catálogo.', '', '');
    }
    return $caja('fa-filter-circle-xmark', 'Ningún objeto coincide con estos filtros.', '', $limpiar);
}

/** Error de lectura: sin datos en el HTML. */
function opg_oc_html_error()
{
    return '<p class="aviso err" role="alert">No se pudo cargar el catálogo. Inténtalo de nuevo en unos minutos.</p>';
}

// ── Construcción de la página (#57) ───────────────────────────────────────────────────────────────

/**
 * Variables de la plantilla que no dependen de las consultas: el formulario con sus valores (sin recuentos) y las
 * notas. Cada valor es HTML ya escapado; la plantilla solo los pone como valor de variable.
 */
function opg_oc_vars_base($f, $par, $con_sesion)
{
    return array(
        'oc_q' => opg_objetos_vh_h($f['q']),
        'oc_orden_opciones' => opg_oc_html_opciones_orden($f['orden']),
        'oc_opciones_categoria' => opg_oc_html_opciones_categoria(null, $f['categoria']),
        'oc_opciones_origen' => opg_oc_html_opciones_origen(null, $f['origen']),
        // Compatibilidad con la plantilla vigente (hasta la #65/#66): el campo oculto conserva el origen elegido al
        // enviar el formulario antiguo; los chips y la paginación ya no existen.
        'oc_origen_oculto' => $f['origen'] !== '' ? '<input type="hidden" name="origen" value="' . opg_objetos_vh_h($f['origen']) . '">' : '',
        'oc_chips_origen' => '',
        'oc_avanzados_open' => opg_oc_html_avanzados_open($f),
        'oc_opciones_subcategoria' => opg_oc_html_opciones_subcategoria(array(), $f['subcategoria']),
        'oc_opciones_tier_min' => opg_oc_html_opciones_tier(array(), $f['tier_min'], 'Cualquiera'),
        'oc_opciones_tier_max' => opg_oc_html_opciones_tier(array(), $f['tier_max'], 'Cualquiera'),
        'oc_opciones_rareza' => opg_oc_html_opciones_rareza(null, $f['rareza']),
        'oc_opciones_via' => opg_oc_html_opciones_via(null, $f['via']),
        'oc_opciones_oficio' => opg_oc_html_opciones_oficio(array(), $f['oficio']),
        'oc_opciones_comerciable' => opg_oc_html_opciones_comerciable(null, $f['comerciable']),
        'oc_campo_alcance' => opg_oc_html_campo_alcance($f, $con_sesion),
        'oc_nota' => opg_oc_html_nota($par['invalido'], $par['pide_sesion']),
        'oc_filtros_activos' => opg_oc_html_filtros_activos($f),
        'oc_resumen' => '',
        'oc_listado' => '',
        'oc_paginacion' => '',
    );
}

/**
 * Abre y destaca en el HTML ya pintado la tarjeta del objeto localizado (`objeto=ID`). Las funciones de tarjeta
 * aplican `abierto` y `destacado` a todas las de la llamada, así que se marca solo la etiqueta de ese objeto.
 */
function opg_oc_marcar_objeto($html, $item)
{
    if (!is_array($item) || !isset($item['objeto_id']) || (string) $item['objeto_id'] === '') {
        return $html;
    }
    $clave = opg_oc_html_clave_rareza(isset($item['rareza']) ? $item['rareza'] : '');
    $id = opg_objetos_vh_h((string) $item['objeto_id']);
    $busca = '<details class="oc-objeto oc-objeto--' . $clave . '" id="' . $id . '">';
    $pos = strpos($html, $busca);
    if ($pos === false) {
        return $html;
    }
    return substr($html, 0, $pos) . '<details class="oc-objeto oc-objeto--' . $clave . ' oc-objeto--destacado" id="' . $id . '" open>'
        . substr($html, $pos + strlen($busca));
}

/**
 * Hace todo lo que hace la página salvo leer la petición y pintar la plantilla (215-DP 3 y 4, 12.2): valida, consulta,
 * filtra, cuenta, ordena, localiza `objeto=` y devuelve las variables `oc_*` ya escapadas. Todos los objetos del
 * resultado van en una sola página (`pagina` se acepta y se ignora). Solo el objeto abierto con `objeto=ID` necesita el
 * detalle (Q4) y los nombres de sus recetas (Q5).
 *
 * $entrada: parámetros crudos (por ejemplo $_GET). $sesion: array(uid, es_staff). Devuelve
 * array(vars, error, consultas, pagina (siempre 1), paginas (siempre 1), total). Con un error de lectura el listado es
 * solo el aviso y no queda ningún dato del catálogo en el HTML (ni resumen, ni opciones con recuentos).
 * Las variables `oc_chips_origen` y `oc_paginacion` se definen vacías solo por compatibilidad con la plantilla vigente.
 */
function opg_oc_construir($db, $entrada, $sesion)
{
    $uid = isset($sesion['uid']) ? max(0, (int) $sesion['uid']) : 0;
    $staff = $uid > 0 && !empty($sesion['es_staff']);
    $par = opg_oc_leer_parametros($entrada, $uid > 0);
    $f = $par['filtros'];
    $vars = opg_oc_vars_base($f, $par, $uid > 0);
    $salida = function ($error, $consultas, $total = 0) use (&$vars) {
        return array('vars' => $vars, 'error' => $error, 'consultas' => $consultas, 'pagina' => 1, 'paginas' => 1, 'total' => $total);
    };
    $fallo = function ($consultas) use (&$vars, $salida) {
        $vars['oc_nota'] = '';
        $vars['oc_filtros_activos'] = '';
        $vars['oc_listado'] = opg_oc_html_error();
        return $salida(true, $consultas);
    };

    $c = opg_oc_consultar($db, $f, $uid, $staff);
    if ($c['error']) {
        return $fallo($c['consultas']);
    }
    $todos = $c['items'];
    $resultado = opg_oc_ordenar(opg_oc_filtrar($todos, $f), $f['orden']);
    $rec = opg_oc_recuentos($todos, $f);
    $loc = opg_oc_localizar($resultado, $todos, $f['objeto'], $c['mapa']);
    $gt = opg_oc_grupos_todos($resultado, $f['orden']);
    $total = $gt['total'];
    $consultas = $c['consultas'];

    // Q4 y Q5 solo para el objeto abierto.
    $ctx = array('es_staff' => $staff, 'con_sesion' => $uid > 0, 'nombres' => array(), 'kits' => array(), 'url_base' => opg_oc_url($f),
        'sitio' => opg_oc_sitio(isset($sesion['sitio']) ? $sesion['sitio'] : ''));
    if ($loc['estado'] === 'en_pagina') {
        $encontrado = null;
        foreach ($resultado as $it) {
            if ((int) $it['id'] === (int) $loc['id']) {
                $encontrado = $it;
                break;
            }
        }
        if ($encontrado !== null) {
            $d = opg_oc_consultar_pagina($db, array($encontrado), $staff);
            $consultas += $d['consultas'];
            if ($d['error']) {
                return $fallo($consultas);
            }
            $encontrado['detalle'] = isset($d['detalle'][$encontrado['id']]) ? $d['detalle'][$encontrado['id']] : array();
            $ctx['nombres'] = $d['nombres'];
            $ctx['kits'] = opg_oc_kits_existentes($todos);
            $ctx['objeto_abierto'] = $encontrado;
        }
    }

    $grupos = array();
    foreach ($gt['grupos'] as $g) {
        $grupos[] = array('categoria' => $g['categoria'], 'categoria_total' => $g['cat_total'], 'subcategoria' => $g['subcategoria'],
            'subcategoria_total' => $g['sub_total'], 'items' => $g['items']);
    }

    // Opciones de los filtros con recuentos (cada dimensión cuenta sin su propio filtro).
    $subs = array();
    foreach (opg_oc_categorias() as $cat) {
        foreach ($rec['subcategoria'] as $s) {
            if (in_array($cat, $s['categorias'], true)) {
                $subs[$cat][$s['nombre']] = $s['n'];
            }
        }
    }
    $oficios = array();
    foreach ($rec['oficio'] as $o) {
        $oficios[$o['nombre']] = $o['n'];
    }

    $vars['oc_opciones_categoria'] = opg_oc_html_opciones_categoria($rec['categoria'], $f['categoria']);
    $vars['oc_opciones_origen'] = opg_oc_html_opciones_origen($rec['origen'], $f['origen']);
    $vars['oc_opciones_subcategoria'] = opg_oc_html_opciones_subcategoria($subs, $f['subcategoria']);
    $vars['oc_opciones_tier_min'] = opg_oc_html_opciones_tier(array_keys($rec['tier']), $f['tier_min'], 'Cualquiera');
    $vars['oc_opciones_tier_max'] = opg_oc_html_opciones_tier(array_keys($rec['tier']), $f['tier_max'], 'Cualquiera');
    $vars['oc_opciones_rareza'] = opg_oc_html_opciones_rareza($rec['rareza'], $f['rareza']);
    $vars['oc_opciones_via'] = opg_oc_html_opciones_via($rec['via'], $f['via']);
    $vars['oc_opciones_oficio'] = opg_oc_html_opciones_oficio($oficios, $f['oficio']);
    $vars['oc_opciones_comerciable'] = opg_oc_html_opciones_comerciable($rec['comerciable'], $f['comerciable']);

    // Notas: filtros no válidos, "Mis objetos" sin sesión y objeto pedido que no se ve.
    $aviso_objeto = null;
    if ($loc['estado'] === 'oculto' || $loc['estado'] === 'no_existe') {
        $aviso_objeto = array('id' => $loc['estado'] === 'oculto' && $loc['objeto_id'] !== '' ? $loc['objeto_id'] : $f['objeto'], 'estado' => $loc['estado']);
    }
    $vars['oc_nota'] = opg_oc_html_nota($par['invalido'], $par['pide_sesion'], $aviso_objeto);
    $vars['oc_filtros_activos'] = opg_oc_html_filtros_activos($f);
    $vars['oc_resumen'] = opg_oc_html_resumen($f, array('total' => $total), count($todos));

    if (!$total) {
        $vars['oc_listado'] = '<section class="oc-listado" aria-label="Objetos del catálogo">' . opg_oc_html_estado($f, false) . '</section>';
        return $salida(false, $consultas, 0);
    }
    if (!empty($gt['grupos'][0]['plano'])) {
        $vars['oc_listado'] = opg_oc_html_listado_plano($gt['grupos'][0]['items'], $ctx);
    } else {
        $vars['oc_listado'] = opg_oc_html_listado_grupos($grupos, $ctx);
    }
    return $salida(false, $consultas, $total);
}

// ── Ficha bajo demanda (#63, 215 sección 12.3) ────────────────────────────────────────────────────

/**
 * Panel de un objeto: cabecera (miniatura grande, nombre, subcategoría y chips de tier, rareza, origen y marcas
 * personales) más la ficha completa (opg_oc_html_ficha, sin cambios). Es el mismo HTML para el panel flotante y para
 * la página sin JavaScript.
 */
function opg_oc_html_panel($item, $ctx = array())
{
    $ctx = is_array($ctx) ? $ctx : array();
    if (!is_array($item)) {
        return '';
    }
    $rareza = opg_oc_html_clave_rareza(isset($item['rareza']) ? $item['rareza'] : '');
    $cat = isset($item['categoria']) ? (string) $item['categoria'] : '';
    $sub = isset($item['subcategoria']) ? (string) $item['subcategoria'] : '';
    $cabecera = '<header class="oc-panel__cabecera oc-panel__cabecera--' . $rareza . '">'
        . opg_objetos_vh_miniatura(isset($item['imagen']) ? $item['imagen'] : '', $cat, 72, 'oc-miniatura')
        . '<div class="oc-panel__titulo"><strong class="oc-nombre">' . opg_objetos_vh_h(isset($item['nombre']) ? $item['nombre'] : '') . '</strong>'
        . ($sub !== '' ? '<span class="oc-subcategoria">' . opg_objetos_vh_h($sub) . '</span>' : '')
        . '<span class="oc-chips"><span class="ct-chip oc-tier">Tier ' . opg_objetos_vh_h((int) (isset($item['tier']) ? $item['tier'] : 0)) . '</span>'
        . opg_oc_html_rareza($rareza)
        . opg_oc_html_origen(isset($item['origen']) ? $item['origen'] : '')
        . opg_oc_html_marcas($item, $ctx)
        . '</span></div></header>';
    return $cabecera . opg_oc_html_ficha($item, $ctx);
}

/** Cuerpo de las respuestas de error de la ficha (idéntico para inexistente, excluido, custom y categoría no permitida). */
function opg_oc_html_ficha_error($estado)
{
    $textos = array(400 => 'Petición no válida.', 404 => 'Este objeto ya no está en el catálogo.', 405 => 'Método no permitido.',
        500 => 'No se pudo cargar la ficha. Inténtalo de nuevo.');
    $estado = isset($textos[$estado]) ? (int) $estado : 404;
    return '<p class="oc-panel__error">' . opg_objetos_vh_h($textos[$estado]) . '</p>';
}

/**
 * Cabeceras de la respuesta de la ficha (lista de "Nombre: valor"), para que se puedan probar sin `header()`.
 * Todas las respuestas llevan no-store (la ficha depende de la sesión); el 405 añade `Allow: GET`.
 */
function opg_oc_cabeceras_ficha($estado)
{
    $h = array('Content-Type: text/html; charset=utf-8', 'Cache-Control: private, no-store, max-age=0', 'Pragma: no-cache',
        'X-Content-Type-Options: nosniff', 'X-Robots-Tag: noindex');
    if ((int) $estado === 405) {
        $h[] = 'Allow: GET';
    }
    return $h;
}

/**
 * Atiende `?ficha=`: método, validación, consulta y HTML, sin `header()` ni `echo`.
 * $param: el valor crudo de `$_GET['ficha']`. $sesion: array(uid, es_staff, metodo (por defecto GET)).
 * Devuelve array(estado (200, 400, 404, 405 o 500), html, cabeceras, consultas).
 */
function opg_oc_construir_ficha($db, $param, $sesion)
{
    $salida = function ($estado, $html, $consultas = 0) {
        return array('estado' => $estado, 'html' => $html, 'cabeceras' => opg_oc_cabeceras_ficha($estado), 'consultas' => $consultas);
    };
    $metodo = isset($sesion['metodo']) ? strtoupper((string) $sesion['metodo']) : 'GET';
    if ($metodo !== 'GET') {
        return $salida(405, opg_oc_html_ficha_error(405));
    }
    $id = opg_oc_id_ficha($param);
    if ($id === null) {
        return $salida(400, opg_oc_html_ficha_error(400));
    }
    $uid = isset($sesion['uid']) ? max(0, (int) $sesion['uid']) : 0;
    $staff = $uid > 0 && !empty($sesion['es_staff']);
    $c = opg_oc_consultar_ficha($db, $id, $uid, $staff);
    if ($c['estado'] === 'error') {
        return $salida(500, opg_oc_html_ficha_error(500), $c['consultas']);
    }
    if ($c['estado'] !== 'ok') {
        return $salida(404, opg_oc_html_ficha_error(404), $c['consultas']);
    }
    $ctx = array('es_staff' => $staff, 'con_sesion' => $uid > 0, 'nombres' => $c['nombres'], 'kits' => $c['kits']);
    return $salida(200, opg_oc_html_panel($c['item'], $ctx), $c['consultas']);
}
