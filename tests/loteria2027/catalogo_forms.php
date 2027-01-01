<?php
/** Lotería 2027 (LT-3): lectura de formularios y extras (sin base de datos). */
define('IN_MYBB', 1);
require_once __DIR__ . '/../../inc/plugins/lib/loteria2027_catalogo.php';
$fallos = 0; $pruebas = 0;
function lt_prueba($n, $a, $e) { global $fallos, $pruebas; $pruebas++; if ($a !== $e) { $fallos++; echo "FALLA: $n\n esperado: " . var_export($e, true) . "\n obtenido: " . var_export($a, true) . "\n"; } }

list($ex, $er) = opg_lot_parsear_extras("nikas 70\n\n berries   70000000 \r\nobjeto CFR001 2");
lt_prueba('extras válidos', array(count($ex), $er), array(3, array()));
lt_prueba('extra objeto', $ex[2], array('tipo' => 'objeto', 'id' => 'CFR001', 'cantidad' => 2, 'nombre' => '2 x CFR001'));
lt_prueba('nombre de recurso', $ex[1]['nombre'], '70.000.000 Berries');
list($ex, $er) = opg_lot_parsear_extras('oro 5');
lt_prueba('tipo desconocido', array(count($ex), count($er)), array(0, 1));
list($ex, $er) = opg_lot_parsear_extras('nikas cero');
lt_prueba('cantidad no numérica', count($er), 1);
list($ex, $er) = opg_lot_parsear_extras('objeto CFR001');
lt_prueba('objeto sin cantidad', count($er), 1);
list($ex, $er) = opg_lot_parsear_extras("objeto A'B 2");
lt_prueba('ID de objeto con comilla', count($er), 1);
lt_prueba('texto de ida y vuelta', opg_lot_extras_a_texto(array(array('tipo' => 'nikas', 'id' => '', 'cantidad' => 70), array('tipo' => 'objeto', 'id' => 'X1', 'cantidad' => 2))), "nikas 70\nobjeto X1 2");

list($p, $er) = opg_lot_premio_desde_formulario(array('tier' => 'raro', 'tipo' => 'objeto', 'objeto_id' => ' THR001 ', 'cantidad_entrega' => '1', 'unidades' => '5'));
lt_prueba('formulario válido', array($er, $p['objeto_id'], $p['unidades_restantes']), array(array(), 'THR001', 5));
list($p, $er) = opg_lot_premio_desde_formulario(array('tier' => 'comun', 'tipo' => 'berries', 'cantidad_entrega' => '2027000', 'ilimitado' => '1'));
lt_prueba('recurso ilimitado', array($p['nombre'], $p['ilimitado'], $p['unidades_iniciales']), array('2.027.000 Berries', 1, 0));
list($p, $er) = opg_lot_premio_desde_formulario(array());
lt_prueba('formulario vacío falla', $p === null && count($er) >= 3, true);
list($p, $er) = opg_lot_premio_desde_formulario(array('tier' => 'raro', 'tipo' => 'objeto', 'objeto_id' => '', 'cantidad_entrega' => '1', 'unidades' => '5'));
lt_prueba('objeto sin ID', $p, null);
list($p, $er) = opg_lot_premio_desde_formulario(array('tier' => 'raro', 'tipo' => 'objeto', 'objeto_id' => 'A', 'cantidad_entrega' => '1', 'unidades' => '5x'));
lt_prueba('unidades con basura', $p, null);

if ($fallos) { echo "$fallos de $pruebas pruebas fallaron.\n"; exit(1); }
echo "OK lotería 2027 formularios: $pruebas pruebas.\n";
