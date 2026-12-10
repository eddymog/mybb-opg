<?php
/**
 * HTML del historial público de objetos (#49, 214-UI secciones 3, 6 y 7 con las resoluciones del UI Designer).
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
                $texto = opg_objetos_vh_tiempo($valor);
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
        $cifra = $campo === 'tiempo_creacion' ? opg_objetos_vh_tiempo($dif) : opg_objetos_vh_miles(abs($dif));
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

/** Fecha y hora de la entrada: array(datetime, fecha d/m/Y, hora H:i) o null si el registro no trae tiempo. */
function opg_objetos_vh_fecha($tiempo)
{
    $t = trim((string) $tiempo);
    if ($t === '') {
        return null;
    }
    if (ctype_digit($t)) {
        $t = date('Y-m-d H:i:s', (int) $t);
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/', $t, $m)) {
        return array($m[1] . '-' . $m[2] . '-' . $m[3] . 'T' . $m[4] . ':' . $m[5], $m[3] . '/' . $m[2] . '/' . $m[1], $m[4] . ':' . $m[5]);
    }
    return null;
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
    $transporte = mb_strtolower($cat, 'UTF-8') === 'transportes';
    if ($visible && !$transporte && $id !== '') {
        $enlaces .= '<a class="opg-chip" href="/op/objetos.php#' . opg_objetos_vh_h(rawurlencode($id))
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
