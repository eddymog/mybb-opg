<?php
/**
 * Desafíos semanales de las islas: la isla cambia cada semana y un gobierno que no reacciona se hunde.
 *
 * 1. Peticiones del pueblo: siempre hay (como mucho) una abierta. Una clase pide un cambio CONCRETO respecto
 *    a cómo está la isla ahora (subir una partida del presupuesto 5 puntos, recortar otra, bajar el tributo).
 *    Como son relativas y las clases quieren cosas opuestas, ninguna configuración fija las satisface.
 *    - Atendida (se cumple en algún cierre semanal antes de que venza): +1,5 de felicidad a esa clase
 *      durante 2 semanas y la «racha» de peticiones ignoradas vuelve a 0. La siguiente llega una semana después.
 *      Lo concedido es un compromiso: si se deshace en las 2 semanas siguientes, cuenta como promesa rota
 *      (mismo castigo que una petición ignorada).
 *    - Ignorada (vence a las 2 semanas): durante 4 semanas, −2 de felicidad a esa clase y +3 de rebelión,
 *      ×(1 + racha de ESA clase): la paciencia se agota. La siguiente llega en el acto.
 *      Cada clase reacciona a su manera: la baja se echa a la calle (rebelión ×1,5), la media protesta (×1)
 *      y la alta apenas se amotina (×0,3) pero se lleva el dinero: −8% de impuestos por cada desaire.
 *      Atender a una clase solo calma a esa clase (cada una lleva su propia racha).
 * 2. Coyunturas: cada semana, un 35% de que empiece una (como mucho 2 a la vez), de 3-4 semanas. Tienen
 *    efectos sobre la economía (producción, impuestos, consumo) que no se evitan, y efectos de felicidad
 *    y rebelión que SÍ se evitan con la respuesta adecuada (normalmente una partida del presupuesto
 *    al 20% o más). Como hay 8 partidas y suman 100, no se puede tener todo cubierto a la vez.
 *
 * Todo vive en op_ciudades.desafios (JSON): peticion, efectos (consecuencias de peticiones), coyuntura, racha, prox.
 */

if (!defined('IN_MYBB')) die('Direct initialization of this file is not allowed.');

define('CIUDAD_PET_PLAZO', 2);          // semanas para atender una petición
define('CIUDAD_PET_SUBE', 5);           // puntos de presupuesto que se piden
define('CIUDAD_PET_PREMIO_FEL', 1.5);   // por semana, a la clase que pidió
define('CIUDAD_PET_PREMIO_SEM', 2);
define('CIUDAD_PET_CASTIGO_FEL', 2);    // por semana, a la clase que pidió
define('CIUDAD_PET_CASTIGO_REB', 3);    // por semana
define('CIUDAD_PET_CASTIGO_SEM', 4);
define('CIUDAD_PET_RACHA', 1.0);        // cada petición ignorada seguida suma otra vez el castigo base (×1, ×2, ×3...)
define('CIUDAD_PET_ESCALADA_MAX', 6);  // las peticiones se radicalizan con cada una nueva, hasta este nivel
define('CIUDAD_PET_PARTIDA_MAX', 60);   // ninguna petición pide más de este % para una partida
define('CIUDAD_PET_FUGA', 0.92);        // impuestos × esto durante el castigo por cada desaire a la clase alta
define('CIUDAD_PET_FUGA_MAX', 0.8);     // entre todos los desaires, la fuga de capitales se lleva como mucho un 20%
define('CIUDAD_COY_PROB', 35);

// ─── Dinero del bolsillo del gobernador ─────────────────────────────────────
//
// Ingresar berries propios en el tesoro es legítimo (en las malas, la isla no tiene por qué ser
// autosuficiente), pero no puede comprarlo todo: cuanto más y más seguido se ingresa, más se pierde
// por el camino (intermediarios, sobornos, contables creativos). Con A = lo ingresado recientemente
// (se olvida un 25% cada semana) y R = 2 semanas de ingresos de la isla, de un ingreso x llega
// R × ln(1 + x / (R + A)). Un bache se cubre bien; mantener la isla a golpe de talonario, no:
// por mucho que se ingrese, a la larga no entra más de ~R × 25% por semana (la mitad de lo que recauda).
define('CIUDAD_APORTE_REF', 2);       // semanas de ingresos de la isla
define('CIUDAD_APORTE_OLVIDO', 0.25); // fracción de lo ingresado recientemente que se «olvida» cada semana
// Además, el dinero fácil calienta la economía y atrae a los buitres: mientras dura (A), cada semana
// inflación +0,3 × A/R (% semanal) y corrupción +1 × A/R. Un bache cubierto apenas se nota; vivir del talonario, sí.
define('CIUDAD_APORTE_INFLACION', 0.3);
define('CIUDAD_APORTE_CORRUPCION', 1);

// ─── Riqueza: hacerse rica debe ser muy difícil ─────────────────────────────
//
// Índice W según las semanas de ingresos que guarda el tesoro: 0 hasta 4 semanas, 1 a las 12, tope 1,5
// (16 semanas). Se calcula al cerrar la semana y se guarda (lo leen finanzas, rebelión y peticiones sin
// recalcular nada). Con W:
//   · los buitres: más coyunturas (+30 × W puntos de probabilidad) y piratas/escándalos ×(1 + 2W)
//   · la facción pide más: tributo × (1 + W)
//   · el pueblo pide más: peticiones con +2W de escalada y desaires ×(1 + 0,5W)
//   · la desigualdad agita más (ver ciudad_rebelion_estado)
define('CIUDAD_RIQ_DESDE', 4);       // semanas de ingresos en el tesoro a partir de las que se es «rico»
define('CIUDAD_RIQ_ESCALA', 8);      // semanas más para llegar a W = 1
define('CIUDAD_RIQ_MAX', 1.5);
define('CIUDAD_RIQ_COY', 30);        // puntos de probabilidad de coyuntura por W
define('CIUDAD_RIQ_BUITRES', 2);     // peso extra de piratas y escándalos por W

function ciudad_riqueza_calculo($tesoro, $ingresos)
{
    $sem = $ingresos > 0 ? $tesoro / $ingresos : 0;
    return array('semanas' => round($sem, 1), 'w' => round(max(0, min(CIUDAD_RIQ_MAX, ($sem - CIUDAD_RIQ_DESDE) / CIUDAD_RIQ_ESCALA)), 3));
}

/** Riqueza guardada al cerrar la semana: ['w', 'semanas']. */
function ciudad_riqueza($c)
{
    $d = ciudad_desafios($c);
    return array('w' => (float)($d['riqueza'] ?? 0), 'semanas' => (float)($d['riqueza_sem'] ?? 0));
}

/** Presión del dinero del gobernador: A/R (0 si no ha ingresado nada recientemente). Sin cálculos caros (lo usan economía e inflación). */
function ciudad_aporte_presion($c)
{
    $d = ciudad_desafios($c);
    $a = (float)($d['aporte'] ?? 0);
    $r = (float)($d['aporte_ref'] ?? 0);
    return $a > 0 && $r > 0 ? round($a / $r, 3) : 0;
}

/** Lo que llega al tesoro de un ingreso de $cant berries: ['llega', 'eficiencia' (%), 'ref', 'acumulado']. */
function ciudad_aporte_calculo($isla_id, $c, $cant)
{
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    $ing = $pob['total'] && ciudad_rec_activos($c) ? (int)ciudad_fin_estado($isla_id, $c, $pob)['total_ingresos'] : 0;
    $r = max(1000000, CIUDAD_APORTE_REF * $ing);
    $a = max(0, (float)(ciudad_desafios($c)['aporte'] ?? 0));
    $llega = $cant > 0 ? (int)floor($r * log(1 + $cant / ($r + $a))) : 0;
    return array('llega' => $llega, 'eficiencia' => $cant > 0 ? round(100 * $llega / $cant, 1) : round(100 * $r / ($r + $a), 1), 'ref' => (int)$r, 'acumulado' => (int)$a);
}

