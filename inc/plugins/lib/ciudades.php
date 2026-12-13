<?php
/**
 * Ciudades (city builder de islas conquistadas): modelo, catálogo y reglas.
 *
 * - Una isla (foro con isla_rol=1) puede tener un gobernador (owner_uid) asignado por staff.
 * - El tamaño de la isla (1-5) fija cuántas parcelas tiene; el staff coloca las parcelas
 *   sobre el mapa (si no, se reparten en óvalo).
 * - En cada parcela cabe un edificio del catálogo (cada tipo una vez por isla), que se
 *   construye y mejora por grados 1-5 pagando berries de la ficha del gobernador.
 * - Las obras terminan por tiempo (obra_fin); se cierran de forma perezosa al cargar la
 *   ciudad (ciudad_actualizar), sin tarea programada.
 * - Los edificios pertenecen a la isla: si cambia el gobernador, se quedan.
 *
 * Catálogo y costes: guía de Conquistas y Edificios (showthread.php?tid=3752).
 * Los tiempos de obra y las parcelas por tamaño son propios de este sistema (ajustables abajo).
 */
if (!defined('IN_MYBB')) die('Direct access not allowed.');

require_once MYBB_ROOT . 'inc/plugins/lib/bandas.php';
require_once MYBB_ROOT . 'inc/plugins/lib/islas_registro.php';
require_once MYBB_ROOT . 'inc/plugins/lib/ciudades_negocios.php';
require_once MYBB_ROOT . 'inc/plugins/lib/ciudades_desafios.php';
require_once MYBB_ROOT . 'inc/plugins/lib/ciudades_mundo.php';

// ─── Memoria de cálculos dentro de una petición ─────────────────────────────
// Recursos, finanzas, felicidad, contención, edificios y mano de obra se piden muchas veces por
// página (cada bloque y cada factor los recalcula). Se guardan por (isla, estado de la ciudad,
// población); como $c y $pob forman parte de la clave, un cambio en la fila de la ciudad da otra
// clave. Lo que vive en otras tablas (edificios, brotes) obliga a llamar a ciudad_cache_limpiar().

/**
 * Clave de memoria. La fila de la ciudad ($c) y la población ($pob) llevan una huella '_fp'
 * (ciudad_get / ciudad_poblacion), así no hay que serializar arrays grandes en cada llamada; lo que
 * no la lleve (p. ej. un $pob de mentira) se serializa entero.
 */
function ciudad_memo_clave($args)
{
    foreach ($args as $i => $a) if (is_array($a) && isset($a['_fp'])) $args[$i] = 'fp:' . $a['_fp'];
    return md5(serialize($args));
}
/** Huella de una fila de ciudad (llamar tras modificar una copia de $c, p. ej. en la vista previa). */
function ciudad_huella($c) { unset($c['_fp']); $c['_fp'] = md5(serialize($c)); return $c; }
function ciudad_memo_get($k) { global $ciudad_memo; return isset($ciudad_memo[$k]) ? $ciudad_memo[$k] : null; }
function ciudad_memo_set($k, $v) { global $ciudad_memo; if (!is_array($ciudad_memo)) $ciudad_memo = array(); $ciudad_memo[$k] = $v; return $v; }
function ciudad_cache_limpiar() { global $ciudad_memo; $ciudad_memo = array(); }

/** Parcelas por tamaño de isla. */
function ciudad_parcelas_por_tamano($t)
{
    $p = array(1 => 3, 2 => 4, 3 => 5, 4 => 7, 5 => 9);
    return isset($p[$t]) ? $p[$t] : 0;
}

/** Días de obra por grado (el que se construye). */
function ciudad_dias_grado($g)
{
    $d = array(1 => 2, 2 => 4, 3 => 7, 4 => 10, 5 => 14);
    return isset($d[$g]) ? $d[$g] : 14;
}

// ─── Población ───────────────────────────────────────────────────────────────

/** Habitantes estándar por tamaño de isla. */
function ciudad_poblacion_estandar($t)
{
    $p = array(1 => 2000, 2 => 8000, 3 => 15000, 4 => 30000, 5 => 100000);
    return isset($p[$t]) ? $p[$t] : 0;
}

/**
 * Clases sociales: clave => [nombre, % inicial de la población, bono de felicidad %,
 * tolerancia al cambio de afiliación %]. Felicidad y tolerancia: valores provisionales.
 */
function ciudad_clases()
{
    return array(
        'alta'  => array('Clase alta', 5, 15, 25),
        'media' => array('Clase media', 65, 5, 50),
        'baja'  => array('Clase baja', 30, 0, 75),
    );
}

/** Afiliaciones: clave => [nombre, color]. */
function ciudad_afiliaciones()
{
    return array(
        'gm'  => array('Gobierno Mundial', '#4fc3f7'),
        'rev' => array('Revolucionarios', '#d7b98a'),
        'ana' => array('Anárquicos (piratas)', '#ef5350'),
    );
}

/**
 * Población de una ciudad. Guardado en op_ciudades:
 *   pob_total  — 0 = estándar del tamaño
 *   pob_clases — JSON {alta:%, media:%, baja:%} ('' = reparto inicial)
 *   afiliacion — JSON {alta:{gm,rev,ana}, media:{...}, baja:{...}} en %, '' = sin definir.
 *                Se guarda por clase para que en el futuro cada una pueda moverse a su ritmo.
 */
function ciudad_poblacion($c, $tamano)
{
    $__mk = ciudad_memo_clave(array('pob', $c, (int)$tamano));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    $clases = ciudad_clases();
    $afs = ciudad_afiliaciones();
    $forzado = isset($c['pob_total']) ? (int)$c['pob_total'] : 0;
    $base_total = $forzado > 0 ? $forzado : ciudad_poblacion_estandar($tamano);
    $pir = ciudad_pir_json($c);
    $bajas = 0;
    if ($pir) {
        // Pirámide dinámica: la población real es la suma de sus grupos de edad
        $total = 0; $pct = array(); $n_pir = array();
        foreach ($pir as $k => $v) { $n_pir[$k] = array_sum($v); $total += $n_pir[$k]; }
        $total = (int)round($total);
        foreach ($n_pir as $k => $x) $pct[$k] = $total > 0 ? round($x / $total * 100, 2) : 0;
    } else {
        $bajas = isset($c['pob_bajas']) ? min((int)$c['pob_bajas'], (int)floor($base_total * 0.9)) : 0;   // muertos por epidemias (antes de la pirámide)
        $total = $base_total - $bajas;
        $pct = isset($c['pob_clases']) && $c['pob_clases'] !== '' ? json_decode($c['pob_clases'], true) : null;
    }
    $af = isset($c['afiliacion']) && $c['afiliacion'] !== '' && $c['afiliacion'] !== null ? json_decode($c['afiliacion'], true) : null;

    $out = array('total' => $total, 'base' => $base_total, 'bajas' => $bajas, 'estandar' => ciudad_poblacion_estandar($tamano), 'forzado' => $forzado,
        'capacidad' => ciudad_capacidad($c, $base_total), 'dinamica' => (bool)$pir,
        'clases' => array(), 'afiliacion' => null, 'piramide' => array());
    $acum = 0;
    $keys = array_keys($clases);
    $tot_af = array_fill_keys(array_keys($afs), 0.0);
    foreach ($keys as $i => $k) {
        $p = is_array($pct) && isset($pct[$k]) ? (float)$pct[$k] : (float)$clases[$k][1];
        $n = $pir ? (int)round($n_pir[$k] ?? 0) : ($i === count($keys) - 1 ? $total - $acum : (int)round($total * $p / 100));
        $acum += $n;
        $out['piramide'][$k] = $pir && isset($pir[$k]) ? $pir[$k] : ciudad_pir_defecto($n);
        $a = null;
        if (is_array($af) && isset($af[$k])) {
            $a = array();
            foreach ($afs as $ak => $x) {
                $a[$ak] = isset($af[$k][$ak]) ? (float)$af[$k][$ak] : 0.0;
                $tot_af[$ak] += $n * $a[$ak] / 100;
            }
        }
        $out['clases'][] = array('clave' => $k, 'nombre' => $clases[$k][0], 'pct' => $p, 'n' => max(0, $n),
            'felicidad' => $clases[$k][2], 'tolerancia' => $clases[$k][3], 'afiliacion' => $a);
    }
    $out['ilegales'] = isset($c['ilegales']) ? (int)round((float)$c['ilegales']) : 0;   // no censados: no están en clases ni pirámide
    // La ocupación (y por tanto el hacinamiento) es la real: censados + no censados
    $out['presos'] = (int)round(ciudad_penal_presos($c));   // fuera del censo mientras cumplen condena
    $out['ocupacion'] = $out['capacidad'] > 0 ? round(($total + $out['ilegales'] + $out['presos']) / $out['capacidad'], 4) : 0;
    $out['ocupacion_censo'] = $out['capacidad'] > 0 ? round($total / $out['capacidad'], 4) : 0;
    $out['exceso'] = max(0, $out['ocupacion'] - 1);   // sobrepoblación: fracción por encima de la capacidad
    if (is_array($af) && $total > 0) {
        $out['afiliacion'] = array();
        foreach ($tot_af as $ak => $v) $out['afiliacion'][$ak] = round($v / $total * 100, 1);
    }
    $out['_fp'] = $__mk;   // huella de la población (deriva de la fila de la ciudad y el tamaño)
    return ciudad_memo_set($__mk, $out);
}

// ─── Felicidad ───────────────────────────────────────────────────────────────
//
// felicidad(clase) = CIUDAD_FELICIDAD_BASE + bono de la clase (puntos) + ajuste acumulado, en 0-100.
// El ajuste acumulado (op_ciudades.felicidad, JSON {clase: puntos}) cambia una vez por
// semana real (lunes 00:00, hora de España) en el worldtick, sumando los efectos de
// ciudad_felicidad_efectos(). Cada semana queda en op_ciudad_felicidad con sus motivos.

define('CIUDAD_FELICIDAD_BASE', 50);
define('CIUDAD_TZ', 'Europe/Madrid');

/** Timestamp del lunes 00:00 (hora de España) de la semana de $ts. */
function ciudad_inicio_semana($ts)
{
    $d = new DateTime('@' . (int)$ts);
    $d->setTimezone(new DateTimeZone(CIUDAD_TZ));
    $d->setTime(0, 0, 0);
    $dow = (int)$d->format('N'); // 1 = lunes
    if ($dow > 1) $d->modify('-' . ($dow - 1) . ' days');
    return $d->getTimestamp();
}

function ciudad_semana_siguiente($ts)
{
    $d = new DateTime('@' . (int)$ts);
    $d->setTimezone(new DateTimeZone(CIUDAD_TZ));
    $d->modify('+7 days');
    $d->setTime(0, 0, 0);
    return $d->getTimestamp();
}

/** Ajustes acumulados por clase. */
function ciudad_felicidad_ajustes($c)
{
    $a = isset($c['felicidad']) && $c['felicidad'] !== '' && $c['felicidad'] !== null ? json_decode($c['felicidad'], true) : array();
    $out = array();
    foreach (array_keys(ciudad_clases()) as $k) $out[$k] = is_array($a) && isset($a[$k]) ? (float)$a[$k] : 0.0;
    return $out;
}

function ciudad_felicidad_valor($clase, $ajuste)
{
    $cl = ciudad_clases();
    $v = CIUDAD_FELICIDAD_BASE + (isset($cl[$clase]) ? $cl[$clase][2] : 0) + $ajuste;
    return round(max(0, min(100, $v)), 1);
}

// ─── Factores semanales de felicidad (puntos por semana; ajustables) ─────────

/** Vuelta al equilibrio: cada semana el ajuste acumulado se reduce este tanto por uno. */
define('CIUDAD_FEL_EQUILIBRIO', 0.20);

/**
 * Edificios: puntos por semana y por grado para [alta, media, baja].
 * Con la vuelta al equilibrio del 20%, un efecto constante de +X por semana
 * estabiliza la felicidad en +5X (p. ej. Hospital G5: +1/semana → +5).
 */
function ciudad_fel_edificios()
{
    return array(
        // Balance (2026-12-10): a la mitad; antes una isla desarrollada se quedaba en 100 en todas las clases
        'base'           => array(0.1, 0.1, 0.1),     // orden y seguridad
        'comunicaciones' => array(0.1, 0, -0.05),     // vigilancia: tranquiliza a los ricos, incomoda a los pobres
        'mercaderes'     => array(0.3, 0.2, 0.1),     // riqueza y comercio
        'posadas'        => array(0, 0.1, 0.15),      // ocio y trabajo
        'astillero'      => array(0.05, 0.1, 0.1),    // empleo
        'cuarteles'      => array(0.1, 0, -0.1),      // reclutamiento: pesa sobre la clase baja
        'entrenamiento'  => array(0, 0, 0),
        'guardia'        => array(0.15, 0.1, 0),      // patrullas
        'hospital'       => array(0.2, 0.2, 0.2),     // sanidad
    );
}

/** Tributo: nivel => [nombre, puntos por semana (negativo), multiplicador por clase alta/media/baja]. */
function ciudad_fel_tributos()
{
    return array(
        0 => array('Sin tributo', 0),
        1 => array('Tributo bajo', -0.5),
        2 => array('Tributo medio', -1),
        3 => array('Tributo alto', -2),
    );
}
function ciudad_fel_tributo_clases() { return array('alta' => 0.5, 'media' => 1, 'baja' => 1.5); }

/**
 * Gobernador: afinidad entre su facción y la afiliación de cada clase.
 * puntos = (afiliación afín % - 33,3) / 100 × CIUDAD_FEL_GOBERNADOR
 * → +2/semana si toda la clase es afín, -1/semana si no lo es nadie.
 */
define('CIUDAD_FEL_GOBERNADOR', 3);
function ciudad_faccion_afiliacion($faccion)
{
    $f = banda_faccion_norm($faccion);
    $m = array('Marina' => 'gm', 'CipherPol' => 'gm', 'Revolucionario' => 'rev', 'Pirata' => 'ana');
    return isset($m[$f]) ? $m[$f] : '';
}

// ─── Recursos básicos y de lujo ─────────────────────────────────────────────
//
// Cada semana (worldtick): almacén + producción → se sirve el consumo → lo que sobra
// queda en el almacén (máx. CIUDAD_REC_SEMANAS_ALMACEN semanas de consumo).
// La cobertura (servido / consumo) de cada tipo da puntos de felicidad por clase.

/**
 * Recursos: clave => [nombre, tipo, icono, consumo de la población por cada 1.000 habitantes y
 * semana para [alta, media, baja], producción propia por defecto, precio de importación por unidad].
 *   - basico / lujo: la producción propia por defecto es un % de lo que consumiría la población de
 *     referencia (con el reparto de clases inicial). La referencia empieza en la población inicial
 *     (la estándar del tamaño) y solo baja: si la isla crece, se queda ahí (lo que falte, a fabricarlo
 *     o importarlo); si cae por debajo, baja con ella, y recuperar la población NO la recupera
 *     (op_ciudades.pob_prod_ref; ver ciudad_prod_ref()).
 *   - materia (materias primas): no las consume la población sino los edificios que fabrican
 *     con ellas; su producción propia por defecto es en unidades por cada 1.000 habitantes iniciales y semana.
 */
function ciudad_recursos()
{
    return array(
        'comida'    => array('Comida', 'basico', '🍞', array(10, 10, 10), 60, 50000),
        'agua'      => array('Agua', 'basico', '💧', array(10, 10, 10), 70, 30000),
        'madera'    => array('Madera', 'basico', '🪵', array(4, 4, 4), 50, 40000),
        'medicinas' => array('Medicinas', 'basico', '💊', array(2, 2, 2), 20, 150000),
        'ropa'      => array('Ropa y calzado', 'basico', '🧥', array(3, 3, 3), 40, 60000),
        'licores'   => array('Licores', 'lujo', '🍷', array(8, 3, 0), 20, 200000),
        'especias'  => array('Especias', 'lujo', '🌶️', array(6, 2, 0), 10, 300000),
        'sedas'     => array('Sedas', 'lujo', '🧵', array(5, 1, 0), 10, 400000),
        'joyas'     => array('Joyas', 'lujo', '💎', array(4, 0.5, 0), 5, 1000000),
        'tabaco'    => array('Tabaco', 'lujo', '🚬', array(5, 3, 1), 15, 180000),
        'cafe'      => array('Café y té', 'lujo', '☕', array(4, 2, 0.5), 10, 220000),
        'hierbas'   => array('Hierbas medicinales', 'materia', '🌿', array(0, 0, 0), 0.5, 30000),
        'grano'     => array('Grano y fruta', 'materia', '🌾', array(0, 0, 0), 1.5, 15000),
        'fibras'    => array('Fibras textiles', 'materia', '🧶', array(0, 0, 0), 0.5, 40000),
        'gemas'     => array('Gemas en bruto', 'materia', '💠', array(0, 0, 0), 0.1, 250000),
        'sal'       => array('Sal', 'materia', '🧂', array(0, 0, 0), 1, 20000),   // la gastan los almacenes con salazones (ver ciudad_conservacion_opciones)
    );
}

/** Población de la que sale la producción propia: la inicial, que solo baja (nunca por encima de la actual). */
function ciudad_prod_ref($c, $pob)
{
    $ref = (int)($c['pob_prod_ref'] ?? 0);
    $ref = $ref > 0 ? min($ref, (int)$pob['base']) : (int)$pob['base'];
    return max(0, min($ref, (int)$pob['total']));
}

/** Worldtick: la referencia baja si la población ha caído por debajo (y ya no se recupera). */
function ciudad_prod_ref_cerrar_semana($isla_id)
{
    global $db;
    $c = ciudad_get($isla_id);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    if (!$pob['total']) return;
    $nueva = ciudad_prod_ref($c, $pob);
    if ($nueva !== (int)($c['pob_prod_ref'] ?? 0)) {
        $db->update_query('op_ciudades', array('pob_prod_ref' => $nueva), "isla_id='" . (int)$isla_id . "'");
        ciudad_cache_limpiar();
    }
}

/** % de producción propia por defecto: básicos/lujo, % del consumo; materias, 100% de su base por habitantes. */
function ciudad_rec_pct_defecto($k)
{
    $r = ciudad_recursos()[$k];
    return $r[1] === 'materia' ? 100.0 : (float)$r[4];
}

define('CIUDAD_REC_SEMANAS_ALMACEN', 4);
define('CIUDAD_REC_STOCK_INICIAL', 2); // semanas de consumo con las que arranca el almacén

/**
 * Recetas de los edificios: tipo => lista de [recurso que fabrica, % del consumo de la población
 * por grado, materia prima (o '' si no necesita), unidades de materia por unidad fabricada].
 * Sin materia suficiente, el edificio fabrica en proporción a lo que haya.
 */
function ciudad_rec_edificios()
{
    return array(
        'base'       => array(array('agua', 8, '', 0)),
        'hospital'   => array(array('medicinas', 10, 'hierbas', 1)),
        'posadas'    => array(array('licores', 15, 'grano', 2), array('tabaco', 8, '', 0)),
        'mercaderes' => array(
            array('comida', 8, '', 0),
            array('especias', 10, '', 0),        // rutas comerciales: no necesita materia
            array('sedas', 10, 'fibras', 2),
            array('joyas', 5, 'gemas', 1),
            array('ropa', 8, 'fibras', 1),       // compite con las sedas por las fibras
            array('cafe', 8, '', 0),             // rutas comerciales
        ),
    );
}

/**
 * Felicidad por cobertura: puntos = (cobertura - umbral) × factor × multiplicador de la clase.
 * Básicos: 100% → +1, 90% → 0, 50% → -4, 0% → -9 (clase media). Lujo: 100% → +2, 50% → 0, 0% → -2 (clase alta).
 */
function ciudad_rec_felicidad()
{
    return array(
        'basico' => array('Recursos básicos', 0.9, 10, array('alta' => 0.5, 'media' => 1, 'baja' => 1.5)),
        'lujo'   => array('Recursos de lujo', 0.5, 4, array('alta' => 1, 'media' => 0.5, 'baja' => 0)),
    );
}

/**
 * Situación de los recursos de una isla esta semana (puro, no modifica nada).
 *   1. Materias primas disponibles = almacén + producción propia.
 *   2. Cada edificio fabrica lo que pide su receta; si la materia no llega para todos los que
 *      la usan, se reparte en proporción y cada uno fabrica menos.
 *   3. Básicos y lujo: almacén + producción propia + lo fabricado cubren el consumo de la población.
 * Devuelve por recurso consumo, producción, almacén, servido, almacén tras la semana y cobertura;
 * la cobertura por tipo (básicos y lujo, ponderada por consumo) y las fábricas (edificio → receta).
 */
function ciudad_rec_estado($isla_id, $c, $pob)
{
    $__mk = ciudad_memo_clave(array('rec', $isla_id, $c, $pob));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    $rec = ciudad_recursos();
    $cat = ciudad_catalogo();
    $prod_pct = isset($c['rec_prod']) && $c['rec_prod'] !== '' ? json_decode($c['rec_prod'], true) : array();
    $stock = isset($c['rec_stock']) && $c['rec_stock'] !== '' ? json_decode($c['rec_stock'], true) : null;
    $n = array();
    foreach ($pob['clases'] as $cl) $n[$cl['clave']] = $cl['n'];
    $n['baja'] = ($n['baja'] ?? 0) + (int)($pob['ilegales'] ?? 0);   // los no censados también comen (como clase baja)
    $n['baja'] += (int)round(ciudad_penal_presos($c) * ciudad_condiciones()[ciudad_politica($c)['condiciones']][2]);   // y los presos, según sus condiciones
    $total_hab = array_sum($n);
    // Población de referencia (la producción propia sale de ella, no de la actual)
    $pref = ciudad_prod_ref($c, $pob);
    $n0 = array(); foreach (ciudad_clases() as $ck => $cx) $n0[$ck] = $pref * $cx[1] / 100;

    // Consumo de la población y producción propia
    $consumo = array(); $propia = array(); $pct_de = array();
    $ter = ciudad_terreno($c);
    $mods = ciudad_brotes_modificadores($isla_id);
    foreach ($rec as $k => $r) {
        $consumo[$k] = (int)ceil((($n['alta'] ?? 0) * $r[3][0] + ($n['media'] ?? 0) * $r[3][1] + ($n['baja'] ?? 0) * $r[3][2]) / 1000);
        if (isset($mods['consumo'][$k])) $consumo[$k] = (int)ceil($consumo[$k] * $mods['consumo'][$k]);   // p. ej. medicinas en epidemia
        $pct = is_array($prod_pct) && isset($prod_pct[$k]) ? (float)$prod_pct[$k] : ciudad_rec_pct_defecto($k);
        $pct_de[$k] = $pct;
        $consumo0 = ($n0['alta'] * $r[3][0] + $n0['media'] * $r[3][1] + $n0['baja'] * $r[3][2]) / 1000;
        $propia[$k] = $r[1] === 'materia'
            ? (int)round($pref / 1000 * $r[4] * $pct / 100)          // materia: % sobre su base por habitantes de referencia
            : (int)round($consumo0 * $pct / 100);                     // básico/lujo: % del consumo de la población inicial
        if (isset($mods['produccion'][$k])) $propia[$k] = (int)round($propia[$k] * $mods['produccion'][$k]);   // plagas en los cultivos
        if ($r[1] !== 'materia') $propia[$k] = (int)round($propia[$k] * ciudad_comercio_mods($c)['produccion']);   // política comercial
        $ep = ciudad_eco_pol($c);
        $propia[$k] = (int)round($propia[$k] * $ep['produccion'] * (isset($ep['produccion_rec'][$k]) ? $ep['produccion_rec'][$k] : 1));   // modelo económico y subvenciones
        $am = ciudad_ambiente($c);
        if (isset($am['produccion'][$k])) $propia[$k] = (int)round($propia[$k] * $am['produccion'][$k]);   // ecosistema, postura y medidas medioambientales
        if (isset($ter['factor'][$k])) $propia[$k] = (int)round($propia[$k] * $ter['factor'][$k]);         // terreno (bioma y rasgos)
    }

    // Lo que piden las fábricas
    $fabricas = array(); $pide_materia = array();
    $recetas = ciudad_rec_edificios();
    foreach (ciudad_edificios($isla_id) as $e) {
        $g = (int)$e['grado'];
        if (!ciudad_edificio_activo($e) || !isset($recetas[$e['tipo']])) continue;
        foreach ($recetas[$e['tipo']] as $rc) {
            list($sale, $pct, $mat, $ratio) = $rc;
            $quiere = (int)round($consumo[$sale] * $pct * $g / 100);
            if ($e['tipo'] === 'base' && isset($ter['factor'][$sale])) $quiere = (int)round($quiere * $ter['factor'][$sale]);   // pozos: el terreno manda
            if ($quiere < 1) continue;
            $necesita = $mat !== '' ? (int)ceil($quiere * $ratio) : 0;
            $fabricas[] = array('edificio' => $e['tipo'], 'nombre' => (isset($cat[$e['tipo']]) ? $cat[$e['tipo']][0] : $e['tipo']) . " (G$g)",
                'sale' => $sale, 'quiere' => $quiere, 'materia' => $mat, 'ratio' => $ratio, 'necesita' => $necesita);
            if ($mat !== '') $pide_materia[$mat] = (isset($pide_materia[$mat]) ? $pide_materia[$mat] : 0) + $necesita;
        }
    }

    // Mano de obra: si no hay trabajadores para todo, la producción propia y la de los edificios baja en proporción
    $trabajo = ciudad_trabajo($isla_id, $c, $pob, $propia);
    if ($trabajo['factor'] < 1) {
        foreach ($propia as $k => $v) $propia[$k] = (int)floor($v * $trabajo['factor']);
        $pide_materia = array();
        foreach ($fabricas as &$f0) {
            $f0['quiere_pleno'] = $f0['quiere'];
            $f0['quiere'] = (int)floor($f0['quiere'] * $trabajo['factor']);
            $f0['necesita'] = $f0['materia'] !== '' ? (int)ceil($f0['quiere'] * $f0['ratio']) : 0;
            if ($f0['materia'] !== '') $pide_materia[$f0['materia']] = (isset($pide_materia[$f0['materia']]) ? $pide_materia[$f0['materia']] : 0) + $f0['necesita'];
        }
        unset($f0);
    }

    $alm = array();
    foreach ($rec as $k => $r) {
        $base_alm = $r[1] === 'materia' ? max(isset($pide_materia[$k]) ? $pide_materia[$k] : 0, $propia[$k]) : $consumo[$k];
        $alm[$k] = is_array($stock) && isset($stock[$k]) ? (int)$stock[$k] : $base_alm * CIUDAD_REC_STOCK_INICIAL;
    }

    // Reparto de materias primas entre las fábricas
    $factor = array(); $usado = array();
    foreach ($pide_materia as $m => $pide) {
        $hay = $alm[$m] + $propia[$m];
        $factor[$m] = $pide > 0 ? min(1, $hay / $pide) : 1;
    }
    $fabricado = array();
    foreach ($fabricas as &$f) {
        $fx = $f['materia'] !== '' ? $factor[$f['materia']] : 1;
        $f['fabrica'] = (int)floor($f['quiere'] * $fx + 1e-9);
        $f['usa'] = $f['materia'] !== '' ? (int)ceil($f['fabrica'] * $f['ratio']) : 0;
        $f['rendimiento'] = $f['quiere'] ? round($f['fabrica'] / $f['quiere'] * 100) : 100;
        $fabricado[$f['sale']] = (isset($fabricado[$f['sale']]) ? $fabricado[$f['sale']] : 0) + $f['fabrica'];
        if ($f['materia'] !== '') $usado[$f['materia']] = (isset($usado[$f['materia']]) ? $usado[$f['materia']] : 0) + $f['usa'];
    }
    unset($f);

    $out = array('recursos' => array(), 'tipos' => array(), 'fabricas' => $fabricas, 'trabajo' => $trabajo);
    $agr = array();
    foreach ($rec as $k => $r) {
        if ($r[1] === 'materia') {
            $pide = isset($pide_materia[$k]) ? $pide_materia[$k] : 0;
            $uso = min(isset($usado[$k]) ? $usado[$k] : 0, $alm[$k] + $propia[$k]);
            $max = max($pide, $propia[$k], 1) * CIUDAD_REC_SEMANAS_ALMACEN;
            $disp = $alm[$k] + $propia[$k] - $uso;
            $out['recursos'][$k] = array('nombre' => $r[0], 'tipo' => 'materia', 'icono' => $r[2], 'consumo' => $pide,
                'prod_pct' => $pct_de[$k], 'produccion_propia' => $propia[$k], 'fabricado' => 0, 'produccion' => $propia[$k],
                'almacen' => $alm[$k], 'max' => $max, 'servido' => $uso, 'despues' => min($max, $disp), 'perdido' => max(0, $disp - $max),
                'cobertura' => $pide > 0 ? round($uso / $pide * 100, 1) : 100, 'precio' => (int)round(ciudad_precio($c, $r[5]) * ciudad_comercio_mods($c)['importacion']),
                'terreno' => $ter['factor'][$k] ?? 1, 'techo' => null, 'recorte_techo' => 0);
            continue;
        }
        // Techo del terreno: lo que la isla produce por sí misma no pasa de este % de su consumo
        $techo_k = $ter['techo'][$k] ?? null; $recorte = 0;
        if ($techo_k !== null && $consumo[$k] > 0) {
            $tope = (int)floor($consumo[$k] * $techo_k / 100);
            $exceso = $propia[$k] + ($fabricado[$k] ?? 0) - $tope;
            if ($exceso > 0) {
                $recorte = $exceso;
                $q_f = min($exceso, (int)($fabricado[$k] ?? 0)); if ($q_f) $fabricado[$k] -= $q_f;
                $propia[$k] = max(0, $propia[$k] - ($exceso - $q_f));
            }
        }
        $prod = $propia[$k] + (isset($fabricado[$k]) ? $fabricado[$k] : 0);
        $max = $consumo[$k] * CIUDAD_REC_SEMANAS_ALMACEN;
        $servido = min($consumo[$k], $alm[$k] + $prod);
        $disp = $alm[$k] + $prod - $servido;
        $out['recursos'][$k] = array('nombre' => $r[0], 'tipo' => $r[1], 'icono' => $r[2], 'consumo' => $consumo[$k],
            'prod_pct' => $pct_de[$k], 'produccion_propia' => $propia[$k], 'fabricado' => isset($fabricado[$k]) ? $fabricado[$k] : 0,
            'produccion' => $prod, 'almacen' => $alm[$k], 'max' => $max, 'servido' => $servido, 'despues' => min($max, $disp),
            'perdido' => max(0, $disp - $max), 'cobertura' => $consumo[$k] > 0 ? round($servido / $consumo[$k] * 100, 1) : 100, 'precio' => (int)round(ciudad_precio($c, $r[5]) * ciudad_comercio_mods($c)['importacion']),
            'terreno' => $ter['factor'][$k] ?? 1, 'techo' => $techo_k, 'recorte_techo' => $recorte);
        if (!isset($agr[$r[1]])) $agr[$r[1]] = array(0, 0);
        $agr[$r[1]][0] += $servido;
        $agr[$r[1]][1] += $consumo[$k];
    }
    // Comercio exterior: importaciones privadas de los mercaderes (cubren parte del déficit de básicos
    // y lujo, lo paga la población; el arancel lo frena y da ingresos) y contratos de exportación
    // (se vende lo que pase de medio almacén de los recursos marcados)
    $cx = ciudad_comercio_exterior($isla_id, $c);
    $agr = array();
    foreach ($out['recursos'] as $k => &$x) {
        if (isset($cx['socio_precio'][$x['tipo']])) $x['precio'] = (int)round($x['precio'] * $cx['socio_precio'][$x['tipo']]);
        $x['importado_privado'] = 0; $x['exportado'] = 0;
        if ($x['tipo'] !== 'materia' && $x['consumo'] > $x['servido']) {
            $priv = (int)floor(($x['consumo'] - $x['servido']) * $cx['apertura'] * (1 - $cx['arancel']) * ciudad_eco_pol($c)['importacion_privada']);
            if ($priv > 0) {
                $x['importado_privado'] = $priv;
                $x['servido'] += $priv;
                $x['cobertura'] = round($x['servido'] / $x['consumo'] * 100, 1);
            }
        }
        // Contrabando: lo que sigue faltando lo traen los contrabandistas (según su volumen y la postura)
        $x['contrabando'] = 0;
        if ($x['tipo'] !== 'materia' && $x['consumo'] > $x['servido']) {
            $cbx = (int)floor(($x['consumo'] - $x['servido']) * ciudad_contrabando_suministro($c));
            if ($cbx > 0) {
                $x['contrabando'] = $cbx;
                $x['servido'] += $cbx;
                $x['cobertura'] = round($x['servido'] / $x['consumo'] * 100, 1);
            }
        }
        if (in_array($k, $cx['exporta'], true)) {
            $exp = max(0, $x['despues'] - (int)floor($x['max'] * CIUDAD_EXPORTA_UMBRAL));
            if ($exp > 0) { $x['exportado'] = $exp; $x['despues'] -= $exp; }
        }
        if ($x['tipo'] === 'materia') continue;
        if (!isset($agr[$x['tipo']])) $agr[$x['tipo']] = array(0, 0);
        $agr[$x['tipo']][0] += $x['servido'];
        $agr[$x['tipo']][1] += $x['consumo'];
    }
    unset($x);
    $out['comercio'] = $cx;
    foreach ($agr as $t => $a) $out['tipos'][$t] = $a[1] > 0 ? round($a[0] / $a[1] * 100, 1) : null;
    return ciudad_memo_set($__mk, $out);
}

// ─── Finanzas: el tesoro de la isla ─────────────────────────────────────────
//
// Solo en islas con gobernador. Cada semana (worldtick): + impuestos + venta de excedentes
// - mantenimiento de edificios. El tesoro paga obras e importaciones si el gobernador lo elige;
// el gobernador puede ingresar berries pero NO sacarlos (el tributo personal lo decide el
// narrador según la guía), así el tesoro no se convierte en una fuente de berries para jugadores.

/** Impuestos por habitante y semana con tributo medio (berries), por clase. */
function ciudad_fin_impuestos() { return array('alta' => 2000, 'media' => 300, 'baja' => 50); }
/** Multiplicador de impuestos por nivel de tributo (0 sin, 1 bajo, 2 medio, 3 alto). */
function ciudad_fin_mult_tributo() { return array(0 => 0, 1 => 0.5, 2 => 1, 3 => 2); }
/** Bono de tributo del Gremio de Mercaderes por grado: +10/20/30/40/50%. */
function ciudad_fin_bono_gremio() { return array(1 => 10, 2 => 20, 3 => 30, 4 => 40, 5 => 50); }   // balance: antes 15/25/50/75/100
/** Mantenimiento semanal: tanto por uno de lo invertido en cada edificio (grados terminados). */
define('CIUDAD_FIN_MANTENIMIENTO', 0.001);
/** Las islas pequeñas pagan menos mantenimiento: × tamaño/5 (mínimo ×0,4). Sin tamaño conocido, ×1. */
function ciudad_fin_mant_tamano($c)
{
    $t = ciudad_tamano($c);
    return $t >= 1 ? max(0.4, $t / 5) : 1;
}
/** Los excedentes que no caben en el almacén se venden a esta fracción del precio de importación. */
define('CIUDAD_FIN_VENTA_EXCEDENTE', 0.5);
/** Felicidad por tesoro en números rojos (puntos por semana, todas las clases). */
define('CIUDAD_FIN_FEL_DEUDA', -1);
/** La deuda empeora con su tamaño (en semanas de ingresos): felicidad y rebelión hasta ×4, y los servicios cobran a medias. */
define('CIUDAD_FIN_DEUDA_MAX', 4);           // puntos por semana como mucho (felicidad −, rebelión +)
define('CIUDAD_FIN_DEUDA_SERVICIOS', 0.5);   // con el tesoro en rojo, el presupuesto rinde la mitad (proveedores sin cobrar)

/** Peso de la deuda: 0 sin deuda; 1 + semanas de ingresos que se deben / 2 (máx. CIUDAD_FIN_DEUDA_MAX). */
function ciudad_fin_deuda_puntos($tesoro, $ingresos)
{
    if ($tesoro >= 0) return 0;
    return round(min(CIUDAD_FIN_DEUDA_MAX, 1 + (-$tesoro / max(1, $ingresos)) / 2), 2);
}

// ─── Durabilidad de los edificios ───────────────────────────────────────────
//
// 0-100%. Se desgasta cada semana; los disturbios la bajan más rápido; obras públicas repara
// un poco cada semana y el gobernador puede pagar una reparación completa. A 0% el edificio
// queda en ruinas: no da efectos ni fabrica, pero sigue costando mantenimiento.

define('CIUDAD_DUR_DESGASTE', 1);          // % por semana
define('CIUDAD_DUR_MANT_DANO', 2);         // el mantenimiento sube hasta +200% (×3) con el edificio en ruinas
define('CIUDAD_DUR_OBRAS_REPARA', 5);      // % por semana como máximo que repara el presupuesto de obras públicas
define('CIUDAD_DUR_REPARACION', 0.3);      // reparar cuesta este tanto por uno de lo invertido × daño

function ciudad_durabilidad($e)
{
    return isset($e['durabilidad']) ? round(max(0, min(100, (float)$e['durabilidad'])), 1) : 100.0;
}

/** El edificio cuenta (efectos, fabricación, bonos) si tiene algún grado terminado y no está en ruinas. */
function ciudad_edificio_activo($e)
{
    return (int)$e['grado'] >= 1 && ciudad_durabilidad($e) > 0;
}

function ciudad_invertido($e)
{
    $cat = ciudad_catalogo();
    $inv = 0;
    if (!isset($cat[$e['tipo']])) return 0;
    for ($i = 0; $i < (int)$e['grado']; $i++) $inv += $cat[$e['tipo']][4][$i][0];
    return $inv;
}

function ciudad_coste_reparacion($e)
{
    return (int)round(ciudad_invertido($e) * (1 - ciudad_durabilidad($e) / 100) * CIUDAD_DUR_REPARACION);
}

// ─── Rebelión ───────────────────────────────────────────────────────────────
//
// 0-100% por isla (solo con gobernador). Cada semana:
//   + descontento: (50 - felicidad media) × CIUDAD_REB_DESCONTENTO (0,4) × (1 + desafecto), si la felicidad baja de 50
//     (desafecto = parte de la población no afín al gobernador; 0,5 si no se sabe)
//   - calma: (felicidad media - 55) × 0,4, si pasa de 55
//   - seguridad: hasta -6 por semana según el presupuesto de seguridad
// Desde el 25%, disturbios: dañan edificios terminados al azar (más edificios y más daño
// cuanta más rebelión; la seguridad lo suaviza). Por encima del 50%, sublevación.

define('CIUDAD_REB_DISTURBIOS', 25);
define('CIUDAD_REB_SUBLEVACION', 50);
define('CIUDAD_REB_SEGURIDAD', 6);
define('CIUDAD_REB_FORMACION_MAX', 4);   // rebelión/sem. con formación 100 (0 con formación 0, proporcional): un pueblo instruido cuestiona al poder
define('CIUDAD_REB_DESCONTENTO', 0.4);
// «Tenerlo todo» no puede ser estable (2026-12-10): gobernar exige sacrificios continuos
define('CIUDAD_REB_CONTENTA_MAX', 2);        // una población contenta resta como mucho 2 de rebelión/sem.
define('CIUDAD_REB_CONTENTA_MIN_CLASE', 45); // ...y solo si ninguna clase está por debajo de esto
define('CIUDAD_FEL_EXPECTATIVAS', 0.05);     // felicidad/sem. que se pierde por cada punto por encima de 50 (lo que contenta hoy es lo normal mañana)
define('CIUDAD_PRES_RECELO', 0.015);         // felicidad/sem. por cada % de una partida, para la clase que menos la aprovecha
define('CIUDAD_ADMIN_HAB', 20);              // coste administrativo: berries por habitante y semana (con inflación)
define('CIUDAD_REB_DESIGUAL_DESDE', 15);     // desigualdad: puntos de felicidad entre clases a partir de los que agita
define('CIUDAD_REB_DESIGUAL', 0.1);          // rebelión/sem. por punto de más (× (1 + riqueza))
define('CIUDAD_REB_DESIGUAL_MAX', 3);
define('CIUDAD_IMP_DECRECE', 0.35);          // impuestos ∝ población^0,65 por encima de la inicial
define('CIUDAD_ADMIN_TESORO', 0.005);        // y un 0,5% semanal del tesoro que pase de 4 semanas de ingresos
/** Fatiga de las leyes de orden: felicidad extra por semana activa (a todas las clases) y su tope. */
function ciudad_fatiga_cfg() { return array('toque' => array(0.25, 3), 'censura' => array(0.25, 3), 'marcial' => array(0.5, 4)); }   // factor del descontento (antes 0,6)

function ciudad_rebelion_estado($isla_id, $c, $pob)
{
    $fel = ciudad_felicidad_valores($c, $pob);
    $media = (float)$fel['total'];
    $lineas = array();

    // Desafecto con el gobernador
    $desafecto = 0.5; $afin_txt = 'afiliación sin definir';
    $owner = (int)$c['owner_uid'];
    if ($owner && $pob['afiliacion']) {
        $f = banda_ficha_principal($owner);
        $afin = ciudad_faccion_afiliacion($f ? $f['faccion'] : '');
        if ($afin !== '') {
            $desafecto = 1 - $pob['afiliacion'][$afin] / 100;
            $afin_txt = $pob['afiliacion'][$afin] . '% afín al gobernador';
        } else {
            $afin_txt = 'gobernador sin ideología afín';
        }
    }
    if ($media < 50) $lineas[] = array('motivo' => 'Descontento (felicidad ' . $media . '%, ' . $afin_txt . ')', 'puntos' => round((50 - $media) * CIUDAD_REB_DESCONTENTO * (1 + $desafecto), 2));
    if ($media > 55) {
        $min_cl = $fel['clases'] ? min($fel['clases']) : 0;
        if ($min_cl >= CIUDAD_REB_CONTENTA_MIN_CLASE) $lineas[] = array('motivo' => 'Población contenta (felicidad ' . $media . '%, máx. −' . CIUDAD_REB_CONTENTA_MAX . ')', 'puntos' => -round(min(CIUDAD_REB_CONTENTA_MAX, ($media - 55) * 0.4), 2));
        else $lineas[] = array('motivo' => 'Media contenta, pero una clase está hundida (' . round($min_cl) . '%): no calma la rebelión', 'puntos' => 0);
    }

    $fin = ciudad_fin_estado($isla_id, $c, $pob);
    $seg = ciudad_pres_curva($fin['gasto_presupuesto']['seguridad'], $pob['total']);
    if ($seg > 0) $lineas[] = array('motivo' => 'Presupuesto de seguridad (' . $fin['reparto']['seguridad'] . '%)', 'puntos' => -round(CIUDAD_REB_SEGURIDAD * $seg, 2));
    $corr = ciudad_economia($c)['corrupcion'];
    if ($corr >= 1) $lineas[] = array('motivo' => 'Corrupción (' . round($corr) . '%)', 'puntos' => round(3 * $corr / 100, 2));
    foreach (ciudad_desafios_rebelion($c) as $l) $lineas[] = $l;
    foreach (ciudad_mundo_rebelion($c) as $l) $lineas[] = $l;
    if ((int)$c['tesoro'] < 0) $lineas[] = array('motivo' => 'Sueldos sin pagar (' . ciudad_berries(-(int)$c['tesoro']) . ' de deuda): la guardia y los funcionarios protestan', 'puntos' => ciudad_fin_deuda_puntos((int)$c['tesoro'], $fin['total_ingresos']));
    $polr = ciudad_politica($c);
    // Balance: censura (−2) y ley marcial (−5) no se suman sin límite: entre las dos, como mucho −6/sem.
    if ($polr['interior']['censura'] && $polr['interior']['marcial']) $lineas[] = array('motivo' => 'Ley marcial y censura (máx. −6)', 'puntos' => -6);
    elseif ($polr['interior']['censura']) $lineas[] = array('motivo' => 'Censura', 'puntos' => -2);
    elseif ($polr['interior']['marcial']) $lineas[] = array('motivo' => 'Ley marcial', 'puntos' => -5);
    $mgr = ciudad_migracion_mods($c);
    if ($mgr['rebelion'] != 0) $lineas[] = array('motivo' => 'Emigración: ' . mb_strtolower($mgr['nombre_em']), 'puntos' => $mgr['rebelion']);
    foreach (ciudad_defensa($c)['rebelion'] as $dk => $dv) $lineas[] = array('motivo' => $dk, 'puntos' => $dv);
    foreach (ciudad_eco_pol($c)['rebelion'] as $dk => $dv) $lineas[] = array('motivo' => $dk, 'puntos' => $dv);
    foreach (ciudad_vivienda($c)['rebelion'] as $dk => $dv) $lineas[] = array('motivo' => $dk, 'puntos' => $dv);
    $form = ciudad_educacion($c)['formacion'];
    if ($form > 0) $lineas[] = array('motivo' => 'Población instruida (formación ' . round($form) . '): cuestiona al poder', 'puntos' => round(CIUDAD_REB_FORMACION_MAX * $form / 100, 2));
    // Desigualdad: la riqueza que no se reparte agita a los de abajo (más cuanto más rica es la isla)
    if (!empty($fel['clases'])) {
        $gap = max($fel['clases']) - min($fel['clases']);
        if ($gap > CIUDAD_REB_DESIGUAL_DESDE) {
            $w_riq = ciudad_riqueza($c)['w'];
            $lineas[] = array('motivo' => 'Desigualdad (' . round($gap) . ' puntos entre la clase más feliz y la menos' . ($w_riq > 0.005 ? ', en una isla rica' : '') . ')',
                'puntos' => round(min(CIUDAD_REB_DESIGUAL_MAX, CIUDAD_REB_DESIGUAL * ($gap - CIUDAD_REB_DESIGUAL_DESDE) * (1 + $w_riq)), 2));
        }
    }
    if (!empty($pob['exceso'])) $lineas[] = array('motivo' => 'Hacinamiento', 'puntos' => round(ciudad_sobrepoblacion_cfg()['rebelion'] * $pob['exceso'], 2));

    $actual = round((float)$c['rebelion'], 1);
    $delta = 0;
    foreach ($lineas as $l) $delta += $l['puntos'];
    $prevista = round(max(0, min(100, $actual + $delta)), 1);
    return array(
        'actual' => $actual, 'delta' => round($delta, 2), 'prevista' => $prevista, 'lineas' => $lineas,
        'umbral_disturbios' => CIUDAD_REB_DISTURBIOS, 'umbral_sublevacion' => CIUDAD_REB_SUBLEVACION,
        'seguridad' => round($seg, 3),
        'disturbios' => ciudad_disturbios_previstos($prevista, $seg),
    );
}

/** Cuántos edificios y cuánto daño (en %) causan los disturbios con esa rebelión y seguridad. */
function ciudad_disturbios_previstos($rebelion, $seguridad)
{
    if ($rebelion < CIUDAD_REB_DISTURBIOS) return array('edificios' => 0, 'dano' => 0);
    return array(
        'edificios' => (int)ceil(($rebelion - CIUDAD_REB_DISTURBIOS + 1) / 10),   // 25-34%: 1, 35-44%: 2, 45-50%: 3
        'dano' => round(($rebelion / 3) * (1 - 0.5 * $seguridad), 1),           // 30% de rebelión → 10% de durabilidad
    );
}

/** Worldtick (islas con gobernador): rebelión, desgaste, reparaciones, disturbios y sublevación. */
function ciudad_rebelion_cerrar_semana($isla_id, $semana)
{
    global $db;
    $p = TABLE_PREFIX;
    $c = ciudad_get($isla_id);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    if (!$pob['total'] || !ciudad_rec_activos($c)) return;
    $cat = ciudad_catalogo();
    $est = ciudad_rebelion_estado($isla_id, $c, $pob);
    $reb = $est['prevista'];
    $db->update_query('op_ciudades', array('rebelion' => $reb), "isla_id='" . (int)$isla_id . "'");

    // Desgaste y reparación de obras públicas
    $fin = ciudad_fin_estado($isla_id, $c, $pob);
    $repara = CIUDAD_DUR_OBRAS_REPARA * ciudad_pres_curva($fin['gasto_presupuesto']['obras'], $pob['total']);
    $neto = round($repara - CIUDAD_DUR_DESGASTE - ciudad_sobrepoblacion_cfg()['desgaste'] * $pob['exceso'] + ciudad_vivienda($c)['durabilidad'], 2);   // el hacinamiento desgasta más; el ensanche, menos
    $db->write_query("UPDATE {$p}op_ciudad_edificios SET durabilidad = LEAST(100, GREATEST(0, durabilidad + ($neto))) WHERE isla_id = '" . (int)$isla_id . "' AND grado > 0");
    ciudad_cache_limpiar();

    // Disturbios
    $dist = ciudad_disturbios_previstos($reb, $est['seguridad']);
    if ($dist['edificios'] > 0 && $reb <= CIUDAD_REB_SUBLEVACION) {
        $cand = array();
        foreach (ciudad_edificios($isla_id) as $e) if (ciudad_edificio_activo($e)) $cand[] = $e;
        shuffle($cand);
        foreach (array_slice($cand, 0, $dist['edificios']) as $e) {
            $db->write_query("UPDATE {$p}op_ciudad_edificios SET durabilidad = GREATEST(0, durabilidad - " . (float)$dist['dano'] . ") WHERE id = '" . (int)$e['id'] . "'");
            $n = isset($cat[$e['tipo']]) ? $cat[$e['tipo']][0] : $e['tipo'];
            $queda = max(0, ciudad_durabilidad($e) + $neto - $dist['dano']);
            ciudad_log($isla_id, 0, "🔥 Disturbios en $n: −{$dist['dano']}% de durabilidad" . ($queda <= 0 ? ' (queda en ruinas)' : '') . '.');
        }
    }

    if ($reb > CIUDAD_REB_SUBLEVACION) ciudad_sublevacion($isla_id, $c, $pob);
}

/** La isla se subleva: cae el gobernador, toma el control la ideología mayoritaria y se destruye todo. */
function ciudad_sublevacion($isla_id, $c, $pob)
{
    global $db;
    ciudad_cache_limpiar();
    $isla_id = (int)$isla_id;
    $control = '';
    if ($pob['afiliacion']) {
        arsort($pob['afiliacion']);
        $control = (string)key($pob['afiliacion']);
    }
    $afs = ciudad_afiliaciones();
    $nombre_ctrl = $control !== '' && isset($afs[$control]) ? $afs[$control][0] : 'el pueblo';
    $antes = (int)$c['owner_uid'];
    $f = $antes ? banda_ficha_principal($antes) : null;
    $nombre_gob = $f && $f['nombre'] !== '' ? $f['nombre'] : ('#' . $antes);

    $n_edif = (int)$db->fetch_field($db->simple_select('op_ciudad_edificios', 'COUNT(*) AS n', "isla_id='$isla_id'"), 'n');
    $db->delete_query('op_ciudad_edificios', "isla_id='$isla_id'");
    $db->update_query('op_ciudades', array(
        'owner_uid' => 0, 'desde' => 0, 'control' => $db->escape_string($control), 'control_desde' => TIME_NOW,
        'rebelion' => 0, 'tesoro' => 0, 'tributo' => 0, 'presupuesto' => '', 'felicidad' => '',
    ), "isla_id='$isla_id'");
    ciudad_log($isla_id, 0, "⚔️ ¡La isla se subleva! Cae el gobernador $nombre_gob, toma el control $nombre_ctrl y se destruyen sus $n_edif edificios. El tesoro queda confiscado.");
    if (function_exists('isla_registro')) {
        isla_registro($isla_id, 'ciudad', 'Sublevación', array(
            array('Gobernador', $nombre_gob . " (uid $antes)", '(nadie)'),
            array('Control', '—', $nombre_ctrl),
            array('Edificios', (string)$n_edif, '0'),
            array('Tesoro', ciudad_berries((int)$c['tesoro']), '0 (confiscado)'),
        ));
    }
}

// ─── Demografía: pirámide dinámica, nacimientos, muertes y migración ─────────
//
// Cada clase guarda 18 grupos de edad de 5 años (0-4 ... 85-89). Escala: CIUDAD_SEMANAS_ANO
// semanas reales = 1 año de la isla (por defecto 4: una semana = una estación). Cada lunes, en
// islas con gobernador: una parte de cada grupo pasa al siguiente (los del último mueren de
// viejos), nacen niños de los adultos de 15-44 años, muere gente según su edad y, con la
// felicidad muy baja o muy alta, se va o llega gente. Las islas sin gobernador quedan congeladas.

define('CIUDAD_SEMANAS_ANO', 4);
define('CIUDAD_CAPACIDAD', 1.5);          // techo de población: 1,5 × la población de partida
define('CIUDAD_PIR_GRUPOS', 18);
define('CIUDAD_CAP_BASE_GENERAL', 0.04);  // +4% de capacidad por grado de la Base General (urbanización)

/**
 * Sobrepoblación (población por encima de la capacidad). Con un exceso e (0,1 = 10% por encima):
 *   felicidad −10e alta, −20e media, −30e baja por semana · rebelión +20e por semana ·
 *   mortalidad ×(1 + 3e) · riesgo de epidemia +30e puntos % · emigración de un e% de los adultos
 *   por semana · desgaste extra de los edificios 5e puntos % por semana.
 */
function ciudad_sobrepoblacion_cfg()
{
    return array('felicidad' => array('alta' => 10, 'media' => 20, 'baja' => 30), 'rebelion' => 20, 'mortalidad' => 3,
        'epidemia' => 0.3, 'emigracion' => 0.01, 'desgaste' => 5);
}

function ciudad_capacidad($c, $base_total)
{
    $mult = CIUDAD_CAPACIDAD;
    if (!empty($c['isla_id'])) {
        foreach (ciudad_edificios((int)$c['isla_id']) as $e) {
            if ($e['tipo'] === 'base' && ciudad_edificio_activo($e)) $mult *= 1 + CIUDAD_CAP_BASE_GENERAL * (int)$e['grado'];
        }
    }
    return (int)round($base_total * $mult * ciudad_vivienda($c)['capacidad']);   // vivienda y urbanismo
}

/** Hijos por año por cada persona de 15-44 años, por clase. */
function ciudad_fecundidad() { return array('alta' => 0.05, 'media' => 0.08, 'baja' => 0.11); }

/** Mortalidad natural anual por grupo de edad (0-4, 5-9, ..., 85-89). */
function ciudad_mortalidad_edad()
{
    return array(0.01, 0.002, 0.002, 0.003, 0.003, 0.003, 0.003, 0.004, 0.005, 0.007, 0.009, 0.012, 0.018, 0.03, 0.045, 0.08, 0.12, 0.2);
}

function ciudad_pir_defecto($n)
{
    $v = array();
    for ($i = 0; $i < CIUDAD_PIR_GRUPOS; $i++) $v[] = round($n * ciudad_edad_parte($i * 5, $i * 5 + 5), 2);
    return $v;
}

function ciudad_pir_json($c)
{
    $p = isset($c['piramide']) && $c['piramide'] !== '' && $c['piramide'] !== null ? json_decode($c['piramide'], true) : null;
    if (!is_array($p)) return null;
    foreach (array_keys(ciudad_clases()) as $k) {
        if (!isset($p[$k]) || !is_array($p[$k]) || count($p[$k]) !== CIUDAD_PIR_GRUPOS) return null;
        $p[$k] = array_map('floatval', $p[$k]);
    }
    return $p;
}

function ciudad_pir_guardar($isla_id, $pir)
{
    global $db;
    foreach ($pir as $k => $v) foreach ($v as $i => $x) $pir[$k][$i] = round(max(0, $x), 2);
    ciudad_asegurar($isla_id);
    $db->update_query('op_ciudades', array('piramide' => $db->escape_string(json_encode($pir)), 'pob_bajas' => 0), "isla_id='" . (int)$isla_id . "'");
}

/** Personas entre las edades $a y $b (con grupos parciales repartidos por igual dentro de cada grupo). */
function ciudad_pir_rango($v, $a, $b)
{
    $s = 0;
    foreach ($v as $i => $x) {
        $lo = max($a, $i * 5); $hi = min($b, $i * 5 + 5);
        if ($hi > $lo) $s += $x * ($hi - $lo) / 5;
    }
    return $s;
}

/** Reparte $n muertos de epidemia por la pirámide, más entre niños pequeños y ancianos. */
function ciudad_pir_matar($pir, $n)
{
    $mort = ciudad_mortalidad_edad();
    $peso = 0;
    foreach ($pir as $k => $v) foreach ($v as $i => $x) $peso += $x * ($mort[$i] + 0.005);
    if ($peso <= 0) return $pir;
    foreach ($pir as $k => $v) foreach ($v as $i => $x) $pir[$k][$i] = max(0, $x - $n * $x * ($mort[$i] + 0.005) / $peso);
    return $pir;
}

/** Previsión demográfica de la semana (pura): pirámide nueva y resumen con sus factores. */
function ciudad_demografia_prevision($isla_id, $c, $pob)
{
    $pir = $pob['piramide'];
    $spa = CIUDAD_SEMANAS_ANO;
    $fel = ciudad_felicidad_valores($c, $pob);
    $rec = ciudad_rec_estado($isla_id, $c, $pob);
    $cob_comida = isset($rec['recursos']['comida']) ? $rec['recursos']['comida']['cobertura'] / 100 : 1;
    $cob_bas = isset($rec['tipos']['basico']) && $rec['tipos']['basico'] !== null ? $rec['tipos']['basico'] / 100 : 1;
    $cob_med = isset($rec['recursos']['medicinas']) ? $rec['recursos']['medicinas']['cobertura'] / 100 : 1;
    $asist = ciudad_brotes_contencion($isla_id, $c, $pob, 'enfermedad')['total'];
    // Cerca de la capacidad nacen menos, pero nunca menos del 15%: la isla puede pasarse (sobrepoblación)
    $densidad = $pob['capacidad'] > 0 ? max(0.15, 1 - pow($pob['total'] / $pob['capacidad'], 3)) : 0.15;
    $sp = ciudad_sobrepoblacion_cfg();
    $mort_mult = (1 + 2 * (1 - $cob_bas)) * (1 + 0.5 * (1 - $cob_med)) * (1 - 0.4 * $asist) * (1 + $sp['mortalidad'] * $pob['exceso'])
        * ciudad_ambiente($c)['mortalidad'];   // contaminación
    $mort = ciudad_mortalidad_edad();
    $fec = ciudad_fecundidad();
    $paso = 1 / (5 * $spa);   // fracción de cada grupo que cumple 5 años más esta semana

    $nuevo = array(); $nac = 0; $muertes = 0; $vejez = 0; $nac_mult = array();
    foreach ($pir as $k => $v) {
        $fm = (0.5 + $fel['clases'][$k] / 100) * $cob_comida * $densidad * ciudad_educacion($c)['natalidad'] * ciudad_sanidad($c)['natalidad'];
        $nac_mult[$k] = round($fm, 3);
        $b = ciudad_pir_rango($v, 15, 45) * $fec[$k] * $fm / $spa;
        $nac += $b;
        $w = $v;
        $mcl = ciudad_sanidad($c)['mortalidad'][$k];   // sistema sanitario (por clase)
        foreach ($v as $i => $x) { $d = $x * $mort[$i] * $mort_mult * $mcl / $spa; $w[$i] -= $d; $muertes += $d; }
        // envejecimiento (del último grupo al primero)
        $sale = array();
        foreach ($w as $i => $x) $sale[$i] = max(0, $x) * $paso;
        for ($i = CIUDAD_PIR_GRUPOS - 1; $i >= 0; $i--) {
            $w[$i] -= $sale[$i];
            if ($i + 1 < CIUDAD_PIR_GRUPOS) $w[$i + 1] += $sale[$i]; else $vejez += $sale[$i];
        }
        $w[0] += $b;
        $nuevo[$k] = $w;
    }

    // Migración (adultos de 20-44)
    $media = (float)$fel['total'];
    $emig = 0; $inmig = 0;
    $mig = ciudad_migracion_mods($c);
    $tasa = (($media < 35 ? (35 - $media) * 0.001 : 0) + $pob['exceso'] * $sp['emigracion']) * $mig['emigracion'];   // descontento + hacinamiento, según la política de emigración
    if ($tasa > 0) {
        foreach ($nuevo as $k => $w) for ($i = 4; $i <= 8; $i++) { $q = $w[$i] * $tasa; $nuevo[$k][$i] -= $q; $emig += $q; }
    } elseif ($mig['inmigracion'] > 0 && $media > $mig['umbral'] && $pob['ocupacion'] < 1.2) {   // con la frontera cerrada no llega nadie
        // La prosperidad atrae gente aunque no quepa (hasta un 120% de la capacidad)
        $adultos = 0;
        foreach ($nuevo as $k => $w) for ($i = 4; $i <= 8; $i++) $adultos += $w[$i];
        $llegan = min(($media - $mig['umbral']) * 0.0005 * $adultos * $mig['inmigracion'] * min(1, (1.2 - $pob['ocupacion']) / 0.2), $pob['capacidad'] * 1.2 - $pob['total']);
        if ($adultos > 0 && $llegan > 0) {
            // Selectiva: solo clase media (70%) y alta (30%); si no, como la población actual
            $peso_cl = $mig['selectiva'] ? array('alta' => 0.3, 'media' => 0.7, 'baja' => 0) : null;
            foreach ($nuevo as $k => $w) {
                $ad_k = 0; for ($i = 4; $i <= 8; $i++) $ad_k += $w[$i];
                for ($i = 4; $i <= 8; $i++) {
                    $parte = $peso_cl ? $peso_cl[$k] * ($ad_k > 0 ? $w[$i] / $ad_k : 0.2) : $w[$i] / $adultos;
                    $nuevo[$k][$i] += $llegan * $parte;
                }
            }
            $inmig = $llegan;
        }
    }
    foreach ($nuevo as $k => $w) foreach ($w as $i => $x) $nuevo[$k][$i] = max(0, $x);

    $total_nuevo = 0;
    foreach ($nuevo as $w) $total_nuevo += array_sum($w);
    return array(
        'piramide' => $nuevo,
        'resumen' => array(
            'nacimientos' => (int)round($nac), 'muertes' => (int)round($muertes), 'vejez' => (int)round($vejez),
            'emigrantes' => (int)round($emig), 'inmigrantes' => (int)round($inmig),
            'neto' => (int)round($total_nuevo - $pob['total']), 'total_nuevo' => (int)round($total_nuevo),
        ),
        'factores' => array(
            'natalidad' => $nac_mult, 'felicidad' => $fel['clases'], 'comida' => round($cob_comida * 100, 1),
            'densidad' => round($densidad, 3), 'mortalidad' => round($mort_mult, 3), 'exceso' => round($pob['exceso'], 4),
            'basicos' => round($cob_bas * 100, 1), 'medicinas' => round($cob_med * 100, 1), 'asistencia' => round($asist, 3),
        ),
    );
}

/** Para la página: pirámide agregada por grupos, previsión, última semana y escala. */
function ciudad_demografia_estado($isla_id, $c, $pob)
{
    $grupos = array();
    for ($i = 0; $i < CIUDAD_PIR_GRUPOS; $i++) {
        $g = array('edad' => ($i * 5) . '-' . ($i * 5 + 4));
        foreach ($pob['piramide'] as $k => $v) $g[$k] = (int)round($v[$i]);
        $grupos[] = $g;
    }
    $activa = ciudad_rec_activos($c);
    $ult = isset($c['demografia']) && $c['demografia'] ? json_decode($c['demografia'], true) : null;
    return array(
        'grupos' => $grupos, 'capacidad' => $pob['capacidad'], 'activa' => $activa, 'semanas_ano' => CIUDAD_SEMANAS_ANO,
        'prevision' => $activa ? ciudad_demografia_prevision($isla_id, $c, $pob) : null,
        'ultima' => is_array($ult) ? $ult : null,
    );
}

/** Worldtick: aplica la semana demográfica. */
function ciudad_demografia_cerrar_semana($isla_id)
{
    global $db;
    $c = ciudad_get($isla_id);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    if (!$pob['total']) return;
    $pr = ciudad_demografia_prevision($isla_id, $c, $pob);
    unset($pr['piramide']['_']);
    ciudad_pir_guardar($isla_id, $pr['piramide']);
    $r = $pr['resumen'];
    $db->update_query('op_ciudades', array('demografia' => $db->escape_string(json_encode($r + array('fecha' => TIME_NOW)))), "isla_id='" . (int)$isla_id . "'");
    // Incentivos de asentamiento: se paga a cada colono que llega
    if (ciudad_politica($c)['migracion']['incentivos'] && $r['inmigrantes'] > 0) {
        $coste = ciudad_precio($c, $r['inmigrantes'] * CIUDAD_INCENTIVO_COSTE);
        $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudades SET tesoro = tesoro - $coste WHERE isla_id = '" . (int)$isla_id . "'");
        ciudad_log($isla_id, 0, "🏡 Incentivos de asentamiento: " . ciudad_berries($coste) . " berries por {$r['inmigrantes']} colonos.");
    }
    if ($r['emigrantes'] >= 10) ciudad_log($isla_id, 0, "🧳 Se marchan {$r['emigrantes']} habitantes descontentos.");
    if ($r['inmigrantes'] >= 10) ciudad_log($isla_id, 0, "⛵ Llegan {$r['inmigrantes']} habitantes nuevos atraídos por la prosperidad.");
}

// ─── Trabajo: población obrera, políticas laborales, jubilación y pensiones ──
//
// Pirámide de edades simple: densidad 1 hasta los 40 años y bajando en línea recta hasta 0 a los 90.
// Trabajan los adultos (15 años - jubilación) según la participación de su clase. La producción
// propia de cada recurso necesita trabajadores por unidad y cada edificio 100 por grado; si no
// hay bastantes, toda la producción baja en proporción. Si sobran, hay paro.

define('CIUDAD_JUB_DEFECTO', 65);
define('CIUDAD_JUB_MIN', 55);
define('CIUDAD_JUB_MAX', 75);
define('CIUDAD_JUB_FELICIDAD', 0.15);     // puntos/semana por cada año de jubilación por debajo (+) o encima (-) de 65
define('CIUDAD_PENSION_REF', 150);        // berries por jubilado y semana de referencia
define('CIUDAD_TRABAJO_EDIFICIO', 100);   // trabajadores por grado de cada edificio

/** Participación laboral de los adultos de cada clase. */
function ciudad_trabajo_participacion() { return array('alta' => 0.2, 'media' => 0.8, 'baja' => 0.9); }

/** Trabajadores necesarios por unidad semanal de producción propia. */
function ciudad_trabajo_por_unidad()
{
    return array('comida' => 20, 'agua' => 8, 'madera' => 20, 'medicinas' => 30, 'licores' => 40, 'especias' => 40, 'sedas' => 40,
        'joyas' => 60, 'hierbas' => 25, 'grano' => 25, 'fibras' => 25, 'gemas' => 60, 'ropa' => 30, 'tabaco' => 40, 'cafe' => 40, 'sal' => 15);
}

/** Políticas: clave => [nombre, descripción, (uso interno), felicidad por semana [alta, media, baja]]. */
function ciudad_politicas()
{
    return array(
        'infantil'    => array('Trabajo infantil', 'Los niños de 10 a 14 años trabajan a medio rendimiento.', 0, array(-0.5, -1, -2)),
        'jornada'     => array('Jornadas extendidas', 'Más horas de trabajo: +30% de mano de obra.', 0, array(0, -1.5, -1.5)),
        'envejecidos' => array('Trabajadores envejecidos', 'Los diez primeros años de jubilados siguen trabajando al 60% y no cobran pensión.', 0, array(-1, -1, -1)),
    );
}

/** Integral de la densidad de edad entre 0 y $a (total 65 a los 90 años). */
function ciudad_edad_int($a)
{
    $a = max(0, min(90, $a));
    if ($a <= 40) return $a;
    $x = $a - 40;
    return 40 + $x - $x * $x / 100;
}
function ciudad_edad_parte($a, $b) { return (ciudad_edad_int($b) - ciudad_edad_int($a)) / 65; }

/** Mano de obra disponible (pura): grupos de edad, trabajadores equivalentes y pensionistas. */
function ciudad_trabajo_oferta($c, $pob)
{
    $__mk = ciudad_memo_clave(array('of', $c, $pob));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    $jub = isset($c['edad_jubilacion']) ? max(CIUDAD_JUB_MIN, min(CIUDAD_JUB_MAX, (int)$c['edad_jubilacion'])) : CIUDAD_JUB_DEFECTO;
    $pol = isset($c['politicas']) && $c['politicas'] !== '' ? json_decode($c['politicas'], true) : array();
    if (!is_array($pol)) $pol = array();
    $part = ciudad_trabajo_participacion();
    $edu = ciudad_educacion($c);
    if ($edu['prohibe_infantil']) $pol['infantil'] = 0;   // con escolarización obligatoria los niños van a la escuela
    $ninos = 0; $activos = 0; $jubilados = 0;
    $fuentes = array('Adultos en activo' => 0.0, 'Niños (trabajo infantil)' => 0.0, 'Jubilados (trabajadores envejecidos)' => 0.0);
    $jub_trabajando = 0;
    foreach ($pob['clases'] as $cl) {
        $n = $cl['n']; $k = $cl['clave'];
        $v = isset($pob['piramide'][$k]) ? $pob['piramide'][$k] : ciudad_pir_defecto($n);
        $ninos += ciudad_pir_rango($v, 0, 15);
        $activos += ciudad_pir_rango($v, 15, $jub);
        $jubilados += ciudad_pir_rango($v, $jub, 90);
        $fuentes['Adultos en activo'] += ciudad_pir_rango($v, 15, $jub) * $part[$k];
        if (!empty($pol['infantil']) && $k !== 'alta') $fuentes['Niños (trabajo infantil)'] += ciudad_pir_rango($v, 10, 15) * 0.5;
        if (!empty($pol['envejecidos'])) {
            $jt = ciudad_pir_rango($v, $jub, min(90, $jub + 10)) * $part[$k];
            $jub_trabajando += $jt;
            $fuentes['Jubilados (trabajadores envejecidos)'] += $jt * 0.6;
        }
    }
    if (!empty($c['isla_id']) && ciudad_sanidad($c)['cuarentena_activa']) $cuarentena_lab = true;
    if (ciudad_politica($c)['interior']['forzados']) $fuentes['Presos (trabajos forzados)'] = ciudad_penal_presos($c) * CIUDAD_FORZADOS_RENDIMIENTO;
    $base = array_sum($fuentes);
    $def_lab = ciudad_defensa($c)['trabajo'];   // reclutas: milicia, servicio militar, militarización
    // Ajustes en cadena (cada uno sobre lo anterior), listados con su signo para que la suma cuadre con el total
    $pct = function ($m) { return ($m >= 1 ? '+' : '−') . round(abs($m - 1) * 100) . '%'; };
    $ajustes = array();
    $acc = $base;
    $paso = function ($nombre, $m) use (&$acc, &$ajustes, $pct) {
        if (abs($m - 1) < 0.005) return;
        $ajustes[$nombre . ' (' . $pct($m) . ')'] = $acc * ($m - 1);
        $acc *= $m;
    };
    if (!empty($pol['jornada'])) $paso('Jornadas extendidas', 1.3);
    $paso('Formación', $edu['productividad']);
    $paso('Sistema educativo: ' . mb_strtolower($edu['cfg'][0]), $edu['prod_sistema']);
    if (!empty($cuarentena_lab)) $paso('Cuarentena', CIUDAD_CUARENTENA_TRABAJO);
    $paso('Reclutas en defensa', $def_lab);
    $paso('Modelo económico', ciudad_eco_pol($c)['productividad']);
    $total = $acc;
    foreach ($fuentes as $k => $v) { if ($v <= 0) unset($fuentes[$k]); else $fuentes[$k] = (int)round($v); }
    foreach ($ajustes as $k => $v) { $v = (int)round($v); if ($v !== 0) $fuentes[$k] = $v; }
    $pension = isset($c['pension']) ? (int)$c['pension'] : 0;
    return ciudad_memo_set($__mk, array(
        'edad_jubilacion' => $jub, 'pension' => $pension, 'politicas' => array_map('intval', $pol),
        'ninos' => (int)round($ninos), 'activos' => (int)round($activos), 'jubilados' => (int)round($jubilados),
        'pensionistas' => (int)round(max(0, $jubilados - $jub_trabajando)),
        'oferta' => (int)round($total), 'fuentes' => $fuentes,
    ));
}

/** Oferta frente a demanda de trabajadores (la demanda sale de la producción propia prevista y de los edificios). */
function ciudad_trabajo($isla_id, $c, $pob, $propia)
{
    $of = ciudad_trabajo_oferta($c, $pob);
    $pu = ciudad_trabajo_por_unidad();
    $rec = ciudad_recursos();
    $dem = array();
    $prod = 0; $sectores = array();
    foreach ($propia as $k => $u) { $w = $u * (isset($pu[$k]) ? $pu[$k] : 20); $prod += $w; if ($w > 0) $sectores[$k] = (int)$w; }
    if ($prod > 0) $dem['Producción propia de recursos'] = (int)$prod;
    $edif = 0;
    foreach (ciudad_edificios($isla_id) as $e) if (ciudad_edificio_activo($e)) $edif += CIUDAD_TRABAJO_EDIFICIO * (int)$e['grado'];
    if ($edif > 0) { $dem['Edificios'] = $edif; $sectores['edificios'] = $edif; }
    $demanda = array_sum($dem);
    // Trabajo en negro: los no censados ocupan hasta el 30% de los puestos (o los que dejen libres los censados)
    $oferta_negra = (int)round(($pob['ilegales'] ?? 0) * CIUDAD_ILEG_PARTICIPACION);
    $negro = (int)min($oferta_negra, max($demanda * (CIUDAD_ILEG_CUOTA + ciudad_eco_pol($c)['negro_extra']), $demanda - $of['oferta']));
    $negro = max(0, min($negro, $demanda));
    $censado = (int)min($of['oferta'], $demanda - $negro);
    $factor = $demanda > 0 ? min(1, ($censado + $negro) / $demanda) : 1;
    $paro = $of['oferta'] > 0 ? max(0, ($of['oferta'] - $censado) / $of['oferta']) : 0;   // paro censado
    if (ciudad_eco_pol($c)['empleo_estatal']) $paro = 0;   // economía planificada: el Estado da trabajo a todos
    return array_merge($of, array('demanda' => $demanda, 'demanda_desglose' => $dem, 'sectores' => $sectores, 'factor' => round($factor, 4), 'paro' => round($paro, 4),
        'empleo_censado' => $censado, 'empleo_negro' => $negro, 'cuota_negra' => $demanda > 0 ? round($negro / $demanda, 4) : 0));
}

// ─── Población no censada (inmigración ilegal) ──────────────────────────────
//
// Un número aparte (adultos de clase baja que no están en la pirámide ni en el censo). Cada semana:
//   llegan: población × 0,2% × atractivo × (1 - vigilancia)
//     atractivo = (felicidad media - 40) / 40 (mín. 0) × (1 + 2 × la parte de puestos sin cubrir)
//     vigilancia = 5% por grado del Centro de Comunicaciones + 5% por grado del Puesto de Guardia
//                  + hasta 40% por el presupuesto de seguridad (máx. 90%)
//   se van: 3% + hasta 15% por seguridad + 2% por grado del Puesto de Guardia
//   tope: 30% del censo.
// Trabajan en negro (no tributan y la economía sumergida reduce la recaudación), comen como clase
// baja y cuentan para el hacinamiento. El gobernador solo ve una estimación con ±20% de error.

define('CIUDAD_ILEG_PARTICIPACION', 0.9);   // trabajan el 90%
define('CIUDAD_ILEG_CUOTA', 0.3);            // ocupan hasta el 30% de los puestos aunque haya censados en paro
define('CIUDAD_ILEG_IMPUESTOS', 0.5);        // recaudación −50% si todos los puestos fueran en negro
define('CIUDAD_ILEG_TOPE', 0.3);             // como mucho, el 30% del censo
define('CIUDAD_ILEG_ERROR', 0.2);            // la estimación del gobernador falla hasta un ±20%

function ciudad_ilegales_prevision($isla_id, $c, $pob)
{
    $fel = ciudad_felicidad_valores($c, $pob);
    $rec = ciudad_rec_estado($isla_id, $c, $pob);
    $t = $rec['trabajo'];
    $fin = ciudad_fin_estado($isla_id, $c, $pob);
    $seg = ciudad_pres_curva($fin['gasto_presupuesto']['seguridad'], $pob['total']);
    $com = 0; $gua = 0;
    foreach (ciudad_edificios($isla_id) as $e) {
        if (!ciudad_edificio_activo($e)) continue;
        if ($e['tipo'] === 'comunicaciones') $com = (int)$e['grado'];
        if ($e['tipo'] === 'guardia') $gua = (int)$e['grado'];
    }
    $vigilancia = min(0.9, 0.05 * $com + 0.05 * $gua + 0.4 * $seg);
    $huecos = $t['demanda'] > 0 ? max(0, ($t['demanda'] - $t['oferta']) / $t['demanda']) : 0;   // puestos que los censados no cubren
    $atractivo = max(0, ((float)$fel['total'] - 40) / 40) * (1 + 2 * min(1, $huecos));
    $actual = (float)$pob['ilegales'];
    $llegan = $pob['total'] * 0.002 * $atractivo * (1 - $vigilancia) * (1 + ciudad_economia($c)['crimen'] / 100)   // las mafias trafican con personas
        * ciudad_migracion_mods($c)['ilegales']   // según la política de inmigración
        * (ciudad_defensa($c)['medidas']['patrullas'] ? CIUDAD_PATRULLAS_ILEGALES : 1);
    $llegan = max(0, min($llegan, $pob['total'] * CIUDAD_ILEG_TOPE - $actual));
    $salida = 0.03 + 0.15 * $seg + 0.02 * $gua + (ciudad_politica($c)['migracion']['repatriacion'] ? CIUDAD_REPATRIACION : 0);
    $se_van = $actual * $salida;
    return array(
        'actual' => (int)round($actual), 'llegan' => round($llegan, 1), 'se_van' => round($se_van, 1),
        'nuevo' => round(max(0, $actual + $llegan - $se_van), 2),
        'atractivo' => round($atractivo, 3), 'vigilancia' => round($vigilancia, 3), 'salida' => round($salida, 3),
    );
}

/** Estimación que ve el gobernador: error fijo para cada isla y semana, de -20% a +20%. */
function ciudad_ilegales_estimacion($isla_id, $real)
{
    $semana = ciudad_inicio_semana(TIME_NOW);
    $u = (abs(crc32('ileg|' . (int)$isla_id . '|' . $semana)) % 4001) / 10000 - 0.2;   // [-0,2, +0,2]
    return (int)(round($real * (1 + $u) / 10) * 10);
}

function ciudad_ilegales_estado($isla_id, $c, $pob, $es_staff)
{
    $pr = ciudad_ilegales_prevision($isla_id, $c, $pob);
    $t = ciudad_rec_estado($isla_id, $c, $pob)['trabajo'];
    $out = array(
        'estimacion' => ciudad_ilegales_estimacion($isla_id, $pr['actual']),
        'error' => CIUDAD_ILEG_ERROR,
        'cuota_negra_estimada' => $t['demanda'] > 0 ? round(min(1, ciudad_ilegales_estimacion($isla_id, $t['empleo_negro']) / $t['demanda']), 3) : 0,
    );
    if ($es_staff) {
        $out['real'] = $pr;
        $out['empleo_negro'] = $t['empleo_negro'];
        $out['cuota_negra'] = $t['cuota_negra'];
    }
    return $out;
}

function ciudad_ilegales_cerrar_semana($isla_id)
{
    global $db;
    ciudad_cache_limpiar();
    $c = ciudad_get($isla_id);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    if (!$pob['total']) return;
    $pr = ciudad_ilegales_prevision($isla_id, $c, $pob);
    $db->update_query('op_ciudades', array('ilegales' => $pr['nuevo'], 'ilegales_ultima' => $db->escape_string(json_encode($pr))), "isla_id='" . (int)$isla_id . "'");
    // Repatriación: se paga por cada expulsado de más
    if (ciudad_politica($c)['migracion']['repatriacion'] && $pr['actual'] > 0) {
        $exp = (int)round($pr['actual'] * CIUDAD_REPATRIACION);
        if ($exp > 0) {
            $coste = ciudad_precio($c, $exp * CIUDAD_REPATRIACION_COSTE);
            $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudades SET tesoro = tesoro - $coste WHERE isla_id = '" . (int)$isla_id . "'");
            ciudad_log($isla_id, 0, '🚢 Programa de repatriación: ' . ciudad_berries($coste) . ' berries en expulsiones.');
        }
    }
}

/** Censa a todos los no censados: pasan a la pirámide (clase baja, 20-44 años). */
function ciudad_ilegales_regularizar($isla_id)
{
    global $db;
    $c = ciudad_get($isla_id);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    $n = (float)$c['ilegales'];
    if ($n < 1) return 0;
    $pir = $pob['piramide'];
    $adultos = 0;
    for ($i = 4; $i <= 8; $i++) $adultos += $pir['baja'][$i];
    for ($i = 4; $i <= 8; $i++) $pir['baja'][$i] += $adultos > 0 ? $n * $pir['baja'][$i] / $adultos : $n / 5;
    ciudad_pir_guardar($isla_id, $pir);
    $db->update_query('op_ciudades', array('ilegales' => 0), "isla_id='" . (int)$isla_id . "'");
    ciudad_cache_limpiar();
    return (int)round($n);
}

// ─── Siniestralidad laboral ─────────────────────────────────────────────────
//
// Muertes por semana = peligrosidad media de los puestos ocupados (según sectores)
//   × Σ (trabajadores de cada edad × factor de imprudencia de su edad) / semanas por año
//   × agravantes (jornadas extendidas ×1,5)
//   × (1 + intensidad total de las enfermedades activas / 100)
//   × (1 - 0,7 × efecto del presupuesto de seguridad laboral).
// Los muertos salen de la pirámide entre los 15 años y la jubilación.

/** Peligrosidad: probabilidad anual de morir en el trabajo por trabajador, por sector. */
function ciudad_peligrosidad()
{
    return array('comida' => 0.004, 'agua' => 0.001, 'madera' => 0.01, 'medicinas' => 0.002, 'licores' => 0.002,
        'especias' => 0.003, 'sedas' => 0.002, 'joyas' => 0.006, 'hierbas' => 0.003, 'grano' => 0.003,
        'fibras' => 0.003, 'gemas' => 0.02, 'ropa' => 0.002, 'tabaco' => 0.003, 'cafe' => 0.003, 'sal' => 0.004, 'edificios' => 0.002);
}
define('CIUDAD_SIN_LABORAL_MAX', 0.7);   // reducción máxima por el presupuesto de seguridad laboral
define('CIUDAD_SIN_FELICIDAD', 0.5);     // felicidad (clase baja) por cada muerto por 1.000 trabajadores y semana

/** Factor de imprudencia por edad (edad media del grupo) y su etiqueta. */
function ciudad_sin_factor_edad($edad, $jub)
{
    if ($edad < 15) return array(2.0, 'Niños (10-14)');
    if ($edad < 20) return array(1.4, 'Jóvenes (15-19)');
    if ($edad < 50) return array(1.0, 'Adultos (20-49)');
    if ($edad < 60) return array(1.2, 'Maduros (50-59)');
    if ($edad < $jub) return array(1.5, 'Mayores (60-' . ($jub - 1) . ')');
    return array(2.0, 'Jubilados trabajando');
}

/**
 * Personas trabajando por clase y grupo de edad (no equivalentes de productividad):
 * adultos según participación, niños de 10-14 con trabajo infantil (salvo clase alta) y
 * jubilados de los diez primeros años con trabajadores envejecidos. Con factor de edad.
 */
function ciudad_trabajadores_por_edad($c, $pob)
{
    $of = ciudad_trabajo_oferta($c, $pob);
    $jub = $of['edad_jubilacion'];
    $pol = $of['politicas'];
    $part = ciudad_trabajo_participacion();
    $out = array();
    foreach ($pob['piramide'] as $k => $v) {
        foreach ($v as $i => $x) {
            if ($x <= 0) continue;
            $sub = array_fill(0, CIUDAD_PIR_GRUPOS, 0); $sub[$i] = $x;
            // un grupo puede partirse (p. ej. 60-64 con jubilación a los 62): cada tramo con su factor
            $tramos = array(array(15, $jub, $part[$k]));
            if (!empty($pol['infantil']) && $k !== 'alta') $tramos[] = array(10, 15, 1);
            if (!empty($pol['envejecidos'])) $tramos[] = array($jub, min(90, $jub + 10), $part[$k]);
            foreach ($tramos as $t) {
                $lo = max($t[0], $i * 5); $hi = min($t[1], $i * 5 + 5);
                if ($hi <= $lo) continue;
                $n = ciudad_pir_rango($sub, $lo, $hi) * $t[2];
                if ($n <= 0) continue;
                list($f, $etq) = ciudad_sin_factor_edad(($lo + $hi) / 2, $jub);
                $out[] = array('clase' => $k, 'grupo' => $i, 'personas' => $n, 'factor' => $f, 'etiqueta' => $etq);
            }
        }
    }
    return $out;
}

function ciudad_siniestralidad($isla_id, $c, $pob)
{
    $__mk = ciudad_memo_clave(array('sin', $isla_id, $c, $pob));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    $rec = ciudad_rec_estado($isla_id, $c, $pob);
    $t = $rec['trabajo'];
    $pel = ciudad_peligrosidad();
    $rnom = ciudad_recursos();
    $ocupados = $t['empleo_censado'];   // los no censados no figuran en ninguna estadística
    $esc = $t['demanda'] > 0 ? $ocupados / $t['demanda'] : 0;
    $sectores = array(); $anual = 0;
    foreach ($t['sectores'] as $k => $w) {
        $n = $w * $esc;
        $m = $n * (isset($pel[$k]) ? $pel[$k] : 0.003);
        $anual += $m;
        $sectores[] = array('sector' => $k === 'edificios' ? 'Edificios' : (isset($rnom[$k]) ? $rnom[$k][0] : $k), 'trabajadores' => (int)round($n),
            'peligrosidad' => isset($pel[$k]) ? $pel[$k] : 0.003, 'muertes_ano' => round($m, 2));
    }
    usort($sectores, function ($a, $b) { return $b['muertes_ano'] <=> $a['muertes_ano']; });

    // Por edad: la peligrosidad media de los puestos se aplica a cada trabajador según su imprudencia
    $peligro_medio = $ocupados > 0 ? $anual / $ocupados : 0;
    $emp = $t['oferta'] > 0 ? min(1, $ocupados / $t['oferta']) : 0;   // parte de la plantilla que tiene puesto
    $por_edad = array(); $pesos = array(); $anual = 0;
    foreach (ciudad_trabajadores_por_edad($c, $pob) as $w) {
        $p = $w['personas'] * $emp;
        $m = $p * $peligro_medio * $w['factor'];
        $anual += $m;
        $pesos[] = array('clase' => $w['clase'], 'grupo' => $w['grupo'], 'peso' => $m);
        if (!isset($por_edad[$w['etiqueta']])) $por_edad[$w['etiqueta']] = array('grupo' => $w['etiqueta'], 'trabajadores' => 0, 'factor' => $w['factor'], 'muertes_ano' => 0);
        $por_edad[$w['etiqueta']]['trabajadores'] += $p;
        $por_edad[$w['etiqueta']]['muertes_ano'] += $m;
    }
    foreach ($por_edad as $e => $x) { $por_edad[$e]['trabajadores'] = (int)round($x['trabajadores']); $por_edad[$e]['muertes_ano'] = round($x['muertes_ano'], 2); }

    $agr = array();
    $mult = 1;
    if (!empty($t['politicas']['jornada'])) { $mult *= 1.5; $agr['Jornadas extendidas'] = 1.5; }
    $edu_s = ciudad_educacion($c)['seguridad'];
    if (abs($edu_s - 1) >= 0.005) { $mult *= $edu_s; $agr['Formación'] = round($edu_s, 3); }
    $enf = 0;
    $cat = ciudad_brotes_catalogo();
    foreach (ciudad_brotes($isla_id) as $b) if (isset($cat[$b['clave']]) && $cat[$b['clave']][1] === 'enfermedad') $enf += $b['severidad'];
    $enf = min(100, $enf);
    if ($enf > 0) { $m = 1 + $enf / 100; $mult *= $m; $agr['Enfermedades activas'] = round($m, 3); }
    $fin = ciudad_fin_estado($isla_id, $c, $pob);
    $seg = ciudad_pres_curva($fin['gasto_presupuesto']['laboral'] ?? 0, $pob['total']);
    $red = CIUDAD_SIN_LABORAL_MAX * $seg;
    if ($red > 0) { $mult *= 1 - $red; $agr['Seguridad laboral'] = round(1 - $red, 3); }

    $sem = $anual * $mult / CIUDAD_SEMANAS_ANO;
    return ciudad_memo_set($__mk, array(
        'ocupados' => (int)round($ocupados), 'muertes' => (int)round($sem), 'muertes_exactas' => round($sem, 2),
        'por_mil' => $ocupados > 0 ? round($sem / $ocupados * 1000, 3) : 0,
        'sectores' => $sectores, 'multiplicador' => round($mult, 3), 'agravantes' => $agr, 'reduccion_seguridad' => round($red, 3),
        'por_edad' => array_values($por_edad), 'pesos' => $pesos,
    ));
}

/** Worldtick: los muertos en accidentes salen de la pirámide en edad de trabajar. */
function ciudad_siniestralidad_cerrar_semana($isla_id)
{
    $c = ciudad_get($isla_id);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    if (!$pob['total']) return;
    $sn = ciudad_siniestralidad($isla_id, $c, $pob);
    // Parte fraccionaria: se redondea al azar para que islas pequeñas también tengan accidentes alguna vez
    $n = (int)floor($sn['muertes_exactas']);
    if (mt_rand(0, 9999) < ($sn['muertes_exactas'] - $n) * 10000) $n++;
    if ($n < 1) return;
    // Los muertos caen donde está el riesgo: más entre niños y ancianos que trabajan
    $pir = $pob['piramide'];
    $tot = 0;
    foreach ($sn['pesos'] as $w) $tot += $w['peso'];
    if ($tot <= 0) return;
    foreach ($sn['pesos'] as $w) $pir[$w['clase']][$w['grupo']] = max(0, $pir[$w['clase']][$w['grupo']] - $n * $w['peso'] / $tot);
    ciudad_pir_guardar($isla_id, $pir);
    ciudad_cache_limpiar();
    ciudad_log($isla_id, 0, "⛑️ $n muerto" . ($n === 1 ? '' : 's') . ' en accidentes laborales esta semana.');
}

// ─── Enfermedades y plagas ──────────────────────────────────────────────────
//
// Brotes con intensidad 0-100%. Cada semana: intensidad × contagio × (1 - contención); se
// extinguen por debajo del 2%. Solo en islas con gobernador.
//   Enfermedades: matan población (intensidad × mortalidad), bajan la felicidad y los impuestos
//   y disparan el consumo de medicinas. Contención: Hospital, cobertura de medicinas y sanidad.
//   Plagas: hunden la producción propia de cultivos (langosta, tizón) o se comen el almacén
//   (ratas). Contención: obras públicas y Base General.
// Las muertes se recuperan poco a poco sin epidemia y con los básicos cubiertos.
// Las enfermedades contagiosas se agotan solas: quien la pasa y sobrevive queda inmune, y cada
// punto de inmunes frena el contagio. Con hospital, medicinas y sanidad se apagan pronto y matan
// poco; sin nada, arrasan hasta que quedan pocos a quien contagiar.

/**
 * clave => [nombre, tipo, icono, contagio semanal, mortalidad (% de infectados que mueren por
 * semana), felicidad (puntos por semana a intensidad 100, clase media), efectos de producción
 * [recurso => reducción a intensidad 100], almacén comido [recurso => % a intensidad 100], peso de aparición]
 */
function ciudad_brotes_catalogo()
{
    return array(
        'fiebre'    => array('Fiebre del puerto', 'enfermedad', '🤒', 1.35, 1.0, 3, array(), array(), 50),
        'escorbuto' => array('Escorbuto', 'enfermedad', '🦷', 1.15, 0.5, 2, array(), array(), 30),
        'peste'     => array('Peste', 'enfermedad', '☠️', 1.6, 15.0, 6, array(), array(), 8),
        'ratas'     => array('Plaga de ratas', 'plaga', '🐀', 1.3, 0, 1, array(), array('comida' => 30, 'grano' => 40), 45),
        'langosta'  => array('Langosta', 'plaga', '🦗', 1.4, 0, 1, array('comida' => 60, 'grano' => 70, 'fibras' => 40), array(), 30),
        'tizon'     => array('Tizón', 'plaga', '🍂', 1.25, 0, 0.5, array('hierbas' => 60, 'fibras' => 50, 'grano' => 30), array(), 25),
        // Ampliación (2026-12-10)
        'colera'     => array('Cólera', 'enfermedad', '🤮', 1.5, 4.0, 4, array(), array(), 12),
        'gripe'      => array('Gripe', 'enfermedad', '🤧', 1.45, 0.3, 1.5, array(), array(), 40),
        'disenteria' => array('Disentería', 'enfermedad', '🦠', 1.3, 2.0, 2.5, array(), array(), 20),
        'viruela'    => array('Viruela', 'enfermedad', '🔴', 1.55, 6.0, 4, array(), array(), 7),
        'tifus'      => array('Tifus', 'enfermedad', '🪳', 1.35, 3.0, 3, array(), array(), 12),
        'pantanos'   => array('Fiebre de los pantanos', 'enfermedad', '🦟', 1.25, 2.0, 2.5, array(), array(), 14),
        'sarampion'  => array('Sarampión', 'enfermedad', '🌡️', 1.5, 1.5, 2, array(), array(), 14),
        'gorgojo'    => array('Gorgojo', 'plaga', '🪲', 1.2, 0, 0.5, array(), array('grano' => 50, 'comida' => 15), 30),
        'termitas'   => array('Termitas', 'plaga', '🐜', 1.2, 0, 0.5, array(), array('madera' => 35), 20),
        'polilla'    => array('Polilla', 'plaga', '🦋', 1.25, 0, 0.5, array(), array('sedas' => 30, 'fibras' => 30, 'ropa' => 15), 18),
        'roya'       => array('Roya', 'plaga', '🍁', 1.3, 0, 0.5, array('tabaco' => 60, 'cafe' => 60, 'fibras' => 20), array(), 14),
        'marea_roja' => array('Marea roja', 'plaga', '🦐', 1.3, 0, 1, array('comida' => 40), array(), 14),
        'ganado'     => array('Peste del ganado', 'plaga', '🐄', 1.35, 0, 1, array('comida' => 45), array(), 15),
        'filoxera'   => array('Filoxera', 'plaga', '🍇', 1.2, 0, 0.5, array('grano' => 30), array('licores' => 20), 12),
    );
}

/**
 * Peso de aparición de cada brote según la isla: estación (primavera, verano, otoño, invierno),
 * agua, hacinamiento, contaminación, presos, chabolismo, vacunación, desastres y turistas.
 */
function ciudad_brotes_pesos($isla_id, $c, $pob, $tipo, $riesgo)
{
    $cat = ciudad_brotes_catalogo();
    $est = function_exists('ciudad_estacion_idx') ? ciudad_estacion_idx() : 0;
    $temp = array(   // × por estación
        'gripe' => array(1, 0.3, 1.5, 3), 'pantanos' => array(1, 3, 1, 0.2), 'colera' => array(1, 2, 1, 0.5), 'tifus' => array(1, 1, 1, 1.5),
        'marea_roja' => array(1, 3, 1, 0.3), 'gorgojo' => array(1, 1, 2, 1), 'termitas' => array(1, 1.5, 1, 0.5), 'langosta' => array(1.5, 2, 0.5, 0),
        'tizon' => array(2, 1, 1.5, 0.3), 'roya' => array(2, 1, 1, 0.3), 'filoxera' => array(1.5, 1.5, 1, 0.3), 'polilla' => array(1, 1.5, 1, 1),
    );
    $rec = ciudad_rec_estado($isla_id, $c, $pob);
    $mu = function_exists('ciudad_mundo') ? ciudad_mundo($c) : array();
    $des = !empty($mu['desastre']['clave']) ? $mu['desastre']['clave'] : '';
    $agua = $rec['recursos']['agua']['cobertura'];
    $cont = ciudad_ambiente($c)['contaminacion'];
    $pesos = array();
    foreach ($cat as $k => $cfg) {
        if ($cfg[1] !== $tipo) continue;
        $w = $cfg[8] * (isset($temp[$k]) ? $temp[$k][$est] : 1);
        if ($k === 'escorbuto' && isset($riesgo['partes']['Faltan básicos'])) $w *= 3;
        if (in_array($k, array('colera', 'disenteria'), true)) {
            if ($agua < 90) $w *= 4;
            if (in_array($des, array('sequia', 'inundacion', 'maremoto'), true)) $w *= 3;
            $w *= 1 + $cont / 25;
        }
        if (in_array($k, array('tifus', 'disenteria'), true)) {
            if (!empty($pob['exceso'])) $w *= 3;
            if (ciudad_penal_presos($c) > 0 && ciudad_politica($c)['condiciones'] <= 1) $w *= 2;
            if ((int)($c['viv_nivel'] ?? 1) === 0) $w *= 2;
        }
        if (in_array($k, array('viruela', 'sarampion'), true) && ciudad_sanidad($c)['medidas']['vacunacion']) $w *= 0.2;
        if (in_array($k, array('fiebre', 'gripe', 'viruela'), true) && !empty($mu['turismo'])) $w *= 1 + 0.5 * max(0, (int)$mu['turismo'] - 1);
        if ($k === 'pantanos' && (float)($c['ecosistema'] ?? 100) > 80) $w *= 1.5;
        if (in_array($k, array('langosta', 'tizon'), true) && $des === 'sequia') $w *= 2;
        if ($k === 'ratas' && in_array($des, array('inundacion', 'maremoto', 'terremoto'), true)) $w *= 3;
        if (function_exists('ciudad_terreno')) $w *= ciudad_terreno($c)['brotes'][$k] ?? 1;   // bioma y rasgos
        if ($w > 0) $pesos[$k] = $w;
    }
    return $pesos;
}

define('CIUDAD_BROTE_FIN', 2);              // intensidad por debajo de la cual se extingue
define('CIUDAD_BROTE_RECUPERA', 0.01);      // fracción de la población base que se recupera por semana

/** ¿Deja inmunes quien la pasa? (el escorbuto es carencia, no contagio: se cura con comida, no inmuniza) */
function ciudad_brote_inmuniza($clave)
{
    return in_array($clave, array('fiebre', 'peste', 'gripe', 'viruela', 'sarampion'), true);
}

/** Factor de contagio por la inmunidad ganada (1 = nadie inmune). */
function ciudad_brote_freno($b)
{
    return ciudad_brote_inmuniza($b['clave']) ? max(0, 1 - (float)($b['inmunes'] ?? 0) / 100) : 1;
}

/** Brotes activos de una isla (cacheado por petición). */
function ciudad_brotes($isla_id, $refrescar = false)
{
    global $db;
    static $cache = array();
    $isla_id = (int)$isla_id;
    if ($refrescar || !isset($cache[$isla_id])) {
        if ($refrescar) ciudad_cache_limpiar();   // los brotes cambian recursos, finanzas y contención
        $cache[$isla_id] = array();
        if ($db->table_exists('op_ciudad_brotes')) {
            $q = $db->simple_select('op_ciudad_brotes', '*', "isla_id='$isla_id' AND fin = 0", array('order_by' => 'inicio'));
            while ($r = $db->fetch_array($q)) { $r['severidad'] = (float)$r['severidad']; $cache[$isla_id][] = $r; }
        }
    }
    return $cache[$isla_id];
}

/** Multiplicadores que imponen los brotes activos: consumo, producción propia e impuestos. */
function ciudad_brotes_modificadores($isla_id)
{
    $cat = ciudad_brotes_catalogo();
    $out = array('consumo' => array(), 'produccion' => array(), 'almacen' => array(), 'impuestos' => 1.0);
    $enf = 0;
    foreach (ciudad_brotes($isla_id) as $b) {
        if (!isset($cat[$b['clave']])) continue;
        $cfg = $cat[$b['clave']];
        $s = $b['severidad'] / 100;
        if ($cfg[1] === 'enfermedad') $enf += $b['severidad'];
        foreach ($cfg[6] as $r => $red) $out['produccion'][$r] = (isset($out['produccion'][$r]) ? $out['produccion'][$r] : 1) * (1 - $red / 100 * $s);
        foreach ($cfg[7] as $r => $pct) $out['almacen'][$r] = (isset($out['almacen'][$r]) ? $out['almacen'][$r] : 0) + $pct * $s;
    }
    $enf = min(100, $enf);
    if ($enf > 0) {
        $out['consumo']['medicinas'] = 1 + 2 * $enf / 100;       // hasta ×3 de medicinas
        $out['impuestos'] = 1 - 0.5 * $enf / 100;                // enfermos que no trabajan: hasta -50%
    }
    // Coyunturas (mala cosecha, huelga, crisis comercial...)
    $dm = ciudad_desafios_mods($isla_id);
    foreach ($dm['produccion'] as $r => $f) $out['produccion'][$r] = ($out['produccion'][$r] ?? 1) * $f;
    foreach ($dm['consumo'] as $r => $f) $out['consumo'][$r] = ($out['consumo'][$r] ?? 1) * $f;
    $out['impuestos'] *= $dm['impuestos'];
    // Mundo: estación, desastre, turistas, consejeros, contrabando y vecinas
    $mm = ciudad_mundo_mods($isla_id);
    foreach ($mm['produccion'] as $r => $f) $out['produccion'][$r] = ($out['produccion'][$r] ?? 1) * $f;
    foreach ($mm['consumo'] as $r => $f) $out['consumo'][$r] = ($out['consumo'][$r] ?? 1) * $f;
    $out['impuestos'] *= $mm['impuestos'];
    return $out;
}

/** Contención (0-0,9) frente a enfermedades o plagas. */
function ciudad_brotes_contencion($isla_id, $c, $pob, $tipo)
{
    $__mk = ciudad_memo_clave(array('cont', $isla_id, $c, $pob, $tipo));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    $edif = ciudad_edificios($isla_id);
    $fin = ciudad_fin_estado($isla_id, $c, $pob);
    $partes = array();
    if ($tipo === 'enfermedad') {
        foreach ($edif as $e) if ($e['tipo'] === 'hospital' && ciudad_edificio_activo($e)) $partes['Hospital (G' . (int)$e['grado'] . ')'] = 0.08 * (int)$e['grado'];
        $rec = ciudad_rec_estado($isla_id, $c, $pob);
        $partes['Medicinas (' . $rec['recursos']['medicinas']['cobertura'] . '%)'] = 0.25 * $rec['recursos']['medicinas']['cobertura'] / 100;
        $f = ciudad_pres_curva($fin['gasto_presupuesto']['sanidad'], $pob['total']);
        if ($f > 0) $partes['Presupuesto de sanidad'] = 0.3 * $f;
        $sn = ciudad_sanidad($c);
        if ($sn['contencion'] > 0) $partes[$sn['cfg'][0]] = $sn['contencion'];
    } else {
        foreach ($edif as $e) if ($e['tipo'] === 'base' && ciudad_edificio_activo($e)) $partes['Base General (G' . (int)$e['grado'] . ')'] = 0.05 * (int)$e['grado'];
        $f = ciudad_pres_curva($fin['gasto_presupuesto']['obras'], $pob['total']);
        if ($f > 0) $partes['Presupuesto de obras públicas'] = 0.35 * $f;
        $f2 = ciudad_pres_curva($fin['gasto_presupuesto']['sanidad'], $pob['total']);
        if ($f2 > 0) $partes['Presupuesto de sanidad'] = 0.15 * $f2;
    }
    foreach ($partes as $k => $v) $partes[$k] = round($v, 3);
    return ciudad_memo_set($__mk, array('total' => min(0.9, array_sum($partes)), 'partes' => $partes));
}

/** Probabilidad (0-1) de un brote nuevo esta semana y su desglose. */
function ciudad_brotes_riesgo($isla_id, $c, $pob, $tipo)
{
    $rec = ciudad_rec_estado($isla_id, $c, $pob);
    $fin = ciudad_fin_estado($isla_id, $c, $pob);
    $partes = array();
    if ($tipo === 'enfermedad') {
        $partes['Riesgo base'] = 0.03;
        $med = $rec['recursos']['medicinas']['cobertura'] / 100;
        if ($med < 1) $partes['Faltan medicinas'] = round(0.10 * (1 - $med), 3);
        $bas = isset($rec['tipos']['basico']) ? $rec['tipos']['basico'] / 100 : 1;
        if ($bas < 1) $partes['Faltan básicos'] = round(0.08 * (1 - $bas), 3);
        if (!empty($pob['exceso'])) $partes['Hacinamiento'] = round(ciudad_sobrepoblacion_cfg()['epidemia'] * $pob['exceso'], 3);
        foreach (ciudad_edificios($isla_id) as $e) if ($e['tipo'] === 'hospital' && ciudad_edificio_activo($e)) $partes['Hospital (G' . (int)$e['grado'] . ')'] = -0.005 * (int)$e['grado'];
        $f = ciudad_pres_curva($fin['gasto_presupuesto']['sanidad'], $pob['total']);
        if ($f > 0) $partes['Presupuesto de sanidad'] = round(-0.025 * $f, 3);
        foreach (ciudad_mundo_riesgo_enf($isla_id, $c) as $mk => $mv) $partes[$mk] = $mv;
    } else {
        $partes['Riesgo base'] = 0.03;
        $lleno = 0;
        foreach (array('comida', 'grano') as $r) {
            $x = $rec['recursos'][$r];
            if ($x['max'] > 0) $lleno = max($lleno, $x['almacen'] / $x['max']);
        }
        if ($lleno > 0.5) $partes['Almacenes de grano y comida llenos'] = round(0.06 * ($lleno - 0.5) * 2, 3);
        $f = ciudad_pres_curva($fin['gasto_presupuesto']['obras'], $pob['total']);
        if ($f > 0) $partes['Presupuesto de obras públicas'] = round(-0.025 * $f, 3);
    }
    $snr = ciudad_sanidad($c);
    $mr = $tipo === 'enfermedad' ? $snr['riesgo_enf'] : $snr['riesgo_pla'];
    $amr = ciudad_ambiente($c);
    if ($tipo === 'enfermedad' && $amr['riesgo_enf'] > 0) $partes['Contaminación'] = $amr['riesgo_enf'];
    $vre = ciudad_vivienda($c)['riesgo_enf'];
    if ($tipo === 'enfermedad' && $vre != 0) $partes['Vivienda'] = $vre;
    if ($tipo === 'plaga') $mr *= $amr['riesgo_pla'];
    if ($mr != 1) $partes[$tipo === 'enfermedad' ? 'Vacunación e higiene' : 'Higiene y residuos'] = round(array_sum($partes) * ($mr - 1), 3);
    return array('total' => max(0.005, min(0.5, array_sum($partes))), 'partes' => $partes);
}

/** Estado para la página. */
function ciudad_brotes_estado($isla_id, $c, $pob)
{
    $cat = ciudad_brotes_catalogo();
    $activos = array();
    foreach (ciudad_brotes($isla_id) as $b) {
        if (!isset($cat[$b['clave']])) continue;
        $cfg = $cat[$b['clave']];
        $cont = ciudad_brotes_contencion($isla_id, $c, $pob, $cfg[1]);
        $g = $cfg[3] * (1 - $cont['total']) * ($cfg[1] === 'enfermedad' ? ciudad_sanidad($c)['contagio'] : 1) * ciudad_brote_freno($b);
        $sig = $b['severidad'] * $g;
        $activos[] = array('id' => (int)$b['id'], 'clave' => $b['clave'], 'nombre' => $cfg[0], 'tipo' => $cfg[1], 'icono' => $cfg[2],
            'severidad' => round($b['severidad'], 1), 'siguiente' => $sig < CIUDAD_BROTE_FIN ? 0 : round(min(100, $sig), 1),
            'contagio' => $cfg[3], 'contencion' => $cont, 'desde' => my_date(ciudad_formato_fecha(), (int)$b['inicio']),
            'muertes' => (int)$b['muertes'], 'inmunes' => ciudad_brote_inmuniza($b['clave']) ? round((float)($b['inmunes'] ?? 0), 1) : null,
            'muertes_semana' => $cfg[1] === 'enfermedad' ? (int)round($pob['total'] * $b['severidad'] / 100 * $cfg[4] / 100 * (1 - ciudad_brotes_contencion($isla_id, $c, $pob, 'enfermedad')['total'] * 0.5)) : 0,
            'efectos' => array('produccion' => $cfg[6], 'almacen' => $cfg[7]));
    }
    $catalogo = array();
    foreach ($cat as $k => $x) $catalogo[$k] = array('nombre' => $x[0], 'tipo' => $x[1], 'icono' => $x[2]);
    $tiene = array('enfermedad' => false, 'plaga' => false);
    foreach ($activos as $a) $tiene[$a['tipo']] = true;
    return array(
        'activos' => $activos,
        'riesgo' => array(
            'enfermedad' => $tiene['enfermedad'] ? null : ciudad_brotes_riesgo($isla_id, $c, $pob, 'enfermedad'),
            'plaga' => $tiene['plaga'] ? null : ciudad_brotes_riesgo($isla_id, $c, $pob, 'plaga'),
        ),
        'bajas' => $pob['bajas'], 'base' => $pob['base'],
        'catalogo' => $catalogo,
    );
}

/** Worldtick: evolución de los brotes, muertes, ratas en el almacén, nuevos brotes y recuperación. */
function ciudad_brotes_cerrar_semana($isla_id)
{
    global $db;
    $p = TABLE_PREFIX;
    $isla_id = (int)$isla_id;
    $c = ciudad_get($isla_id);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    if (!$pob['total']) return;
    $cat = ciudad_brotes_catalogo();
    $activos = ciudad_brotes($isla_id, true);
    $tiene = array('enfermedad' => false, 'plaga' => false);
    $muertes_tot = 0;

    foreach ($activos as $b) {
        if (!isset($cat[$b['clave']])) continue;
        $cfg = $cat[$b['clave']];
        $tiene[$cfg[1]] = true;
        $cont = ciudad_brotes_contencion($isla_id, $c, $pob, $cfg[1]);
        $muertes = 0;
        if ($cfg[1] === 'enfermedad') {
            $muertes = (int)round($pob['total'] * $b['severidad'] / 100 * $cfg[4] / 100 * (1 - $cont['total'] * 0.5));
            $muertes_tot += $muertes;
        }
        // Ratas: se comen parte del almacén
        if ($cfg[7]) {
            $st = json_decode((string)ciudad_get($isla_id)['rec_stock'], true);
            if (is_array($st)) {
                $comido = array();
                foreach ($cfg[7] as $r => $pct) {
                    if (empty($st[$r])) continue;
                    $q = (int)floor($st[$r] * $pct / 100 * $b['severidad'] / 100);
                    if ($q > 0) { $st[$r] -= $q; $comido[] = "$q de " . ciudad_recursos()[$r][0]; }
                }
                if ($comido) {
                    $db->update_query('op_ciudades', array('rec_stock' => $db->escape_string(json_encode($st))), "isla_id='$isla_id'");
                    ciudad_log($isla_id, 0, "{$cfg[2]} {$cfg[0]}: se pierden " . implode(' y ', $comido) . ' del almacén.');
                }
            }
        }
        $sig = $b['severidad'] * $cfg[3] * (1 - $cont['total']) * ($cfg[1] === 'enfermedad' ? ciudad_sanidad($c)['contagio'] : 1) * ciudad_brote_freno($b);
        // Los que la han pasado esta semana y siguen vivos quedan inmunes
        $inm = ciudad_brote_inmuniza($b['clave']) ? min(100, (float)($b['inmunes'] ?? 0) + $b['severidad'] * (1 - $cfg[4] / 100)) : 0;
        if ($sig < CIUDAD_BROTE_FIN) {
            $db->write_query("UPDATE {$p}op_ciudad_brotes SET severidad = 0, fin = " . TIME_NOW . ", muertes = muertes + $muertes WHERE id = '" . (int)$b['id'] . "'");
            ciudad_log($isla_id, 0, "{$cfg[2]} Se extingue el brote de {$cfg[0]}" . ((int)$b['muertes'] + $muertes ? ' (' . ciudad_berries((int)$b['muertes'] + $muertes) . ' muertos en total).' : '.'));
        } else {
            $db->write_query("UPDATE {$p}op_ciudad_brotes SET severidad = " . round(min(100, $sig), 2) . ", inmunes = " . round($inm, 2) . ", muertes = muertes + $muertes WHERE id = '" . (int)$b['id'] . "'");
            if ($muertes > 0) ciudad_log($isla_id, 0, "{$cfg[2]} {$cfg[0]}: $muertes muertos esta semana (intensidad " . round(min(100, $sig)) . '%).');
        }
    }

    // Muertos de las epidemias: salen de la pirámide (sobre todo niños pequeños y ancianos)
    if ($muertes_tot > 0) {
        $pir = ciudad_pir_matar($pob['piramide'], $muertes_tot);
        ciudad_pir_guardar($isla_id, $pir);
    }

    // Brotes nuevos (uno de cada tipo como mucho a la vez)
    foreach (array('enfermedad', 'plaga') as $tipo) {
        if ($tiene[$tipo]) continue;
        $r = ciudad_brotes_riesgo($isla_id, $c, $pob, $tipo);
        if (mt_rand(1, 10000) > (int)round($r['total'] * 10000)) continue;
        $pesos = ciudad_brotes_pesos($isla_id, $c, $pob, $tipo, $r);
        if (!$pesos) continue;
        $clave = ciudad_brotes_elegir($pesos);
        ciudad_brote_iniciar($isla_id, $clave, mt_rand(5, 15), 'azar');
    }
}

function ciudad_brotes_elegir($pesos)
{
    $t = array_sum($pesos);
    $x = mt_rand(1, max(1, (int)round($t * 100))) / 100;
    foreach ($pesos as $k => $w) { $x -= $w; if ($x <= 0) return $k; }
    return key($pesos);
}

function ciudad_brote_iniciar($isla_id, $clave, $severidad, $origen)
{
    global $db;
    $cfg = ciudad_brotes_catalogo()[$clave];
    $db->insert_query('op_ciudad_brotes', array('isla_id' => (int)$isla_id, 'clave' => $db->escape_string($clave), 'severidad' => (float)$severidad,
        'inicio' => TIME_NOW, 'origen' => $db->escape_string($origen)));
    ciudad_log($isla_id, 0, "{$cfg[2]} ¡Brote de {$cfg[0]}! Intensidad inicial: " . round($severidad) . '%.');
    ciudad_brotes($isla_id, true);
}

// ─── Afiliación dinámica ─────────────────────────────────────────────────────
//
// Cada lunes la afiliación de cada clase se mueve según varias presiones (puntos que pasan de
// unas ideologías a otras), multiplicadas por la tolerancia de la clase / 50 (media ×1,
// alta ×0,5, baja ×1,5):
//   - Gobernador: con felicidad > 50 la clase se acerca a su ideología; con < 50 se aleja.
//   - Rebelión ≥ 25%: radicalización hacia los Revolucionarios (o Anárquicos si gobierna uno revolucionario).
//   - Control rebelde tras una sublevación: la ideología que controla la isla gana terreno.
//   - Arraigo: vuelve un 10% hacia la afiliación de partida fijada por el staff.
//   - Eventos de afiliación del staff.

define('CIUDAD_AF_GOBERNADOR', 4);     // puntos/semana máximos (felicidad 100 o 0)
define('CIUDAD_AF_CONTROL', 2);        // puntos/semana para la ideología que controla la isla
define('CIUDAD_AF_ARRAIGO', 0.10);     // fracción de la distancia a la afiliación de partida que se recupera por semana

/** Mueve $p puntos hacia $hacia (negativo: los quita de $hacia y los reparte entre las demás). */
function ciudad_af_mover($dist, $hacia, $p)
{
    $otras = array_diff(array_keys($dist), array($hacia));
    if ($p > 0) {
        $disp = 0; foreach ($otras as $o) $disp += $dist[$o];
        $p = min($p, $disp);
        if ($p <= 0) return $dist;
        foreach ($otras as $o) $dist[$o] -= $p * $dist[$o] / $disp;
        $dist[$hacia] += $p;
    } elseif ($p < 0) {
        $p = min(-$p, $dist[$hacia]);
        if ($p <= 0) return $dist;
        $suma = 0; foreach ($otras as $o) $suma += $dist[$o];
        foreach ($otras as $o) $dist[$o] += $suma > 0 ? $p * $dist[$o] / $suma : $p / count($otras);
        $dist[$hacia] -= $p;
    }
    foreach ($dist as $k => $v) $dist[$k] = max(0, $v);
    return $dist;
}

function ciudad_af_json($json)
{
    $a = $json !== '' && $json !== null ? json_decode($json, true) : null;
    return is_array($a) ? $a : null;
}

/** Eventos de afiliación activos. */
function ciudad_af_eventos($isla_id)
{
    global $db;
    $__mk = ciudad_memo_clave(array('eva', (int)$isla_id));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    $out = array();
    $q = $db->simple_select('op_ciudad_eventos_af', '*', "isla_id='" . (int)$isla_id . "' AND semanas > 0", array('order_by' => 'id'));
    while ($r = $db->fetch_array($q)) $out[] = $r;
    return ciudad_memo_set($__mk, $out);
}

/**
 * Previsión de la semana (puro): por clase, las presiones [motivo, hacia, puntos ya multiplicados
 * por la tolerancia] y la afiliación resultante. null si la isla no tiene afiliación definida.
 */
function ciudad_af_prevision($isla_id, $c, $pob)
{
    $af = ciudad_af_json(isset($c['afiliacion']) ? $c['afiliacion'] : '');
    if (!$af || !$pob['total']) return null;
    $base = ciudad_af_json(isset($c['afiliacion_base']) ? $c['afiliacion_base'] : '');
    if (!$base) $base = $af;
    $afs = ciudad_afiliaciones();
    $clases = ciudad_clases();
    $fel = ciudad_felicidad_valores($c, $pob);

    $afin = '';
    $owner = (int)$c['owner_uid'];
    if ($owner) {
        $f = banda_ficha_principal($owner);
        $afin = ciudad_faccion_afiliacion($f ? $f['faccion'] : '');
    }
    $reb = ciudad_rec_activos($c) ? (float)$c['rebelion'] : 0;
    $radical = $afin === 'rev' ? 'ana' : 'rev';
    $control = !$owner && isset($c['control']) && $c['control'] !== '' && isset($afs[$c['control']]) ? $c['control'] : '';
    $eventos = ciudad_af_eventos($isla_id);

    $out = array();
    foreach ($clases as $k => $cl) {
        $dist = isset($af[$k]) ? $af[$k] : reset($af);
        foreach (array_keys($afs) as $a) $dist[$a] = isset($dist[$a]) ? (float)$dist[$a] : 0.0;
        $mult = $cl[3] / 50;
        $pres = array();
        if ($afin !== '') {
            $p = (($fel['clases'][$k] - 50) / 50) * CIUDAD_AF_GOBERNADOR * $mult;
            if (abs($p) >= 0.01) $pres[] = array('motivo' => $p > 0 ? 'Contenta con el gobernador' : 'Descontenta con el gobernador', 'hacia' => $afin, 'puntos' => round($p, 2));
        }
        if ($reb >= CIUDAD_REB_DISTURBIOS) {
            $pres[] = array('motivo' => 'Radicalización por la rebelión (' . round($reb, 1) . '%)', 'hacia' => $radical, 'puntos' => round(($reb - 20) / 10 * $mult, 2));
        }
        if ($control !== '') {
            $pres[] = array('motivo' => 'Control de la isla tras la sublevación', 'hacia' => $control, 'puntos' => round(CIUDAD_AF_CONTROL * $mult, 2));
        }
        foreach ($eventos as $ev) {
            if ($ev['clase'] !== 'todas' && $ev['clase'] !== $k) continue;
            if (!isset($afs[$ev['hacia']])) continue;
            $pres[] = array('motivo' => $ev['motivo'] . ' (quedan ' . (int)$ev['semanas'] . ' sem.)', 'hacia' => $ev['hacia'], 'puntos' => round((float)$ev['puntos'] * $mult, 2));
        }
        $epa = ciudad_eco_pol($c)['afiliacion'];
        if ($epa && isset($afs[$epa[0]])) $pres[] = array('motivo' => $epa[2], 'hacia' => $epa[0], 'puntos' => round($epa[1] * $mult, 2));
        if (ciudad_cultura($c)['propaganda'] && $afin !== '') $pres[] = array('motivo' => 'Propaganda cultural', 'hacia' => $afin, 'puntos' => round(CIUDAD_PROPAGANDA * $mult, 2));
        $sa = ciudad_comercio_exterior($isla_id, $c)['socio_cfg'];
        if ($sa[2] !== '' && isset($afs[$sa[2]])) $pres[] = array('motivo' => 'Socio comercial: ' . $sa[0], 'hacia' => $sa[2], 'puntos' => round(CIUDAD_SOCIO_AFILIACION * $mult, 2));
        $nueva = $dist;
        foreach ($pres as $pr) $nueva = ciudad_af_mover($nueva, $pr['hacia'], $pr['puntos']);
        // Arraigo hacia la afiliación de partida
        $b = isset($base[$k]) ? $base[$k] : reset($base);
        $arr = array();
        foreach (array_keys($afs) as $a) {
            $d = ((isset($b[$a]) ? (float)$b[$a] : 0) - $nueva[$a]) * CIUDAD_AF_ARRAIGO * (ciudad_cultura($c)['festivales'] ? 1.5 : 1);
            $nueva[$a] += $d;
            if (abs($d) >= 0.05) $arr[$a] = round($d, 2);
        }
        $tot = array_sum($nueva);
        foreach ($nueva as $a => $v) $nueva[$a] = $tot > 0 ? round($v / $tot * 100, 2) : round(100 / count($nueva), 2);
        $cambio = array();
        foreach ($nueva as $a => $v) $cambio[$a] = round($v - $dist[$a], 2);
        $out[$k] = array('actual' => $dist, 'nueva' => $nueva, 'cambio' => $cambio, 'presiones' => $pres, 'arraigo' => $arr, 'multiplicador' => $mult);
    }
    return $out;
}

/** Worldtick: aplica la afiliación prevista y descuenta las semanas de los eventos. */
function ciudad_af_cerrar_semana($isla_id)
{
    global $db;
    $c = ciudad_get($isla_id);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    $prev = ciudad_af_prevision($isla_id, $c, $pob);
    if (!$prev) return;
    $nueva = array();
    foreach ($prev as $k => $x) $nueva[$k] = $x['nueva'];
    $upd = array('afiliacion' => $db->escape_string(json_encode($nueva)));
    if (!ciudad_af_json(isset($c['afiliacion_base']) ? $c['afiliacion_base'] : '')) $upd['afiliacion_base'] = $db->escape_string($c['afiliacion']);
    $db->update_query('op_ciudades', $upd, "isla_id='" . (int)$isla_id . "'");
    if ($db->table_exists('op_ciudad_eventos_af')) {
        $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudad_eventos_af SET semanas = semanas - 1 WHERE isla_id = '" . (int)$isla_id . "' AND semanas > 0");
    }
}

// ─── Simulación de cambios (vista previa del presupuesto, sin guardar) ──────

/**
 * Indicadores que dependen de las decisiones del gobernador, para comparar el estado actual con
 * uno hipotético ($c con otro presupuesto). Cada uno: [valor, etiqueta, unidad, 1 si más es mejor / -1 si menos es mejor].
 */
function ciudad_simulacion_resumen($isla_id, $c, $es_staff)
{
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    if (!$pob['total'] || !ciudad_rec_activos($c)) return array();
    $out = array();
    $fel = array('alta' => 0, 'media' => 0, 'baja' => 0);
    foreach (ciudad_felicidad_efectos($isla_id, $c, 0) as $e) {
        foreach ($fel as $k => $v) if ($e['clase'] === 'todas' || $e['clase'] === $k) $fel[$k] += $e['puntos'];
    }
    foreach ($fel as $k => $v) $out['fel_' . $k] = array(round($v, 2), 'Felicidad clase ' . $k . ' (puntos el lunes)', '', 1);
    $reb = ciudad_rebelion_estado($isla_id, $c, $pob);
    $out['rebelion'] = array($reb['prevista'], 'Rebelión el lunes', '%', -1);
    if ($reb['disturbios']['edificios']) $out['disturbios'] = array($reb['disturbios']['dano'], 'Daño por disturbios', '%', -1);
    $sn = ciudad_siniestralidad($isla_id, $c, $pob);
    $out['muertes_lab'] = array($sn['muertes_exactas'], 'Muertes laborales por semana', '', -1);
    $tr = ciudad_rec_estado($isla_id, $c, $pob)['trabajo'];
    $out['produccion'] = array(round($tr['factor'] * 100, 1), 'Producción (mano de obra)', '%', 1);
    $out['paro'] = array(round($tr['paro'] * 100, 1), 'Paro censado', '%', -1);
    $ce = ciudad_brotes_contencion($isla_id, $c, $pob, 'enfermedad');
    $cp = ciudad_brotes_contencion($isla_id, $c, $pob, 'plaga');
    $out['cont_enf'] = array(round($ce['total'] * 100, 1), 'Contención de enfermedades', '%', 1);
    $out['cont_pla'] = array(round($cp['total'] * 100, 1), 'Contención de plagas', '%', 1);
    $re = ciudad_brotes_riesgo($isla_id, $c, $pob, 'enfermedad');
    $rp = ciudad_brotes_riesgo($isla_id, $c, $pob, 'plaga');
    $out['riesgo_enf'] = array(round($re['total'] * 100, 2), 'Riesgo de epidemia nueva', '%', -1);
    $out['riesgo_pla'] = array(round($rp['total'] * 100, 2), 'Riesgo de plaga nueva', '%', -1);
    $fin = ciudad_fin_estado($isla_id, $c, $pob);
    $out['neto'] = array($fin['neto'], 'Saldo del tesoro el lunes', ' berries', 1);
    $mant = 0;
    foreach ($fin['gastos'] as $g) if (strpos($g['concepto'], 'Mantenimiento') === 0) $mant += $g['berries'];
    $out['mantenimiento'] = array($mant, 'Mantenimiento de edificios', ' berries', -1);
    $rep = CIUDAD_DUR_OBRAS_REPARA * ciudad_pres_curva($fin['gasto_presupuesto']['obras'], $pob['total']) - CIUDAD_DUR_DESGASTE - ciudad_sobrepoblacion_cfg()['desgaste'] * $pob['exceso'] + ciudad_vivienda($c)['durabilidad'];
    $out['capacidad'] = array($pob['capacidad'], 'Capacidad de población', '', 1);
    $out['durabilidad'] = array(round($rep, 2), 'Durabilidad de los edificios por semana', '%', 1);
    $cp = ciudad_crimen_prevision($isla_id, $c, $pob);
    $out['crimen'] = array($cp['crimen']['nuevo'], 'Crimen organizado el lunes', '%', -1);
    $out['corrupcion'] = array($cp['corrupcion']['nuevo'], 'Corrupción el lunes', '%', -1);
    $out['inflacion'] = array(ciudad_inflacion_prevision($isla_id, $c, $pob)['tasa'], 'Inflación semanal', '%', -1);
    $out['produccion_tr'] = array(round(ciudad_rec_estado($isla_id, $c, $pob)['trabajo']['oferta']), 'Trabajadores disponibles', '', 1);
    $amv = ciudad_ambiente_prevision($isla_id, $c, $pob);
    $out['contaminacion'] = array($amv['contaminacion']['nuevo'], 'Contaminación el lunes', '', -1);
    $out['ecosistema'] = array($amv['ecosistema']['nuevo'], 'Salud del ecosistema el lunes', '', 1);
    $dfv = ciudad_defensa_valor($isla_id, $c, $pob);
    $out['defensa'] = array($dfv['inmune'] ? 100 : $dfv['total'], 'Defensa ante eventos (victoria)', '%', 1);
    $dmp = ciudad_demografia_prevision($isla_id, $c, $pob)['resumen'];
    $out['muertes_nat'] = array($dmp['muertes'] + $dmp['vejez'], 'Muertes naturales el lunes', '', -1);
    $out['nacimientos'] = array($dmp['nacimientos'], 'Nacimientos el lunes', '', 1);
    $out['formacion'] = array(ciudad_educacion_prevision($isla_id, $c, $pob)['nueva'], 'Formación de la población el lunes', '', 1);
    $rs = ciudad_rec_estado($isla_id, $c, $pob);
    $out['cob_basicos'] = array($rs['tipos']['basico'] ?? 0, 'Cobertura de básicos', '%', 1);
    $out['cob_lujo'] = array($rs['tipos']['lujo'] ?? 0, 'Cobertura de lujo', '%', 1);
    $dm = ciudad_demografia_prevision($isla_id, $c, $pob)['resumen'];
    $out['inmigrantes'] = array($dm['inmigrantes'], 'Inmigrantes el lunes', '', 0);
    $out['emigrantes'] = array($dm['emigrantes'], 'Emigrantes el lunes', '', -1);
    $pen = ciudad_penal_prevision($isla_id, $c, $pob);
    $out['presos'] = array($pen['nuevo'], 'Presos el lunes', '', 0);
    $out['detenciones'] = array($pen['detenciones'], 'Detenciones por semana', '', 0);
    $out['saturacion'] = array(round($pen['saturacion'] * 100, 1), 'Saturación de las prisiones', '%', -1);
    $il = ciudad_ilegales_prevision($isla_id, $c, $pob);
    $out['vigilancia'] = array(round($il['vigilancia'] * 100, 1), 'Vigilancia contra la inmigración ilegal', '%', 1);
    if ($es_staff) $out['ilegales'] = array($il['llegan'] - $il['se_van'], 'No censados: saldo semanal (staff)', '', -1);
    return $out;
}

// ─── Presupuesto: reparto en % de los ingresos de la semana ─────────────────

/**
 * Partidas: clave => [nombre, icono, descripción, puntos de felicidad máximos por semana
 * para [alta, media, baja]]. El efecto depende del gasto por habitante con rendimientos
 * decrecientes: puntos = máx × (1 - e^(-gasto por habitante / CIUDAD_PRES_REF)).
 * Gastar CIUDAD_PRES_REF berries por habitante da el 63% del máximo; el doble, el 86%.
 */
function ciudad_pres_partidas()
{
    return array(
        // Felicidad máxima por semana [alta, media, baja] (balance 2026-12-10: a la mitad)
        'seguridad' => array('Seguridad', '🛡️', 'Patrullas y guardia urbana.', array(0.75, 0.5, 0.25)),
        'sanidad'   => array('Sanidad', '⚕️', 'Médicos y salubridad.', array(0.75, 0.75, 0.75)),
        'educacion' => array('Educación', '📚', 'Escuelas y bibliotecas.', array(0.25, 0.75, 0.5)),
        'festejos'  => array('Festejos y ocio', '🎉', 'Fiestas, espectáculos y tabernas.', array(0.25, 0.5, 1)),
        'ayudas'    => array('Ayudas a los pobres', '🍲', 'Comedores y subsidios.', array(0, 0, 1.25)),
        'obras'     => array('Obras públicas', '🏗️', 'Calles, puertos y reparaciones: abarata el mantenimiento de los edificios (hasta un 50%).', array(0.15, 0.15, 0.15)),
        'laboral'   => array('Seguridad laboral', '⛑️', 'Inspecciones, equipo y formación: reduce los accidentes laborales (hasta un 70%).', array(0, 0.15, 0.25)),
        'justicia'  => array('Justicia y policía', '⚖️', 'Tribunales, inspectores y policía: combate el crimen organizado y la corrupción.', array(0.15, 0.1, 0.05)),
    );
}
define('CIUDAD_PRES_REF', 40);           // berries por habitante y semana de referencia
define('CIUDAD_PRES_OBRAS_MAX', 0.5);    // reducción máxima del mantenimiento por obras públicas

function ciudad_pres_curva($gasto, $habitantes)
{
    if ($gasto <= 0 || $habitantes <= 0) return 0;
    return 1 - exp(-($gasto / $habitantes) / CIUDAD_PRES_REF);
}

/** Reparto guardado: partida => % (enteros, suman como mucho 100). */
function ciudad_pres_reparto($c)
{
    $p = isset($c['presupuesto']) && $c['presupuesto'] !== '' ? json_decode($c['presupuesto'], true) : array();
    $out = array();
    foreach (array_keys(ciudad_pres_partidas()) as $k) $out[$k] = is_array($p) && isset($p[$k]) ? max(0, min(100, (int)$p[$k])) : 0;
    return $out;
}

// ─── Crimen organizado, corrupción e inflación ───────────────────────────────
//
// Crimen (0-100) cada semana: + 0,15 × paro censado (%) + 0,5 × no censados (% del censo)
//   + 0,08 × (50 - felicidad de la clase baja) + 0,05 × corrupción − 8 × seguridad − 10 × justicia
//   − 0,8 por grado del Puesto de Guardia − 0,5 por grado del Centro de Comunicaciones − 10% de sí mismo.
//   Efectos: −30% × crimen de los impuestos (extorsión), roba un 0,3% × crimen del lujo almacenado,
//   felicidad (−3/−2/−1 × crimen) y más trata de personas (llegadas de no censados × (1 + crimen)).
// Corrupción (0-100): + 1 + 0,03 × crimen + tentación de un tesoro grande − 6 × justicia − 3 × educación
//   − 10% de sí misma. Efectos: −40% × corrupción de los impuestos (desvío), el presupuesto rinde
//   −50% × corrupción, felicidad −2 × corrupción y rebelión +3 × corrupción.
// Inflación (% semanal): 0,05 + 2 × escasez de básicos + 0,5 × escasez de lujo + 0,5 × corrupción
//   − 0,3 si se venden excedentes (máx. 5%, mín. −1%). Índice de precios (100 al empezar): encarece
//   obras, reparaciones, importaciones y mantenimiento; los impuestos solo suben a medias; las
//   pensiones pierden valor; por encima del 0,5% semanal resta felicidad (sobre todo a la clase baja).
// (seguridad, justicia, educación = efecto 0-1 de su partida del presupuesto)

define('CIUDAD_CRIMEN_IMPUESTOS', 0.3);
define('CIUDAD_CORR_IMPUESTOS', 0.4);
define('CIUDAD_CORR_PRESUPUESTO', 0.5);
define('CIUDAD_INF_TOLERABLE', 0.5);   // % semanal de inflación que no molesta

function ciudad_economia($c)
{
    return array(
        'crimen' => isset($c['crimen']) ? max(0, min(100, (float)$c['crimen'])) : 0,
        'corrupcion' => isset($c['corrupcion']) ? max(0, min(100, (float)$c['corrupcion'])) : 0,
        'indice' => isset($c['indice_precios']) && (float)$c['indice_precios'] > 0 ? (float)$c['indice_precios'] : 100,
    );
}

/** Precio con la inflación de la isla. */
function ciudad_precio($c, $base)
{
    // Tope de 2.000 M: la inflación nunca deja una obra por encima de lo que un jugador puede pagar
    return (int)min(2000000000, round($base * ciudad_economia($c)['indice'] / 100));
}

function ciudad_crimen_prevision($isla_id, $c, $pob)
{
    $eco = ciudad_economia($c);
    $t = ciudad_rec_estado($isla_id, $c, $pob)['trabajo'];
    $fin = ciudad_fin_estado($isla_id, $c, $pob);
    $fel = ciudad_felicidad_valores($c, $pob);
    $seg = ciudad_pres_curva($fin['gasto_presupuesto']['seguridad'], $pob['total']);
    $jus = ciudad_pres_curva($fin['gasto_presupuesto']['justicia'] ?? 0, $pob['total']);
    $edu = ciudad_pres_curva($fin['gasto_presupuesto']['educacion'], $pob['total']);
    $gua = 0; $com = 0;
    foreach (ciudad_edificios($isla_id) as $e) {
        if (!ciudad_edificio_activo($e)) continue;
        if ($e['tipo'] === 'guardia') $gua = (int)$e['grado'];
        if ($e['tipo'] === 'comunicaciones') $com = (int)$e['grado'];
    }
    $cr = array();
    if ($t['paro'] > 0) $cr['Paro'] = 0.15 * $t['paro'] * 100 * ciudad_eco_pol($c)['paro_mult'];
    $ileg = $pob['total'] > 0 ? (float)$pob['ilegales'] / $pob['total'] * 100 : 0;
    if ($ileg > 0) $cr['Población no censada'] = 0.5 * $ileg;
    if ($fel['clases']['baja'] < 50) $cr['Pobreza (felicidad de la clase baja)'] = 0.08 * (50 - $fel['clases']['baja']);
    if ($eco['corrupcion'] > 0) $cr['Corrupción'] = 0.05 * $eco['corrupcion'];   // balance: antes 0,1 (el bucle crimen↔corrupción no tenía techo)
    if ($seg > 0) $cr['Presupuesto de seguridad'] = -8 * $seg;
    if ($jus > 0) $cr['Justicia y policía'] = -10 * $jus;
    if ($gua) $cr['Puesto de Guardia (G' . $gua . ')'] = -0.8 * $gua;
    if ($com) $cr['Centro de Comunicaciones (G' . $com . ')'] = -0.5 * $com;
    if ($eco['crimen'] > 0) $cr['Desgaste natural'] = -0.1 * $eco['crimen'];      // balance: antes 0,05
    $pol = ciudad_politica($c);
    if ($pol['interior']['toque']) $cr['Toque de queda'] = -2;
    if ($pol['interior']['marcial']) $cr['Ley marcial'] = -3;
    $mgc = ciudad_migracion_mods($c);
    if ($mgc['crimen'] != 0) $cr['Política migratoria'] = $mgc['crimen'];
    $soc = ciudad_comercio_exterior($isla_id, $c)['socio_cfg'];
    if ($soc[4] != 0) $cr['Socio: ' . $soc[0]] = $soc[4];
    $edc = ciudad_educacion($c);
    if (abs($edc['crimen']) >= 0.01) $cr['Formación de la población'] = $edc['crimen'];
    foreach ($edc['crimen_sistema'] as $dk => $dv) $cr[$dk] = $dv;
    foreach (ciudad_defensa($c)['crimen'] as $dk => $dv) $cr[$dk] = $dv;
    foreach (ciudad_eco_pol($c)['crimen'] as $dk => $dv) $cr[$dk] = $dv;
    foreach (ciudad_vivienda($c)['crimen'] as $dk => $dv) $cr[$dk] = $dv;
    $pen = ciudad_penal_prevision($isla_id, $c, $pob);
    foreach ($pen['crimen'] as $k => $v) $cr[$k] = $v;
    $mcr = ciudad_mundo_crimen($c);
    foreach ($mcr['crimen'] as $k => $v) $cr[$k] = $v;
    $co = array('Deriva natural' => 1.0);
    if ($eco['crimen'] > 0) $co['Crimen organizado'] = 0.03 * $eco['crimen'];     // balance: antes 0,05
    $tes = (int)$c['tesoro'];
    if ($tes > 1000000) $co['Tesoro abultado (tentación)'] = 1.0 * log10($tes / 1000000);   // balance: antes 0,5 (guardar sin gastar también cuesta)
    if ($pol['interior']['censura']) $co['Censura (nadie vigila al poder)'] = 0.5;
    if ($soc[5] != 0) $co['Socio: ' . $soc[0]] = $soc[5];
    if (abs($edc['corrupcion']) >= 0.01) $co['Formación de la población'] = $edc['corrupcion'];
    foreach ($edc['corr_sistema'] as $dk => $dv) $co[$dk] = $dv;
    $apc = ciudad_aporte_presion($c);
    if ($apc > 0) $co['Dinero del bolsillo del gobernador (atrae a los buitres)'] = round(CIUDAD_APORTE_CORRUPCION * $apc, 2);
    foreach ($mcr['corrupcion'] as $k => $v) $co[$k] = $v;
    foreach (ciudad_defensa($c)['corrupcion'] as $dk => $dv) $co[$dk] = $dv;
    foreach (ciudad_eco_pol($c)['corrupcion'] as $dk => $dv) $co[$dk] = $dv;
    foreach (ciudad_vivienda($c)['corrupcion'] as $dk => $dv) $co[$dk] = $dv;
    if ($jus > 0) $co['Justicia y policía'] = -6 * $jus;
    if ($edu > 0) $co['Educación'] = -3 * $edu;
    if ($eco['corrupcion'] > 0) $co['Desgaste natural'] = -0.1 * $eco['corrupcion'];   // balance: antes 0,08
    foreach ($cr as $k => $v) $cr[$k] = round($v, 2);
    foreach ($co as $k => $v) $co[$k] = round($v, 2);
    return array(
        'crimen' => array('actual' => round($eco['crimen'], 1), 'delta' => round(array_sum($cr), 2), 'nuevo' => round(max(0, min(100, $eco['crimen'] + array_sum($cr))), 2), 'partes' => $cr),
        'corrupcion' => array('actual' => round($eco['corrupcion'], 1), 'delta' => round(array_sum($co), 2), 'nuevo' => round(max(0, min(100, $eco['corrupcion'] + array_sum($co))), 2), 'partes' => $co),
    );
}

function ciudad_inflacion_prevision($isla_id, $c, $pob)
{
    $__mk = ciudad_memo_clave(array('inf', $isla_id, $c, $pob));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    $eco = ciudad_economia($c);
    $rec = ciudad_rec_estado($isla_id, $c, $pob);
    $p = array('Base' => 0.05);   // balance: antes 0,1
    $bas = isset($rec['tipos']['basico']) && $rec['tipos']['basico'] !== null ? $rec['tipos']['basico'] / 100 : 1;
    $luj = isset($rec['tipos']['lujo']) && $rec['tipos']['lujo'] !== null ? $rec['tipos']['lujo'] / 100 : 1;
    if ($bas < 1) $p['Escasez de básicos'] = 2 * (1 - $bas);
    if ($luj < 1) $p['Escasez de lujo'] = 0.5 * (1 - $luj);
    if ($eco['corrupcion'] > 0) $p['Corrupción'] = 0.5 * $eco['corrupcion'] / 100;
    $exc = 0;
    foreach ($rec['recursos'] as $r) $exc += $r['perdido'];
    if ($exc > 0) $p['Excedentes a la venta'] = -0.3;
    $cm = ciudad_comercio_mods($c);
    if ($cm['inflacion'] != 0) $p[$cm['nombre']] = $cm['inflacion'];
    $epi = ciudad_eco_pol($c);
    foreach ($epi['inflacion'] as $ik => $iv) $p[$ik] = $iv;
    $cxi = ciudad_comercio_exterior($isla_id, $c);
    if ($cxi['arancel'] > 0) $p['Aranceles (' . round($cxi['arancel'] * 100) . '%)'] = round($cxi['arancel'] * CIUDAD_ARANCEL_INFLACION, 3);
    if ($cxi['socio_cfg'][3] != 0) $p['Socio: ' . $cxi['socio_cfg'][0]] = $cxi['socio_cfg'][3];
    $apr = ciudad_aporte_presion($c);
    if ($apr > 0) $p['Dinero del bolsillo del gobernador (dinero fácil)'] = CIUDAD_APORTE_INFLACION * $apr;
    foreach (ciudad_mundo_inflacion($c) as $ik => $iv) $p[$ik] = $iv;
    foreach ($p as $k => $v) $p[$k] = round($v, 3);
    $tasa = round(max(-1, min(5, array_sum($p))), 3);
    return ciudad_memo_set($__mk, array('tasa' => $tasa, 'partes' => $p, 'indice' => round($eco['indice'], 2), 'nuevo' => round($eco['indice'] * (1 + $tasa / 100), 3)));
}

function ciudad_economia_estado($isla_id, $c, $pob)
{
    $pr = ciudad_crimen_prevision($isla_id, $c, $pob);
    $inf = ciudad_inflacion_prevision($isla_id, $c, $pob);
    return array('crimen' => $pr['crimen'], 'corrupcion' => $pr['corrupcion'], 'inflacion' => $inf,
        'inflacion_ultima' => round((float)$c['inflacion_ultima'], 3), 'tolerable' => CIUDAD_INF_TOLERABLE);
}

function ciudad_economia_cerrar_semana($isla_id)
{
    global $db;
    ciudad_cache_limpiar();
    $c = ciudad_get($isla_id);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    if (!$pob['total']) return;
    $pr = ciudad_crimen_prevision($isla_id, $c, $pob);
    $inf = ciudad_inflacion_prevision($isla_id, $c, $pob);
    $upd = array('crimen' => $pr['crimen']['nuevo'], 'corrupcion' => $pr['corrupcion']['nuevo'],
        'indice_precios' => $inf['nuevo'], 'inflacion_ultima' => $inf['tasa']);
    // El crimen roba artículos de lujo del almacén
    $robo = 0.003 * $pr['crimen']['actual'];
    $st = json_decode((string)$c['rec_stock'], true);
    if ($robo > 0 && is_array($st)) {
        $robado = array();
        foreach (ciudad_recursos() as $k => $r) {
            if ($r[1] !== 'lujo' || empty($st[$k])) continue;
            $q = (int)floor($st[$k] * $robo);
            if ($q > 0) { $st[$k] -= $q; $robado[] = "$q de " . mb_strtolower($r[0]); }
        }
        if ($robado) {
            $upd['rec_stock'] = $db->escape_string(json_encode($st));
            ciudad_log($isla_id, 0, '🕶️ El crimen organizado roba ' . implode(', ', $robado) . ' del almacén.');
        }
    }
    $db->update_query('op_ciudades', $upd, "isla_id='" . (int)$isla_id . "'");
}

// ─── Política interior y exterior, código penal y prisiones ─────────────────

define('CIUDAD_FORZADOS_RENDIMIENTO', 0.7);   // un preso en trabajos forzados rinde un 70%
define('CIUDAD_FRONTERAS_ILEGALES', 0.2);     // con fronteras cerradas llegan un 20% de los no censados
define('CIUDAD_CALABOZOS', 0.001);            // sin penitenciaría: plazas para el 0,1% de la población

/** Interior: clave => [nombre, descripción, felicidad/sem. [alta, media, baja]]. */
function ciudad_politicas_interior()
{
    return array(
        'toque'    => array('Toque de queda', 'Crimen −2/sem.', array(-0.8, -0.8, -0.8)),
        'censura'  => array('Censura', 'Rebelión −2/sem., pero corrupción +0,5/sem. (nadie vigila al poder).', array(-0.3, -0.8, -0.5)),
        'marcial'  => array('Ley marcial', 'Rebelión −5/sem. y crimen −3/sem.', array(-2, -2, -2)),
        'forzados' => array('Trabajos forzados', 'Los presos trabajan (rinden un 70%), pero mueren el doble en prisión.', array(-0.5, -0.5, -0.5)),
    );
}

/** Comercio: nivel => [nombre, importación ×, venta de excedentes ×, producción propia ×, inflación +%/sem., felicidad clase alta]. */
function ciudad_comercio_opciones()
{
    return array(
        0 => array('Libre comercio', 0.75, 1.5, 0.88, -0.15, 0.8),
        1 => array('Comercio neutral', 1, 1, 1, 0, 0),
        2 => array('Proteccionismo', 1.4, 0.8, 1.2, 0.25, -0.8),
    );
}

/** Código penal: nivel => [nombre, detenciones ×, condena (semanas), disuasión del crimen/sem., felicidad, % de detenidos ejecutados]. */
function ciudad_codigos_penales()
{
    return array(
        0 => array('Indulgente', 0.4, 3, 1, 0.5, 0),
        1 => array('Moderado', 1, 8, -0.5, 0, 0),
        2 => array('Severo', 1.5, 16, -1.5, -0.3, 0),
        3 => array('Draconiano', 2.5, 40, -5, -2, 0.2),
    );
}

/** Condiciones: nivel => [nombre, coste por preso y semana, comida ×, felicidad general, muertes por semana, reincidencia (crimen por liberado por mil)]. */
function ciudad_condiciones()
{
    return array(
        0 => array('Inhumanas', 0, 0.4, -2.5, 0.03, 0.8),
        1 => array('Duras', 50, 0.8, -0.8, 0.008, 0.3),
        2 => array('Dignas', 150, 1, 0, 0.002, 0),
        3 => array('Buenas', 300, 1.2, 0.3, 0.001, -0.2),
        4 => array('Reformadoras', 500, 1.3, 1, 0.001, -0.7),
    );
}

/** Plazas por grado de penitenciaría. */
function ciudad_penitenciaria_plazas() { return array(0, 100, 300, 700, 1500, 3000); }

function ciudad_politica($c)
{
    $int = isset($c['pol_interior']) && $c['pol_interior'] !== '' ? json_decode($c['pol_interior'], true) : array();
    $out = array('interior' => array());
    foreach (ciudad_politicas_interior() as $k => $x) $out['interior'][$k] = !empty($int[$k]) ? 1 : 0;
    $out['comercio'] = isset($c['comercio']) ? max(0, min(2, (int)$c['comercio'])) : 1;
    // Inmigración: 0 puertas abiertas, 1 regulada, 2 selectiva, 3 cerrada (la antigua casilla «fronteras cerradas» equivale a 3)
    $out['inmigracion'] = isset($c['pol_inmigracion']) ? max(0, min(3, (int)$c['pol_inmigracion'])) : 1;
    if (!empty($c['fronteras']) && $out['inmigracion'] === 1) $out['inmigracion'] = 3;
    $out['emigracion'] = isset($c['pol_emigracion']) ? max(0, min(2, (int)$c['pol_emigracion'])) : 0;
    $mx = isset($c['pol_migracion']) && $c['pol_migracion'] !== '' ? json_decode($c['pol_migracion'], true) : array();
    $out['migracion'] = array('repatriacion' => !empty($mx['repatriacion']) ? 1 : 0, 'incentivos' => !empty($mx['incentivos']) ? 1 : 0);
    $out['fronteras'] = $out['inmigracion'] === 3 ? 1 : 0;
    $out['codigo'] = isset($c['codigo_penal']) ? max(0, min(3, (int)$c['codigo_penal'])) : 1;
    $out['condiciones'] = isset($c['condiciones']) ? max(0, min(4, (int)$c['condiciones'])) : 2;
    return $out;
}

function ciudad_comercio_mods($c)
{
    $pol = ciudad_politica($c);
    $o = ciudad_comercio_opciones()[$pol['comercio']];
    $imp = $o[1] * ($pol['fronteras'] ? 1.1 : 1);
    return array('nombre' => $o[0], 'importacion' => $imp, 'venta' => $o[2], 'produccion' => $o[3], 'inflacion' => $o[4], 'felicidad_alta' => $o[5]);
}

// ─── Locales comerciales de jugadores ───────────────────────────────────────
//
// El Gremio de Mercaderes da huecos de negocio según su grado. Un jugador compra una parcela
// comercial al precio que fija el gobernador + un 3,5% de impuesto de transmisión patrimonial
// (todo al tesoro de la isla) y abre en ella uno o varios negocios; cada negocio ocupa un hueco.
// Cualquier jugador puede abrir cualquier tipo de negocio (el oficio es ambientación).

define('CIUDAD_LOCAL_ITP', 0.035);   // impuesto de transmisión patrimonial

/** Huecos de negocio por grado del Gremio de Mercaderes. */
function ciudad_gremio_huecos_por_grado() { return array(0, 2, 4, 6, 9, 12); }

/** Tipos de negocio: clave => [nombre, icono, oficio de referencia]. */
function ciudad_negocios_catalogo()
{
    return array(
        'herreria'      => array('Herrería', '⚒️', 'Artesano'),
        'sastreria'     => array('Sastrería', '🧵', 'Artesano'),
        'taller_arte'   => array('Taller de artesanía', '🏺', 'Artesano'),
        'consulta'      => array('Consulta médica', '🩺', 'Médico'),
        'farmacia'      => array('Farmacia', '💊', 'Médico'),
        'cartografia'   => array('Taller de cartografía', '🗺️', 'Navegante'),
        'escuela_nav'   => array('Escuela de navegación', '🧭', 'Navegante'),
        'ingenieria'    => array('Taller de ingeniería', '⚙️', 'Inventor'),
        'laboratorio'   => array('Laboratorio', '🧪', 'Inventor'),
        'astillero'     => array('Astillero privado', '⛵', 'Carpintero'),
        'carpinteria'   => array('Carpintería', '🪚', 'Carpintero'),
        'restaurante'   => array('Restaurante', '🍽️', 'Cocinero'),
        'taberna'       => array('Taberna', '🍺', 'Cocinero'),
        'tienda'        => array('Tienda de mercancías', '🛍️', 'Mercader'),
        'casa_cambio'   => array('Casa de cambio', '💱', 'Mercader'),
        'imprenta'      => array('Imprenta y periódico', '📰', 'Investigador'),
        'biblioteca'    => array('Archivo y biblioteca', '📚', 'Investigador'),
        'establo'       => array('Establo de domadores', '🐾', 'Aventurero'),
        'guias'         => array('Agencia de guías y cazadores', '🏹', 'Aventurero'),
        'mercado'       => array('Puesto de mercado', '🧺', 'Recolector'),
        'almacen'       => array('Almacén mayorista', '📦', 'Recolector'),
        'otro'          => array('Otro negocio', '🏪', ''),
    );
}

/** Huecos totales que da el Gremio activo de la isla. */
function ciudad_gremio_huecos($isla_id)
{
    $t = ciudad_gremio_huecos_por_grado();
    foreach (ciudad_edificios($isla_id) as $e) if ($e['tipo'] === 'mercaderes' && ciudad_edificio_activo($e)) return $t[(int)$e['grado']];
    return 0;
}

function ciudad_negocios_usados($isla_id)
{
    global $db;
    return (int)$db->fetch_field($db->simple_select('op_ciudad_negocios', 'COUNT(*) AS n', "isla_id='" . (int)$isla_id . "'"), 'n');
}

/** Ofertas de compra de parcelas/huecos: las recibidas (dueño o staff) y las enviadas por el visitante. */
function ciudad_ofl_estado($isla_id, $viewer, $locales)
{
    global $db;
    $out = array('recibidas' => array(), 'enviadas' => array());
    if (!$viewer) return $out;
    $staff = banda_es_staff($viewer);
    $nombres_neg = array();
    foreach ($locales as $l) foreach ($l['negocios'] as $n) $nombres_neg[$n['id']] = $n['nombre'];
    $q = $db->simple_select('op_ciudad_ofertas_locales', '*', "isla_id='" . (int)$isla_id . "'", array('order_by' => 'creado', 'order_dir' => 'DESC'));
    while ($o = $db->fetch_array($q)) {
        $lid = (int)$o['local_id'];
        if (!isset($locales[$lid])) continue;
        $f = banda_ficha_principal((int)$o['comprador_uid']);
        $item = array('id' => (int)$o['id'], 'tipo' => $o['tipo'], 'local_id' => $lid, 'negocio_id' => (int)$o['negocio_id'],
            'objetivo' => $o['tipo'] === 'parcela' ? ($locales[$lid]['nombre'] ?: 'Parcela comercial') : (isset($nombres_neg[(int)$o['negocio_id']]) ? $nombres_neg[(int)$o['negocio_id']] : 'Hueco'),
            'precio' => (int)$o['precio'], 'itp' => (int)$o['itp'], 'mensaje' => $o['mensaje'], 'fecha' => my_date('relative', (int)$o['creado']),
            'comprador' => $f && $f['nombre'] !== '' ? $f['nombre'] : ('#' . (int)$o['comprador_uid']), 'comprador_link' => '/op/personaje.php?uid=' . (int)$o['comprador_uid']);
        if ((int)$o['comprador_uid'] === (int)$viewer) $out['enviadas'][] = $item;
        if ($locales[$lid]['mio'] || $staff) $out['recibidas'][] = $item;
    }
    return $out;
}

function ciudad_locales_estado($isla_id, $c, $viewer)
{
    global $db;
    $cat = ciudad_negocios_catalogo();
    $huecos = ciudad_gremio_huecos($isla_id);
    $locales = array();
    $q = $db->simple_select('op_ciudad_locales', '*', "isla_id='" . (int)$isla_id . "'", array('order_by' => 'comprado'));
    while ($l = $db->fetch_array($q)) {
        $f = banda_ficha_principal((int)$l['owner_uid']);
        $locales[(int)$l['id']] = array('id' => (int)$l['id'], 'nombre' => $l['nombre'], 'comprado' => my_date(ciudad_formato_fecha(), (int)$l['comprado']),
            'precio' => (int)$l['precio'], 'impuesto' => (int)$l['impuesto'],
            'dueno' => array('uid' => (int)$l['owner_uid'], 'nombre' => $f && $f['nombre'] !== '' ? $f['nombre'] : ('#' . (int)$l['owner_uid']),
                'avatar' => $f && $f['avatar1'] !== '' ? $f['avatar1'] : '/images/op/uploads/AvatarBiografia_One_Piece_Gaiden_Foro_Rol.png',
                'link' => '/op/personaje.php?uid=' . (int)$l['owner_uid']),
            'mio' => $viewer > 0 && (int)$l['owner_uid'] === (int)$viewer, 'negocios' => array(), 'pagados' => (int)$l['huecos_pagados']);
    }
    $usados = 0;
    $esc = ciudad_neg_escaparates($isla_id);
    $pedidos = array();
    $q = $db->simple_select('op_ciudad_negocios', '*', "isla_id='" . (int)$isla_id . "'", array('order_by' => 'abierto'));
    while ($n = $db->fetch_array($q)) {
        $usados++;
        if (!isset($locales[(int)$n['local_id']])) continue;
        $t = isset($cat[$n['tipo']]) ? $cat[$n['tipo']] : $cat['otro'];
        $esc_n = isset($esc['ofertas'][(int)$n['id']]) ? $esc['ofertas'][(int)$n['id']] : array();
        foreach (isset($esc_n['compra']) ? $esc_n['compra'] : array() as $of) $pedidos[] = $of['objeto_id'];
        $locales[(int)$n['local_id']]['negocios'][] = array('id' => (int)$n['id'], 'tipo' => $n['tipo'], 'tipo_nombre' => $t[0], 'icono' => $t[1], 'oficio' => $t[2],
            'impuesto' => ciudad_neg_impuesto($n), 'subvencionado' => $n['impuesto'] !== null && $n['impuesto'] !== '',
            'venta' => isset($esc_n['venta']) ? $esc_n['venta'] : array(), 'compra' => isset($esc_n['compra']) ? $esc_n['compra'] : array(),
            'historial' => isset($esc['historial'][(int)$n['id']]) ? $esc['historial'][(int)$n['id']] : array(),
            'nombre' => $n['nombre'], 'descripcion' => $n['descripcion'], 'abierto' => my_date(ciudad_formato_fecha(), (int)$n['abierto']),
            // fuera de los huecos actuales (si el Gremio bajó de grado o está en ruinas): cerrado hasta que haya sitio
            'cerrado' => $usados > $huecos);
    }
    $tipos = array();
    foreach ($cat as $k => $x) $tipos[$k] = array('nombre' => $x[0], 'icono' => $x[1], 'oficio' => $x[2]);
    $precio = (int)$c['precio_local'];
    $tiene_ficha = $viewer > 0 && (bool)banda_ficha_principal($viewer);
    // Por qué no se puede comprar (para explicarlo en la página)
    $motivo = '';
    if ($huecos < 1) $motivo = 'La isla no tiene un Gremio de Mercaderes activo: es el que da los huecos para negocios. El gobernador tiene que construirlo.';
    elseif ($huecos - $usados < 1) $motivo = 'Todos los huecos del Gremio de Mercaderes están ocupados. Mejorar el Gremio da más.';
    elseif ($precio < 1) $motivo = 'El gobernador todavía no ha puesto a la venta las parcelas comerciales (precio 0).';
    elseif (!$viewer) $motivo = 'Inicia sesión para comprar una parcela comercial.';
    elseif (!$tiene_ficha) $motivo = 'Necesitas una ficha aprobada para comprar una parcela comercial.';
    return array(
        'huecos' => $huecos, 'usados' => $usados, 'libres' => max(0, $huecos - $usados), 'por_grado' => ciudad_gremio_huecos_por_grado(),
        'precio' => $precio, 'itp' => CIUDAD_LOCAL_ITP, 'impuesto' => (int)round($precio * CIUDAD_LOCAL_ITP),
        'locales' => array_values($locales), 'tipos' => $tipos,
        'puede_comprar' => $tiene_ficha && $precio > 0 && $huecos - $usados > 0, 'motivo_no_compra' => $motivo,
        'puede_fijar' => $viewer > 0 && ($viewer === (int)$c['owner_uid'] || banda_es_staff($viewer)),
        'impuesto_general' => CIUDAD_NEG_IMPUESTO,
        'cliente' => $tiene_ficha,
        // Lo que el visitante tiene de los objetos que piden los negocios, y su inventario comerciable si tiene una parcela aquí
        'mis_cuentas' => ciudad_inv_cuentas($viewer, $pedidos),
        'ofertas_locales' => ciudad_ofl_estado($isla_id, $viewer, $locales),
        'mi_inventario' => array_filter($locales, function ($l) { return $l['mio']; }) ? ciudad_inv_comerciables($viewer) : array(),
    );
}

// ─── Vivienda y urbanismo ────────────────────────────────────────────────────

/**
 * Políticas de vivienda: nivel => [nombre, descripción, capacidad ×, coste por habitante y semana,
 * felicidad [alta, media, baja], crimen/sem., contaminación/sem., riesgo de epidemia (puntos de prob.)].
 */
function ciudad_vivienda_opciones()
{
    return ciudad_coste_pol(3, array(
        0 => array('Chabolismo tolerado', 'Cada cual se construye lo que puede donde puede.', 1.3, 0, array(0.3, -0.2, -1.5), 1, 0.6, 0.03),
        1 => array('Mercado libre de vivienda', 'Las casas se compran y alquilan sin intervención.', 1, 0, array(0, 0, 0), 0, 0, 0),
        2 => array('Vivienda social', 'Casas baratas para quien lo necesita.', 1.05, 2, array(0, 0.2, 0.5), -0.3, 0, 0),
        3 => array('Vivienda pública universal', 'Un hogar digno para todos: +20% de capacidad, crimen −1/sem. y rebelión −1/sem., pero adjudicar los pisos se presta a chanchullos (corrupción +0,3/sem.).', 1.2, 5, array(-0.3, 1, 1.6), -1, 0, -0.01),
    ));
}

/** Medidas de urbanismo: clave => [nombre, descripción, coste por habitante y semana]. Efectos en ciudad_vivienda(). */
function ciudad_urbanismo_medidas()
{
    return ciudad_coste_pol(2, array(
        'ensanche'   => array('Plan de ensanche', 'Calles y manzanas nuevas: capacidad +10% y los edificios se desgastan 0,3%/sem. menos.', 1.5),
        'alumbrado'  => array('Alumbrado y calles empedradas', 'Crimen −0,5/sem. y felicidad +0,2.', 1),
        'zonas'      => array('Zonificación por barrios', 'Cada clase en su barrio: felicidad alta +0,4 y baja −0,3; crimen +0,2/sem. en los guetos.', 0),
        'alquileres' => array('Control de alquileres', 'Felicidad baja +0,4 y media +0,2, pero se construye menos (capacidad −5%) y corrupción +0,1/sem.', 0),
        'expropiar'  => array('Expropiaciones para obra pública', 'Obras y reparaciones −15%; felicidad alta −0,6 y media −0,2; rebelión +0,3/sem.', 0),
    ));
}

function ciudad_vivienda($c)
{
    $nivel = isset($c['viv_nivel']) ? max(0, min(3, (int)$c['viv_nivel'])) : 1;
    $cfg = ciudad_vivienda_opciones()[$nivel];
    $j = isset($c['viv_pol']) && $c['viv_pol'] !== '' ? json_decode($c['viv_pol'], true) : array();
    $m = array(); $coste = $cfg[3];
    foreach (ciudad_urbanismo_medidas() as $k => $x) { $m[$k] = !empty($j[$k]) ? 1 : 0; if ($m[$k]) $coste += $x[2]; }
    $out = array('nivel' => $nivel, 'cfg' => $cfg, 'medidas' => $m, 'capacidad' => $cfg[2], 'coste' => $coste, 'obras' => 1, 'durabilidad' => 0,
        'felicidad' => array(), 'crimen' => array(), 'corrupcion' => array(), 'rebelion' => array(), 'contaminacion' => $cfg[6], 'riesgo_enf' => $cfg[7]);
    foreach (array('alta', 'media', 'baja') as $i => $cl) if ($cfg[4][$i] != 0) $out['felicidad'][] = array($cl, $cfg[4][$i], 'Vivienda: ' . mb_strtolower($cfg[0]));
    if ($cfg[5] != 0) $out['crimen']['Vivienda: ' . mb_strtolower($cfg[0])] = $cfg[5];
    if ($nivel === 3) {
        $out['rebelion']['Vivienda para todos: nadie sin techo'] = -1;
        $out['corrupcion']['Adjudicación de viviendas públicas'] = 0.3;
    }
    if ($m['ensanche']) { $out['capacidad'] *= 1.1; $out['durabilidad'] = 0.3; }
    if ($m['alumbrado']) { $out['crimen']['Alumbrado y calles'] = -0.5; $out['felicidad'][] = array('todas', 0.2, 'Alumbrado y calles empedradas'); }
    if ($m['zonas']) { $out['crimen']['Guetos'] = 0.2; $out['felicidad'][] = array('alta', 0.4, 'Zonificación por barrios'); $out['felicidad'][] = array('baja', -0.3, 'Zonificación por barrios'); }
    if ($m['alquileres']) { $out['capacidad'] *= 0.95; $out['corrupcion']['Control de alquileres'] = 0.1; $out['felicidad'][] = array('baja', 0.4, 'Control de alquileres'); $out['felicidad'][] = array('media', 0.2, 'Control de alquileres'); }
    if ($m['expropiar']) { $out['obras'] = 0.85; $out['rebelion']['Expropiaciones'] = 0.3; $out['felicidad'][] = array('alta', -0.6, 'Expropiaciones'); $out['felicidad'][] = array('media', -0.2, 'Expropiaciones'); }
    return $out;
}

/** Multiplicador del coste de obras y reparaciones (banco de la isla, expropiaciones). */
function ciudad_factor_obras($c)
{
    return ciudad_eco_pol($c)['obras'] * ciudad_vivienda($c)['obras'];
}

function ciudad_vivienda_estado($isla_id, $c, $pob)
{
    $v = ciudad_vivienda($c);
    $idx = ciudad_economia($c)['indice'] / 100;
    $op = array();
    foreach (ciudad_vivienda_opciones() as $k => $x) $op[] = array('nivel' => $k, 'nombre' => $x[0], 'desc' => $x[1], 'capacidad' => $x[2], 'coste' => (int)round($pob['total'] * $x[3] * $idx),
        'felicidad' => $x[4], 'crimen' => $x[5], 'contaminacion' => $x[6], 'riesgo_enf' => $x[7]);
    $med = array();
    foreach (ciudad_urbanismo_medidas() as $k => $x) $med[$k] = array('nombre' => $x[0], 'desc' => $x[1], 'coste' => (int)round($pob['total'] * $x[2] * $idx), 'activa' => $v['medidas'][$k]);
    return array('nivel' => $v['nivel'], 'opciones' => $op, 'medidas' => $med, 'capacidad' => $pob['capacidad'], 'mult_capacidad' => round($v['capacidad'], 3), 'ocupacion' => $pob['ocupacion']);
}

// ─── Medioambiente ───────────────────────────────────────────────────────────
//
// Contaminación (0-100) cada semana: + población / 20.000 + 0,05 por grado de edificio activo
//   + (madera + 3 × gemas producidas) / 100, todo × la postura; − 5% de sí misma − medidas.
//   Efectos: mortalidad natural × (1 + contaminación / 200); felicidad −1 (alta) / −1,5 (media) / −2 (baja)
//   a contaminación 100; riesgo de epidemia + contaminación × 0,05 puntos %.
// Ecosistema (0-100, empieza en 100): − presión extractiva (por cada mil habitantes de la población de
//   partida, ponderada: minería 3, tala 1, hierbas y fibras 0,5, comida y grano 0,05) × 0,3 × postura;
//   + 6% de lo que le falta para 100 + medidas. Efectos: la producción propia de comida, madera,
//   hierbas, grano, fibras y gemas × (0,6 + 0,4 × ecosistema / 100).

/** Posturas: nivel => [nombre, descripción, extracción (madera y gemas) ×, contaminación ×, presión sobre el ecosistema ×, coste por habitante y semana, felicidad [alta, media, baja]]. */
function ciudad_ambiente_opciones()
{
    return ciudad_coste_pol(5, array(
        0 => array('Explotación sin límites', 'Talar y excavar todo lo posible.', 1.35, 2.2, 2.2, 0, array(1, -0.3, -0.3)),
        1 => array('Sin regulación', 'Nadie se preocupa por el entorno.', 1, 1, 1, 0, array(0, 0, 0)),
        2 => array('Regulación ambiental', 'Licencias y límites a la tala y la minería.', 0.9, 0.7, 0.7, 1, array(0.2, 0.2, 0.1)),
        3 => array('Conservación estricta', 'La naturaleza de la isla es intocable.', 0.55, 0.25, 0.25, 2.5, array(0.2, 1.1, 0.4)),
    ));
}

/** Medidas: clave => [nombre, descripción, coste por habitante y semana]. */
function ciudad_ambiente_medidas()
{
    return ciudad_coste_pol(2, array(
        'reforestacion' => array('Reforestación', 'Contaminación −3/sem. y ecosistema +1/sem.', 1.5),
        'residuos'      => array('Gestión de residuos', 'Contaminación −2/sem. y riesgo de plaga −15%.', 1),
        'vedas'         => array('Vedas de pesca y caza', 'Ecosistema +2/sem., pero comida −10%.', 0),
        'parques'       => array('Zonas protegidas', 'Ecosistema +1,5/sem. y felicidad +0,3, pero hierbas y fibras −10%.', 1),
    ));
}

function ciudad_ambiente($c)
{
    $nivel = isset($c['amb_postura']) ? max(0, min(3, (int)$c['amb_postura'])) : 1;
    $cfg = ciudad_ambiente_opciones()[$nivel];
    $j = isset($c['amb_pol']) && $c['amb_pol'] !== '' ? json_decode($c['amb_pol'], true) : array();
    $m = array();
    foreach (ciudad_ambiente_medidas() as $k => $x) $m[$k] = !empty($j[$k]) ? 1 : 0;
    $cont = isset($c['contaminacion']) ? max(0, min(100, (float)$c['contaminacion'])) : 0;
    $ecos = isset($c['ecosistema']) ? max(0, min(100, (float)$c['ecosistema'])) : 100;
    $fe = 0.6 + 0.4 * $ecos / 100;
    $prod = array('comida' => $fe, 'madera' => $fe * $cfg[2], 'hierbas' => $fe, 'grano' => $fe, 'fibras' => $fe, 'gemas' => $fe * $cfg[2]);
    if ($m['vedas']) $prod['comida'] *= 0.9;
    if ($m['parques']) { $prod['hierbas'] *= 0.9; $prod['fibras'] *= 0.9; }
    $fel = array();
    foreach (array('alta', 'media', 'baja') as $i => $cl) if ($cfg[6][$i] != 0) $fel[] = array($cl, $cfg[6][$i], 'Medioambiente: ' . mb_strtolower($cfg[0]));
    if ($m['parques']) $fel[] = array('todas', 0.3, 'Zonas protegidas');
    if ($cont >= 1) foreach (array('alta' => 1, 'media' => 1.5, 'baja' => 2) as $cl => $f) $fel[] = array($cl, -$f * $cont / 100, 'Contaminación (' . round($cont) . ')');
    return array('nivel' => $nivel, 'cfg' => $cfg, 'medidas' => $m, 'contaminacion' => $cont, 'ecosistema' => $ecos, 'produccion' => $prod,
        'mortalidad' => 1 + $cont / 200, 'riesgo_enf' => round($cont * 0.0005, 4), 'riesgo_pla' => $m['residuos'] ? 0.85 : 1,
        'felicidad' => $fel, 'coste' => $cfg[5]);
}

function ciudad_ambiente_prevision($isla_id, $c, $pob)
{
    $a = ciudad_ambiente($c);
    $rec = ciudad_rec_estado($isla_id, $c, $pob)['recursos'];
    $pp = function ($k) use ($rec) { return isset($rec[$k]) ? (float)$rec[$k]['produccion_propia'] : 0; };
    $grados = 0;
    foreach (ciudad_edificios($isla_id) as $e) if (ciudad_edificio_activo($e)) $grados += (int)$e['grado'];
    $cp = array();
    $cp['Población'] = $pob['total'] / 20000 * $a['cfg'][3];
    if ($grados) $cp['Edificios'] = 0.05 * $grados * $a['cfg'][3];
    $ext = ($pp('madera') + 3 * $pp('gemas')) / 100 * $a['cfg'][3];
    if ($ext > 0) $cp['Tala y minería'] = $ext;
    if ($a['contaminacion'] > 0) $cp['Limpieza natural'] = -0.05 * $a['contaminacion'];
    if ($a['medidas']['reforestacion']) $cp['Reforestación'] = -3;
    if ($a['medidas']['residuos']) $cp['Gestión de residuos'] = -2;
    $vc = ciudad_vivienda($c)['contaminacion'];
    if ($vc != 0) $cp['Chabolismo'] = $vc;
    $miles = max(1, $pob['base'] / 1000);
    $presion = ($pp('gemas') * 3 + $pp('madera') + ($pp('hierbas') + $pp('fibras')) * 0.5 + ($pp('comida') + $pp('grano')) * 0.05) / $miles * 0.3 * $a['cfg'][4];
    $ep = array();
    if ($presion > 0) $ep['Extracción de recursos'] = -$presion;
    if ($a['ecosistema'] < 100) $ep['Recuperación natural'] = 0.06 * (100 - $a['ecosistema']);
    if ($a['medidas']['reforestacion']) $ep['Reforestación'] = 1;
    if ($a['medidas']['vedas']) $ep['Vedas de pesca y caza'] = 2;
    if ($a['medidas']['parques']) $ep['Zonas protegidas'] = 1.5;
    foreach ($cp as $k => $v) $cp[$k] = round($v, 2);
    foreach ($ep as $k => $v) $ep[$k] = round($v, 2);
    return array(
        'contaminacion' => array('actual' => round($a['contaminacion'], 1), 'delta' => round(array_sum($cp), 2), 'nuevo' => round(max(0, min(100, $a['contaminacion'] + array_sum($cp))), 2), 'partes' => $cp),
        'ecosistema' => array('actual' => round($a['ecosistema'], 1), 'delta' => round(array_sum($ep), 2), 'nuevo' => round(max(0, min(100, $a['ecosistema'] + array_sum($ep))), 2), 'partes' => $ep),
    );
}

function ciudad_ambiente_estado($isla_id, $c, $pob)
{
    $a = ciudad_ambiente($c);
    $idx = ciudad_economia($c)['indice'] / 100;
    $pos = array();
    foreach (ciudad_ambiente_opciones() as $k => $x) $pos[] = array('nivel' => $k, 'nombre' => $x[0], 'desc' => $x[1], 'extraccion' => $x[2], 'contaminacion' => $x[3], 'presion' => $x[4],
        'coste' => (int)round($pob['total'] * $x[5] * $idx), 'felicidad' => $x[6]);
    $med = array();
    foreach (ciudad_ambiente_medidas() as $k => $x) $med[$k] = array('nombre' => $x[0], 'desc' => $x[1], 'coste' => (int)round($pob['total'] * $x[2] * $idx), 'activa' => $a['medidas'][$k]);
    return array('nivel' => $a['nivel'], 'posturas' => $pos, 'medidas' => $med, 'prevision' => ciudad_ambiente_prevision($isla_id, $c, $pob),
        'efectos' => array('mortalidad' => round(($a['mortalidad'] - 1) * 100, 1), 'riesgo_enf' => round($a['riesgo_enf'] * 100, 2),
            'produccion' => round((0.6 + 0.4 * $a['ecosistema'] / 100 - 1) * 100, 1)));
}

function ciudad_ambiente_cerrar_semana($isla_id)
{
    global $db;
    ciudad_cache_limpiar();
    $c = ciudad_get($isla_id);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    if (!$pob['total']) return;
    $pr = ciudad_ambiente_prevision($isla_id, $c, $pob);
    $db->update_query('op_ciudades', array('contaminacion' => $pr['contaminacion']['nuevo'], 'ecosistema' => $pr['ecosistema']['nuevo']), "isla_id='" . (int)$isla_id . "'");
}

// ─── Economía y trabajo ──────────────────────────────────────────────────────

define('CIUDAD_SUBVENCION_COSTE', 8);   // berries por habitante y semana (balance: antes 2)
define('CIUDAD_SUBSIDIO_PARO', 320);    // berries por parado y semana (balance: antes 80)
define('CIUDAD_ESTANCO', 0.1);          // el Estado se queda el 10% del valor de licores y especias consumidos

/** Modelos: nivel => [nombre, descripción, producción ×, felicidad [alta, media, baja], corrupción/sem., crimen/sem., inflación %/sem., empleo estatal, [ideología, puntos, motivo]]. */
function ciudad_eco_modelos()
{
    return array(
        0 => array('Libre mercado', 'Cada cual a lo suyo: mucha más producción, pero los ricos ganan y los pobres pierden.', 1.12, array(1.2, 0.2, -1.2), 0.4, 0.5, 0, false, array('gm', 0.3, 'Libre mercado')),
        1 => array('Economía mixta', 'Mercado con algo de Estado.', 1, array(0, 0, 0), 0, 0, 0, false, null),
        2 => array('Intervencionismo', 'El Estado regula: algo menos de producción y de inflación, mejor para los pobres.', 0.95, array(-0.5, 0.1, 0.6), 0.3, 0, -0.2, false, null),
        3 => array('Economía planificada', 'El Estado lo decide todo y da trabajo a todos (sin paro), pero sin incentivos se produce mucho menos.', 0.8, array(-2, -0.2, 1.5), 0.6, 0, -0.1, true, array('rev', 0.5, 'Economía planificada')),
    );
}

/** Medidas: clave => [nombre, descripción, grupo]. Los efectos se aplican en ciudad_eco_pol(). */
function ciudad_eco_medidas()
{
    return array(
        'precios'      => array('Control de precios', 'Inflación −0,3%/sem., pero escasez: los mercaderes traen la mitad y se produce un 5% menos. Felicidad baja +0,3.', 'economia'),
        'subvenciones' => array('Subvenciones agrícolas', 'Producción propia de comida y grano +15%.', 'economia'),
        'estanco'      => array('Estanco de licores y especias', 'El tesoro se queda el 10% de su valor. Felicidad alta −0,2 y media −0,2.', 'economia'),
        'banco'        => array('Banco de la isla', 'Obras y reparaciones −10%; inflación +0,1%/sem. y corrupción +0,2/sem.', 'economia'),
        'salario'      => array('Salario mínimo', 'Felicidad baja +0,6 y media +0,2, pero los patronos contratan más en negro (+10% de los puestos).', 'trabajo'),
        'sindicatos'   => array('Sindicatos legales', 'Felicidad media +0,4 y baja +0,4, rebelión −0,5/sem.; las huelgas restan un 3% de productividad.', 'trabajo'),
        'huelgas'      => array('Prohibición de huelgas', 'Productividad +2%, pero felicidad baja −0,5 y media −0,3 y rebelión +0,5/sem. (con sindicatos legales se anulan).', 'trabajo'),
        'subsidio'     => array('Subsidio de desempleo', 'Cada parado cobra cada semana; el paro resta la mitad de felicidad y de crimen.', 'trabajo'),
    );
}

function ciudad_eco_pol($c)
{
    $nivel = isset($c['eco_modelo']) ? max(0, min(3, (int)$c['eco_modelo'])) : 1;
    $mo = ciudad_eco_modelos()[$nivel];
    $j = isset($c['eco_pol']) && $c['eco_pol'] !== '' ? json_decode($c['eco_pol'], true) : array();
    $m = array();
    foreach (ciudad_eco_medidas() as $k => $x) $m[$k] = !empty($j[$k]) ? 1 : 0;
    $out = array('nivel' => $nivel, 'cfg' => $mo, 'medidas' => $m, 'produccion' => $mo[2], 'produccion_rec' => array(), 'productividad' => 1,
        'importacion_privada' => 1, 'obras' => 1, 'negro_extra' => 0, 'paro_mult' => 1, 'empleo_estatal' => $mo[7],
        'felicidad' => array(), 'crimen' => array(), 'corrupcion' => array(), 'rebelion' => array(), 'inflacion' => array(), 'afiliacion' => $mo[8]);
    foreach (array('alta', 'media', 'baja') as $i => $cl) if ($mo[3][$i] != 0) $out['felicidad'][] = array($cl, $mo[3][$i], $mo[0]);
    if ($mo[4] != 0) $out['corrupcion'][$mo[0]] = $mo[4];
    if ($mo[5] != 0) $out['crimen'][$mo[0]] = $mo[5];
    if ($mo[6] != 0) $out['inflacion'][$mo[0]] = $mo[6];
    if ($m['precios']) {
        $out['inflacion']['Control de precios'] = -0.3; $out['importacion_privada'] *= 0.5; $out['produccion'] *= 0.95;
        $out['felicidad'][] = array('baja', 0.3, 'Control de precios');
    }
    if ($m['subvenciones']) { $out['produccion_rec']['comida'] = 1.15; $out['produccion_rec']['grano'] = 1.15; }
    if ($m['estanco']) { $out['felicidad'][] = array('alta', -0.2, 'Estanco'); $out['felicidad'][] = array('media', -0.2, 'Estanco'); }
    if ($m['banco']) { $out['obras'] = 0.9; $out['inflacion']['Banco de la isla'] = 0.1; $out['corrupcion']['Banco de la isla'] = 0.2; }
    if ($m['salario']) { $out['negro_extra'] = 0.1; $out['felicidad'][] = array('baja', 0.6, 'Salario mínimo'); $out['felicidad'][] = array('media', 0.2, 'Salario mínimo'); }
    $sind = $m['sindicatos'] && !$m['huelgas'];
    $proh = $m['huelgas'] && !$m['sindicatos'];
    if ($sind) {
        $out['productividad'] *= 0.97; $out['rebelion']['Sindicatos legales'] = -0.5;
        $out['felicidad'][] = array('media', 0.4, 'Sindicatos legales'); $out['felicidad'][] = array('baja', 0.4, 'Sindicatos legales');
    }
    if ($proh) {
        $out['productividad'] *= 1.02; $out['rebelion']['Prohibición de huelgas'] = 0.5;
        $out['felicidad'][] = array('baja', -0.5, 'Prohibición de huelgas'); $out['felicidad'][] = array('media', -0.3, 'Prohibición de huelgas');
    }
    if ($m['subsidio']) $out['paro_mult'] = 0.5;
    return $out;
}

function ciudad_eco_pol_estado($isla_id, $c, $pob)
{
    $e = ciudad_eco_pol($c);
    $mod = array();
    foreach (ciudad_eco_modelos() as $k => $x) $mod[] = array('nivel' => $k, 'nombre' => $x[0], 'desc' => $x[1], 'produccion' => $x[2], 'felicidad' => $x[3], 'corrupcion' => $x[4], 'crimen' => $x[5], 'inflacion' => $x[6]);
    $med = array();
    $idx = ciudad_economia($c)['indice'] / 100;
    $t = ciudad_rec_estado($isla_id, $c, $pob)['trabajo'];
    foreach (ciudad_eco_medidas() as $k => $x) {
        $coste = 0;
        if ($k === 'subvenciones') $coste = (int)round($pob['total'] * CIUDAD_SUBVENCION_COSTE * $idx);
        if ($k === 'subsidio') $coste = (int)round($t['oferta'] * $t['paro'] * CIUDAD_SUBSIDIO_PARO * $idx);
        $med[$k] = array('nombre' => $x[0], 'desc' => $x[1], 'grupo' => $x[2], 'coste' => $coste, 'activa' => $e['medidas'][$k]);
    }
    return array('nivel' => $e['nivel'], 'modelos' => $mod, 'medidas' => $med, 'subsidio_paro' => ciudad_precio($c, CIUDAD_SUBSIDIO_PARO));
}

// ─── Seguridad y defensa ─────────────────────────────────────────────────────
//
// Defensa ante eventos de conquista (guía): 50% + Base General (+5/10/20/40%; grado 5: la isla no
// puede ser conquistada por eventos) + postura y medidas − rebelión / 2 − (50 − felicidad) / 2 si la
// felicidad baja de 50. El modificador por reputación lo pone el narrador.

define('CIUDAD_PATRULLAS_ILEGALES', 0.7);

/** Posturas: nivel => [nombre, coste por habitante y semana, defensa %, felicidad [alta, media, baja], mano de obra ×, crimen/sem., rebelión/sem., descripción]. */
/**
 * Balance (2026-12-10): las políticas cuestan ×4 lo que marcan sus catálogos para que compitan con el
 * presupuesto (antes todas juntas no llegaban al 20% de lo recaudado). Se aplica sobre la columna de coste.
 */
define('CIUDAD_COSTE_POLITICAS', 4);
function ciudad_coste_pol($idx, $arr)
{
    foreach ($arr as $k => $v) if (isset($v[$idx]) && is_numeric($v[$idx])) $arr[$k][$idx] = $v[$idx] * CIUDAD_COSTE_POLITICAS;
    return $arr;
}

function ciudad_defensa_opciones()
{
    return ciudad_coste_pol(1, array(
        0 => array('Desmilitarizada', 0, -25, array(-0.5, 0.6, 1.2), 1, 1, 0, 'Sin tropas: tranquilidad, pero la isla queda indefensa.'),
        1 => array('Guarnición mínima', 1, 0, array(0, 0, 0), 1, 0, 0, 'Una pequeña guarnición en el puerto.'),
        2 => array('Defensa reforzada', 3, 10, array(-0.1, -0.2, -0.2), 1, 0, 0, 'Más soldados y vigías.'),
        3 => array('Militarización', 8, 40, array(0.8, -1, -2), 0.94, 0, -3, 'La isla es un cuartel: reclutas, toques de corneta y desfiles.'),
    ));
}

/** Medidas: clave => [nombre, descripción, coste por habitante y semana, defensa %, felicidad [alta, media, baja], mano de obra ×, crimen/sem., corrupción/sem.]. */
function ciudad_defensa_medidas()
{
    return ciudad_coste_pol(2, array(
        'milicia'        => array('Milicia ciudadana', 'Vecinos armados a tiempo parcial.', 0, 8, array(0, -0.2, 0), 0.98, -0.5, 0),
        'servicio'       => array('Servicio militar obligatorio', 'Los jóvenes pasan por el cuartel.', 0, 15, array(0, -0.6, -0.6), 0.95, 0, 0),
        'fortificaciones'=> array('Fortificaciones costeras', 'Murallas, baterías y torres en la costa.', 2, 10, array(0, 0, 0), 1, 0, 0),
        'contraespionaje'=> array('Contrainteligencia', 'Agentes que vigilan a vigilantes y enemigos (con Centro de Comunicaciones, defensa +5%).', 1.5, 0, array(-0.2, 0, 0), 1, -0.5, -0.3),
        'patrullas'      => array('Patrullas navales', 'Barcos vigilando las aguas: no censados −30%, apertura comercial +5%.', 2, 0, array(0, 0, 0), 1, 0, 0),
    ));
}

function ciudad_defensa($c)
{
    $nivel = isset($c['defensa_nivel']) ? max(0, min(3, (int)$c['defensa_nivel'])) : 1;
    $cfg = ciudad_defensa_opciones()[$nivel];
    $j = isset($c['defensa_pol']) && $c['defensa_pol'] !== '' ? json_decode($c['defensa_pol'], true) : array();
    $m = array(); $trab = $cfg[4]; $cr = array(); $co = array(); $reb = array();
    foreach (ciudad_defensa_medidas() as $k => $x) {
        $m[$k] = !empty($j[$k]) ? 1 : 0;
        if (!$m[$k]) continue;
        $trab *= $x[5];
        if ($x[6] != 0) $cr[$x[0]] = $x[6];
        if ($x[7] != 0) $co[$x[0]] = $x[7];
    }
    if ($cfg[5] != 0) $cr['Defensa: ' . mb_strtolower($cfg[0])] = $cfg[5];
    if ($cfg[6] != 0) $reb['Defensa: ' . mb_strtolower($cfg[0])] = $cfg[6];
    return array('nivel' => $nivel, 'cfg' => $cfg, 'medidas' => $m, 'trabajo' => $trab, 'crimen' => $cr, 'corrupcion' => $co, 'rebelion' => $reb);
}

/** Probabilidad de victoria defensiva ante un evento (sin la reputación, que pone el narrador). */
function ciudad_defensa_valor($isla_id, $c, $pob)
{
    $d = ciudad_defensa($c);
    $p = array('Base' => 50);
    $inmune = false;
    $bono = array(1 => 5, 2 => 10, 3 => 20, 4 => 40);
    $com = false;
    foreach (ciudad_edificios($isla_id) as $e) {
        if (!ciudad_edificio_activo($e)) continue;
        if ($e['tipo'] === 'base') {
            $g = (int)$e['grado'];
            if ($g >= 5) $inmune = true; elseif (isset($bono[$g])) $p['Base General (G' . $g . ')'] = $bono[$g];
        }
        if ($e['tipo'] === 'comunicaciones') $com = true;
    }
    if ($d['cfg'][2] != 0) $p['Postura: ' . mb_strtolower($d['cfg'][0])] = $d['cfg'][2];
    foreach (ciudad_defensa_medidas() as $k => $x) if ($d['medidas'][$k] && $x[3] != 0) $p[$x[0]] = $x[3];
    if ($d['medidas']['contraespionaje'] && $com) $p['Contrainteligencia + Centro de Comunicaciones'] = 5;
    $reb = (float)$c['rebelion'];
    if ($reb > 0) $p['Rebelión'] = -round($reb / 2, 1);
    $fel = (float)ciudad_felicidad_valores($c, $pob)['total'];
    if ($fel < 50) $p['Pueblo descontento'] = -round((50 - $fel) / 2, 1);
    return array('total' => round(max(0, min(100, array_sum($p))), 1), 'partes' => $p, 'inmune' => $inmune);
}

function ciudad_defensa_estado($isla_id, $c, $pob)
{
    $d = ciudad_defensa($c);
    $idx = ciudad_economia($c)['indice'] / 100;
    $pos = array();
    foreach (ciudad_defensa_opciones() as $k => $x) $pos[] = array('nivel' => $k, 'nombre' => $x[0], 'desc' => $x[7], 'coste' => (int)round($pob['total'] * $x[1] * $idx),
        'defensa' => $x[2], 'felicidad' => $x[3], 'trabajo' => $x[4], 'crimen' => $x[5], 'rebelion' => $x[6]);
    $med = array();
    foreach (ciudad_defensa_medidas() as $k => $x) $med[$k] = array('nombre' => $x[0], 'desc' => $x[1], 'coste' => (int)round($pob['total'] * $x[2] * $idx), 'defensa' => $x[3],
        'felicidad' => $x[4], 'trabajo' => $x[5], 'crimen' => $x[6], 'corrupcion' => $x[7], 'activa' => $d['medidas'][$k]);
    return array('nivel' => $d['nivel'], 'posturas' => $pos, 'medidas' => $med, 'valor' => ciudad_defensa_valor($isla_id, $c, $pob));
}

// ─── Sanidad ─────────────────────────────────────────────────────────────────

define('CIUDAD_CUARENTENA_CONTAGIO', 0.75);   // contagio de las enfermedades con cuarentena
define('CIUDAD_CUARENTENA_TRABAJO', 0.95);    // mano de obra mientras dura la cuarentena

/**
 * Sistemas sanitarios: nivel => [nombre, coste por habitante y semana, mortalidad por clase [alta, media, baja],
 * contención de epidemias, natalidad ×, felicidad [alta, media, baja], descripción].
 */
function ciudad_sanidad_opciones()
{
    return ciudad_coste_pol(1, array(
        0 => array('Solo medicina privada', 0, array('alta' => 0.9, 'media' => 1.15, 'baja' => 1.5), 0, 1, array(0.8, -0.5, -1.8), 'Los ricos se curan y los pobres no.'),
        1 => array('Beneficencia', 1, array('alta' => 1, 'media' => 1, 'baja' => 1), 0, 1, array(0, 0, 0), 'Caridad y algún médico para los pobres.'),
        2 => array('Sanidad pública básica', 6, array('alta' => 0.85, 'media' => 0.85, 'baja' => 0.85), 0.1, 1, array(0, 0.3, 0.3), 'Médicos y dispensarios públicos.'),
        3 => array('Sanidad universal', 12, array('alta' => 0.6, 'media' => 0.6, 'baja' => 0.6), 0.3, 1.05, array(-0.2, 1, 1.6), 'Atención para todos, también a las madres y los recién nacidos.'),
    ));
}

/** Medidas: clave => [nombre, descripción, coste por habitante y semana, felicidad [alta, media, baja]]. */
function ciudad_sanidad_medidas()
{
    return ciudad_coste_pol(2, array(
        'cuarentena'  => array('Cuarentenas obligatorias', 'Con una enfermedad activa: contagio ×0,75 y mano de obra −5%.', 0, array(-0.5, -0.5, -0.5)),
        'vacunacion'  => array('Campañas de vacunación', 'Riesgo de epidemia nueva −50%.', 2, array(0, 0, 0)),
        'higiene'     => array('Higiene pública', 'Alcantarillado y limpieza: riesgo de plaga −30% y de epidemia −20%.', 1.5, array(0.1, 0.1, 0.1)),
    ));
}

function ciudad_sanidad($c)
{
    $nivel = isset($c['sanidad_nivel']) ? max(0, min(3, (int)$c['sanidad_nivel'])) : 1;
    $cfg = ciudad_sanidad_opciones()[$nivel];
    $j = isset($c['sanidad_pol']) && $c['sanidad_pol'] !== '' ? json_decode($c['sanidad_pol'], true) : array();
    $m = array();
    foreach (ciudad_sanidad_medidas() as $k => $x) $m[$k] = !empty($j[$k]) ? 1 : 0;
    $enf_activa = false;
    if ($m['cuarentena'] && !empty($c['isla_id'])) {
        $cat = ciudad_brotes_catalogo();
        foreach (ciudad_brotes((int)$c['isla_id']) as $b) if (isset($cat[$b['clave']]) && $cat[$b['clave']][1] === 'enfermedad') $enf_activa = true;
    }
    return array(
        'nivel' => $nivel, 'cfg' => $cfg, 'medidas' => $m,
        'mortalidad' => $cfg[2], 'contencion' => $cfg[3], 'natalidad' => $cfg[4],
        'contagio' => $m['cuarentena'] ? CIUDAD_CUARENTENA_CONTAGIO : 1,
        'cuarentena_activa' => $enf_activa,
        'riesgo_enf' => ($m['vacunacion'] ? 0.5 : 1) * ($m['higiene'] ? 0.8 : 1),
        'riesgo_pla' => $m['higiene'] ? 0.7 : 1,
    );
}

function ciudad_sanidad_estado($isla_id, $c, $pob)
{
    $s = ciudad_sanidad($c);
    $idx = ciudad_economia($c)['indice'] / 100;
    $sis = array();
    foreach (ciudad_sanidad_opciones() as $k => $x) $sis[] = array('nivel' => $k, 'nombre' => $x[0], 'desc' => $x[6], 'coste' => (int)round($pob['total'] * $x[1] * $idx),
        'mortalidad' => $x[2], 'contencion' => $x[3], 'natalidad' => $x[4], 'felicidad' => $x[5]);
    $med = array();
    foreach (ciudad_sanidad_medidas() as $k => $x) $med[$k] = array('nombre' => $x[0], 'desc' => $x[1], 'coste' => (int)round($pob['total'] * $x[2] * $idx), 'felicidad' => $x[3], 'activa' => $s['medidas'][$k]);
    return array('nivel' => $s['nivel'], 'sistemas' => $sis, 'medidas' => $med, 'cuarentena_activa' => $s['cuarentena_activa'],
        'riesgo_enf' => ciudad_brotes_riesgo($isla_id, $c, $pob, 'enfermedad')['total'], 'riesgo_pla' => ciudad_brotes_riesgo($isla_id, $c, $pob, 'plaga')['total']);
}

// ─── Educación y cultura ─────────────────────────────────────────────────────
//
// Formación (0-100): cada semana se acerca un 5% al objetivo del sistema educativo (más rápido
// con el presupuesto de educación). Respecto a 35 (escuelas básicas), cada punto de formación:
//   productividad +0,3% · accidentes laborales −0,3% · crimen −0,02/sem. · corrupción −0,01/sem.
//   · natalidad −0,2%.
// Cultura: mecenazgo, festivales y propaganda, cada una con un coste por habitante y semana.

define('CIUDAD_FORMACION_REF', 35);
define('CIUDAD_FORMACION_RITMO', 0.05);
define('CIUDAD_PROPAGANDA', 1);    // puntos/semana hacia la ideología del gobernador (× tolerancia)

/** Sistemas educativos: nivel => [nombre, descripción, formación objetivo, coste por niño y semana, felicidad [alta, media, baja], impide el trabajo infantil]. */
function ciudad_educacion_opciones()
{
    return ciudad_coste_pol(3, array(
        0 => array('Sin escuelas', 'Los niños no estudian: la formación cae hasta 10, se trabaja peor (−5%) y hay más crimen (+1/sem.), pero un pueblo sin instrucción apenas se organiza (la rebelión por formación baja hasta +0,4/sem.).', 10, 0, array(0.2, -1, -1.2), false),
        1 => array('Escuelas básicas', 'Leer, escribir y contar: formación hacia 35.', 35, 20, array(0, 0, 0), false),
        2 => array('Educación obligatoria hasta los 14', 'Formación hacia 60. Impide el trabajo infantil.', 60, 50, array(0, 0.3, 0.3), true),
        3 => array('Academias y universidad', 'Formación hacia 85. Impide el trabajo infantil. Técnicos y maestros de oficio (+8% de rendimiento) y ciudadanos que vigilan al poder (corrupción −0,5/sem.), pero un pueblo instruido cuestiona al gobernador (la rebelión por formación sube hasta +3,4/sem.).', 85, 100, array(1.4, 0.9, 0.2), true),
    ));
}

/** Cultura: clave => [nombre, descripción, coste por habitante y semana, felicidad [alta, media, baja]]. */
function ciudad_cultura_opciones()
{
    return ciudad_coste_pol(2, array(
        'mecenazgo'  => array('Mecenazgo de las artes', 'Teatros, pintores y músicos. Atrae inmigración (felicidad exigida −3).', 3, array(0.6, 0.3, 0)),
        'festivales' => array('Festivales y tradiciones', 'Fiestas populares: más arraigo de la afiliación (×1,5).', 1.5, array(0, 0.3, 0.5)),
        'propaganda' => array('Propaganda cultural', 'Arte y prensa al servicio del gobernador: acerca a la población a su ideología.', 1, array(-0.2, -0.1, 0)),
    ));
}

function ciudad_cultura($c)
{
    $j = isset($c['cultura']) && $c['cultura'] !== '' ? json_decode($c['cultura'], true) : array();
    $out = array();
    foreach (ciudad_cultura_opciones() as $k => $x) $out[$k] = !empty($j[$k]) ? 1 : 0;
    return $out;
}

/** Efectos de la formación actual y el sistema educativo. */
function ciudad_educacion($c)
{
    $nivel = isset($c['educacion_nivel']) ? max(0, min(3, (int)$c['educacion_nivel'])) : 1;
    $cfg = ciudad_educacion_opciones()[$nivel];
    $f = isset($c['formacion']) ? max(0, min(100, (float)$c['formacion'])) : CIUDAD_FORMACION_REF;
    $d = $f - CIUDAD_FORMACION_REF;
    return array(
        'nivel' => $nivel, 'cfg' => $cfg, 'formacion' => round($f, 1), 'objetivo' => $cfg[2], 'coste_nino' => $cfg[3], 'prohibe_infantil' => $cfg[5],
        'productividad' => 1 + 0.003 * $d, 'seguridad' => max(0.5, 1 - 0.003 * $d), 'natalidad' => max(0.5, 1 - 0.002 * $d),
        'crimen' => round(-0.02 * $d, 2), 'corrupcion' => round(-0.01 * $d, 2),
        // Efectos inmediatos del sistema (la formación tarda semanas en moverse; esto se nota desde el primer lunes)
        'prod_sistema' => $nivel === 0 ? 0.95 : ($nivel === 3 ? 1.08 : 1),
        'crimen_sistema' => $nivel === 0 ? array('Niños en la calle (sin escuelas)' => 1) : array(),
        'corr_sistema' => $nivel === 3 ? array('Ciudadanos instruidos que vigilan al poder' => -0.5) : array(),
    );
}

function ciudad_educacion_prevision($isla_id, $c, $pob)
{
    $e = ciudad_educacion($c);
    $fin = ciudad_fin_estado($isla_id, $c, $pob);
    $pres = ciudad_pres_curva($fin['gasto_presupuesto']['educacion'], $pob['total']);
    $ritmo = CIUDAD_FORMACION_RITMO * (1 + $pres);
    return array('actual' => $e['formacion'], 'objetivo' => $e['objetivo'], 'ritmo' => round($ritmo, 3),
        'nueva' => round($e['formacion'] + ($e['objetivo'] - $e['formacion']) * $ritmo, 2));
}

function ciudad_cultura_estado($isla_id, $c, $pob)
{
    $e = ciudad_educacion($c);
    $edu = array();
    foreach (ciudad_educacion_opciones() as $k => $x) $edu[] = array('nivel' => $k, 'nombre' => $x[0], 'desc' => $x[1], 'objetivo' => $x[2], 'coste' => ciudad_precio($c, $x[3]), 'felicidad' => $x[4]);
    $cul = array();
    $act = ciudad_cultura($c);
    foreach (ciudad_cultura_opciones() as $k => $x) $cul[$k] = array('nombre' => $x[0], 'desc' => $x[1], 'coste' => (int)round($pob['total'] * $x[2] * ciudad_economia($c)['indice'] / 100), 'felicidad' => $x[3], 'activa' => $act[$k]);
    return array(
        'nivel' => $e['nivel'], 'educacion' => $edu, 'cultura' => $cul, 'prevision' => ciudad_educacion_prevision($isla_id, $c, $pob),
        'efectos' => array('productividad' => round(($e['productividad'] - 1) * 100, 1), 'accidentes' => round(($e['seguridad'] - 1) * 100, 1),
            'natalidad' => round(($e['natalidad'] - 1) * 100, 1), 'crimen' => $e['crimen'], 'corrupcion' => $e['corrupcion']),
        'ninos' => ciudad_trabajo_oferta($c, $pob)['ninos'],
    );
}

function ciudad_educacion_cerrar_semana($isla_id)
{
    global $db;
    ciudad_cache_limpiar();
    $c = ciudad_get($isla_id);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    if (!$pob['total']) return;
    $db->update_query('op_ciudades', array('formacion' => ciudad_educacion_prevision($isla_id, $c, $pob)['nueva']), "isla_id='" . (int)$isla_id . "'");
}

// ─── Comercio exterior ───────────────────────────────────────────────────────
//
// Importaciones privadas: los mercaderes extranjeros cubren cada semana parte del déficit de
// básicos y lujo (apertura: libre comercio 80%, neutral 50%, proteccionismo 20%, +5% por grado del
// Gremio de Mercaderes, +10% con el Gobierno Mundial de socio), frenado por el arancel. El arancel
// (0-50%) da ingresos (valor importado × arancel), sube la inflación y resta felicidad.
// Socio preferente: precios, inflación, crimen, corrupción y presión sobre la afiliación.
// Contratos de exportación: de los recursos marcados se vende lo que pase de medio almacén al 70%
// del precio de mercado (en vez del 50% del saldo de excedentes).

define('CIUDAD_EXPORTA_UMBRAL', 0.5);
define('CIUDAD_EXPORTA_PRECIO', 0.7);
define('CIUDAD_ARANCEL_MAX', 50);
define('CIUDAD_ARANCEL_INFLACION', 1);    // % de inflación semanal con un arancel del 100% (0,5 con el 50%)
define('CIUDAD_SOCIO_AFILIACION', 0.5);   // puntos/semana hacia la ideología del socio (× tolerancia)

/** Socios: nivel => [nombre, precios por tipo, ideología, inflación, crimen/sem., corrupción/sem., felicidad clase baja, apertura extra]. */
function ciudad_socios_comerciales()
{
    return array(
        0 => array('Sin socio preferente', array(), '', 0, 0, 0, 0, 0),
        1 => array('Gobierno Mundial', array('basico' => 0.95, 'lujo' => 0.95, 'materia' => 0.95), 'gm', -0.1, 0, 0, 0, 0.1),
        2 => array('Ejército Revolucionario', array(), 'rev', 0, 0, 0, 0.2, 0),
        3 => array('Mercado negro pirata', array('lujo' => 0.75, 'materia' => 0.9), 'ana', 0.1, 1, 0.5, 0, 0),
    );
}

function ciudad_comercio_exterior($isla_id, $c)
{
    $pol = ciudad_politica($c);
    $socio = isset($c['socio']) ? max(0, min(3, (int)$c['socio'])) : 0;
    $scfg = ciudad_socios_comerciales()[$socio];
    $ap = array(0 => 0.8, 1 => 0.5, 2 => 0.2);
    $apertura = $ap[$pol['comercio']] + $scfg[7];
    foreach (ciudad_edificios($isla_id) as $e) if ($e['tipo'] === 'mercaderes' && ciudad_edificio_activo($e)) $apertura += 0.05 * (int)$e['grado'];
    if ($pol['inmigracion'] === 3) $apertura *= 0.8;   // frontera cerrada: también entra menos mercancía
    if (ciudad_defensa($c)['medidas']['patrullas']) $apertura += 0.05;   // rutas más seguras
    $apertura += ciudad_terreno($c)['apertura'];                           // puerto natural, isla remota, arrecifes
    $apertura = max(0, $apertura);
    $exp = isset($c['exporta']) && $c['exporta'] !== '' ? json_decode($c['exporta'], true) : array();
    $exp = is_array($exp) ? array_values(array_intersect($exp, array_keys(ciudad_recursos()))) : array();
    return array(
        'apertura' => round(min(1, $apertura), 3),
        'arancel' => (isset($c['arancel']) ? max(0, min(CIUDAD_ARANCEL_MAX, (int)$c['arancel'])) : 0) / 100,
        'socio' => $socio, 'socio_cfg' => $scfg, 'socio_precio' => $scfg[1], 'exporta' => $exp,
    );
}

// ─── Política migratoria ─────────────────────────────────────────────────────

define('CIUDAD_REPATRIACION', 0.2);           // no censados expulsados de más por semana con el programa de repatriación
define('CIUDAD_REPATRIACION_COSTE', 300);     // berries por expulsado
define('CIUDAD_INCENTIVO_COSTE', 2000);       // berries por colono con incentivos de asentamiento

/** Inmigración: nivel => [nombre, descripción, volumen ×, umbral de felicidad, no censados ×, selectiva]. */
function ciudad_inmigracion_opciones()
{
    return array(
        0 => array('Puertas abiertas', 'Llega más gente y antes (felicidad > 55); los no censados se reducen a la mitad porque pueden entrar legalmente. Crimen +0,3/sem. y la clase baja nota la competencia (−0,2).', 1.5, 55, 0.5, false),
        1 => array('Regulada', 'Llega gente cuando la isla prospera (felicidad > 65).', 1, 65, 1, false),
        2 => array('Selectiva', 'Solo entran personas de clase media y alta, pero la mitad.', 0.5, 65, 1, true),
        3 => array('Cerrada', 'No entra nadie legalmente y los no censados se reducen al 20%. Importar ×1,1; felicidad −0,3.', 0, 999, CIUDAD_FRONTERAS_ILEGALES, false),
    );
}

/** Emigración: nivel => [nombre, descripción, salidas ×, felicidad (todas), rebelión/sem., crimen/sem.]. */
function ciudad_emigracion_opciones()
{
    return array(
        0 => array('Libre', 'Quien quiera irse, se va.', 1, 0, 0, 0),
        1 => array('Visados de salida', 'Solo se marcha un 30% de quienes querrían.', 0.3, -0.8, 1, 0),
        2 => array('Prohibida', 'No sale nadie legalmente: más rabia y tráfico de personas.', 0, -2, 2.5, 0.5),
    );
}

function ciudad_migracion_mods($c)
{
    $pol = ciudad_politica($c);
    $in = ciudad_inmigracion_opciones()[$pol['inmigracion']];
    $em = ciudad_emigracion_opciones()[$pol['emigracion']];
    $volumen = $in[2]; $umbral = $in[3];
    if ($pol['migracion']['incentivos'] && $pol['inmigracion'] !== 3) { $volumen *= 2; $umbral -= 10; }
    if (ciudad_cultura($c)['mecenazgo']) $umbral -= 3;   // una isla con vida cultural atrae gente
    $fel = array();
    if ($pol['inmigracion'] === 0) $fel[] = array('baja', -0.2, 'Inmigración de puertas abiertas (competencia)');
    if ($pol['inmigracion'] === 3) $fel[] = array('todas', -0.3, 'Inmigración cerrada');
    if ($em[3] != 0) $fel[] = array('todas', $em[3], 'Emigración: ' . mb_strtolower($em[0]));
    if ($pol['migracion']['repatriacion']) $fel[] = array('todas', -0.3, 'Programa de repatriación (abusos)');
    return array(
        'inmigracion' => $volumen, 'umbral' => $umbral, 'ilegales' => $in[4], 'selectiva' => $in[5],
        'emigracion' => $em[2], 'rebelion' => $em[4], 'crimen' => $em[5] + ($pol['inmigracion'] === 0 ? 0.3 : 0),
        'felicidad' => $fel, 'nombre_in' => $in[0], 'nombre_em' => $em[0],
    );
}

function ciudad_penal_presos($c) { return isset($c['presos']) ? max(0, (float)$c['presos']) : 0; }

function ciudad_penal_capacidad($isla_id, $c, $pob_total)
{
    $cap = $pob_total * CIUDAD_CALABOZOS;
    $pl = ciudad_penitenciaria_plazas();
    foreach (ciudad_edificios($isla_id) as $e) if ($e['tipo'] === 'penitenciaria' && ciudad_edificio_activo($e)) $cap += $pl[(int)$e['grado']];
    return (int)round($cap);
}

/** Semana penal prevista (pura). */
function ciudad_penal_prevision($isla_id, $c, $pob)
{
    $__mk = ciudad_memo_clave(array('pen', $isla_id, $c, $pob));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    $pol = ciudad_politica($c);
    $cod = ciudad_codigos_penales()[$pol['codigo']];
    $cnd = ciudad_condiciones()[$pol['condiciones']];
    $eco = ciudad_economia($c);
    $fin = ciudad_fin_estado($isla_id, $c, $pob);
    $policia = 0.3 + 0.35 * ciudad_pres_curva($fin['gasto_presupuesto']['justicia'] ?? 0, $pob['total']) + 0.35 * ciudad_pres_curva($fin['gasto_presupuesto']['seguridad'], $pob['total']);
    $presos = ciudad_penal_presos($c);
    $cap = ciudad_penal_capacidad($isla_id, $c, $pob['total']);
    $det = $eco['crimen'] / 100 * $pob['total'] * 0.004 * $policia * $cod[1];
    $ejec = $det * $cod[5];
    $lib = $presos / $cod[2];
    $satur = $cap > 0 ? max(0, $presos / $cap - 1) : ($presos > 0 ? 1 : 0);
    $muer = $presos * $cnd[4] * ($pol['interior']['forzados'] ? 2 : 1) * (1 + $satur);
    $fugas = $cap > 0 ? max(0, $presos - $cap) * 0.3 : $presos * 0.3;
    $nuevo = max(0, $presos + $det - $ejec - $lib - $muer - $fugas);
    $pm = $pob['total'] > 0 ? 1000 / $pob['total'] : 0;   // por cada mil habitantes
    $crimen = array();
    if ($cod[3] != 0) $crimen['Código penal ' . mb_strtolower($cod[0]) . ' (disuasión)'] = $cod[3];
    if ($presos > 0) $crimen['Delincuentes entre rejas'] = round(-0.3 * $presos * $pm, 2);
    if ($lib > 0 && $cnd[5] != 0) $crimen['Reincidencia (condiciones ' . mb_strtolower($cnd[0]) . ')'] = round($cnd[5] * $lib * $pm, 2);
    if ($fugas > 0) $crimen['Fugas'] = round($fugas * $pm, 2);
    return ciudad_memo_set($__mk, array(
        'presos' => round($presos, 1), 'capacidad' => $cap, 'saturacion' => round($satur, 3),
        'detenciones' => round($det, 1), 'ejecuciones' => round($ejec, 1), 'liberados' => round($lib, 1),
        'muertes' => round($muer, 1), 'fugas' => round($fugas, 1), 'nuevo' => round($nuevo, 2),
        'policia' => round($policia, 3), 'coste' => (int)round($presos * $cnd[1] * $eco['indice'] / 100),
        'crimen' => $crimen,
    ));
}

/** Estado para la página (políticas + prisiones). */
function ciudad_gobierno_estado($isla_id, $c, $pob)
{
    $pol = ciudad_politica($c);
    $int = array();
    foreach (ciudad_politicas_interior() as $k => $x) $int[$k] = array('nombre' => $x[0], 'desc' => $x[1], 'felicidad' => $x[2], 'activa' => $pol['interior'][$k]);
    $com = array();
    foreach (ciudad_comercio_opciones() as $k => $x) $com[] = array('nivel' => $k, 'nombre' => $x[0], 'importacion' => $x[1], 'venta' => $x[2], 'produccion' => $x[3], 'inflacion' => $x[4], 'felicidad_alta' => $x[5]);
    $cod = array();
    foreach (ciudad_codigos_penales() as $k => $x) $cod[] = array('nivel' => $k, 'nombre' => $x[0], 'detenciones' => $x[1], 'condena' => $x[2], 'disuasion' => $x[3], 'felicidad' => $x[4], 'ejecuciones' => $x[5]);
    $cnd = array();
    foreach (ciudad_condiciones() as $k => $x) $cnd[] = array('nivel' => $k, 'nombre' => $x[0], 'coste' => $x[1], 'comida' => $x[2], 'felicidad' => $x[3], 'mortalidad' => $x[4], 'reincidencia' => $x[5]);
    $ult = isset($c['penal_ultima']) && $c['penal_ultima'] ? json_decode($c['penal_ultima'], true) : null;
    $inm = array();
    foreach (ciudad_inmigracion_opciones() as $k => $x) $inm[] = array('nivel' => $k, 'nombre' => $x[0], 'desc' => $x[1]);
    $emi = array();
    foreach (ciudad_emigracion_opciones() as $k => $x) $emi[] = array('nivel' => $k, 'nombre' => $x[0], 'desc' => $x[1], 'felicidad' => $x[3], 'rebelion' => $x[4], 'crimen' => $x[5]);
    $dem = ciudad_demografia_prevision($isla_id, $c, $pob)['resumen'];
    return array('politica' => $pol, 'interior' => $int, 'comercio' => $com, 'codigos' => $cod, 'condiciones' => $cnd,
        'socios' => array_map(function ($s) { return array('nombre' => $s[0], 'precios' => $s[1], 'ideologia' => $s[2], 'inflacion' => $s[3], 'crimen' => $s[4], 'corrupcion' => $s[5], 'felicidad_baja' => $s[6], 'apertura' => $s[7]); }, ciudad_socios_comerciales()),
        'comercio_ext' => ciudad_comercio_exterior($isla_id, $c), 'arancel_max' => CIUDAD_ARANCEL_MAX,
        'inmigracion' => $inm, 'emigracion' => $emi, 'migracion_prevista' => array('inmigrantes' => $dem['inmigrantes'], 'emigrantes' => $dem['emigrantes']),
        'costes_migracion' => array('repatriacion' => ciudad_precio($c, CIUDAD_REPATRIACION_COSTE), 'incentivo' => ciudad_precio($c, CIUDAD_INCENTIVO_COSTE)),
        'penal' => ciudad_penal_prevision($isla_id, $c, $pob), 'ultima' => $ult, 'calabozos' => CIUDAD_CALABOZOS);
}

/** Worldtick: detenciones (salen de la pirámide), liberaciones (vuelven), muertes, ejecuciones y fugas. */
function ciudad_penal_cerrar_semana($isla_id)
{
    global $db;
    ciudad_cache_limpiar();
    $c = ciudad_get($isla_id);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    if (!$pob['total']) return;
    $pr = ciudad_penal_prevision($isla_id, $c, $pob);
    $pir = $pob['piramide'];
    // Detenidos: adultos de 15-44 (70% clase baja, 30% media); vuelven a la misma franja al salir o fugarse
    $mover = function ($pir, $n) {
        foreach (array('baja' => 0.7, 'media' => 0.3) as $k => $f) {
            $tot = 0;
            for ($i = 3; $i <= 8; $i++) $tot += $pir[$k][$i];
            for ($i = 3; $i <= 8; $i++) $pir[$k][$i] = max(0, $pir[$k][$i] + ($tot > 0 ? $n * $f * $pir[$k][$i] / $tot : $n * $f / 6));
        }
        return $pir;
    };
    $pir = $mover($pir, -$pr['detenciones']);
    $pir = $mover($pir, $pr['liberados'] + $pr['fugas']);
    ciudad_pir_guardar($isla_id, $pir);
    $db->update_query('op_ciudades', array('presos' => $pr['nuevo'], 'penal_ultima' => $db->escape_string(json_encode($pr))), "isla_id='" . (int)$isla_id . "'");
    ciudad_cache_limpiar();
    $txt = array();
    if ($pr['detenciones'] >= 1) $txt[] = round($pr['detenciones']) . ' detenidos';
    if ($pr['ejecuciones'] >= 1) $txt[] = round($pr['ejecuciones']) . ' ejecutados';
    if ($pr['muertes'] >= 1) $txt[] = round($pr['muertes']) . ' muertos en prisión';
    if ($pr['fugas'] >= 1) $txt[] = round($pr['fugas']) . ' fugados';
    if ($txt) ciudad_log($isla_id, 0, '⛓️ Justicia: ' . implode(', ', $txt) . '.');
}

// ─── Tributo a la facción ────────────────────────────────────────────────────
//
// Según el bando del gobernador: Marina y Cipher Pol (Gobierno Mundial) pagan un 15% de los
// ingresos brutos cada semana; un gobernador revolucionario paga un 7% al Ejército
// Revolucionario. Con gobierno revolucionario y felicidad media por debajo del 25%, el tributo
// se puede suspender (política especial); se levanta sola al volver la felicidad al 25%.

function ciudad_tributo_faccion_cfg()
{
    return array(
        'gm'  => array('el Gobierno Mundial', 0.15, false),
        'rev' => array('el Ejército Revolucionario', 0.07, true),   // [nombre, % de ingresos, se puede suspender]
    );
}
define('CIUDAD_TRIB_SUSPENSION', 25);   // felicidad media por debajo de la cual se puede suspender

function ciudad_tributo_faccion($c, $pob)
{
    $cfg = ciudad_tributo_faccion_cfg();
    $owner = (int)$c['owner_uid'];
    $af = '';
    if ($owner) {
        $f = banda_ficha_principal($owner);
        $af = ciudad_faccion_afiliacion($f ? $f['faccion'] : '');
    }
    if (!isset($cfg[$af])) return array('afiliacion' => $af, 'nombre' => '', 'pct' => 0, 'suspendible' => false, 'puede_suspender' => false, 'suspendido' => false, 'umbral' => CIUDAD_TRIB_SUSPENSION);
    $fel = (float)ciudad_felicidad_valores($c, $pob)['total'];
    $puede = $cfg[$af][2] && $fel < CIUDAD_TRIB_SUSPENSION;
    return array(
        'afiliacion' => $af, 'nombre' => $cfg[$af][0], 'pct' => $cfg[$af][1], 'suspendible' => $cfg[$af][2],
        'puede_suspender' => $puede, 'suspendido' => $puede && !empty($c['tributo_suspendido']),
        'pedido' => !empty($c['tributo_suspendido']), 'felicidad' => $fel, 'umbral' => CIUDAD_TRIB_SUSPENSION,
    );
}

/** Worldtick: si la suspensión ya no procede (felicidad recuperada o cambio de bando), se levanta. */
function ciudad_tributo_faccion_cerrar_semana($isla_id)
{
    global $db;
    ciudad_cache_limpiar();
    $c = ciudad_get($isla_id);
    if (empty($c['tributo_suspendido'])) return;
    $tf = ciudad_tributo_faccion($c, ciudad_poblacion($c, ciudad_tamano($c)));
    if (!$tf['puede_suspender']) {
        $db->update_query('op_ciudades', array('tributo_suspendido' => 0), "isla_id='" . (int)$isla_id . "'");
        ciudad_log($isla_id, 0, 'Se levanta la suspensión del tributo a la facción: la isla vuelve a pagar.');
    }
}

/** Balance previsto de la semana (puro). */
function ciudad_fin_estado($isla_id, $c, $pob)
{
    $__mk = ciudad_memo_clave(array('fin', $isla_id, $c, $pob));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    $cat = ciudad_catalogo();
    $ing = array(); $gas = array();
    $edif = ciudad_edificios($isla_id);

    // Impuestos
    $niv = isset($c['tributo']) ? (int)$c['tributo'] : 0;
    $mt = ciudad_fin_mult_tributo();
    $bono = 0;
    foreach ($edif as $e) if ($e['tipo'] === 'mercaderes' && ciudad_edificio_activo($e)) $bono = ciudad_fin_bono_gremio()[(int)$e['grado']];
    $imp = ciudad_fin_impuestos();
    // Crimen (extorsión), corrupción (desvío) e inflación (los impuestos solo se ajustan a medias)
    $eco = ciudad_economia($c);
    $eco_imp = (1 - CIUDAD_CRIMEN_IMPUESTOS * $eco['crimen'] / 100) * (1 - CIUDAD_CORR_IMPUESTOS * $eco['corrupcion'] / 100) * (1 + 0.5 * ($eco['indice'] / 100 - 1));
    // Economía sumergida: los puestos en negro no tributan y arrastran la recaudación
    $sumergida = 1;
    if (!empty($pob['ilegales'])) {
        $tr0 = ciudad_rec_estado($isla_id, $c, $pob)['trabajo'];
        $sumergida = 1 - CIUDAD_ILEG_IMPUESTOS * $tr0['cuota_negra'];
    }
    // Rendimiento decreciente: por encima de la población inicial, cada habitante nuevo tributa menos
    // (más funcionarios, más escondrijos, más intermediarios): recaudación ∝ población^(1 − CIUDAD_IMP_DECRECE)
    $rend = $pob['total'] > $pob['base'] && $pob['base'] > 0 ? pow($pob['base'] / $pob['total'], CIUDAD_IMP_DECRECE) : 1;
    foreach ($pob['clases'] as $cl) {
        $v = (int)round($cl['n'] * $imp[$cl['clave']] * (isset($mt[$niv]) ? $mt[$niv] : 0) * (1 + $bono / 100) * ciudad_brotes_modificadores($isla_id)['impuestos'] * $sumergida * $eco_imp * $rend);
        if ($v > 0) $ing[] = array('concepto' => 'Impuestos: ' . mb_strtolower($cl['nombre']) . ($rend < 0.995 ? ' (rinden un ' . round($rend * 100) . '%: la isla ha crecido)' : ''), 'berries' => $v);
    }

    // Venta de excedentes
    $rec = ciudad_rec_estado($isla_id, $c, $pob);
    $exp_v = 0; $exp_u = 0; $ara_v = 0;
    foreach ($rec['recursos'] as $k => $r) {
        $base = ciudad_precio($c, ciudad_recursos()[$k][5]);
        if ($r['exportado'] > 0) { $exp_v += $r['exportado'] * $base * CIUDAD_EXPORTA_PRECIO * ciudad_comercio_mods($c)['venta']; $exp_u += $r['exportado']; }
        if ($r['importado_privado'] > 0) $ara_v += $r['importado_privado'] * $base * $rec['comercio']['arancel'];
    }
    if ($exp_v >= 1) $ing[] = array('concepto' => 'Contratos de exportación: ' . ciudad_berries($exp_u) . ' unidades', 'berries' => (int)round($exp_v));
    if ($ara_v >= 1) $ing[] = array('concepto' => 'Aranceles (' . round($rec['comercio']['arancel'] * 100) . '% de las importaciones privadas)', 'berries' => (int)round($ara_v));
    foreach ($rec['recursos'] as $k => $r) {
        if ($r['perdido'] > 0) {
            $ing[] = array('concepto' => 'Venta de excedentes: ' . $r['perdido'] . ' de ' . $r['nombre'], 'berries' => (int)round($r['perdido'] * ciudad_precio($c, ciudad_recursos()[$k][5]) * CIUDAD_FIN_VENTA_EXCEDENTE * ciudad_comercio_mods($c)['venta']));
        }
    }

    // Mundo: turismo y mordidas (ingresos); protección pirata, almacenes, contrabando, turismo y consejeros (gastos)
    $mfin = ciudad_mundo_finanzas($isla_id, $c, $pob, array_sum(array_column($ing, 'berries')));
    foreach ($mfin['ingresos'] as $x) if ($x['berries'] > 0) $ing[] = $x;

    // Tributo a la facción (según el bando del gobernador): % de los ingresos brutos
    $tf = ciudad_tributo_faccion($c, $pob);
    if ($tf['pct'] > 0 && !$tf['suspendido']) {
        $w_riq = ciudad_riqueza($c)['w'];   // a una isla rica, su facción le pide más
        $v = (int)floor(array_sum(array_column($ing, 'berries')) * $tf['pct'] * (1 + $w_riq));
        if ($v > 0) $gas[] = array('concepto' => 'Tributo a ' . $tf['nombre'] . ' (' . round($tf['pct'] * 100) . '% de los ingresos' . ($w_riq > 0.005 ? ' +' . round($tf['pct'] * $w_riq * 100) . '% por la riqueza de la isla' : '') . ')', 'berries' => $v);
    }

    foreach ($mfin['gastos'] as $x) if ($x['berries'] > 0) $gas[] = $x;

    // Prisiones: mantenimiento de los presos según sus condiciones
    $presos_f = ciudad_penal_presos($c);
    if ($presos_f >= 1) {
        $cnd_f = ciudad_condiciones()[ciudad_politica($c)['condiciones']];
        $v = (int)round($presos_f * $cnd_f[1] * $eco['indice'] / 100);
        if ($v > 0) $gas[] = array('concepto' => 'Prisiones: ' . round($presos_f) . ' presos (condiciones ' . mb_strtolower($cnd_f[0]) . ')', 'berries' => $v);
    }

    // Vivienda y urbanismo
    $vvf = ciudad_vivienda($c);
    if ($vvf['coste'] > 0) $gas[] = array('concepto' => 'Vivienda y urbanismo', 'berries' => (int)round($pob['total'] * $vvf['coste'] * $eco['indice'] / 100));

    // Medioambiente
    $amf = ciudad_ambiente($c);
    if ($amf['coste'] > 0) $gas[] = array('concepto' => 'Medioambiente: ' . mb_strtolower($amf['cfg'][0]), 'berries' => (int)round($pob['total'] * $amf['coste'] * $eco['indice'] / 100));
    foreach (ciudad_ambiente_medidas() as $ak => $ax) {
        if (!$amf['medidas'][$ak] || $ax[2] <= 0) continue;
        $gas[] = array('concepto' => 'Medioambiente: ' . mb_strtolower($ax[0]), 'berries' => (int)round($pob['total'] * $ax[2] * $eco['indice'] / 100));
    }

    // Economía y trabajo: subvenciones, subsidio de desempleo y estanco
    $epf = ciudad_eco_pol($c);
    if ($epf['medidas']['subvenciones']) $gas[] = array('concepto' => 'Subvenciones agrícolas', 'berries' => (int)round($pob['total'] * CIUDAD_SUBVENCION_COSTE * $eco['indice'] / 100));
    if ($epf['medidas']['subsidio']) {
        $tr_f = ciudad_rec_estado($isla_id, $c, $pob)['trabajo'];
        $parados = (int)round($tr_f['oferta'] * $tr_f['paro']);
        if ($parados > 0) $gas[] = array('concepto' => 'Subsidio de desempleo: ' . ciudad_berries($parados) . ' parados', 'berries' => (int)round($parados * CIUDAD_SUBSIDIO_PARO * $eco['indice'] / 100));
    }
    if ($epf['medidas']['estanco']) {
        $rec_f = ciudad_rec_estado($isla_id, $c, $pob);
        $est = 0;
        foreach (array('licores', 'especias') as $rk) if (isset($rec_f['recursos'][$rk])) $est += $rec_f['recursos'][$rk]['servido'] * ciudad_precio($c, ciudad_recursos()[$rk][5]) * CIUDAD_ESTANCO;
        if ($est >= 1) $ing[] = array('concepto' => 'Estanco de licores y especias', 'berries' => (int)round($est));
    }

    // Defensa
    $dff = ciudad_defensa($c);
    if ($dff['cfg'][1] > 0) $gas[] = array('concepto' => 'Defensa: ' . mb_strtolower($dff['cfg'][0]), 'berries' => (int)round($pob['total'] * $dff['cfg'][1] * $eco['indice'] / 100));
    foreach (ciudad_defensa_medidas() as $dk => $dx) {
        if (!$dff['medidas'][$dk] || $dx[2] <= 0) continue;
        $gas[] = array('concepto' => 'Defensa: ' . mb_strtolower($dx[0]), 'berries' => (int)round($pob['total'] * $dx[2] * $eco['indice'] / 100));
    }

    // Sanidad
    $snf = ciudad_sanidad($c);
    if ($snf['cfg'][1] > 0) $gas[] = array('concepto' => 'Sanidad: ' . mb_strtolower($snf['cfg'][0]), 'berries' => (int)round($pob['total'] * $snf['cfg'][1] * $eco['indice'] / 100));
    foreach (ciudad_sanidad_medidas() as $sk => $sx) {
        if (!$snf['medidas'][$sk] || $sx[2] <= 0) continue;
        $gas[] = array('concepto' => 'Salud pública: ' . mb_strtolower($sx[0]), 'berries' => (int)round($pob['total'] * $sx[2] * $eco['indice'] / 100));
    }

    // Educación y cultura
    $edf = ciudad_educacion($c);
    $ninos_f = ciudad_trabajo_oferta($c, $pob)['ninos'];
    if ($edf['coste_nino'] > 0 && $ninos_f > 0) {
        $gas[] = array('concepto' => 'Educación: ' . ciudad_berries($ninos_f) . ' niños × ' . ciudad_berries(ciudad_precio($c, $edf['coste_nino'])), 'berries' => $ninos_f * ciudad_precio($c, $edf['coste_nino']));
    }
    foreach (ciudad_cultura_opciones() as $ck => $cx_) {
        if (!ciudad_cultura($c)[$ck]) continue;
        $v = (int)round($pob['total'] * $cx_[2] * $eco['indice'] / 100);
        if ($v > 0) $gas[] = array('concepto' => 'Cultura: ' . $cx_[0], 'berries' => $v);
    }

    // Pensiones
    $of = ciudad_trabajo_oferta($c, $pob);
    if ($of['pension'] > 0 && $of['pensionistas'] > 0) {
        $gas[] = array('concepto' => 'Pensiones: ' . ciudad_berries($of['pensionistas']) . ' jubilados × ' . ciudad_berries($of['pension']), 'berries' => $of['pensionistas'] * $of['pension']);
    }

    // Presupuesto: % de los ingresos brutos de la semana
    $ti_bruto = array_sum(array_column($ing, 'berries'));
    $reparto = ciudad_pres_reparto($c);
    $partidas = ciudad_pres_partidas();
    $gasto_pres = array();
    foreach ($reparto as $k => $pct) {
        $v = (int)floor($ti_bruto * $pct / 100);
        $gasto_pres[$k] = (int)floor($v * (1 - CIUDAD_CORR_PRESUPUESTO * $eco['corrupcion'] / 100) * ((int)$c['tesoro'] < 0 ? CIUDAD_FIN_DEUDA_SERVICIOS : 1));   // lo que llega de verdad (la corrupción se queda una parte; con deuda, los proveedores trabajan a medias)
        if ($v > 0) $gas[] = array('concepto' => 'Presupuesto: ' . $partidas[$k][0] . " ($pct%)", 'berries' => $v);
    }
    // Coste administrativo: funcionarios y papeleo crecen con la isla; y un tesoro muy grande hay que custodiarlo (y se escapa)
    $adm = (int)round($pob['total'] * CIUDAD_ADMIN_HAB * $eco['indice'] / 100);
    if ($adm > 0) $gas[] = array('concepto' => 'Administración (' . ciudad_berries($pob['total']) . ' habitantes)', 'berries' => $adm);
    $exceso_tes = (int)$c['tesoro'] - 4 * $ti_bruto;
    if ($exceso_tes > 0) $gas[] = array('concepto' => 'Custodia y fugas del tesoro (0,5% de lo que pasa de 4 semanas de ingresos)', 'berries' => (int)round($exceso_tes * CIUDAD_ADMIN_TESORO));
    $rebaja_mant = CIUDAD_PRES_OBRAS_MAX * ciudad_pres_curva($gasto_pres['obras'], $pob['total']);

    // Mantenimiento (rebajado por obras públicas y según el tamaño de la isla)
    $mant_tam = ciudad_fin_mant_tamano($c);
    foreach ($edif as $e) {
        $g = (int)$e['grado'];
        if ($g < 1 || !isset($cat[$e['tipo']])) continue;
        $inv = 0;
        for ($i = 0; $i < $g; $i++) $inv += $cat[$e['tipo']][4][$i][0];
        $dano = 1 - ciudad_durabilidad($e) / 100;
        $v = (int)round($inv * CIUDAD_FIN_MANTENIMIENTO * $mant_tam * (1 + CIUDAD_DUR_MANT_DANO * $dano) * (1 - $rebaja_mant) * $eco['indice'] / 100);
        $notas = array();
        if ($dano >= 0.005) $notas[] = '+' . round(CIUDAD_DUR_MANT_DANO * $dano * 100) . '% por daños';
        if ($rebaja_mant >= 0.005) $notas[] = '−' . round($rebaja_mant * 100) . '% obras';
        if ($v > 0) $gas[] = array('concepto' => 'Mantenimiento: ' . $cat[$e['tipo']][0] . " (G$g)" . ($notas ? ' · ' . implode(', ', $notas) : ''), 'berries' => $v);
    }

    $ti = array_sum(array_column($ing, 'berries'));
    $tg = array_sum(array_column($gas, 'berries'));
    return ciudad_memo_set($__mk, array('tesoro' => (int)$c['tesoro'], 'ingresos' => $ing, 'gastos' => $gas, 'total_ingresos' => $ti,
        'total_gastos' => $tg, 'neto' => $ti - $tg, 'bono_gremio' => $bono, 'tributo' => $niv,
        'reparto' => $reparto, 'gasto_presupuesto' => $gasto_pres, 'rebaja_mantenimiento' => round($rebaja_mant * 100, 1),
        'habitantes' => $pob['total'], 'tributo_faccion' => $tf, 'mant_tamano' => $mant_tam));
}

/** Worldtick: aplica el balance de la semana al tesoro y lo apunta en el historial. */
function ciudad_fin_cerrar_semana($isla_id, $c, $pob, $semana)
{
    global $db;
    $f = ciudad_fin_estado($isla_id, $c, $pob);
    ciudad_asegurar($isla_id);
    $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudades SET tesoro = tesoro + (" . (int)$f['neto'] . ") WHERE isla_id = '" . (int)$isla_id . "'");
    $saldo = (int)$db->fetch_field($db->simple_select('op_ciudades', 'tesoro', "isla_id='" . (int)$isla_id . "'"), 'tesoro');
    $db->write_query("REPLACE INTO " . TABLE_PREFIX . "op_ciudad_finanzas (isla_id, semana, ingresos, gastos, saldo, detalle) VALUES ('"
        . (int)$isla_id . "', '" . (int)$semana . "', '" . (int)$f['total_ingresos'] . "', '" . (int)$f['total_gastos'] . "', '$saldo', '"
        . $db->escape_string(json_encode(array('ingresos' => $f['ingresos'], 'gastos' => $f['gastos']), JSON_UNESCAPED_UNICODE)) . "')");
}

/** Historial semanal del tesoro (más antiguo primero). */
function ciudad_fin_historial($isla_id, $n = 8)
{
    global $db;
    $out = array();
    $q = $db->simple_select('op_ciudad_finanzas', 'semana, ingresos, gastos, saldo', "isla_id='" . (int)$isla_id . "'", array('order_by' => 'semana', 'order_dir' => 'DESC', 'limit' => (int)$n));
    while ($r = $db->fetch_array($q)) {
        $out[] = array('semana' => (int)$r['semana'], 'fecha' => my_date(ciudad_formato_fecha(), $r['semana']), 'ingresos' => (int)$r['ingresos'], 'gastos' => (int)$r['gastos'], 'saldo' => (int)$r['saldo']);
    }
    return array_reverse($out);
}

/**
 * Cobra $coste del tesoro de la isla o de la ficha del gobernador ($fuente 'tesoro'|'ficha').
 * Devuelve '' si se cobró o el mensaje de error.
 */
function ciudad_pagar($isla_id, $uid, $fuente, $coste)
{
    global $db;
    $coste = (int)$coste;
    if ($fuente === 'tesoro') {
        $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudades SET tesoro = tesoro - $coste WHERE isla_id = '" . (int)$isla_id . "' AND tesoro >= $coste");
        return $db->affected_rows() > 0 ? '' : 'No hay suficiente dinero en el tesoro de la isla (' . ciudad_berries($coste) . ' necesarios)';
    }
    return ciudad_cobrar($uid, $coste) ? '' : 'No tienes suficientes berries (' . ciudad_berries($coste) . ' necesarios)';
}

/** Devuelve un pago: a la ficha del pagador, o al tesoro si $uid_pagador = 0. */
function ciudad_reembolsar($isla_id, $uid_pagador, $cantidad)
{
    global $db;
    $cantidad = (int)$cantidad;
    if ($cantidad <= 0) return;
    if ((int)$uid_pagador > 0) {
        ciudad_devolver($uid_pagador, $cantidad);
    } else {
        $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudades SET tesoro = tesoro + $cantidad WHERE isla_id = '" . (int)$isla_id . "'");
    }
}

/** Los recursos solo funcionan (producción, consumo, almacén y felicidad) en islas con gobernador. */
function ciudad_rec_activos($c)
{
    return (int)$c['owner_uid'] > 0;
}

/** Guarda el almacén tras la semana (worldtick). */
function ciudad_rec_cerrar_semana($isla_id, $c, $pob)
{
    global $db;
    $est = ciudad_rec_estado($isla_id, $c, $pob);
    $st = array();
    foreach ($est['recursos'] as $k => $r) $st[$k] = (int)$r['despues'];
    ciudad_asegurar($isla_id);
    $db->update_query('op_ciudades', array('rec_stock' => $db->escape_string(json_encode($st))), "isla_id='" . (int)$isla_id . "'");
}

/** Almacén actual (inicializado si hace falta) para modificarlo a mano. */
function ciudad_rec_stock_actual($isla_id, $c, $pob)
{
    $est = ciudad_rec_estado($isla_id, $c, $pob);
    $st = array();
    foreach ($est['recursos'] as $k => $r) $st[$k] = (int)$r['almacen'];
    return array($st, $est);
}

/** Eventos de staff activos de una isla. */
function ciudad_fel_eventos($isla_id)
{
    global $db;
    $__mk = ciudad_memo_clave(array('evf', (int)$isla_id));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    $out = array();
    $q = $db->simple_select('op_ciudad_eventos_fel', '*', "isla_id='" . (int)$isla_id . "' AND semanas > 0", array('order_by' => 'id'));
    while ($r = $db->fetch_array($q)) $out[] = $r;
    return ciudad_memo_set($__mk, $out);
}

/**
 * Efectos de una semana sobre la felicidad de una isla: lista de
 * array('clase' => 'alta'|'media'|'baja'|'todas', 'puntos' => float, 'motivo' => string, 'tipo' => string).
 * Puro (no modifica nada): sirve tanto para el worldtick como para la previsión de la página.
 */
/** Hora de la simulación: el worldtick y el simulador fijan la semana que procesan; si no, ahora. */
function ciudad_ahora() { return !empty($GLOBALS['ciudad_reloj']) ? (int)$GLOBALS['ciudad_reloj'] : TIME_NOW; }

function ciudad_felicidad_efectos($isla_id, $c, $semana)
{
    $__mk = ciudad_memo_clave(array('efe', $isla_id, $c));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    global $db;
    $ef = array();
    $add = function ($clase, $puntos, $motivo, $tipo) use (&$ef) {
        $puntos = round($puntos, 2);
        if (abs($puntos) >= 0.01) $ef[] = array('clase' => $clase, 'puntos' => $puntos, 'motivo' => $motivo, 'tipo' => $tipo);
    };
    $claves = array_keys(ciudad_clases());

    // 1. Vuelta al equilibrio
    foreach (ciudad_felicidad_ajustes($c) as $k => $aj) {
        if ($aj != 0) $add($k, -$aj * CIUDAD_FEL_EQUILIBRIO, 'Vuelta al equilibrio', 'equilibrio');
    }

    // 2. Edificios terminados (el grado en obras aún no cuenta)
    $cat = ciudad_catalogo();
    $tabla = ciudad_fel_edificios();
    foreach (ciudad_edificios($isla_id) as $e) {
        $g = (int)$e['grado'];
        if (!ciudad_edificio_activo($e) || !isset($tabla[$e['tipo']])) continue;
        $vals = $tabla[$e['tipo']];
        $nombre = (isset($cat[$e['tipo']]) ? $cat[$e['tipo']][0] : $e['tipo']) . " (G$g)";
        if ($vals[0] == $vals[1] && $vals[1] == $vals[2]) {
            $add('todas', $vals[0] * $g, $nombre, 'edificio');
        } else {
            foreach ($claves as $i => $k) $add($k, $vals[$i] * $g, $nombre, 'edificio');
        }
    }

    // 2b. Edificios muy deteriorados (por debajo del 50%): la gente ve la ciudad caerse a pedazos
    foreach (ciudad_edificios($isla_id) as $e) {
        if ((int)$e['grado'] < 1) continue;
        $d = ciudad_durabilidad($e);
        if ($d < 50) $add('todas', -0.3 * (50 - $d) / 50, (isset($cat[$e['tipo']]) ? $cat[$e['tipo']][0] : $e['tipo']) . ' deteriorado (' . round($d) . '%)', 'edificio');
    }

    // 2c. Desafíos: peticiones del pueblo y coyunturas
    foreach (ciudad_desafios_felicidad($c) as $fx) $add($fx[0], $fx[1], $fx[2], 'desafio');
    foreach (ciudad_mundo_felicidad($isla_id, $c) as $fx) $add($fx[0], $fx[1], $fx[2], 'mundo');

    // 3. Gobernador frente a la afiliación de cada clase
    $owner = (int)$c['owner_uid'];
    if ($owner) {
        $f = banda_ficha_principal($owner);
        $afin = ciudad_faccion_afiliacion($f ? $f['faccion'] : '');
        $af = isset($c['afiliacion']) && $c['afiliacion'] ? json_decode($c['afiliacion'], true) : null;
        if ($afin !== '' && is_array($af)) {
            $nom_af = ciudad_afiliaciones()[$afin][0];
            foreach ($claves as $k) {
                if (!isset($af[$k][$afin])) continue;
                $add($k, ((float)$af[$k][$afin] - 100 / 3) / 100 * CIUDAD_FEL_GOBERNADOR, "Gobernador afín a: $nom_af (" . $af[$k][$afin] . '%)', 'gobernador');
            }
        }
    }

    // 4. Tributo
    $niv = isset($c['tributo']) ? (int)$c['tributo'] : 0;
    $tr = ciudad_fel_tributos();
    if ($niv > 0 && isset($tr[$niv])) {
        foreach (ciudad_fel_tributo_clases() as $k => $m) $add($k, $tr[$niv][1] * $m, $tr[$niv][0], 'tributo');
    }

    // 5. Recursos básicos y de lujo (solo en islas con gobernador)
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    if ($pob['total'] && ciudad_rec_activos($c)) {
        $rec = ciudad_rec_estado($isla_id, $c, $pob);
        foreach (ciudad_rec_felicidad() as $tipo => $cfg) {
            if (!isset($rec['tipos'][$tipo]) || $rec['tipos'][$tipo] === null) continue;
            $cob = $rec['tipos'][$tipo] / 100;
            foreach ($cfg[3] as $k => $mult) {
                if ($mult) $add($k, ($cob - $cfg[1]) * $cfg[2] * $mult, $cfg[0] . ': cobertura ' . $rec['tipos'][$tipo] . '%', 'recursos');
            }
        }
    }

    // 6. Presupuesto (solo islas con gobernador)
    if (ciudad_rec_activos($c) && $pob['total']) {
        $fin = ciudad_fin_estado($isla_id, $c, $pob);
        foreach (ciudad_pres_partidas() as $k => $pt) {
            $f = ciudad_pres_curva($fin['gasto_presupuesto'][$k], $pob['total']);
            // Recelo: la clase que menos aprovecha una partida protesta por pagarla
            $pct_k = (int)$fin['reparto'][$k];
            if ($pct_k > 0) {
                $mn = min($pt[3]);
                foreach ($claves as $i => $cl) if ($pt[3][$i] == $mn) $add($cl, -CIUDAD_PRES_RECELO * $pct_k, 'Recelo por el gasto en ' . mb_strtolower($pt[0]) . ' (' . $pct_k . '%)', 'presupuesto');
            }
            if ($f <= 0) continue;
            foreach ($claves as $i => $cl) {
                if ($pt[3][$i] > 0) $add($cl, $pt[3][$i] * $f, 'Presupuesto: ' . $pt[0] . ' (' . $fin['reparto'][$k] . '%)', 'presupuesto');
            }
        }
    }

    // 6a. Trabajo: políticas laborales, jubilación, pensiones y paro (solo islas con gobernador)
    if (ciudad_rec_activos($c) && $pob['total']) {
        $of = ciudad_trabajo_oferta($c, $pob);
        foreach (ciudad_politicas() as $pk => $pc) {
            if (empty($of['politicas'][$pk])) continue;
            foreach ($claves as $i => $cl) if ($pc[3][$i] != 0) $add($cl, $pc[3][$i], 'Política: ' . $pc[0], 'trabajo');
        }
        $dj = (CIUDAD_JUB_DEFECTO - $of['edad_jubilacion']) * CIUDAD_JUB_FELICIDAD;
        if (abs($dj) >= 0.01) $add('todas', $dj, 'Jubilación a los ' . $of['edad_jubilacion'] . ' años', 'trabajo');
        if ($of['pensionistas'] > 0) {
            $rel = $of['jubilados'] / max(1, $pob['total']) / 0.10;
            $pp = (2 * (1 - exp(-($of['pension'] * 100 / ciudad_economia($c)['indice']) / CIUDAD_PENSION_REF)) - 1) * $rel;   // poder adquisitivo real
            $add('todas', $pp, $of['pension'] > 0 ? 'Pensiones (' . ciudad_berries($of['pension']) . ' por jubilado)' : 'Jubilados sin pensión', 'trabajo');
        }
        $tr = ciudad_rec_estado($isla_id, $c, $pob)['trabajo'];
        if ($tr['paro'] > 0.10) {
            $mp = ciudad_eco_pol($c)['paro_mult'];   // con subsidio de desempleo, la mitad
            $add('baja', -($tr['paro'] - 0.10) * 10 * $mp, 'Paro (' . round($tr['paro'] * 100) . '%)', 'trabajo');
            $add('media', -($tr['paro'] - 0.10) * 5 * $mp, 'Paro (' . round($tr['paro'] * 100) . '%)', 'trabajo');
        }
    }

    // 6a1. Accidentes laborales
    if (ciudad_rec_activos($c) && $pob['total']) {
        $sn = ciudad_siniestralidad($isla_id, $c, $pob);
        if ($sn['por_mil'] > 0) {
            $pts = min(5, $sn['por_mil'] * CIUDAD_SIN_FELICIDAD);
            $add('baja', -$pts, 'Accidentes laborales (' . $sn['muertes'] . ' muertos previstos)', 'trabajo');
            $add('media', -$pts * 0.6, 'Accidentes laborales (' . $sn['muertes'] . ' muertos previstos)', 'trabajo');
        }
    }

    // 6a1b. Crimen, corrupción e inflación
    if (ciudad_rec_activos($c)) {
        $eco = ciudad_economia($c);
        if ($eco['crimen'] >= 1) {
            foreach (array('alta' => 3, 'media' => 2, 'baja' => 1) as $k => $m) $add($k, -$m * $eco['crimen'] / 100, 'Crimen organizado (' . round($eco['crimen']) . '%)', 'economia');
        }
        if ($eco['corrupcion'] >= 1) $add('todas', -2 * $eco['corrupcion'] / 100, 'Corrupción (' . round($eco['corrupcion']) . '%)', 'economia');
        $inf = ciudad_inflacion_prevision($isla_id, $c, $pob)['tasa'];
        if ($inf > CIUDAD_INF_TOLERABLE) {
            foreach (array('alta' => 0.5, 'media' => 1, 'baja' => 1.5) as $k => $m) $add($k, -($inf - CIUDAD_INF_TOLERABLE) * $m, 'Inflación (' . $inf . '% semanal)', 'economia');
        }
    }

    // 6a1i. Vivienda y urbanismo
    if (ciudad_rec_activos($c)) {
        foreach (ciudad_vivienda($c)['felicidad'] as $fx) $add($fx[0], $fx[1], $fx[2], 'vivienda');
    }

    // 6a1h. Medioambiente
    if (ciudad_rec_activos($c)) {
        foreach (ciudad_ambiente($c)['felicidad'] as $fx) $add($fx[0], $fx[1], $fx[2], 'ambiente');
    }

    // 6a1g. Economía y trabajo
    if (ciudad_rec_activos($c)) {
        foreach (ciudad_eco_pol($c)['felicidad'] as $fx) $add($fx[0], $fx[1], $fx[2], 'economia');
    }

    // 6a1f. Seguridad y defensa
    if (ciudad_rec_activos($c)) {
        $dfh = ciudad_defensa($c);
        foreach ($claves as $i => $cl) if ($dfh['cfg'][3][$i] != 0) $add($cl, $dfh['cfg'][3][$i], 'Defensa: ' . mb_strtolower($dfh['cfg'][0]), 'defensa');
        foreach (ciudad_defensa_medidas() as $dk => $dx) {
            if (!$dfh['medidas'][$dk]) continue;
            foreach ($claves as $i => $cl) if ($dx[4][$i] != 0) $add($cl, $dx[4][$i], $dx[0], 'defensa');
        }
    }

    // 6a1e. Sanidad
    if (ciudad_rec_activos($c)) {
        $snh = ciudad_sanidad($c);
        foreach ($claves as $i => $cl) if ($snh['cfg'][5][$i] != 0) $add($cl, $snh['cfg'][5][$i], 'Sanidad: ' . mb_strtolower($snh['cfg'][0]), 'sanidad');
        foreach (ciudad_sanidad_medidas() as $sk => $sx) {
            if (!$snh['medidas'][$sk]) continue;
            if ($sk === 'cuarentena' && !$snh['cuarentena_activa']) continue;   // solo molesta mientras hay epidemia
            foreach ($claves as $i => $cl) if ($sx[3][$i] != 0) $add($cl, $sx[3][$i], $sx[0], 'sanidad');
        }
    }

    // 6a1d. Educación y cultura
    if (ciudad_rec_activos($c)) {
        $edh = ciudad_educacion($c);
        foreach ($claves as $i => $cl) if ($edh['cfg'][4][$i] != 0) $add($cl, $edh['cfg'][4][$i], 'Educación: ' . mb_strtolower($edh['cfg'][0]), 'cultura');
        foreach (ciudad_cultura_opciones() as $ck => $cx_) {
            if (!ciudad_cultura($c)[$ck]) continue;
            foreach ($claves as $i => $cl) if ($cx_[3][$i] != 0) $add($cl, $cx_[3][$i], $cx_[0], 'cultura');
        }
    }

    // 6a1c. Política interior y exterior, código penal y prisiones
    if (ciudad_rec_activos($c)) {
        $polf = ciudad_politica($c);
        foreach (ciudad_politicas_interior() as $k => $x) {
            if (!$polf['interior'][$k]) continue;
            foreach ($claves as $i => $cl) if ($x[2][$i] != 0) $add($cl, $x[2][$i], $x[0], 'politica');
            $fg = ciudad_fatiga_cfg()[$k] ?? null;
            $sem_act = (int)(ciudad_desafios($c)['fatiga'][$k] ?? 0);
            if ($fg && $sem_act > 0) $add('todas', -min($fg[1], $fg[0] * $sem_act), 'Fatiga: ' . mb_strtolower($x[0]) . ' (' . $sem_act . ' sem. seguidas)', 'politica');
        }
        $mgf = ciudad_migracion_mods($c);
        foreach ($mgf['felicidad'] as $fx) $add($fx[0], $fx[1], $fx[2], 'politica');
        $cmf = ciudad_comercio_mods($c);
        if ($cmf['felicidad_alta'] != 0) $add('alta', $cmf['felicidad_alta'], $cmf['nombre'], 'politica');
        $cxf = ciudad_comercio_exterior($isla_id, $c);
        if ($cxf['arancel'] > 0) foreach (array('alta' => 0.3, 'media' => 0.6, 'baja' => 1) as $kk => $m) $add($kk, -$cxf['arancel'] * 2 * $m, 'Aranceles (' . round($cxf['arancel'] * 100) . '%: todo más caro)', 'politica');
        if ($cxf['socio_cfg'][6] != 0) $add('baja', $cxf['socio_cfg'][6], 'Socio: ' . $cxf['socio_cfg'][0], 'politica');
        $cod = ciudad_codigos_penales()[$polf['codigo']];
        if ($cod[4] != 0) $add('todas', $cod[4], 'Código penal ' . mb_strtolower($cod[0]), 'politica');
        $cond = ciudad_condiciones()[$polf['condiciones']];
        if ($cond[3] != 0 && ciudad_penal_presos($c) >= 1) $add('todas', $cond[3], 'Condiciones penitenciarias: ' . mb_strtolower($cond[0]), 'politica');
        $penf = ciudad_penal_prevision($isla_id, $c, $pob);
        if ($penf['saturacion'] > 0) $add('todas', -2 * min(2, $penf['saturacion']), 'Prisiones saturadas (motines)', 'politica');
    }

    // 6a2. Sobrepoblación
    if (ciudad_rec_activos($c) && !empty($pob['exceso'])) {
        $sp = ciudad_sobrepoblacion_cfg();
        foreach ($sp['felicidad'] as $k => $f) $add($k, -$f * $pob['exceso'], 'Hacinamiento', 'sobrepoblacion');
    }

    // 6b. Enfermedades y plagas
    if (ciudad_rec_activos($c)) {
        foreach (ciudad_brotes($isla_id) as $b) {
            $cfg = ciudad_brotes_catalogo()[$b['clave']] ?? null;
            if (!$cfg || $cfg[5] == 0) continue;
            foreach (array('alta' => 0.5, 'media' => 1, 'baja' => 1.5) as $k => $m) {
                $add($k, -$cfg[5] * $b['severidad'] / 100 * $m, $cfg[0] . ' (intensidad ' . round($b['severidad']) . '%)', 'brote');
            }
        }
    }

    // 7. Tesoro en números rojos (solo islas con gobernador)
    if (ciudad_rec_activos($c) && (int)$c['tesoro'] < 0) {
        $dp = ciudad_fin_deuda_puntos((int)$c['tesoro'], isset($fin) ? $fin['total_ingresos'] : 0);
        $add('todas', CIUDAD_FIN_FEL_DEUDA * $dp, 'Tesoro en números rojos (' . ciudad_berries(-(int)$c['tesoro']) . ' de deuda): sueldos y servicios sin pagar', 'finanzas');
    }

    // 7b. Expectativas: cuanto más contenta está una clase, más exige
    if (ciudad_rec_activos($c) && $pob['total']) {
        foreach (ciudad_felicidad_valores($c, $pob)['clases'] as $k => $v) {
            if ($v > 50) $add($k, -CIUDAD_FEL_EXPECTATIVAS * ($v - 50), 'Expectativas crecientes (' . round($v) . '%: lo de siempre ya no basta)', 'expectativas');
        }
    }

    // 8. Eventos del staff
    foreach (ciudad_fel_eventos($isla_id) as $ev) {
        $add($ev['clase'], (float)$ev['puntos'], $ev['motivo'] . ' (quedan ' . (int)$ev['semanas'] . ' sem.)', 'evento');
    }
    return ciudad_memo_set($__mk, $ef);
}

/**
 * Worldtick: procesa las semanas cerradas desde la última vez (como mucho 8 de golpe).
 * La marca global se guarda en el datacache ('op_ciudad_semana'). Devuelve islas actualizadas.
 */
/**
 * Una sola vez: berries de las fichas (y de su auditoría, que rellena el trigger u_fichas_triggers) a BIGINT,
 * para poder pasar de 2.147 M. Se hace en el worldtick del lunes de madrugada porque copia las tablas.
 */
function ciudad_berries_bigint()
{
    global $db, $cache;
    if ($cache->read('op_berries_bigint')) return;
    foreach (array('audit_op_fichas', 'op_fichas') as $t) {   // primero la auditoría: el trigger nunca debe fallar
        if (!$db->table_exists($t)) continue;
        $col = $db->fetch_array($db->query("SHOW COLUMNS FROM " . TABLE_PREFIX . "$t LIKE 'berries'"));
        if ($col && stripos($col['Type'], 'bigint') !== 0) {
            $db->write_query("ALTER TABLE " . TABLE_PREFIX . "$t MODIFY `berries` BIGINT NOT NULL DEFAULT 0");
        }
    }
    $cache->update('op_berries_bigint', TIME_NOW);
}

function ciudad_tick_semanal($now)
{
    global $db, $cache;
    ciudad_schema();
    $actual = ciudad_inicio_semana($now);
    $ultima = (int)$cache->read('op_ciudad_semana');
    if ($ultima > 0 && $ultima < $actual) ciudad_berries_bigint();   // solo en el cambio de semana (lunes de madrugada)
    if ($ultima <= 0) {
        // Primera vez: arranca desde esta semana, sin efectos retroactivos.
        $cache->update('op_ciudad_semana', $actual);
        ciudad_felicidad_foto($actual, array());
        return 0;
    }
    $n = 0;
    $vueltas = 0;
    while ($ultima < $actual && $vueltas < 8) {
        $semana = ciudad_semana_siguiente($ultima);
        if ($semana > $actual) break;
        $n += ciudad_felicidad_aplicar_semana($semana);
        $cache->update('op_ciudad_semana', $semana);
        $ultima = $semana;
        $vueltas++;
    }
    if ($ultima < $actual) $cache->update('op_ciudad_semana', $actual); // parón largo: no acumular más de 8 semanas
    return $n;
}

/** Aplica los efectos de la semana que empieza en $semana a todas las islas de rol. */
function ciudad_felicidad_aplicar_semana($semana)
{
    global $db;
    $p = TABLE_PREFIX;
    $n = 0;
    $q = $db->query("SELECT f.fid FROM {$p}forums f WHERE f.isla_rol = 1");
    $efectos_por_isla = array();
    while ($r = $db->fetch_array($q)) {
        $fid = (int)$r['fid'];
        $ef = ciudad_semana_isla($fid, $semana);
        if ($ef === null) continue;
        if ($ef) $n++;
        $efectos_por_isla[$fid] = $ef;
    }
    ciudad_felicidad_foto($semana, $efectos_por_isla);
    return $n;
}

/**
 * Una semana de una isla (lo que hace el worldtick cada lunes). Devuelve los efectos de felicidad
 * aplicados, o null si la isla no tiene población. La usa también el simulador de staff sobre una copia.
 */
function ciudad_semana_isla($fid, $semana)
{
    global $db;
    $fid = (int)$fid;
    $GLOBALS['ciudad_reloj'] = (int)$semana;   // la hora de la semana que se procesa
    ciudad_cache_limpiar();
    $c = ciudad_get($fid);
    if (!ciudad_poblacion($c, ciudad_tamano($c))['total']) { $GLOBALS['ciudad_reloj'] = 0; return null; }
    $ef = ciudad_felicidad_efectos($fid, $c, $semana);
    if ($ef) {
        $aj = ciudad_felicidad_ajustes($c);
        foreach ($ef as $e) {
            foreach (array_keys($aj) as $k) {
                if ($e['clase'] === 'todas' || $e['clase'] === $k) $aj[$k] = round($aj[$k] + (float)$e['puntos'], 2);
            }
        }
        ciudad_asegurar($fid);
        $db->update_query('op_ciudades', array('felicidad' => $db->escape_string(json_encode($aj))), "isla_id='$fid'");
    }
    $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudad_eventos_fel SET semanas = semanas - 1 WHERE isla_id = '$fid' AND semanas > 0");
    if (ciudad_rec_activos($c)) {
        $pob_c = ciudad_poblacion($c, ciudad_tamano($c));
        ciudad_fin_cerrar_semana($fid, $c, $pob_c, $semana);   // antes que el almacén: vende los excedentes de esta semana
        ciudad_rec_cerrar_semana($fid, $c, $pob_c);
        ciudad_rebelion_cerrar_semana($fid, $semana);       // con la felicidad ya actualizada
    }
    if (ciudad_rec_activos(ciudad_get($fid))) {
        ciudad_brotes_cerrar_semana($fid);                  // evolución y nuevos brotes (con el almacén ya cerrado)
        ciudad_siniestralidad_cerrar_semana($fid);          // muertes en accidentes laborales
        ciudad_demografia_cerrar_semana($fid);              // nacimientos, muertes, envejecimiento y migración
        ciudad_ilegales_cerrar_semana($fid);                // inmigración no censada
        ciudad_tributo_faccion_cerrar_semana($fid);         // ¿sigue procediendo la suspensión del tributo?
        ciudad_economia_cerrar_semana($fid);                // crimen, corrupción e inflación
        ciudad_penal_cerrar_semana($fid);                   // detenciones, condenas, muertes y fugas
        ciudad_educacion_cerrar_semana($fid);               // la formación avanza hacia el objetivo del sistema educativo
        ciudad_ambiente_cerrar_semana($fid);                // contaminación y ecosistema
        ciudad_desafios_cerrar_semana($fid, $semana);       // peticiones del pueblo y coyunturas
        ciudad_mundo_cerrar_semana($fid, $semana);          // estaciones, desastres, almacenes, piratas, contrabando, vecinas y consejeros
        ciudad_prod_ref_cerrar_semana($fid);                // la producción propia baja si la población ha caído
    }
    ciudad_af_cerrar_semana($fid);                          // con felicidad y rebelión ya actualizadas
    $GLOBALS['ciudad_reloj'] = 0;
    return $ef ? $ef : array();
}

/** Guarda la felicidad de cada isla para la semana (historial). */
function ciudad_felicidad_foto($semana, $efectos_por_isla)
{
    global $db;
    $q = $db->query("SELECT f.fid FROM " . TABLE_PREFIX . "forums f WHERE f.isla_rol = 1");
    while ($r = $db->fetch_array($q)) {
        $fid = (int)$r['fid'];
        $c = ciudad_get($fid);
        $pob = ciudad_poblacion($c, ciudad_tamano($c));
        if (!$pob['total']) continue;
        $aj = ciudad_felicidad_ajustes($c);
        $vals = array();
        $media = 0;
        foreach ($pob['clases'] as $cl) {
            $vals[$cl['clave']] = ciudad_felicidad_valor($cl['clave'], $aj[$cl['clave']]);
            $media += $vals[$cl['clave']] * $cl['n'];
        }
        $db->write_query("REPLACE INTO " . TABLE_PREFIX . "op_ciudad_felicidad (isla_id, semana, poblacion, alta, media, baja, total, efectos) VALUES ('$fid', '" . (int)$semana . "', '" . (int)$pob['total'] . "', '"
            . $vals['alta'] . "', '" . $vals['media'] . "', '" . $vals['baja'] . "', '" . round($media / $pob['total'], 1) . "', '"
            . $db->escape_string(json_encode(isset($efectos_por_isla[$fid]) ? $efectos_por_isla[$fid] : array(), JSON_UNESCAPED_UNICODE)) . "')");
    }
}

/** Datos de felicidad para la página: valor por clase, media de la isla, historial y próxima actualización. */
/**
 * Felicidad actual por clase y media de la isla (ligera: sin previsión ni historial).
 * Es la que deben usar los cálculos internos: ciudad_felicidad_estado() incluye la previsión del
 * lunes, que depende de casi todo (finanzas, siniestralidad, prisiones...), y usarla dentro de esos
 * cálculos crea un bucle infinito (p. ej. finanzas → tributo a la facción → felicidad → previsión → finanzas).
 */
function ciudad_felicidad_valores($c, $pob)
{
    $__mk = ciudad_memo_clave(array('felv', $c, $pob));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    $aj = ciudad_felicidad_ajustes($c);
    $clases = array();
    $media = 0;
    foreach ($pob['clases'] as $cl) {
        $v = ciudad_felicidad_valor($cl['clave'], $aj[$cl['clave']]);
        $clases[$cl['clave']] = $v;
        $media += $v * $cl['n'];
    }
    return ciudad_memo_set($__mk, array('clases' => $clases, 'total' => $pob['total'] ? round($media / $pob['total'], 1) : 0));
}

/** Felicidad para la página: valores + previsión del lunes + historial (solo para mostrar, nunca dentro de otros cálculos). */
function ciudad_felicidad_estado($c, $pob)
{
    $__mk = ciudad_memo_clave(array('fel', $c, $pob));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    global $db;
    $aj = ciudad_felicidad_ajustes($c);
    $clases = array();
    $media = 0;
    foreach ($pob['clases'] as $cl) {
        $v = ciudad_felicidad_valor($cl['clave'], $aj[$cl['clave']]);
        $clases[$cl['clave']] = $v;
        $media += $v * $cl['n'];
    }
    $hist = array();
    $q = $db->simple_select('op_ciudad_felicidad', 'semana, poblacion, alta, media, baja, total, efectos', "isla_id='" . (int)$c['isla_id'] . "'", array('order_by' => 'semana', 'order_dir' => 'DESC', 'limit' => 12));
    while ($r = $db->fetch_array($q)) {
        $hist[] = array('semana' => (int)$r['semana'], 'fecha' => my_date(ciudad_formato_fecha(), $r['semana']), 'poblacion' => (int)$r['poblacion'], 'alta' => (float)$r['alta'], 'media' => (float)$r['media'],
            'baja' => (float)$r['baja'], 'total' => (float)$r['total'], 'efectos' => json_decode((string)$r['efectos'], true) ?: array());
    }
    $tributos = array();
    foreach (ciudad_fel_tributos() as $n => $t) $tributos[] = array('nivel' => $n, 'nombre' => $t[0], 'puntos' => $t[1]);
    $eventos = array();
    foreach (ciudad_fel_eventos($c['isla_id']) as $ev) {
        $eventos[] = array('id' => (int)$ev['id'], 'motivo' => $ev['motivo'], 'clase' => $ev['clase'], 'puntos' => (float)$ev['puntos'],
            'semanas' => (int)$ev['semanas'], 'semanas_total' => (int)$ev['semanas_total']);
    }
    return ciudad_memo_set($__mk, array(
        'prevision' => $pob['total'] ? ciudad_felicidad_efectos($c['isla_id'], $c, 0) : array(),
        'tributo' => isset($c['tributo']) ? (int)$c['tributo'] : 0,
        'tributos' => $tributos,
        'tributo_clases' => ciudad_fel_tributo_clases(),
        'eventos' => $eventos,
        'base' => CIUDAD_FELICIDAD_BASE,
        'clases' => $clases,
        'total' => $pob['total'] ? round($media / $pob['total'], 1) : 0,
        'historial' => array_reverse($hist),
        'proxima' => ciudad_semana_siguiente(ciudad_inicio_semana(TIME_NOW)),
    ));
}

function ciudad_formato_fecha()
{
    global $mybb;
    return !empty($mybb->settings['dateformat']) ? $mybb->settings['dateformat'] : 'd-m-Y';
}

/** Obras simultáneas por isla. */
define('CIUDAD_MAX_OBRAS', 1);

/** Catálogo: tipo => nombre, grupo, icono, descripción y grados [coste, efecto]. */
function ciudad_catalogo()
{
    static $c = null;
    if ($c !== null) return $c;
    $c = array(
        'base' => array('Base General', 'General', '🏛️',
            'Centro de operaciones de la isla (ayuntamiento, sede...). Organiza los recursos y las defensas generales. Desde el Grado 4 es una base pública y especial (un nuevo cuartel de la Marina, sede revolucionaria o del Cipher Pol, o una gran base pirata o de cazadores).',
            array(
                array(100000000, '+5% al bono de defensa contra eventos.'),
                array(500000000, '+10% al bono de defensa contra eventos.'),
                array(750000000, '+20% al bono de defensa contra eventos.'),
                array(1000000000, '+40% al bono de defensa contra eventos.'),
                array(2000000000, 'La isla no puede ser conquistada por ataques en eventos.'),
            )),
        'comunicaciones' => array('Centro de Comunicaciones', 'General', '📡',
            'Seguridad interna: red de comunicaciones propia, videovigilancia e inteligencia con agentes de incógnito por toda la isla.',
            array(
                array(10000000, 'Estando en la isla, puedes comunicarte con cualquier miembro de la Tripulación Defensora, no solo con el capitán.'),
                array(50000000, 'Además, reconoces la facción de los enemigos que hay en tu territorio.'),
                array(100000000, 'Además, siempre sabes cuándo un usuario va a atacar tu isla.'),
                array(500000000, 'Además, tus espías retrasan el ataque: +1 día de margen para acudir a la isla.'),
                array(1000000000, 'Además, +2 días de margen para acudir a la isla.'),
            )),
        'mercaderes' => array('Gremio de Mercaderes', 'General', '💰',
            'Une a los comerciantes locales con los mercaderes externos y aumenta la riqueza de la isla, mejorando el tributo.',
            array(
                array(10000000, 'Tributo +10%.'),
                array(50000000, 'Tributo +20%.'),
                array(100000000, 'Tributo +30%.'),
                array(200000000, 'Tributo +40%.'),
                array(500000000, 'Tributo +50%.'),
            )),
        'posadas' => array('Posadas', 'General', '🍺',
            'Punto de reunión de guerreros nómadas que luchan por quien les pague. Tienen el nivel de la Tripulación Defensora y cuestan 50.000.000 Belly cada uno.',
            array(
                array(100000000, 'Permite contratar 1 mercenario de protección.'),
                array(200000000, 'Hasta 2 mercenarios.'),
                array(350000000, 'Hasta 3 mercenarios.'),
                array(550000000, 'Hasta 4 mercenarios.'),
                array(800000000, 'Hasta 5 mercenarios.'),
            )),
        'astillero' => array('Astillero', 'General', '⚓',
            'Un maestro carpintero construye los navíos de la Tripulación Defensora. Los barcos no tienen mejoras ni cuentan los espacios de tripulación.',
            array(
                array(7000000, 'La tripulación viaja en una Tartana.'),
                array(20000000, 'La tripulación viaja en una Carabela.'),
                array(100000000, 'La tripulación viaja en un Balandro.'),
                array(400000000, 'La tripulación viaja en un Galeón.'),
                array(1200000000, 'La tripulación viaja en un Acorazado.'),
            )),
        'cuarteles' => array('Cuarteles', 'Defensivo', '⚔️',
            'Centro de reclutamiento de la Tripulación Defensora. Los nuevos miembros tienen 2 niveles más de diferencia respecto al gobernador.',
            array(
                array(200000000, 'Recluta 1 miembro nuevo para la Tripulación Defensora.'),
                array(400000000, 'Recluta 2 miembros nuevos.'),
                array(600000000, 'Recluta 3 miembros nuevos.'),
                array(800000000, 'Recluta 4 miembros nuevos.'),
                array(1000000000, 'Recluta 5 miembros nuevos.'),
            )),
        'entrenamiento' => array('Centro de Entrenamiento', 'Defensivo', '🥋',
            'Planes de mejora intensiva para que la Tripulación Defensora supere su nivel máximo en el territorio.',
            array(
                array(200000000, 'Nivel máximo +2.'),
                array(400000000, 'Nivel máximo +4.'),
                array(600000000, 'Nivel máximo +6.'),
                array(800000000, 'Nivel máximo +8.'),
                array(1000000000, 'Nivel máximo +10.'),
            )),
        'guardia' => array('Puesto de Guardia', 'Defensivo', '🗼',
            'Guarnición independiente de la Tripulación Defensora: sus NPC no abandonan la isla aunque la tripulación se marche. Mismas condiciones de nivel que los NPC de los Cuarteles.',
            array(
                array(200000000, 'Añade 2 NPC.'),
                array(400000000, 'Añade 4 NPC.'),
                array(600000000, 'Añade 6 NPC.'),
                array(800000000, 'Añade 8 NPC.'),
                array(1000000000, 'Añade 10 NPC.'),
            )),
        'hospital' => array('Hospital', 'Defensivo', '🏥',
            'Laboratorio de fármacos e instrumental. Los NPC de la Tripulación Defensora y del Puesto de Guardia llevan un objeto de cada tipo (Fármacos e Instrumental).',
            array(
                array(100000000, 'Objetos de Tier 1.'),
                array(250000000, 'Objetos de Tier 1 y 2.'),
                array(450000000, 'Objetos de Tier 1 a 3.'),
                array(650000000, 'Objetos de Tier 1 a 4.'),
                array(900000000, 'Objetos de Tier 1 a 5.'),
            )),
        'penitenciaria' => array('Penitenciaría', 'Defensivo', '⛓️',
            'Prisión de la isla. Sin ella solo hay calabozos (plazas para el 0,1% de la población). Más plazas permiten aplicar el código penal sin que la prisión se sature.',
            array(
                array(50000000, '100 plazas.'),
                array(120000000, '300 plazas.'),
                array(250000000, '700 plazas.'),
                array(500000000, '1.500 plazas.'),
                array(900000000, '3.000 plazas.'),
            )),
    );
    return $c;
}

function ciudad_berries($n)
{
    return number_format((float)$n, 0, ',', '.');
}

/** Crea las tablas si faltan. */
/**
 * Versión del esquema: si el datacache dice que ya está aplicada, no se comprueba nada (ahorra ~38
 * consultas por visita). AL AÑADIR O CAMBIAR TABLAS O COLUMNAS ABAJO, SUBE ESTA VERSIÓN.
 */
define('CIUDAD_SCHEMA_VERSION', '2026-12-10.10');   // .2: locales · .3: escaparates · .4: negocios pagados · .5: ofertas · 12-10.1: abandono · 12-10.2: desafíos · 12-10.3: inmunes de los brotes · 12-10.4: medicinas 50→20 · 12-10.5: pob_prod_ref · 12-10.6: básicos 60/70/50 · 12-10.7: mundo · 12-10.8: terreno · 12-10.9: terreno según el lore

function ciudad_schema()
{
    global $db, $cache;
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;
    if (is_object($cache) && $cache->read('ciudad_schema') === CIUDAD_SCHEMA_VERSION) return;
    ciudad_schema_aplicar();
    if (is_object($cache)) $cache->update('ciudad_schema', CIUDAD_SCHEMA_VERSION);
    // Una sola vez por cambio de los % de producción propia por defecto. Las islas que el staff ajustó
    // guardaron todos los porcentajes; las que dejaron el valor por defecto de entonces pasan al nuevo.
    $migs = array(
        'ciudad_mig_medicinas20' => array('medicinas' => array(50, 20)),
        'ciudad_mig_basicos60'   => array('comida' => array(100, 60), 'agua' => array(100, 70), 'madera' => array(80, 50)),
    );
    foreach ($migs as $flag => $cambios) {
        if (!is_object($cache) || $cache->read($flag)) continue;
        $q = $db->simple_select('op_ciudades', 'isla_id, rec_prod', "rec_prod <> ''");
        while ($r = $db->fetch_array($q)) {
            $pr = json_decode((string)$r['rec_prod'], true);
            if (!is_array($pr)) continue;
            $toca = false;
            foreach ($cambios as $rk => $vv) if (isset($pr[$rk]) && abs((float)$pr[$rk] - $vv[0]) < 0.001) { $pr[$rk] = (float)$vv[1]; $toca = true; }
            if ($toca) $db->update_query('op_ciudades', array('rec_prod' => $db->escape_string(json_encode($pr))), "isla_id='" . (int)$r['isla_id'] . "'");
        }
        $cache->update($flag, 1);
        ciudad_cache_limpiar();
    }
    // Terreno de todas las islas de rol según su lore (una vez; solo las que no lo tienen definido)
    if (is_object($cache) && !$cache->read('ciudad_mig_terreno_lore')) {
        $hechas = array();
        $q = $db->query("SELECT f.fid FROM " . TABLE_PREFIX . "forums f WHERE f.isla_rol = 1");
        while ($r = $db->fetch_array($q)) {
            $fid = (int)$r['fid'];
            $s = ciudad_terreno_sugerencia($fid);
            if (!$s) continue;   // sin ficha ni lore: se queda sin definir
            $cur = $db->fetch_array($db->simple_select('op_ciudades', 'terreno', "isla_id='$fid'", array('limit' => 1)));
            if ($cur && (string)$cur['terreno'] !== '') continue;
            ciudad_asegurar($fid);
            $db->update_query('op_ciudades', array('terreno' => $db->escape_string(json_encode(array('bioma' => $s['bioma'], 'rasgos' => $s['rasgos'])))), "isla_id='$fid'");
            $hechas[$fid] = array($s['bioma'], $s['rasgos']);
            $ra = ciudad_rasgos_terreno();
            ciudad_log($fid, 0, 'Terreno asignado según el lore de la isla: ' . ciudad_biomas()[$s['bioma']][0] . ($s['rasgos'] ? ' (' . implode(', ', array_map(function ($x) use ($ra) { return $ra[$x][0]; }, $s['rasgos'])) . ')' : '') . '.');
        }
        $cache->update('ciudad_mig_terreno_lore', $hechas ? $hechas : 1);
        ciudad_cache_limpiar();
    }
    // Segunda pasada con palabras completas: rehace las que asignó la primera (si el staff no las ha tocado)
    if (is_object($cache) && !$cache->read('ciudad_mig_terreno_lore2')) {
        $prev = $cache->read('ciudad_mig_terreno_lore');
        if (is_array($prev)) {
            foreach ($prev as $fid => $pv) {
                $fid = (int)$fid;
                $cur = $db->fetch_array($db->simple_select('op_ciudades', 'terreno', "isla_id='$fid'", array('limit' => 1)));
                if (!$cur || (string)$cur['terreno'] !== json_encode(array('bioma' => $pv[0], 'rasgos' => $pv[1]))) continue;   // tocada a mano
                $s = ciudad_terreno_sugerencia($fid);
                if (!$s) continue;
                $db->update_query('op_ciudades', array('terreno' => $db->escape_string(json_encode(array('bioma' => $s['bioma'], 'rasgos' => $s['rasgos'])))), "isla_id='$fid'");
            }
        }
        $cache->update('ciudad_mig_terreno_lore2', 1);
        ciudad_cache_limpiar();
    }
}

function ciudad_schema_aplicar()
{
    global $db;
    $p = TABLE_PREFIX;

    if (!$db->table_exists('op_ciudades')) {
        $db->write_query("CREATE TABLE {$p}op_ciudades (
            isla_id INT UNSIGNED NOT NULL PRIMARY KEY,
            owner_uid INT UNSIGNED NOT NULL DEFAULT 0,
            desde INT UNSIGNED NOT NULL DEFAULT 0,
            tamano TINYINT UNSIGNED NOT NULL DEFAULT 0,
            mapa VARCHAR(150) NOT NULL DEFAULT '',
            KEY owner_uid (owner_uid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        ciudad_limpiar_islas_vacias();
    }
    // Población (columnas añadidas después de crear la tabla)
    if (!$db->field_exists('pob_total', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD pob_total INT UNSIGNED NOT NULL DEFAULT 0");
    }
    if (!$db->field_exists('pob_clases', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD pob_clases VARCHAR(200) NOT NULL DEFAULT ''");
    }
    if (!$db->field_exists('afiliacion', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD afiliacion TEXT NULL");
    }
    if (!$db->field_exists('felicidad', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD felicidad VARCHAR(200) NOT NULL DEFAULT ''");
    }
    if (!$db->field_exists('rec_prod', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD rec_prod VARCHAR(500) NOT NULL DEFAULT '', ADD rec_stock VARCHAR(500) NOT NULL DEFAULT ''");
    }
    if (!$db->field_exists('ultima_gestion', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD ultima_gestion INT UNSIGNED NOT NULL DEFAULT 0");
        // Las islas que ya tienen gobernador empiezan el contador ahora (sin castigo retroactivo)
        $db->write_query("UPDATE {$p}op_ciudades SET ultima_gestion = " . TIME_NOW . " WHERE owner_uid > 0");
    }
    if (!$db->field_exists('desafios', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD desafios TEXT NULL");
    }
    if (!$db->field_exists('terreno', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD terreno TEXT NULL");
    }
    if (!$db->field_exists('mundo', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD mundo TEXT NULL");
    }
    if (!$db->field_exists('pob_prod_ref', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD pob_prod_ref INT UNSIGNED NOT NULL DEFAULT 0");
    }
    if (!$db->field_exists('precio_local', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD precio_local BIGINT UNSIGNED NOT NULL DEFAULT 0");
    }
    if (!$db->table_exists('op_ciudad_locales')) {
        $db->write_query("CREATE TABLE {$p}op_ciudad_locales (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            isla_id INT UNSIGNED NOT NULL,
            owner_uid INT UNSIGNED NOT NULL,
            nombre VARCHAR(80) NOT NULL DEFAULT '',
            precio BIGINT UNSIGNED NOT NULL DEFAULT 0,
            impuesto BIGINT UNSIGNED NOT NULL DEFAULT 0,
            comprado INT UNSIGNED NOT NULL DEFAULT 0,
            KEY isla (isla_id), KEY owner (owner_uid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!$db->table_exists('op_ciudad_negocios')) {
        $db->write_query("CREATE TABLE {$p}op_ciudad_negocios (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            local_id INT UNSIGNED NOT NULL,
            isla_id INT UNSIGNED NOT NULL,
            tipo VARCHAR(30) NOT NULL,
            nombre VARCHAR(80) NOT NULL DEFAULT '',
            descripcion VARCHAR(400) NOT NULL DEFAULT '',
            abierto INT UNSIGNED NOT NULL DEFAULT 0,
            KEY local (local_id), KEY isla (isla_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    ciudad_neg_schema();   // escaparates (después de crear op_ciudad_negocios)
    ciudad_ofl_schema();   // ofertas de compra de parcelas y huecos
    if (!$db->field_exists('huecos_pagados', 'op_ciudad_locales')) {
        // Cada negocio cuesta lo mismo que una parcela; los ya abiertos cuentan como pagados
        $db->write_query("ALTER TABLE {$p}op_ciudad_locales ADD huecos_pagados INT UNSIGNED NOT NULL DEFAULT 1");
        $db->write_query("UPDATE {$p}op_ciudad_locales l SET huecos_pagados = GREATEST(1, (SELECT COUNT(*) FROM {$p}op_ciudad_negocios n WHERE n.local_id = l.id))");
    }
    if (!$db->field_exists('viv_nivel', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD viv_nivel TINYINT UNSIGNED NOT NULL DEFAULT 1, ADD viv_pol VARCHAR(200) NOT NULL DEFAULT ''");
    }
    if (!$db->field_exists('amb_postura', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD amb_postura TINYINT UNSIGNED NOT NULL DEFAULT 1, ADD amb_pol VARCHAR(200) NOT NULL DEFAULT '', ADD contaminacion DECIMAL(5,2) NOT NULL DEFAULT 0, ADD ecosistema DECIMAL(5,2) NOT NULL DEFAULT 100");
    }
    if (!$db->field_exists('eco_modelo', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD eco_modelo TINYINT UNSIGNED NOT NULL DEFAULT 1, ADD eco_pol VARCHAR(300) NOT NULL DEFAULT ''");
    }
    if (!$db->field_exists('defensa_nivel', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD defensa_nivel TINYINT UNSIGNED NOT NULL DEFAULT 1, ADD defensa_pol VARCHAR(200) NOT NULL DEFAULT ''");
    }
    if (!$db->field_exists('sanidad_nivel', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD sanidad_nivel TINYINT UNSIGNED NOT NULL DEFAULT 1, ADD sanidad_pol VARCHAR(200) NOT NULL DEFAULT ''");
    }
    if (!$db->field_exists('educacion_nivel', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD educacion_nivel TINYINT UNSIGNED NOT NULL DEFAULT 1, ADD formacion DECIMAL(5,2) NOT NULL DEFAULT 35, ADD cultura VARCHAR(200) NOT NULL DEFAULT ''");
    }
    if (!$db->field_exists('arancel', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD arancel TINYINT UNSIGNED NOT NULL DEFAULT 0, ADD socio TINYINT UNSIGNED NOT NULL DEFAULT 0, ADD exporta VARCHAR(300) NOT NULL DEFAULT ''");
    }
    if (!$db->field_exists('pol_inmigracion', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD pol_inmigracion TINYINT UNSIGNED NOT NULL DEFAULT 1, ADD pol_emigracion TINYINT UNSIGNED NOT NULL DEFAULT 0, ADD pol_migracion VARCHAR(100) NOT NULL DEFAULT ''");
        // la antigua casilla «fronteras cerradas» pasa a ser la política de inmigración «cerrada»
        if ($db->field_exists('fronteras', 'op_ciudades')) $db->write_query("UPDATE {$p}op_ciudades SET pol_inmigracion = 3 WHERE fronteras = 1");
    }
    if (!$db->field_exists('presos', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD presos DECIMAL(10,2) NOT NULL DEFAULT 0, ADD codigo_penal TINYINT UNSIGNED NOT NULL DEFAULT 1,
            ADD condiciones TINYINT UNSIGNED NOT NULL DEFAULT 2, ADD pol_interior VARCHAR(200) NOT NULL DEFAULT '', ADD comercio TINYINT UNSIGNED NOT NULL DEFAULT 1,
            ADD fronteras TINYINT UNSIGNED NOT NULL DEFAULT 0, ADD penal_ultima TEXT NULL");
    }
    if (!$db->field_exists('crimen', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD crimen DECIMAL(5,2) NOT NULL DEFAULT 0, ADD corrupcion DECIMAL(5,2) NOT NULL DEFAULT 0, ADD indice_precios DECIMAL(10,3) NOT NULL DEFAULT 100, ADD inflacion_ultima DECIMAL(6,3) NOT NULL DEFAULT 0");
    }
    if (!$db->field_exists('tributo_suspendido', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD tributo_suspendido TINYINT UNSIGNED NOT NULL DEFAULT 0");
    }
    if (!$db->field_exists('ilegales', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD ilegales DECIMAL(10,2) NOT NULL DEFAULT 0, ADD ilegales_ultima TEXT NULL");
    }
    if (!$db->field_exists('piramide', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD piramide TEXT NULL, ADD demografia TEXT NULL");
    }
    if ($db->table_exists('op_ciudad_felicidad') && !$db->field_exists('poblacion', 'op_ciudad_felicidad')) {
        $db->write_query("ALTER TABLE {$p}op_ciudad_felicidad ADD poblacion INT UNSIGNED NOT NULL DEFAULT 0 AFTER semana");
    }
    if (!$db->field_exists('edad_jubilacion', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD edad_jubilacion TINYINT UNSIGNED NOT NULL DEFAULT 65, ADD pension INT UNSIGNED NOT NULL DEFAULT 0, ADD politicas VARCHAR(200) NOT NULL DEFAULT ''");
    }
    if (!$db->field_exists('pob_bajas', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD pob_bajas INT UNSIGNED NOT NULL DEFAULT 0");
    }
    if (!$db->table_exists('op_ciudad_brotes')) {
        $db->write_query("CREATE TABLE {$p}op_ciudad_brotes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            isla_id INT UNSIGNED NOT NULL,
            clave VARCHAR(20) NOT NULL,
            severidad DECIMAL(5,2) NOT NULL DEFAULT 0,
            inicio INT UNSIGNED NOT NULL DEFAULT 0,
            fin INT UNSIGNED NOT NULL DEFAULT 0,
            origen VARCHAR(10) NOT NULL DEFAULT 'azar',
            muertes INT UNSIGNED NOT NULL DEFAULT 0,
            inmunes DECIMAL(5,2) NOT NULL DEFAULT 0,
            KEY isla_activos (isla_id, fin)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!$db->field_exists('inmunes', 'op_ciudad_brotes')) {
        $db->write_query("ALTER TABLE {$p}op_ciudad_brotes ADD inmunes DECIMAL(5,2) NOT NULL DEFAULT 0");
    }
    if (!$db->field_exists('afiliacion_base', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD afiliacion_base TEXT NULL");
    }
    if (!$db->table_exists('op_ciudad_eventos_af')) {
        $db->write_query("CREATE TABLE {$p}op_ciudad_eventos_af (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            isla_id INT UNSIGNED NOT NULL,
            motivo VARCHAR(150) NOT NULL,
            clase VARCHAR(10) NOT NULL DEFAULT 'todas',
            hacia VARCHAR(10) NOT NULL,
            puntos DECIMAL(5,2) NOT NULL DEFAULT 0,
            semanas TINYINT UNSIGNED NOT NULL DEFAULT 1,
            semanas_total TINYINT UNSIGNED NOT NULL DEFAULT 1,
            uid INT UNSIGNED NOT NULL DEFAULT 0,
            creado INT UNSIGNED NOT NULL DEFAULT 0,
            KEY isla_activos (isla_id, semanas)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!$db->field_exists('rebelion', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD rebelion DECIMAL(5,2) NOT NULL DEFAULT 0, ADD control VARCHAR(10) NOT NULL DEFAULT '', ADD control_desde INT UNSIGNED NOT NULL DEFAULT 0");
    }
    if (!$db->field_exists('durabilidad', 'op_ciudad_edificios')) {
        $db->write_query("ALTER TABLE {$p}op_ciudad_edificios ADD durabilidad DECIMAL(5,2) NOT NULL DEFAULT 100");
    }
    if (!$db->field_exists('presupuesto', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD presupuesto VARCHAR(300) NOT NULL DEFAULT ''");
    }
    if (!$db->field_exists('tesoro', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD tesoro BIGINT NOT NULL DEFAULT 0");
    }
    if (!$db->table_exists('op_ciudad_finanzas')) {
        $db->write_query("CREATE TABLE {$p}op_ciudad_finanzas (
            isla_id INT UNSIGNED NOT NULL,
            semana INT UNSIGNED NOT NULL,
            ingresos BIGINT NOT NULL DEFAULT 0,
            gastos BIGINT NOT NULL DEFAULT 0,
            saldo BIGINT NOT NULL DEFAULT 0,
            detalle TEXT NULL,
            PRIMARY KEY (isla_id, semana)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!$db->field_exists('tributo', 'op_ciudades')) {
        $db->write_query("ALTER TABLE {$p}op_ciudades ADD tributo TINYINT UNSIGNED NOT NULL DEFAULT 0");
    }
    if (!$db->table_exists('op_ciudad_eventos_fel')) {
        $db->write_query("CREATE TABLE {$p}op_ciudad_eventos_fel (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            isla_id INT UNSIGNED NOT NULL,
            motivo VARCHAR(150) NOT NULL,
            clase VARCHAR(10) NOT NULL DEFAULT 'todas',
            puntos DECIMAL(5,2) NOT NULL DEFAULT 0,
            semanas TINYINT UNSIGNED NOT NULL DEFAULT 1,
            semanas_total TINYINT UNSIGNED NOT NULL DEFAULT 1,
            uid INT UNSIGNED NOT NULL DEFAULT 0,
            creado INT UNSIGNED NOT NULL DEFAULT 0,
            KEY isla_activos (isla_id, semanas)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!$db->table_exists('op_ciudad_felicidad')) {
        $db->write_query("CREATE TABLE {$p}op_ciudad_felicidad (
            isla_id INT UNSIGNED NOT NULL,
            semana INT UNSIGNED NOT NULL,
            alta DECIMAL(5,1) NOT NULL DEFAULT 0,
            media DECIMAL(5,1) NOT NULL DEFAULT 0,
            baja DECIMAL(5,1) NOT NULL DEFAULT 0,
            total DECIMAL(5,1) NOT NULL DEFAULT 0,
            efectos TEXT NULL,
            PRIMARY KEY (isla_id, semana)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!$db->table_exists('op_ciudad_parcelas')) {
        $db->write_query("CREATE TABLE {$p}op_ciudad_parcelas (
            isla_id INT UNSIGNED NOT NULL,
            slot TINYINT UNSIGNED NOT NULL,
            x DECIMAL(5,2) NOT NULL DEFAULT 50,
            y DECIMAL(5,2) NOT NULL DEFAULT 50,
            PRIMARY KEY (isla_id, slot)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!$db->table_exists('op_ciudad_edificios')) {
        $db->write_query("CREATE TABLE {$p}op_ciudad_edificios (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            isla_id INT UNSIGNED NOT NULL,
            slot TINYINT UNSIGNED NOT NULL,
            tipo VARCHAR(30) NOT NULL,
            grado TINYINT UNSIGNED NOT NULL DEFAULT 0,
            obra_grado TINYINT UNSIGNED NOT NULL DEFAULT 0,
            obra_inicio INT UNSIGNED NOT NULL DEFAULT 0,
            obra_fin INT UNSIGNED NOT NULL DEFAULT 0,
            obra_coste INT UNSIGNED NOT NULL DEFAULT 0,
            obra_uid INT UNSIGNED NOT NULL DEFAULT 0,
            creado INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY isla_slot (isla_id, slot),
            UNIQUE KEY isla_tipo (isla_id, tipo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!$db->table_exists('op_ciudad_log')) {
        $db->write_query("CREATE TABLE {$p}op_ciudad_log (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            isla_id INT UNSIGNED NOT NULL,
            uid INT UNSIGNED NOT NULL DEFAULT 0,
            texto VARCHAR(255) NOT NULL,
            fecha INT UNSIGNED NOT NULL,
            KEY isla_fecha (isla_id, fecha)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

/**
 * Limpieza única: isla.php crea una fila vacía en op_islas al visitar cualquier fid, también
 * los que no son islas. Borra solo filas totalmente vacías de foros sin isla_rol=1.
 */
function ciudad_limpiar_islas_vacias()
{
    global $db;
    if (!$db->table_exists('op_islas')) return;
    $p = TABLE_PREFIX;
    $lore = $db->field_exists('lore', 'op_islas') ? " AND (i.lore IS NULL OR i.lore = '')" : '';
    $db->write_query("DELETE i FROM {$p}op_islas i
        LEFT JOIN {$p}forums f ON f.fid = i.isla_id
        WHERE (f.fid IS NULL OR f.isla_rol <> 1)
          AND i.nombre = '' AND i.gobierno = '' AND i.faccion = '' AND i.comercio = ''
          AND i.tamano = '' AND i.zonas = '' AND i.habitantes = '' AND i.facilities = ''{$lore}");
}

/** Foro-isla (isla_rol=1) o null. */
function ciudad_isla($isla_id)
{
    global $db;
    $isla_id = (int)$isla_id;
    if ($isla_id <= 0) return null;
    $f = $db->fetch_array($db->simple_select('forums', 'fid, name, isla_rol', "fid='$isla_id'", array('limit' => 1)));
    if (!$f || (int)$f['isla_rol'] !== 1) return null;
    return $f;
}

/** Tamaño 1-5 leído de la ficha de isla ("3/5: ...") o 0 si no está. */
function ciudad_tamano_ficha($isla_id)
{
    global $db;
    if (!$db->table_exists('op_islas')) return 0;
    $r = $db->fetch_array($db->simple_select('op_islas', 'tamano', "isla_id='" . (int)$isla_id . "'", array('limit' => 1)));
    if ($r && preg_match('/([1-5])\s*\/\s*5/', (string)$r['tamano'], $m)) return (int)$m[1];
    if ($r && preg_match('/^\s*([1-5])\b/', (string)$r['tamano'], $m)) return (int)$m[1];
    return 0;
}

/** Fila de op_ciudades (o valores por defecto si no existe). */
function ciudad_get($isla_id)
{
    global $db;
    $isla_id = (int)$isla_id;
    $c = $db->fetch_array($db->simple_select('op_ciudades', '*', "isla_id='$isla_id'", array('limit' => 1)));
    if (!$c) $c = array('isla_id' => $isla_id, 'owner_uid' => 0, 'desde' => 0, 'tamano' => 0, 'mapa' => '', 'pob_total' => 0, 'pob_clases' => '', 'afiliacion' => null, 'felicidad' => '', 'tributo' => 0, 'rec_prod' => '', 'rec_stock' => '', 'tesoro' => 0, 'presupuesto' => '', 'rebelion' => 0, 'control' => '', 'control_desde' => 0, 'afiliacion_base' => null, 'pob_bajas' => 0, 'edad_jubilacion' => 65, 'pension' => 0, 'politicas' => '', 'piramide' => null, 'demografia' => null, 'ilegales' => 0, 'ilegales_ultima' => null, 'tributo_suspendido' => 0, 'crimen' => 0, 'corrupcion' => 0, 'indice_precios' => 100, 'inflacion_ultima' => 0, 'presos' => 0, 'codigo_penal' => 1, 'condiciones' => 2, 'pol_interior' => '', 'comercio' => 1, 'fronteras' => 0, 'penal_ultima' => null, 'pol_inmigracion' => 1, 'pol_emigracion' => 0, 'pol_migracion' => '', 'arancel' => 0, 'socio' => 0, 'exporta' => '', 'educacion_nivel' => 1, 'formacion' => 35, 'cultura' => '', 'sanidad_nivel' => 1, 'sanidad_pol' => '', 'defensa_nivel' => 1, 'defensa_pol' => '', 'eco_modelo' => 1, 'eco_pol' => '', 'amb_postura' => 1, 'amb_pol' => '', 'contaminacion' => 0, 'ecosistema' => 100, 'viv_nivel' => 1, 'viv_pol' => '', 'precio_local' => 0, 'ultima_gestion' => 0, 'desafios' => '', 'pob_prod_ref' => 0, 'mundo' => '', 'terreno' => '');
    return ciudad_huella($c);
}

/** Inserta la fila si falta (para poder hacer UPDATE después). */
function ciudad_asegurar($isla_id)
{
    global $db;
    $isla_id = (int)$isla_id;
    $db->write_query("INSERT IGNORE INTO " . TABLE_PREFIX . "op_ciudades (isla_id) VALUES ('$isla_id')");
}

/** Tamaño efectivo: el forzado por staff o el de la ficha de isla. */
function ciudad_tamano($ciudad)
{
    $t = (int)$ciudad['tamano'];
    return $t >= 1 && $t <= 5 ? $t : ciudad_tamano_ficha($ciudad['isla_id']);
}

/** Mapas subidos en la ficha de isla (images/op/islas/{id}/). */
function ciudad_mapas($isla_id)
{
    $dir = MYBB_ROOT . 'images/op/islas/' . (int)$isla_id . '/';
    $out = array();
    if (is_dir($dir)) {
        foreach (scandir($dir) as $f) {
            if (preg_match('/^[\w\-. ()]+\.(jpe?g|png|gif|webp)$/i', $f)) $out[] = $f;
        }
    }
    sort($out);
    return $out;
}

function ciudad_mapa_url($ciudad, $mapas)
{
    $f = in_array($ciudad['mapa'], $mapas, true) ? $ciudad['mapa'] : ($mapas ? $mapas[0] : '');
    return $f === '' ? '' : '/images/op/islas/' . (int)$ciudad['isla_id'] . '/' . rawurlencode($f);
}

/**
 * La conexión a la base de datos es utf8 (3 bytes): los emojis de 4 bytes (🦠 🔥 …) llegarían como «?».
 * Se guardan como entidad numérica (&#129440;) y se descodifican al leer con ciudad_log_leer().
 */
function ciudad_log_guardar($texto)
{
    return preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', function ($m) { $u = unpack('N', mb_convert_encoding($m[0], 'UCS-4BE', 'UTF-8')); return '&#' . $u[1] . ';'; }, $texto);
}
function ciudad_log_leer($texto)
{
    return preg_replace_callback('/&#(\d{5,7});/', function ($m) { return html_entity_decode('&#' . (int)$m[1] . ';', ENT_QUOTES, 'UTF-8'); }, (string)$texto);
}

function ciudad_log($isla_id, $uid, $texto)
{
    global $db;
    $db->insert_query('op_ciudad_log', array(
        'isla_id' => (int)$isla_id,
        'uid'     => (int)$uid,
        'texto'   => $db->escape_string(ciudad_log_guardar(mb_substr($texto, 0, 230))),
        'fecha'   => TIME_NOW,
    ));
}

/** Cierra las obras vencidas de la isla. Atómico por fila: solo una petición la cierra. */
function ciudad_actualizar($isla_id)
{
    global $db;
    $isla_id = (int)$isla_id;
    $cat = ciudad_catalogo();
    $q = $db->simple_select('op_ciudad_edificios', 'id, tipo, obra_grado, obra_fin', "isla_id='$isla_id' AND obra_grado > 0 AND obra_fin <= " . TIME_NOW);
    while ($e = $db->fetch_array($q)) {
        $g = (int)$e['obra_grado'];
        $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudad_edificios
            SET grado = obra_grado, obra_grado = 0, obra_inicio = 0, obra_fin = 0, obra_coste = 0, obra_uid = 0, durabilidad = 100
            WHERE id = '" . (int)$e['id'] . "' AND obra_grado = '$g'");
        if ($db->affected_rows() > 0) {
            ciudad_cache_limpiar();
            $n = isset($cat[$e['tipo']]) ? $cat[$e['tipo']][0] : $e['tipo'];
            $db->insert_query('op_ciudad_log', array(
                'isla_id' => $isla_id, 'uid' => 0,
                'texto'   => $db->escape_string("Terminada la obra: $n alcanza el Grado $g."),
                'fecha'   => (int)$e['obra_fin'],
            ));
        }
    }
}

/** Edificios de la isla por slot. */
function ciudad_edificios($isla_id)
{
    $__mk = ciudad_memo_clave(array('edif', (int)$isla_id));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    global $db;
    $out = array();
    $q = $db->simple_select('op_ciudad_edificios', '*', "isla_id='" . (int)$isla_id . "'");
    while ($e = $db->fetch_array($q)) $out[(int)$e['slot']] = $e;
    return ciudad_memo_set($__mk, $out);
}

/** Posiciones de parcela; las que no tienen fila se reparten en óvalo. */
function ciudad_parcelas($isla_id, $n)
{
    global $db;
    $pos = array();
    $q = $db->simple_select('op_ciudad_parcelas', 'slot, x, y', "isla_id='" . (int)$isla_id . "'");
    while ($r = $db->fetch_array($q)) $pos[(int)$r['slot']] = array((float)$r['x'], (float)$r['y']);
    $out = array();
    for ($i = 0; $i < $n; $i++) {
        if (isset($pos[$i])) {
            $out[$i] = $pos[$i];
        } elseif ($i === 0) {
            $out[$i] = array(50.0, 50.0);
        } else {
            $a = -M_PI / 2 + 2 * M_PI * ($i - 1) / max(1, $n - 1);
            $out[$i] = array(round(50 + 30 * cos($a), 2), round(50 + 28 * sin($a), 2));
        }
    }
    return $out;
}

/** Cobra berries de la ficha principal solo si llega. true si se cobró. */
function ciudad_cobrar($uid, $coste)
{
    global $db;
    $uid = (int)$uid;
    $coste = (int)$coste;
    $db->write_query("UPDATE " . TABLE_PREFIX . "op_fichas SET berries = berries - $coste WHERE fid = '$uid' AND berries >= $coste");
    return $db->affected_rows() > 0;
}

function ciudad_devolver($uid, $cantidad)
{
    global $db;
    $cantidad = (int)$cantidad;
    if ($cantidad <= 0) return;
    $db->write_query("UPDATE " . TABLE_PREFIX . "op_fichas SET berries = berries + $cantidad WHERE fid = '" . (int)$uid . "'");
}

function ciudad_audit($uid, $texto)
{
    global $db, $mybb;
    if (!function_exists('log_audit')) return;
    log_audit((int)$uid, $db->escape_string($mybb->user['username']), 'Ciudades', $db->escape_string($texto));
}

/**
 * Asigna (o quita, con '' / '0') el gobernador de una isla. $quien = UID o nombre de usuario.
 * Devuelve '' si todo fue bien o el mensaje de error.
 */
function ciudad_asignar_gobernador($isla, $quien, $staff_uid)
{
    global $db;
    $isla_id = (int)$isla['fid'];
    $nuevo = 0;
    if ($quien !== '' && $quien !== '0') {
        if (ctype_digit($quien)) {
            $u = get_user((int)$quien);
        } else {
            $u = $db->fetch_array($db->simple_select('users', 'uid, username', "username='" . $db->escape_string($quien) . "'", array('limit' => 1)));
        }
        if (!$u || empty($u['uid'])) return 'No existe ese usuario';
        $nuevo = (int)$u['uid'];
        if (!$db->fetch_field($db->simple_select('op_fichas', 'fid', "fid='$nuevo'", array('limit' => 1)), 'fid')) return 'Ese usuario no tiene ficha';
    }
    $antes = (int)ciudad_get($isla_id)['owner_uid'];
    if ($antes === $nuevo) return '';
    $nombre_de = function ($u) {
        if (!$u) return '(nadie)';
        $f = banda_ficha_principal($u);
        return ($f && $f['nombre'] !== '' ? $f['nombre'] : '#' . $u) . " (uid $u)";
    };
    isla_registro($isla_id, 'ciudad', 'Gobernador', array(array('Gobernador', $nombre_de($antes), $nombre_de($nuevo))));
    ciudad_asegurar($isla_id);
    $upd = array('owner_uid' => $nuevo, 'desde' => $nuevo ? TIME_NOW : 0);
    if ($nuevo) { $upd['control'] = ''; $upd['control_desde'] = 0; $upd['rebelion'] = 0; }   // nuevo gobierno: fin del control rebelde
    $db->update_query('op_ciudades', $upd, "isla_id='$isla_id'");
    if ($nuevo) {
        $f = banda_ficha_principal($nuevo);
        ciudad_log($isla_id, $staff_uid, 'Nuevo gobernador: ' . ($f && $f['nombre'] !== '' ? $f['nombre'] : ('#' . $nuevo)) . '.');
    } else {
        ciudad_log($isla_id, $staff_uid, 'La isla se queda sin gobernador.');
    }
    ciudad_audit($staff_uid, "{$isla['name']} ($isla_id): gobernador $antes -> $nuevo");
    return '';
}

/** Estado completo para la página (JSON). */
function ciudad_estado($isla, $viewer)
{
    global $db;
    $isla_id = (int)$isla['fid'];
    ciudad_actualizar($isla_id);
    $c        = ciudad_get($isla_id);
    $tamano   = ciudad_tamano($c);
    $edif     = ciudad_edificios($isla_id);
    $n        = ciudad_parcelas_por_tamano($tamano);
    foreach ($edif as $s => $e) $n = max($n, $s + 1);
    $pos      = ciudad_parcelas($isla_id, $n);
    $mapas    = ciudad_mapas($isla_id);
    $es_staff = banda_es_staff($viewer);
    $owner    = (int)$c['owner_uid'];

    $parcelas = array();
    $obras = 0;
    for ($i = 0; $i < $n; $i++) {
        $e = isset($edif[$i]) ? $edif[$i] : null;
        if ($e && (int)$e['obra_grado'] > 0) $obras++;
        $parcelas[] = array(
            'slot' => $i, 'x' => $pos[$i][0], 'y' => $pos[$i][1],
            'edificio' => $e ? array(
                'tipo' => $e['tipo'], 'grado' => (int)$e['grado'], 'obra_grado' => (int)$e['obra_grado'],
                'obra_inicio' => (int)$e['obra_inicio'], 'obra_fin' => (int)$e['obra_fin'],
                'durabilidad' => ciudad_durabilidad($e), 'reparacion' => (int)round(ciudad_precio($c, ciudad_coste_reparacion($e)) * ciudad_factor_obras($c)),
            ) : null,
        );
    }

    $gob = null;
    if ($owner) {
        $f = banda_ficha_principal($owner);
        $u = get_user($owner);
        $gob = array(
            'uid' => $owner,
            'nombre' => $f && $f['nombre'] !== '' ? $f['nombre'] : ($u ? $u['username'] : ('#' . $owner)),
            'avatar' => $f && $f['avatar1'] !== '' ? $f['avatar1'] : '/images/op/uploads/AvatarBiografia_One_Piece_Gaiden_Foro_Rol.png',
            'faccion' => banda_faccion_label($f ? $f['faccion'] : ''),
            'link' => '/op/personaje.php?uid=' . $owner,
            'desde' => (int)$c['desde'],
        );
    }

    $berries = null;
    if ($viewer && $viewer === $owner) {
        $r = $db->fetch_array($db->simple_select('op_fichas', 'berries', "fid='$viewer'", array('limit' => 1)));
        $berries = $r ? (int)$r['berries'] : 0;
    }

    $cat = array();
    foreach (ciudad_catalogo() as $k => $b) {
        $gr = array();
        foreach ($b[4] as $i => $g) $gr[] = array('coste' => (int)round(ciudad_precio($c, $g[0]) * ciudad_factor_obras($c)), 'efecto' => $g[1], 'dias' => ciudad_dias_grado($i + 1));
        $cat[$k] = array('nombre' => $b[0], 'grupo' => $b[1], 'icono' => $b[2], 'desc' => $b[3], 'grados' => $gr);
    }

    $log = array();
    $q = $db->simple_select('op_ciudad_log', 'texto, fecha', "isla_id='$isla_id'", array('order_by' => 'fecha DESC, id', 'order_dir' => 'DESC', 'limit' => 30));
    while ($r = $db->fetch_array($q)) $log[] = array('texto' => ciudad_log_leer($r['texto']), 'fecha' => my_date('relative', $r['fecha']));

    $registro = array();
    if ($es_staff) {
        foreach (isla_registro_lista($isla_id) as $r) {
            $r['fecha_txt'] = my_date('normal', $r['fecha']);
            $registro[] = $r;
        }
        $nombres = array();
        $q = $db->query("SELECT l.texto, l.fecha, l.uid, u.username FROM " . TABLE_PREFIX . "op_ciudad_log l
            LEFT JOIN " . TABLE_PREFIX . "users u ON u.uid = l.uid
            WHERE l.isla_id = '$isla_id' ORDER BY l.fecha DESC, l.id DESC LIMIT 150");
        while ($r = $db->fetch_array($q)) {
            $registro[] = array('fecha' => (int)$r['fecha'], 'fecha_txt' => my_date('normal', $r['fecha']), 'uid' => (int)$r['uid'],
                'quien' => (int)$r['uid'] ? (string)$r['username'] : 'Sistema', 'origen' => 'obras', 'accion' => ciudad_log_leer($r['texto']), 'cambios' => array(), 'nota' => '');
        }
        usort($registro, function ($a, $b) { return $b['fecha'] - $a['fecha']; });
        $registro = array_slice($registro, 0, 200);
    }

    $estado = array(
        'registro' => $registro,
        'isla' => array(
            'id' => $isla_id, 'nombre' => $isla['name'], 'tamano' => $tamano,
            'tamano_forzado' => (int)$c['tamano'], 'tamano_ficha' => ciudad_tamano_ficha($isla_id),
            'parcelas' => ciudad_parcelas_por_tamano($tamano),
            'mapa' => ciudad_mapa_url($c, $mapas), 'mapa_elegido' => (string)$c['mapa'],
            'mapas' => $es_staff ? $mapas : array(),
        ),
        'gobernador' => $gob,
        'desafios' => ciudad_desafios_estado($c),
        'terreno' => ciudad_terreno_estado($isla_id, $c, $es_staff),
        'mundo' => ($pob_m = ciudad_poblacion($c, $tamano)) && $pob_m['total'] && ciudad_rec_activos($c) ? ciudad_mundo_estado($isla_id, $c, $pob_m) : null,
        'aporte' => $viewer > 0 && ($viewer === $owner || $es_staff) && ciudad_rec_activos($c) ? ciudad_aporte_calculo($isla_id, $c, 0) : null,
        'puede_construir' => $viewer > 0 && $viewer === $owner,
        'es_staff' => $es_staff,
        'berries' => $berries,
        'ahora' => TIME_NOW,
        'obras' => $obras,
        'poblacion' => ($pob_estado = ciudad_poblacion($c, $tamano)),
        'felicidad' => ciudad_felicidad_estado($c, $pob_estado),
        'rebelion' => $pob_estado['total'] && ciudad_rec_activos($c) ? ciudad_rebelion_estado($isla_id, $c, $pob_estado) : null,
        'af_prevision' => ciudad_af_prevision($isla_id, $c, $pob_estado),
        'salud' => $pob_estado['total'] && ciudad_rec_activos($c) ? ciudad_brotes_estado($isla_id, $c, $pob_estado) : null,
        'demografia' => $pob_estado['total'] ? ciudad_demografia_estado($isla_id, $c, $pob_estado) : null,
        'siniestralidad' => $pob_estado['total'] && ciudad_rec_activos($c) ? ciudad_siniestralidad($isla_id, $c, $pob_estado) : null,
        'ilegales' => $pob_estado['total'] && ciudad_rec_activos($c) ? ciudad_ilegales_estado($isla_id, $c, $pob_estado, $es_staff) : null,
        'economia' => $pob_estado['total'] && ciudad_rec_activos($c) ? ciudad_economia_estado($isla_id, $c, $pob_estado) : null,
        'gobierno' => $pob_estado['total'] && ciudad_rec_activos($c) ? ciudad_gobierno_estado($isla_id, $c, $pob_estado) : null,
        'cultura' => $pob_estado['total'] && ciudad_rec_activos($c) ? ciudad_cultura_estado($isla_id, $c, $pob_estado) : null,
        'sanidad' => $pob_estado['total'] && ciudad_rec_activos($c) ? ciudad_sanidad_estado($isla_id, $c, $pob_estado) : null,
        'defensa' => $pob_estado['total'] && ciudad_rec_activos($c) ? ciudad_defensa_estado($isla_id, $c, $pob_estado) : null,
        'eco_politica' => $pob_estado['total'] && ciudad_rec_activos($c) ? ciudad_eco_pol_estado($isla_id, $c, $pob_estado) : null,
        'ambiente' => $pob_estado['total'] && ciudad_rec_activos($c) ? ciudad_ambiente_estado($isla_id, $c, $pob_estado) : null,
        'vivienda' => $pob_estado['total'] && ciudad_rec_activos($c) ? ciudad_vivienda_estado($isla_id, $c, $pob_estado) : null,
        'locales' => ciudad_locales_estado($isla_id, $c, $viewer),
        'politicas' => array_map(function ($p) { return array('nombre' => $p[0], 'desc' => $p[1], 'felicidad' => $p[3]); }, ciudad_politicas()),
        'jubilacion' => array('min' => CIUDAD_JUB_MIN, 'max' => CIUDAD_JUB_MAX, 'defecto' => CIUDAD_JUB_DEFECTO, 'felicidad' => CIUDAD_JUB_FELICIDAD, 'pension_ref' => CIUDAD_PENSION_REF),
        'af_eventos' => array_map(function ($e) { return array('id' => (int)$e['id'], 'motivo' => $e['motivo'], 'clase' => $e['clase'], 'hacia' => $e['hacia'],
            'puntos' => (float)$e['puntos'], 'semanas' => (int)$e['semanas'], 'semanas_total' => (int)$e['semanas_total']); }, ciudad_af_eventos($isla_id)),
        'control' => (string)$c['control'] !== '' && !(int)$c['owner_uid'] ? array(
            'afiliacion' => $c['control'], 'nombre' => array_key_exists($c['control'], ciudad_afiliaciones()) ? ciudad_afiliaciones()[$c['control']][0] : 'el pueblo',
            'desde' => my_date(ciudad_formato_fecha(), (int)$c['control_desde'])) : null,
        'recursos' => $pob_estado['total'] && ciudad_rec_activos($c) ? ciudad_rec_estado($isla_id, $c, $pob_estado) : null,
        'finanzas' => $pob_estado['total'] && ciudad_rec_activos($c)
            ? array_merge(ciudad_fin_estado($isla_id, $c, $pob_estado), array(
                'historial' => ciudad_fin_historial($isla_id),
                'partidas' => array_map(function ($p) { return array('nombre' => $p[0], 'icono' => $p[1], 'desc' => $p[2], 'max' => $p[3]); }, ciudad_pres_partidas()),
                'ref' => CIUDAD_PRES_REF, 'obras_max' => CIUDAD_PRES_OBRAS_MAX,
                'reb_seguridad' => CIUDAD_REB_SEGURIDAD, 'obras_repara' => CIUDAD_DUR_OBRAS_REPARA, 'desgaste' => CIUDAD_DUR_DESGASTE,
            ))
            : null,
        'afiliaciones' => array_map(function ($a) { return array('nombre' => $a[0], 'color' => $a[1]); }, ciudad_afiliaciones()),
        'max_obras' => CIUDAD_MAX_OBRAS,
        'catalogo' => $cat,
        'parcelas' => $parcelas,
        'log' => $log,
    );
    // Sin ser staff, la población no censada solo se conoce por estimación: se quitan los datos que la delatan
    if (!$es_staff) {
        $est = isset($estado['ilegales']['estimacion']) ? $estado['ilegales']['estimacion'] : 0;
        $estado['poblacion']['ilegales'] = $est;
        if ($estado['poblacion']['capacidad'] > 0) {
            $estado['poblacion']['ocupacion'] = round(($estado['poblacion']['total'] + $est) / $estado['poblacion']['capacidad'], 4);
        }
        if (isset($estado['recursos']['trabajo'])) {
            unset($estado['recursos']['trabajo']['empleo_negro'], $estado['recursos']['trabajo']['cuota_negra']);
        }
    }
    return $estado;
}
