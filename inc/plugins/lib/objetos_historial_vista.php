<?php
/**
 * HTML del historial público de objetos (#49, 214-UI secciones 3, 6 y 7 con las resoluciones del UI Designer).
 *
 * (Desde #50 el final del archivo, a partir de "Página pública", añade la lógica de op/historial_objetos.php: parámetros,
 * filtros, chips, paginación, estados y las dos funciones que leen de la base de datos, que reciben $db como argumento.
 * Lo anterior sigue siendo puro.)
 *
 * Librería pura (sin base de datos, sin sesión, sin globales): recibe las vistas ya filtradas que produce
 * opg_objetos_hist_vista() (objetos_cambios.php, #47) y devuelve el HTML de cada entrada: cabecera, aviso de
 * copia, ficha compacta del objeto, bloque propio del tipo (tabla, comparaciones, bandas), "Qué cambia para ti" y
 * pie. No genera CSS ni <style>: las clases (ho-* nuevas, ct-* reutilizadas de op_historial_tecnicas) las estiliza
 * la plantilla de la página (#50).
 *
 * Lo que necesita de fuera llega en $ctx (todo opcional):
 *   es_staff  bool    quien mira es staff (por defecto false). Es una segunda barrera: aunque la vista traiga
 *                     filas reservadas, sin esto no se pintan ni el motivo ni el enlace de edición.
 *   nombres   array   uid (cadena o entero) => nombre de personaje, para `crafteo_usuarios`. Un UID sin nombre se
 *                     pinta como "Personaje desconocido"; el UID nunca sale en el HTML.
 *                     opg_objetos_vh_uids_necesarios() dice qué UID hay que consultar.
 *   ficha     array   estado actual del objeto de la entrada, ya consultado por la página: existe (bool),
 *                     visible (bool), objeto_id, nombre, categoria, subcategoria, tier, berries, espacios, dano,
 *                     bloqueo, alcance, imagen_avatar, imagen, icono (ruta de /images/op/iconos/). Sin la clave
 *                     (o null), la entrada no lleva ficha ni nota. La ficha solo se pinta si existe y es visible
 *                     (o quien mira es staff); si no, sale la nota "Este objeto ya no está en el catálogo público.".
 *   enlace_base string prefijo del enlace permanente (por defecto vacío: "#cambio-N").
 * El id de cada entrada es "cambio-" + audit_id: quien llama debe rellenar el audit_id de los registros antiguos
 * (vienen con 0) para que los id del documento no se repitan.
 *
 * Todo texto de usuario se escapa con htmlspecialchars. No se pinta el UID del staff, la razón del cambio, el
 * valor de fusion_tipo o engastes (salvo staff) ni los UID de crafteo_usuarios.
 */

require_once __DIR__ . '/objetos_cambios.php';

/** Escapa para HTML. */
function opg_objetos_vh_h($texto)
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Los tipos de entrada: clase modificadora, icono Font Awesome (sin "fa-solid"), color de la insignia y texto.
 * Para `actualizacion` el texto es el de reserva: el real sale de opg_objetos_vh_titulo_tipo().
 */
function opg_objetos_vh_tipos()
{
    return array(
        'alta' => array('clase' => 'alta', 'icono' => 'fa-plus', 'texto' => 'Nuevo objeto'),
        'actualizacion' => array('clase' => 'modificacion', 'icono' => 'fa-pen', 'texto' => 'Actualizado'),
        'renombrado' => array('clase' => 'renombrado', 'icono' => 'fa-arrow-right-arrow-left', 'texto' => 'Renombrado'),
        'retirada' => array('clase' => 'retirada', 'icono' => 'fa-box-archive', 'texto' => 'Retirado del catálogo'),
        'nuevo_catalogo' => array('clase' => 'publicado', 'icono' => 'fa-eye', 'texto' => 'Nuevo en el catálogo'),
        'deja_catalogo' => array('clase' => 'despublicado', 'icono' => 'fa-eye-slash', 'texto' => 'Deja de estar en el catálogo'),
        'antiguo_alta' => array('clase' => 'antiguo', 'icono' => 'fa-clock-rotate-left', 'texto' => 'Registro antiguo · Alta'),
        'antiguo_actualizacion' => array('clase' => 'antiguo', 'icono' => 'fa-clock-rotate-left', 'texto' => 'Registro antiguo · Actualización'),
        'antiguo_retirada' => array('clase' => 'antiguo', 'icono' => 'fa-clock-rotate-left', 'texto' => 'Registro antiguo · Retirada'),
    );
}

/** Texto del tipo; el de `actualizacion` depende del grupo de mayor peso entre las filas pintadas (C-12). */
function opg_objetos_vh_titulo_tipo($tipo, $filas)
{
    $tipos = opg_objetos_vh_tipos();
    if (!isset($tipos[$tipo])) {
        return '';
    }
    if ($tipo !== 'actualizacion') {
        return $tipos[$tipo]['texto'];
    }
    $textos = array(
        'combate' => 'Ajuste de combate',
        'precio' => 'Cambio de precio',
        'fabricacion' => 'Cambio en la fabricación',
        'disponibilidad' => 'Cambio de disponibilidad',
        'inventario' => 'Cambio de inventario',
        'presentacion' => 'Retoque de presentación',
    );
    $presentes = array();
    foreach ($filas as $f) {
        $presentes[$f['grupo']] = true;
    }
    foreach (opg_objetos_hist_orden_grupos() as $g) {
        if (isset($presentes[$g]) && isset($textos[$g])) {
            return $textos[$g];
        }
    }
    return 'Actualizado';
}

// ── Formato de valores ────────────────────────────────────────────────────────────────────────────

/** Entero con separador de miles de punto ("1.500", "−2" con el signo menos U+2212). */
function opg_objetos_vh_miles($n)
{
    $n = (int) $n;
    $texto = number_format(abs($n), 0, ',', '.');
    return ($n < 0 ? "\u{2212}" : '') . $texto;
}

/** Segundos a "2 h 47 min", redondeado al minuto ("3 h", "45 min", "0 min"). */
function opg_objetos_vh_tiempo($segundos)
{
    $min = (int) round(abs((int) $segundos) / 60);
    $h = intdiv($min, 60);
    $m = $min % 60;
    if ($h > 0 && $m > 0) {
        return $h . ' h ' . $m . ' min';
    }
    if ($h > 0) {
        return $h . ' h';
    }
    return $m . ' min';
}

/**
 * Horas (unidad de `tiempo_creacion`) a "10 h", "1 d", "1 d 6 h". Un día son 24 h. 0 es "0 h" (el valor
 * de cero lo trata `opg_objetos_vh_tiempo_creacion`).
 */
function opg_objetos_vh_horas($horas)
{
    $h = abs((int) $horas);
    $d = intdiv($h, 24);
    $r = $h % 24;
    if ($d > 0 && $r > 0) {
        return $d . ' d ' . $r . ' h';
    }
    if ($d > 0) {
        return $d . ' d';
    }
    return $r . ' h';
}

/** `tiempo_creacion` (en horas): 0 sin tiempo, 999.999 o más es el marcador de "no fijado". */
function opg_objetos_vh_tiempo_creacion($horas)
{
    $h = (int) $horas;
    if ($h === 0) {
        return 'Sin tiempo de fabricación';
    }
    if ($h >= 999999) {
        return 'Tiempo de fabricación no fijado';
    }
    return opg_objetos_vh_horas($h);
}

function opg_objetos_vh_es_entero($valor)
{
    return is_string($valor) && preg_match('/^-?\d{1,15}$/', trim($valor)) === 1;
}

/** Nombre de color de `imagen_id` (112-GD 3.1). */
function opg_objetos_vh_color_rareza($valor)
{
    $n = (int) $valor;
    $mapa = array(1 => 'Gris', 2 => 'Verde', 3 => 'Azul', 4 => 'Morado', 5 => 'Dorado');
    if (isset($mapa[$n])) {
        return $mapa[$n];
    }
    return $n >= 6 ? 'Arcoíris' : 'Naranja';
}

/** Etiqueta para el jugador (la del catálogo salvo `editable`, C-5). */
function opg_objetos_vh_etiqueta($campo, $etiqueta)
{
    if ($campo === 'editable') {
        return 'Se puede personalizar';
    }
    return (string) $etiqueta;
}

/**
 * Valor de un campo corto o largo, ya escapado y listo para ir dentro de un `.ct-valor`. Vacío: "Sin valor".
 * Sí/No como texto (comerciable y exclusivo con el valor invertido, C-5); 9999999 de negro_berries como "Sin precio
 * fijado"; tiempo en horas y minutos; imagen_id como color. $largo conserva los saltos de línea.
 */
function opg_objetos_vh_valor_html($campo, $valor, $abreviado = false, $largo = false)
{
    $valor = trim((string) $valor);
    if ($valor === '') {
        return '<span class="ct-vacio">Sin valor</span>';
    }
    $texto = null;
    $es_int = opg_objetos_vh_es_entero($valor);
    switch ($campo) {
        case 'comerciable':
        case 'exclusivo':
            if ($valor === '0' || $valor === '1') {
                $texto = $valor === '0' ? 'Sí' : 'No';
            }
            break;
        case 'editable':
        case 'negro':
            if ($valor === '0' || $valor === '1') {
                $texto = $valor === '1' ? 'Sí' : 'No';
            }
            break;
        case 'imagen_id':
            if ($es_int) {
                $texto = opg_objetos_vh_color_rareza($valor);
            }
            break;
        case 'tiempo_creacion':
            if ($es_int) {
                $texto = opg_objetos_vh_tiempo_creacion($valor);
            }
            break;
        case 'tier':
            if ($es_int) {
                $texto = 'Tier ' . (int) $valor;
            }
            break;
        case 'negro_berries':
            if ($valor === '9999999') {
                $texto = 'Sin precio fijado';
                break;
            }
            // sin break: el resto como cifra
        case 'berries':
        case 'berriesCrafteo':
        case 'desbloquear':
        case 'cantidadMaxima':
        case 'espacios':
        case 'nivel':
            if ($es_int) {
                $texto = opg_objetos_vh_miles((int) $valor);
            }
            break;
    }
    if ($texto === null) {
        $html = $largo ? nl2br(opg_objetos_vh_h($valor)) : opg_objetos_vh_h($valor);
    } else {
        $html = opg_objetos_vh_h($texto);
    }
    if ($abreviado) {
        $html .= ' <span class="ho-abreviado">(texto abreviado en el registro)</span>';
    }
    return $html;
}

/**
 * Variación de un campo numérico (siempre `.ho-delta`, sin color de bueno o malo): porcentaje con signo en
 * berries, berriesCrafteo y negro_berries ("+20 %", "−15 %", "antes sin valor" si partía de 0); diferencia
 * absoluta en las demás cifras. Cadena vacía si no aplica.
 */
function opg_objetos_vh_delta($campo, $antes, $despues)
{
    $numericos = array('berries', 'berriesCrafteo', 'negro_berries', 'cantidadMaxima', 'espacios', 'nivel', 'tier', 'tiempo_creacion', 'desbloquear');
    if (!in_array($campo, $numericos, true) || !opg_objetos_vh_es_entero($antes) || !opg_objetos_vh_es_entero($despues)) {
        return '';
    }
    $a = (int) $antes;
    $d = (int) $despues;
    if ($a === $d) {
        return '';
    }
    if ($campo === 'tiempo_creacion' && ($a >= 999999 || $d >= 999999)) {
        return '';
    }
    if ($campo === 'negro_berries' && ($a === 9999999 || $d === 9999999)) {
        return '';
    }
    if (in_array($campo, array('berries', 'berriesCrafteo', 'negro_berries'), true)) {
        if ($a === 0) {
            $texto = 'antes sin valor';
        } else {
            $p = (int) round(($d - $a) / abs($a) * 100);
            $texto = ($p > 0 ? '+' : ($p < 0 ? "\u{2212}" : '')) . number_format(abs($p), 0, ',', '.') . ' %';
        }
    } else {
        $dif = $d - $a;
        $cifra = $campo === 'tiempo_creacion' ? opg_objetos_vh_horas($dif) : opg_objetos_vh_miles(abs($dif));
        $texto = ($dif > 0 ? '+' : "\u{2212}") . $cifra;
    }
    return '<span class="ho-delta">(' . opg_objetos_vh_h($texto) . ')</span>';
}

/** Texto plano para la ficha: sin etiquetas, espacios colapsados y cortado a 60 caracteres con "...". */
function opg_objetos_vh_plano($valor, $max = 60)
{
    $t = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $valor)));
    if (mb_strlen($t, 'UTF-8') > $max) {
        $t = rtrim(mb_substr($t, 0, $max, 'UTF-8')) . '...';
    }
    return $t;
}

// ── Imágenes, categorías, fechas ──────────────────────────────────────────────────────────────────