/** Apunta un ingreso (lo que salió del bolsillo, no lo que llegó). */
function ciudad_aporte_registrar($isla_id, $cant, $ref = 0)
{
    ciudad_cache_limpiar();
    $d = ciudad_desafios(ciudad_get($isla_id));
    $d['aporte'] = (float)($d['aporte'] ?? 0) + $cant;
    if ($ref > 0) $d['aporte_ref'] = (int)$ref;
    ciudad_desafios_guardar($isla_id, $d);
}

/** Cómo reacciona cada clase a una petición ignorada: [peso en la rebelión, impuestos ×]. */
function ciudad_pet_reaccion() { return array('alta' => array(0.3, CIUDAD_PET_FUGA), 'media' => array(1, 1), 'baja' => array(1.5, 1)); }

/** Castigo por desairar a una clase (petición ignorada o promesa rota), según su propia racha. */
function ciudad_pet_castigo($d, $clase)
{
    $racha = (int)($d['rachas'][$clase] ?? 0);
    $m = (1 + CIUDAD_PET_RACHA * $racha) * (1 + 0.5 * (float)($d['riqueza'] ?? 0));   // en una isla rica, negarse duele más
    $r = ciudad_pet_reaccion()[$clase] ?? array(1, 1);
    return array('fel' => -round(CIUDAD_PET_CASTIGO_FEL * $m, 2), 'reb' => round(CIUDAD_PET_CASTIGO_REB * $m * $r[0], 2), 'imp' => $r[1], 'racha' => $racha);
}

/** Aplica un desaire: añade el efecto y sube la racha de esa clase. */
function ciudad_pet_desaire(&$d, $clase, $texto)
{
    $k = ciudad_pet_castigo($d, $clase);
    $d['efectos'][] = array('texto' => $texto, 'clase' => $clase, 'fel' => $k['fel'], 'reb' => $k['reb'], 'imp' => $k['imp'], 'semanas' => CIUDAD_PET_CASTIGO_SEM);
    $d['rachas'][$clase] = $k['racha'] + 1;
    $d['racha'] = max($d['rachas']);
    return $d['rachas'][$clase];
}          // % por semana
define('CIUDAD_COY_MAX', 2);

/**
 * Ejes de leyes que el pueblo puede exigir: columna => [ministerio, catálogo, máximo, polo de cada clase
 * (al que empuja), citas [hacia arriba, hacia abajo]]. Las clases tiran hacia extremos opuestos.
 */
function ciudad_pet_ejes()
{
    return array(
        'eco_modelo'      => array('Modelo económico', 'ciudad_eco_modelos', 3, array('alta' => 0, 'baja' => 3),
            array('«Que el Estado reparta: los ricos ya han comido bastante.»', '«Dejad trabajar a quien sabe hacer dinero; el Estado solo estorba.»')),
        'sanidad_nivel'   => array('Sanidad', 'ciudad_sanidad_opciones', 3, array('alta' => 0, 'media' => 3, 'baja' => 3),
            array('«Un médico no debería ser un lujo.»', '«¿Por qué tengo que pagar yo el médico del vecino?»')),
        'educacion_nivel' => array('Educación', 'ciudad_educacion_opciones', 3, array('alta' => 3, 'media' => 3),
            array('«Una isla ignorante es una isla pobre.»', '«Las escuelas cuestan una fortuna y no sirven para nada.»')),
        'viv_nivel'       => array('Vivienda', 'ciudad_vivienda_opciones', 3, array('alta' => 0, 'baja' => 3),
            array('«Nadie debería dormir bajo una barca volcada.»', '«Que cada cual se busque su techo, como hicimos nosotros.»')),
        'defensa_nivel'   => array('Defensa', 'ciudad_defensa_opciones', 3, array('alta' => 3, 'baja' => 0),
            array('«Si vienen los piratas, ¿quién nos defiende? ¡Más soldados!»', '«Nuestros hijos no son carne de cañón: ¡fuera los cuarteles!»')),
        'amb_postura'     => array('Medioambiente', 'ciudad_ambiente_opciones', 3, array('alta' => 0, 'media' => 3),
            array('«Están arrasando los bosques de nuestros abuelos.»', '«Los árboles no dan de comer: hay que explotar la isla.»')),
        'codigo_penal'    => array('Código penal', 'ciudad_codigos_penales', 3, array('alta' => 3, 'baja' => 0),
            array('«Mano dura: que el que la haga, la pague.»', '«Encierran a un hombre por robar pan.»')),
        'condiciones'     => array('Prisiones', 'ciudad_condiciones', 4, array('alta' => 0, 'baja' => 4),
            array('«Los presos también son personas.»', '«¿Ahora pagamos hoteles a los criminales?»')),
        'comercio'        => array('Comercio exterior', 'ciudad_comercio_opciones', 2, array('alta' => 0, 'baja' => 2),
            array('«Los productos de fuera arruinan a nuestros artesanos.»', '«Abrid el puerto: más comercio, más riqueza.»')),
        'pol_inmigracion' => array('Inmigración', 'ciudad_inmigracion_opciones', 3, array('alta' => 0, 'baja' => 3),
            array('«Vienen a quitarnos el trabajo.»', '«Necesitamos brazos: abrid las puertas.»')),
    );
}

/** Puntos de presupuesto que se piden según la escalada: 5, 5, 10, 10, 15, 15, 20. */
function ciudad_pet_paso($escalada) { return min(20, 5 * (1 + (int)floor($escalada / 2))); }

/** Frases de cada partida cuando el pueblo pide más (o menos) gasto. */
function ciudad_pet_citas()
{
    return array(
        'seguridad' => array('«¡Ya no se puede pasear por el puerto sin que te roben la bolsa!»', '«Las patrullas pasean más que vigilan; queremos dormir tranquilos.»'),
        'sanidad'   => array('«En el hospital hay más ratas que médicos.»', '«Mi hijo lleva tres días con fiebre y nadie lo atiende.»'),
        'educacion' => array('«Nuestros hijos no saben leer ni una carta de navegación.»', '«La biblioteca tiene goteras y los maestros, hambre.»'),
        'festejos'  => array('«¡Trabajamos de sol a sol y no hay ni una fiesta en todo el año!»', '«Una isla sin música es una isla triste.»'),
        'ayudas'    => array('«En los muelles hay familias enteras durmiendo al raso.»', '«El comedor social cierra a mediodía: ya no queda sopa.»'),
        'obras'     => array('«Las calles son un barrizal y el muelle se cae a trozos.»', '«Ese puente va a matar a alguien cualquier día.»'),
        'laboral'   => array('«Otro muerto en el astillero. ¿Cuántos más?»', '«Trabajamos sin cuerdas, sin botas y sin nadie que mire.»'),
        'justicia'  => array('«Los jueces cobran más de los contrabandistas que del gobierno.»', '«Aquí el que roba poco va a la cárcel y el que roba mucho, a la mansión.»'),
    );
}

