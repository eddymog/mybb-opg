<?php
/**
 * Rifa 2027: la experiencia (mybb_users.newpoints, MyISAM, sin transacciones) no debe quedar aplicada cuando
 * la transacción se deshace. Antes, la prueba de canje de staff regalaba experiencia de verdad.
 */
require_once __DIR__ . '/harness_db.php';
$db = rf_preparar_base('opg_rifa2027_exp');
require_once MYBB_ROOT . 'inc/plugins/lib/rifa2027_store.php';

$T0 = strtotime('2027-01-05 12:00:00 Europe/Madrid');
function q($sql) { global $db; return $db->write_query($sql); }
function una($sql) { global $db; $r = $db->fetch_array($db->write_query($sql)); return $r ? array_values($r)[0] : null; }
function exp_de($uid) { return (float)una("SELECT newpoints FROM mybb_users WHERE uid=$uid"); }
$k = 0;
function clave() { global $k; return sprintf('clave-%08d', ++$k); }
$siempre1 = function ($min, $max) { return $min; };

rf_prueba('la tabla de usuarios del arnés es MyISAM (como producción)', una("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mybb_users'"), 'MyISAM');

rf_dar_actividad($db->link, 1, $T0 - 86400);
q("REPLACE INTO mybb_op_fichas (fid,nombre,nika,aprobada_por) VALUES (1,'P1',0,'staff')");
q("REPLACE INTO mybb_users (uid,username,newpoints) VALUES (1,'u1',1000.50)");
q("INSERT INTO mybb_op_objetos (objeto_id,nombre) VALUES ('PPLT2027','PPLT2027')");
q("INSERT INTO mybb_op_inventario (objeto_id,uid,cantidad) VALUES ('PPLT2027',1,10)");
$extras = $db->escape_string(json_encode(array(array('tipo' => 'nikas', 'cantidad' => 27))));
q("INSERT INTO mybb_op_rifa2027_premios (tier,orden,nombre,tipo,objeto_id,cantidad_entrega,extras_json,ilimitado,unidades_iniciales,unidades_restantes)
   VALUES ('comun',1,'Pack exp','experiencia','',127,'$extras',0,9,9)");
q("UPDATE mybb_op_rifa2027_config SET estado='en_curso' WHERE id=1");

for ($i = 0; $i < 20; $i++) { opg_rifa_probar_canje(1); }
rf_prueba('la prueba de staff NO cambia la experiencia', exp_de(1), 1000.50);

$c = clave();
$r = opg_rifa_canjear(1, $c, 'u1', $T0, $siempre1);
rf_prueba('canje con experiencia ok', $r['code'], 'claimed');
rf_prueba('el canje suma la experiencia exactamente una vez', exp_de(1), 1127.50);
rf_prueba('el canje suma sus extras', (int)una('SELECT nika FROM mybb_op_fichas WHERE fid=1'), 27);

$r = opg_rifa_canjear(1, $c, 'u1', $T0, $siempre1);
rf_prueba('repetir la misma clave no vuelve a sumar', array($r['code'], exp_de(1)), array('duplicate', 1127.50));

/* Una entrega que falla (objeto inexistente en un extra) no deja experiencia */
$extrasMal = $db->escape_string(json_encode(array(array('tipo' => 'objeto', 'id' => 'NOEXISTE', 'cantidad' => 1))));
q("UPDATE mybb_op_rifa2027_premios SET unidades_restantes = 0");
q("INSERT INTO mybb_op_rifa2027_premios (tier,orden,nombre,tipo,objeto_id,cantidad_entrega,extras_json,ilimitado,unidades_iniciales,unidades_restantes)
   VALUES ('comun',2,'Pack roto','experiencia','',500,'$extrasMal',0,5,5)");
$r = opg_rifa_canjear(1, clave(), 'u1', $T0, $siempre1);
rf_prueba('entrega fallida: no se concede experiencia', array($r['code'], exp_de(1)), array('delivery_failed', 1127.50));
$r = opg_rifa_probar_canje(1);
rf_prueba('prueba con entrega fallida: no se concede experiencia', array($r['code'], exp_de(1)), array('delivery_failed', 1127.50));

/* Revertir resta la experiencia una vez */
$id = (int)una('SELECT id FROM mybb_op_rifa2027_canjes WHERE uid=1 ORDER BY id LIMIT 1');
$r = opg_rifa_revertir_canje($id);
rf_prueba('revertir ok y resta la experiencia', array($r['code'], exp_de(1)), array('reverted', 1000.50));
rf_prueba('revertir dos veces no resta más', array(opg_rifa_revertir_canje($id)['code'], exp_de(1)), array('already_reverted', 1000.50));

/* Revertir sin experiencia suficiente no deja nada a medias */
q("UPDATE mybb_users SET newpoints = 5 WHERE uid=1");
q("UPDATE mybb_op_rifa2027_premios SET unidades_restantes = 9 WHERE nombre='Pack exp'");
opg_rifa_canjear(1, clave(), 'u1', $T0, $siempre1);
q("UPDATE mybb_users SET newpoints = 100 WHERE uid=1");
$id2 = (int)una('SELECT MAX(id) FROM mybb_op_rifa2027_canjes WHERE uid=1');
$r = opg_rifa_revertir_canje($id2);
rf_prueba('revertir sin experiencia suficiente falla y no cambia nada', array($r['code'], exp_de(1), (int)una("SELECT revertido FROM mybb_op_rifa2027_canjes WHERE id=$id2")), array('not_reversible', 100.0, 0));

rf_terminar('experiencia');
