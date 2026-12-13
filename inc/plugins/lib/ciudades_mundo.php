<?php
/**
 * El mundo alrededor de la isla (2026-12-10): estaciones y desastres, conservación de los almacenes,
 * bandera protectora, consejeros, contrabando, islas vecinas y turismo.
 *
 * Todo el estado y las decisiones del gobernador viven en op_ciudades.mundo (JSON). Las funciones que
 * leen el resto de la isla durante los cálculos de la semana (recursos, finanzas, felicidad...) solo
 * usan columnas guardadas, edificios y brotes: nunca ciudad_rec_estado() ni ciudad_fin_estado(),
 * para no crear bucles. Lo que depende de esos cálculos (presión del contrabando, lealtad...) se
 * calcula al cerrar la semana y se guarda.
 *
 * Principio de diseño: nada de esto se «resuelve» del todo. Cada herramienta (bandera, turismo,
 * mirar hacia otro lado, consejeros) da algo a cambio de un precio continuo.
 */

if (!defined('IN_MYBB')) die('Direct initialization of this file is not allowed.');

// ─── Estado ─────────────────────────────────────────────────────────────────

function ciudad_mundo($c)
{
    $m = isset($c['mundo']) && $c['mundo'] !== '' && $c['mundo'] !== null ? json_decode($c['mundo'], true) : null;
    if (!is_array($m)) $m = array();
    $m += array('owner' => 0, 'desastre' => null, 'efectos' => array(), 'conservacion' => 0, 'bandera' => 0, 'represalia' => null,
        'consejeros' => array(), 'candidatos' => array(), 'cand_sem' => 0, 'contrabando' => 0, 'presion' => 0, 'postura_cb' => 0,
        'turismo' => 1, 'podrido' => array(), 'estacion_log' => -1);
    if (!is_array($m['consejeros'])) $m['consejeros'] = array();
    if (!is_array($m['efectos'])) $m['efectos'] = array();
    return $m;
}

function ciudad_mundo_guardar($isla_id, $m)
{
    global $db;
    ciudad_asegurar($isla_id);
    $db->update_query('op_ciudades', array('mundo' => $db->escape_string(json_encode($m, JSON_UNESCAPED_UNICODE))), "isla_id='" . (int)$isla_id . "'");
    ciudad_cache_limpiar();
}

/** Un efecto temporal (felicidad por clase y rebelión durante unas semanas). */
function ciudad_mundo_efecto(&$m, $texto, $fel, $reb, $semanas, $clase = 'todas')
{
    $m['efectos'][] = array('texto' => $texto, 'clase' => $clase, 'fel' => round($fel, 2), 'reb' => round($reb, 2), 'semanas' => (int)$semanas);
}

// ─── 1. Estaciones y desastres ──────────────────────────────────────────────
//
// Un año de la isla son CIUDAD_SEMANAS_ANO semanas reales (4): cada semana es una estación.
// Las estaciones cambian la producción y el consumo (de media, el año sale parecido; lo que
// cambia es que hay que guardar en otoño para pasar el invierno) y traen sus desastres.

function ciudad_estaciones()
{
    // [nombre, icono, producción ×, consumo ×, pudrición ×, turismo ×, desastres: clave => % por semana]
    return array(
        0 => array('Primavera', '🌸', array('comida' => 1.05, 'grano' => 1.1, 'hierbas' => 1.2), array(), 1, 1.1,
            array('sequia' => 1, 'inundacion' => 3, 'corrimiento' => 1, 'terremoto' => 0.6, 'maremoto' => 0.4, 'incendio' => 0.5, 'erupcion' => 0.3, 'rey_marino' => 0.8)),
        1 => array('Verano', '☀️', array('agua' => 0.8), array('agua' => 1.15), 1.5, 1.5,
            array('sequia' => 6, 'huracan' => 1, 'calma' => 2, 'terremoto' => 0.6, 'maremoto' => 0.4, 'incendio' => 3, 'erupcion' => 0.3, 'rey_marino' => 1)),
        2 => array('Otoño', '🍂', array('comida' => 1.15, 'grano' => 1.3, 'fibras' => 1.1), array(), 1, 0.9,
            array('sequia' => 1, 'huracan' => 4, 'inundacion' => 2, 'niebla' => 2, 'corrimiento' => 1, 'terremoto' => 0.6, 'maremoto' => 0.4, 'incendio' => 1, 'erupcion' => 0.3, 'rey_marino' => 0.8)),
        3 => array('Invierno', '❄️', array('comida' => 0.75, 'grano' => 0.6, 'hierbas' => 0.6), array('madera' => 1.4, 'medicinas' => 1.15), 0.5, 0.5,
            array('huracan' => 4, 'helada' => 4, 'niebla' => 2, 'corrimiento' => 1, 'terremoto' => 0.6, 'maremoto' => 0.4, 'incendio' => 0.5, 'erupcion' => 0.3, 'rey_marino' => 0.5)),
    );
}

/** Estación de la semana en curso (0-3). */
function ciudad_estacion_idx($ts = 0)
{
    $s = ciudad_inicio_semana($ts ?: ciudad_ahora());
    return (int)(floor($s / 604800) % CIUDAD_SEMANAS_ANO) % 4;
}

/**
 * Desastres: clave => [nombre, icono, texto, semanas [min, max] (0 = instantáneo), efectos].
 * efectos: prod/consumo (mientras dura), impuestos ×, dano [edificios (0 = todos), min %, max %],
 * muertos [min ‰, max ‰ de la población], stock [recurso => fracción que se pierde], fel (todas, por
 * semana durante 3 semanas), resp (partida del presupuesto que alivia el malestar, como las coyunturas).
 */
function ciudad_desastres()
{
    return array(
        'sequia'    => array('Sequía', '🏜️', 'No llueve: los pozos se secan y los campos se agostan.', array(3, 5),
            array('prod' => array('agua' => 0.5, 'grano' => 0.6, 'comida' => 0.8), 'consumo' => array('agua' => 1.1), 'fel' => -0.5, 'resp' => array('ayudas', 20))),
        'huracan'   => array('Huracán', '🌀', 'Vientos huracanados arrancan tejados y hunden barcos en el puerto.', array(2, 2),
            array('impuestos' => 0.9, 'dano' => array(3, 15, 35), 'muertos' => array(0.5, 2), 'fel' => -0.8, 'resp' => array('obras', 20))),
        'terremoto' => array('Terremoto', '🏚️', 'La tierra tiembla: casas derrumbadas y calles abiertas en canal.', array(2, 2),
            array('impuestos' => 0.85, 'dano' => array(0, 10, 30), 'muertos' => array(3, 10), 'fel' => -1.2, 'resp' => array('obras', 25))),
        'maremoto'  => array('Maremoto', '🌊', 'Una ola gigante barre la costa y los almacenes del puerto.', array(0, 0),
            array('dano' => array(2, 30, 50), 'muertos' => array(2, 8), 'stock' => array('comida' => 0.5, 'grano' => 0.5, 'madera' => 0.5, 'agua' => 0.3), 'fel' => -1, 'resp' => array('ayudas', 20))),
        'incendio'  => array('Gran incendio', '🔥', 'Un incendio se extiende por los barrios de madera.', array(0, 0),
            array('dano' => array(1, 40, 70), 'muertos' => array(0.2, 1), 'stock' => array('madera' => 0.4), 'fel' => -0.6, 'resp' => array('obras', 15))),
        'helada'    => array('Gran helada', '🧊', 'Un frío como no se recordaba: se hielan los cultivos y la gente quema lo que tiene.', array(2, 3),
            array('prod' => array('comida' => 0.6, 'grano' => 0.5), 'consumo' => array('madera' => 1.5, 'medicinas' => 1.3, 'ropa' => 1.4), 'fel' => -0.7, 'resp' => array('ayudas', 20))),
        // Ampliación (2026-12-10)
        'inundacion' => array('Inundaciones', '🌧️', 'Los ríos se desbordan y el agua entra en casas, campos y almacenes.', array(2, 2),
            array('prod' => array('grano' => 0.7, 'comida' => 0.85), 'dano' => array(2, 15, 30), 'muertos' => array(0.5, 2), 'stock' => array('comida' => 0.3, 'grano' => 0.3, 'sal' => 0.5), 'fel' => -0.7, 'resp' => array('obras', 20))),
        'erupcion'   => array('Erupción volcánica', '🌋', 'El volcán despierta: lava, temblores y una lluvia de ceniza que cubre los campos.', array(3, 4),
            array('prod' => array('comida' => 0.6, 'grano' => 0.5, 'hierbas' => 0.6), 'impuestos' => 0.85, 'dano' => array(0, 15, 40), 'muertos' => array(2, 6), 'fel' => -1.5, 'resp' => array('ayudas', 25))),
        'niebla'     => array('Niebla perpetua', '🌫️', 'Una niebla espesa cubre el mar: los barcos no encuentran el puerto.', array(2, 3),
            array('impuestos' => 0.9, 'fel' => -0.3)),
        'calma'      => array('Calma chicha', '⛵', 'Ni una brizna de viento: los veleros mercantes se quedan varados en alta mar.', array(2, 2),
            array('impuestos' => 0.85, 'consumo' => array('agua' => 1.1), 'fel' => -0.3)),
        'corrimiento' => array('Desprendimiento de tierras', '⛰️', 'Media ladera se viene abajo sobre los barrios del monte.', array(0, 0),
            array('dano' => array(1, 30, 60), 'muertos' => array(0.2, 1), 'fel' => -0.5, 'resp' => array('obras', 15))),
        'rey_marino' => array('Ataque de un Rey Marino', '🐉', 'Un monstruo marino gigantesco embiste el puerto y hunde los barcos amarrados.', array(2, 2),
            array('impuestos' => 0.9, 'dano' => array(2, 20, 40), 'muertos' => array(0.3, 1), 'fel' => -0.8, 'resp' => array('seguridad', 20))),
    );
}

