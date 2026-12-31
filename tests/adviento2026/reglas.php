<?php
define('IN_MYBB', 1);
require_once __DIR__ . '/../../inc/plugins/lib/adviento2026.php';

$fallos = 0;
$pruebas = 0;
function ar_prueba($nombre, $actual, $esperado)
{
    global $fallos, $pruebas;
    $pruebas++;
    if ($actual !== $esperado) {
        $fallos++;
        echo "FALLA: {$nombre}\n  esperado: " . var_export($esperado, true)
            . "\n  obtenido: " . var_export($actual, true) . "\n";
    }
}

$catalogo = opg_adviento2026_catalogo();
ar_prueba('catalogo con 31 dias', array_keys($catalogo), range(1, 31));

$esperados = array(
    1 => 'objeto:CFD002:1', 2 => 'berries::1000000', 3 => 'puntos_oficio::500',
    4 => 'objeto:CFR003:1', 5 => 'objeto:INV001:1', 6 => 'objeto:CFR001:1',
    7 => 'nikas::10', 8 => 'objeto:INV002:1', 9 => 'experiencia::50',
    10 => 'objeto:NTC101:1', 11 => 'objeto:RTO101:1', 12 => 'objeto:TTUN101:1',
    13 => 'puntos_oficio::1000', 14 => 'objeto:CFR004:1', 15 => 'objeto:CFR002:1',
    16 => 'berries::2000000', 17 => 'objeto:NTC101:1', 18 => 'objeto:TMJT101:1',
    19 => 'objeto:INV002:1', 20 => 'objeto:CFR004:1', 21 => 'experiencia::100',
    22 => 'puntos_oficio::1000', 23 => 'objeto:NTC101:1', 24 => 'experiencia::50',
    25 => 'objeto:CFR005:1', 26 => 'nikas::20', 27 => 'objeto:CFD003:1',
    28 => 'objeto:RTO101:1', 29 => 'nikas::30', 30 => 'objeto:CFR006:1',
    31 => 'objeto:THR001:1',
);
$obtenidos = array();
$totales = array('berries' => 0, 'puntos_oficio' => 0, 'experiencia' => 0, 'nikas' => 0);
foreach ($catalogo as $dia => $recompensa) {
    $obtenidos[$dia] = $recompensa['tipo'] . ':' . $recompensa['id'] . ':' . $recompensa['cantidad'];
    if (isset($totales[$recompensa['tipo']])) {
        $totales[$recompensa['tipo']] += $recompensa['cantidad'];
    }
}
ar_prueba('catalogo exacto por dia', $obtenidos, $esperados);
ar_prueba('totales exactos', $totales, array(
    'berries' => 3000000, 'puntos_oficio' => 2500, 'experiencia' => 200, 'nikas' => 60,
));

$ids = array('CFD002', 'CFR003', 'INV001', 'CFR001', 'INV002', 'NTC101', 'RTO101', 'TTUN101',
    'CFR004', 'CFR002', 'TMJT101', 'CFR005', 'CFD003', 'CFR006', 'THR001', 'PPLT2027');
ar_prueba('todos los objetos existen en catalogo simulado', opg_adviento2026_validar_objetos_catalogo($ids), array());
$sinHaki = array_values(array_diff($ids, array('THR001')));
ar_prueba('informa objeto ausente una vez', opg_adviento2026_validar_objetos_catalogo($sinHaki), array('THR001'));
$sinPapeleta = array_values(array_diff($ids, array('PPLT2027')));
ar_prueba('informa el objeto extra ausente', opg_adviento2026_validar_objetos_catalogo($sinPapeleta), array('PPLT2027'));

// Dia 31: Tirada de Haki del Rey y, ademas, la Papeleta del Deseo.
$dia31 = opg_adviento2026_normalizar_recompensa($catalogo[31]);
ar_prueba('dia 31 conserva el objeto principal', array($dia31['tipo'], $dia31['id'], $dia31['cantidad']), array('objeto', 'THR001', 1));
ar_prueba('dia 31 incluye la Papeleta del Deseo como extra', $dia31['extras'], array(
    array('tipo' => 'objeto', 'id' => 'PPLT2027', 'cantidad' => 1, 'nombre' => 'Papeleta del Deseo'),
));
ar_prueba('una recompensa sin extras no gana la clave extras', opg_adviento2026_normalizar_recompensa($catalogo[30]), array(
    'tipo' => 'objeto', 'id' => 'CFR006', 'cantidad' => 1, 'nombre' => 'Cofre Aureo'));
