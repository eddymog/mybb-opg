<?php
/**
 * Simulador de islas para staff (op/staff/ciudad_simulador.php).
 *
 * Copia una isla real (o crea una sintética) en un isla_id de pruebas, le aplica N semanas con
 * exactamente el mismo código que el worldtick (ciudad_semana_isla) y apunta cómo evolucionan sus
 * números. Al terminar borra todo lo que haya escrito con ese isla_id: no toca islas reales,
 * fichas ni berries (las funciones semanales solo escriben en tablas op_ciudad*).
 *
 * Limitaciones: las obras en curso terminan según la hora real (en la simulación no avanzan) y los
 * sucesos al azar (brotes, accidentes) dependen de la semilla.
 */
if (!defined('IN_MYBB')) die('Direct access not allowed.');
require_once MYBB_ROOT . 'inc/plugins/lib/ciudades.php';

define('CIUDAD_SIM_BASE', 3000000000);   // isla_id de pruebas = base + uid del staff (fuera del rango de foros)
define('CIUDAD_SIM_MAX_SEMANAS', 104);

function ciudad_sim_id($uid) { return CIUDAD_SIM_BASE + (int)$uid; }

function ciudad_sim_tablas()
{
    return array('op_ciudades', 'op_ciudad_edificios', 'op_ciudad_finanzas', 'op_ciudad_log', 'op_ciudad_brotes',
        'op_ciudad_eventos_af', 'op_ciudad_eventos_fel', 'op_ciudad_felicidad', 'op_ciudad_parcelas');
}

function ciudad_sim_limpiar($sb)
{
    global $db;
    $sb = (int)$sb;
    if ($sb < CIUDAD_SIM_BASE) return;   // nunca borrar una isla real
    foreach (ciudad_sim_tablas() as $t) if ($db->table_exists($t)) $db->delete_query($t, "isla_id='$sb'");
    ciudad_cache_limpiar();
}

/** Inserta una fila respetando los NULL (insert_query los convertiría en cadena vacía). */
function ciudad_sim_insertar($tabla, $fila)
{
    global $db;
    $cols = array(); $vals = array();
    foreach ($fila as $k => $v) {
        $cols[] = '`' . preg_replace('/[^a-z0-9_]/i', '', $k) . '`';
        $vals[] = $v === null ? 'NULL' : "'" . $db->escape_string((string)$v) . "'";
    }
    $db->write_query("INSERT INTO " . TABLE_PREFIX . "$tabla (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ")");
}

/** Presets de edificios: lista de [tipo, grado]. */
function ciudad_sim_presets_edificios()
{
    $todos = array('base', 'mercaderes', 'posadas', 'hospital', 'guardia', 'comunicaciones', 'astillero', 'cuarteles', 'entrenamiento', 'penitenciaria');
    $con = function ($g) use ($todos) { return array_map(function ($t) use ($g) { return array($t, $g); }, $todos); };
    return array(
        'ninguno'  => array('Ninguno', array()),
        'basicos'  => array('Básicos a G1 (Base, Gremio, Posadas, Hospital)', array(array('base', 1), array('mercaderes', 1), array('posadas', 1), array('hospital', 1))),
        'medio'    => array('Todos a G3 (los que quepan)', $con(3)),
        'completo' => array('Todos a G5 (los que quepan)', $con(5)),
    );
}

/** Presets de presupuesto (% de los ingresos por partida). */
function ciudad_sim_presets_presupuesto()
{
    $k = array_keys(ciudad_pres_partidas());
    return array(
        'nada'      => array('Sin presupuesto', array_fill_keys($k, 0)),
        'repartido' => array('Repartido (12% a cada partida)', array_fill_keys($k, 12)),
        'orden'     => array('Orden (seguridad 30, justicia 20, obras 10)', array_merge(array_fill_keys($k, 0), array('seguridad' => 30, 'justicia' => 20, 'obras' => 10))),
        'social'    => array('Social (ayudas 25, sanidad 20, educación 15, festejos 10)', array_merge(array_fill_keys($k, 0), array('ayudas' => 25, 'sanidad' => 20, 'educacion' => 15, 'festejos' => 10))),
    );
}