/** URL de imagen apta para `src`: http(s) con servidor o ruta absoluta del sitio. Cualquier otra cosa da ''. */
function opg_objetos_vh_imagen_segura($url)
{
    $u = trim((string) $url);
    if ($u === '' || strlen($u) > 2000 || preg_match('/[\x00-\x1f\x7f\\\\]/', $u)) {
        return '';
    }
    $u = str_replace(' ', '%20', $u);
    if (preg_match('#^https?://[^/?\#\s]+#i', $u)) {
        return $u;
    }
    if ($u[0] === '/' && substr($u, 0, 2) !== '//') {
        return $u;
    }
    return '';
}

/** Icono de la categoría (sin "fa-solid"). */
function opg_objetos_vh_icono_categoria($categoria)
{
    $c = mb_strtolower(trim((string) $categoria), 'UTF-8');
    $mapa = array('armas' => 'fa-khanda', 'consumibles' => 'fa-flask', 'utensilios' => 'fa-hammer', 'estructuras' => 'fa-building',
        'materiales' => 'fa-cubes', 'especiales' => 'fa-star', 'transportes' => 'fa-ship');
    return isset($mapa[$c]) ? $mapa[$c] : 'fa-box';
}

/** Miniatura: imagen segura (56 o 72 px) o, sin ella, el icono de la categoría. $extra: clase añadida. */
function opg_objetos_vh_miniatura($url, $categoria, $tam = 56, $extra = '')
{
    $clase = 'ho-miniatura' . ($tam > 56 ? ' ho-miniatura--grande' : '') . ($extra !== '' ? ' ' . $extra : '');
    $src = opg_objetos_vh_imagen_segura($url);
    if ($src !== '') {
        return '<span class="' . $clase . '"><img src="' . opg_objetos_vh_h($src) . '" alt="" width="' . $tam . '" height="' . $tam
            . '" loading="lazy" decoding="async"></span>';
    }
    return '<span class="' . $clase . '"><i class="fa-solid ' . opg_objetos_vh_icono_categoria($categoria) . '" aria-hidden="true"></i></span>';
}

/** Formatea un timestamp con my_date() del foro (zona y ajuste de horario del foro); sin MyBB, con date(). */
function opg_objetos_vh_my_date($formato, $ts)
{
    return function_exists('my_date') ? my_date($formato, $ts) : date($formato, $ts);
}

/** Fecha y hora de la entrada en la zona del foro: array(datetime, fecha d/m/Y, hora H:i) o null si el registro no trae tiempo. */
function opg_objetos_vh_fecha($tiempo)
{
    $t = trim((string) $tiempo);
    if ($t === '') {
        return null;
    }
    $ts = ctype_digit($t) ? (int) $t : strtotime($t);
    if ($ts === false || $ts === null) {
        return null;
    }
    $dia = opg_objetos_vh_my_date('Y-m-d', $ts);
    $hora = opg_objetos_vh_my_date('H:i', $ts);
    return array($dia . 'T' . $hora, opg_objetos_vh_my_date('d/m/Y', $ts), $hora);
}

// ── Contexto y filas ──────────────────────────────────────────────────────────────────────────────

function opg_objetos_vh_ctx($ctx)
{
    $base = array('es_staff' => false, 'nombres' => array(), 'ficha' => null, 'enlace_base' => '');
    if (!is_array($ctx)) {
        return $base;
    }
    $base['es_staff'] = !empty($ctx['es_staff']);
    $base['nombres'] = isset($ctx['nombres']) && is_array($ctx['nombres']) ? $ctx['nombres'] : array();
    $base['ficha'] = isset($ctx['ficha']) && is_array($ctx['ficha']) ? $ctx['ficha'] : null;
    $base['enlace_base'] = isset($ctx['enlace_base']) && is_string($ctx['enlace_base']) ? $ctx['enlace_base'] : '';
    return $base;
}

/** UID (cadenas) de `crafteo_usuarios` que las vistas necesitan traducir a nombres, sin repetir. */
function opg_objetos_vh_uids_necesarios($vistas)
{
    $uids = array();
    if (!is_array($vistas)) {
        return $uids;
    }
    foreach ($vistas as $v) {
        if (!is_array($v) || !isset($v['filas']) || !is_array($v['filas'])) {
            continue;
        }
        foreach ($v['filas'] as $f) {
            foreach (array('uids_antes', 'uids_despues') as $k) {
                if (isset($f[$k]) && is_array($f[$k])) {
                    foreach ($f[$k] as $u) {
                        $u = (string) $u;
                        if ($u !== '' && !in_array($u, $uids, true)) {
                            $uids[] = $u;
                        }
                    }
                }
            }
        }
    }
    return $uids;
}

/**
 * Filas que se pintan, en el orden de grupos y de campos del catálogo. Quita `invisible` (solo existe como
 * transición), `objeto_id` en un renombrado (va en su banda), y, si quien mira no es staff, los campos reservados y
 * los no reconocidos. Para un registro antiguo construye las filas a partir de los valores conservados.
 */
function opg_objetos_vh_filas_pintables($v, $ctx)
{
    $campos = opg_objetos_cambio_campos();
    $legacy = strncmp((string) $v['tipo'], 'antiguo_', 8) === 0;
    $origen = array();
    if ($legacy) {
        if ($v['tipo'] === 'antiguo_alta' && isset($v['valores']) && is_array($v['valores'])) {
            foreach ($v['valores'] as $col => $valor) {
                if (isset($campos[$col]) && $col !== 'crafteo_usuarios' && trim((string) $valor) !== '') {
                    $origen[] = array('campo' => $col, 'etiqueta' => $campos[$col]['etiqueta'], 'grupo' => $campos[$col]['grupo'],
                        'grupo_etiqueta' => $campos[$col]['grupo_etiqueta'], 'clase' => $campos[$col]['visibilidad'],
                        'antes' => null, 'despues' => (string) $valor, 'abreviado' => false, 'sin_valor' => false);
                }
            }
        }
    } elseif (isset($v['filas']) && is_array($v['filas'])) {
        $origen = $v['filas'];
    }
    $orden = array_flip(array_keys($campos));
    $grupos = array_flip(array_keys(opg_objetos_cambio_grupos()));
    $filas = array();
    foreach ($origen as $f) {
        if (!is_array($f) || !isset($f['campo'])) {
            continue;
        }
        $col = (string) $f['campo'];
        if ($col === 'invisible' || ($col === 'objeto_id' && $v['tipo'] === 'renombrado')) {
            continue;
        }
        $clase = isset($f['clase']) ? (string) $f['clase'] : 'desconocida';
        if (!$ctx['es_staff'] && ($clase === 'solo_staff' || $clase === 'desconocida' || $col === 'fusion_tipo' || $col === 'engastes' || !isset($campos[$col]))) {
            continue;
        }
        $f['campo'] = $col;
        $f['clase'] = $clase;
        $f['grupo'] = isset($f['grupo']) ? (string) $f['grupo'] : 'reservado';
        $f['grupo_etiqueta'] = isset($f['grupo_etiqueta']) ? (string) $f['grupo_etiqueta'] : 'Reservado';
        $f['etiqueta'] = isset($f['etiqueta']) ? (string) $f['etiqueta'] : $col;
        $f['antes'] = array_key_exists('antes', $f) ? $f['antes'] : null;
        $f['despues'] = isset($f['despues']) ? (string) $f['despues'] : '';
        $f['abreviado'] = !empty($f['abreviado']);
        $f['sin_valor'] = !empty($f['sin_valor']);
        $f['_g'] = isset($grupos[$f['grupo']]) ? $grupos[$f['grupo']] : 99;
        $f['_o'] = isset($orden[$col]) ? $orden[$col] : 999;
        $filas[] = $f;
    }
    usort($filas, function ($a, $b) {
        return $a['_g'] === $b['_g'] ? $a['_o'] - $b['_o'] : $a['_g'] - $b['_g'];
    });
    return $filas;
}

// ── Piezas ────────────────────────────────────────────────────────────────────────────────────────

/** Chip de una marca personal (C-9). $clave: tuyo, tuyo_oculto, copia, cambio_staff. '' si no se conoce. */
function opg_objetos_vh_chip_marca($clave)
{
    switch ($clave) {
        case 'tuyo':
            return '<span class="ct-chip ho-chip--tuyo"><i class="fa-solid fa-check" aria-hidden="true"></i> Lo tienes</span>';
        case 'tuyo_oculto':
            return '<span class="ct-chip ho-chip--tuyo ho-chip--oculto"><i class="fa-solid fa-eye-slash" aria-hidden="true"></i> Lo tienes · no aparece en el catálogo</span>';
        case 'copia':
            return '<span class="ct-chip ho-chip--copia"><i class="fa-solid fa-clone" aria-hidden="true"></i> Tienes una copia</span>';
        case 'cambio_staff':
            return '<span class="ct-chip ho-chip--cambio-staff"><i class="fa-solid fa-user-gear" aria-hidden="true"></i> Cambio del staff en tu objeto</span>';
    }
    return '';
}

function opg_objetos_vh_chip_negro()
{
    return '<span class="ct-chip ho-chip--negro"><i class="fa-solid fa-mask" aria-hidden="true"></i> Mercado negro</span>';
}

function opg_objetos_vh_chip_staff()
{
    return '<span class="ct-chip ho-chip--staff"><i class="fa-solid fa-lock" aria-hidden="true"></i> Solo staff</span>';
}

/** Marcas personales de la vista (sin el "Mercado negro", que depende de las filas), una por chip. */
function opg_objetos_vh_marcas($v)
{
    $html = '';
    if (isset($v['marcas']) && is_array($v['marcas'])) {
        foreach ($v['marcas'] as $m) {
            $html .= opg_objetos_vh_chip_marca($m);
        }
    }
    return $html;
}

/** Avisos de copia (112-GD 5.4): uno por copia del visor, fuera del `details`. */
function opg_objetos_vh_avisos($v)
{
    $html = '';
    if (!isset($v['avisos']) || !is_array($v['avisos'])) {
        return $html;
    }
    foreach ($v['avisos'] as $a) {
        if (!is_array($a) || !isset($a['clave'])) {
            continue;
        }
        if ($a['clave'] === 'copia_conserva' && isset($a['copia'])) {
            $texto = 'Tu copia <code>' . opg_objetos_vh_h($a['copia']) . '</code> conserva los valores con los que se fabricó. Este cambio no la modifica.';
        } else {
            $texto = opg_objetos_vh_h(isset($a['texto']) ? $a['texto'] : 'Tu copia ya se fabricó con estos valores.');
        }
        $html .= '<p class="ho-nota ho-nota--copia"><i class="fa-solid fa-clone" aria-hidden="true"></i> ' . $texto . '</p>';
    }
    return $html;
}

/** "Qué cambia para ti" (112-GD 5.3): sección con una lista; '' si no hay líneas. */
function opg_objetos_vh_lineas($v)
{
    if (empty($v['lineas']) || !is_array($v['lineas'])) {
        return '';
    }
    $items = '';
    foreach ($v['lineas'] as $l) {
        if (!is_array($l) || !isset($l['texto']) || trim((string) $l['texto']) === '') {
            continue;
        }
        $negativa = preg_match('/^(Deja|Ya no|Sale)/u', (string) $l['texto']) === 1;
        $icono = $negativa ? 'fa-circle-minus' : 'fa-circle-plus';
        $items .= '<li' . (!empty($l['personal']) ? ' class="ho-consecuencias__personal"' : '') . '><i class="fa-solid ' . $icono
            . '" aria-hidden="true"></i> <span>' . opg_objetos_vh_h($l['texto']) . '</span></li>';
    }
    if ($items === '') {
        return '';
    }
    return '<section class="ho-consecuencias" aria-label="Qué cambia para ti"><span class="ho-ficha__titulo">Qué cambia para ti</span><ul>'
        . $items . '</ul></section>';
}

/** Nombres de personaje de una lista de UID: `ul.ho-nombres > li.ct-chip`, o el texto de lista vacía. */
function opg_objetos_vh_nombres($uids, $nombres)
{
    if (!$uids) {
        return '<span class="ct-vacio">Cualquier personaje con el oficio</span>';
    }
    $html = '<ul class="ho-nombres">';
    foreach ($uids as $u) {
        $n = isset($nombres[$u]) && !is_array($nombres[$u]) ? trim((string) $nombres[$u]) : '';
        $html .= '<li class="ct-chip">' . opg_objetos_vh_h($n !== '' ? $n : 'Personaje desconocido') . '</li>';
    }
    return $html . '</ul>';
}

