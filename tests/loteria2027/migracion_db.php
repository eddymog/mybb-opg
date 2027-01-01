<?php
/** Lotería 2027 (LT-1): la migración crea las tablas, es idempotente y no toca tablas existentes. Usa bootstrap_db (MySQL 5.7 de pruebas). */
require_once __DIR__ . '/harness_db.php';

$db = lt_preparar_base('opg_loteria2027_mig', false);
$migracion = file_get_contents(MYBB_ROOT . 'docs/loteria2027_migration.sql');
lt_prueba('la migración se ejecuta', lt_ejecutar_script($db->link, $migracion), null);
lt_prueba('la migración es idempotente', lt_ejecutar_script($db->link, $migracion), null);

foreach (array('config', 'premios', 'canjes', 'cambios', 'concesiones') as $t) {
    $r = $db->write_query("SHOW TABLE STATUS LIKE 'mybb_op_loteria2027_{$t}'");
    $fila = $db->fetch_array($r);
    lt_prueba("tabla {$t} existe", (bool)$fila, true);
    lt_prueba("tabla {$t} InnoDB", $fila ? $fila['Engine'] : null, 'InnoDB');
    lt_cierto("tabla {$t} utf8mb4", $fila && strpos($fila['Collation'], 'utf8mb4') === 0);
}

$r = $db->write_query('SELECT COUNT(*) AS n, MIN(estado) AS e, MIN(tope_diario) AS t, MIN(precio_nikas) AS p FROM mybb_op_loteria2027_config');
$f = $db->fetch_array($r);
lt_prueba('una sola fila de configuración', $f['n'], '1');
lt_prueba('estado inicial', array($f['e'], $f['t'], $f['p']), array('sin_iniciar', '5', '5'));

function lt_indices($db, $tabla)
{
    $r = $db->write_query("SHOW INDEX FROM {$tabla}");
    $res = array();
    while ($f = $db->fetch_array($r)) {
        $res[$f['Key_name']][(int)$f['Seq_in_index']] = $f['Column_name'];
        $res[$f['Key_name']]['unico'] = $f['Non_unique'] === '0';
    }
    return $res;
}
$ic = lt_indices($db, 'mybb_op_loteria2027_canjes');
lt_prueba('único (uid, clave) en canjes', array($ic['uq_lot_canje_clave'][1], $ic['uq_lot_canje_clave'][2], $ic['uq_lot_canje_clave']['unico']), array('uid', 'clave', true));
lt_prueba('índice de cupo (uid, dia_evento)', array($ic['idx_lot_cupo'][1], $ic['idx_lot_cupo'][2]), array('uid', 'dia_evento'));
$im = lt_indices($db, 'mybb_op_loteria2027_cambios');
lt_prueba('único (uid, clave) en cambios', array($im['uq_lot_cambio_clave'][1], $im['uq_lot_cambio_clave'][2], $im['uq_lot_cambio_clave']['unico']), array('uid', 'clave', true));
$ik = lt_indices($db, 'mybb_op_loteria2027_concesiones');
lt_prueba('clave primaria por uid en concesiones', $ik['PRIMARY'][1], 'uid');

$db->write_query("INSERT INTO mybb_op_loteria2027_canjes (uid,premio_id,tier,nombre,dia_evento,clave,fecha) VALUES (1,1,'comun','x','2027-01-01','k',1)");
$dup = mysqli_query($db->link, "INSERT INTO mybb_op_loteria2027_canjes (uid,premio_id,tier,nombre,dia_evento,clave,fecha) VALUES (1,2,'comun','y','2027-01-01','k',2)");
lt_prueba('la clave repetida se rechaza', $dup, false);
$db->write_query("INSERT INTO mybb_op_loteria2027_concesiones VALUES (5,3,3,1)");
lt_prueba('doble concesión se rechaza', mysqli_query($db->link, "INSERT INTO mybb_op_loteria2027_concesiones VALUES (5,9,9,2)"), false);

$antes = $db->write_query("SHOW TABLES");
$n = 0; while ($db->fetch_array($antes)) { $n++; }
lt_prueba('solo tablas previas + 5 nuevas', $n, 4 + 5);

$db->write_query('DROP DATABASE opg_loteria2027_mig');
lt_terminar('lotería 2027 migración');
