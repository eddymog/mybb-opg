<?php
/** Rifa de Año Nuevo 2027: reglas puras (sin base de datos). */
define('IN_MYBB', 1);
require_once __DIR__ . '/../../inc/plugins/lib/rifa2027.php';
require_once __DIR__ . '/../../inc/plugins/lib/halloween2026.php';

$fallos = 0;
$pruebas = 0;
function rf_prueba($nombre, $actual, $esperado)
{
    global $fallos, $pruebas;
    $pruebas++;
    if ($actual !== $esperado) {
        $fallos++;
        echo "FALLA: {$nombre}\n  esperado: " . var_export($esperado, true) . "\n  obtenido: " . var_export($actual, true) . "\n";
    }
}
function rf_cierto($nombre, $cond) { rf_prueba($nombre, (bool)$cond, true); }
function rf_premio($id, $tier, $uni, $extra = array())
{
    return array_merge(array('id' => $id, 'tier' => $tier, 'nombre' => 'P' . $id, 'tipo' => 'objeto', 'objeto_id' => 'OBJ' . $id,
        'cantidad_entrega' => 1, 'ilimitado' => 0, 'unidades_iniciales' => $uni, 'unidades_restantes' => $uni), $extra);
}
function rf_comun($id, $tipo = 'nikas', $cant = 7)
{
    return array('id' => $id, 'tier' => 'comun', 'nombre' => 'C' . $id, 'tipo' => $tipo, 'objeto_id' => '',
        'cantidad_entrega' => $cant, 'ilimitado' => 1, 'unidades_iniciales' => 0, 'unidades_restantes' => 0);
}

/* ---- Tiers y pesos ---- */
rf_prueba('orden de tiers', array_keys(opg_rifa_tiers()), array('comun', 'infrecuente', 'raro', 'mitico', 'legendario'));
rf_prueba('suma de pesos 100', array_sum(array_column(opg_rifa_tiers(), 'peso')), 100);

/* ---- Sorteo con azar fijo ---- */
$premios = array(rf_comun(1), rf_comun(2, 'berries', 2027000), rf_premio(10, 'infrecuente', 3), rf_premio(11, 'infrecuente', 1),
    rf_premio(20, 'raro', 5), rf_premio(30, 'mitico', 4), rf_premio(40, 'legendario', 2));
function rf_fijo($valores)
{
    $i = 0;
    return function ($min, $max) use (&$i, $valores) {
        $v = $valores[$i++ % count($valores)];
        return max($min, min($max, $v));
    };
}
rf_prueba('r=1 cae en comun', opg_rifa_sortear($premios, rf_fijo(array(1, 1)))['id'], 1);
rf_prueba('r=40 sigue en comun, 2o premio', opg_rifa_sortear($premios, rf_fijo(array(40, 2)))['id'], 2);
rf_prueba('r=41 infrecuente, unidad 1 (P10)', opg_rifa_sortear($premios, rf_fijo(array(41, 1)))['id'], 10);
rf_prueba('infrecuente unidad 3 (P10)', opg_rifa_sortear($premios, rf_fijo(array(41, 3)))['id'], 10);
rf_prueba('infrecuente unidad 4 (P11)', opg_rifa_sortear($premios, rf_fijo(array(41, 4)))['id'], 11);
rf_prueba('r=75 ultimo de infrecuente', opg_rifa_sortear($premios, rf_fijo(array(75, 4)))['id'], 11);
rf_prueba('r=76 raro', opg_rifa_sortear($premios, rf_fijo(array(76, 1)))['id'], 20);
rf_prueba('r=94 mitico', opg_rifa_sortear($premios, rf_fijo(array(94, 1)))['id'], 30);
rf_prueba('r=100 legendario', opg_rifa_sortear($premios, rf_fijo(array(100, 2)))['id'], 40);
rf_prueba('sin premios disponibles', opg_rifa_sortear(array(), rf_fijo(array(1))), null);

/* tier vacio excluido */
$sinRaro = $premios;
$sinRaro[4]['unidades_restantes'] = 0;
rf_prueba('raro agotado no tiene peso', isset(opg_rifa_pesos_tiers($sinRaro)['raro']), false);
rf_prueba('suma sin raro 82', array_sum(opg_rifa_pesos_tiers($sinRaro)), 82);
rf_prueba('r=76 ahora cae en mitico', opg_rifa_sortear($sinRaro, rf_fijo(array(76, 1)))['id'], 30);
rf_prueba('un premio con 0 unidades no sale nunca', opg_rifa_sortear($sinRaro, rf_fijo(array(60, 1)))['id'] !== 20, true);