/** Coyunturas: clave => [nombre, icono, texto, efectos, respuesta, peso]. */
function ciudad_coy_catalogo()
{
    // efectos: fel [alta, media, baja] por semana, reb por semana, prod [tipo|recurso => factor], impuestos (factor), consumo [recurso => factor],
    //          dano (durabilidad a 2 edificios al empezar). Con respuesta se anulan fel y reb (lo económico se queda).
    // respuesta: lista de alternativas [partida, % mínimo] (basta una) o ['tributo_max', nivel]
    return array(
        'cosecha'    => array('Mala cosecha', '🌾', 'Las lluvias han podrido los campos: la producción propia de comida y grano cae un 35%.',
            array('fel' => array(0, -0.5, -1.5), 'prod' => array('comida' => 0.65, 'grano' => 0.65)), array(array('ayudas', 20)), 10),
        'crisis'     => array('Crisis comercial', '📉', 'Los barcos mercantes evitan la zona: los impuestos rinden un 20% menos.',
            array('fel' => array(-1.5, -0.5, 0), 'impuestos' => 0.8), array(array('tributo_max', 1)), 8),
        'piratas'    => array('Piratas merodeando', '🏴‍☠️', 'Una flota pirata ronda la isla y saquea los barcos que llegan.',
            array('fel' => array(-1, -0.5, 0), 'reb' => 2), array(array('seguridad', 20)), 10),
        'calor'      => array('Ola de calor e insalubridad', '🐀', 'El calor pudre el agua y las basuras: se gastan más medicinas y agua.',
            array('fel' => array(-0.5, -1, -1), 'consumo' => array('agua' => 1.3, 'medicinas' => 1.5)), array(array('sanidad', 20)), 8),
        'agitadores' => array('Agitadores en las tabernas', '📢', 'Unos oradores recorren las tabernas llamando a echar al gobernador.',
            array('reb' => 2.5), array(array('festejos', 20), array('justicia', 20)), 9),
        'temporal'   => array('Temporal', '⛈️', 'Un temporal golpea la isla: daña dos edificios y deja calles y muelles destrozados.',
            array('fel' => array(-0.5, -0.5, -0.5), 'dano' => 15), array(array('obras', 20)), 7),
        'huelga'     => array('Huelga general', '✊', 'Los trabajadores se plantan: la producción propia baja un 25% y los impuestos un 10%.',
            array('fel' => array(-0.5, 0, -1), 'reb' => 1, 'prod' => array('basico' => 0.75, 'lujo' => 0.75), 'impuestos' => 0.9), array(array('laboral', 20), array('ayudas', 25)), 8),
        'escandalo'  => array('Escándalo de corrupción', '🗞️', 'Un panfleto acusa a los funcionarios de quedarse con el dinero público.',
            array('fel' => array(-1, -1, -0.5), 'reb' => 1.5), array(array('justicia', 20)), 7),
        'refugiados' => array('Llegada de refugiados', '🚣', 'Botes llenos de refugiados de una isla en guerra: más bocas que alimentar.',
            array('fel' => array(0, -0.5, -1), 'reb' => 1, 'consumo' => array('comida' => 1.15, 'agua' => 1.15)), array(array('ayudas', 20)), 7),
        'aburrimiento' => array('La alta sociedad se aburre', '🥱', 'Los ricos se quejan de que en esta isla no pasa nada digno de su presencia.',
            array('fel' => array(-2, 0, 0)), array(array('festejos', 15), array('educacion', 20)), 6),
        'feria'      => array('Feria de mercaderes', '🎪', 'Mercaderes de todo el mar llegan a la isla: los impuestos rinden un 15% más.',
            array('impuestos' => 1.15, 'fel' => array(0.5, 0.5, 0.5)), array(), 5),
        // Ampliación (2026-12-10)
        'cazarrecompensas' => array('Cazarrecompensas en la isla', '🎯', 'Una cuadrilla de cazarrecompensas busca a un pirata escondido entre los vecinos: registros, tiroteos y delaciones.',
            array('fel' => array(-0.3, -0.8, -0.5), 'reb' => 1), array(array('seguridad', 15), array('justicia', 20)), 7),
        'boda'       => array('Boda de la nobleza', '💍', 'Dos grandes familias celebran una boda por todo lo alto: se dispara el consumo de lujo.',
            array('fel' => array(1, 0, -0.3), 'impuestos' => 1.05, 'consumo' => array('licores' => 1.4, 'especias' => 1.3, 'sedas' => 1.3, 'joyas' => 1.3)), array(), 5),
        'oro'        => array('Fiebre del oro', '🪙', 'Han encontrado un filón: llegan buscavidas, se dispara la minería y la ley no da abasto.',
            array('fel' => array(0, 0.3, 0.5), 'reb' => 1, 'impuestos' => 1.1, 'prod' => array('gemas' => 2, 'comida' => 0.9)), array(array('justicia', 15)), 5),
        'gremios'    => array('Gremios en pie de guerra', '🔨', 'Los gremios artesanos acusan a los mercaderes extranjeros de arruinarlos y paran los talleres.',
            array('fel' => array(0, -1, -0.3), 'prod' => array('basico' => 0.9)), array(array('laboral', 15), array('obras', 20)), 7),
        'motin'      => array('Motín en la prisión', '⛓️', 'Los presos se amotinan y toman un ala de la cárcel.',
            array('fel' => array(-0.5, -0.5, 0), 'reb' => 2), array(array('justicia', 20), array('seguridad', 20)), 6),
        'leva'       => array('Leva de la Marina', '⚓', 'La Marina recluta a la fuerza a jóvenes de la isla para su guerra contra los piratas.',
            array('fel' => array(0, -0.6, -1.2), 'prod' => array('basico' => 0.93)), array(array('ayudas', 15)), 6),
        'navidad'    => array('Festival de invierno', '🎆', 'Hogueras, villancicos y mercadillos: la gente sale a la calle y gasta.',
            array('fel' => array(0.3, 0.6, 0.6), 'impuestos' => 1.05, 'consumo' => array('licores' => 1.3, 'comida' => 1.1)), array(), 4),
    );
}

function ciudad_desafios($c)
{
    $d = isset($c['desafios']) && $c['desafios'] !== '' && $c['desafios'] !== null ? json_decode($c['desafios'], true) : null;
    if (!is_array($d)) $d = array();
    return $d + array('peticion' => null, 'efectos' => array(), 'coyuntura' => array(), 'racha' => 0, 'rachas' => array(), 'prox' => 0, 'compromiso' => null, 'escalada' => 0, 'fatiga' => array());
}

function ciudad_desafios_guardar($isla_id, $d)
{
    global $db;
    $db->update_query('op_ciudades', array('desafios' => $db->escape_string(json_encode($d, JSON_UNESCAPED_UNICODE))), "isla_id='" . (int)$isla_id . "'");
    ciudad_cache_limpiar();
}

/** ¿Se cumple la respuesta de una coyuntura con la isla como está? */
function ciudad_coy_respondida($c, $cfg)
{
    if (!$cfg[4]) return false;
    $rep = ciudad_pres_reparto($c);
    foreach ($cfg[4] as $alt) {
        if ($alt[0] === 'tributo_max') { if ((int)$c['tributo'] <= $alt[1]) return true; continue; }
        if (($rep[$alt[0]] ?? 0) >= $alt[1]) return true;
    }
    return false;
}

/** Texto de la respuesta de una coyuntura. */
function ciudad_coy_respuesta_txt($cfg)
{
    $pt = ciudad_pres_partidas();
    $tr = ciudad_fel_tributos();
    $alts = array();
    foreach ($cfg[4] as $alt) {
        $alts[] = $alt[0] === 'tributo_max' ? 'tributo como mucho «' . mb_strtolower($tr[$alt[1]][0]) . '»' : 'presupuesto de ' . mb_strtolower($pt[$alt[0]][0]) . ' al ' . $alt[1] . '% o más';
    }
    return implode(' o ', $alts);
}