/** Celda de valores de una fila corta, `.ct-valor` con su variación. $cual: 'antes' o 'despues'. */
function opg_objetos_vh_celda($f, $cual, $ctx, $con_delta)
{
    $clase = $cual === 'antes' ? 'ct-valor ct-valor--antes' : 'ct-valor ct-valor--nuevo';
    $etiqueta = $cual === 'antes' ? 'Antes' : 'Ahora';
    $prefijo = $con_delta ? '<span class="ho-tabla__etiqueta">' . $etiqueta . '</span>' : '';
    if ($f['campo'] === 'crafteo_usuarios') {
        $uids = isset($f[$cual === 'antes' ? 'uids_antes' : 'uids_despues']) && is_array($f[$cual === 'antes' ? 'uids_antes' : 'uids_despues'])
            ? $f[$cual === 'antes' ? 'uids_antes' : 'uids_despues'] : array();
        return '<td>' . $prefijo . '<div class="' . $clase . '">' . opg_objetos_vh_nombres($uids, $ctx['nombres']) . '</div></td>';
    }
    $valor = $cual === 'antes' ? (string) $f['antes'] : $f['despues'];
    $html = opg_objetos_vh_valor_html($f['campo'], $valor, $f['abreviado'], false);
    if ($cual === 'despues' && $con_delta && $f['antes'] !== null) {
        $d = opg_objetos_vh_delta($f['campo'], (string) $f['antes'], $f['despues']);
        if ($d !== '') {
            $html .= ' ' . $d;
        }
    }
    return '<td>' . $prefijo . '<span class="' . $clase . '">' . $html . '</span></td>';
}

/** ¿La fila va en un bloque de comparación (texto largo) y no en la tabla? */
function opg_objetos_vh_es_larga($f)
{
    $campos = opg_objetos_cambio_campos();
    return !$f['sin_valor'] && isset($campos[$f['campo']]) && $campos[$f['campo']]['longitud'] === 'largo';
}

/**
 * Tabla de los campos cortos, con un `tbody` por grupo (la fila de grupo solo si $con_grupos). $dos: dos
 * columnas (Campo y Valor) para altas, "Nuevo en el catálogo" y registros antiguos; si no, tres (Campo, Antes,
 * Ahora). $titulo_valor: cabecera de la columna de valor en la de dos. '' si no hay filas.
 */
function opg_objetos_vh_tabla($filas, $ctx, $dos, $caption, $titulo_valor, $con_grupos)
{
    if (!$filas) {
        return '';
    }
    $cols = $dos ? 2 : 3;
    $html = '<table class="ho-tabla' . ($dos ? ' ho-tabla--alta' : '') . '"><caption class="ho-oculto">' . opg_objetos_vh_h($caption) . '</caption>';
    $html .= $dos
        ? '<colgroup><col class="ho-col-campo"><col class="ho-col-valor"></colgroup><thead><tr><th scope="col">Campo</th><th scope="col">'
            . opg_objetos_vh_h($titulo_valor) . '</th></tr></thead>'
        : '<colgroup><col class="ho-col-campo"><col class="ho-col-antes"><col class="ho-col-ahora"></colgroup><thead><tr><th scope="col">Campo</th>'
            . '<th scope="col">Antes</th><th scope="col">Ahora</th></tr></thead>';
    $grupo_actual = null;
    foreach ($filas as $f) {
        if ($f['grupo'] !== $grupo_actual) {
            if ($grupo_actual !== null) {
                $html .= '</tbody>';
            }
            $html .= '<tbody>';
            $grupo_actual = $f['grupo'];
            if ($con_grupos) {
                $html .= '<tr class="ho-tabla__grupo"><th scope="rowgroup" colspan="' . $cols . '">' . opg_objetos_vh_h($f['grupo_etiqueta'])
                    . ($f['grupo'] === 'mercado_negro' ? ' ' . opg_objetos_vh_chip_negro() : '') . '</th></tr>';
            }
        }
        $etiqueta = opg_objetos_vh_h(opg_objetos_vh_etiqueta($f['campo'], $f['etiqueta']));
        if ($f['clase'] === 'solo_staff') {
            $etiqueta .= ' ' . opg_objetos_vh_chip_staff();
        }
        $html .= '<tr><th scope="row">' . $etiqueta . '</th>';
        if ($f['sin_valor']) {
            $html .= '<td colspan="' . ($cols - 1) . '"><span class="ct-valor ct-valor--nuevo">'
                . ($dos ? 'Imagen definida' : 'Imagen actualizada') . '</span></td>';
        } elseif ($dos) {
            $html .= opg_objetos_vh_celda($f, 'despues', $ctx, false);
        } else {
            $html .= opg_objetos_vh_celda($f, 'antes', $ctx, true) . opg_objetos_vh_celda($f, 'despues', $ctx, true);
        }
        $html .= '</tr>';
    }
    return $html . '</tbody></table>';
}

/** Bloques `ct-diferencia` de los textos largos (con un solo valor en altas). */
function opg_objetos_vh_bloques_largos($filas, $dos)
{
    $html = '';
    foreach ($filas as $f) {
        $despues = '<div class="ct-valor ct-valor--nuevo">' . opg_objetos_vh_valor_html($f['campo'], $f['despues'], $f['abreviado'], true) . '</div>';
        $html .= '<div class="ct-diferencia"><strong>' . opg_objetos_vh_h(opg_objetos_vh_etiqueta($f['campo'], $f['etiqueta'])) . '</strong>';
        if ($dos) {
            $html .= $despues;
        } else {
            $html .= '<div class="ct-comparacion"><div><span>Antes</span><div class="ct-valor ct-valor--antes">'
                . opg_objetos_vh_valor_html($f['campo'], (string) $f['antes'], $f['abreviado'], true) . '</div></div>'
                . '<i class="fa-solid fa-arrow-right" aria-hidden="true"></i><div><span>Ahora</span>' . $despues . '</div></div>';
        }
        $html .= '</div>';
    }
    return $html;
}

/** Ficha compacta del objeto actual o, si no procede, la nota de "ya no está"; '' si la vista no lleva ficha. */
function opg_objetos_vh_ficha($v, $ctx)
{
    $sin_ficha = array('retirada', 'deja_catalogo', 'antiguo_retirada');
    $f = $ctx['ficha'];
    if ($f === null || in_array($v['tipo'], $sin_ficha, true)) {
        return '';
    }
    $existe = !empty($f['existe']);
    $visible = !empty($f['visible']);
    if (!$existe || (!$visible && !$ctx['es_staff'])) {
        return '<p class="ho-nota"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Este objeto ya no está en el catálogo público.</p>';
    }
    $id = isset($f['objeto_id']) ? trim((string) $f['objeto_id']) : '';
    $cat = isset($f['categoria']) ? trim((string) $f['categoria']) : '';
    $partes = array();
    foreach (array($id, $cat, isset($f['subcategoria']) ? trim((string) $f['subcategoria']) : '') as $p) {
        if ($p !== '') {
            $partes[] = opg_objetos_vh_h($p);
        }
    }
    if (isset($f['tier']) && trim((string) $f['tier']) !== '') {
        $partes[] = 'Tier ' . opg_objetos_vh_h(opg_objetos_vh_plano($f['tier'], 10));
    }
    $stats = '';
    foreach (array('berries' => 'Valor', 'espacios' => 'Espacios', 'dano' => 'Daño', 'bloqueo' => 'Bloqueo', 'alcance' => 'Alcance') as $k => $rotulo) {
        if (!isset($f[$k]) || trim((string) $f[$k]) === '') {
            continue;
        }
        $valor = opg_objetos_vh_plano($f[$k]);
        if ($valor === '') {
            continue;
        }
        if (in_array($k, array('berries', 'espacios'), true) && opg_objetos_vh_es_entero($valor)) {
            $valor = opg_objetos_vh_miles((int) $valor);
        }
        $stats .= '<div><dt>' . $rotulo . '</dt><dd>' . opg_objetos_vh_h($valor) . '</dd></div>';
    }
    $imagen = '';
    foreach (array('imagen_avatar', 'imagen', 'icono') as $k) {
        if (isset($f[$k]) && opg_objetos_vh_imagen_segura($f[$k]) !== '') {
            $imagen = $f[$k];
            break;
        }
    }
    $enlaces = '';
    if ($visible && $id !== '' && opg_objetos_vh_en_catalogo(array('objeto_id' => $id, 'categoria' => $cat))) {
        $enlaces .= '<a class="opg-chip" href="/op/objetos.php?objeto=' . opg_objetos_vh_h(rawurlencode($id)) . '#' . opg_objetos_vh_h(rawurlencode($id))
            . '"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> Ver en el catálogo</a>';
    }
    if ($ctx['es_staff'] && $id !== '') {
        $enlaces .= '<a class="opg-chip" href="/op/staff/objetos_modificar.php?objeto_id=' . opg_objetos_vh_h(rawurlencode($id))
            . '"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Editar (staff)</a>';
    }
    return '<section class="ho-ficha" aria-label="Estado actual del objeto"><span class="ho-ficha__titulo">Estado actual</span>'
        . '<div class="ho-ficha__cuerpo">' . opg_objetos_vh_miniatura($imagen, $cat, 72)
        . '<div class="ho-ficha__datos"><strong class="ho-ficha__nombre">' . opg_objetos_vh_h(isset($f['nombre']) ? $f['nombre'] : '') . '</strong>'
        . '<span class="ho-ficha__clasificacion">' . implode(' · ', $partes) . '</span>'
        . ($stats !== '' ? '<dl class="ho-ficha__stats">' . $stats . '</dl>' : '') . '</div>'
        . ($enlaces !== '' ? '<div class="ho-ficha__enlaces">' . $enlaces . '</div>' : '') . '</div></section>';
}

/** Banda del renombrado: ID anterior y nuevo (de la fila objeto_id o, si no, de los alias de la vista). */
function opg_objetos_vh_renombre($v)
{
    $viejo = '';
    $nuevo = '';
    if (isset($v['filas']) && is_array($v['filas'])) {
        foreach ($v['filas'] as $f) {
            if (isset($f['campo']) && $f['campo'] === 'objeto_id') {
                $viejo = trim((string) $f['antes']);
                $nuevo = trim((string) $f['despues']);
            }
        }
    }
    if ($viejo === '' && $nuevo === '' && isset($v['alias'][0], $v['alias'][1])) {
        $viejo = (string) $v['alias'][0];
        $nuevo = (string) $v['alias'][1];
    }
    if ($viejo === '' || $nuevo === '') {
        return '';
    }
    return '<div class="ho-renombre"><span class="ho-renombre__titulo">El ID del objeto cambió</span><div class="ho-renombre__ids">'
        . '<span class="ct-chip ct-chip--id"><span class="ho-oculto">ID anterior: </span>' . opg_objetos_vh_h($viejo) . '</span>'
        . '<i class="fa-solid fa-arrow-right" aria-hidden="true"></i>'
        . '<span class="ct-chip ct-chip--id"><span class="ho-oculto">ID nuevo: </span>' . opg_objetos_vh_h($nuevo) . '</span></div>'
        . '<p>El historial de los dos ID es el mismo. Buscar cualquiera de ellos muestra todos sus cambios.</p></div>';
}

/** "Estado tras el cambio" de un registro antiguo de actualización. */
function opg_objetos_vh_estado_tras($v)
{
    if (empty($v['estado_tras']) || !is_array($v['estado_tras'])) {
        return '';
    }
    $campos = opg_objetos_cambio_campos();
    $dl = '';
    foreach ($campos as $col => $info) {
        if ($col === 'crafteo_usuarios' || !isset($v['estado_tras'][$col]) || trim((string) $v['estado_tras'][$col]) === '') {
            continue;
        }
        $dl .= '<dt>' . opg_objetos_vh_h(opg_objetos_vh_etiqueta($col, $info['etiqueta'])) . '</dt><dd>'
            . opg_objetos_vh_valor_html($col, $v['estado_tras'][$col], false, false) . '</dd>';
    }
    if ($dl === '') {
        return '';
    }
    return '<span class="ho-ficha__titulo">Estado tras el cambio</span><dl class="ho-estado-tras">' . $dl . '</dl>';
}

// ── La entrada ────────────────────────────────────────────────────────────────────────────────────

/**
 * HTML de una entrada (article) a partir de una vista de opg_objetos_hist_vista(). Cadena vacía si la vista no es
 * válida. Ver $ctx en la cabecera del archivo.
 */