/* ---- Frecuencias con semilla ---- */
mt_srand(2027);
$azar = function ($min, $max) { return mt_rand($min, $max); };
$catalogo = array(rf_comun(1), rf_comun(2, 'berries', 2027000), rf_premio(10, 'infrecuente', 30), rf_premio(11, 'infrecuente', 10),
    rf_premio(20, 'raro', 5), rf_premio(30, 'mitico', 4), rf_premio(40, 'legendario', 1));
$cuenta = array();
$n = 200000;
for ($i = 0; $i < $n; $i++) {
    $p = opg_rifa_sortear($catalogo, $azar);
    $cuenta[$p['id']] = (isset($cuenta[$p['id']]) ? $cuenta[$p['id']] : 0) + 1;
}
$prob = opg_rifa_probabilidades($catalogo);
foreach ($catalogo as $p) {
    $obs = (isset($cuenta[$p['id']]) ? $cuenta[$p['id']] : 0) / $n;
    rf_cierto('frecuencia de P' . $p['id'] . ' cerca de ' . round($prob[$p['id']], 4), abs($obs - $prob[$p['id']]) < 0.005);
}
rf_cierto('P10 sale unas 3 veces mas que P11', abs(($cuenta[10] / $cuenta[11]) - 3.0) < 0.2);

/* ---- Probabilidades ---- */
$pr = opg_rifa_probabilidades($catalogo);
rf_cierto('probabilidades suman 1', abs(array_sum($pr) - 1.0) < 1e-12);
rf_cierto('comun 0.2 cada uno', abs($pr[1] - 0.2) < 1e-12);
rf_cierto('P10 = 0.35*30/40', abs($pr[10] - 0.35 * 30 / 40) < 1e-12);
rf_cierto('legendario unico = 0.01', abs($pr[40] - 0.01) < 1e-12);
$pr2 = opg_rifa_probabilidades($sinRaro);
rf_prueba('premio agotado 0', $pr2[20], 0.0);
rf_cierto('sin raro suman 1', abs(array_sum($pr2) - 1.0) < 1e-12);

/* ---- Validacion del catalogo ---- */
$existen = array('OBJ10', 'OBJ11', 'OBJ20', 'OBJ30', 'OBJ40');
rf_prueba('catalogo valido', opg_rifa_validar_catalogo($catalogo, $existen), array());
rf_cierto('catalogo vacio', count(opg_rifa_validar_catalogo(array(), $existen)) === 1);
rf_cierto('objeto inexistente', count(opg_rifa_validar_catalogo($catalogo, array('OBJ10'))) >= 1);
$dup = $catalogo; $dup[] = rf_premio(99, 'raro', 2, array('objeto_id' => 'OBJ20'));
rf_cierto('duplicado en el tier', strpos(implode('|', opg_rifa_validar_catalogo($dup, $existen)), 'repetido') !== false);
$dupCI = $catalogo; $dupCI[] = rf_premio(99, 'raro', 2, array('objeto_id' => 'obj20'));
rf_cierto('duplicado sin distinguir mayusculas', strpos(implode('|', opg_rifa_validar_catalogo($dupCI, $existen)), 'repetido') !== false);
$mismoEnOtroTier = $catalogo; $mismoEnOtroTier[] = rf_premio(99, 'mitico', 2, array('objeto_id' => 'OBJ20'));
rf_prueba('mismo objeto en otro tier es valido', opg_rifa_validar_catalogo($mismoEnOtroTier, $existen), array());
$sinIlim = array_slice($catalogo, 2);
rf_cierto('comun sin ilimitado', strpos(implode('|', opg_rifa_validar_catalogo($sinIlim, $existen)), 'Común necesita') !== false);
$ilimRaro = $catalogo; $ilimRaro[] = rf_premio(98, 'raro', 0, array('ilimitado' => 1, 'objeto_id' => 'OBJ11'));
rf_cierto('ilimitado fuera de comun', strpos(implode('|', opg_rifa_validar_catalogo($ilimRaro, $existen)), 'solo el tier Común') !== false);
$sinUni = $catalogo; $sinUni[4]['unidades_iniciales'] = 0;
rf_cierto('tier limitado sin unidades', strpos(implode('|', opg_rifa_validar_catalogo($sinUni, $existen)), 'unidades') !== false);
$tierMal = $catalogo; $tierMal[2]['tier'] = 'epico';
rf_cierto('tier invalido', strpos(implode('|', opg_rifa_validar_catalogo($tierMal, $existen)), 'tier no válido') !== false);
$tipoMal = $catalogo; $tipoMal[0]['tipo'] = 'oro';
rf_cierto('tipo invalido', strpos(implode('|', opg_rifa_validar_catalogo($tipoMal, $existen)), 'tipo de premio') !== false);
$cantMal = $catalogo; $cantMal[0]['cantidad_entrega'] = 0;
rf_cierto('cantidad cero', strpos(implode('|', opg_rifa_validar_catalogo($cantMal, $existen)), 'cantidad por canje') !== false);
$cantTxt = $catalogo; $cantTxt[0]['cantidad_entrega'] = '7; DROP';
rf_cierto('cantidad con texto', strpos(implode('|', opg_rifa_validar_catalogo($cantTxt, $existen)), 'cantidad por canje') !== false);
$sinNombre = $catalogo; $sinNombre[0]['nombre'] = '  ';
rf_cierto('nombre vacio', strpos(implode('|', opg_rifa_validar_catalogo($sinNombre, $existen)), 'nombre') !== false);
$pack = rf_premio(50, 'infrecuente', 5, array('tipo' => 'nikas', 'objeto_id' => '', 'cantidad_entrega' => 70,
    'extras' => array(array('tipo' => 'berries', 'cantidad' => 70000000), array('tipo' => 'puntos_oficio', 'cantidad' => 2027))));