/** ¿Se cumple la petición? */
function ciudad_pet_cumplida($c, $p)
{
    if ($p['tipo'] === 'tributo_baja') return (int)$c['tributo'] <= (int)$p['objetivo'];
    if ($p['tipo'] === 'ley') return (int)$p['dir'] > 0 ? (int)($c[$p['col']] ?? 0) >= (int)$p['objetivo'] : (int)($c[$p['col']] ?? 0) <= (int)$p['objetivo'];
    $v = ciudad_pres_reparto($c)[$p['partida']] ?? 0;
    return $p['tipo'] === 'sube' ? $v >= (int)$p['objetivo'] : $v <= (int)$p['objetivo'];
}

/** Elige una petición nueva según el estado de la isla. */
function ciudad_pet_nueva($isla_id, $c, $semana, $anterior, $escalada = 0)
{
    $paso = ciudad_pet_paso($escalada);
    $clases = ciudad_clases();
    $partidas = ciudad_pres_partidas();
    $rep = ciudad_pres_reparto($c);
    $eco = ciudad_economia($c);
    $reb = (float)$c['rebelion'];
    $brotes = count(ciudad_brotes($isla_id));
    $dur = array();
    foreach (ciudad_edificios($isla_id) as $e) if ((int)$e['grado'] > 0) $dur[] = ciudad_durabilidad($e);
    $dur_media = $dur ? array_sum($dur) / count($dur) : 100;
    $foco = array(
        'seguridad' => ($eco['crimen'] > 10 || $reb > 15) ? 3 : 1,
        'justicia'  => ($eco['corrupcion'] > 10 || $eco['crimen'] > 10) ? 3 : 1,
        'sanidad'   => $brotes ? 3 : 1,
        'obras'     => $dur_media < 80 ? 3 : 1,
    );
    $cand = array();
    $i = 0;
    foreach ($clases as $ck => $cl) {
        foreach ($partidas as $pk => $pt) {
            $interes = $pt[3][$i];
            if ($interes <= 0 || $rep[$pk] >= CIUDAD_PET_PARTIDA_MAX) continue;
            if ($anterior && ($anterior['partida'] ?? '') === $pk) continue;   // no repetir la misma partida seguida
            $cand[] = array('w' => $interes * ($foco[$pk] ?? 1) * 10, 'clase' => $ck, 'tipo' => 'sube', 'partida' => $pk, 'objetivo' => min(CIUDAD_PET_PARTIDA_MAX, $rep[$pk] + $paso));
        }
        $i++;
    }
    // La clase alta quiere recortes en lo que paga y no disfruta
    foreach (array('ayudas', 'festejos') as $pk) {
        if ($rep[$pk] >= CIUDAD_PET_SUBE && (!$anterior || ($anterior['partida'] ?? '') !== $pk)) {
            $cand[] = array('w' => 4, 'clase' => 'alta', 'tipo' => 'baja', 'partida' => $pk, 'objetivo' => max(0, $rep[$pk] - $paso));
        }
    }
    // Gasto alto o déficit: la clase a la que menos le importa una partida grande pide recortarla
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    $fin = ciudad_fin_estado($isla_id, $c, $pob);
    $deficit = $fin['neto'] < 0 || (int)$c['tesoro'] < 0;
    $ck_ = array_keys($clases);
    foreach ($partidas as $pk => $pt) {
        if ($rep[$pk] < 15 || ($anterior && ($anterior['partida'] ?? '') === $pk)) continue;
        $min = 0;
        foreach ($ck_ as $j => $k) if ($pt[3][$j] < $pt[3][$min]) $min = $j;
        $cand[] = array('w' => $rep[$pk] / 10 * ($deficit ? 4 : 1), 'clase' => $ck_[$min], 'tipo' => 'baja', 'partida' => $pk, 'objetivo' => max(0, $rep[$pk] - $paso), 'deficit' => $deficit);
    }
    // Leyes: cada clase empuja hacia su extremo. Al principio, un paso; con la escalada alta, directamente al extremo.
    // Su peso crece con la escalada: cuanto más dura el mandato, más radical es lo que se pide.
    foreach (ciudad_pet_ejes() as $col => $ej) {
        if ($anterior && ($anterior['partida'] ?? '') === 'ley:' . $col) continue;
        $actual = (int)($c[$col] ?? 0);
        foreach ($ej[3] as $ck => $polo) {
            if ($actual === $polo) continue;
            $dir = $polo > $actual ? 1 : -1;
            $obj = $escalada >= 4 ? $polo : $actual + $dir;
            $cand[] = array('w' => 3 * (1 + $escalada / 2), 'clase' => $ck, 'tipo' => 'ley', 'partida' => 'ley:' . $col, 'col' => $col, 'dir' => $dir, 'objetivo' => $obj);
        }
    }
    // Las clases media y baja piden bajar el tributo si es medio o alto
    if ((int)$c['tributo'] >= 2 && (!$anterior || $anterior['tipo'] !== 'tributo_baja')) {
        $cand[] = array('w' => 3 * (int)$c['tributo'], 'clase' => mt_rand(0, 1) ? 'baja' : 'media', 'tipo' => 'tributo_baja', 'partida' => '', 'objetivo' => (int)$c['tributo'] - 1);
    }
    if (!$cand) return null;
    $tot = 0;
    foreach ($cand as $x) $tot += $x['w'];
    $r = mt_rand(1, max(1, (int)round($tot * 100))) / 100;
    $p = $cand[count($cand) - 1];
    foreach ($cand as $x) { $r -= $x['w']; if ($r <= 0) { $p = $x; break; } }

    $cn = $clases[$p['clase']][0];
    if ($p['tipo'] === 'tributo_baja') {
        $tr = ciudad_fel_tributos();
        $p['texto'] = "$cn exige bajar el tributo: «Entre lo que nos quitan y lo que cuesta el pan, no llegamos a fin de mes.»";
        $p['pide'] = 'Baja el tributo a «' . mb_strtolower($tr[$p['objetivo']][0]) . '» o menos';
    } elseif ($p['tipo'] === 'ley') {
        $ej = ciudad_pet_ejes()[$p['col']];
        $cat = call_user_func($ej[1]);
        $nom = $cat[$p['objetivo']][0];
        $extremo = (int)$p['objetivo'] === 0 || (int)$p['objetivo'] === $ej[2];
        $p['texto'] = "$cn exige " . ($extremo ? 'llevar ' : 'cambiar ') . mb_strtolower($ej[0]) . ' a «' . $nom . '»: ' . $ej[4][$p['dir'] > 0 ? 0 : 1];
        $p['pide'] = $ej[0] . ': «' . $nom . '»' . ($extremo ? '' : ' o más allá') . ' (ahora «' . $cat[(int)($c[$p['col']] ?? 0)][0] . '»)';
    } elseif ($p['tipo'] === 'sube') {
        $citas = ciudad_pet_citas()[$p['partida']];
        $p['texto'] = "$cn pide más presupuesto de " . mb_strtolower($partidas[$p['partida']][0]) . ': ' . $citas[mt_rand(0, count($citas) - 1)];
        $p['pide'] = 'Sube ' . mb_strtolower($partidas[$p['partida']][0]) . ' al ' . $p['objetivo'] . '% o más (ahora ' . $rep[$p['partida']] . '%)';
    } else {
        $p['texto'] = "$cn protesta por el gasto en " . mb_strtolower($partidas[$p['partida']][0]) . ': ' . (!empty($p['deficit']) ? '«¡Las arcas están vacías y seguimos gastando como si nada!»' : '«¿Por qué tenemos que pagar nosotros la fiesta de todos?»');
        $p['pide'] = 'Baja ' . mb_strtolower($partidas[$p['partida']][0]) . ' al ' . $p['objetivo'] . '% o menos (ahora ' . $rep[$p['partida']] . '%)';
    }
    unset($p['w'], $p['deficit']);
    $p['creada'] = (int)$semana;
    $p['vence'] = (int)$semana + CIUDAD_PET_PLAZO * 604800;
    return $p;
}