function opg_objetos_vh_entrada($v, $ctx = array())
{
    $tipos = opg_objetos_vh_tipos();
    if (!is_array($v) || !isset($v['tipo'], $v['cabecera'], $v['audit_id']) || !is_array($v['cabecera']) || !isset($tipos[$v['tipo']])) {
        return '';
    }
    $ctx = opg_objetos_vh_ctx($ctx);
    $tipo = $v['tipo'];
    $info = $tipos[$tipo];
    $cab = $v['cabecera'];
    $n = (int) $v['audit_id'];
    $id_art = 'cambio-' . $n;
    $es_antiguo = strncmp($tipo, 'antiguo_', 8) === 0;
    $moderno_sin_tabla = in_array($tipo, array('retirada', 'deja_catalogo', 'antiguo_retirada'), true);
    $dos = in_array($tipo, array('alta', 'nuevo_catalogo', 'antiguo_alta'), true);

    $filas = $moderno_sin_tabla ? array() : opg_objetos_vh_filas_pintables($v, $ctx);
    $cortas = array();
    $largas = array();
    $grupos_presentes = array();
    foreach ($filas as $f) {
        $grupos_presentes[$f['grupo']] = $f['grupo_etiqueta'];
        if (opg_objetos_vh_es_larga($f)) {
            $largas[] = $f;
        } else {
            $cortas[] = $f;
        }
    }
    $total = count($filas);
    $texto_tipo = opg_objetos_vh_titulo_tipo($tipo, $filas);
    $nombre = isset($cab['nombre']) ? (string) $cab['nombre'] : '';

    // Entrada solo para el staff (sin ningún campo público): borde discontinuo.
    $publicos = count(isset($v['lineas']) && is_array($v['lineas']) ? $v['lineas'] : array());
    foreach ($filas as $f) {
        if ($f['clase'] !== 'solo_staff' && $f['clase'] !== 'desconocida') {
            $publicos++;
        }
    }
    $solo_staff = $ctx['es_staff'] && !empty($v['solo_staff']) && $publicos === 0;

    // Cabecera.
    $meta = '';
    if (isset($cab['objeto_id']) && trim((string) $cab['objeto_id']) !== '') {
        $meta .= '<span class="ct-chip ct-chip--id">' . opg_objetos_vh_h($cab['objeto_id']) . '</span>';
    }
    $cat = isset($cab['categoria']) ? trim((string) $cab['categoria']) : '';
    if ($cat !== '') {
        $meta .= '<span class="ct-chip"><i class="fa-solid ' . opg_objetos_vh_icono_categoria($cat) . '" aria-hidden="true"></i> ' . opg_objetos_vh_h($cat) . '</span>';
    }
    if (isset($cab['subcategoria']) && trim((string) $cab['subcategoria']) !== '') {
        $meta .= '<span class="ct-chip">' . opg_objetos_vh_h(trim((string) $cab['subcategoria'])) . '</span>';
    }
    if (isset($cab['tier']) && trim((string) $cab['tier']) !== '') {
        $meta .= '<span class="ct-chip">Tier ' . opg_objetos_vh_h(trim((string) $cab['tier'])) . '</span>';
    }
    $meta .= opg_objetos_vh_marcas($v);
    if (isset($grupos_presentes['mercado_negro'])) {
        $meta .= opg_objetos_vh_chip_negro();
    }
    $campos_afectados = array();
    if ($tipo === 'antiguo_actualizacion') {
        $campos_afectados[] = 'Detalle no conservado';
    } elseif (!$es_antiguo) {
        foreach ($grupos_presentes as $et) {
            $campos_afectados[] = $et;
        }
    }
    $campos_html = '';
    if ($campos_afectados) {
        $visibles = array_slice($campos_afectados, 0, 4);
        if (count($campos_afectados) > 4) {
            $visibles[] = '+' . (count($campos_afectados) - 4);
        }
        $campos_html = '<div class="ct-campos" aria-label="Campos afectados">';
        foreach ($visibles as $c) {
            $campos_html .= '<span>' . opg_objetos_vh_h($c) . '</span>';
        }
        $campos_html .= '</div>';
    }
    $fecha = opg_objetos_vh_fecha(isset($v['tiempo']) ? $v['tiempo'] : '');
    $fecha_html = $fecha
        ? '<div class="ct-fecha"><strong><time datetime="' . opg_objetos_vh_h($fecha[0]) . '">' . opg_objetos_vh_h($fecha[1]) . '</time></strong><span>'
            . opg_objetos_vh_h($fecha[2]) . '</span></div>'
        : '<div class="ct-fecha"><span>Fecha no conservada</span></div>';
    $miniatura_extra = $tipo === 'retirada' || $tipo === 'antiguo_retirada' ? 'ho-miniatura--retirada' : '';

    $html = '<article class="ct-entrada ho-entrada ho-entrada--' . $info['clase'] . ($solo_staff ? ' ho-entrada--solo-staff' : '')
        . '" id="' . $id_art . '" aria-labelledby="' . $id_art . '-titulo">';
    $html .= '<header class="ct-entrada__cabecera"><div class="ho-cabecera">'
        . opg_objetos_vh_miniatura(isset($cab['imagen']) ? $cab['imagen'] : '', $cat, 56, $miniatura_extra)
        . '<div class="ho-cabecera__texto"><span class="ct-accion ho-accion"><span class="ho-insignia ho-insignia--' . $info['clase']
        . '"><i class="fa-solid ' . $info['icono'] . '" aria-hidden="true"></i></span>' . opg_objetos_vh_h($texto_tipo) . '</span>'
        . '<h3 id="' . $id_art . '-titulo">' . opg_objetos_vh_h($nombre) . '</h3>'
        . ($meta !== '' ? '<div class="ct-meta">' . $meta . '</div>' : '') . $campos_html . '</div></div>' . $fecha_html . '</header>';
    $html .= opg_objetos_vh_avisos($v);
    if ($ctx['es_staff'] && !empty($v['solo_staff']) && isset($v['motivo_staff']) && trim((string) $v['motivo_staff']) !== '') {
        $html .= '<p class="ho-nota ho-nota--staff"><i class="fa-solid fa-lock" aria-hidden="true"></i> Solo lo ve el staff: '
            . opg_objetos_vh_h($v['motivo_staff']) . '.</p>';
    }

    // Resumen y cuerpo.
    switch ($tipo) {
        case 'alta':
            $resumen = 'Ver valores iniciales (' . $total . ($total === 1 ? ' campo)' : ' campos)');
            break;
        case 'nuevo_catalogo':
            $resumen = 'Ver valores actuales (' . $total . ($total === 1 ? ' campo)' : ' campos)');
            break;
        case 'actualizacion':
            $resumen = $total > 0 ? 'Ver cambios (' . $total . ($total === 1 ? ' campo)' : ' campos)') : 'Ver detalle';
            break;
        case 'renombrado':
            $resumen = 'Ver detalle del renombre';
            break;
        case 'retirada':
            $resumen = 'Ver detalle de la retirada';
            break;
        case 'deja_catalogo':
            $resumen = 'Ver detalle';
            break;
        default:
            $resumen = 'Ver registro antiguo';
    }
    $icono_resumen = $es_antiguo ? 'fa-clock-rotate-left' : 'fa-code-compare';

    $cuerpo = opg_objetos_vh_ficha($v, $ctx);
    $con_grupos = count($grupos_presentes) >= 2;
    switch ($tipo) {
        case 'retirada':
            $cuerpo .= '<div class="ho-retirada"><i class="fa-solid fa-box-archive" aria-hidden="true"></i><div><strong>Objeto retirado del catálogo</strong>'
                . '<span>Este objeto ya no forma parte del catálogo.</span></div></div>';
            break;
        case 'deja_catalogo':
            $cuerpo .= '<div class="ho-despublicado"><i class="fa-solid fa-eye-slash" aria-hidden="true"></i><div><strong>Ya no está en el catálogo</strong>'
                . '<span>Ya no se puede conseguir por las vías habituales. Si lo tienes, sigue funcionando.</span></div></div>';
            break;
        case 'antiguo_retirada':
            $cuerpo .= '<div class="ct-nota-historica"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><span>Registro antiguo: se retiró un elemento '
                . 'con este ID. El registro no guarda más datos.</span></div>';
            break;
        case 'antiguo_alta':
        case 'antiguo_actualizacion':
            $cuerpo .= '<div class="ct-nota-historica"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><span>'
                . ($tipo === 'antiguo_alta'
                    ? 'Registro antiguo: se conservan solo algunos valores iniciales.'
                    : 'Registro antiguo: el objeto se actualizó, pero en esa fecha no se guardaba qué cambió.')
                . '</span></div>';
            if ($tipo === 'antiguo_actualizacion') {
                $cuerpo .= opg_objetos_vh_estado_tras($v);
            } elseif ($filas) {
                $cuerpo .= '<span class="ho-ficha__titulo">Valores conservados</span>'
                    . opg_objetos_vh_tabla($cortas, $ctx, true, 'Valores conservados de ' . $nombre, 'Valor conservado', $con_grupos)
                    . opg_objetos_vh_bloques_largos($largas, true);
            }
            break;
        default:
            if ($tipo === 'renombrado') {
                $cuerpo .= opg_objetos_vh_renombre($v);
            }
            $caption = ($tipo === 'alta' ? 'Valores iniciales de ' : ($tipo === 'nuevo_catalogo' ? 'Valores actuales de ' : 'Cambios de ')) . $nombre;
            $cuerpo .= opg_objetos_vh_tabla($cortas, $ctx, $dos, $caption, 'Valor inicial', $con_grupos)
                . opg_objetos_vh_bloques_largos($largas, $dos);
    }
    $cuerpo .= opg_objetos_vh_lineas($v);

    // Pie.
    $verbo = array('alta' => 'Creado por', 'retirada' => 'Retirado por', 'renombrado' => 'Renombrado por',
        'antiguo_alta' => 'Creado por', 'antiguo_retirada' => 'Retirado por');
    $autor = isset($v['autor']) ? trim((string) $v['autor']) : '';
    $pie_autor = $autor !== ''
        ? (isset($verbo[$tipo]) ? $verbo[$tipo] : 'Actualizado por') . ' ' . opg_objetos_vh_h($autor)
        : 'Autor no conservado';
    $pie = '<footer class="ct-entrada__pie"><span>' . $pie_autor . '</span><nav aria-label="Enlaces de este cambio">'
        . '<a href="' . opg_objetos_vh_h($ctx['enlace_base']) . '#' . $id_art . '"><i class="fa-solid fa-link" aria-hidden="true"></i> Enlace permanente</a>';
    $f = $ctx['ficha'];
    if ($ctx['es_staff'] && $f !== null && !empty($f['existe']) && !empty($f['objeto_id']) && !$moderno_sin_tabla) {
        $pie .= '<a href="/op/staff/objetos_modificar.php?objeto_id=' . opg_objetos_vh_h(rawurlencode((string) $f['objeto_id']))
            . '"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Editar (staff)</a>';
    }
    $pie .= '</nav></footer>';

    $html .= '<details class="ct-detalles"><summary><span><i class="fa-solid ' . $icono_resumen . '" aria-hidden="true"></i> ' . opg_objetos_vh_h($resumen)
        . '</span><i class="fa-solid fa-chevron-down ct-chevron" aria-hidden="true"></i></summary><div class="ct-detalles__cuerpo">'
        . $cuerpo . $pie . '</div></details></article>';
    return $html;
}

/** Varias entradas seguidas (las que no se pueden pintar se saltan). */
function opg_objetos_vh_entradas($vistas, $ctx = array())
{
    $html = '';
    if (is_array($vistas)) {
        foreach ($vistas as $v) {
            $html .= opg_objetos_vh_entrada($v, $ctx);
        }
    }
    return $html;
}

// ══════════════════════════════════════════════════════════════════════════════════════════════════
// Página pública op/historial_objetos.php (#50)
//
// Parámetros, filtros, chips, filtros activos, paginación, estados y, al final, la consulta y la construcción
// de las variables de la plantilla `op_historial_objetos`. Todo es lógica pura salvo opg_objetos_vh_consultar() y
// opg_objetos_vh_consultar_nombres(), que reciben la base de datos como $db (el objeto de MyBB o un doble de pruebas), solo
// leen y nunca seleccionan `razon` ni `staff`.
// ══════════════════════════════════════════════════════════════════════════════════════════════════

/** Despliegue de #43 (2026-12-10 16:26:55, hora de Madrid): desde entonces cada cambio se guarda con comparación. */
if (!defined('OPG_OBJETOS_CAMBIO_INICIO')) {
    define('OPG_OBJETOS_CAMBIO_INICIO', 1796916415);
}
const OPG_OBJETOS_VH_POR_PAGINA = 25;
const OPG_OBJETOS_VH_TOPE = 5000;
const OPG_OBJETOS_VH_URL = '/op/historial_objetos.php';

// ── Parámetros ────────────────────────────────────────────────────────────────────────────────────

/** Valores neutros de todos los parámetros (214-DP 8). `cambio` 0 significa ausente. */
function opg_objetos_vh_neutros()
{
    return array('q' => '', 'periodo' => '90', 'accion' => 'todas', 'orden' => 'recientes', 'categoria' => '',
        'subcategoria' => '', 'tier' => '', 'campo' => '', 'autor' => '', 'formato' => 'todos', 'alcance' => 'todos',
        'cambio' => 0, 'pagina' => 1);
}

function opg_objetos_vh_categorias()
{
    return array('Armas', 'Materiales', 'Utensilios', 'Consumibles', 'Especiales', 'Estructuras', 'Transportes');
}