rf_prueba('pack valido', opg_rifa_validar_catalogo(array_merge($catalogo, array($pack)), $existen), array());
$packMal = $pack; $packMal['extras'][1]['cantidad'] = 0;
rf_cierto('pack con extra invalido', count(opg_rifa_validar_catalogo(array_merge($catalogo, array($packMal)), $existen)) >= 1);
$packObj = $pack; $packObj['extras'][] = array('tipo' => 'objeto', 'id' => 'NOEXISTE', 'cantidad' => 1);
rf_cierto('pack con objeto inexistente', strpos(implode('|', opg_rifa_validar_catalogo(array_merge($catalogo, array($packObj)), $existen)), 'NOEXISTE') !== false);
$dosNikas = array_merge($catalogo, array(rf_premio(60, 'infrecuente', 5, array('tipo' => 'nikas', 'objeto_id' => '', 'cantidad_entrega' => 70))));
rf_prueba('recursos con distinta cantidad no son duplicados', opg_rifa_validar_catalogo(array_merge($dosNikas, array(rf_premio(61, 'infrecuente', 5, array('tipo' => 'nikas', 'objeto_id' => '', 'cantidad_entrega' => 27)))), $existen), array());
rf_cierto('recurso repetido es duplicado', strpos(implode('|', opg_rifa_validar_catalogo(array_merge($dosNikas, array(rf_premio(62, 'infrecuente', 5, array('tipo' => 'nikas', 'objeto_id' => '', 'cantidad_entrega' => 70)))), $existen)), 'repetido') !== false);

/* ---- Resumen y faltantes ---- */
$res = opg_rifa_resumen_catalogo($catalogo);
rf_prueba('resumen infrecuente unidades', $res['infrecuente']['unidades'], 40);
rf_prueba('resumen comun ilimitados', $res['comun']['ilimitados'], 2);
rf_prueba('objetos faltantes', opg_rifa_objetos_faltantes($catalogo, array('OBJ10', 'OBJ20')), array('OBJ11', 'OBJ30', 'OBJ40'));

/* ---- Normalizar ---- */
$norm = opg_rifa_normalizar_premio($pack);
rf_prueba('normaliza pack', array($norm['tipo'], $norm['cantidad'], count($norm['extras'])), array('nikas', 70, 2));
$viaJson = $pack; unset($viaJson['extras']); $viaJson['extras_json'] = json_encode($pack['extras']);
rf_prueba('extras desde JSON', count(opg_rifa_normalizar_premio($viaJson)['extras']), 2);
rf_prueba('objeto sin ID es invalido', opg_rifa_normalizar_premio(array('tipo' => 'objeto', 'objeto_id' => '', 'cantidad_entrega' => 1)), null);