ar_prueba('un extra invalido invalida la recompensa', opg_adviento2026_normalizar_recompensa(array(
    'tipo' => 'objeto', 'id' => 'THR001', 'cantidad' => 1, 'nombre' => 'X',
    'extras' => array(array('tipo' => 'objeto', 'id' => '', 'cantidad' => 1, 'nombre' => 'Sin id')))), null);
ar_prueba('extras que no son lista invalidan la recompensa', opg_adviento2026_normalizar_recompensa(array(
    'tipo' => 'objeto', 'id' => 'THR001', 'cantidad' => 1, 'nombre' => 'X', 'extras' => 'PPLT2027')), null);
ar_prueba('los extras no pueden anidar mas extras', isset(opg_adviento2026_normalizar_recompensa(array(
    'tipo' => 'objeto', 'id' => 'THR001', 'cantidad' => 1, 'nombre' => 'X',
    'extras' => array(array('tipo' => 'objeto', 'id' => 'A', 'cantidad' => 1, 'nombre' => 'A',
        'extras' => array(array('tipo' => 'objeto', 'id' => 'B', 'cantidad' => 1, 'nombre' => 'B'))))))['extras'][0]['extras']), false);
ar_prueba('la auditoria del dia 31 menciona el extra', opg_adviento2026_texto_auditoria(31, $dia31),
    'Dia 31: Tirada de Haki del Rey y Papeleta del Deseo (THR001), tipo objeto, cantidad +1. Extra: Papeleta del Deseo (PPLT2027), tipo objeto, cantidad +1.');

$utc = new DateTimeZone('UTC');
$pendiente = opg_adviento2026_contexto_fecha(new DateTimeImmutable('2026-12-01 04:59:59', $utc));
$inicio = opg_adviento2026_contexto_fecha(new DateTimeImmutable('2026-12-01 05:00:00', $utc));
$antesDiaDos = opg_adviento2026_contexto_fecha(new DateTimeImmutable('2026-12-02 04:59:59', $utc));
$diaDos = opg_adviento2026_contexto_fecha(new DateTimeImmutable('2026-12-02 05:00:00', $utc));
$ultimo = opg_adviento2026_contexto_fecha(new DateTimeImmutable('2027-01-01 04:59:59', $utc));
$terminado = opg_adviento2026_contexto_fecha(new DateTimeImmutable('2027-01-01 05:00:00', $utc));
ar_prueba('antes de las 06:00 de Madrid queda pendiente', array($pendiente['estado_evento'], $pendiente['dia_actual']), array('pendiente', 0));
ar_prueba('las 06:00 de Madrid activan dia 1', array($inicio['estado_evento'], $inicio['dia_actual']), array('activo', 1));
ar_prueba('hasta las 05:59:59 se mantiene el dia anterior', array($antesDiaDos['estado_evento'], $antesDiaDos['dia_actual']), array('activo', 1));
ar_prueba('a las 06:00 comienza el dia siguiente', array($diaDos['estado_evento'], $diaDos['dia_actual']), array('activo', 2));
ar_prueba('ultimo segundo mantiene dia 31', array($ultimo['estado_evento'], $ultimo['dia_actual']), array('activo', 31));
ar_prueba('a las 06:00 de enero termina', array($terminado['estado_evento'], $terminado['dia_actual']), array('terminado', 0));
ar_prueba('el siguiente cambio apunta a las 06:00', $inicio['siguiente_cambio'], $diaDos['ahora']);

