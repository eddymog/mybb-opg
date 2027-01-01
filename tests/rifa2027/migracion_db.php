<?php
/** Rifa 2027 (LT-1): la migración crea las tablas, es idempotente y no toca tablas existentes. Usa bootstrap_db (MySQL 5.7 de pruebas). */
require_once __DIR__ . '/harness_db.php';

$db = rf_preparar_base('opg_rifa2027_mig', false);
$migracion = file_get_contents(MYBB_ROOT . 'docs/rifa2027_migration.sql');
rf_prueba('la migración se ejecuta', rf_ejecutar_script($db->link, $migracion), null);
rf_prueba('la migración es idempotente', rf_ejecutar_script($db->link, $migracion), null);

foreach (array('config', 'premios', 'canjes', 'cambios', 'concesiones') as $t) {
    $r = $db->write_query("SHOW TABLE STATUS LIKE 'mybb_op_rifa2027_{$t}'");
    $fila = $db->fetch_array($r);
    rf_prueba("tabla {$t} existe", (bool)$fila, true);
    rf_prueba("tabla {$t} InnoDB", $fila ? $fila['Engine'] : null, 'InnoDB');
    rf_cierto("tabla {$t} utf8mb4", $fila && strpos($fila['Collation'], 'utf8mb4') === 0);
}

$r = $db->write_query('SELECT COUNT(*) AS n, MIN(estado) AS e, MIN(tope_diario) AS t, MIN(precio_nikas) AS p FROM mybb_op_rifa2027_config');
$f = $db->fetch_array($r);
rf_prueba('una sola fila de configuración', $f['n'], '1');
rf_prueba('estado inicial', array($f['e'], $f['t'], $f['p']), array('sin_iniciar', '5', '5'));

function rf_indices($db, $tabla)
{
    $r = $db->write_query("SHOW INDEX FROM {$tabla}");
    $res = array();
    while ($f = $db->fetch_array($r)) {
        $res[$f['Key_name']][(int)$f['Seq_in_index']] = $f['Column_name'];
        $res[$f['Key_name']]['unico'] = $f['Non_unique'] === '0';
    }
    return $res;
}
$ic = rf_indices($db, 'mybb_op_rifa2027_canjes');
rf_prueba('único (uid, clave) en canjes', array($ic['uq_rif_canje_clave'][1], $ic['uq_rif_canje_clave'][2], $ic['uq_rif_canje_clave']['unico']), array('uid', 'clave', true));
rf_prueba('índice de cupo (uid, dia_evento)', array($ic['idx_rif_cupo'][1], $ic['idx_rif_cupo'][2]), array('uid', 'dia_evento'));
$im = rf_indices($db, 'mybb_op_rifa2027_cambios');
rf_prueba('único (uid, clave) en cambios', array($im['uq_rif_cambio_clave'][1], $im['uq_rif_cambio_clave'][2], $im['uq_rif_cambio_clave']['unico']), array('uid', 'clave', true));
$ik = rf_indices($db, 'mybb_op_rifa2027_concesiones');
rf_prueba('clave primaria por uid en concesiones', $ik['PRIMARY'][1], 'uid');

$db->write_query("INSERT INTO mybb_op_rifa2027_canjes (uid,premio_id,tier,nombre,dia_evento,clave,fecha) VALUES (1,1,'comun','x','2027-01-01','k',1)");
$dup = mysqli_query($db->link, "INSERT INTO mybb_op_rifa2027_canjes (uid,premio_id,tier,nombre,dia_evento,clave,fecha) VALUES (1,2,'comun','y','2027-01-01','k',2)");
rf_prueba('la clave repetida se rechaza', $dup, false);
$db->write_query("INSERT INTO mybb_op_rifa2027_concesiones VALUES (5,3,3,1)");
rf_prueba('doble concesión se rechaza', mysqli_query($db->link, "INSERT INTO mybb_op_rifa2027_concesiones VALUES (5,9,9,2)"), false);

$antes = $db->write_query("SHOW TABLES");
$n = 0; while ($db->fetch_array($antes)) { $n++; }
rf_prueba('solo tablas previas + 5 nuevas', $n, 8 + 5);

$db->write_query('DROP DATABASE opg_rifa2027_mig');
rf_terminar('rifa 2027 migración');