/** Modificadores económicos de las coyunturas activas (se suman a los de los brotes). */
function ciudad_desafios_mods($isla_id)
{
    $__mk = ciudad_memo_clave(array('dsm', (int)$isla_id));
    if (($__m = ciudad_memo_get($__mk)) !== null) return $__m;
    $out = array('consumo' => array(), 'produccion' => array(), 'impuestos' => 1.0);
    $c = ciudad_get($isla_id);
    if (ciudad_rec_activos($c)) {
        $cat = ciudad_coy_catalogo();
        $rec = ciudad_recursos();
        $fuga = 1.0;
        foreach (ciudad_desafios($c)['efectos'] as $e) if ((int)$e['semanas'] > 0 && isset($e['imp']) && (float)$e['imp'] > 0) $fuga *= (float)$e['imp'];   // fuga de capitales
        $out['impuestos'] *= max(CIUDAD_PET_FUGA_MAX, $fuga);
        foreach (ciudad_desafios($c)['coyuntura'] as $co) {
            if (!isset($cat[$co['clave']]) || (int)$co['semanas'] < 1) continue;
            $ef = $cat[$co['clave']][3];
            foreach ($ef['prod'] ?? array() as $k => $f) {
                foreach ($rec as $rk => $r) if ($rk === $k || $r[1] === $k) $out['produccion'][$rk] = ($out['produccion'][$rk] ?? 1) * $f;
            }
            foreach ($ef['consumo'] ?? array() as $rk => $f) $out['consumo'][$rk] = ($out['consumo'][$rk] ?? 1) * $f;
            if (isset($ef['impuestos'])) $out['impuestos'] *= $ef['impuestos'];
        }
    }
    return ciudad_memo_set($__mk, $out);
}

/** Efectos de felicidad de los desafíos (para ciudad_felicidad_efectos): lista de [clase, puntos, motivo]. */
function ciudad_desafios_felicidad($c)
{
    $out = array();
    if (!ciudad_rec_activos($c)) return $out;
    $d = ciudad_desafios($c);
    foreach ($d['efectos'] as $e) if ((int)$e['semanas'] > 0 && (float)$e['fel'] != 0) $out[] = array($e['clase'], (float)$e['fel'], $e['texto'] . ' (quedan ' . (int)$e['semanas'] . ' sem.)');
    $cat = ciudad_coy_catalogo();
    $claves = array_keys(ciudad_clases());
    foreach ($d['coyuntura'] as $co) {
        if (!isset($cat[$co['clave']]) || (int)$co['semanas'] < 1) continue;
        $cfg = $cat[$co['clave']];
        if (empty($cfg[3]['fel'])) continue;
        $resp = ciudad_coy_respondida($c, $cfg);
        foreach ($claves as $i => $k) {
            $v = (float)$cfg[3]['fel'][$i];
            if ($v < 0 && $resp) continue;   // la respuesta evita el malestar
            if ($v != 0) $out[] = array($k, $v, $cfg[1] . ' ' . $cfg[0] . ($v < 0 ? ' (sin respuesta)' : ''));
        }
    }
    return $out;
}

/** Líneas de rebelión de los desafíos (para ciudad_rebelion_estado). */
function ciudad_desafios_rebelion($c)
{
    $out = array();
    if (!ciudad_rec_activos($c)) return $out;
    $d = ciudad_desafios($c);
    foreach ($d['efectos'] as $e) if ((int)$e['semanas'] > 0 && (float)$e['reb'] != 0) $out[] = array('motivo' => $e['texto'] . ' (quedan ' . (int)$e['semanas'] . ' sem.)', 'puntos' => (float)$e['reb']);
    $cat = ciudad_coy_catalogo();
    foreach ($d['coyuntura'] as $co) {
        if (!isset($cat[$co['clave']]) || (int)$co['semanas'] < 1) continue;
        $cfg = $cat[$co['clave']];
        if (!empty($cfg[3]['reb']) && !ciudad_coy_respondida($c, $cfg)) $out[] = array('motivo' => $cfg[1] . ' ' . $cfg[0] . ' (sin respuesta)', 'puntos' => (float)$cfg[3]['reb']);
    }
    return $out;
}

