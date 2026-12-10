<?php
/**
 * Pruebas con MySQL de pruebas del registro de cambios de objetos (abrir, cerrar, lecturas).
 *
 * Usa el MySQL 5.7 desechable (ver tests/aventuras/bootstrap_db.php) con la base propia opg_hobj_42. Las tablas se
 * crean como en el volcado de producción: mybb_op_objetos MyISAM utf8 y mybb_op_audit_consola_mod InnoDB utf8_unicode_ci
 * con log TEXT, y la conexión usa utf8 de 3 bytes y sql_mode vacío (el modo habitual de MyBB), de modo que los
 * emoji sin escapar se perderían o darían error.
 */
putenv('OPG_TEST_AV_DB=opg_hobj_42');
require __DIR__ . '/../aventuras/bootstrap_db.php';
require MYBB_ROOT . 'inc/plugins/lib/objetos_cambios.php';

mysqli_set_charset($db->link, 'utf8');
$db->query("SET SESSION sql_mode = ''", 1);

foreach (array('mybb_op_objetos', 'mybb_op_audit_consola_mod') as $t) {
    $db->query("DROP TABLE IF EXISTS `$t`", 1);
}
sql("CREATE TABLE `mybb_op_objetos` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `objeto_id` varchar(255) CHARACTER SET utf8 COLLATE utf8_unicode_ci NOT NULL,
  `categoria` text NOT NULL,
  `subcategoria` text NOT NULL,
  `nombre` text NOT NULL,
  `tier` int(10) NOT NULL DEFAULT '0',
  `imagen_id` int(10) NOT NULL DEFAULT '0',
  `imagen_avatar` text NOT NULL,
  `berries` int(11) NOT NULL DEFAULT '0',
  `cantidadMaxima` int(4) NOT NULL DEFAULT '1',
  `dano` text NOT NULL,
  `bloqueo` text NOT NULL,
  `efecto` text NOT NULL,
  `alcance` text NOT NULL,
  `exclusivo` tinyint(1) NOT NULL DEFAULT '0',
  `invisible` int(11) NOT NULL DEFAULT '0',
  `espacios` int(10) NOT NULL DEFAULT '0',
  `imagen` text NOT NULL,
  `desbloquear` int(20) NOT NULL DEFAULT '10000',
  `desbloqueado` int(10) NOT NULL DEFAULT '1',
  `oficio` varchar(255) NOT NULL DEFAULT '',
  `nivel` int(10) NOT NULL DEFAULT '0',
  `tiempo_creacion` int(100) NOT NULL DEFAULT '10000',
  `requisitos` text NOT NULL,
  `escalado` text NOT NULL,
  `editable` int(10) NOT NULL DEFAULT '0',
  `custom` int(10) NOT NULL DEFAULT '0',
  `descripcion` text NOT NULL,
  `comerciable` int(1) NOT NULL DEFAULT '0',
  `crafteo_usuarios` varchar(255) NOT NULL DEFAULT '',
  `negro` int(10) NOT NULL DEFAULT '0',
  `negro_berries` int(100) NOT NULL DEFAULT '9999999',
  `fusion_tipo` varchar(255) NOT NULL DEFAULT '',
  `engastes` int(10) NOT NULL DEFAULT '0',
  `fecha_creacion` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `berriesCrafteo` bigint(20) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8");
sql("CREATE TABLE `mybb_op_audit_consola_mod` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tiempo` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `staff` text COLLATE utf8_unicode_ci NOT NULL,
  `username` varchar(100) COLLATE utf8_unicode_ci NOT NULL,
  `razon` text COLLATE utf8_unicode_ci NOT NULL,
  `log` text COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci");

function insertar_objeto($extra = array())
{
    global $db;
    $f = array_merge(array('objeto_id' => 'KAT001', 'categoria' => 'Armas', 'subcategoria' => 'Armas de Filo', 'nombre' => 'Katana',
        'tier' => 2, 'berries' => 5000, 'dano' => '12+[FUEx1]', 'descripcion' => 'Una espada'), $extra);
    $cols = array();
    $vals = array();
    foreach ($f as $c => $v) {
        $cols[] = "`$c`";
        $vals[] = "'" . $db->escape_string($v) . "'";
    }
    $campos_texto = array('imagen_avatar', 'bloqueo', 'efecto', 'alcance', 'imagen', 'requisitos', 'escalado');
    foreach ($campos_texto as $c) {
        if (!array_key_exists($c, $f)) {
            $cols[] = "`$c`";
            $vals[] = "''";
        }
    }
    sql('INSERT INTO `mybb_op_objetos` (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
    return (int) $GLOBALS['db']->insert_id();
}
function log_de($audit_id)
{
    $f = una('SELECT * FROM `mybb_op_audit_consola_mod` WHERE `id` = ' . (int) $audit_id);
    return $f;
}
function total_audit()
{
    return (int) una('SELECT COUNT(*) AS n FROM `mybb_op_audit_consola_mod`')['n'];
}

$mybb->user = array('uid' => 77, 'username' => "Gre'tta");
$meta = array('origen' => 'objetos_modificar', 'uid' => 77, 'username' => "Gre'tta");

// ── 1. Flujo completo: abrir, UPDATE, cerrar ─────────────────────────────────────────────────────
$id = insertar_objeto();
$antes = opg_objetos_registro_fila($db, $id);
prueba('lee la fila por id interno', $antes['objeto_id'], 'KAT001');
$n0 = total_audit();
$aud = opg_objetos_registro_abrir($db, $antes, array('dano' => '14+[FUEx1]', 'berries' => '6000'), $meta);
prueba('abrir devuelve el id del registro', $aud > 0, true);
prueba('abrir inserta una fila', total_audit(), $n0 + 1);
$fila_aud = log_de($aud);
prueba('razon', $fila_aud['razon'], 'Cambio de objeto');
prueba('staff es el uid de la sesion', $fila_aud['staff'], '77');
prueba('username escapado y guardado', $fila_aud['username'], "Gre'tta");
prueba('log con la marca', strpos($fila_aud['log'], '[CAMBIO_OBJETO] {"v":1,"accion":"actualizacion"') === 0, true);
$pend = opg_objetos_interpretar_log($fila_aud['log']);
prueba('estado pendiente', $pend['estado'], 'pendiente');
prueba('pendiente trae los cambios esperados', array(count($pend['cambios']), $pend['cambios'][0]['campo']), array(2, 'dano'));
prueba('el UID no esta en el JSON', strpos($fila_aud['log'], '"staff"') === false && strpos($fila_aud['log'], '77') === false, true);
prueba('catalogo intacto tras abrir', opg_objetos_registro_fila($db, $id)['dano'], '12+[FUEx1]');

sql("UPDATE `mybb_op_objetos` SET `dano` = '14+[FUEx1]', `berries` = '6000' WHERE `id` = $id");
$estado = opg_objetos_registro_cerrar($db, $aud, $antes, $id);
prueba('cerrar confirma', $estado, 'confirmado');
$fila_aud = log_de($aud);
$m = opg_objetos_interpretar_log($fila_aud['log']);
prueba('estado confirmado en el log', $m['estado'], 'confirmado');
prueba('cambios reales', array($m['antes']['dano'], $m['despues']['dano'], $m['antes']['berries'], $m['despues']['berries']),
    array('12+[FUEx1]', '14+[FUEx1]', '5000', '6000'));
prueba('el id interno queda en el log', $m['id_objeto'], $id);
prueba('autor tomado del pendiente', $m['autor'], "Gre'tta");
prueba('sigue habiendo un solo registro', total_audit(), $n0 + 1);
prueba('texto legible del log cerrado', strpos(opg_objetos_log_a_texto($fila_aud['log']), '- Daño: 12+[FUEx1] → 14+[FUEx1]') !== false, true);

// ── 2. Sin cambios esperados: no escribe nada ────────────────────────────────────────────────────
$antes = opg_objetos_registro_fila($db, $id);
$n = total_audit();
prueba('abrir sin cambios devuelve 0', opg_objetos_registro_abrir($db, $antes, array('dano' => '14+[FUEx1]', 'nombre' => '  Katana '), $meta), 0);
prueba('abrir sin cambios no escribe', total_audit(), $n);
prueba('abrir con esperado vacio devuelve 0', opg_objetos_registro_abrir($db, $antes, array(), $meta), 0);

// ── 3. Cadena vacia en columna entera ────────────────────────────────────────────────────────────
$antes = opg_objetos_registro_fila($db, $id);
$aud2 = opg_objetos_registro_abrir($db, $antes, array('nivel' => '5', 'tier' => ''), $meta);
sql("UPDATE `mybb_op_objetos` SET `nivel` = '5', `tier` = '' WHERE `id` = $id");
prueba('MySQL guarda 0 por la cadena vacia', una("SELECT `tier` FROM `mybb_op_objetos` WHERE `id` = $id")['tier'], '0');
prueba('cerrar con entero vacio', opg_objetos_registro_cerrar($db, $aud2, $antes, $id), 'confirmado');
$m2 = opg_objetos_interpretar_log(log_de($aud2)['log']);
prueba('el vacio se registra como 0', array($m2['antes']['tier'], $m2['despues']['tier'], $m2['despues']['nivel']), array('2', '0', '5'));
$antes = opg_objetos_registro_fila($db, $id);
$n = total_audit();
prueba('el siguiente guardado con vacio no es cambio', opg_objetos_registro_abrir($db, $antes, array('tier' => '', 'nivel' => '5'), $meta), 0);
prueba('y no escribe nada', total_audit(), $n);

// ── 4. Cierre sin cambios ────────────────────────────────────────────────────────────────────────
$antes = opg_objetos_registro_fila($db, $id);
$aud3 = opg_objetos_registro_abrir($db, $antes, array('nombre' => 'Katana Kiku'), $meta);
// la escritura no cambia nada (se cae y otro proceso deja el mismo valor): la relectura no muestra diferencias
prueba('cerrar sin diferencias da sin_cambios', opg_objetos_registro_cerrar($db, $aud3, $antes, $id), 'sin_cambios');
$m3 = opg_objetos_interpretar_log(log_de($aud3)['log']);
prueba('log sin_cambios', array($m3['estado'], $m3['cambios']), array('sin_cambios', array()));

// ── 5. Fallo entre abrir y escribir ──────────────────────────────────────────────────────────────
$antes = opg_objetos_registro_fila($db, $id);
$aud4 = opg_objetos_registro_abrir($db, $antes, array('efecto' => 'Corta'), $meta);
prueba('pendiente abierto', $aud4 > 0, true);
// la petición muere aquí: no hay UPDATE ni cerrar
prueba('registro pendiente', opg_objetos_interpretar_log(log_de($aud4)['log'])['estado'], 'pendiente');
prueba('catalogo sin cambios', opg_objetos_registro_fila($db, $id)['efecto'], '');
prueba('el texto de staff avisa', strpos(opg_objetos_log_a_texto(log_de($aud4)['log']), 'Cambio sin confirmar.') === 0, true);

// ── 6. Alta ──────────────────────────────────────────────────────────────────────────────────────
$n = total_audit();
$aud5 = opg_objetos_registro_abrir($db, null, array('objeto_id' => 'NUEVO01', 'nombre' => 'Nuevo', 'categoria' => 'Armas', 'tier' => '1', 'berries' => '10', 'descripcion' => 'x'), $meta);
prueba('abrir alta', $aud5 > 0, true);
$p5 = opg_objetos_interpretar_log(log_de($aud5)['log']);
prueba('alta pendiente: accion, id 0 y vis_antes null', array($p5['accion'], $p5['id_objeto'], $p5['vis_antes']), array('alta', 0, null));
sql("INSERT INTO `mybb_op_objetos` (`objeto_id`, `categoria`, `subcategoria`, `nombre`, `tier`, `berries`, `imagen_avatar`, `dano`, `bloqueo`, `efecto`, `alcance`, `imagen`, `requisitos`, `escalado`, `descripcion`)
    VALUES ('NUEVO01', 'Armas', '', 'Nuevo', '1', '10', '', '', '', '', '', '', '', '', 'x')");
$nuevo_id = (int) $db->insert_id();
prueba('cerrar alta con insert_id', opg_objetos_registro_cerrar($db, $aud5, null, $nuevo_id), 'confirmado');
$m5 = opg_objetos_interpretar_log(log_de($aud5)['log']);
prueba('alta confirmada con el id interno', array($m5['accion'], $m5['id_objeto'], count($m5['cambios'])), array('alta', $nuevo_id, 32));
prueba('alta: el valor releido manda', $m5['despues']['berries'], '10');

// ── 7. Renombre: el id interno no cambia ─────────────────────────────────────────────────────────
$antes = opg_objetos_registro_fila($db, $nuevo_id);
$aud6 = opg_objetos_registro_abrir($db, $antes, array('objeto_id' => 'NUEVO02'), $meta);
sql("UPDATE `mybb_op_objetos` SET `objeto_id` = 'NUEVO02' WHERE `id` = $nuevo_id");
opg_objetos_registro_cerrar($db, $aud6, $antes, $nuevo_id);
$m6 = opg_objetos_interpretar_log(log_de($aud6)['log']);
prueba('renombre', array($m6['accion'], $m6['objeto_id_antes'], $m6['objeto_id'], $m6['id_objeto']), array('renombrado', 'NUEVO01', 'NUEVO02', $nuevo_id));

// ── 8. Log de 60.000 bytes ───────────────────────────────────────────────────────────────────────
$previo = str_repeat('月', 1600);
sql("UPDATE `mybb_op_objetos` SET `descripcion` = '$previo', `efecto` = '$previo', `escalado` = '$previo', `requisitos` = '$previo', `imagen` = '$previo', `imagen_avatar` = '$previo' WHERE `id` = $id");
$antes = opg_objetos_registro_fila($db, $id);
$largo = str_repeat('日', 1600);
$esperado = array('descripcion' => $largo . 'a', 'efecto' => $largo, 'escalado' => $largo, 'requisitos' => $largo, 'imagen' => $largo, 'imagen_avatar' => $largo);
$aud7 = opg_objetos_registro_abrir($db, $antes, $esperado, $meta);
$log7 = log_de($aud7)['log'];
prueba('log grande entre 55.000 y 60.000 bytes', strlen($log7) > 55000 && strlen($log7) <= 60000, true);
prueba('log grande: LENGTH en la base igual', (int) una('SELECT LENGTH(`log`) AS n FROM `mybb_op_audit_consola_mod` WHERE `id` = ' . $aud7)['n'], strlen($log7));
$m7 = opg_objetos_interpretar_log($log7);
prueba('log grande se relee entero', array($m7['despues']['descripcion'], $m7['despues']['imagen_avatar']), array($largo . 'a', $largo));
prueba('log grande sin abreviar', isset($m7['cambios'][0]['abreviado']), false);
// con valores aun mayores se abrevia, pero siempre cabe y se relee
$enorme = str_repeat('日', 20000);
$esperado = array('descripcion' => $enorme, 'efecto' => $enorme, 'escalado' => $enorme, 'requisitos' => $enorme, 'imagen' => $enorme, 'imagen_avatar' => $enorme);
$aud8 = opg_objetos_registro_abrir($db, $antes, $esperado, $meta);
$log8 = log_de($aud8)['log'];
prueba('log abreviado cabe', strlen($log8) <= 60000, true);
$m8 = opg_objetos_interpretar_log($log8);
prueba('log abreviado marcado', !empty($m8['cambios'][0]['abreviado']), true);

// ── 9. Emoji ─────────────────────────────────────────────────────────────────────────────────────
$aud9 = opg_objetos_registro_abrir($db, $antes, array('descripcion' => "Fuego \u{1F525} y agua \u{1F4A7}"), $meta);
$log9 = log_de($aud9)['log'];
prueba('emoji se guarda (no se pierde ni da error)', $log9 !== '' && strpos($log9, '\\ud83d\\udd25') !== false, true);
prueba('emoji se relee igual', opg_objetos_interpretar_log($log9)['despues']['descripcion'], "Fuego \u{1F525} y agua \u{1F4A7}");

// ── 10. Duplicados de objeto_id: un registro por fila ────────────────────────────────────────────
$d1 = insertar_objeto(array('objeto_id' => 'DUP001', 'nombre' => 'Copia A'));
$d2 = insertar_objeto(array('objeto_id' => 'DUP001', 'nombre' => 'Copia B'));
$filas = opg_objetos_registro_filas($db, 'dup001');
prueba('lee las dos filas (colacion no distingue mayusculas)', array_map(function ($f) { return (int) $f['id']; }, $filas), array($d1, $d2));
$n = total_audit();
$auds = array();
foreach ($filas as $fila) {
    $auds[] = opg_objetos_registro_abrir($db, $fila, array('berries' => '999'), $meta);
}
prueba('un registro por fila', total_audit(), $n + 2);
prueba('registros distintos', $auds[0] !== $auds[1] && $auds[0] > 0 && $auds[1] > 0, true);
$ids_log = array();
foreach ($auds as $a) {
    $ids_log[] = opg_objetos_interpretar_log(log_de($a)['log'])['id_objeto'];
}
prueba('cada registro con su id interno', $ids_log, array($d1, $d2));
prueba('sin filas', opg_objetos_registro_filas($db, 'NOEXISTE'), array());

// ── 11. Id ocupado ───────────────────────────────────────────────────────────────────────────────
prueba('id ocupado detecta destino existente', opg_objetos_id_ocupado($db, 'KAT001'), true);
prueba('id ocupado ignora mayusculas', opg_objetos_id_ocupado($db, 'kat001'), true);
prueba('id libre', opg_objetos_id_ocupado($db, 'LIBRE99'), false);
prueba('excluir la propia fila', opg_objetos_id_ocupado($db, 'KAT001', $id), false);
prueba('excluir otra fila no cambia', opg_objetos_id_ocupado($db, 'KAT001', $id + 1000), true);
prueba('id con comilla no rompe la consulta', opg_objetos_id_ocupado($db, "A'B\\"), false);
prueba('filas con comilla', opg_objetos_registro_filas($db, "A'; DROP TABLE mybb_op_objetos; --"), array());
prueba('la tabla sigue existiendo', (int) una('SELECT COUNT(*) AS n FROM `mybb_op_objetos`')['n'] > 0, true);

// ── 12. Seguridad ante valores hostiles ──────────────────────────────────────────────────────────
$antes = opg_objetos_registro_fila($db, $id);
$aud10 = opg_objetos_registro_abrir($db, $antes, array('nombre' => "x'); DROP TABLE mybb_op_audit_consola_mod; -- \\"), array('origen' => 'objetos_modificar', 'uid' => '77abc', 'username' => "o'; DROP TABLE x; --"));
prueba('valores hostiles se guardan como datos', $aud10 > 0 && log_de($aud10)['staff'] === '77', true);
prueba('username hostil intacto', log_de($aud10)['username'], "o'; DROP TABLE x; --");
prueba('nombre hostil se relee', opg_objetos_interpretar_log(log_de($aud10)['log'])['despues']['nombre'], "x'); DROP TABLE mybb_op_audit_consola_mod; -- \\");

// ── 13. Cerrar con casos limite ──────────────────────────────────────────────────────────────────
prueba('cerrar con registro inexistente', opg_objetos_registro_cerrar($db, 999999, $antes, $id), false);
prueba('cerrar con fila inexistente deja el pendiente', opg_objetos_registro_cerrar($db, $aud10, $antes, 999999), false);
prueba('el pendiente sigue pendiente', opg_objetos_interpretar_log(log_de($aud10)['log'])['estado'], 'pendiente');

// Limpieza: la base es propia de esta prueba.
foreach (array('mybb_op_objetos', 'mybb_op_audit_consola_mod') as $t) {
    $db->query("DROP TABLE IF EXISTS `$t`", 1);
}
resumen();