/** Copia una isla real o crea una sintética en el isla_id de pruebas. */
function ciudad_sim_preparar($sb, $cfg)
{
    global $db;
    ciudad_sim_limpiar($sb);
    $cat = ciudad_catalogo();
    $origen = (int)$cfg['origen'];
    if ($origen > 0) {
        $row = $db->fetch_array($db->simple_select('op_ciudades', '*', "isla_id='$origen'", array('limit' => 1)));
        if (!$row) return 'Esa isla no tiene ciudad todavía';
        $row['tamano'] = ciudad_tamano($row);   // fijo: la copia no tiene ficha de isla de la que sacarlo
        if (!$row['tamano']) return 'Esa isla no tiene tamaño definido';
        $row['isla_id'] = $sb;
        if ($cfg['gobernador'] > 0) $row['owner_uid'] = (int)$cfg['gobernador'];
        if ((int)$row['owner_uid'] < 1) return 'Esa isla no tiene gobernador: indica uno para simularla (sin gobernador la ciudad está congelada)';
        if ($cfg['tributo'] >= 0) $row['tributo'] = (int)$cfg['tributo'];
        if ($cfg['presupuesto'] !== '') $row['presupuesto'] = json_encode(ciudad_sim_presets_presupuesto()[$cfg['presupuesto']][1]);
        ciudad_sim_insertar('op_ciudades', $row);
        foreach (array('op_ciudad_edificios', 'op_ciudad_brotes', 'op_ciudad_eventos_fel', 'op_ciudad_eventos_af') as $t) {
            if (!$db->table_exists($t)) continue;
            $q = $db->simple_select($t, '*', "isla_id='$origen'");
            while ($r = $db->fetch_array($q)) { unset($r['id']); $r['isla_id'] = $sb; ciudad_sim_insertar($t, $r); }
        }
        return '';
    }
    // Sintética
    $t = max(1, min(5, (int)$cfg['tamano']));
    $af = array('gm' => (float)$cfg['af_gm'], 'rev' => (float)$cfg['af_rev'], 'ana' => (float)$cfg['af_ana']);
    $suma = array_sum($af);
    if ($suma <= 0) $af = array('gm' => 34, 'rev' => 33, 'ana' => 33); else foreach ($af as $k => $v) $af[$k] = round($v / $suma * 100, 1);
    $af_json = json_encode(array('alta' => $af, 'media' => $af, 'baja' => $af));
    if ($cfg['gobernador'] < 1) return 'Indica el UID del gobernador (su facción decide la afinidad y el tributo a la facción)';
    ciudad_asegurar($sb);   // como una isla nueva de verdad (los TEXT sin valor por defecto quedan vacíos)
    $db->update_query('op_ciudades', array(
        'owner_uid' => (int)$cfg['gobernador'], 'desde' => TIME_NOW, 'tamano' => $t,
        'tributo' => $cfg['tributo'] >= 0 ? (int)$cfg['tributo'] : 2, 'afiliacion' => $db->escape_string($af_json), 'afiliacion_base' => $db->escape_string($af_json),
        'presupuesto' => $db->escape_string(json_encode(ciudad_sim_presets_presupuesto()[$cfg['presupuesto'] !== '' ? $cfg['presupuesto'] : 'nada'][1])),
    ), "isla_id='" . (int)$sb . "'");
    $slots = ciudad_parcelas_por_tamano($t);
    $i = 0;
    foreach (ciudad_sim_presets_edificios()[$cfg['edificios']][1] as $e) {
        if ($i >= $slots) break;
        if (!isset($cat[$e[0]])) continue;
        ciudad_sim_insertar('op_ciudad_edificios', array('isla_id' => $sb, 'slot' => $i, 'tipo' => $e[0], 'grado' => $e[1], 'creado' => TIME_NOW));
        $i++;
    }
    return '';
}

/** Foto de los números de la isla de pruebas. */
function ciudad_sim_foto($sb, $semana_n)
{
    global $db;
    ciudad_cache_limpiar();
    $c = ciudad_get($sb);
    $pob = ciudad_poblacion($c, ciudad_tamano($c));
    $fel = ciudad_felicidad_valores($c, $pob);
    $eco = ciudad_economia($c);
    $activa = ciudad_rec_activos($c);
    $fin = $activa ? ciudad_fin_estado($sb, $c, $pob) : null;
    $rec = $activa ? ciudad_rec_estado($sb, $c, $pob) : null;
    $dur = array(); $ruinas = 0;
    foreach (ciudad_edificios($sb) as $e) {
        if ((int)$e['grado'] < 1) continue;
        $d = ciudad_durabilidad($e); $dur[] = $d; if ($d <= 0) $ruinas++;
    }
    $brotes = $db->table_exists('op_ciudad_brotes') ? (int)$db->fetch_field($db->simple_select('op_ciudad_brotes', 'COUNT(*) AS n', "isla_id='" . (int)$sb . "'"), 'n') : 0;
    $clases = array();
    foreach ($pob['clases'] as $cl) $clases[$cl['clave']] = isset($fel['clases'][$cl['clave']]) ? (float)$fel['clases'][$cl['clave']] : null;
    return array(
        'semana' => $semana_n,
        'poblacion' => (int)$pob['total'], 'capacidad' => (int)$pob['capacidad'], 'ilegales' => (int)round((float)($c['ilegales'] ?? 0)), 'presos' => (int)round((float)($c['presos'] ?? 0)),
        'fel_alta' => $clases['alta'] ?? null, 'fel_media' => $clases['media'] ?? null, 'fel_baja' => $clases['baja'] ?? null, 'fel_total' => (float)$fel['total'],
        'rebelion' => round((float)($c['rebelion'] ?? 0), 1), 'gobernador' => (int)$c['owner_uid'], 'control' => (string)($c['control'] ?? ''),
        'tesoro' => (int)$c['tesoro'], 'ingresos' => $fin ? (int)$fin['total_ingresos'] : 0, 'gastos' => $fin ? (int)$fin['total_gastos'] : 0, 'neto' => $fin ? (int)$fin['neto'] : 0,
        'crimen' => round($eco['crimen'], 1), 'corrupcion' => round($eco['corrupcion'], 1), 'precios' => round($eco['indice'], 1),
        'basicos' => $rec && $rec['tipos']['basico'] !== null ? (int)$rec['tipos']['basico'] : null,
        'lujo' => $rec && $rec['tipos']['lujo'] !== null ? (int)$rec['tipos']['lujo'] : null,
        'mano_obra' => $rec ? round($rec['trabajo']['factor'] * 100) : null, 'paro' => $rec ? round($rec['trabajo']['paro'] * 100, 1) : null,
        'formacion' => round((float)($c['formacion'] ?? 0), 1), 'contaminacion' => round((float)($c['contaminacion'] ?? 0), 1), 'ecosistema' => round((float)($c['ecosistema'] ?? 100), 1),
        'durabilidad' => $dur ? round(array_sum($dur) / count($dur), 1) : null, 'ruinas' => $ruinas, 'brotes' => $brotes,
        'aportado' => (int)($GLOBALS['ciudad_sim_aportado'][$sb] ?? 0),
        'coyunturas' => count(ciudad_desafios($c)['coyuntura']), 'racha' => (int)ciudad_desafios($c)['racha'],
    );
}

