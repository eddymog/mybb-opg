<?php
/** Rifa 2027 (#71): almacén y transacciones. Usa bootstrap_db (MySQL 5.7 de pruebas). */
require_once __DIR__ . '/harness_db.php';
$db = rf_preparar_base('opg_rifa2027_alm');
require_once MYBB_ROOT . 'inc/plugins/lib/rifa2027_store.php';

$T0 = strtotime('2027-01-05 12:00:00 Europe/Madrid');
function q($sql) { global $db; return $db->write_query($sql); }
function una($sql) { global $db; $r = $db->fetch_array($db->write_query($sql)); return $r ? array_values($r)[0] : null; }
function inv($uid, $id) { return (int)una("SELECT COALESCE(SUM(cantidad),0) FROM mybb_op_inventario WHERE uid=$uid AND objeto_id='$id'"); }
function ficha($uid, $nikas = 0, $aprob = 'staff', $muerto = 'NULL') {
    global $db, $T0;
    rf_dar_actividad($db->link, $uid, $T0 - 86400);
    q("REPLACE INTO mybb_op_fichas (fid,nombre,nika,aprobada_por,muerto) VALUES ($uid,'P$uid',$nikas,'$aprob',$muerto)");
    q("REPLACE INTO mybb_users (uid,username) VALUES ($uid,'u$uid')");
}
function premio($tier, $tipo, $obj, $cant, $uni, $ilim = 0, $extras = null) {
    global $db;
    $e = $extras ? "'" . $db->escape_string(json_encode($extras)) . "'" : 'NULL';
    q("INSERT INTO mybb_op_rifa2027_premios (tier,orden,nombre,tipo,objeto_id,cantidad_entrega,extras_json,ilimitado,unidades_iniciales,unidades_restantes)
       VALUES ('$tier',10,'Premio $obj','$tipo','$obj',$cant,$e,$ilim,$uni,$uni)");
    return (int)$db->insert_id();
}
$k = 0;
function clave() { global $k; return sprintf('clave-%08d', ++$k); }
$siempre1 = function ($min, $max) { return $min; };

foreach (array('CFR001', 'PPLT2027', 'RARO01', 'PACK01', 'EXTRA01') as $o) { q("INSERT INTO mybb_op_objetos (objeto_id,nombre) VALUES ('$o','$o')"); }

/* Estados sin iniciar */
ficha(1, 20);
q("INSERT INTO mybb_op_inventario (objeto_id,uid,cantidad) VALUES ('PPLT2027',1,10)");
$r = opg_rifa_canjear(1, clave(), 'u1', $T0);
rf_prueba('sin iniciar: no canjea', $r['code'], 'not_started');
rf_prueba('sin iniciar: papeletas intactas', inv(1, 'PPLT2027'), 10);
$r = opg_rifa_comprar_papeleta(1, clave(), 'u1', $T0);
rf_prueba('sin iniciar: no compra', $r['code'], 'not_active');
rf_prueba('petición inválida (clave corta)', opg_rifa_canjear(1, 'x')['code'], 'invalid_request');
rf_prueba('petición inválida (uid 0)', opg_rifa_canjear(0, clave())['code'], 'invalid_request');

/* Iniciar exige catálogo válido */
$r = opg_rifa_iniciar($T0);
rf_prueba('iniciar con catálogo vacío falla', $r['code'], 'invalid_catalog');
$pCfr = premio('comun', 'objeto', 'CFR001', 1, 3);
$pIlim = premio('comun', 'objeto', 'EXTRA01', 1, 0, 1);
$pRaro = premio('raro', 'objeto', 'RARO01', 1, 1);
$pPack = premio('infrecuente', 'objeto', 'PACK01', 1, 2, 0, array(array('tipo' => 'nikas', 'cantidad' => 7), array('tipo' => 'berries', 'cantidad' => 1000)));
/* Prueba de canje de staff: no deja rastro */
q("UPDATE mybb_op_rifa2027_premios SET unidades_restantes = 0 WHERE ilimitado = 0");
$foto = function () { $t = array(); foreach (array('mybb_op_rifa2027_premios', 'mybb_op_rifa2027_canjes', 'mybb_op_rifa2027_config', 'mybb_op_inventario', 'mybb_op_fichas', 'mybb_users') as $tab) { $t[$tab] = $GLOBALS['db']->fetch_array($GLOBALS['db']->write_query("CHECKSUM TABLE $tab"))['Checksum']; } return $t; };
$antes = $foto();
$r = opg_rifa_probar_canje(1);
rf_prueba('probar sin iniciar funciona', array($r['success'], $r['code'], $r['data']['prueba']), array(true, 'test', true));
$r = opg_rifa_probar_canje(1, 'raro');
rf_prueba('probar forzando el tier raro', array($r['success'], $r['data']['tier']), array(true, 'raro'));
$r = opg_rifa_probar_canje(1, 'legendario');
rf_prueba('tier sin premios', $r['code'], 'finished');
rf_prueba('tier inválido', opg_rifa_probar_canje(1, 'epico')['code'], 'invalid_request');
rf_prueba('uid sin ficha', opg_rifa_probar_canje(99)['code'], 'not_eligible');
for ($i = 0; $i < 30; $i++) { opg_rifa_probar_canje(1, ($i % 2) ? 'infrecuente' : null); }
rf_prueba('probar no cambia nada en la base (premios, canjes, config, inventario, fichas)', $foto(), $antes);
rf_prueba('probar no deja el stock relleno', (int)una("SELECT SUM(unidades_restantes) FROM mybb_op_rifa2027_premios WHERE ilimitado=0"), 0);
q("DELETE FROM mybb_op_objetos WHERE objeto_id='PACK01'");
$r = opg_rifa_probar_canje(1, 'infrecuente');
rf_prueba('probar detecta un objeto que falta en un pack', array($r['success'], $r['code']), array(false, 'delivery_failed'));
q("INSERT INTO mybb_op_objetos (objeto_id,nombre) VALUES ('PACK01','PACK01')");

$r = opg_rifa_iniciar($T0);
rf_prueba('iniciar ok', $r['code'], 'started');
rf_prueba('iniciar dos veces falla', opg_rifa_iniciar($T0)['code'], 'invalid_state');
rf_cierto('catálogo bloqueado', opg_rifa_catalogo_bloqueado());

/* Canje básico */
$r = opg_rifa_canjear(1, ($c = clave()), 'u1', $T0, $siempre1);
rf_prueba('canje ok', $r['code'], 'claimed');
rf_prueba('consume exactamente 1 papeleta', inv(1, 'PPLT2027'), 9);
rf_prueba('cupo restante 4', $r['data']['cupo_restante'], 4);
rf_prueba('canje registrado', (int)una('SELECT COUNT(*) FROM mybb_op_rifa2027_canjes'), 1);
$r2 = opg_rifa_canjear(1, $c, 'u1', $T0, $siempre1);
rf_prueba('idempotente por clave', $r2['code'], 'duplicate');
rf_prueba('idempotente: sin segundo consumo', inv(1, 'PPLT2027'), 9);

/* Ilimitado no cambia stock */
$stockAntes = (int)una("SELECT unidades_restantes FROM mybb_op_rifa2027_premios WHERE id=$pIlim");
// azar que elige ilimitado: tier comun (1), premio segun peso: CFR001 (3) luego ilimitado (1); r=4 -> ilimitado
$azarIlim = function ($min, $max) { return $max >= 4 && $min === 1 && $max <= 5 ? 4 : $min; };
$pesos = function_exists('opg_rifa_pesos_tiers');
$cuenta = 0;
$azarSec = function ($min, $max) use (&$cuenta) { $cuenta++; return $cuenta % 2 === 1 ? 1 : $max; };
$antesCanjes = (int)una('SELECT COUNT(*) FROM mybb_op_rifa2027_canjes');
$r = opg_rifa_canjear(1, clave(), 'u1', $T0, $azarSec);
rf_prueba('canje con azar alto elige ilimitado', $r['data']['premio'], 'Premio EXTRA01');
rf_prueba('ilimitado no cambia stock', (int)una("SELECT unidades_restantes FROM mybb_op_rifa2027_premios WHERE id=$pIlim"), $stockAntes);
rf_prueba('ilimitado entrega objeto', inv(1, 'EXTRA01'), 1);

/* Pack: principal y extras */
ficha(2, 0);
q("INSERT INTO mybb_op_inventario (objeto_id,uid,cantidad) VALUES ('PPLT2027',2,10)");
$azarPack = function ($min, $max) use ($db) { static $n = 0; $n++; return $n === 1 ? 41 : $min; }; // tier infrecuente (41..75)
$r = opg_rifa_canjear(2, clave(), 'u2', $T0, $azarPack);
rf_prueba('pack canje ok', $r['code'], 'claimed');
rf_prueba('pack principal', inv(2, 'PACK01'), 1);
rf_prueba('pack extra nikas', (int)una('SELECT nika FROM mybb_op_fichas WHERE fid=2'), 7);
rf_prueba('pack extra berries', (int)una('SELECT berries FROM mybb_op_fichas WHERE fid=2'), 1000);
rf_prueba('unidad del pack descontada', (int)una("SELECT unidades_restantes FROM mybb_op_rifa2027_premios WHERE id=$pPack"), 1);

/* Fallo de entrega: objeto borrado deshace papeleta y stock */
ficha(3, 0);
q("INSERT INTO mybb_op_inventario (objeto_id,uid,cantidad) VALUES ('PPLT2027',3,4)");
q("DELETE FROM mybb_op_objetos WHERE objeto_id='PACK01'");
$stockPack = (int)una("SELECT unidades_restantes FROM mybb_op_rifa2027_premios WHERE id=$pPack");
$azarPack2 = function ($min, $max) { static $n = 0; $n++; return $n === 1 ? 41 : $min; };
$r = opg_rifa_canjear(3, clave(), 'u3', $T0, $azarPack2);
rf_prueba('entrega imposible', $r['code'], 'delivery_failed');
rf_prueba('no se gasta papeleta', inv(3, 'PPLT2027'), 4);
rf_prueba('no se gasta stock', (int)una("SELECT unidades_restantes FROM mybb_op_rifa2027_premios WHERE id=$pPack"), $stockPack);
rf_prueba('sin canje registrado', (int)una('SELECT COUNT(*) FROM mybb_op_rifa2027_canjes WHERE uid=3'), 0);
q("INSERT INTO mybb_op_objetos (objeto_id,nombre) VALUES ('PACK01','PACK01')");

/* Pack todo o nada: extra con objeto inexistente */
$pMalo = premio('legendario', 'objeto', 'CFR001', 1, 1, 0, array(array('tipo' => 'nikas', 'cantidad' => 50), array('tipo' => 'objeto', 'id' => 'FANTASMA', 'cantidad' => 1)));
ficha(4, 0);
q("INSERT INTO mybb_op_inventario (objeto_id,uid,cantidad) VALUES ('PPLT2027',4,1)");
$azarLeg = function ($min, $max) { static $n = 0; $n++; return $n === 1 ? $max : $min; };
$r = opg_rifa_canjear(4, clave(), 'u4', $T0, $azarLeg);
rf_prueba('pack con extra roto falla', $r['code'], 'delivery_failed');
rf_prueba('pack roto: Nikas no quedan entregadas', (int)una('SELECT nika FROM mybb_op_fichas WHERE fid=4'), 0);
rf_prueba('pack roto: papeleta intacta', inv(4, 'PPLT2027'), 1);
q("DELETE FROM mybb_op_rifa2027_premios WHERE id=$pMalo");

/* Sin papeletas, no elegible */
ficha(5, 0);
rf_prueba('sin papeletas', opg_rifa_canjear(5, clave(), 'u5', $T0)['code'], 'no_tickets');
ficha(6, 0, 'sin_aprobar');
q("INSERT INTO mybb_op_inventario (objeto_id,uid,cantidad) VALUES ('PPLT2027',6,3)");
rf_prueba('ficha sin aprobar no participa', opg_rifa_canjear(6, clave(), 'u6', $T0)['code'], 'not_eligible');
ficha(7, 0, 'staff', "'1'");
rf_prueba('personaje muerto no participa', opg_rifa_canjear(7, clave(), 'u7', $T0)['code'], 'not_eligible');
rf_prueba('uid sin ficha', opg_rifa_canjear(99, clave(), 'x', $T0)['code'], 'not_eligible');

/* Actividad en la zona de rol (últimos 30 días) */
$ini = function ($uid) { ficha($uid); q("INSERT INTO mybb_op_inventario (objeto_id,uid,cantidad) VALUES ('PPLT2027',$uid,3)"); q("DELETE FROM mybb_posts WHERE uid=$uid"); };
$ini(60);
rf_prueba('sin ningún post no canjea', opg_rifa_canjear(60, clave(), 'u60', $T0, $siempre1)['code'], 'inactive');
rf_prueba('inactivo: no gasta papeleta', inv(60, 'PPLT2027'), 3);
rf_prueba('inactivo: sin canje registrado', (int)una('SELECT COUNT(*) FROM mybb_op_rifa2027_canjes WHERE uid=60'), 0);
rf_dar_actividad($db->link, 60, $T0 - 31 * 86400);
rf_prueba('post de hace 31 días no vale', opg_rifa_canjear(60, clave(), 'u60', $T0, $siempre1)['code'], 'inactive');
rf_dar_actividad($db->link, 60, $T0 - 5 * 86400, 20);
rf_prueba('post fuera de la zona de rol no vale', opg_rifa_canjear(60, clave(), 'u60', $T0, $siempre1)['code'], 'inactive');
rf_dar_actividad($db->link, 60, $T0 - 5 * 86400, 10, 0);
rf_prueba('post no visible no vale', opg_rifa_canjear(60, clave(), 'u60', $T0, $siempre1)['code'], 'inactive');
rf_dar_actividad($db->link, 60, $T0 - 5 * 86400, 10, 1, 0);
rf_prueba('tema no visible no vale', opg_rifa_canjear(60, clave(), 'u60', $T0, $siempre1)['code'], 'inactive');
rf_dar_actividad($db->link, 60, $T0 + 3600, 10);
rf_prueba('post posterior al momento del canje no vale', opg_rifa_canjear(60, clave(), 'u60', $T0, $siempre1)['code'], 'inactive');
rf_dar_actividad($db->link, 60, $T0 - 29 * 86400, 11);
rf_prueba('post hace 29 días en un subforo de rol sí vale', opg_rifa_canjear(60, clave(), 'u60', $T0, $siempre1)['code'], 'claimed');
$ini(61);
rf_dar_actividad($db->link, 61, $T0 - 30 * 86400 + 60, 10);
rf_prueba('justo dentro de los 30 días vale', opg_rifa_canjear(61, clave(), 'u61', $T0, $siempre1)['code'], 'claimed');
$ini(62);
rf_dar_actividad($db->link, 62, $T0 - 30 * 86400 - 60, 10);
rf_prueba('justo fuera de los 30 días no vale', opg_rifa_canjear(62, clave(), 'u62', $T0, $siempre1)['code'], 'inactive');
q("UPDATE mybb_op_fichas SET nika=10 WHERE fid=62");
rf_prueba('inactivo sí puede comprar papeletas', opg_rifa_comprar_papeleta(62, clave(), 'u62', $T0)['code'], 'bought');
rf_cierto('activo_en_rol es consultable', opg_rifa_activo_en_rol(61, $T0) === true && opg_rifa_activo_en_rol(62, $T0) === false && opg_rifa_activo_en_rol(0, $T0) === false);

/* Cupo diario y reinicio 06:00 Madrid */
ficha(8, 0);
q("INSERT INTO mybb_op_inventario (objeto_id,uid,cantidad) VALUES ('PPLT2027',8,30)");
$tarde = strtotime('2027-01-05 05:59:00 Europe/Madrid');
$ok = 0;
for ($i = 0; $i < 7; $i++) {
    $r = opg_rifa_canjear(8, clave(), 'u8', $tarde, $siempre1);
    if ($r['success']) { $ok++; } else { $ultimo = $r['code']; }
}
rf_prueba('máximo 5 canjes al día', $ok, 5);
rf_prueba('sexto rechazado por cupo', $ultimo, 'quota_reached');
$despues = strtotime('2027-01-05 06:00:00 Europe/Madrid');
rf_prueba('a las 06:00 el cupo se reinicia', opg_rifa_canjear(8, clave(), 'u8', $despues, $siempre1)['code'], 'claimed');
$ok = 0;
for ($i = 0; $i < 6; $i++) { if (opg_rifa_canjear(8, clave(), 'u8', $despues, $siempre1)['success']) { $ok++; } }
rf_prueba('tras reinicio caben 4 más (5 en total), sin acumular', $ok, 4);

/* Pausa */
opg_rifa_pausar();
rf_prueba('pausada no canjea', opg_rifa_canjear(1, clave(), 'u1', $T0 + 86400)['code'], 'paused');
rf_prueba('pausada no compra', opg_rifa_comprar_papeleta(1, clave(), 'u1', $T0)['code'], 'not_active');
rf_prueba('pausar dos veces falla', opg_rifa_pausar()['code'], 'invalid_state');
rf_prueba('reanudar', opg_rifa_reanudar()['code'], 'ok');

/* Compra */
ficha(9, 12);
rf_prueba('compra 1', opg_rifa_comprar_papeleta(9, ($c9 = clave()), 'u9', $T0)['code'], 'bought');
rf_prueba('compra cobra 5 Nikas', (int)una('SELECT nika FROM mybb_op_fichas WHERE fid=9'), 7);
rf_prueba('compra da 1 papeleta', inv(9, 'PPLT2027'), 1);
rf_prueba('compra idempotente', opg_rifa_comprar_papeleta(9, $c9, 'u9', $T0)['code'], 'duplicate');
rf_prueba('compra idempotente no cobra', (int)una('SELECT nika FROM mybb_op_fichas WHERE fid=9'), 7);
rf_prueba('compra 2', opg_rifa_comprar_papeleta(9, clave(), 'u9', $T0)['code'], 'bought');
rf_prueba('sin Nikas suficientes', opg_rifa_comprar_papeleta(9, clave(), 'u9', $T0)['code'], 'no_nikas');
rf_prueba('registra las dos compras', (int)una("SELECT COUNT(*) FROM mybb_op_rifa2027_cambios WHERE uid=9 AND sentido='compra'"), 2);
rf_prueba('conserva las dos papeletas', inv(9, 'PPLT2027'), 2);

/* Concesión inicial */
ficha(20); ficha(21); ficha(22, 0, 'sin_aprobar');
q("INSERT INTO mybb_op_inventario (objeto_id,uid,cantidad) VALUES ('PPLT2027',21,60)");
foreach (array(20 => 3, 21 => 2, 22 => 4) as $u => $n) { for ($i = 0; $i < $n; $i++) { q("INSERT INTO mybb_op_tirada_cofre (uid,objeto_id) VALUES ($u,'+CALPOD')"); } }
q("INSERT INTO mybb_op_tirada_cofre (uid,objeto_id) VALUES (20,'CALPOD'),(20,'OTRA')");
$res = opg_rifa_conceder_iniciales(0, 200, $T0);
rf_prueba('concesión: concedidos', $res['concedidos'], 2);
rf_prueba('concesión: papeletas', $res['papeletas'], 5);
rf_prueba('concesión: solo "+CALPOD"', inv(20, 'PPLT2027'), 3);
rf_prueba('concesión: suma a las existentes (60+2)', inv(21, 'PPLT2027'), 62);
rf_prueba('concesión: omitido inelegible', $res['omitidos'], array(22 => 4));
$res = opg_rifa_conceder_iniciales(0, 200, $T0);
rf_prueba('concesión idempotente', array($res['concedidos'], $res['ya_concedidos']), array(0, 2));
rf_prueba('concesión idempotente: sin duplicar', inv(20, 'PPLT2027'), 3);
// por lotes
$res = opg_rifa_conceder_iniciales(0, 1, $T0);
rf_prueba('lote: cursor siguiente', $res['siguiente'], 20);

/* Reversión */
ficha(30);
q("INSERT INTO mybb_op_inventario (objeto_id,uid,cantidad) VALUES ('PPLT2027',30,2)");
$r = opg_rifa_canjear(30, clave(), 'u30', $T0, $siempre1);
$cid = $r['data']['canje_id'];
$pid = (int)una("SELECT premio_id FROM mybb_op_rifa2027_canjes WHERE id=$cid");
$stock = (int)una("SELECT unidades_restantes FROM mybb_op_rifa2027_premios WHERE id=$pid");
$objRev = una("SELECT objeto_id FROM mybb_op_rifa2027_premios WHERE id=$pid");
$ilimRev = (int)una("SELECT ilimitado FROM mybb_op_rifa2027_premios WHERE id=$pid");
$rev = opg_rifa_revertir_canje($cid);
rf_prueba('revertir ok', $rev['code'], 'reverted');
rf_prueba('revertir: papeleta vuelve', inv(30, 'PPLT2027'), 2);
rf_prueba('revertir: stock vuelve', (int)una("SELECT unidades_restantes FROM mybb_op_rifa2027_premios WHERE id=$pid"), $ilimRev ? $stock : $stock + 1);
rf_prueba('revertir: premio retirado', inv(30, $objRev), 0);
rf_prueba('revertir dos veces', opg_rifa_revertir_canje($cid)['code'], 'already_reverted');
rf_prueba('revertido no cuenta en el cupo', opg_rifa_canjes_del_dia(30, opg_rifa_dia_evento($T0)), 0);
$r = opg_rifa_canjear(30, clave(), 'u30', $T0, $siempre1);
$objSegundo = una('SELECT p.objeto_id FROM mybb_op_rifa2027_premios p JOIN mybb_op_rifa2027_canjes c ON c.premio_id=p.id WHERE c.id=' . (int)$r['data']['canje_id']);
q("UPDATE mybb_op_inventario SET cantidad=0 WHERE uid=30 AND objeto_id='$objSegundo'");
rf_prueba('revertir sin el premio falla', opg_rifa_revertir_canje($r['data']['canje_id'])['code'], 'not_reversible');
rf_prueba('revertir fallido: canje sigue vigente', (int)una('SELECT revertido FROM mybb_op_rifa2027_canjes WHERE id=' . (int)$r['data']['canje_id']), 0);
rf_prueba('revertir inexistente', opg_rifa_revertir_canje(99999)['code'], 'not_found');

/* Última unidad termina la rifa */
ficha(50, 5); opg_rifa_comprar_papeleta(50, clave(), 'u50', $T0);
q("DELETE FROM mybb_op_rifa2027_premios WHERE ilimitado=1");
q("UPDATE mybb_op_rifa2027_premios SET unidades_restantes=0");
$ultimo = premio('comun', 'objeto', 'CFR001', 1, 1);
q("UPDATE mybb_op_rifa2027_premios SET unidades_iniciales=1, unidades_restantes=1 WHERE id=$ultimo");
ficha(40); q("INSERT INTO mybb_op_inventario (objeto_id,uid,cantidad) VALUES ('PPLT2027',40,5)");
$r = opg_rifa_canjear(40, clave(), 'u40', $T0, $siempre1);
rf_prueba('canje de la última unidad', $r['code'], 'claimed');
rf_prueba('estado terminada', una('SELECT estado FROM mybb_op_rifa2027_config'), 'terminada');
rf_prueba('canje tras terminar rechazado', opg_rifa_canjear(40, clave(), 'u40', $T0, $siempre1)['code'], 'finished');
rf_prueba('terminada no compra', opg_rifa_comprar_papeleta(9, clave(), 'u9', $T0)['code'], 'not_active');
rf_prueba('al terminar conserva la papeleta comprada', inv(50, 'PPLT2027'), 1);

rf_terminar('almacen');
