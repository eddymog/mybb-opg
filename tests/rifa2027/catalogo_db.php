<?php
/** Rifa 2027 (LT-3): capa de datos del catálogo. Usa bootstrap_db (MySQL 5.7 de pruebas). */
require_once __DIR__ . '/harness_db.php';
$db = rf_preparar_base('opg_rifa2027_cat');
require_once MYBB_ROOT . 'inc/plugins/lib/rifa2027_catalogo.php';

foreach (array(array('CFR001', 'Cofre Básico', 1), array('CFR008', 'Cofre Legendario', 5), array('THR001', 'Tirada de Haki del Rey', 3), array('PPLT2027', 'Papeleta del Deseo', 1)) as $o) {
    $db->write_query("INSERT INTO mybb_op_objetos (objeto_id,nombre,tier) VALUES ('{$o[0]}','{$o[1]}',{$o[2]})");
}
rf_cierto('tablas listas', opg_rifa_tablas_listas());
rf_prueba('catálogo sin bloquear', opg_rifa_catalogo_bloqueado(), false);
rf_prueba('sin premios al inicio', opg_rifa_premios_listar(), array());

function f($extra = array()) { return array_merge(array('tier' => 'raro', 'tipo' => 'objeto', 'objeto_id' => 'THR001', 'cantidad_entrega' => '1', 'unidades' => '5', 'nombre' => '', 'extras' => ''), $extra); }

$r = opg_rifa_guardar_premio(f());
rf_prueba('alta de objeto', $r['ok'], true);
$id1 = $r['id'];
$p = opg_rifa_premio_por_id($id1);
rf_prueba('nombre tomado del objeto', $p['nombre'], 'Tirada de Haki del Rey');
rf_prueba('unidades restantes = iniciales', array($p['unidades_iniciales'], $p['unidades_restantes']), array('5', '5'));
rf_prueba('orden inicial 10', $p['orden'], '10');

$r = opg_rifa_guardar_premio(f(array('objeto_id' => 'thr001')));
rf_prueba('duplicado (sin distinguir mayúsculas) rechazado', $r['ok'], false);
rf_prueba('un solo premio tras el duplicado', count(opg_rifa_premios_listar()), 1);
$r = opg_rifa_guardar_premio(f(array('objeto_id' => 'NOEXISTE')));
rf_prueba('objeto inexistente rechazado', $r['ok'], false);
rf_cierto('mensaje menciona el objeto', strpos(implode('|', $r['errores']), 'NOEXISTE') !== false);
$r = opg_rifa_guardar_premio(f(array('objeto_id' => "X'; DROP TABLE mybb_op_objetos;--")));
rf_prueba('ID con comillas rechazado', $r['ok'], false);
rf_prueba('tabla objetos intacta', (int)$db->fetch_array($db->write_query('SELECT COUNT(*) n FROM mybb_op_objetos'))['n'], 4);
$r = opg_rifa_guardar_premio(f(array('tier' => 'epico')));
rf_prueba('tier inválido rechazado', $r['ok'], false);
$r = opg_rifa_guardar_premio(f(array('tipo' => 'oro')));
rf_prueba('tipo inválido rechazado', $r['ok'], false);
$r = opg_rifa_guardar_premio(f(array('unidades' => '0', 'objeto_id' => 'CFR008')));
rf_prueba('unidades 0 rechazadas', $r['ok'], false);
$r = opg_rifa_guardar_premio(f(array('cantidad_entrega' => '-3', 'objeto_id' => 'CFR008')));
rf_prueba('cantidad negativa rechazada', $r['ok'], false);
$r = opg_rifa_guardar_premio(f(array('ilimitado' => '1', 'objeto_id' => 'CFR008')));
rf_prueba('ilimitado fuera de Común rechazado', $r['ok'], false);

$r = opg_rifa_guardar_premio(f(array('tier' => 'legendario', 'objeto_id' => 'CFR008', 'unidades' => '2', 'cantidad_entrega' => '3')));
rf_prueba('alta legendario', $r['ok'], true);
rf_prueba('nombre con cantidad', opg_rifa_premio_por_id($r['id'])['nombre'], '3 x Cofre Legendario');
$idLeg = $r['id'];