function opg_objetos_vh_periodos()
{
    return array('7' => '7 días', '30' => '30 días', '90' => '90 días', 'todo' => 'Todo el historial');
}

function opg_objetos_vh_ordenes()
{
    return array('recientes' => 'Más recientes', 'antiguos' => 'Más antiguos');
}

function opg_objetos_vh_formatos()
{
    return array('todos' => 'Todos', 'estructurado' => 'Comparación moderna', 'legacy' => 'Registro antiguo');
}

function opg_objetos_vh_acciones()
{
    return array('todas' => 'Todos', 'creado' => 'Nuevos', 'modificado' => 'Actualizados', 'renombrado' => 'Renombrados', 'retirado' => 'Retirados');
}

/** Grupos de campo que puede elegir un visor: los nueve del Game Designer, con Reservado solo para el staff. */
function opg_objetos_vh_grupos_filtro($es_staff)
{
    $g = opg_objetos_cambio_grupos();
    if (!$es_staff) {
        unset($g['reservado']);
    }
    return $g;
}

/**
 * Lee y valida los parámetros de la URL (214-DP 8). $entrada: parámetro => valor crudo (por ejemplo $_GET; un array
 * o cualquier cosa que no sea texto cuenta como manipulado). Devuelve array(filtros, invalido, pide_sesion):
 * `invalido` si algún valor no vale (vuelve a su neutro y la página lo avisa), `pide_sesion` si llegó alcance=mios
 * sin sesión. Solo `periodo` (lista fija) y `cambio` (entero) pueden llegar a SQL. Con `cambio` el resto se ignora.
 */
function opg_objetos_vh_leer_parametros($entrada, $es_staff = false, $con_sesion = false)
{
    $f = opg_objetos_vh_neutros();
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
        if (!mb_check_encoding($v, 'UTF-8') || preg_match('/[\x00-\x1f\x7f]/', $v) === 1 || mb_strlen($v, 'UTF-8') > $max) {
            $invalido = true;
            return;
        }
        $f[$k] = $v;
    };

    $q = $leer('q');
    if ($q !== '' && mb_check_encoding($q, 'UTF-8')) {
        $q = trim(preg_replace('/[\x00-\x1f\x7f]+/', ' ', $q));
        $f['q'] = mb_substr($q, 0, 120, 'UTF-8');
    }
    $lista('periodo', array_map('strval', array_keys(opg_objetos_vh_periodos())));
    $lista('accion', array_keys(opg_objetos_vh_acciones()));
    $lista('orden', array_keys(opg_objetos_vh_ordenes()));
    $lista('formato', array_keys(opg_objetos_vh_formatos()));
    $lista('campo', array_keys(opg_objetos_vh_grupos_filtro($es_staff)));

    $cat = $leer('categoria');
    if ($cat !== '') {
        $hallada = '';
        foreach (opg_objetos_vh_categorias() as $c) {
            if (strcasecmp($c, $cat) === 0) {
                $hallada = $c;
            }
        }
        if ($hallada === '') {
            $invalido = true;
        } else {
            $f['categoria'] = $hallada;
        }
    }
    $forma('subcategoria', 80);
    $forma('autor', 100);
    $t = $leer('tier');
    if ($t !== '') {
        if (ctype_digit($t) && strlen($t) <= 2) {
            $f['tier'] = (string) (int) $t;
        } else {
            $invalido = true;
        }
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
    $c = $leer('cambio');
    if ($c !== '' && ctype_digit($c) && strlen($c) <= 9 && (int) $c > 0) {
        $f['cambio'] = (int) $c;
    }
    $p = $leer('pagina');
    if ($p !== '' && ctype_digit($p) && strlen($p) <= 6) {
        $f['pagina'] = max(1, (int) $p);
    }
    if ($f['cambio'] > 0) {
        $f = array_merge(opg_objetos_vh_neutros(), array('cambio' => $f['cambio']));
        $invalido = false;
        $pide_sesion = false;
    }
    return array('filtros' => $f, 'invalido' => $invalido, 'pide_sesion' => $pide_sesion);
}

/** ¿Hay algún filtro que recorte resultados? (el periodo, el orden y la página no cuentan). */
function opg_objetos_vh_hay_filtros($f)
{
    $n = opg_objetos_vh_neutros();
    foreach (array('q', 'accion', 'categoria', 'subcategoria', 'tier', 'campo', 'autor', 'formato', 'alcance') as $k) {
        if ($f[$k] !== $n[$k]) {
            return true;
        }
    }
    return false;
}

/** ¿Algún filtro del bloque avanzado está activo? (abre el `details`, req. 25). */
function opg_objetos_vh_avanzados_activos($f)
{
    $n = opg_objetos_vh_neutros();
    foreach (array('categoria', 'subcategoria', 'tier', 'campo', 'autor', 'formato', 'alcance') as $k) {
        if ($f[$k] !== $n[$k]) {
            return true;
        }
    }
    return false;
}

/**
 * URL de la página con los filtros $f (más los cambios $sobre), sin los parámetros neutros ni `cambio`. La página
 * solo va si es mayor que 1. $html: con `&amp;` (para href) o con `&` (para pruebas).
 */
function opg_objetos_vh_url($f, $sobre = array(), $html = true)
{
    $f = array_merge($f, $sobre);
    $n = opg_objetos_vh_neutros();
    $orden = array('q', 'periodo', 'accion', 'orden', 'categoria', 'subcategoria', 'tier', 'campo', 'autor', 'formato', 'alcance', 'pagina');
    $params = array();
    foreach ($orden as $k) {
        if (isset($f[$k]) && (string) $f[$k] !== (string) $n[$k]) {
            $params[$k] = (string) $f[$k];
        }
    }
    $query = http_build_query($params, '', '&');
    if ($query === '') {
        return OPG_OBJETOS_VH_URL;
    }
    return OPG_OBJETOS_VH_URL . '?' . ($html ? str_replace('&', '&amp;', $query) : $query);
}

// ── Tipos de entrada y filtros sobre vistas ───────────────────────────────────────────────────────

/** Valor de `accion=` al que pertenece un tipo de vista (214-DP 8; "Nuevo en el catálogo" cuenta como nuevo). */
function opg_objetos_vh_accion_de_tipo($tipo)
{
    $mapa = array('alta' => 'creado', 'nuevo_catalogo' => 'creado', 'antiguo_alta' => 'creado',
        'actualizacion' => 'modificado', 'antiguo_actualizacion' => 'modificado', 'deja_catalogo' => 'modificado',
        'renombrado' => 'renombrado', 'retirada' => 'retirado', 'antiguo_retirada' => 'retirado');
    return isset($mapa[$tipo]) ? $mapa[$tipo] : 'modificado';
}

/**
 * Elemento filtrable: la vista (ya filtrada para el visor) más lo que necesita la página. $obj: id interno del
 * objeto de la entrada (0 si no se resolvió); $fila: fila actual del catálogo o null; $nombres: uid => nombre de
 * personaje, para que la búsqueda encuentre los nombres de `crafteo_usuarios`. $ids_objeto: todos los id que ha tenido el
 * objeto (mapa de alias, consulta sin periodo): así el historial de un objeto renombrado es uno solo aunque el
 * renombre quede fuera del periodo.
 */
function opg_objetos_vh_item($v, $obj = 0, $fila = null, $nombres = array(), $ids_objeto = array())
{
    $texto = opg_objetos_hist_texto_busqueda($v);
    $alias = $v['alias'];
    foreach ($ids_objeto as $a) {
        if (is_string($a) && $a !== '' && !in_array($a, $alias, true)) {
            $alias[] = $a;
            $texto .= "\n" . $a;
        }
    }
    if ($nombres) {
        foreach (opg_objetos_vh_uids_necesarios(array($v)) as $u) {
            if (isset($nombres[$u]) && trim((string) $nombres[$u]) !== '') {
                $texto .= "\n" . $nombres[$u];
            }
        }
    }
    $cab = $v['cabecera'];
    $sub = isset($cab['subcategoria']) ? trim((string) $cab['subcategoria']) : '';
    // La subcategoría del registro solo existe si el cambio la tocó: para filtrar se completa con la fila actual.
    if ($sub === '' && is_array($fila) && !in_array($v['tipo'], array('retirada', 'deja_catalogo', 'antiguo_retirada'), true)
        && isset($fila['subcategoria'])) {
        $sub = trim((string) $fila['subcategoria']);
    }
    return array('v' => $v, 'obj' => (int) $obj, 'fila' => is_array($fila) ? $fila : null, 'texto' => $texto, 'alias' => $alias,
        'cat' => isset($cab['categoria']) ? trim((string) $cab['categoria']) : '', 'subcat' => $sub,
        'tier' => isset($cab['tier']) ? trim((string) $cab['tier']) : '');
}

function opg_objetos_vh_es_antiguo($v)
{
    return isset($v['formato']) && $v['formato'] === 'legacy';
}

/** Marcas que hacen que una entrada cuente como "mis objetos". */
function opg_objetos_vh_es_mio($v)
{
    return (bool) array_intersect(isset($v['marcas']) ? $v['marcas'] : array(), array('tuyo', 'tuyo_oculto', 'copia', 'cambio_staff'));
}

/**
 * Elementos que cumplen los filtros $f. $ignorar: claves que no se aplican (por ejemplo accion y formato para los
 * recuentos de los chips). La búsqueda encuentra el texto visible y, por los alias visibles, todo el historial de un
 * objeto renombrado (112-R 14). `cambio`, `orden` y `pagina` no se aplican aquí.
 */
function opg_objetos_vh_filtrar($items, $f, $ignorar = array())
{
    $usa = function ($k) use ($ignorar) {
        return !in_array($k, $ignorar, true);
    };
    $q = $usa('q') ? trim((string) $f['q']) : '';
    $ids_q = array();
    if ($q !== '') {
        foreach ($items as $it) {
            if ($it['obj'] > 0 && !isset($ids_q[$it['obj']])) {
                foreach ($it['alias'] as $a) {
                    if (mb_stripos((string) $a, $q, 0, 'UTF-8') !== false) {
                        $ids_q[$it['obj']] = true;
                        break;
                    }
                }
            }
        }
    }
    $salida = array();
    foreach ($items as $it) {
        $v = $it['v'];
        if ($usa('accion') && $f['accion'] !== 'todas' && opg_objetos_vh_accion_de_tipo($v['tipo']) !== $f['accion']) {
            continue;
        }
        if ($usa('formato') && $f['formato'] !== 'todos' && ($f['formato'] === 'legacy') !== opg_objetos_vh_es_antiguo($v)) {
            continue;
        }
        if ($usa('categoria') && $f['categoria'] !== '' && strcasecmp($it['cat'], $f['categoria']) !== 0) {
            continue;
        }
        if ($usa('subcategoria') && $f['subcategoria'] !== '' && mb_strtolower($it['subcat'], 'UTF-8') !== mb_strtolower($f['subcategoria'], 'UTF-8')) {
            continue;
        }
        if ($usa('tier') && $f['tier'] !== '' && $it['tier'] !== $f['tier']) {
            continue;
        }
        if ($usa('campo') && $f['campo'] !== '' && !in_array($f['campo'], $v['grupos'], true)) {
            continue;
        }
        if ($usa('autor') && $f['autor'] !== '' && strcasecmp(trim((string) $v['autor']), $f['autor']) !== 0) {
            continue;
        }
        if ($usa('alcance') && $f['alcance'] === 'mios' && !opg_objetos_vh_es_mio($v)) {
            continue;
        }
        if ($q !== '' && mb_stripos($it['texto'], $q, 0, 'UTF-8') === false && !($it['obj'] > 0 && isset($ids_q[$it['obj']]))) {
            continue;
        }
        $salida[] = $it;
    }
    return $salida;
}

/** Ordena por id de auditoría (único: sin empates). */
function opg_objetos_vh_ordenar($items, $orden)
{
    usort($items, function ($a, $b) use ($orden) {
        $d = $a['v']['audit_id'] - $b['v']['audit_id'];
        return $orden === 'antiguos' ? $d : -$d;
    });
    return $items;
}

/** Página pedida: array(items, pagina real, paginas, desde, hasta, total). La página se limita a [1, paginas]. */
function opg_objetos_vh_paginar($items, $pagina, $por_pagina = OPG_OBJETOS_VH_POR_PAGINA)
{
    $total = count($items);
    $paginas = max(1, (int) ceil($total / $por_pagina));
    $pagina = min(max(1, (int) $pagina), $paginas);
    $desde = ($pagina - 1) * $por_pagina;
    return array('items' => array_slice($items, $desde, $por_pagina), 'pagina' => $pagina, 'paginas' => $paginas,
        'desde' => $total > 0 ? $desde + 1 : 0, 'hasta' => min($total, $desde + $por_pagina), 'total' => $total);
}