/** Worldtick (al final de la semana de la isla): resuelve la petición, envejece efectos y lanza nuevos desafíos. */
function ciudad_desafios_cerrar_semana($isla_id, $semana)
{
    global $db;
    $c = ciudad_get($isla_id);
    if (!ciudad_rec_activos($c) || (int)$c['owner_uid'] < 1) return;
    $d = ciudad_desafios($c);
    if ((int)($d['owner'] ?? 0) !== (int)$c['owner_uid']) $d = array('peticion' => null, 'efectos' => array(), 'coyuntura' => array(), 'racha' => 0, 'prox' => 0);   // gobernador nuevo: borrón y cuenta nueva
    $d['owner'] = (int)$c['owner_uid'];
    $clases = ciudad_clases();
    // Riqueza de la isla (la usan esta misma semana las peticiones y coyunturas, y la próxima finanzas y rebelión)
    $riq = ciudad_riqueza_calculo((int)$c['tesoro'], (int)ciudad_fin_estado($isla_id, $c, ciudad_poblacion($c, ciudad_tamano($c)))['total_ingresos']);
    $d['riqueza'] = $riq['w']; $d['riqueza_sem'] = $riq['semanas'];

    // 1. Envejecer lo que ya se ha aplicado esta semana
    foreach ($d['efectos'] as $k => $e) { $d['efectos'][$k]['semanas'] = (int)$e['semanas'] - 1; if ($d['efectos'][$k]['semanas'] < 1) unset($d['efectos'][$k]); }
    $cat = ciudad_coy_catalogo();
    foreach ($d['coyuntura'] as $k => $co) {
        $d['coyuntura'][$k]['semanas'] = (int)$co['semanas'] - 1;
        if ($d['coyuntura'][$k]['semanas'] < 1) {
            if (isset($cat[$co['clave']])) ciudad_log($isla_id, 0, $cat[$co['clave']][1] . ' Termina: ' . $cat[$co['clave']][0] . '.');
            unset($d['coyuntura'][$k]);
        }
    }
    $d['efectos'] = array_values($d['efectos']);
    $d['coyuntura'] = array_values($d['coyuntura']);

    // 1a. Fatiga de las leyes de orden: semanas seguidas activas (al quitarlas, se recupera de golpe)
    $pol_int = ciudad_politica($c)['interior'];
    $fat = array();
    foreach (ciudad_fatiga_cfg() as $lk => $x) if (!empty($pol_int[$lk])) $fat[$lk] = (int)($d['fatiga'][$lk] ?? 0) + 1;
    $d['fatiga'] = $fat;
    $d['aporte'] = round((float)($d['aporte'] ?? 0) * (1 - CIUDAD_APORTE_OLVIDO));

    // 1b. Compromiso de la última petición atendida: ¿se mantiene?
    $co = $d['compromiso'];
    if ($co) {
        if (!ciudad_pet_cumplida($c, $co)) {
            $cn = mb_strtolower($clases[$co['clase']][0]);
            ciudad_pet_desaire($d, $co['clase'], 'Promesa rota (' . $cn . ')');
            $d['compromiso'] = null;
            ciudad_log($isla_id, 0, '🤥 Promesa rota: se concedió «' . $co['pide'] . "» ($cn) y se ha deshecho antes de tiempo. La gente no olvida.");
        } elseif ((int)$semana >= (int)$co['hasta']) {
            $d['compromiso'] = null;
        }
    }

    // 2. Petición abierta: ¿atendida o vencida?
    $p = $d['peticion'];
    $anterior = $p;
    if ($p) {
        $cn = mb_strtolower($clases[$p['clase']][0]);
        if (ciudad_pet_cumplida($c, $p)) {
            $d['efectos'][] = array('texto' => 'Petición atendida (' . $cn . ')', 'clase' => $p['clase'], 'fel' => CIUDAD_PET_PREMIO_FEL, 'reb' => 0, 'semanas' => CIUDAD_PET_PREMIO_SEM);
            $d['rachas'][$p['clase']] = 0;
            $d['racha'] = $d['rachas'] ? max($d['rachas']) : 0;
            $d['peticion'] = null;
            $d['compromiso'] = array('tipo' => $p['tipo'], 'partida' => $p['partida'], 'col' => $p['col'] ?? '', 'dir' => $p['dir'] ?? 0, 'objetivo' => $p['objetivo'], 'clase' => $p['clase'], 'pide' => $p['pide'], 'hasta' => (int)$semana + 2 * 604800);
            $d['prox'] = (int)$semana + 604800;
            ciudad_log($isla_id, 0, '✅ Petición atendida: ' . $p['pide'] . " ($cn). La gente lo agradece.");
        } elseif ((int)$semana >= (int)$p['vence']) {
            $n_r = ciudad_pet_desaire($d, $p['clase'], 'Petición ignorada (' . $cn . ')');
            $d['peticion'] = null;
            $d['prox'] = (int)$semana;
            ciudad_log($isla_id, 0, '❌ Petición ignorada: ' . $p['pide'] . " ($cn)." . ($n_r > 1 ? " Ya van $n_r seguidas a la $cn: su paciencia se agota." : '') . ($p['clase'] === 'alta' ? ' Los ricos sacan su dinero de la isla.' : ''));
        }
    }

    // 3. Petición nueva
    if (!$d['peticion'] && (int)$semana >= (int)$d['prox']) {
        $n = ciudad_pet_nueva($isla_id, $c, $semana, $anterior, (int)($d['escalada'] ?? 0) + (int)round(2 * (float)($d['riqueza'] ?? 0)));   // en una isla rica, el pueblo pide más
        if ($n) {
            $d['escalada'] = min(CIUDAD_PET_ESCALADA_MAX, (int)($d['escalada'] ?? 0) + 1);
            $d['peticion'] = $n;
            ciudad_log($isla_id, 0, '📜 Nueva petición: ' . $n['pide'] . '. Plazo: ' . CIUDAD_PET_PLAZO . ' semanas.');
        }
    }

    // 4. Coyuntura nueva
    $w_riq = (float)($d['riqueza'] ?? 0);
    if (count($d['coyuntura']) < CIUDAD_COY_MAX && mt_rand(1, 100) <= CIUDAD_COY_PROB + CIUDAD_RIQ_COY * $w_riq) {   // la riqueza atrae a los buitres
        $activas = array();
        foreach ($d['coyuntura'] as $co) $activas[$co['clave']] = true;
        $pesos = array();
        $con_bandera = (int)ciudad_mundo($c)['bandera'] > 0;   // bajo una bandera pirata, ningún pirata se acerca
        foreach ($cat as $k => $cfg) if (!isset($activas[$k]) && !($k === 'piratas' && $con_bandera)) $pesos[$k] = (int)round($cfg[5] * (in_array($k, array('piratas', 'escandalo'), true) ? 1 + CIUDAD_RIQ_BUITRES * $w_riq : 1));
        $tot = array_sum($pesos);
        if ($tot > 0) {
            $r = mt_rand(1, $tot);
            foreach ($pesos as $k => $w) { $r -= $w; if ($r <= 0) break; }
            $cfg = $cat[$k];
            $d['coyuntura'][] = array('clave' => $k, 'semanas' => mt_rand(3, 4), 'inicio' => (int)$semana);
            ciudad_log($isla_id, 0, $cfg[1] . ' ' . $cfg[0] . ': ' . $cfg[2] . ($cfg[4] ? ' Respuesta: ' . ciudad_coy_respuesta_txt($cfg) . '.' : ''));
            if (!empty($cfg[3]['dano'])) {
                $cand = array();
                foreach (ciudad_edificios($isla_id) as $e) if (ciudad_edificio_activo($e)) $cand[] = $e;
                shuffle($cand);
                foreach (array_slice($cand, 0, 2) as $e) {
                    $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudad_edificios SET durabilidad = GREATEST(0, durabilidad - " . (float)$cfg[3]['dano'] . ") WHERE id = '" . (int)$e['id'] . "'");
                }
            }
        }
    }
    ciudad_desafios_guardar($isla_id, $d);
}

/** Para la página: petición abierta y coyunturas, con su estado de respuesta. */
function ciudad_desafios_estado($c)
{
    if (!ciudad_rec_activos($c) || (int)$c['owner_uid'] < 1) return null;
    $d = ciudad_desafios($c);
    $cat = ciudad_coy_catalogo();
    $out = array('peticion' => null, 'coyuntura' => array(), 'efectos' => $d['efectos'], 'racha' => (int)$d['racha'], 'escalada' => (int)$d['escalada'], 'escalada_max' => CIUDAD_PET_ESCALADA_MAX, 'riqueza' => ciudad_riqueza($c),
        'compromiso' => $d['compromiso'] ? array('pide' => $d['compromiso']['pide'], 'hasta' => (int)$d['compromiso']['hasta'], 'cumplido' => ciudad_pet_cumplida($c, $d['compromiso'])) : null);
    if ($d['peticion']) {
        $p = $d['peticion'];
        $out['peticion'] = array('texto' => $p['texto'], 'pide' => $p['pide'], 'vence' => (int)$p['vence'], 'cumplida' => ciudad_pet_cumplida($c, $p),
            'premio' => CIUDAD_PET_PREMIO_FEL * CIUDAD_PET_PREMIO_SEM, 'castigo_fel' => round(-ciudad_pet_castigo($d, $p['clase'])['fel'] * CIUDAD_PET_CASTIGO_SEM, 1),
            'castigo_reb' => round(ciudad_pet_castigo($d, $p['clase'])['reb'] * CIUDAD_PET_CASTIGO_SEM, 1),
            'castigo_imp' => round((1 - ciudad_pet_castigo($d, $p['clase'])['imp']) * 100), 'racha_clase' => (int)($d['rachas'][$p['clase']] ?? 0));
    }
    foreach ($d['coyuntura'] as $co) {
        if (!isset($cat[$co['clave']])) continue;
        $cfg = $cat[$co['clave']];
        $out['coyuntura'][] = array('nombre' => $cfg[0], 'icono' => $cfg[1], 'texto' => $cfg[2], 'semanas' => (int)$co['semanas'],
            'respuesta' => $cfg[4] ? ciudad_coy_respuesta_txt($cfg) : '', 'respondida' => $cfg[4] ? ciudad_coy_respondida($c, $cfg) : null);
    }
    return $out;
}

/**
 * Simulador (gobernador «atento»): atiende la petición abierta y responde a las coyunturas
 * moviendo puntos del presupuesto. Es un gobernador razonable, no óptimo.
 */