$r = opg_rifa_guardar_premio(array('tier' => 'comun', 'tipo' => 'nikas', 'cantidad_entrega' => '7', 'ilimitado' => '1'));
rf_prueba('alta común ilimitado recurso', $r['ok'], true);
rf_prueba('nombre automático de recurso', opg_rifa_premio_por_id($r['id'])['nombre'], '7 Nikas');
rf_prueba('ilimitado sin unidades', opg_rifa_premio_por_id($r['id'])['unidades_iniciales'], '0');
$idComun = $r['id'];

$r = opg_rifa_guardar_premio(array('tier' => 'infrecuente', 'tipo' => 'nikas', 'cantidad_entrega' => '70', 'unidades' => '10',
    'extras' => "berries 70000000\npuntos_oficio 2027\nobjeto CFR001 2"));
rf_prueba('alta de pack', $r['ok'], true);
$pack = opg_rifa_premio_por_id($r['id']);
rf_prueba('nombre de pack', strpos($pack['nombre'], 'Pack: 70 Nikas, ') === 0, true);
rf_prueba('extras guardados', count(json_decode($pack['extras_json'], true)), 3);
$idPack = $r['id'];
$r = opg_rifa_guardar_premio(array('tier' => 'infrecuente', 'tipo' => 'nikas', 'cantidad_entrega' => '70', 'unidades' => '3',
    'extras' => "objeto NOEXISTE 1"));
rf_prueba('pack con objeto inexistente rechazado', $r['ok'], false);
$r = opg_rifa_guardar_premio(array('tier' => 'infrecuente', 'tipo' => 'nikas', 'cantidad_entrega' => '71', 'unidades' => '3', 'extras' => "oro 5"));
rf_prueba('extra mal formado rechazado', $r['ok'], false);

/* edición */
$r = opg_rifa_guardar_premio(f(array('unidades' => '9', 'nombre' => 'Haki 9')), $id1);
rf_prueba('edición', $r['ok'], true);
$p = opg_rifa_premio_por_id($id1);
rf_prueba('edición aplicada', array($p['nombre'], $p['unidades_iniciales'], $p['unidades_restantes']), array('Haki 9', '9', '9'));
rf_prueba('editar un id inexistente', opg_rifa_guardar_premio(f(), 9999)['ok'], false);
$otro = opg_rifa_guardar_premio(f(array('objeto_id' => 'CFR001', 'unidades' => '2')));
$r = opg_rifa_guardar_premio(f(array('objeto_id' => 'CFR001')), $id1);
rf_prueba('editar para duplicar otro es rechazado', $r['ok'], false);
$r = opg_rifa_guardar_premio(f(array('objeto_id' => 'THR001', 'unidades' => '4')), $id1);
rf_prueba('editar sin cambiar la clave es válido', $r['ok'], true);

/* orden */
$idRaro2 = $otro['id'];
$raros = array_values(array_filter(opg_rifa_premios_listar(), function ($p) { return $p['tier'] === 'raro'; }));
rf_prueba('orden de raros', array_column($raros, 'id'), array($id1, $idRaro2));
opg_rifa_mover_premio($idRaro2, 'arriba');
$raros = array_values(array_filter(opg_rifa_premios_listar(), function ($p) { return $p['tier'] === 'raro'; }));
rf_prueba('sube un premio', array_column($raros, 'id'), array($idRaro2, $id1));
opg_rifa_mover_premio($idRaro2, 'arriba');
$raros = array_values(array_filter(opg_rifa_premios_listar(), function ($p) { return $p['tier'] === 'raro'; }));
rf_prueba('subir el primero no cambia nada', array_column($raros, 'id'), array($idRaro2, $id1));
opg_rifa_mover_premio($idRaro2, 'abajo');
$raros = array_values(array_filter(opg_rifa_premios_listar(), function ($p) { return $p['tier'] === 'raro'; }));
rf_prueba('baja un premio', array_column($raros, 'id'), array($id1, $idRaro2));
rf_prueba('dirección inválida', opg_rifa_mover_premio($id1, 'lado')['ok'], false);
$tiers = array_column(opg_rifa_premios_listar(), 'tier');
rf_prueba('listado ordenado por tier', $tiers, array('comun', 'infrecuente', 'raro', 'raro', 'legendario'));