/** Ejecuta la simulación completa. Devuelve ['error' => ...] o ['filas' => [...], 'sucesos' => [...]]. */
function ciudad_sim_ejecutar($uid, $cfg)
{
    global $db;
    $sb = ciudad_sim_id($uid);
    register_shutdown_function('ciudad_sim_limpiar', $sb);   // aunque se corte por tiempo o error, no queda rastro
    @set_time_limit(300);
    if ($cfg['semilla'] > 0) mt_srand((int)$cfg['semilla']);
    $err = ciudad_sim_preparar($sb, $cfg);
    // La isla de pruebas empieza sin peticiones ni coyunturas
    if ($err === '') $db->update_query('op_ciudades', array('desafios' => ''), "isla_id='" . (int)$sb . "'");
    $GLOBALS['ciudad_sim_bolsillo'][$sb] = (float)($cfg['bolsillo'] ?? 0);   // lo que el gobernador «atento» puede poner de su bolsillo
    $GLOBALS['ciudad_sim_aportado'][$sb] = 0;
    unset($GLOBALS['ciudad_sim_trib'][$sb]);
    if ($err !== '') { ciudad_sim_limpiar($sb); return array('error' => $err); }
    $filas = array(ciudad_sim_foto($sb, 0));
    $sucesos = array();
    $semana = ciudad_inicio_semana(TIME_NOW);
    $semanas = max(1, min(CIUDAD_SIM_MAX_SEMANAS, (int)$cfg['semanas']));
    $ult_log = (int)$db->fetch_field($db->simple_select('op_ciudad_log', 'MAX(id) AS m', "isla_id='$sb'"), 'm');
    $t0 = microtime(true);
    for ($i = 1; $i <= $semanas; $i++) {
        $semana = ciudad_semana_siguiente($semana);
        // Modo «atento»: el gobernador atiende la petición abierta y responde a las coyunturas con el presupuesto
        if (!empty($cfg['gobernada'])) ciudad_desafios_responder($sb);
        ciudad_semana_isla($sb, $semana);
        $GLOBALS['ciudad_reloj'] = $semana;   // la foto, a la hora de esa semana
        $filas[] = ciudad_sim_foto($sb, $i);
        $GLOBALS['ciudad_reloj'] = 0;
        $q = $db->simple_select('op_ciudad_log', 'id, texto', "isla_id='$sb' AND id > '$ult_log'", array('order_by' => 'id'));
        while ($l = $db->fetch_array($q)) { $sucesos[] = array('semana' => $i, 'texto' => ciudad_log_leer($l['texto'])); $ult_log = (int)$l['id']; }
        // Tras una sublevación la isla queda sin gobierno: no tiene sentido seguir simulando
        if (count($filas) >= 2 && (int)$filas[count($filas) - 2]['gobernador'] > 0 && (int)$filas[count($filas) - 1]['gobernador'] === 0) break;
        if (microtime(true) - $t0 > 240) { $sucesos[] = array('semana' => $i, 'texto' => '(simulación cortada por tiempo)'); break; }
    }
    ciudad_sim_limpiar($sb);
    return array('filas' => $filas, 'sucesos' => $sucesos, 'segundos' => round(microtime(true) - $t0, 1));
}