function ciudad_desafios_responder($isla_id)
{
    global $db;
    ciudad_cache_limpiar();
    $c = ciudad_get($isla_id);
    $d = ciudad_desafios($c);
    $rep = ciudad_pres_reparto($c);
    // El tributo que tenía al empezar: se recupera cuando ninguna crisis ni petición obliga a bajarlo
    if (!isset($GLOBALS['ciudad_sim_trib'][$isla_id])) $GLOBALS['ciudad_sim_trib'][$isla_id] = (int)$c['tributo'];
    $trib = $GLOBALS['ciudad_sim_trib'][$isla_id];
    // Lo que se puede gastar sin entrar en déficit (el presupuesto es un % de los ingresos brutos); con deuda, 10 puntos menos para ir pagándola
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    $fin = ciudad_fin_estado($isla_id, $c, $pob);
    // En las malas, el gobernador mete dinero de su bolsillo (hasta dejar un colchón de 4 semanas de ingresos)
    $bol = (float)($GLOBALS['ciudad_sim_bolsillo'][$isla_id] ?? 0);
    $colchon = 4 * max(1, $fin['total_ingresos']);
    if ($bol >= 1 && $fin['neto'] < 0 && (int)$c['tesoro'] < $colchon) {
        // Quiere que lleguen (colchón − tesoro), pero a plazos: como mucho R/2 por semana, que un ingreso
        // grande de golpe se pierde casi entero por el camino. Pone lo necesario (si le alcanza).
        $ap = ciudad_aporte_calculo($isla_id, $c, 0);
        $falta = min($colchon - (int)$c['tesoro'], 0.5 * $ap['ref']);
        $x = ($ap['ref'] + $ap['acumulado']) * (exp($falta / $ap['ref']) - 1);   // inverso de R·ln(1 + x/(R+A))
        $pon = (int)min($bol, max(1, $x));
        $llega = ciudad_aporte_calculo($isla_id, $c, $pon)['llega'];
        $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudades SET tesoro = tesoro + $llega WHERE isla_id = '" . (int)$isla_id . "'");
        ciudad_aporte_registrar($isla_id, $pon, $ap['ref']);
        $c = ciudad_get($isla_id);
        $GLOBALS['ciudad_sim_bolsillo'][$isla_id] = $bol - $pon;
        $GLOBALS['ciudad_sim_aportado'][$isla_id] = (int)($GLOBALS['ciudad_sim_aportado'][$isla_id] ?? 0) + $pon;
        ciudad_log($isla_id, 0, '🤖 El gobernador mete ' . ciudad_berries($pon) . ' de su bolsillo; llegan al tesoro ' . ciudad_berries($llega) . ' (' . round(100 * $llega / max(1, $pon)) . '%; le quedan ' . ciudad_berries($bol - $pon) . ').');
    }
    // Básicos que no llegan: los importa del tesoro (lo que falte esta semana), si le queda un colchón de 2 semanas de ingresos
    list($st_b, $est_b) = ciudad_rec_stock_actual($isla_id, $c, $pob);
    $compras = array(); $gasto_b = 0;
    foreach ($est_b['recursos'] as $rk => $rr) {
        if ($rr['tipo'] !== 'basico') continue;
        $uds = min((int)$rr['consumo'] - (int)$rr['servido'], (int)$rr['max'] - (int)$st_b[$rk]);
        if ($uds < 1) continue;
        $coste = $uds * (int)$rr['precio'];
        if ((int)$c['tesoro'] - $gasto_b - $coste < 2 * max(1, $fin['total_ingresos'])) continue;
        $st_b[$rk] += $uds; $gasto_b += $coste;
        $compras[] = ciudad_berries($uds) . ' de ' . mb_strtolower($rr['nombre']);
    }
    if ($compras) {
        $db->write_query("UPDATE " . TABLE_PREFIX . "op_ciudades SET tesoro = tesoro - " . (int)$gasto_b . ", rec_stock = '" . $db->escape_string(json_encode($st_b)) . "' WHERE isla_id = '" . (int)$isla_id . "'");
        ciudad_cache_limpiar();
        $c = ciudad_get($isla_id);
        $fin = ciudad_fin_estado($isla_id, $c, $pob);
        ciudad_log($isla_id, 0, '🤖 El gobernador importa ' . implode(', ', $compras) . ' por ' . ciudad_berries($gasto_b) . ' del tesoro.');
    }
    // ...y en una crisis se tira de reservas: hasta 1/8 del tesoro por semana
    $reserva = max(0, (int)$c['tesoro']) / 8;
    // Sin dinero, se suben los impuestos (y se pagan en felicidad); con el tesoro holgado, se vuelven a bajar
    $base_t = $GLOBALS['ciudad_sim_trib'][$isla_id];
    if ($fin['neto'] + $reserva < 0 && $base_t < 3) {
        $GLOBALS['ciudad_sim_trib'][$isla_id] = $base_t + 1;
        ciudad_log($isla_id, 0, '🤖 Las cuentas no salen: el gobernador sube el tributo a «' . mb_strtolower(ciudad_fel_tributos()[$base_t + 1][0]) . '».');
    } elseif ($base_t > 0 && (int)$c['tesoro'] > 8 * max(1, $fin['total_ingresos'])) {
        $GLOBALS['ciudad_sim_trib'][$isla_id] = $base_t - 1;
        ciudad_log($isla_id, 0, '🤖 El tesoro va holgado: el gobernador baja el tributo a «' . mb_strtolower(ciudad_fel_tributos()[$base_t - 1][0]) . '».');
    }
    $trib = $GLOBALS['ciudad_sim_trib'][$isla_id];
    $tope = (int)floor(array_sum($rep) + ($fin['neto'] + $reserva) * 100 / max(1, $fin['total_ingresos'])) - ((int)$c['tesoro'] < 0 ? 10 : 0);
    $tope = max(0, min(100, $tope));
    $fijas = array();   // partidas que no se tocan al hacer hueco
    $hueco = function ($tope) use (&$rep, &$fijas) {
        while (array_sum($rep) > $tope) {
            $mx = null;
            foreach ($rep as $k => $v) if (empty($fijas[$k]) && $v > 0 && ($mx === null || $v > $rep[$mx])) $mx = $k;
            if ($mx === null) return false;
            $rep[$mx] -= min($rep[$mx], array_sum($rep) - $tope);
        }
        return true;
    };
    $subir = function ($pk, $min) use (&$rep, &$fijas, $hueco, $tope) {
        if ($rep[$pk] >= $min) { $fijas[$pk] = true; return; }
        $antes = $rep;
        $rep[$pk] = $min;
        $fijas[$pk] = true;
        if (!$hueco(max($tope, 0))) { $rep = $antes; unset($fijas[$pk]); }   // no hay dinero: mejor ignorarla que endeudarse
    };
    // Lo prometido no se toca al hacer hueco (si no, sería una promesa rota)
    if ($d['compromiso'] && $d['compromiso']['tipo'] === 'sube') $fijas[$d['compromiso']['partida']] = true;
    // Orden público primero: con la rebelión subiendo, la guardia manda sobre todo lo demás
    $reb = (float)$c['rebelion'];
    $clases_n = ciudad_clases();
    if ($reb > 10) {
        $seg_obj = $reb > 25 ? 35 : 25;
        $antes_s = $rep['seguridad'];
        $subir('seguridad', $seg_obj);
        if ($rep['seguridad'] > $antes_s) ciudad_log($isla_id, 0, '🤖 Rebelión al ' . round($reb) . '%: el gobernador sube la seguridad al ' . $rep['seguridad'] . '%.');
        elseif ($rep['seguridad'] < $seg_obj) ciudad_log($isla_id, 0, '🤖 Rebelión al ' . round($reb) . '%: no hay dinero para subir la seguridad.');
    }
    $int = json_decode((string)$c['pol_interior'], true);
    if (!is_array($int)) $int = array();
    $int0 = $int;
    if ($reb > 30 && empty($int['marcial'])) { $int['marcial'] = 1; ciudad_log($isla_id, 0, '🤖 Rebelión al ' . round($reb) . '%: el gobernador declara la ley marcial.'); }
    elseif ($reb < 12 && !empty($int['marcial'])) { $int['marcial'] = 0; ciudad_log($isla_id, 0, '🤖 La rebelión baja al ' . round($reb) . '%: se levanta la ley marcial.'); }
    // ¿Hay una clase hundida? Entonces no se concede nada a la clase más contenta
    $felc = ciudad_felicidad_valores($c, $pob)['clases'];
    $c_min = $felc ? array_search(min($felc), $felc) : '';
    $c_max = $felc ? array_search(max($felc), $felc) : '';
    $hundida = $felc && min($felc) < CIUDAD_REB_CONTENTA_MIN_CLASE;
    // Por iniciativa propia: si una clase baja de 50, se le da su partida favorita; con corrupción, justicia
    if ($felc && $felc[$c_min] < 50) {
        $pts = ciudad_pres_partidas();
        $ci = array_search($c_min, array_keys(ciudad_clases()));
        $fav = null;
        foreach ($pts as $pk => $pt) if ($fav === null || $pt[3][$ci] > $pts[$fav][3][$ci]) $fav = $pk;
        $antes_f = $rep[$fav];
        $subir($fav, 20);
        if ($rep[$fav] > $antes_f) ciudad_log($isla_id, 0, '🤖 La ' . mb_strtolower($clases_n[$c_min][0]) . ' está al ' . round($felc[$c_min]) . '%: el gobernador sube ' . mb_strtolower($pts[$fav][0]) . ' al ' . $rep[$fav] . '%.');
        elseif ($rep[$fav] < 20) ciudad_log($isla_id, 0, '🤖 La ' . mb_strtolower($clases_n[$c_min][0]) . ' está al ' . round($felc[$c_min]) . '%, pero no hay dinero para ' . mb_strtolower($pts[$fav][0]) . '.');
    }
    if (ciudad_economia($c)['corrupcion'] > 10) {
        $antes_j = $rep['justicia'];
        $subir('justicia', 15);
        if ($rep['justicia'] > $antes_j) ciudad_log($isla_id, 0, '🤖 Corrupción al ' . round(ciudad_economia($c)['corrupcion']) . '%: el gobernador sube justicia y policía al ' . $rep['justicia'] . '%.');
    }

    $cat = ciudad_coy_catalogo();
    foreach ($d['coyuntura'] as $co) {
        $cfg = $cat[$co['clave']] ?? null;
        if (!$cfg || !$cfg[4]) continue;
        $alt = $cfg[4][0];
        if ($alt[0] === 'tributo_max') $trib = min($trib, $alt[1]);
        else $subir($alt[0], $alt[1]);
    }
    $leyes = array();
    foreach (array($d['compromiso'], $d['peticion']) as $ix => $p) {
        if (!$p) continue;
        // Petición nueva (no compromiso) de la clase más contenta mientras otra está hundida: se ignora
        if ($ix === 1 && $hundida && $p['clase'] === $c_max && $c_max !== $c_min) {
            if (empty($GLOBALS['ciudad_sim_avisada'][$isla_id][$p['creada']])) {
                $GLOBALS['ciudad_sim_avisada'][$isla_id][$p['creada']] = 1;
                ciudad_log($isla_id, 0, '🤖 El gobernador no atiende a la ' . mb_strtolower($clases_n[$p['clase']][0]) . ' mientras la ' . mb_strtolower($clases_n[$c_min][0]) . ' está hundida (' . round($felc[$c_min]) . '%).');
            }
            continue;
        }
        // Una ley que empuja hacia el extremo contrario al que quiere la clase más descontenta (si está por debajo de 50): no se concede
        if ($ix === 1 && $p['tipo'] === 'ley' && $felc && $felc[$c_min] < 50 && $p['clase'] !== $c_min) {
            $ejp = ciudad_pet_ejes()[$p['col']];
            if (isset($ejp[3][$c_min]) && $ejp[3][$c_min] !== $ejp[3][$p['clase']]) {
                if (empty($GLOBALS['ciudad_sim_avisada'][$isla_id][$p['creada']])) {
                    $GLOBALS['ciudad_sim_avisada'][$isla_id][$p['creada']] = 1;
                    ciudad_log($isla_id, 0, '🤖 El gobernador no concede «' . $p['pide'] . '»: perjudicaría a la ' . mb_strtolower($clases_n[$c_min][0]) . ' (' . round($felc[$c_min]) . '%).');
                }
                continue;
            }
        }
        if ($p['tipo'] === 'ley') {
            // No se concede algo que deshace lo que se prometió hace nada (sería una promesa rota)
            $cm = $d['compromiso'];
            if ($ix === 1 && $cm && $cm['tipo'] === 'ley' && $cm['col'] === $p['col']) {
                if (empty($GLOBALS['ciudad_sim_avisada'][$isla_id][$p['creada']])) {
                    $GLOBALS['ciudad_sim_avisada'][$isla_id][$p['creada']] = 1;
                    ciudad_log($isla_id, 0, '🤖 El gobernador no concede «' . $p['pide'] . '»: rompería lo prometido a la ' . mb_strtolower($clases_n[$cm['clase']][0]) . '.');
                }
                continue;
            }
            // ¿Se puede pagar? Se prueba la isla con la ley puesta (contando con lo que queda en el bolsillo)
            $reserva_b = $reserva + (float)($GLOBALS['ciudad_sim_bolsillo'][$isla_id] ?? 0) / 8;
            if ($ix === 1) {
                $c2 = $c; $c2[$p['col']] = (int)$p['objetivo']; $c2 = ciudad_huella($c2);
                $fin2 = ciudad_fin_estado($isla_id, $c2, $pob);
                if ($fin2['neto'] + $reserva_b < 0 && $fin2['neto'] < $fin['neto']) {
                    if (empty($GLOBALS['ciudad_sim_avisada'][$isla_id][$p['creada']])) {
                        $GLOBALS['ciudad_sim_avisada'][$isla_id][$p['creada']] = 1;
                        ciudad_log($isla_id, 0, '🤖 El gobernador no concede «' . $p['pide'] . '»: no hay dinero para pagarla (' . ciudad_berries($fin2['neto'] - $fin['neto']) . ' por semana).');
                    }
                    continue;
                }
            }
            $leyes[$p['col']] = (int)$p['objetivo'];
            continue;
        }
        if ($p['tipo'] === 'tributo_baja') $trib = min($trib, (int)$p['objetivo']);
        elseif ($p['tipo'] === 'sube') $subir($p['partida'], (int)$p['objetivo']);
        elseif (empty($fijas[$p['partida']])) $rep[$p['partida']] = min($rep[$p['partida']], (int)$p['objetivo']);
    }
    $hueco($tope);   // si aún se gasta de más, recorta lo que no está comprometido
    foreach ($leyes as $col => $v) {
        if ((int)($c[$col] ?? 0) !== $v) {
            $ej = ciudad_pet_ejes()[$col] ?? null;
            if ($ej) { $catl = call_user_func($ej[1]); ciudad_log($isla_id, 0, '🤖 ' . $ej[0] . ': «' . $catl[(int)($c[$col] ?? 0)][0] . '» → «' . $catl[$v][0] . '».'); }
        }
    }
    $upd = array('presupuesto' => $db->escape_string(json_encode($rep)), 'tributo' => $trib) + $leyes;
    if ($int !== $int0) $upd['pol_interior'] = $db->escape_string(json_encode($int));
    $db->update_query('op_ciudades', $upd, "isla_id='" . (int)$isla_id . "'");
    ciudad_cache_limpiar();
}