ar_prueba('dia 31 disponible sin aperturas previas', opg_adviento2026_estado_puerta(31, $ultimo, array()), 'disponible');
ar_prueba('dia anterior queda perdido', opg_adviento2026_estado_puerta(30, $ultimo, array()), 'perdida');
ar_prueba('dias 1 y 2 siguen disponibles durante diciembre', array(
    opg_adviento2026_estado_puerta(1, $ultimo, array()),
    opg_adviento2026_estado_puerta(2, $ultimo, array()),
), array('disponible', 'disponible'));
ar_prueba('una entrega completada abre su puerta', opg_adviento2026_estado_puerta(5, $inicio, array(5 => array('estado' => 'completada'))), 'abierta');
ar_prueba('un dia futuro no recuperable permanece bloqueado', opg_adviento2026_estado_puerta(3, $inicio, array()), 'futura');
ar_prueba('reclamo invalido', opg_adviento2026_validar_reclamo('1foo', $inicio)['code'], 'invalid_day');
ar_prueba('reclamo antes del evento', opg_adviento2026_validar_reclamo(1, $pendiente)['code'], 'event_inactive');
ar_prueba('reclamo de otro dia no recuperable', opg_adviento2026_validar_reclamo(3, $inicio)['code'], 'wrong_day');
ar_prueba('reclamo recuperable de los dias 1 y 2', array(
    opg_adviento2026_validar_reclamo(1, $ultimo)['code'],
    opg_adviento2026_validar_reclamo(2, $ultimo)['code'],
), array('claim_allowed', 'claim_allowed'));
ar_prueba('reclamo del dia actual', opg_adviento2026_validar_reclamo(1, $inicio), array(
    'success' => true, 'code' => 'claim_allowed', 'message' => '',
));
ar_prueba('texto de auditoria completo', opg_adviento2026_texto_auditoria(1, $catalogo[1]),
    'Dia 1: Cofre Dial T2 (CFD002), tipo objeto, cantidad +1.');

$contextoEstadisticas = array('estado_evento' => 'activo', 'dia_actual' => 5);
$filasEstadisticas = array(
    array('uid' => 10, 'dia' => 1, 'nombre' => 'Luffy', 'estado' => 'completada'),
    array('uid' => 10, 'dia' => 2, 'nombre' => 'Luffy', 'estado' => 'completada'),
    array('uid' => 10, 'dia' => 4, 'nombre' => 'Luffy', 'estado' => 'completada'),
    array('uid' => 10, 'dia' => 5, 'nombre' => 'Luffy', 'estado' => 'completada'),
    array('uid' => 11, 'dia' => 1, 'nombre' => 'Zoro', 'estado' => 'completada'),
    array('uid' => 11, 'dia' => 2, 'nombre' => 'Zoro', 'estado' => 'completada'),
    array('uid' => 11, 'dia' => 3, 'nombre' => 'Zoro', 'estado' => 'completada'),
    array('uid' => 11, 'dia' => 4, 'nombre' => 'Zoro', 'estado' => 'completada'),
    array('uid' => 12, 'dia' => 5, 'nombre' => 'Nami', 'estado' => 'completada'),
    array('uid' => 13, 'dia' => 4, 'nombre' => 'Robin', 'estado' => 'reservada'),
    array('uid' => 14, 'dia' => 4, 'nombre' => 'Usopp', 'estado' => 'error'),
    array('uid' => 10, 'dia' => 2, 'nombre' => 'Luffy', 'estado' => 'completada'),
);
$estadisticas = opg_adviento2026_agrupar_estadisticas($filasEstadisticas, $contextoEstadisticas, 10);
ar_prueba('estadisticas excluyen entregas no completadas y duplicadas', $estadisticas['resumen'], array(
    'regalos' => 9, 'participantes' => 3, 'hoy' => 2, 'perfectos' => 1,
));
ar_prueba('estadisticas incluyen todos los dias', array_keys($estadisticas['dias']), range(1, 31));
ar_prueba('estadisticas cuentan aperturas por dia', array(
    $estadisticas['dias'][1], $estadisticas['dias'][4], $estadisticas['dias'][5], $estadisticas['dias'][31],
), array(2, 2, 2, 0));
ar_prueba('personal no penaliza el dia actual y extiende racha', $estadisticas['personal'], array(
    'abiertas' => 4, 'perdidas' => 1, 'asistencia' => 50, 'racha_actual' => 2,
    'mejor_racha' => 2, 'posicion' => 2,
));
ar_prueba('clasificacion estable por aperturas racha y nombre', $estadisticas['clasificacion'], array(
    array('uid' => 11, 'nombre' => 'Zoro', 'abiertas' => 4, 'mejor_racha' => 4, 'puesto' => 1),
    array('uid' => 10, 'nombre' => 'Luffy', 'abiertas' => 4, 'mejor_racha' => 2, 'puesto' => 2),
    array('uid' => 12, 'nombre' => 'Nami', 'abiertas' => 1, 'mejor_racha' => 1, 'puesto' => 3),
));

