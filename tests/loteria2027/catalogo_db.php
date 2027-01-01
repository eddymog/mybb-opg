<?php
/** Lotería 2027 (LT-3): capa de datos del catálogo. Usa bootstrap_db (MySQL 5.7 de pruebas). */
require_once __DIR__ . '/harness_db.php';
$db = lt_preparar_base('opg_loteria2027_cat');
require_once MYBB_ROOT . 'inc/plugins/lib/loteria2027_catalogo.php';

foreach (array(array('CFR001', 'Cofre Básico', 1), array('CFR008', 'Cofre Legendario', 5), array('THR001', 'Tirada de Haki del Rey', 3), array('PPLT2027', 'Papeleta del Deseo', 1)) as $o) {
    $db->write_query("INSERT INTO mybb_op_objetos (objeto_id,nombre,tier) VALUES ('{$o[0]}','{$o[1]}',{$o[2]})");
}
lt_cierto('tablas listas', opg_lot_tablas_listas());
lt_prueba('catálogo sin bloquear', opg_lot_catalogo_bloqueado(), false);
lt_prueba('sin premios al inicio', opg_lot_premios_listar(), array());

function f($extra = array()) { return array_merge(array('tier' => 'raro', 'tipo' => 'objeto', 'objeto_id' => 'THR001', 'cantidad_entrega' => '1', 'unidades' => '5', 'nombre' => '', 'extras' => ''), $extra); }

$r = opg_lot_guardar_premio(f());
lt_prueba('alta de objeto', $r['ok'], true);
$id1 = $r['id'];
$p = opg_lot_premio_por_id($id1);
lt_prueba('nombre tomado del objeto', $p['nombre'], 'Tirada de Haki del Rey');
lt_prueba('unidades restantes = iniciales', array($p['unidades_iniciales'], $p['unidades_restantes']), array('5', '5'));
lt_prueba('orden inicial 10', $p['orden'], '10');

$r = opg_lot_guardar_premio(f(array('objeto_id' => 'thr001')));
lt_prueba('duplicado (sin distinguir mayúsculas) rechazado', $r['ok'], false);
lt_prueba('un solo premio tras el duplicado', count(opg_lot_premios_listar()), 1);
$r = opg_lot_guardar_premio(f(array('objeto_id' => 'NOEXISTE')));
lt_prueba('objeto inexistente rechazado', $r['ok'], false);
lt_cierto('mensaje menciona el objeto', strpos(implode('|', $r['errores']), 'NOEXISTE') !== false);
$r = opg_lot_guardar_premio(f(array('objeto_id' => "X'; DROP TABLE mybb_op_objetos;--")));
lt_prueba('ID con comillas rechazado', $r['ok'], false);
lt_prueba('tabla objetos intacta', (int)$db->fetch_array($db->write_query('SELECT COUNT(*) n FROM mybb_op_objetos'))['n'], 4);
$r = opg_lot_guardar_premio(f(array('tier' => 'epico')));
lt_prueba('tier inválido rechazado', $r['ok'], false);
$r = opg_lot_guardar_premio(f(array('tipo' => 'oro')));
lt_prueba('tipo inválido rechazado', $r['ok'], false);
$r = opg_lot_guardar_premio(f(array('unidades' => '0', 'objeto_id' => 'CFR008')));
lt_prueba('unidades 0 rechazadas', $r['ok'], false);
$r = opg_lot_guardar_premio(f(array('cantidad_entrega' => '-3', 'objeto_id' => 'CFR008')));
lt_prueba('cantidad negativa rechazada', $r['ok'], false);
$r = opg_lot_guardar_premio(f(array('ilimitado' => '1', 'objeto_id' => 'CFR008')));
lt_prueba('ilimitado fuera de Común rechazado', $r['ok'], false);

$r = opg_lot_guardar_premio(f(array('tier' => 'legendario', 'objeto_id' => 'CFR008', 'unidades' => '2', 'cantidad_entrega' => '3')));
lt_prueba('alta legendario', $r['ok'], true);
lt_prueba('nombre con cantidad', opg_lot_premio_por_id($r['id'])['nombre'], '3 x Cofre Legendario');
$idLeg = $r['id'];

$r = opg_lot_guardar_premio(array('tier' => 'comun', 'tipo' => 'nikas', 'cantidad_entrega' => '7', 'ilimitado' => '1'));
lt_prueba('alta común ilimitado recurso', $r['ok'], true);
lt_prueba('nombre automático de recurso', opg_lot_premio_por_id($r['id'])['nombre'], '7 Nikas');
lt_prueba('ilimitado sin unidades', opg_lot_premio_por_id($r['id'])['unidades_iniciales'], '0');
$idComun = $r['id'];

$r = opg_lot_guardar_premio(array('tier' => 'infrecuente', 'tipo' => 'nikas', 'cantidad_entrega' => '70', 'unidades' => '10',
    'extras' => "berries 70000000\npuntos_oficio 2027\nobjeto CFR001 2"));