/** Mitigación de los daños de un desastre (0-0,7): obras públicas, Base General y fortificaciones. */
function ciudad_desastre_mitigacion($isla_id, $c, $clave)
{
    $f = 0;
    $base = 0;
    foreach (ciudad_edificios($isla_id) as $e) if ($e['tipo'] === 'base' && ciudad_edificio_activo($e)) $base = (int)$e['grado'];
    $f += 0.06 * $base;
    $rep = ciudad_pres_reparto($c);
    $f += 0.01 * min(25, (int)$rep['obras']);
    if (in_array($clave, array('maremoto', 'huracan', 'rey_marino'), true) && ciudad_defensa($c)['medidas']['fortificaciones']) $f += 0.2;
    if ($clave === 'rey_marino' && ciudad_defensa($c)['medidas']['patrullas']) $f += 0.15;
    if ($clave === 'incendio') foreach (ciudad_edificios($isla_id) as $e) if ($e['tipo'] === 'guardia' && ciudad_edificio_activo($e)) $f += 0.04 * (int)$e['grado'];
    return min(0.7, $f);
}

// ─── 2. Conservación de los almacenes ───────────────────────────────────────

/** % del almacén que se pierde cada semana (antes de la estación y la conservación). */
function ciudad_pudricion_base() { return array('comida' => 12, 'agua' => 4, 'medicinas' => 4, 'grano' => 8, 'hierbas' => 10, 'madera' => 1, 'especias' => 2, 'cafe' => 2, 'tabaco' => 1, 'ropa' => 1); }

/** Conservación: nivel => [nombre, descripción, pérdidas ×, coste por habitante y semana, sal por 1.000 habitantes y semana]. */
function ciudad_conservacion_opciones()
{
    return array(
        0 => array('Sin cuidados', 'Lo que no se usa se pudre, se evapora o se lo comen las ratas.', 1, 0, 0),
        1 => array('Graneros y salazones', 'Graneros ventilados, salazón y ahumado: se pierde la mitad (si hay sal).', 0.5, 1, 1),
        2 => array('Almacenes de hielo', 'Bodegas frías y cisternas selladas: se pierde una cuarta parte (algo de sal).', 0.25, 3, 0.3),
    );
}

/** Sal que piden los almacenes esta semana. */
function ciudad_sal_necesaria($c, $pob_total)
{
    $o = ciudad_conservacion_opciones()[max(0, min(2, (int)ciudad_mundo($c)['conservacion']))];
    return (int)ceil($pob_total / 1000 * $o[4]);
}

/** Fracción que se pierde esta semana de cada recurso. */
function ciudad_pudricion($isla_id, $c)
{
    $m = ciudad_mundo($c);
    $cons = ciudad_conservacion_opciones()[max(0, min(2, (int)$m['conservacion']))][2];
    $cons = 1 - (1 - $cons) * max(0, min(1, (float)($m['sal_cob'] ?? 1)));   // sin sal, los almacenes conservan menos
    $est = ciudad_estaciones()[ciudad_estacion_idx()][4];
    $int = ciudad_consejero_hab($c, 'intendente');
    $out = array();
    foreach (ciudad_pudricion_base() as $k => $pct) $out[$k] = round($pct / 100 * $cons * $est * (1 - 0.08 * $int), 4);
    return $out;
}

// ─── 3. Bandera protectora ──────────────────────────────────────────────────
//
// Sin bandera, los piratas saquean de vez en cuando (más cuanto más rica es la isla); la defensa
// decide si se les rechaza. Con bandera no viene nadie, pero se paga cada semana, la Marina hace
// inspecciones (multas) y a la clase alta le asusta. Dejar de pagar sale caro: represalia.

define('CIUDAD_SAQUEO_PROB', 3);           // % por semana sin bandera
define('CIUDAD_SAQUEO_RIQUEZA', 4);        // puntos de % más por cada punto de riqueza

/** Banderas: nivel => [nombre, descripción, % de los ingresos brutos, inspección de la Marina %/sem., felicidad alta, castigo de la represalia (defensa −)]. */
function ciudad_banderas()
{
    return array(
        0 => array('Sin bandera', 'La isla se defiende sola: de vez en cuando llegan piratas a saquearla.', 0, 0, 0, 0),
        1 => array('Bandera de una banda local', 'Una banda de la zona «protege» la isla: los piratas pequeños no se acercan.', 0.06, 5, -0.3, 20),
        2 => array('Bandera de un Emperador del mar', 'Ondea la bandera de uno de los grandes piratas: nadie se atreve a tocar la isla.', 0.15, 9, -0.6, 40),
    );
}

// ─── 4. Consejeros ──────────────────────────────────────────────────────────

/** Puestos: clave => [nombre, icono, efecto por punto de habilidad (texto)]. */
function ciudad_consejeros_puestos()
{
    return array(
        'tesorero'   => array('Tesorero', '💼', 'Impuestos +2,5% por punto de habilidad.'),
        'capitan'    => array('Capitán de la guardia', '⚔️', 'Crimen −0,4/sem. y rebelión −0,3/sem. por punto; +3% de defensa ante saqueos.'),
        'medico'     => array('Médico mayor', '🩺', 'Riesgo de epidemia −0,4 puntos y consumo de medicinas −4% por punto.'),
        'intendente' => array('Intendente del puerto', '⚓', 'Pérdidas en el almacén −8% y contrabando −1,5/sem. por punto.'),
    );
}

/** Rasgos (ocultos hasta 4 semanas en el puesto): clave => [nombre, descripción]. */
function ciudad_consejeros_rasgos()
{
    return array(
        'leal'      => array('Leal', 'Su lealtad aguanta más.'),
        'ambicioso' => array('Ambicioso', 'Más capaz, pero quiere más: su lealtad cae cada semana.'),
        'corrupto'  => array('Corrupto', 'Desvía dinero (corrupción +0,4/sem.) y traiciona antes.'),
        'honrado'   => array('Honrado', 'Da ejemplo: corrupción −0,2/sem.'),
    );
}

define('CIUDAD_CONSEJERO_SUELDO', 3);      // berries por habitante, semana y punto de habilidad (con inflación)

function ciudad_consejero_nombre()
{
    $n = array('Bartolo', 'Cornelia', 'Ezequiel', 'Fermina', 'Gaspar', 'Hortensia', 'Isidro', 'Jacinta', 'Leandro', 'Matilde', 'Nicasio', 'Olegaria',
        'Pancracio', 'Quiteria', 'Remigio', 'Sinforosa', 'Tadeo', 'Úrsula', 'Valeriano', 'Ximena', 'Abundio', 'Brígida', 'Casimiro', 'Dorotea');
    $a = array('Barbanegra', 'del Puerto', 'Salitre', 'Mandíbula', 'Tres Anclas', 'el Tuerto', 'Garfio', 'de la Niebla', 'Brea', 'Cuerdafloja',
        'Remolino', 'Pólvora', 'Marejada', 'el Sabio', 'Coral', 'Medialuna');
    return $n[mt_rand(0, count($n) - 1)] . ' ' . $a[mt_rand(0, count($a) - 1)];
}

function ciudad_consejero_generar()
{
    $r = mt_rand(1, 100);
    $hab = $r <= 15 ? 1 : ($r <= 45 ? 2 : ($r <= 75 ? 3 : ($r <= 93 ? 4 : 5)));
    $rasgos = array_keys(ciudad_consejeros_rasgos());
    $rasgo = $rasgos[mt_rand(0, count($rasgos) - 1)];
    if ($rasgo === 'ambicioso') $hab = min(5, $hab + 1);
    return array('nombre' => ciudad_consejero_nombre(), 'hab' => $hab, 'rasgo' => $rasgo, 'lealtad' => mt_rand(45, 75), 'semanas' => 0);
}

/** Habilidad del consejero de un puesto (0 si está vacío). */
function ciudad_consejero_hab($c, $puesto)
{
    $m = ciudad_mundo($c);
    return isset($m['consejeros'][$puesto]) ? (int)$m['consejeros'][$puesto]['hab'] : 0;
}

// ─── 5. Contrabando ─────────────────────────────────────────────────────────

/** Posturas: nivel => [nombre, descripción, objetivo × (de la presión), suministro ×, coste por habitante]. */
function ciudad_contrabando_posturas()
{
    return array(
        0 => array('Tolerarlo', 'Ni se persigue ni se cobra: el contrabando crece con la presión.', 1, 0.6, 0),
        1 => array('Perseguirlo', 'Redadas y registros: el contrabando baja, pero llega menos mercancía, cuesta dinero y la clase baja lo sufre.', 0.4, 0.2, 1.5),
        2 => array('Mirar hacia otro lado', 'A cambio de mordidas: el tesoro cobra algo, pero la corrupción se dispara.', 1.2, 0.6, 0),
    );
}

// ─── 6. Turismo ─────────────────────────────────────────────────────────────

/** Niveles: [nombre, descripción, visitantes ×, coste por habitante]. */
function ciudad_turismo_opciones()
{
    return array(
        0 => array('Cerrada al turismo', 'No se admiten visitantes.', 0, 0),
        1 => array('Turismo discreto', 'Llegan algunos viajeros sin que nadie los busque.', 1, 0),
        2 => array('Promoción turística', 'Carteles en otros puertos y guías en el muelle.', 2.5, 1.5),
        3 => array('Destino de lujo', 'Hoteles, casinos y fiestas para los ricos de todos los mares.', 4, 4),
    );
}
define('CIUDAD_TURISTA_GASTO', 800);       // berries que deja cada visitante por semana (con inflación)