/* ---- Dia, reinicio ---- */
rf_prueba('dia antes de las 06:00 (invierno)', opg_rifa_dia_evento(strtotime('2027-01-02 04:59:59 UTC')), '2027-01-01');
rf_prueba('dia a las 06:00 (invierno)', opg_rifa_dia_evento(strtotime('2027-01-02 05:00:00 UTC')), '2027-01-02');
rf_prueba('dia antes de las 06:00 (verano)', opg_rifa_dia_evento(strtotime('2027-07-02 03:59:59 UTC')), '2027-07-01');
rf_prueba('dia a las 06:00 (verano)', opg_rifa_dia_evento(strtotime('2027-07-02 04:00:00 UTC')), '2027-07-02');
rf_prueba('cambio de horario marzo', opg_rifa_dia_evento(strtotime('2027-03-28 03:59:59 UTC')), '2027-03-27');
rf_prueba('cambio de horario marzo 06:00', opg_rifa_dia_evento(strtotime('2027-03-28 04:00:00 UTC')), '2027-03-28');
rf_prueba('reinicio desde las 05:00 UTC invierno', opg_rifa_siguiente_reinicio(strtotime('2027-01-02 04:00:00 UTC')), strtotime('2027-01-02 05:00:00 UTC'));
rf_prueba('reinicio justo en el limite pasa al dia siguiente', opg_rifa_siguiente_reinicio(strtotime('2027-01-02 05:00:00 UTC')), strtotime('2027-01-03 05:00:00 UTC'));
rf_prueba('reinicio en verano', opg_rifa_siguiente_reinicio(strtotime('2027-07-02 10:00:00 UTC')), strtotime('2027-07-03 04:00:00 UTC'));
$ts = strtotime('2027-03-27 20:00:00 UTC'); // cruza el cambio de horario
rf_prueba('reinicio cruzando cambio de horario', opg_rifa_siguiente_reinicio($ts), strtotime('2027-03-28 04:00:00 UTC'));
foreach (array('2026-10-27 04:59:59', '2026-10-27 05:00:00', '2027-03-28 03:59:59', '2027-03-28 04:00:00', '2027-01-15 12:00:00') as $f) {
    rf_prueba('igual que Halloween ' . $f, opg_rifa_dia_evento(strtotime($f . ' UTC')), opg_hlw_event_day(strtotime($f . ' UTC')));
}

/* ---- Cupo y devolvible ---- */
rf_prueba('cupo 0 usados', opg_rifa_cupo_restante(0, 5), 5);
rf_prueba('cupo 4 usados', opg_rifa_cupo_restante(4, 5), 1);
rf_prueba('cupo 5 usados', opg_rifa_cupo_restante(5, 5), 0);
rf_prueba('cupo 9 usados no es negativo', opg_rifa_cupo_restante(9, 5), 0);
rf_prueba('devolvible basico', opg_rifa_devolvible(10, 4, 1), 3);
rf_prueba('devolvible limitado por inventario', opg_rifa_devolvible(2, 4, 0), 2);
rf_prueba('devolvible nada comprado', opg_rifa_devolvible(8, 0, 0), 0);
rf_prueba('devolvible mas devueltas que compradas', opg_rifa_devolvible(8, 1, 3), 0);
rf_prueba('devolvible inventario vacio', opg_rifa_devolvible(0, 5, 0), 0);
rf_prueba('devolvible con negativos', opg_rifa_devolvible(-3, 5, 0), 0);

/* ---- Estados ---- */
$acciones = array('canjear', 'comprar', 'devolver', 'consultar');
$esperado = array(
    'sin_iniciar' => array(false, false, true, true),
    'en_curso' => array(true, true, true, true),
    'pausada' => array(false, false, true, true),
    'terminada' => array(false, false, true, true),
);
foreach ($esperado as $estado => $fila) {
    foreach ($acciones as $i => $accion) {
        rf_prueba("estado {$estado} permite {$accion}", opg_rifa_estado_permite($estado, $accion), $fila[$i]);
    }
}
rf_prueba('estado desconocido no permite', opg_rifa_estado_permite('x', 'canjear'), false);

/* ---- Enteros ---- */
rf_prueba('entero positivo "12"', opg_rifa_entero_positivo('12'), 12);
rf_prueba('entero positivo "012"', opg_rifa_entero_positivo('012'), null);
rf_prueba('entero positivo "-1"', opg_rifa_entero_positivo('-1'), null);
rf_prueba('entero positivo "1e3"', opg_rifa_entero_positivo('1e3'), null);
rf_prueba('entero positivo enorme', opg_rifa_entero_positivo('99999999999999999999'), null);
rf_prueba('entero no negativo 0', opg_rifa_entero_no_negativo('0'), 0);

if ($fallos > 0) {
    echo "{$fallos} de {$pruebas} pruebas fallaron.\n";
    exit(1);
}
echo "OK rifa 2027 reglas: {$pruebas} pruebas.\n";