/** Opciones que salen de los elementos visibles: autores, subcategorías por categoría y tiers. */
function opg_objetos_vh_opciones_dinamicas($items)
{
    $autores = array();
    $subs = array();
    $tiers = array();
    foreach ($items as $it) {
        $a = trim((string) $it['v']['autor']);
        if ($a !== '') {
            $autores[mb_strtolower($a, 'UTF-8')] = $a;
        }
        if ($it['subcat'] !== '') {
            $cat = $it['cat'] !== '' ? $it['cat'] : 'Otras';
            $subs[$cat][mb_strtolower($it['subcat'], 'UTF-8')] = $it['subcat'];
        }
        if ($it['tier'] !== '' && ctype_digit($it['tier'])) {
            $tiers[(int) $it['tier']] = (string) (int) $it['tier'];
        }
    }
    natcasesort($autores);
    ksort($tiers);
    ksort($subs);
    foreach ($subs as $c => $lista) {
        natcasesort($lista);
        $subs[$c] = array_values($lista);
    }
    return array('autores' => array_values($autores), 'subcategorias' => $subs, 'tiers' => array_values($tiers));
}

// ── HTML de los controles ─────────────────────────────────────────────────────────────────────────

/** `<option>`s. $pares: valor => etiqueta. Un valor elegido que no está en la lista se añade (no se pierde al reenviar). */
function opg_objetos_vh_html_opciones($pares, $elegido, $primera = null)
{
    $elegido = (string) $elegido;
    $html = $primera !== null ? '<option value="">' . opg_objetos_vh_h($primera) . '</option>' : '';
    $visto = false;
    foreach ($pares as $valor => $etiqueta) {
        $valor = (string) $valor;
        $sel = $elegido !== '' && $valor === $elegido;
        $visto = $visto || $sel;
        $html .= '<option value="' . opg_objetos_vh_h($valor) . '"' . ($sel ? ' selected' : '') . '>' . opg_objetos_vh_h($etiqueta) . '</option>';
    }
    if ($elegido !== '' && !$visto) {
        $html .= '<option value="' . opg_objetos_vh_h($elegido) . '" selected>' . opg_objetos_vh_h($elegido) . '</option>';
    }
    return $html;
}

/** Subcategorías agrupadas por categoría (`optgroup`). */
function opg_objetos_vh_html_subcategorias($grupos, $elegido)
{
    $html = '<option value="">Todas las subcategorías</option>';
    $visto = false;
    foreach ($grupos as $cat => $lista) {
        $html .= '<optgroup label="' . opg_objetos_vh_h($cat) . '">';
        foreach ($lista as $sub) {
            $sel = $elegido !== '' && mb_strtolower($sub, 'UTF-8') === mb_strtolower($elegido, 'UTF-8');
            $visto = $visto || $sel;
            $html .= '<option value="' . opg_objetos_vh_h($sub) . '"' . ($sel ? ' selected' : '') . '>' . opg_objetos_vh_h($sub) . '</option>';
        }
        $html .= '</optgroup>';
    }
    if ($elegido !== '' && !$visto) {
        $html .= '<option value="' . opg_objetos_vh_h($elegido) . '" selected>' . opg_objetos_vh_h($elegido) . '</option>';
    }
    return $html;
}

/**
 * Chips de tipo de cambio (214-UI 2.3). Cada chip es el enlace que da el resultado que cuenta: conserva los demás
 * filtros y vuelve a la página 1. Con 0 resultados, un chip que no está activo no es enlace.
 */
function opg_objetos_vh_chips($items, $f)
{
    $def = array(
        array('Todos', 'fa-layer-group', 'todas', array('accion' => 'todas', 'formato' => 'todos')),
        array('Nuevos', 'fa-plus', 'alta', array('accion' => 'creado')),
        array('Actualizados', 'fa-pen', 'modificacion', array('accion' => 'modificado')),
        array('Renombrados', 'fa-arrow-right-arrow-left', 'renombrado', array('accion' => 'renombrado')),
        array('Retirados', 'fa-box-archive', 'retirada', array('accion' => 'retirado')),
        array('Registros antiguos', 'fa-clock-rotate-left', 'antiguo', array('accion' => 'todas', 'formato' => 'legacy')),
    );
    $html = '<nav class="ho-chips" aria-label="Filtrar por tipo de cambio"><span class="ho-chips__titulo" id="ho-chips-titulo">Tipo de cambio</span>';
    foreach ($def as $i => $d) {
        $destino = array_merge($f, $d[3], array('pagina' => 1));
        $n = count(opg_objetos_vh_filtrar($items, $destino));
        if ($i === 0) {
            $activo = $f['accion'] === 'todas' && $f['formato'] === 'todos';
        } elseif ($i === 5) {
            $activo = $f['formato'] === 'legacy' && $f['accion'] === 'todas';
        } else {
            $activo = $f['accion'] === $d[3]['accion'];
        }
        $interior = '<span class="ho-insignia ho-insignia--' . $d[2] . '"><i class="fa-solid ' . $d[1] . '" aria-hidden="true"></i></span>'
            . opg_objetos_vh_h($d[0]) . ' <span class="ho-chip-accion__n">' . opg_objetos_vh_miles($n) . '</span>';
        if ($n === 0 && !$activo) {
            $html .= '<span class="ho-chip-accion ho-chip-accion--vacia" aria-disabled="true">' . $interior . '</span>';
        } else {
            $html .= '<a class="ho-chip-accion' . ($activo ? ' ho-chip-accion--activa' : '') . '"' . ($activo ? ' aria-current="true"' : '')
                . ' href="' . opg_objetos_vh_url($destino) . '">' . $interior . '</a>';
        }
    }
    return $html . '</nav>';
}

/** Filtros activos: clave => array(texto visible, nombre accesible), para poder quitarlos uno a uno (112-R 27). */
function opg_objetos_vh_filtros_activos_lista($f)
{
    $n = opg_objetos_vh_neutros();
    $l = array();
    if ($f['q'] !== '') {
        $l['q'] = array('Búsqueda: ' . $f['q'], 'Búsqueda ' . $f['q']);
    }
    if ($f['periodo'] !== $n['periodo']) {
        $t = $f['periodo'] === 'todo' ? 'Todo el historial' : 'Últimos ' . $f['periodo'] . ' días';
        $l['periodo'] = array($t, 'Periodo ' . $t);
    }
    if ($f['accion'] !== 'todas') {
        $a = opg_objetos_vh_acciones();
        $l['accion'] = array('Tipo: ' . $a[$f['accion']], 'Tipo ' . $a[$f['accion']]);
    }
    if ($f['orden'] !== 'recientes') {
        $l['orden'] = array('Más antiguos primero', 'Orden más antiguos primero');
    }
    foreach (array('categoria' => 'Categoría', 'subcategoria' => 'Subcategoría', 'autor' => 'Responsable') as $k => $et) {
        if ($f[$k] !== '') {
            $l[$k] = array($et . ': ' . $f[$k], $et . ' ' . $f[$k]);
        }
    }
    if ($f['tier'] !== '') {
        $l['tier'] = array('Tier: ' . $f['tier'], 'Tier ' . $f['tier']);
    }
    if ($f['campo'] !== '') {
        $g = opg_objetos_cambio_grupos();
        $e = isset($g[$f['campo']]) ? $g[$f['campo']] : $f['campo'];
        $l['campo'] = array('Campo: ' . $e, 'Campo ' . $e);
    }
    if ($f['formato'] !== 'todos') {
        $fm = opg_objetos_vh_formatos();
        $l['formato'] = array('Registro: ' . $fm[$f['formato']], 'Registro ' . $fm[$f['formato']]);
    }
    if ($f['alcance'] === 'mios') {
        $l['alcance'] = array('Mis objetos', 'Mis objetos');
    }
    return $l;
}

function opg_objetos_vh_html_filtros_activos($f)
{
    $lista = opg_objetos_vh_filtros_activos_lista($f);
    if (!$lista) {
        return '';
    }
    $n = opg_objetos_vh_neutros();
    $html = '<div class="ct-filtros-activos" role="group" aria-label="Filtros activos">';
    foreach ($lista as $k => $d) {
        $html .= '<a class="ct-filtro-chip" href="' . opg_objetos_vh_url($f, array($k => $n[$k], 'pagina' => 1))
            . '" aria-label="' . opg_objetos_vh_h('Quitar filtro: ' . $d[1]) . '"><span>' . opg_objetos_vh_h($d[0])
            . '</span><i class="fa-solid fa-xmark" aria-hidden="true"></i></a>';
    }
    return $html . '<a class="ct-limpiar" href="' . OPG_OBJETOS_VH_URL . '">Limpiar todos</a></div>';
}

/** Paginación (solo con más de una página; conserva todos los filtros). */
function opg_objetos_vh_html_paginacion($f, $pagina, $paginas)
{
    if ($paginas <= 1) {
        return '';
    }
    $ant = $pagina > 1
        ? '<a class="ct-btn ct-btn--secundario" rel="prev" href="' . opg_objetos_vh_url($f, array('pagina' => $pagina - 1))
            . '"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Anterior</a>'
        : '<span></span>';
    $sig = $pagina < $paginas
        ? '<a class="ct-btn ct-btn--secundario" rel="next" href="' . opg_objetos_vh_url($f, array('pagina' => $pagina + 1))
            . '">Siguiente <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>'
        : '<span></span>';
    return '<nav class="ct-paginacion" aria-label="Páginas del historial">' . $ant . '<span>Página ' . (int) $pagina . ' de ' . (int) $paginas . '</span>' . $sig . '</nav>';
}

// ── Resumen, nota, avisos y estados ───────────────────────────────────────────────────────────────

/** Texto del periodo: "en los últimos 90 días" o "en todo el historial". */
function opg_objetos_vh_texto_periodo($periodo)
{
    return $periodo === 'todo' ? 'en todo el historial' : 'en los últimos ' . (int) $periodo . ' días';
}

/**
 * Texto del resumen (`ct-total`) con separador de miles (214-UI 4). $pag: resultado de opg_objetos_vh_paginar sobre
 * los resultados filtrados; $total_periodo: cambios visibles para el visor en el periodo.
 */
function opg_objetos_vh_texto_resumen($f, $pag, $total_periodo)
{
    $total = $pag['total'];
    $per = opg_objetos_vh_texto_periodo($f['periodo']);
    $palabra = function ($n) {
        return opg_objetos_vh_miles($n) . ($n === 1 ? ' cambio' : ' cambios');
    };
    $hay = opg_objetos_vh_hay_filtros($f);
    if ($total === 0) {
        return $hay ? '0 cambios · ' . $palabra($total_periodo) . ' ' . $per : '0 cambios ' . $per;
    }
    if (!$hay && $pag['paginas'] <= 1) {
        return $palabra($total) . ' ' . $per;
    }
    $base = 'Mostrando ' . opg_objetos_vh_miles($pag['desde']) . ' a ' . opg_objetos_vh_miles($pag['hasta']) . ' de ' . $palabra($total);
    return $hay ? $base . ' · ' . $palabra($total_periodo) . ' ' . $per : $base . ' ' . $per;
}

/** Nota de filtro no válido o de inicio de sesión (`p.ho-nota`), encima de los filtros activos. */
function opg_objetos_vh_html_nota($invalido, $pide_sesion)
{
    $html = '';
    if ($invalido) {
        $html .= '<p class="ho-nota"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <span>Algún filtro de la dirección no era válido y se ha restablecido.</span></p>';
    }
    if ($pide_sesion) {
        $html .= '<p class="ho-nota"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <span><a href="/member.php?action=login">Inicia sesión</a> para ver los cambios de tus objetos.</span></p>';
    }
    return $html;
}

/** Aviso único de registros antiguos, con la fecha del despliegue de #43. */
function opg_objetos_vh_html_aviso_antiguos()
{
    return '<p class="ho-nota"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <span>Antes del ' . opg_objetos_vh_my_date('d/m/Y', OPG_OBJETOS_CAMBIO_INICIO)
        . ' no se guardaba qué cambiaba en cada objeto. Esos registros aparecen como Registro antiguo.</span></p>';
}