/** Visitantes de la semana y sus factores (puro, sin recursos ni finanzas). */
function ciudad_turismo($isla_id, $c, $pob_total)
{
    $__mk = ciudad_memo_clave(array('tur', (int)$isla_id, $c, (int)$pob_total));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    $m = ciudad_mundo($c);
    $niv = max(0, min(3, (int)$m['turismo']));
    $op = ciudad_turismo_opciones()[$niv];
    $f = array();
    $est = ciudad_estaciones()[ciudad_estacion_idx()];
    $f[$est[0]] = $est[5];
    $ter_t = ciudad_terreno($c);
    if ($ter_t['definido'] && abs($ter_t['turismo'] - 1) >= 0.005) $f['Paisaje (' . mb_strtolower(ciudad_biomas()[$ter_t['bioma']][0]) . ')'] = $ter_t['turismo'];
    $cul = array_sum(ciudad_cultura($c));
    if ($cul) $f['Cultura (' . $cul . ' programas)'] = 1 + 0.15 * $cul;
    foreach (ciudad_edificios($isla_id) as $e) if ($e['tipo'] === 'posadas' && ciudad_edificio_activo($e)) $f['Posadas (G' . (int)$e['grado'] . ')'] = 1 + 0.1 * (int)$e['grado'];
    $eco = ciudad_economia($c);
    if ($eco['crimen'] >= 1) $f['Crimen'] = round(1 - $eco['crimen'] / 100, 3);
    if ((float)$c['rebelion'] >= 1) $f['Rebelión'] = round(1 - (float)$c['rebelion'] / 100, 3);
    $ecos = isset($c['ecosistema']) ? (float)$c['ecosistema'] : 100;
    if ($ecos < 100) $f['Naturaleza dañada'] = round(0.5 + 0.5 * $ecos / 100, 3);
    foreach (ciudad_brotes($isla_id) as $b) { $cat = ciudad_brotes_catalogo(); if (isset($cat[$b['clave']]) && $cat[$b['clave']][1] === 'enfermedad') { $f['Epidemia'] = 0.3; break; } }
    if (!empty($m['desastre'])) $f['Desastre en curso'] = 0.5;
    if (!empty($m['represalia'])) $f['Amenaza pirata'] = 0.6;
    $a = 0.01 * $op[2];
    foreach ($f as $v) $a *= $v;
    $vis = (int)round($pob_total * $a);
    return ciudad_memo_set($__mk, array('nivel' => $niv, 'visitantes' => $vis, 'factores' => $f, 'gasto' => CIUDAD_TURISTA_GASTO));
}

// ─── 7. Islas vecinas ───────────────────────────────────────────────────────
//
// Vecinas = islas de rol del mismo mar (mismo foro padre) con gobernador. Lo que les pasa se nota:
// las prósperas traen comercio, las que están en crisis lo cortan, sus epidemias viajan en los
// barcos y, cuando una se subleva o cae, llegan refugiados.