/* estado */
$est = opg_rifa_estado_catalogo();
rf_prueba('sin errores con un Común ilimitado', $est['errores'], array());
rf_cierto('probabilidades suman 1', abs(array_sum($est['probabilidades']) - 1.0) < 1e-9);
rf_prueba('sin objetos faltantes', $est['faltantes'], array());
rf_prueba('resumen legendario unidades', $est['resumen']['legendario']['unidades'], 2);

/* borrado */
rf_prueba('borrar', opg_rifa_borrar_premio($idRaro2)['ok'], true);
rf_prueba('borrar inexistente', opg_rifa_borrar_premio($idRaro2)['ok'], false);
rf_prueba('quedan 4', count(opg_rifa_premios_listar()), 4);
opg_rifa_borrar_premio($idComun);
$est = opg_rifa_estado_catalogo();
rf_cierto('sin ilimitado el catálogo es inválido', strpos(implode('|', $est['errores']), 'Común necesita') !== false);

/* bloqueo */
$db->write_query('UPDATE mybb_op_rifa2027_config SET catalogo_bloqueado = 1 WHERE id = 1');
rf_prueba('bloqueado', opg_rifa_catalogo_bloqueado(), true);
rf_prueba('no se puede crear', opg_rifa_guardar_premio(f(array('objeto_id' => 'CFR001')))['ok'], false);
rf_prueba('no se puede editar', opg_rifa_guardar_premio(f(array('unidades' => '1')), $id1)['ok'], false);
rf_prueba('no se puede borrar', opg_rifa_borrar_premio($id1)['ok'], false);
rf_prueba('no se puede mover', opg_rifa_mover_premio($id1, 'abajo')['ok'], false);
rf_prueba('el premio sigue igual', opg_rifa_premio_por_id($id1)['unidades_iniciales'], '4');
$db->write_query("UPDATE mybb_op_rifa2027_config SET catalogo_bloqueado = 0, estado = 'en_curso' WHERE id = 1");
rf_prueba('en curso también bloquea', opg_rifa_catalogo_bloqueado(), true);
rf_prueba('en curso: modo cerrado', opg_rifa_catalogo_modo(), 'cerrado');

