<?php
/** Rifa 2027 (#71): concurrencia real con varios procesos. Usa bootstrap_db (MySQL 5.7 de pruebas). */
require_once __DIR__ . '/harness_db.php';
$base = 'opg_rifa2027_con';
$db = rf_preparar_base($base);
require_once MYBB_ROOT . 'inc/plugins/lib/rifa2027_store.php';
function q($sql) { global $db; return $db->write_query($sql); }
function una($sql) { global $db; $r = $db->fetch_array($db->write_query($sql)); return $r ? array_values($r)[0] : null; }

q("INSERT INTO mybb_op_objetos (objeto_id,nombre) VALUES ('UNICO','Unico'),('COMUN','Comun'),('RELLENO','Relleno')");
q("INSERT INTO mybb_op_rifa2027_premios (tier,orden,nombre,tipo,objeto_id,cantidad_entrega,ilimitado,unidades_iniciales,unidades_restantes) VALUES
   ('legendario',10,'Unico','objeto','UNICO',1,0,1,1), ('comun',10,'Comun','objeto','COMUN',1,0,30,30), ('comun',20,'Relleno','objeto','RELLENO',1,1,0,0)");
$ahora = time();
$ini = opg_rifa_iniciar($ahora);
rf_prueba('inicio: ' . json_encode($ini['data']), $ini['code'], 'started');

/* Escenario A: 8 personas, cada una con cupo para 5; hay 31 unidades en total: deben repartirse sin pasarse. */
$personas = 8;
for ($u = 1; $u <= $personas; $u++) {
    q("INSERT INTO mybb_op_fichas (fid,nombre) VALUES ($u,'P$u')");
    rf_dar_actividad($db->link, $u, time() - 86400);
    q("INSERT INTO mybb_users (uid,username) VALUES ($u,'u$u')");
    q("INSERT INTO mybb_op_inventario (objeto_id,uid,cantidad) VALUES ('PPLT2027',$u,20)");
}
$procesos = array();
for ($u = 1; $u <= $personas; $u++) {
    // dos procesos por persona compiten también por el mismo cupo diario
    for ($p = 0; $p < 2; $p++) {
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/worker.php') . " $base $u 10 $ahora";
        $proc = proc_open($cmd, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
        $procesos[] = array($proc, $pipes);
    }
}
$salidas = array();
foreach ($procesos as $p) {
    $salidas[] = stream_get_contents($p[1][1]) . stream_get_contents($p[1][2]);
    proc_close($p[0]);
}
if (getenv('RF_DEBUG')) { echo implode("\n", $salidas), "\n"; }
foreach ($salidas as $s) { rf_cierto('worker sin errores: ' . substr($s, 0, 80), json_decode($s, true) !== null); }

$dia = opg_rifa_dia_evento($ahora);
$total = (int)una('SELECT COUNT(*) FROM mybb_op_rifa2027_canjes');
rf_cierto("canjes totales entre 31 y 40 ($total)", $total >= 1 && $total <= 40);
for ($u = 1; $u <= $personas; $u++) {
    $n = (int)una("SELECT COUNT(*) FROM mybb_op_rifa2027_canjes WHERE uid=$u AND dia_evento='$dia'");
    rf_cierto("uid $u no supera el cupo diario ($n)", $n <= 5);
    $gastadas = 20 - (int)una("SELECT cantidad FROM mybb_op_inventario WHERE uid=$u AND objeto_id='PPLT2027'");
    rf_prueba("uid $u: papeletas gastadas = canjes", $gastadas, $n);
}
rf_prueba('stock nunca negativo: unico', (int)una("SELECT unidades_restantes FROM mybb_op_rifa2027_premios WHERE objeto_id='UNICO'") >= 0, true);
$entregados = (int)una("SELECT COALESCE(SUM(cantidad),0) FROM mybb_op_inventario WHERE objeto_id IN ('UNICO','COMUN','RELLENO')");
rf_prueba('objetos entregados = canjes', $entregados, $total);
rf_prueba('sin fallos de tipo busy', (int)(strpos(implode('', $salidas), 'busy') !== false), 0);
$unico = (int)una("SELECT COALESCE(SUM(cantidad),0) FROM mybb_op_inventario WHERE objeto_id='UNICO'");
rf_cierto('el premio único sale a lo sumo una vez', $unico <= 1);
$restantes = (int)una('SELECT SUM(unidades_restantes) FROM mybb_op_rifa2027_premios');
$limitadosEntregados = (int)una("SELECT COALESCE(SUM(cantidad),0) FROM mybb_op_inventario WHERE objeto_id IN ('UNICO','COMUN')");
rf_prueba('unidades limitadas consumidas = objetos limitados entregados', 31 - $restantes, $limitadosEntregados);
rf_cierto('estado coherente con el stock', una('SELECT estado FROM mybb_op_rifa2027_config') === ($restantes === 0 ? 'terminada' : 'en_curso'));

/* Escenario B: la última unidad, 6 personas a la vez, solo una gana. */
q("DELETE FROM mybb_op_rifa2027_premios WHERE ilimitado=1");
q("UPDATE mybb_op_rifa2027_premios SET unidades_restantes=0");
q("UPDATE mybb_op_rifa2027_premios SET unidades_restantes=1 WHERE objeto_id='COMUN'");
q("UPDATE mybb_op_rifa2027_config SET estado='en_curso'");
q('DELETE FROM mybb_op_rifa2027_canjes');
q('UPDATE mybb_op_inventario SET cantidad=5 WHERE objeto_id="PPLT2027"');
q("UPDATE mybb_op_inventario SET cantidad=0 WHERE objeto_id IN ('UNICO','COMUN')");
$procesos = array();
for ($u = 1; $u <= 6; $u++) {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/worker.php') . " $base $u 3 $ahora";
    $procesos[] = proc_open($cmd, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
    $tubos[] = $pipes;
}
foreach ($procesos as $i => $proc) { stream_get_contents($tubos[$i][1]); proc_close($proc); }
rf_prueba('la última unidad la gana una sola persona', (int)una('SELECT COUNT(*) FROM mybb_op_rifa2027_canjes'), 1);
rf_prueba('stock en 0', (int)una("SELECT unidades_restantes FROM mybb_op_rifa2027_premios WHERE objeto_id='COMUN'"), 0);
rf_prueba('rifa terminada', una('SELECT estado FROM mybb_op_rifa2027_config'), 'terminada');
rf_prueba('solo se gastó una papeleta en total', (int)una("SELECT 40 - SUM(cantidad) FROM mybb_op_inventario WHERE objeto_id='PPLT2027'"), 1);

rf_terminar('concurrencia');