/** Estado sin entradas (214-UI 4): vacío, sin resultados, mis objetos sin coincidencias o cambio no visible. */
function opg_objetos_vh_html_estado($f)
{
    $caja = function ($icono, $titulo, $texto, $boton) {
        return '<div class="ct-sin-resultados"><i class="fa-solid ' . $icono . '" aria-hidden="true"></i><strong>' . opg_objetos_vh_h($titulo) . '</strong>'
            . ($texto !== '' ? '<span>' . opg_objetos_vh_h($texto) . '</span>' : '') . $boton . '</div>';
    };
    $limpiar = '<a class="ct-btn ct-btn--primario" href="' . OPG_OBJETOS_VH_URL . '">Limpiar filtros</a>';
    if ($f['cambio'] > 0) {
        return $caja('fa-filter-circle-xmark', 'Sin cambios encontrados.', 'Prueba a quitar algún filtro o consulta todo el historial.', $limpiar);
    }
    if ($f['alcance'] === 'mios') {
        return $caja('fa-briefcase', 'Ninguno de tus objetos cambió en este periodo.', '', $limpiar);
    }
    if (opg_objetos_vh_hay_filtros($f)) {
        return $caja('fa-filter-circle-xmark', 'Sin cambios encontrados.', 'Prueba a quitar algún filtro o consulta todo el historial.', $limpiar);
    }
    $todo = $f['periodo'] === 'todo';
    return $caja('fa-box-open', 'Sin cambios en este periodo.',
        $todo ? 'Todavía no hay cambios registrados.' : 'Todavía no hay cambios del catálogo ' . opg_objetos_vh_texto_periodo($f['periodo']) . '.',
        $todo ? '' : '<a class="ct-btn ct-btn--primario" href="' . opg_objetos_vh_url($f, array('periodo' => 'todo', 'pagina' => 1)) . '">Ver todo el historial</a>');
}

function opg_objetos_vh_html_error()
{
    return '<p class="aviso err" role="alert">No se pudo cargar el historial. Inténtalo de nuevo en unos minutos.</p>';
}

// ── Días ──────────────────────────────────────────────────────────────────────────────────────────

/** Etiqueta del día de un registro: "Hoy", "Ayer" o "lunes 17/11/2026". $ahora inyectado (QA-24). */
function opg_objetos_vh_etiqueta_dia($tiempo, $ahora)
{
    $fecha = opg_objetos_vh_fecha($tiempo);
    if ($fecha === null) {
        return 'Fecha no conservada';
    }
    $dia = substr($fecha[0], 0, 10);
    if ($dia === opg_objetos_vh_my_date('Y-m-d', $ahora)) {
        return 'Hoy';
    }
    if ($dia === opg_objetos_vh_my_date('Y-m-d', $ahora - 86400)) {
        return 'Ayer';
    }
    $p = explode('-', $dia);
    $nombres = array('domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado');
    return $nombres[(int) date('w', mktime(12, 0, 0, (int) $p[1], (int) $p[2], (int) $p[0]))] . ' ' . $fecha[1];
}

/** Día (Y-m-d) de un registro, o '' si no tiene fecha. */
function opg_objetos_vh_dia($tiempo)
{
    $fecha = opg_objetos_vh_fecha($tiempo);
    return $fecha === null ? '' : substr($fecha[0], 0, 10);
}

/**
 * ¿El objeto está en el catálogo unificado? Copia de opg_oc_en_catalogo (objetos_catalogo.php, que ya carga esta
 * librería: requerirla de vuelta crearía una dependencia circular). tests/objetos/vista.php comprueba que ambas
 * coinciden. Regla: custom = 0, categoría de la lista blanca (sin Transportes) y id no excluido (LLST001, NEKA, CFF010%).
 */
function opg_objetos_vh_en_catalogo($fila)
{
    if (!is_array($fila)) {
        return false;
    }
    if (array_key_exists('custom', $fila) && trim((string) $fila['custom']) !== '0') {
        return false;
    }
    $cat = mb_strtolower(trim(isset($fila['categoria']) && !is_array($fila['categoria']) ? (string) $fila['categoria'] : ''), 'UTF-8');
    if (!in_array($cat, array('consumibles', 'armas', 'utensilios', 'estructuras', 'materiales', 'especiales'), true)) {
        return false;
    }
    $clave = opg_objetos_clave_id(isset($fila['objeto_id']) && !is_array($fila['objeto_id']) ? $fila['objeto_id'] : '');
    return !in_array($clave, array('LLST001', 'NEKA'), true) && strpos($clave, 'CFF010') !== 0;
}

// ── Ficha del estado actual ───────────────────────────────────────────────────────────────────────

/**
 * Ficha compacta (contexto de opg_objetos_vh_entrada) a partir de la fila actual del catálogo. Con enlace al
 * catálogo solo si el objeto es público hoy y está en el catálogo unificado (también los invisibles); si no, la entrada lleva la nota
 * "Este objeto ya no está en el catálogo público." (el staff ve la ficha sin enlace).
 */
function opg_objetos_vh_ficha_ctx($fila)
{
    if (!is_array($fila) || !isset($fila['objeto_id'])) {
        return array('existe' => false, 'visible' => false);
    }
    $politica = array_merge(opg_objetos_hist_politica(), array('excluir_cff010' => 'no'));
    $publico = opg_objetos_hist_es_publico(opg_objetos_instantanea($fila), $fila['objeto_id'], $politica);
    // Un objeto invisible también está en el catálogo unificado (#59): ya no cuenta `invisible`.
    $ficha = array('existe' => true, 'visible' => $publico && opg_objetos_vh_en_catalogo($fila));
    foreach (array('objeto_id', 'nombre', 'categoria', 'subcategoria', 'tier', 'berries', 'espacios', 'dano', 'bloqueo', 'alcance', 'imagen_avatar', 'imagen') as $k) {
        $ficha[$k] = isset($fila[$k]) && !is_array($fila[$k]) ? $fila[$k] : '';
    }
    return $ficha;
}

// ── Consulta (única parte con base de datos) ──────────────────────────────────────────────────────

/** Condición de periodo (solo 7, 30 y 90 llegan a SQL, como enteros de una lista fija); con `todo`, ninguna. */
function opg_objetos_vh_sql_periodo($periodo)
{
    if (!in_array((string) $periodo, array('7', '30', '90'), true)) {
        return '';
    }
    return ' AND `tiempo` >= DATE_SUB(NOW(), INTERVAL ' . (int) $periodo . ' DAY)';
}

/** Lee todas las filas de una consulta; false si la consulta falló (con hide_errors devuelve false en vez de cortar). */
function opg_objetos_vh_leer_filas($db, $sql)
{
    $q = $db->query($sql, 1);
    if ($q === false || $q === null) {
        return false;
    }
    $filas = array();
    while ($f = $db->fetch_array($q)) {
        $filas[] = $f;
    }
    return $filas;
}

/**
 * Lee de la base lo que la página necesita (214-DP 6.1), con como máximo seis consultas:
 *   1. registros nuevos del periodo (marca escapada; `log` completo, sin `razon` ni `staff`);
 *   2. registros antiguos del periodo (patrones de 214-DP 5.1; la retirada antigua solo para el staff);
 *   3. cabeceras de renombres y retiradas, sin periodo (no se ejecuta con periodo=todo: el mapa sale de la 1);
 *   4. inventario del visor con el id interno de cada objeto (solo con sesión y candidatos);
 *   5. estado actual de los objetos referidos (clave primaria; `objeto_id` solo para antiguos y bases de copias).
 * Devuelve array(error, modelos (modelo común confirmado con audit_id y tiempo), mapa (alias), inventario, filas, tope).
 * Se separan la consulta de registros nuevos y la de antiguos para que la primera use idx_hobj_log_tiempo (#48).
 */
function opg_objetos_vh_consultar($db, $f, $uid, $es_staff)
{
    $r = array('error' => false, 'modelos' => array(), 'mapa' => opg_objetos_alias_construir(array()), 'inventario' => array(),
        'filas' => array(), 'tope' => false);
    $fallo = function () use (&$r) {
        $r['error'] = true;
        $r['modelos'] = array();
        return $r;
    };
    $cambio = (int) $f['cambio'];
    $cond = $cambio > 0 ? ' AND `id` = ' . $cambio : opg_objetos_vh_sql_periodo($f['periodo']);
    $limite = ' ORDER BY `id` DESC LIMIT ' . (OPG_OBJETOS_VH_TOPE + 1);
    $columnas = '`id`, `tiempo`, `username`, `log`';

    // 1. Registros nuevos: la marca va escapada (el `_` de [CAMBIO_OBJETO] no es un comodín).
    $marca = $db->escape_string_like(OPG_OBJETOS_CAMBIO_MARCA);
    $nuevos = opg_objetos_vh_leer_filas($db, "SELECT {$columnas} FROM `mybb_op_audit_consola_mod` WHERE `log` LIKE '{$marca}%'{$cond}{$limite}");
    if ($nuevos === false) {
        return $fallo();
    }
    // 2. Registros antiguos (D-12 A). El `_` de t_cnica es un comodín a propósito (la tilde); el intérprete vuelve a comprobar.
    $patrones = array("`log` LIKE 'Nuevo objeto creado de objeto ID %'", "`log` LIKE 'Objeto % (creado por %'", "`log` LIKE 'Objeto % (modificado por %'");
    if ($es_staff) {
        $patrones[] = "`log` LIKE 'Remover t_cnica ID % Tipo: borrada.%'";
    }
    $antiguos = opg_objetos_vh_leer_filas($db, "SELECT {$columnas} FROM `mybb_op_audit_consola_mod` WHERE (" . implode(' OR ', $patrones) . "){$cond}{$limite}");
    if ($antiguos === false) {
        return $fallo();
    }
    $r['tope'] = count($nuevos) > OPG_OBJETOS_VH_TOPE || count($antiguos) > OPG_OBJETOS_VH_TOPE;
    $filas = array_merge($nuevos, $antiguos);
    usort($filas, function ($a, $b) {
        return (int) $b['id'] - (int) $a['id'];
    });
    if (count($filas) > OPG_OBJETOS_VH_TOPE) {
        $filas = array_slice($filas, 0, OPG_OBJETOS_VH_TOPE);
        $r['tope'] = true;
    }
    $filas_alias = array();
    $ini_ren = OPG_OBJETOS_CAMBIO_MARCA . '{"v":1,"accion":"renombrado",';
    $ini_ret = OPG_OBJETOS_CAMBIO_MARCA . '{"v":1,"accion":"retirada",';
    foreach ($filas as $fila) {
        $log = (string) $fila['log'];
        if (strncmp($log, $ini_ren, strlen($ini_ren)) === 0 || strncmp($log, $ini_ret, strlen($ini_ret)) === 0) {
            $filas_alias[] = array('id' => $fila['id'], 'tiempo' => $fila['tiempo'], 'log' => $log);
        }
        $m = opg_objetos_interpretar_log($log, (string) $fila['username']);
        if ($m === null || $m['estado'] !== 'confirmado') {
            continue;
        }
        $m['audit_id'] = (int) $fila['id'];
        $m['tiempo'] = (string) $fila['tiempo'];
        $r['modelos'][] = $m;
    }

    // 3. Mapa de alias: sin periodo, solo cabeceras (con periodo=todo ya está en la consulta 1).
    if ($f['periodo'] !== 'todo' || $cambio > 0) {
        $p = OPG_OBJETOS_CAMBIO_MARCA . '{"v":1,"accion":"';
        $l1 = $db->escape_string_like($p . 'renombrado",');
        $l2 = $db->escape_string_like($p . 'retirada",');
        $filas_alias = opg_objetos_vh_leer_filas($db, "SELECT `id`, `tiempo`, LEFT(`log`, 2000) AS `cabecera` FROM `mybb_op_audit_consola_mod` "
            . "WHERE `log` LIKE '{$l1}%' OR `log` LIKE '{$l2}%' ORDER BY `id` ASC");
        if ($filas_alias === false) {
            return $fallo();
        }
    }
    $r['mapa'] = opg_objetos_alias_construir($filas_alias);
    if (!$r['modelos']) {
        return $r;
    }

    // 4. Inventario del visor (una consulta, con el id interno de cada objeto).
    $uid = (int) $uid;
    $prefijos = array();
    if ($uid > 0) {
        $inv = opg_objetos_vh_leer_filas($db, 'SELECT i.`objeto_id`, o.`id` AS `id_objeto`, o.`custom`, o.`fecha_creacion` FROM `mybb_op_inventario` i '
            . 'LEFT JOIN `mybb_op_objetos` o ON o.`objeto_id` = i.`objeto_id` WHERE i.`uid` = ' . $uid . ' AND i.`cantidad` > 0');
        if ($inv === false) {
            return $fallo();
        }
        $r['inventario'] = $inv;
        foreach ($inv as $i) {
            if (!empty($i['custom']) && ($p = opg_objetos_copia_prefijo($i['objeto_id'])) !== null) {
                $prefijos[opg_objetos_clave_id($p)] = $p;
            }
        }
    }

    // 5. Estado actual: por id interno (registros nuevos) y por objeto_id (antiguos, su destino tras renombres y bases de copias).
    $ids = array();
    $textos = $prefijos;
    foreach ($r['modelos'] as $m) {
        if ($m['formato'] === 'legacy') {
            $textos[opg_objetos_clave_id($m['objeto_id'])] = $m['objeto_id'];
            $al = opg_objetos_alias_resolver($r['mapa'], $m['objeto_id'], $m['tiempo']);
            if ($al['estado'] === 'resuelto') {
                $textos[opg_objetos_clave_id($al['objeto_id'])] = $al['objeto_id'];
            }
        } elseif ((int) $m['id_objeto'] > 0) {
            $ids[(int) $m['id_objeto']] = true;
        }
    }
    $donde = array();
    if ($ids) {
        $donde[] = '`id` IN (' . implode(',', array_keys($ids)) . ')';
    }
    if ($textos) {
        $lista = array();
        foreach ($textos as $t) {
            $lista[] = "'" . $db->escape_string($t) . "'";
        }
        $donde[] = '`objeto_id` IN (' . implode(',', $lista) . ')';
    }
    if ($donde) {
        $filas_obj = opg_objetos_vh_leer_filas($db, 'SELECT `id`, `objeto_id`, `nombre`, `categoria`, `subcategoria`, `tier`, `imagen`, `imagen_avatar`, '
            . '`imagen_id`, `berries`, `espacios`, `dano`, `bloqueo`, `alcance`, `oficio`, `exclusivo`, `invisible`, `custom`, `comerciable`, `negro`, '
            . '`crafteo_usuarios` FROM `mybb_op_objetos` WHERE ' . implode(' OR ', $donde));
        if ($filas_obj === false) {
            return $fallo();
        }
        $r['filas'] = $filas_obj;
    }
    return $r;
}