function ciudad_vecinas($isla_id)
{
    global $db;
    static $cache = array();
    $isla_id = (int)$isla_id;
    if (isset($cache[$isla_id])) return $cache[$isla_id];
    $out = array();
    $f = $db->fetch_array($db->simple_select('forums', 'pid', "fid='$isla_id'", array('limit' => 1)));
    if ($f && (int)$f['pid'] > 0) {
        $p = TABLE_PREFIX;
        $q = $db->query("SELECT f.fid, f.name, c.rebelion, c.tesoro, c.control, c.owner_uid,
                (SELECT COUNT(*) FROM {$p}op_ciudad_brotes b WHERE b.isla_id = c.isla_id AND b.fin = 0) AS brotes
            FROM {$p}forums f INNER JOIN {$p}op_ciudades c ON c.isla_id = f.fid
            WHERE f.pid = '" . (int)$f['pid'] . "' AND f.isla_rol = 1 AND f.fid <> '$isla_id' AND (c.owner_uid > 0 OR c.control <> '')");
        while ($r = $db->fetch_array($q)) {
            $reb = (float)$r['rebelion'];
            $caida = (string)$r['control'] !== '' && !(int)$r['owner_uid'];
            $estado = $caida || $reb >= CIUDAD_REB_SUBLEVACION ? 'caida' : (($reb >= 35 || (int)$r['tesoro'] < 0) ? 'crisis' : ($reb < 10 && (int)$r['tesoro'] > 0 ? 'prospera' : 'normal'));
            $out[] = array('id' => (int)$r['fid'], 'nombre' => $r['name'], 'estado' => $estado, 'brotes' => (int)$r['brotes']);
        }
    }
    return $cache[$isla_id] = $out;
}

/** Efectos de las vecinas: impuestos ×, riesgo de epidemia (puntos de probabilidad) y refugiados (fracción de la población). */
function ciudad_vecinas_efectos($isla_id, $c)
{
    $v = ciudad_vecinas($isla_id);
    $n = array('prospera' => 0, 'crisis' => 0, 'caida' => 0);
    $br = 0;
    foreach ($v as $x) { if (isset($n[$x['estado']])) $n[$x['estado']]++; if ($x['brotes'] > 0) $br++; }
    $imp = 1 + min(0.08, 0.02 * $n['prospera']) - min(0.12, 0.03 * ($n['crisis'] + $n['caida']));
    $tur = max(0, min(3, (int)ciudad_mundo($c)['turismo']));
    return array('n' => $n, 'impuestos' => round($imp, 3), 'riesgo_enf' => round(0.008 * $br * (1 + $tur / 2), 3), 'brotes' => $br, 'refugiados' => 0.005 * $n['caida'], 'lista' => $v);
}

// ─── Integración con el resto de la isla ────────────────────────────────────

/** Modificadores económicos (los suma ciudad_brotes_modificadores): consumo, producción e impuestos. */
function ciudad_mundo_mods($isla_id)
{
    $__mk = ciudad_memo_clave(array('mdm', (int)$isla_id));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    $out = array('consumo' => array(), 'produccion' => array(), 'impuestos' => 1.0, 'impuestos_partes' => array());
    $c = ciudad_get($isla_id);
    if (!ciudad_rec_activos($c)) return ciudad_memo_set($__mk, $out);
    $m = ciudad_mundo($c);
    $mul = function ($k, $f, $tipo) use (&$out) { $out[$tipo][$k] = ($out[$tipo][$k] ?? 1) * $f; };
    // Estación
    $est = ciudad_estaciones()[ciudad_estacion_idx()];
    foreach ($est[2] as $k => $f) $mul($k, $f, 'produccion');
    foreach ($est[3] as $k => $f) $mul($k, $f, 'consumo');
    // Desastre
    if (!empty($m['desastre']) && (int)$m['desastre']['semanas'] > 0) {
        $d = ciudad_desastres()[$m['desastre']['clave']] ?? null;
        if ($d) {
            foreach ($d[4]['prod'] ?? array() as $k => $f) $mul($k, $f, 'produccion');
            foreach ($d[4]['consumo'] ?? array() as $k => $f) $mul($k, $f, 'consumo');
            if (isset($d[4]['impuestos'])) { $out['impuestos'] *= $d[4]['impuestos']; $out['impuestos_partes'][$d[0]] = $d[4]['impuestos']; }
        }
    }
    // Turistas: comen y beben como la clase media; el lujo, el doble
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    if ($pob['total'] > 0) {
        $tu = ciudad_turismo($isla_id, $c, $pob['total']);
        if ($tu['visitantes'] > 0) {
            $r = $tu['visitantes'] / $pob['total'];
            foreach (array('comida', 'agua') as $k) $mul($k, 1 + $r, 'consumo');
            foreach (array('licores', 'especias') as $k) $mul($k, 1 + 2 * $r, 'consumo');
        }
    }
    // Médico mayor: menos medicinas
    $med = ciudad_consejero_hab($c, 'medico');
    if ($med) $mul('medicinas', 1 - 0.04 * $med, 'consumo');
    // Impuestos: tesorero, contrabando y vecinas
    $tes = ciudad_consejero_hab($c, 'tesorero');
    if ($tes) { $out['impuestos'] *= 1 + 0.025 * $tes; $out['impuestos_partes']['Tesorero'] = 1 + 0.025 * $tes; }
    $cb = (float)$m['contrabando'];
    if ($cb >= 1) { $f = 1 - 0.2 * $cb / 100; $out['impuestos'] *= $f; $out['impuestos_partes']['Contrabando (evasión)'] = round($f, 3); }
    $vec = ciudad_vecinas_efectos($isla_id, $c);
    if ($vec['impuestos'] != 1) { $out['impuestos'] *= $vec['impuestos']; $out['impuestos_partes']['Islas vecinas'] = $vec['impuestos']; }
    return ciudad_memo_set($__mk, $out);
}

/** Mercancía de contrabando que entra para cubrir lo que falta (fracción del déficit). */
function ciudad_contrabando_suministro($c)
{
    $m = ciudad_mundo($c);
    $p = ciudad_contrabando_posturas()[max(0, min(2, (int)$m['postura_cb']))];
    return round((float)$m['contrabando'] / 100 * $p[3], 3);
}

/** Ingresos y gastos de la semana. $bruto = ingresos brutos hasta ahora (para la bandera). */
function ciudad_mundo_finanzas($isla_id, $c, $pob, $bruto)
{
    $ing = array(); $gas = array();
    $m = ciudad_mundo($c);
    $idx = ciudad_economia($c)['indice'] / 100;
    $tu = ciudad_turismo($isla_id, $c, $pob['total']);
    if ($tu['visitantes'] > 0) $ing[] = array('concepto' => 'Turismo: ' . ciudad_berries($tu['visitantes']) . ' visitantes', 'berries' => (int)round($tu['visitantes'] * CIUDAD_TURISTA_GASTO * $idx));
    $cb = (float)$m['contrabando'];
    if ((int)$m['postura_cb'] === 2 && $cb >= 1) $ing[] = array('concepto' => 'Mordidas del contrabando', 'berries' => (int)round($pob['total'] * $cb / 100 * 8 * $idx));
    $bruto += array_sum(array_column($ing, 'berries'));
    $ban = ciudad_banderas()[max(0, min(2, (int)$m['bandera']))];
    if ($ban[2] > 0) $gas[] = array('concepto' => 'Protección: ' . mb_strtolower($ban[0]) . ' (' . round($ban[2] * 100) . '% de los ingresos)', 'berries' => (int)floor($bruto * $ban[2]));
    $cons = ciudad_conservacion_opciones()[max(0, min(2, (int)$m['conservacion']))];
    if ($cons[3] > 0) $gas[] = array('concepto' => 'Almacenes: ' . mb_strtolower($cons[0]), 'berries' => (int)round($pob['total'] * $cons[3] * $idx));
    $pc = ciudad_contrabando_posturas()[max(0, min(2, (int)$m['postura_cb']))];
    if ($pc[4] > 0) $gas[] = array('concepto' => 'Lucha contra el contrabando', 'berries' => (int)round($pob['total'] * $pc[4] * $idx));
    $to = ciudad_turismo_opciones()[$tu['nivel']];
    if ($to[3] > 0) $gas[] = array('concepto' => 'Turismo: ' . mb_strtolower($to[0]), 'berries' => (int)round($pob['total'] * $to[3] * $idx));
    $pu = ciudad_consejeros_puestos();
    foreach ($m['consejeros'] as $k => $x) {
        if (!isset($pu[$k])) continue;
        $gas[] = array('concepto' => 'Sueldo: ' . mb_strtolower($pu[$k][0]) . ' (' . $x['nombre'] . ')', 'berries' => (int)round($pob['total'] * CIUDAD_CONSEJERO_SUELDO * (int)$x['hab'] * $idx));
    }
    return array('ingresos' => $ing, 'gastos' => $gas);
}

/** Felicidad: lista de [clase, puntos, motivo]. */
function ciudad_mundo_felicidad($isla_id, $c)
{
    $out = array();
    if (!ciudad_rec_activos($c)) return $out;
    $m = ciudad_mundo($c);
    foreach ($m['efectos'] as $e) if ((int)$e['semanas'] > 0 && (float)$e['fel'] != 0) $out[] = array($e['clase'], (float)$e['fel'], $e['texto'] . ' (quedan ' . (int)$e['semanas'] . ' sem.)');
    if (!empty($m['desastre']) && (int)$m['desastre']['semanas'] > 0) {
        $d = ciudad_desastres()[$m['desastre']['clave']] ?? null;
        if ($d && !empty($d[4]['fel'])) {
            $resp = !empty($d[4]['resp']) && (ciudad_pres_reparto($c)[$d[4]['resp'][0]] ?? 0) >= $d[4]['resp'][1];
            if (!$resp) $out[] = array('todas', (float)$d[4]['fel'], $d[1] . ' ' . $d[0] . ' (sin respuesta)');
        }
    }
    $ban = ciudad_banderas()[max(0, min(2, (int)$m['bandera']))];
    if ($ban[4] != 0) $out[] = array('alta', $ban[4], 'Bandera pirata sobre la isla');
    if ((int)$m['postura_cb'] === 1) $out[] = array('baja', -0.3, 'Redadas contra el contrabando');
    $tn = max(0, min(3, (int)$m['turismo']));
    if ($tn >= 2) {
        $out[] = array('alta', 0.15 * ($tn - 1), 'Turismo: la isla está de moda');
        $out[] = array('baja', -0.2 * ($tn - 1), 'Turismo: alquileres y precios para forasteros');
    }
    return $out;
}

/** Rebelión: lista de ['motivo', 'puntos']. */
function ciudad_mundo_rebelion($c)
{
    $out = array();
    if (!ciudad_rec_activos($c)) return $out;
    $m = ciudad_mundo($c);
    foreach ($m['efectos'] as $e) if ((int)$e['semanas'] > 0 && (float)$e['reb'] != 0) $out[] = array('motivo' => $e['texto'] . ' (quedan ' . (int)$e['semanas'] . ' sem.)', 'puntos' => (float)$e['reb']);
    $cap = ciudad_consejero_hab($c, 'capitan');
    if ($cap) $out[] = array('motivo' => 'Capitán de la guardia', 'puntos' => -0.3 * $cap);
    return $out;
}

/** Crimen y corrupción por semana: ['crimen' => [motivo => puntos], 'corrupcion' => [...]]. */
function ciudad_mundo_crimen($c)
{
    $cr = array(); $co = array();
    if (!ciudad_rec_activos($c)) return array('crimen' => $cr, 'corrupcion' => $co);
    $m = ciudad_mundo($c);
    $cb = (float)$m['contrabando'];
    $pcb = (int)$m['postura_cb'];
    if ($cb >= 1) {
        $cr['Contrabando'] = round($cb / 40 * ($pcb === 1 ? 0.5 : 1), 2);
        $co['Contrabando'] = round($cb / ($pcb === 2 ? 40 : 80), 2);
    }
    $cap = ciudad_consejero_hab($c, 'capitan');
    if ($cap) $cr['Capitán de la guardia'] = -0.4 * $cap;
    foreach ($m['consejeros'] as $k => $x) {
        if ($x['rasgo'] === 'corrupto') $co['Consejero corrupto (' . $x['nombre'] . ')'] = 0.4;
        if ($x['rasgo'] === 'honrado') $co['Consejero honrado (' . $x['nombre'] . ')'] = -0.2;
    }
    $tn = max(0, min(3, (int)$m['turismo']));
    if ($tn >= 2) $cr['Turismo'] = 0.25 * ($tn - 1);
    return array('crimen' => $cr, 'corrupcion' => $co);
}

/** Inflación: [motivo => % semanal]. */
function ciudad_mundo_inflacion($c)
{
    $p = array();
    $tn = max(0, min(3, (int)ciudad_mundo($c)['turismo']));
    if ($tn >= 2) $p['Turismo'] = 0.05 * $tn;
    return $p;
}

/** Riesgo de epidemia: [motivo => puntos de probabilidad]. */
function ciudad_mundo_riesgo_enf($isla_id, $c)
{
    $p = array();
    $tn = max(0, min(3, (int)ciudad_mundo($c)['turismo']));
    if ($tn >= 2) $p['Turistas'] = 0.005 * $tn;
    $vec = ciudad_vecinas_efectos($isla_id, $c);
    if ($vec['riesgo_enf'] > 0) $p['Epidemias en islas vecinas (' . $vec['brotes'] . ')'] = $vec['riesgo_enf'];
    $med = ciudad_consejero_hab($c, 'medico');
    if ($med) $p['Médico mayor'] = -0.004 * $med;
    return $p;
}

// ─── Cierre de la semana ────────────────────────────────────────────────────

/** Muertes por un desastre o un saqueo (salen de la pirámide). */
function ciudad_mundo_matar($isla_id, $n)
{
    $n = (int)$n;
    if ($n < 1) return 0;
    $c = ciudad_get($isla_id);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    if (empty($pob['piramide'])) return 0;
    ciudad_pir_guardar($isla_id, ciudad_pir_matar($pob['piramide'], $n));
    ciudad_cache_limpiar();
    return $n;
}

/** Daña edificios ($n = 0: todos) entre $min y $max puntos de durabilidad. Devuelve los nombres. */
function ciudad_mundo_danar($isla_id, $n, $min, $max, $mitiga)
{
    global $db;
    $cat = ciudad_catalogo();
    $cand = array();
    foreach (ciudad_edificios($isla_id) as $e) if (ciudad_edificio_activo($e)) $cand[] = $e;
    shuffle($cand);
    if ($n > 0) $cand = array_slice($cand, 0, $n);
    $nom = array();
    foreach ($cand as $e) {
        $d = round(mt_rand($min * 10, $max * 10) / 10 * (1 - $mitiga), 1);
        $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudad_edificios SET durabilidad = GREATEST(0, durabilidad - $d) WHERE id = '" . (int)$e['id'] . "'");
        $nom[] = (isset($cat[$e['tipo']]) ? $cat[$e['tipo']][0] : $e['tipo']) . " −$d%";
    }
    ciudad_cache_limpiar();
    return $nom;
}

/** Quita una fracción del almacén. */
function ciudad_mundo_stock_quitar($isla_id, $fracciones)
{
    global $db;
    $c = ciudad_get($isla_id);
    $st = json_decode((string)$c['rec_stock'], true);
    if (!is_array($st)) return array();
    $rec = ciudad_recursos();
    $q = array();
    foreach ($fracciones as $k => $f) {
        if (empty($st[$k]) || $f <= 0) continue;
        $x = (int)floor($st[$k] * min(1, $f));
        if ($x > 0) { $st[$k] -= $x; $q[$k] = $x; }
    }
    if ($q) {
        $db->update_query('op_ciudades', array('rec_stock' => $db->escape_string(json_encode($st))), "isla_id='" . (int)$isla_id . "'");
        ciudad_cache_limpiar();
    }
    $txt = array();
    foreach ($q as $k => $x) $txt[] = ciudad_berries($x) . ' de ' . mb_strtolower($rec[$k][0]);
    return array('cant' => $q, 'texto' => implode(', ', $txt));
}

/** Saqueo pirata: la defensa decide. $castigo = defensa que se resta (represalia). */
function ciudad_mundo_saqueo($isla_id, &$m, $castigo, $motivo)
{
    global $db;
    $c = ciudad_get($isla_id);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    $def = ciudad_defensa_valor($isla_id, $c, $pob);
    $val = $def['inmune'] ? 95 : $def['total'];
    $val = max(5, min(95, $val + 3 * ciudad_consejero_hab($c, 'capitan') - $castigo));
    $tirada = mt_rand(1, 100);
    if ($tirada <= $val) {
        $d = ciudad_mundo_danar($isla_id, 1, 5, 12, 0);
        ciudad_log($isla_id, 0, "🏴‍☠️ $motivo: la defensa los rechaza ($tirada ≤ $val)." . ($d ? ' Daños: ' . $d[0] . '.' : ''));
        return false;
    }
    $tes = (int)$c['tesoro'];
    $robo = $tes > 0 ? (int)floor($tes * mt_rand(10, 20) / 100) : 0;
    if ($robo > 0) $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudades SET tesoro = tesoro - $robo WHERE isla_id = '" . (int)$isla_id . "'");
    $lujo = array();
    foreach (ciudad_recursos() as $k => $r) if ($r[1] === 'lujo') $lujo[$k] = 0.4;
    $st = ciudad_mundo_stock_quitar($isla_id, $lujo);
    $muertos = ciudad_mundo_matar($isla_id, (int)round($pob['total'] * mt_rand(1, 3) / 1000));
    $d = ciudad_mundo_danar($isla_id, 2, 10, 25, 0);
    ciudad_mundo_efecto($m, 'Saqueo pirata', -1, 2, 3);
    ciudad_log($isla_id, 0, "🏴‍☠️ $motivo: saquean la isla ($tirada > $val). Roban " . ciudad_berries($robo) . ' berries' . ($st['texto'] ? ', ' . $st['texto'] : '') . ", $muertos muertos.");
    return true;
}

/** Worldtick (después de los desafíos). */
function ciudad_mundo_cerrar_semana($isla_id, $semana)
{
    global $db;
    ciudad_cache_limpiar();
    $c = ciudad_get($isla_id);
    if (!ciudad_rec_activos($c)) return;
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    if (!$pob['total']) return;
    $m = ciudad_mundo($c);
    if ((int)$m['owner'] !== (int)$c['owner_uid']) {
        // Gobernador nuevo: los consejeros y los pactos eran del anterior (el clima y el contrabando siguen)
        $m['consejeros'] = array(); $m['candidatos'] = array(); $m['bandera'] = 0; $m['represalia'] = null; $m['owner'] = (int)$c['owner_uid'];
    }
    $rec = ciudad_recursos();

    // 1. Envejecer efectos y desastre
    foreach ($m['efectos'] as $k => $e) { $m['efectos'][$k]['semanas'] = (int)$e['semanas'] - 1; if ($m['efectos'][$k]['semanas'] < 1) unset($m['efectos'][$k]); }
    $m['efectos'] = array_values($m['efectos']);
    if (!empty($m['desastre'])) {
        $m['desastre']['semanas'] = (int)$m['desastre']['semanas'] - 1;
        if ($m['desastre']['semanas'] < 1) {
            $d = ciudad_desastres()[$m['desastre']['clave']] ?? null;
            if ($d) ciudad_log($isla_id, 0, $d[1] . ' Termina: ' . $d[0] . '.');
            $m['desastre'] = null;
        }
    }

    // 2. Sal de los almacenes y pudrición (lo que ha quedado tras la semana)
    $sal_n = ciudad_sal_necesaria($c, $pob['total']);
    if ($sal_n > 0) {
        $st_s = json_decode((string)$c['rec_stock'], true);
        $hay = is_array($st_s) ? (int)($st_s['sal'] ?? 0) : 0;
        $usa = min($hay, $sal_n);
        if ($usa > 0) ciudad_mundo_stock_quitar($isla_id, array('sal' => $usa / max(1, $hay)));
        $m['sal_cob'] = round($usa / $sal_n, 3);
        if ($m['sal_cob'] < 0.5) ciudad_log($isla_id, 0, '🧂 Falta sal para los almacenes (' . round($m['sal_cob'] * 100) . '% de lo necesario): se conserva peor.');
    } else $m['sal_cob'] = 1;
    $c = ciudad_get($isla_id);
    $c['mundo'] = json_encode($m);   // la pudrición ya tiene en cuenta la sal de esta semana
    $pud = ciudad_pudricion($isla_id, $c);
    $q = ciudad_mundo_stock_quitar($isla_id, $pud);
    $m['podrido'] = $q ? $q['cant'] : array();

    // 3. Estación que empieza y sus desastres
    $ei = ciudad_estacion_idx((int)$semana);   // la semana que empieza este lunes (la que verá el gobernador)
    $est = ciudad_estaciones()[$ei];
    if ((int)$m['estacion_log'] !== $ei) { ciudad_log($isla_id, 0, $est[1] . ' Llega ' . mb_strtolower($est[0]) . '.'); $m['estacion_log'] = $ei; }
    if (empty($m['desastre'])) {
        $cat = ciudad_desastres();
        $ter_d = ciudad_terreno($c)['desastres'];
        foreach ($est[6] as $k => $pct) {
            $pct *= $ter_d[$k] ?? 1;   // el terreno hace unos desastres más probables y otros imposibles
            if (mt_rand(1, 10000) > (int)round($pct * 100)) continue;
            $d = $cat[$k];
            $mit = ciudad_desastre_mitigacion($isla_id, $c, $k);
            $ef = $d[4];
            $txt = array();
            if (!empty($ef['dano'])) { $nd = ciudad_mundo_danar($isla_id, $ef['dano'][0], $ef['dano'][1], $ef['dano'][2], $mit); if ($nd) $txt[] = 'daños: ' . implode(', ', $nd); }
            if (!empty($ef['muertos'])) {
                $n = ciudad_mundo_matar($isla_id, (int)round($pob['total'] * mt_rand((int)($ef['muertos'][0] * 10), (int)($ef['muertos'][1] * 10)) / 10000 * (1 - $mit)));
                if ($n) $txt[] = "$n muertos";
            }
            if (!empty($ef['stock'])) { $sq = ciudad_mundo_stock_quitar($isla_id, $ef['stock']); if ($sq && $sq['texto']) $txt[] = 'se pierden ' . $sq['texto']; }
            $sem = mt_rand($d[3][0], $d[3][1]);
            if ($sem > 0) $m['desastre'] = array('clave' => $k, 'semanas' => $sem, 'inicio' => (int)$semana);
            elseif (!empty($ef['fel'])) ciudad_mundo_efecto($m, $d[1] . ' ' . $d[0], $ef['fel'], 0, 2);
            $resp = !empty($ef['resp']) ? ' Alivia: ' . mb_strtolower(ciudad_pres_partidas()[$ef['resp'][0]][0]) . ' al ' . $ef['resp'][1] . '%.' : '';
            ciudad_log($isla_id, 0, $d[1] . ' ' . $d[0] . ': ' . $d[2] . ($txt ? ' ' . ucfirst(implode('; ', $txt)) . '.' : '') . ($sem > 0 ? " ($sem sem.)" : '') . ($mit >= 0.05 ? ' Mitigado ' . round($mit * 100) . '%.' : '') . $resp);
            break;   // un desastre por semana como mucho
        }
    }

    // 4. Bandera: pago, inspecciones, represalias y saqueos
    $ban_n = max(0, min(2, (int)$m['bandera']));
    $c = ciudad_get($isla_id);
    if ($ban_n > 0 && (int)$c['tesoro'] < 0) {
        $m['represalia'] = array('nivel' => $ban_n, 'semanas' => 2);
        $m['bandera'] = 0;
        ciudad_log($isla_id, 0, '🏴‍☠️ El tesoro no puede pagar la protección: ' . mb_strtolower(ciudad_banderas()[$ban_n][0]) . ' arría su bandera y jura venganza.');
        $ban_n = 0;
    }
    if ($ban_n > 0) {
        $ban = ciudad_banderas()[$ban_n];
        $f = banda_ficha_principal((int)$c['owner_uid']);
        $af = ciudad_faccion_afiliacion($f ? $f['faccion'] : '');
        $prob = $ban[3] * ($af === 'gm' ? 2 : ($af === 'ana' ? 0.5 : 1));
        if (mt_rand(1, 100) <= $prob) {
            $fin = ciudad_fin_estado($isla_id, $c, ciudad_poblacion($c, ciudad_tamano($c)));
            $multa = (int)$fin['total_ingresos'];
            $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudades SET tesoro = tesoro - $multa WHERE isla_id = '" . (int)$isla_id . "'");
            ciudad_mundo_efecto($m, 'Inspección de la Marina', -0.5, 1, 2);
            ciudad_log($isla_id, 0, '⚓ Inspección de la Marina: descubren la bandera pirata y multan a la isla con ' . ciudad_berries($multa) . ' berries (una semana de ingresos).');
        }
    } elseif (!empty($m['represalia'])) {
        $rp = $m['represalia'];
        ciudad_mundo_saqueo($isla_id, $m, ciudad_banderas()[(int)$rp['nivel']][5], 'Represalia: ' . mb_strtolower(ciudad_banderas()[(int)$rp['nivel']][0]));
        $m['represalia']['semanas'] = (int)$rp['semanas'] - 1;
        if ($m['represalia']['semanas'] < 1) $m['represalia'] = null;
    } else {
        $w = ciudad_riqueza(ciudad_get($isla_id))['w'];
        $prob = CIUDAD_SAQUEO_PROB + CIUDAD_SAQUEO_RIQUEZA * $w;
        if (mt_rand(1, 1000) <= (int)round($prob * 10)) ciudad_mundo_saqueo($isla_id, $m, 0, 'Piratas a la vista');
    }

    // 5. Contrabando: la presión de esta semana y hacia dónde va
    $c = ciudad_get($isla_id);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    $pr = ciudad_contrabando_presion($isla_id, $c, $pob);
    $pc = ciudad_contrabando_posturas()[max(0, min(2, (int)$m['postura_cb']))];
    $obj = min(100, $pr['total'] * $pc[2]);
    $cb = (float)$m['contrabando'];
    $cb += 0.25 * ($obj - $cb) - ((int)$m['postura_cb'] === 1 ? 8 : 0) - 1.5 * ciudad_consejero_hab($c, 'intendente');
    $m['contrabando'] = round(max(0, min(100, $cb)), 1);
    $m['presion'] = round($pr['total'], 1);

    // 6. Refugiados de las vecinas caídas
    $vec = ciudad_vecinas_efectos($isla_id, $c);
    if ($vec['refugiados'] > 0) {
        $n = (int)round($pob['total'] * $vec['refugiados'] * (ciudad_politica($c)['inmigracion'] === 3 ? 0.5 : 1));
        if ($n > 0) {
            $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudades SET ilegales = ilegales + $n WHERE isla_id = '" . (int)$isla_id . "'");
            ciudad_log($isla_id, 0, '🚣 Llegan ' . ciudad_berries($n) . ' refugiados de islas vecinas caídas en el caos.');
        }
    }

    // 7. Consejeros: lealtad, traiciones y candidatos
    ciudad_consejeros_cerrar_semana($isla_id, $c, $m, $semana);

    ciudad_mundo_guardar($isla_id, $m);
}

/** Presión del contrabando (0-100): escasez, prohibiciones y crimen (lo calcula el cierre). */
function ciudad_contrabando_presion($isla_id, $c, $pob)
{
    $rec = ciudad_rec_estado($isla_id, $c, $pob);
    $p = array();
    $bas = isset($rec['tipos']['basico']) && $rec['tipos']['basico'] !== null ? $rec['tipos']['basico'] / 100 : 1;
    $luj = isset($rec['tipos']['lujo']) && $rec['tipos']['lujo'] !== null ? $rec['tipos']['lujo'] / 100 : 1;
    if ($bas < 1) $p['Escasez de básicos'] = 150 * (1 - $bas);
    if ($luj < 1) $p['Escasez de lujo'] = 60 * (1 - $luj);
    $pol = ciudad_politica($c);
    if ($pol['comercio'] === 2) $p['Proteccionismo'] = 15;
    $ar = isset($c['arancel']) ? (int)$c['arancel'] : 0;
    if ($ar > 0) $p['Aranceles'] = 0.6 * $ar;
    $ep = ciudad_eco_pol($c)['medidas'];
    if (!empty($ep['precios'])) $p['Control de precios'] = 15;
    if (!empty($ep['estanco'])) $p['Estanco'] = 10;
    if ($pol['inmigracion'] === 3) $p['Frontera cerrada'] = 10;
    if ($pol['emigracion'] === 2) $p['Emigración prohibida'] = 10;
    $cr = ciudad_economia($c)['crimen'];
    if ($cr > 0) $p['Crimen'] = 0.3 * $cr;
    if (ciudad_defensa($c)['medidas']['patrullas']) $p['Patrullas navales'] = -15;
    foreach ($p as $k => $v) $p[$k] = round($v, 1);
    return array('total' => max(0, min(100, array_sum($p))), 'partes' => $p);
}

/** Lealtad, deslealtades y traiciones de los consejeros; renovación de candidatos. */
function ciudad_consejeros_cerrar_semana($isla_id, $c, &$m, $semana)
{
    global $db;
    $pu = ciudad_consejeros_puestos();
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    $fel = (float)ciudad_felicidad_valores($c, $pob)['total'];
    $reb = (float)$c['rebelion'];
    $tes = (int)$c['tesoro'];
    foreach ($m['consejeros'] as $k => $x) {
        if (!isset($pu[$k])) { unset($m['consejeros'][$k]); continue; }
        $l = (float)$x['lealtad'];
        $l += $tes >= 0 ? 1 : -4;
        $l += ($fel - 50) / 20 - $reb / 20;
        if ($x['rasgo'] === 'ambicioso') $l -= 1.5;
        if ($x['rasgo'] === 'leal') $l += 0.7;
        $x['lealtad'] = round(max(0, min(100, $l)), 1);
        $x['semanas'] = (int)$x['semanas'] + 1;
        $nom = $pu[$k][0] . ' ' . $x['nombre'];
        if ($x['semanas'] === 4) ciudad_log($isla_id, 0, '🔎 Tras un mes en el cargo, se descubre cómo es ' . $nom . ': ' . mb_strtolower(ciudad_consejeros_rasgos()[$x['rasgo']][0]) . '.');
        // Traición
        if ($x['lealtad'] < 10 && mt_rand(1, 100) <= 25) {
            if ($k === 'capitan') {
                $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudades SET rebelion = LEAST(100, rebelion + 15) WHERE isla_id = '" . (int)$isla_id . "'");
                ciudad_log($isla_id, 0, "🗡️ ¡Intento de golpe! $nom subleva a parte de la guardia contra el gobernador (rebelión +15) y huye.");
            } else {
                $robo = $tes > 0 ? (int)floor($tes * 0.08) : 0;
                if ($robo) $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudades SET tesoro = tesoro - $robo WHERE isla_id = '" . (int)$isla_id . "'");
                ciudad_log($isla_id, 0, "🗡️ Traición: $nom desaparece" . ($robo ? ' con ' . ciudad_berries($robo) . ' berries del tesoro' : '') . '.');
            }
            unset($m['consejeros'][$k]);
            continue;
        }
        // Deslealtad
        $umbral = $x['rasgo'] === 'corrupto' ? 50 : 30;
        if ($x['lealtad'] < $umbral && mt_rand(1, 100) <= 15) {
            if ($k === 'tesorero') {
                $robo = $tes > 0 ? (int)floor($tes * 0.03) : 0;
                if ($robo) { $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudades SET tesoro = tesoro - $robo WHERE isla_id = '" . (int)$isla_id . "'"); ciudad_log($isla_id, 0, "💸 Faltan " . ciudad_berries($robo) . " berries en las cuentas que lleva $nom."); }
            } elseif ($k === 'capitan') {
                $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudades SET crimen = LEAST(100, crimen + 4) WHERE isla_id = '" . (int)$isla_id . "'");
                ciudad_log($isla_id, 0, "💰 $nom acepta sobornos de los contrabandistas: crimen +4.");
            } elseif ($k === 'medico') {
                $sq = ciudad_mundo_stock_quitar($isla_id, array('medicinas' => 0.4));
                if ($sq && $sq['texto']) ciudad_log($isla_id, 0, "💊 $nom vende por su cuenta " . $sq['texto'] . ' del almacén.');
            } else {
                $m['contrabando'] = min(100, (float)$m['contrabando'] + 15);
                ciudad_log($isla_id, 0, "📦 $nom deja pasar barcos de contrabando a cambio de una parte: contrabando +15.");
            }
        }
        $m['consejeros'][$k] = $x;
    }
    // Candidatos: dos por puesto, se renuevan cada mes
    if (!$m['candidatos'] || (int)$semana >= (int)$m['cand_sem']) {
        $m['candidatos'] = array();
        foreach ($pu as $k => $x) $m['candidatos'][$k] = array(ciudad_consejero_generar(), ciudad_consejero_generar());
        $m['cand_sem'] = (int)$semana + 4 * 604800;
    }
}

// ─── Página ─────────────────────────────────────────────────────────────────

function ciudad_mundo_estado($isla_id, $c, $pob)
{
    $m = ciudad_mundo($c);
    if (!$m['candidatos']) { foreach (ciudad_consejeros_puestos() as $k => $x) $m['candidatos'][$k] = array(ciudad_consejero_generar(), ciudad_consejero_generar()); $m['cand_sem'] = ciudad_inicio_semana(ciudad_ahora()) + 4 * 604800; ciudad_mundo_guardar($isla_id, $m); }
    $idx = ciudad_economia($c)['indice'] / 100;
    $ei = ciudad_estacion_idx();
    $es = ciudad_estaciones();
    $sig = $es[($ei + 1) % 4];
    $dcat = ciudad_desastres();
    $riesgos = array();
    $ter_d = ciudad_terreno($c)['desastres'];
    foreach ($es[$ei][6] as $k => $p) { $p = round($p * ($ter_d[$k] ?? 1), 2); if ($p > 0) $riesgos[] = array('nombre' => $dcat[$k][0], 'icono' => $dcat[$k][1], 'pct' => $p); }
    $des = null;
    if (!empty($m['desastre'])) {
        $d = $dcat[$m['desastre']['clave']];
        $r = $d[4]['resp'] ?? null;
        $des = array('nombre' => $d[0], 'icono' => $d[1], 'texto' => $d[2], 'semanas' => (int)$m['desastre']['semanas'],
            'respuesta' => $r ? ciudad_pres_partidas()[$r[0]][0] . ' al ' . $r[1] . '% o más' : '', 'respondida' => $r ? (ciudad_pres_reparto($c)[$r[0]] ?? 0) >= $r[1] : null);
    }
    $pud = ciudad_pudricion($isla_id, $c);
    $rec = ciudad_recursos();
    $pud_l = array();
    foreach ($pud as $k => $f) $pud_l[] = array('recurso' => $rec[$k][0], 'icono' => $rec[$k][2], 'pct' => round($f * 100, 1), 'ultima' => (int)($m['podrido'][$k] ?? 0));
    $cons = array();
    foreach (ciudad_conservacion_opciones() as $k => $x) $cons[] = array('nivel' => $k, 'nombre' => $x[0], 'desc' => $x[1], 'coste' => (int)round($pob['total'] * $x[3] * $idx));
    $ban = array();
    foreach (ciudad_banderas() as $k => $x) $ban[] = array('nivel' => $k, 'nombre' => $x[0], 'desc' => $x[1], 'pct' => round($x[2] * 100), 'inspeccion' => $x[3], 'fel_alta' => $x[4], 'represalia' => $x[5]);
    $w = ciudad_riqueza($c)['w'];
    $pu = ciudad_consejeros_puestos(); $ra = ciudad_consejeros_rasgos();
    $cons_l = array();
    foreach ($pu as $k => $x) {
        $act = $m['consejeros'][$k] ?? null;
        $vis = function ($y, $propio) use ($ra, $pob, $idx) {
            $ver = $propio && (int)$y['semanas'] >= 4;
            return array('nombre' => $y['nombre'], 'hab' => (int)$y['hab'], 'sueldo' => (int)round($pob['total'] * CIUDAD_CONSEJERO_SUELDO * (int)$y['hab'] * $idx),
                'lealtad' => $propio ? round((float)$y['lealtad']) : null, 'semanas' => (int)$y['semanas'],
                'rasgo' => $ver ? $ra[$y['rasgo']][0] : null, 'rasgo_desc' => $ver ? $ra[$y['rasgo']][1] : null);
        };
        $cons_l[$k] = array('nombre' => $x[0], 'icono' => $x[1], 'efecto' => $x[2], 'actual' => $act ? $vis($act, true) : null,
            'candidatos' => array_map(function ($y) use ($vis) { return $vis($y, false); }, $m['candidatos'][$k] ?? array()));
    }
    $pcb = array();
    foreach (ciudad_contrabando_posturas() as $k => $x) $pcb[] = array('nivel' => $k, 'nombre' => $x[0], 'desc' => $x[1], 'coste' => (int)round($pob['total'] * $x[4] * $idx));
    $tur = array();
    foreach (ciudad_turismo_opciones() as $k => $x) $tur[] = array('nivel' => $k, 'nombre' => $x[0], 'desc' => $x[1], 'coste' => (int)round($pob['total'] * $x[3] * $idx));
    $vec = ciudad_vecinas_efectos($isla_id, $c);
    return array(
        'estacion' => array('nombre' => $es[$ei][0], 'icono' => $es[$ei][1], 'produccion' => $es[$ei][2], 'consumo' => $es[$ei][3], 'siguiente' => $sig[0], 'siguiente_icono' => $sig[1], 'riesgos' => $riesgos),
        'desastre' => $des,
        'mitigacion' => round(ciudad_desastre_mitigacion($isla_id, $c, 'terremoto') * 100),
        'conservacion' => array('nivel' => (int)$m['conservacion'], 'opciones' => $cons, 'perdidas' => $pud_l, 'sal' => ciudad_sal_necesaria($c, $pob['total']), 'sal_cob' => round(100 * (float)($m['sal_cob'] ?? 1))),
        'bandera' => array('nivel' => (int)$m['bandera'], 'opciones' => $ban, 'represalia' => $m['represalia'],
            'saqueo_pct' => round(CIUDAD_SAQUEO_PROB + CIUDAD_SAQUEO_RIQUEZA * $w, 1), 'defensa' => ciudad_defensa_valor($isla_id, $c, $pob)['total']),
        'consejeros' => $cons_l, 'cand_hasta' => (int)$m['cand_sem'],
        'contrabando' => array('nivel' => round((float)$m['contrabando'], 1), 'presion' => (float)$m['presion'], 'postura' => (int)$m['postura_cb'], 'posturas' => $pcb,
            'suministro' => round(ciudad_contrabando_suministro($c) * 100), 'evasion' => round(20 * (float)$m['contrabando'] / 100, 1),
            'partes' => ciudad_contrabando_presion($isla_id, $c, $pob)['partes']),
        'turismo' => array_merge(ciudad_turismo($isla_id, $c, $pob['total']), array('opciones' => $tur)),
        'vecinas' => $vec,
        'efectos' => $m['efectos'],
        'impuestos_partes' => ciudad_mundo_mods($isla_id)['impuestos_partes'],
    );
}

/** Acciones del gobernador. Devuelve '' o el error. */
function ciudad_mundo_accion($isla_id, $c, $uid, $quien, $accion, $in)
{
    $m = ciudad_mundo($c);
    $m['owner'] = (int)$c['owner_uid'];
    if ($accion === 'mundo') {
        $antes = $m;
        $m['conservacion'] = max(0, min(2, (int)$in['conservacion']));
        $m['postura_cb'] = max(0, min(2, (int)$in['contrabando']));
        $m['turismo'] = max(0, min(3, (int)$in['turismo']));
        $nb = max(0, min(2, (int)$in['bandera']));
        $bn = ciudad_banderas();
        $dif = array();
        if ($nb !== (int)$antes['bandera']) {
            if ((int)$antes['bandera'] > 0 && $nb < (int)$antes['bandera']) {
                // Romper el pacto (o rebajarlo) ofende a quien protegía
                $m['represalia'] = array('nivel' => (int)$antes['bandera'], 'semanas' => 2);
                ciudad_log($isla_id, 0, '🏴‍☠️ ' . $bn[(int)$antes['bandera']][0] . ': romper el pacto no sale gratis. Juran venganza (2 semanas).');
            }
            if ($nb > 0 && !empty($m['represalia'])) return 'No se puede pactar protección mientras dura una represalia pirata';
            $m['bandera'] = $nb;
            $dif[] = array('Bandera', $bn[(int)$antes['bandera']][0], $bn[$nb][0]);
        }
        $co = ciudad_conservacion_opciones(); $cp = ciudad_contrabando_posturas(); $to = ciudad_turismo_opciones();
        if ($m['conservacion'] !== (int)$antes['conservacion']) $dif[] = array('Almacenes', $co[(int)$antes['conservacion']][0], $co[$m['conservacion']][0]);
        if ($m['postura_cb'] !== (int)$antes['postura_cb']) $dif[] = array('Contrabando', $cp[(int)$antes['postura_cb']][0], $cp[$m['postura_cb']][0]);
        if ($m['turismo'] !== (int)$antes['turismo']) $dif[] = array('Turismo', $to[(int)$antes['turismo']][0], $to[$m['turismo']][0]);
        ciudad_mundo_guardar($isla_id, $m);
        if ($dif) {
            ciudad_log($isla_id, $uid, $quien . ' cambia la política exterior: ' . implode(', ', array_map(function ($d) { return $d[0] . ' → ' . $d[2]; }, $dif)) . '.');
            if (function_exists('isla_registro')) isla_registro($isla_id, 'ciudad', 'Exterior: almacenes, bandera, contrabando y turismo', $dif);
        }
        return '';
    }
    $pu = ciudad_consejeros_puestos();
    $puesto = (string)$in['puesto'];
    if (!isset($pu[$puesto])) return 'Puesto desconocido';
    if ($accion === 'consejero_contratar') {
        $i = (int)$in['candidato'];
        if (empty($m['candidatos'][$puesto][$i])) return 'Ese candidato ya no está disponible';
        $nuevo = $m['candidatos'][$puesto][$i];
        $previo = $m['consejeros'][$puesto] ?? null;
        $m['consejeros'][$puesto] = $nuevo;
        array_splice($m['candidatos'][$puesto], $i, 1);
        ciudad_mundo_guardar($isla_id, $m);
        ciudad_log($isla_id, $uid, $quien . ' nombra ' . mb_strtolower($pu[$puesto][0]) . ' a ' . $nuevo['nombre'] . ' (habilidad ' . (int)$nuevo['hab'] . ')' . ($previo ? ', en lugar de ' . $previo['nombre'] : '') . '.');
        return '';
    }
    if ($accion === 'consejero_despedir') {
        if (empty($m['consejeros'][$puesto])) return 'Ese puesto está vacío';
        $x = $m['consejeros'][$puesto];
        unset($m['consejeros'][$puesto]);
        foreach ($m['consejeros'] as $k => $y) $m['consejeros'][$k]['lealtad'] = max(0, (float)$y['lealtad'] - 5);   // los demás toman nota
        ciudad_mundo_guardar($isla_id, $m);
        ciudad_log($isla_id, $uid, $quien . ' destituye a ' . $x['nombre'] . ' (' . mb_strtolower($pu[$puesto][0]) . '). El resto del consejo toma nota.');
        return '';
    }
    return 'Acción desconocida';
}

// ─── Terreno: lo que la isla puede dar de sí ────────────────────────────────
//
// Cada isla tiene un bioma y unos rasgos (los fija el staff; se sugieren a partir del lore de la
// isla). Multiplican la producción propia (y la de los pozos de la Base General) de cada recurso y,
// si el multiplicador final es bajo, ponen un TECHO a lo que la isla produce por sí misma
// (propia + fabricado) en % de su consumo: un desierto no se autoabastece de agua por muchos pozos
// que excave. También cambian desastres, epidemias, turismo y comercio.
// Sin terreno definido, la isla es neutra (×1 en todo).

/** Biomas: clave => [nombre, icono, descripción, producción ×, desastres ×, brotes ×, turismo ×]. */
function ciudad_biomas()
{
    return array(
        'templado'  => array('Templada', '🌳', 'Clima suave y tierra corriente: ni ventajas ni penurias.', array(), array(), array(), 1),
        'desierto'  => array('Desértica', '🏜️', 'Arena y sol: el agua y los cultivos escasean.',
            array('agua' => 0.4, 'comida' => 0.6, 'grano' => 0.5, 'madera' => 0.3, 'hierbas' => 0.6, 'fibras' => 0.6, 'cafe' => 0.5),
            array('sequia' => 2.5, 'inundacion' => 0.2, 'helada' => 0, 'incendio' => 1.5), array('pantanos' => 0.1, 'colera' => 1.5, 'langosta' => 2, 'marea_roja' => 0.5), 0.8),
        'tropical'  => array('Tropical', '🌴', 'Selva y calor húmedo: abundan la madera, las especias y los cultivos de lujo; también los mosquitos.',
            array('madera' => 1.3, 'hierbas' => 1.4, 'cafe' => 1.5, 'tabaco' => 1.5, 'especias' => 1.3, 'fibras' => 1.2, 'grano' => 0.8),
            array('huracan' => 1.8, 'helada' => 0, 'sequia' => 0.5), array('pantanos' => 2.5, 'fiebre' => 1.3, 'termitas' => 1.5, 'roya' => 1.5, 'gripe' => 0.5), 1.3),
        'polar'     => array('Invernal', '❄️', 'Nieve casi todo el año: apenas se cultiva y hay que importar casi todo lo verde.',
            array('agua' => 0.9, 'comida' => 0.6, 'grano' => 0.3, 'hierbas' => 0.4, 'madera' => 0.6, 'fibras' => 0.5, 'cafe' => 0.2, 'tabaco' => 0.2, 'especias' => 0.5),
            array('helada' => 3, 'sequia' => 0, 'incendio' => 0.3, 'niebla' => 2), array('gripe' => 2, 'pantanos' => 0, 'langosta' => 0, 'termitas' => 0, 'colera' => 0.5), 0.6),
        'volcanica' => array('Volcánica', '🌋', 'Ceniza fértil y minerales, sobre un volcán que no siempre duerme.',
            array('grano' => 1.2, 'agua' => 0.7, 'hierbas' => 1.1, 'gemas' => 1.3, 'sal' => 1.2),
            array('erupcion' => 6, 'terremoto' => 2), array(), 1.1),
        'pantanosa' => array('Pantanosa', '🐊', 'Ciénagas y manglares: hierbas de sobra, agua de mala calidad y fiebres.',
            array('agua' => 0.8, 'grano' => 0.7, 'comida' => 0.9, 'hierbas' => 1.4, 'fibras' => 1.1, 'madera' => 1.1),
            array('inundacion' => 2, 'incendio' => 0.5), array('pantanos' => 3, 'colera' => 1.5, 'disenteria' => 1.5), 0.7),
        'montanosa' => array('Montañosa', '⛰️', 'Laderas empinadas: poca tierra de cultivo, buena madera y piedra.',
            array('grano' => 0.6, 'comida' => 0.8, 'madera' => 1.2, 'gemas' => 1.2, 'agua' => 1.1),
            array('corrimiento' => 3, 'terremoto' => 1.5, 'maremoto' => 0.5, 'inundacion' => 0.6), array(), 1),
        'pradera'   => array('Llanura fértil', '🌾', 'Campos y prados hasta donde alcanza la vista: el granero del mar.',
            array('grano' => 1.3, 'comida' => 1.2, 'fibras' => 1.2, 'madera' => 0.7, 'gemas' => 0.7),
            array('sequia' => 1.2), array('langosta' => 1.5, 'gorgojo' => 1.3, 'ganado' => 1.3), 0.9),
    );
}

/** Rasgos: clave => [nombre, icono, descripción, producción ×, desastres ×, brotes ×, turismo ×, apertura comercial +]. */
function ciudad_rasgos_terreno()
{
    return array(
        'minas'     => array('Yacimientos minerales', '⛏️', 'Vetas de piedras preciosas. Sin ellos, la minería apenas rinde (gemas ×0,2).', array('gemas' => 1.5), array('corrimiento' => 1.3), array(), 1, 0),
        'salinas'   => array('Salinas', '🧂', 'Marismas donde se cosecha sal.', array('sal' => 1.6), array(), array(), 1, 0),
        'rio'       => array('Ríos y manantiales', '🏞️', 'Agua dulce abundante.', array('agua' => 1.4, 'grano' => 1.1), array('inundacion' => 1.5, 'sequia' => 0.7), array(), 1, 0),
        'bosques'   => array('Bosques', '🌲', 'Madera y plantas medicinales.', array('madera' => 1.4, 'hierbas' => 1.2), array('incendio' => 1.3), array('termitas' => 1.3), 1, 0),
        'pesca'     => array('Caladeros', '🐟', 'Aguas ricas en pesca.', array('comida' => 1.2), array(), array('marea_roja' => 1.5), 1, 0),
        'pastos'    => array('Pastos y ganado', '🐑', 'Rebaños de ovejas y vacas.', array('comida' => 1.1, 'fibras' => 1.2), array(), array('ganado' => 1.5), 1, 0),
        'puerto'    => array('Puerto natural', '⚓', 'Una bahía resguardada que atrae barcos.', array(), array(), array('fiebre' => 1.2), 1.1, 0.1),
        'remota'    => array('Isla remota', '🧭', 'Lejos de las rutas: poco comercio, pocas visitas y menos contagios.', array(), array(), array('fiebre' => 0.6, 'gripe' => 0.7, 'viruela' => 0.6, 'sarampion' => 0.7), 0.6, -0.15),
        'arrecifes' => array('Arrecifes', '🪸', 'Barreras de coral: frenan las olas, pero también a algunos barcos.', array('comida' => 1.1), array('maremoto' => 0.6, 'rey_marino' => 0.7), array(), 1, -0.05),
    );
}

define('CIUDAD_TERRENO_TECHO', 1.25);   // techo = multiplicador × 125% del consumo (solo si el multiplicador baja de 0,8)

/** Perfil de terreno de la isla (cacheado por fila). */
function ciudad_terreno($c)
{
    $__mk = ciudad_memo_clave(array('ter', isset($c['terreno']) ? (string)$c['terreno'] : ''));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    $j = isset($c['terreno']) && $c['terreno'] !== '' && $c['terreno'] !== null ? json_decode($c['terreno'], true) : null;
    $bi = ciudad_biomas(); $ra = ciudad_rasgos_terreno();
    $bioma = is_array($j) && isset($bi[$j['bioma'] ?? '']) ? $j['bioma'] : '';
    $rasgos = is_array($j) && isset($j['rasgos']) && is_array($j['rasgos']) ? array_values(array_intersect($j['rasgos'], array_keys($ra))) : array();
    $out = array('definido' => $bioma !== '', 'bioma' => $bioma, 'rasgos' => $rasgos, 'factor' => array(), 'techo' => array(),
        'desastres' => array(), 'brotes' => array(), 'turismo' => 1, 'apertura' => 0);
    if ($bioma === '') return ciudad_memo_set($__mk, $out);
    $fuentes = array(array($bi[$bioma][3], $bi[$bioma][4], $bi[$bioma][5], $bi[$bioma][6], 0));
    foreach ($rasgos as $r) $fuentes[] = array($ra[$r][3], $ra[$r][4], $ra[$r][5], $ra[$r][6], $ra[$r][7]);
    if (!in_array('minas', $rasgos, true)) $fuentes[] = array(array('gemas' => 0.2), array(), array(), 1, 0);   // sin superficie minera
    foreach ($fuentes as $f) {
        foreach ($f[0] as $k => $v) $out['factor'][$k] = round(($out['factor'][$k] ?? 1) * $v, 3);
        foreach ($f[1] as $k => $v) $out['desastres'][$k] = round(($out['desastres'][$k] ?? 1) * $v, 3);
        foreach ($f[2] as $k => $v) $out['brotes'][$k] = round(($out['brotes'][$k] ?? 1) * $v, 3);
        $out['turismo'] *= $f[3];
        $out['apertura'] += $f[4];
    }
    foreach (ciudad_recursos() as $k => $r) {
        $fx = $out['factor'][$k] ?? 1;
        if ($r[1] !== 'materia' && $fx < 0.8) $out['techo'][$k] = (int)round(100 * $fx * CIUDAD_TERRENO_TECHO);
    }
    $out['turismo'] = round($out['turismo'], 3);
    return ciudad_memo_set($__mk, $out);
}

/** Sugerencia de terreno a partir del lore, las zonas y los habitantes de la ficha de la isla (para el staff). */
function ciudad_terreno_sugerencia($isla_id)
{
    global $db;
    if (!$db->table_exists('op_islas')) return null;
    $cols = 'zonas, habitantes' . ($db->field_exists('lore', 'op_islas') ? ', lore' : '');
    $r = $db->fetch_array($db->query("SELECT $cols FROM " . TABLE_PREFIX . "op_islas WHERE isla_id = '" . (int)$isla_id . "' LIMIT 1"));
    if (!$r) return null;
    $t = mb_strtolower(strip_tags(implode(' ', array_map('strval', $r))));
    if (trim($t) === '') return null;
    // Palabras completas (no trozos: «mina» no debe saltar con «camina» ni «río» con «señorío»)
    $reglas_b = array(
        'desierto' => 'desiert\w*|dunas?|arenales|[áa]rid[oa]s?|oasis',
        'polar' => 'nieves?|nevad\w*|hielos?|helad[oa]s?|glaciar\w*|invernal\w*|polar\w*|congelad\w*|tundras?',
        'volcanica' => 'volc[áa]n\w*|lava|magma|cenizas?',
        'tropical' => 'selvas?|jungla\w*|tropical\w*|palmeras?',
        'pantanosa' => 'pantan\w*|ci[ée]nagas?|manglar\w*|marismas?',
        'montanosa' => 'monta[ñn]as?|monta[ñn]os[oa]s?|cordillera\w*|acantilad\w*|cumbres?',
        'pradera' => 'praderas?|llanuras?|trigales?|trigo|granjas?|cosechas?',
    );
    $reglas_r = array(
        'minas' => 'minas?|miner[oaí]\w*|canteras?|yacimientos?',
        'salinas' => 'salinas?',
        'rio' => 'r[íi]os?|manantial\w*|lagos?|cascadas?',
        'bosques' => 'bosques?|arboledas?|forestal\w*',
        'pesca' => 'pesca\w*|pescador\w*|caladeros?',
        'pastos' => 'ganado|ganader\w*|pastos?|reba[ñn]os?|ovejas?|vacas?',
        'puerto' => 'puertos?|bah[íi]as?|muelles?',
        'arrecifes' => 'arrecifes?|corales?',
        'remota' => 'remota|inexplorada|perdida en el mar',
    );
    $cuenta = function ($re) use ($t, &$vistas) {
        if (!preg_match_all('/(*UCP)\b(?:' . $re . ')\b/iu', $t, $mm)) return 0;
        foreach ($mm[0] as $w) $vistas[] = $w;
        return count($mm[0]);
    };
    $mejor = 'templado'; $max = 1; $vistas = array();   // el bioma necesita al menos 2 menciones
    foreach ($reglas_b as $bk => $re) { $n = $cuenta($re); if ($n > $max) { $max = $n; $mejor = $bk; } }
    $ras = array();
    foreach ($reglas_r as $k => $re) if ($cuenta($re) > 0) $ras[] = $k;
    return array('bioma' => $mejor, 'rasgos' => $ras, 'pistas' => array_values(array_unique($vistas)));
}

/** Para la página. */
function ciudad_terreno_estado($isla_id, $c, $es_staff)
{
    $t = ciudad_terreno($c);
    $bi = ciudad_biomas(); $ra = ciudad_rasgos_terreno(); $rec = ciudad_recursos();
    $fac = array();
    foreach ($t['factor'] as $k => $v) if (isset($rec[$k]) && abs($v - 1) >= 0.005) $fac[] = array('recurso' => $rec[$k][0], 'icono' => $rec[$k][2], 'factor' => $v, 'techo' => $t['techo'][$k] ?? null);
    return array(
        'definido' => $t['definido'], 'bioma' => $t['bioma'], 'rasgos' => $t['rasgos'],
        'bioma_nombre' => $t['definido'] ? $bi[$t['bioma']][0] : '', 'bioma_icono' => $t['definido'] ? $bi[$t['bioma']][1] : '', 'bioma_desc' => $t['definido'] ? $bi[$t['bioma']][2] : '',
        'factores' => $fac, 'turismo' => $t['turismo'], 'apertura' => $t['apertura'],
        'biomas' => $es_staff ? array_map(function ($b) { return array('nombre' => $b[0], 'icono' => $b[1], 'desc' => $b[2]); }, $bi) : null,
        'rasgos_cat' => array_map(function ($r) { return array('nombre' => $r[0], 'icono' => $r[1], 'desc' => $r[2]); }, $ra),
        'sugerencia' => $es_staff ? ciudad_terreno_sugerencia($isla_id) : null,
    );
}