lt_prueba('alta de pack', $r['ok'], true);
$pack = opg_lot_premio_por_id($r['id']);
lt_prueba('nombre de pack', strpos($pack['nombre'], 'Pack: 70 Nikas, ') === 0, true);
lt_prueba('extras guardados', count(json_decode($pack['extras_json'], true)), 3);
$idPack = $r['id'];
$r = opg_lot_guardar_premio(array('tier' => 'infrecuente', 'tipo' => 'nikas', 'cantidad_entrega' => '70', 'unidades' => '3',
    'extras' => "objeto NOEXISTE 1"));
lt_prueba('pack con objeto inexistente rechazado', $r['ok'], false);
$r = opg_lot_guardar_premio(array('tier' => 'infrecuente', 'tipo' => 'nikas', 'cantidad_entrega' => '71', 'unidades' => '3', 'extras' => "oro 5"));
lt_prueba('extra mal formado rechazado', $r['ok'], false);

/* edición */
$r = opg_lot_guardar_premio(f(array('unidades' => '9', 'nombre' => 'Haki 9')), $id1);
lt_prueba('edición', $r['ok'], true);
$p = opg_lot_premio_por_id($id1);
lt_prueba('edición aplicada', array($p['nombre'], $p['unidades_iniciales'], $p['unidades_restantes']), array('Haki 9', '9', '9'));
lt_prueba('editar un id inexistente', opg_lot_guardar_premio(f(), 9999)['ok'], false);
$otro = opg_lot_guardar_premio(f(array('objeto_id' => 'CFR001', 'unidades' => '2')));
$r = opg_lot_guardar_premio(f(array('objeto_id' => 'CFR001')), $id1);
lt_prueba('editar para duplicar otro es rechazado', $r['ok'], false);
$r = opg_lot_guardar_premio(f(array('objeto_id' => 'THR001', 'unidades' => '4')), $id1);
lt_prueba('editar sin cambiar la clave es válido', $r['ok'], true);

/* orden */
$idRaro2 = $otro['id'];
$raros = array_values(array_filter(opg_lot_premios_listar(), function ($p) { return $p['tier'] === 'raro'; }));
lt_prueba('orden de raros', array_column($raros, 'id'), array($id1, $idRaro2));
opg_lot_mover_premio($idRaro2, 'arriba');
$raros = array_values(array_filter(opg_lot_premios_listar(), function ($p) { return $p['tier'] === 'raro'; }));
lt_prueba('sube un premio', array_column($raros, 'id'), array($idRaro2, $id1));
opg_lot_mover_premio($idRaro2, 'arriba');
$raros = array_values(array_filter(opg_lot_premios_listar(), function ($p) { return $p['tier'] === 'raro'; }));
lt_prueba('subir el primero no cambia nada', array_column($raros, 'id'), array($idRaro2, $id1));
opg_lot_mover_premio($idRaro2, 'abajo');
$raros = array_values(array_filter(opg_lot_premios_listar(), function ($p) { return $p['tier'] === 'raro'; }));
lt_prueba('baja un premio', array_column($raros, 'id'), array($id1, $idRaro2));
lt_prueba('dirección inválida', opg_lot_mover_premio($id1, 'lado')['ok'], false);
$tiers = array_column(opg_lot_premios_listar(), 'tier');
lt_prueba('listado ordenado por tier', $tiers, array('comun', 'infrecuente', 'raro', 'raro', 'legendario'));

/* estado */
$est = opg_lot_estado_catalogo();
lt_prueba('sin errores con un Común ilimitado', $est['errores'], array());
lt_cierto('probabilidades suman 1', abs(array_sum($est['probabilidades']) - 1.0) < 1e-9);
lt_prueba('sin objetos faltantes', $est['faltantes'], array());
lt_prueba('resumen legendario unidades', $est['resumen']['legendario']['unidades'], 2);

/* borrado */
lt_prueba('borrar', opg_lot_borrar_premio($idRaro2)['ok'], true);
lt_prueba('borrar inexistente', opg_lot_borrar_premio($idRaro2)['ok'], false);
lt_prueba('quedan 4', count(opg_lot_premios_listar()), 4);
opg_lot_borrar_premio($idComun);
$est = opg_lot_estado_catalogo();
lt_cierto('sin ilimitado el catálogo es inválido', strpos(implode('|', $est['errores']), 'Común necesita') !== false);

/* bloqueo */
$db->write_query('UPDATE mybb_op_loteria2027_config SET catalogo_bloqueado = 1 WHERE id = 1');
lt_prueba('bloqueado', opg_lot_catalogo_bloqueado(), true);
lt_prueba('no se puede crear', opg_lot_guardar_premio(f(array('objeto_id' => 'CFR001')))['ok'], false);
lt_prueba('no se puede editar', opg_lot_guardar_premio(f(array('unidades' => '1')), $id1)['ok'], false);
lt_prueba('no se puede borrar', opg_lot_borrar_premio($id1)['ok'], false);
lt_prueba('no se puede mover', opg_lot_mover_premio($id1, 'abajo')['ok'], false);
lt_prueba('el premio sigue igual', opg_lot_premio_por_id($id1)['unidades_iniciales'], '4');
$db->write_query("UPDATE mybb_op_loteria2027_config SET catalogo_bloqueado = 0, estado = 'en_curso' WHERE id = 1");
lt_prueba('en curso también bloquea', opg_lot_catalogo_bloqueado(), true);

$db->write_query('DROP DATABASE opg_loteria2027_cat');
lt_terminar('lotería 2027 catálogo');