/** Nombres de personaje de una lista de UID (una consulta): array(uid en texto => nombre), o false si falla. */
function opg_objetos_vh_consultar_nombres($db, $uids)
{
    $ids = array();
    foreach ($uids as $u) {
        $u = (string) $u;
        if (ctype_digit($u) && strlen($u) <= 9 && (int) $u > 0) {
            $ids[(int) $u] = true;
        }
    }
    if (!$ids) {
        return array();
    }
    $filas = opg_objetos_vh_leer_filas($db, 'SELECT `fid`, `nombre` FROM `mybb_op_fichas` WHERE `fid` IN (' . implode(',', array_slice(array_keys($ids), 0, 2000)) . ')');
    if ($filas === false) {
        return false;
    }
    $nombres = array();
    foreach ($filas as $fila) {
        $nombres[(string) (int) $fila['fid']] = (string) $fila['nombre'];
    }
    return $nombres;
}

// ── Construcción de la página ─────────────────────────────────────────────────────────────────────

/** Variables de la plantilla que no dependen de la consulta (formulario y nota). */
function opg_objetos_vh_vars_formulario($f, $par, $es_staff, $con_sesion)
{
    $cats = array();
    foreach (opg_objetos_vh_categorias() as $c) {
        $cats[$c] = $c;
    }
    $alcance = '';
    if ($con_sesion) {
        $alcance = '<div class="ct-campo"><label for="ho-alcance">Relación con mi personaje</label><select id="ho-alcance" name="alcance">'
            . opg_objetos_vh_html_opciones(array('todos' => 'Todos los objetos', 'mios' => 'Mis objetos'), $f['alcance'])
            . '</select></div>';
    }
    return array(
        'ho_fecha_inicio_registro' => opg_objetos_vh_my_date('d/m/Y', OPG_OBJETOS_CAMBIO_INICIO),
        'ho_q' => opg_objetos_vh_h($f['q']),
        'ho_periodo_opciones' => opg_objetos_vh_html_opciones(opg_objetos_vh_periodos(), $f['periodo']),
        'ho_orden_opciones' => opg_objetos_vh_html_opciones(opg_objetos_vh_ordenes(), $f['orden']),
        'ho_accion' => opg_objetos_vh_h($f['accion']),
        'ho_opciones_categoria' => opg_objetos_vh_html_opciones($cats, $f['categoria'], 'Todas las categorías'),
        'ho_opciones_subcategoria' => opg_objetos_vh_html_subcategorias(array(), $f['subcategoria']),
        'ho_opciones_tier' => opg_objetos_vh_html_opciones(array(), $f['tier'], 'Todos los tiers'),
        'ho_opciones_campo' => opg_objetos_vh_html_opciones(opg_objetos_vh_grupos_filtro($es_staff), $f['campo'], 'Cualquier campo'),
        'ho_opciones_autor' => opg_objetos_vh_html_opciones(array(), $f['autor'], 'Cualquier responsable'),
        'ho_opciones_formato' => opg_objetos_vh_html_opciones(opg_objetos_vh_formatos(), $f['formato']),
        'ho_campo_personal' => $alcance,
        'ho_avanzados_open' => opg_objetos_vh_avanzados_activos($f) ? ' open' : '',
        'ho_nota' => opg_objetos_vh_html_nota($par['invalido'], $par['pide_sesion']),
        'ho_filtros_activos' => $f['cambio'] > 0 ? '' : opg_objetos_vh_html_filtros_activos($f),
        'ho_chips' => '', 'ho_barra' => '', 'ho_aviso_tope' => '', 'ho_aviso_antiguos' => '', 'ho_lista' => '', 'ho_paginacion' => '',
    );
}

/**
 * Hace todo lo que hace la página salvo leer la petición y pintar la plantilla (214-DP 6.3): valida, consulta,
 * construye las vistas del visor, filtra, cuenta, pagina y devuelve las variables `ho_*` ya escapadas.
 *
 * $entrada: parámetros crudos (por ejemplo $_GET). $sesion: array(uid, es_staff). $ahora: reloj inyectado.
 * Devuelve array(vars, error, tope). Con un error de lectura, la lista es solo el aviso (sin resumen, chips ni
 * paginación) y no queda ningún dato en el HTML.
 */
function opg_objetos_vh_construir($db, $entrada, $sesion, $ahora)
{
    $uid = isset($sesion['uid']) ? max(0, (int) $sesion['uid']) : 0;
    $staff = $uid > 0 && !empty($sesion['es_staff']);
    $par = opg_objetos_vh_leer_parametros($entrada, $staff, $uid > 0);
    $f = $par['filtros'];
    $vars = opg_objetos_vh_vars_formulario($f, $par, $staff, $uid > 0);
    $salida = function ($error) use (&$vars) {
        return array('vars' => $vars, 'error' => $error);
    };

    $r = opg_objetos_vh_consultar($db, $f, $uid, $staff);
    if ($r['error']) {
        $vars['ho_lista'] = opg_objetos_vh_html_error();
        return $salida(true);
    }

    // Vistas para este visor (desde aquí solo se trabaja con vistas ya filtradas).
    $visor = opg_objetos_visor($uid, $staff, $r['inventario'], $r['mapa'], $r['filas']);
    $por_id = array();
    foreach ($r['filas'] as $fila) {
        $por_id[(int) $fila['id']] = $fila;
    }
    $vistas = array();
    foreach ($r['modelos'] as $m) {
        $ctx = array();
        $obj = 0;
        $fila = null;
        if ($m['formato'] === 'legacy') {
            $res = opg_objetos_resolver_antiguo($m, $r['mapa'], $r['filas']);
            $ctx['resolucion'] = $res;
            if ($res['estado'] === 'resuelto') {
                foreach ($res['filas'] as $c) {
                    if ($fila === null || (int) $c['id'] < (int) $fila['id']) {
                        $fila = $c;
                    }
                }
                $obj = (int) $fila['id'];
            }
        } else {
            $obj = (int) $m['id_objeto'];
            $fila = isset($por_id[$obj]) ? $por_id[$obj] : null;
        }
        $v = opg_objetos_hist_vista($m, $visor, $ctx);
        if ($v !== null) {
            $vistas[] = array($v, $obj, $fila);
        }
    }

    // Nombres de personaje: con búsqueda, los de todas las vistas (para poder buscarlos); si no, solo los de la página.
    $nombres = array();
    $consultados = false;
    if ($f['q'] !== '' && $f['cambio'] === 0) {
        $solo = array();
        foreach ($vistas as $x) {
            $solo[] = $x[0];
        }
        $nombres = opg_objetos_vh_consultar_nombres($db, opg_objetos_vh_uids_necesarios($solo));
        $consultados = true;
        if ($nombres === false) {
            $vars['ho_lista'] = opg_objetos_vh_html_error();
            return $salida(true);
        }
    }
    $items = array();
    foreach ($vistas as $x) {
        $items[] = opg_objetos_vh_item($x[0], $x[1], $x[2], $nombres, $x[1] > 0 && isset($r['mapa']['por_id'][$x[1]]) ? $r['mapa']['por_id'][$x[1]] : array());
    }
    $total_periodo = count($items);

    if ($f['cambio'] > 0) {
        $encontrados = array();
        foreach ($items as $it) {
            if ((int) $it['v']['audit_id'] === (int) $f['cambio']) {
                $encontrados[] = $it;
            }
        }
        $resultado = $encontrados;
    } else {
        $resultado = opg_objetos_vh_ordenar(opg_objetos_vh_filtrar($items, $f), $f['orden']);
    }
    $pag = opg_objetos_vh_paginar($resultado, $f['pagina']);

    if (!$consultados) {
        $solo = array();
        foreach ($pag['items'] as $it) {
            $solo[] = $it['v'];
        }
        $nombres = opg_objetos_vh_consultar_nombres($db, opg_objetos_vh_uids_necesarios($solo));
        if ($nombres === false) {
            $vars['ho_lista'] = opg_objetos_vh_html_error();
            return $salida(true);
        }
    }

    // Opciones de los filtros: salen de lo que este visor ve.
    $op = opg_objetos_vh_opciones_dinamicas($items);
    $tiers = array();
    foreach ($op['tiers'] as $t) {
        $tiers[$t] = 'Tier ' . $t;
    }
    $autores = array();
    foreach ($op['autores'] as $a) {
        $autores[$a] = $a;
    }
    $vars['ho_opciones_subcategoria'] = opg_objetos_vh_html_subcategorias($op['subcategorias'], $f['subcategoria']);
    $vars['ho_opciones_tier'] = opg_objetos_vh_html_opciones($tiers, $f['tier'], 'Todos los tiers');
    $vars['ho_opciones_autor'] = opg_objetos_vh_html_opciones($autores, $f['autor'], 'Cualquier responsable');
    if ($f['cambio'] === 0) {
        $vars['ho_chips'] = opg_objetos_vh_chips($items, $f);
    }

    // Lista.
    $controles = '';
    if (!$pag['items']) {
        $vars['ho_lista'] = '<section class="ct-lista" aria-label="Historial de cambios">' . opg_objetos_vh_html_estado($f) . '</section>';
    } else {
        $html = '';
        $ultimo = null;
        $hay_antiguos = false;
        foreach ($pag['items'] as $it) {
            $v = $it['v'];
            $dia = opg_objetos_vh_dia($v['tiempo']);
            if ($dia !== $ultimo) {
                $ultimo = $dia;
                $html .= '<h2 class="ct-grupo-fecha"><span>' . opg_objetos_vh_h(opg_objetos_vh_etiqueta_dia($v['tiempo'], $ahora)) . '</span></h2>';
            }
            $html .= opg_objetos_vh_entrada($v, array('es_staff' => $staff, 'nombres' => $nombres, 'ficha' => opg_objetos_vh_ficha_ctx($it['fila']),
                'enlace_base' => OPG_OBJETOS_VH_URL . '?cambio=' . (int) $v['audit_id']));
        }
        $vars['ho_lista'] = '<section class="ct-lista" aria-label="Historial de cambios">' . $html . '</section>';
        foreach ($resultado as $it) {
            if (opg_objetos_vh_es_antiguo($it['v'])) {
                $hay_antiguos = true;
                break;
            }
        }
        if ($hay_antiguos) {
            $vars['ho_aviso_antiguos'] = opg_objetos_vh_html_aviso_antiguos();
        }
        $controles = '<div class="ct-controles"><button type="button" class="ct-control" data-ct-details="open"><i class="fa-solid fa-angles-down" aria-hidden="true"></i> Expandir todos</button>'
            . '<button type="button" class="ct-control" data-ct-details="close"><i class="fa-solid fa-angles-up" aria-hidden="true"></i> Contraer todos</button></div>';
    }
    if ($f['cambio'] > 0) {
        if ($pag['items']) {
            $vars['ho_barra'] = '<div class="ct-resultados-barra"><p class="ct-total">Mostrando un cambio concreto. <a href="' . OPG_OBJETOS_VH_URL . '">Ver todo el historial</a></p>' . $controles . '</div>';
        }
        return $salida(false);
    }
    $vars['ho_barra'] = '<div class="ct-resultados-barra"><p class="ct-total">' . opg_objetos_vh_h(opg_objetos_vh_texto_resumen($f, $pag, $total_periodo)) . '</p>'
        . ($pag['items'] ? $controles : '') . '</div>';
    if ($staff && $r['tope']) {
        $vars['ho_aviso_tope'] = '<p class="ho-nota"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <span>Hay más cambios de los que caben en una consulta; acota el periodo.</span></p>';
    }
    $vars['ho_paginacion'] = opg_objetos_vh_html_paginacion($f, $pag['pagina'], $pag['paginas']);
    return array('vars' => $vars, 'error' => false, 'tope' => $r['tope']);
}