/* En pausa: se pueden añadir premios y tocar los que nadie ha obtenido; los entregados quedan fijos */
$db->write_query("UPDATE mybb_op_rifa2027_config SET catalogo_bloqueado = 1, estado = 'pausada' WHERE id = 1");
rf_prueba('pausada: modo pausa', opg_rifa_catalogo_modo(), 'pausa');
$db->write_query("INSERT INTO mybb_op_rifa2027_canjes (uid,premio_id,tier,nombre,dia_evento,clave,fecha,revertido) VALUES (1,{$id1},'raro','x','2027-01-05','clave-000001',1,1)");
rf_cierto('un premio con canjes (aunque revertido) queda fijo', opg_rifa_premio_tiene_canjes($id1));
rf_prueba('pausada: no se edita uno entregado', opg_rifa_guardar_premio(f(array('unidades' => '1')), $id1)['ok'], false);
rf_prueba('pausada: no se borra uno entregado', opg_rifa_borrar_premio($id1)['ok'], false);
rf_prueba('pausada: no se mueve uno entregado', opg_rifa_mover_premio($id1, 'abajo')['ok'], false);
$r = opg_rifa_guardar_premio(f(array('objeto_id' => 'PPLT2027', 'tier' => 'legendario', 'unidades' => '3')));
rf_prueba('pausada: se puede añadir un premio', $r['ok'], true);
$idNuevo = $r['id'];
$pn = opg_rifa_premio_por_id($idNuevo);
rf_prueba('el premio nuevo entra con todas sus unidades', array($pn['unidades_iniciales'], $pn['unidades_restantes']), array('3', '3'));
rf_prueba('pausada: se edita uno sin entregar', opg_rifa_guardar_premio(f(array('objeto_id' => 'PPLT2027', 'tier' => 'legendario', 'unidades' => '4')), $idNuevo)['ok'], true);
rf_prueba('la edición deja restantes = iniciales', opg_rifa_premio_por_id($idNuevo)['unidades_restantes'], '4');
rf_prueba('pausada: se borra uno sin entregar', opg_rifa_borrar_premio($idNuevo)['ok'], true);
rf_prueba('el entregado sigue ahí', opg_rifa_premio_por_id($id1)['unidades_iniciales'], '4');
/* Cambiar las unidades de un premio ya entregado */
$db->write_query("UPDATE mybb_op_rifa2027_canjes SET revertido = 0 WHERE premio_id = {$id1}");
$db->write_query("UPDATE mybb_op_rifa2027_premios SET unidades_iniciales = 4, unidades_restantes = 3 WHERE id = {$id1}");
$r = opg_rifa_cambiar_unidades($id1, 10);
$pu = opg_rifa_premio_por_id($id1);
rf_prueba('subir unidades de un premio entregado', array($r['ok'], $pu['unidades_iniciales'], $pu['unidades_restantes']), array(true, '10', '9'));
rf_prueba('no baja de lo ya entregado', opg_rifa_cambiar_unidades($id1, 0)['ok'], false);
$db->write_query("INSERT INTO mybb_op_rifa2027_canjes (uid,premio_id,tier,nombre,dia_evento,clave,fecha,revertido) VALUES (2,{$id1},'raro','x','2027-01-05','clave-000002',1,0),(3,{$id1},'raro','x','2027-01-05','clave-000003',1,0)");
rf_prueba('no baja por debajo de las entregadas (3)', opg_rifa_cambiar_unidades($id1, 2)['ok'], false);
rf_prueba('bajar hasta lo entregado es válido', array(opg_rifa_cambiar_unidades($id1, 3)['ok'], opg_rifa_premio_por_id($id1)['unidades_restantes']), array(true, '0'));
rf_prueba('unidades no numéricas rechazadas', opg_rifa_cambiar_unidades($id1, 'abc')['ok'], false);
$db->write_query("UPDATE mybb_op_rifa2027_premios SET unidades_iniciales = 4, unidades_restantes = 1 WHERE id = {$id1}");
$db->write_query("UPDATE mybb_op_rifa2027_config SET estado = 'en_curso' WHERE id = 1");
rf_prueba('en curso no se cambian unidades', opg_rifa_cambiar_unidades($id1, 50)['ok'], false);
$db->write_query("UPDATE mybb_op_rifa2027_config SET estado = 'pausada' WHERE id = 1");

/* Un tier que ya se quedó sin unidades también admite premios nuevos mientras está en pausa */
$db->write_query("UPDATE mybb_op_rifa2027_premios SET unidades_restantes = 0 WHERE id = {$id1}");
$r = opg_rifa_guardar_premio(f(array('objeto_id' => 'CFR001', 'tier' => 'raro', 'unidades' => '2')));
rf_prueba('pausada: se añade a un tier agotado', $r['ok'], true);
require_once MYBB_ROOT . 'inc/plugins/lib/rifa2027.php';
$disp = array_values(array_filter(opg_rifa_premios_listar(), function ($p) { return opg_rifa_premio_disponible($p); }));
rf_cierto('el tier agotado vuelve a tener premios disponibles', in_array('raro', array_column($disp, 'tier'), true));
rf_prueba('y se puede borrar mientras nadie lo obtenga', opg_rifa_borrar_premio($r['id'])['ok'], true);
$db->write_query("UPDATE mybb_op_rifa2027_config SET estado = 'terminada' WHERE id = 1");
rf_prueba('terminada: no se añade', opg_rifa_guardar_premio(f(array('objeto_id' => 'CFR001')))['ok'], false);

$db->write_query('DROP DATABASE opg_rifa2027_cat');
rf_terminar('rifa 2027 catálogo');
