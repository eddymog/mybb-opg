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
    10 => 'objeto:NTC001:1', 11 => 'objeto:RTO101:1', 12 => 'objeto:TTUN101:1',
    13 => 'puntos_oficio::1000', 14 => 'objeto:CFR004:1', 15 => 'objeto:CFR002:1',
    16 => 'berries::2000000', 17 => 'objeto:NTC002:1', 18 => 'objeto:TMJT101:1',
    19 => 'objeto:INV002:1', 20 => 'objeto:CFR004:1', 21 => 'experiencia::100',
    22 => 'puntos_oficio::1000', 23 => 'objeto:NTC002:1', 24 => 'experiencia::50',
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

$ids = array('CFD002', 'CFR003', 'INV001', 'CFR001', 'INV002', 'NTC001', 'RTO101', 'TTUN101',
    'CFR004', 'CFR002', 'NTC002', 'TMJT101', 'CFR005', 'CFD003', 'CFR006', 'THR001');
ar_prueba('todos los objetos existen en catalogo simulado', opg_adviento2026_validar_objetos_catalogo($ids), array());
$sinHaki = array_values(array_diff($ids, array('THR001')));
ar_prueba('informa objeto ausente una vez', opg_adviento2026_validar_objetos_catalogo($sinHaki), array('THR001'));

$utc = new DateTimeZone('UTC');
$pendiente = opg_adviento2026_contexto_fecha(new DateTimeImmutable('2026-11-30 22:59:59', $utc));
$inicio = opg_adviento2026_contexto_fecha(new DateTimeImmutable('2026-11-30 23:00:00', $utc));
$ultimo = opg_adviento2026_contexto_fecha(new DateTimeImmutable('2026-12-31 22:59:59', $utc));
$terminado = opg_adviento2026_contexto_fecha(new DateTimeImmutable('2026-12-31 23:00:00', $utc));
ar_prueba('antes de Madrid queda pendiente', array($pendiente['estado_evento'], $pendiente['dia_actual']), array('pendiente', 0));
ar_prueba('medianoche de Madrid activa dia 1', array($inicio['estado_evento'], $inicio['dia_actual']), array('activo', 1));
ar_prueba('ultimo segundo mantiene dia 31', array($ultimo['estado_evento'], $ultimo['dia_actual']), array('activo', 31));
ar_prueba('enero de Madrid termina', array($terminado['estado_evento'], $terminado['dia_actual']), array('terminado', 0));

ar_prueba('dia 31 disponible sin aperturas previas', opg_adviento2026_estado_puerta(31, $ultimo, array()), 'disponible');
ar_prueba('dia anterior queda perdido', opg_adviento2026_estado_puerta(30, $ultimo, array()), 'perdida');
ar_prueba('una entrega completada abre su puerta', opg_adviento2026_estado_puerta(5, $inicio, array(5 => array('estado' => 'completada'))), 'abierta');
ar_prueba('un dia futuro permanece bloqueado', opg_adviento2026_estado_puerta(2, $inicio, array()), 'futura');
ar_prueba('reclamo invalido', opg_adviento2026_validar_reclamo('1foo', $inicio)['code'], 'invalid_day');
ar_prueba('reclamo antes del evento', opg_adviento2026_validar_reclamo(1, $pendiente)['code'], 'event_inactive');
ar_prueba('reclamo de otro dia', opg_adviento2026_validar_reclamo(2, $inicio)['code'], 'wrong_day');
ar_prueba('reclamo del dia actual', opg_adviento2026_validar_reclamo(1, $inicio), array(
    'success' => true, 'code' => 'claim_allowed', 'message' => '',
));
ar_prueba('texto de auditoria completo', opg_adviento2026_texto_auditoria(1, $catalogo[1]),
    'Dia 1: Cofre Dial T2 (CFD002), tipo objeto, cantidad +1.');

echo ($fallos ? 'CON FALLOS' : 'OK') . " Adviento 2026 reglas: {$pruebas} pruebas, {$fallos} fallos\n";
exit($fallos ? 1 : 0);
