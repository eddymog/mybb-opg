<?php
/** Proceso auxiliar de concurrencia_db.php: hace canjes en paralelo contra la misma base. */
require_once __DIR__ . '/harness_db.php';
$db = new RfTestDb($argv[1]);
require_once MYBB_ROOT . 'inc/plugins/lib/rifa2027_store.php';
$uid = (int)$argv[2];
$intentos = (int)$argv[3];
$ahora = (int)$argv[4];
$salida = array();
for ($i = 0; $i < $intentos; $i++) {
    $r = opg_rifa_canjear($uid, sprintf('w%d-%06d-%s', $uid, $i, getmypid()), 'u' . $uid, $ahora);
    $salida[$r['code']] = ($salida[$r['code']] ?? 0) + 1;
}
echo json_encode($salida);