$pendientes = opg_adviento2026_agrupar_estadisticas(array(), array('estado_evento' => 'pendiente', 'dia_actual' => 0), 99);
ar_prueba('antes del evento mantiene asistencia neutra y ningun perfecto', array(
    $pendientes['resumen']['perfectos'], $pendientes['personal'], $pendientes['clasificacion'], $pendientes['dias'],
), array(0, array('abiertas' => 0, 'perdidas' => 0, 'asistencia' => null, 'racha_actual' => 0,
    'mejor_racha' => 0, 'posicion' => null), array(), array_fill(1, 31, 0)));

$sinAperturas = opg_adviento2026_agrupar_estadisticas(array(
    array('uid' => 20, 'dia' => 1, 'nombre' => 'Otro', 'estado' => 'completada'),
    array('uid' => 99, 'dia' => 31, 'nombre' => 'Futuro', 'estado' => 'completada'),
    array('uid' => 98, 'dia' => 2, 'nombre' => 'Sin estado'),
), array('estado_evento' => 'activo', 'dia_actual' => 5), 99);
ar_prueba('sin aperturas informa ausencias y descarta filas no completadas o futuras', array(
    $sinAperturas['resumen'], $sinAperturas['personal'], $sinAperturas['dias'][31],
), array(
    array('regalos' => 1, 'participantes' => 1, 'hoy' => 0, 'perfectos' => 0),
    array('abiertas' => 0, 'perdidas' => 2, 'asistencia' => 0, 'racha_actual' => 0,
        'mejor_racha' => 0, 'posicion' => null),
    0,
));

$primerDia = opg_adviento2026_agrupar_estadisticas(array(
    array('uid' => 15, 'dia' => 1, 'nombre' => 'Sanji', 'estado' => 'completada'),
), array('estado_evento' => 'activo', 'dia_actual' => 1), 15);
ar_prueba('el dia actual no cuenta como perdido ni antes de abrirse', $primerDia['personal'], array(
    'abiertas' => 1, 'perdidas' => 0, 'asistencia' => null, 'racha_actual' => 1,
    'mejor_racha' => 1, 'posicion' => 1,
));

$empates = array(array('uid' => 400, 'dia' => 1, 'nombre' => 'Zulu', 'estado' => 'completada'));
for ($uidEmpate = 401; $uidEmpate <= 410; $uidEmpate++) {
    $empates[] = array('uid' => $uidEmpate, 'dia' => 1,
        'nombre' => 'A' . str_pad((string)($uidEmpate - 400), 2, '0', STR_PAD_LEFT), 'estado' => 'completada');
}
$clasificacionEmpates = opg_adviento2026_agrupar_estadisticas(
    $empates, array('estado_evento' => 'activo', 'dia_actual' => 2), 400
);
ar_prueba('limita la clasificacion a diez y ordena empates por nombre', array(
    count($clasificacionEmpates['clasificacion']), $clasificacionEmpates['clasificacion'][0]['nombre'],
    $clasificacionEmpates['clasificacion'][9]['nombre'], $clasificacionEmpates['personal']['posicion'],
), array(10, 'A01', 'A10', 11));

$final = opg_adviento2026_agrupar_estadisticas(array(
    array('uid' => 20, 'dia' => 1, 'nombre' => 'Ace', 'estado' => 'completada'),
    array('uid' => 20, 'dia' => 2, 'nombre' => 'Ace', 'estado' => 'completada'),
    array('uid' => 21, 'dia' => 1, 'nombre' => 'Sabo', 'estado' => 'completada'),
), array('estado_evento' => 'terminado', 'dia_actual' => 0), 20);
ar_prueba('al terminar se evaluan los 31 dias', array(
    $final['resumen']['perfectos'], $final['personal']['perdidas'], $final['personal']['asistencia'],
    $final['personal']['racha_actual'], $final['personal']['mejor_racha'],
), array(0, 29, 6, 0, 2));

echo ($fallos ? 'CON FALLOS' : 'OK') . " Adviento 2026 reglas: {$pruebas} pruebas, {$fallos} fallos\n";
exit($fallos ? 1 : 0);
