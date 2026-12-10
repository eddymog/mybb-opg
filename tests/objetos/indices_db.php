<?php
/**
 * Prueba con MySQL real de docs/214_historial_objetos_indices.sql (issue #48).
 *
 * Usa el MySQL 5.7 desechable de las pruebas (ver el encabezado de tests/aventuras/bootstrap_db.php) y su PROPIA base,
 * opg_hobj_48, que crea y borra. Las tablas imitan produccion: mybb_op_objetos MyISAM y mybb_op_audit_consola_mod con
 * `log` TEXT en utf8 de 3 bytes.
 *
 *   php tests/objetos/indices_db.php
 *
 * Conexion: OPG_TEST_DB_HOST, OPG_TEST_DB_PORT, OPG_TEST_DB_USER y OPG_TEST_DB_PASS (por defecto las del contenedor).
 * Sin MySQL termina con codigo 2 y "Sin MySQL de pruebas".
 */

mysqli_report(MYSQLI_REPORT_OFF);
$cfg = function ($k, $d) {
    $e = getenv('OPG_TEST_DB_' . strtoupper($k));
    return $e !== false && $e !== '' ? $e : $d;
};
$base = 'opg_hobj_48';
$link = @mysqli_connect($cfg('host', '127.0.0.1'), $cfg('user', 'root'), $cfg('pass', 'opgtest'), '', (int) $cfg('port', '33307'));
if (!$link) {
    fwrite(STDERR, "Sin MySQL de pruebas: " . mysqli_connect_error() . "\n");
    exit(2);
}
mysqli_set_charset($link, 'utf8mb4');

$fallos = array();
function comprobar($desc, $obtenido, $esperado)
{
    global $fallos;
    if ($obtenido !== $esperado) {
        $fallos[] = "$desc: obtenido " . var_export($obtenido, true) . ", esperado " . var_export($esperado, true);
    }
}
function sql($sql)
{
    global $link;
    $r = mysqli_query($link, $sql);
    if ($r === false) {
        fwrite(STDERR, "ERROR SQL: " . mysqli_error($link) . "\n$sql\n");
        exit(3);
    }
    return $r;
}
/** Ejecuta un script de varias sentencias. Devuelve null o el mensaje de error. */
function script($texto)
{
    global $link;
    if (!mysqli_multi_query($link, $texto)) {
        return mysqli_error($link);
    }
    $error = null;
    do {
        if ($r = mysqli_store_result($link)) {
            mysqli_free_result($r);
        }
        if (mysqli_errno($link)) {
            $error = mysqli_error($link);
        }
        if (!mysqli_more_results($link)) {
            break;
        }
        if (!mysqli_next_result($link)) {
            $error = mysqli_error($link);
            break;
        }
    } while (true);
    return $error;
}
function indices($tabla)
{
    $r = sql("SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$tabla'");
    $n = array();
    while ($f = mysqli_fetch_assoc($r)) {
        $n[] = $f['INDEX_NAME'];
    }
    sort($n);
    return $n;
}
function explicar($consulta)
{
    $r = sql('EXPLAIN ' . $consulta);
    return mysqli_fetch_assoc($r);
}

sql("DROP DATABASE IF EXISTS `$base`");
sql("CREATE DATABASE `$base` DEFAULT CHARACTER SET utf8mb4");
sql("USE `$base`");

// Tablas como en produccion (rovddqmy_op.sql).
sql("CREATE TABLE `mybb_op_audit_consola_mod` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tiempo` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `staff` text COLLATE utf8_unicode_ci NOT NULL,
  `username` varchar(100) COLLATE utf8_unicode_ci NOT NULL,
  `razon` text COLLATE utf8_unicode_ci NOT NULL,
  `log` text COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci");
sql("CREATE TABLE `mybb_op_objetos` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `objeto_id` varchar(255) CHARACTER SET utf8 COLLATE utf8_unicode_ci NOT NULL,
  `nombre` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8");

// Volumen parecido al real: 23.000 filas de auditoria (pocas con la marca) y 3.000 objetos.
$digitos = "(SELECT 0 i UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9)";
sql("CREATE TABLE nums (n int NOT NULL PRIMARY KEY)");
sql("INSERT INTO nums SELECT a.i + 10 * b.i + 100 * c.i + 1000 * d.i + 10000 * e.i
     FROM $digitos a, $digitos b, $digitos c, $digitos d, (SELECT 0 i UNION SELECT 1 UNION SELECT 2) e
     WHERE a.i + 10 * b.i + 100 * c.i + 1000 * d.i + 10000 * e.i < 23000");
sql("INSERT INTO mybb_op_audit_consola_mod (tiempo, staff, username, razon, log)
     SELECT DATE_SUB(NOW(), INTERVAL (n MOD 400) DAY), 'staff', CONCAT('user', n MOD 50), 'razon',
            CASE WHEN n MOD 100 = 0 THEN CONCAT('[CAMBIO_OBJETO] {\"v\":1,\"accion\":\"modificado\",\"n\":', n, '}')
                 WHEN n MOD 3 = 0 THEN CONCAT('Nuevo objeto creado de objeto ID obj', n)
                 ELSE CONCAT('Otra accion de moderacion numero ', n) END
     FROM nums");
sql("INSERT INTO mybb_op_objetos (objeto_id, nombre) SELECT CONCAT('obj', n), CONCAT('Objeto ', n) FROM nums WHERE n < 3000");
sql("DROP TABLE nums");
sql("ANALYZE TABLE mybb_op_audit_consola_mod, mybb_op_objetos");

// Las tablas imitan produccion.
$r = mysqli_fetch_assoc(sql("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mybb_op_objetos'"));
comprobar('mybb_op_objetos es MyISAM', $r['ENGINE'], 'MyISAM');
$r = mysqli_fetch_assoc(sql("SELECT CHARACTER_SET_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mybb_op_audit_consola_mod' AND COLUMN_NAME = 'log'"));
comprobar('log es utf8 de 3 bytes', $r['c'], 'utf8');

$q1 = "SELECT `id`, `tiempo`, `username`, `log` FROM `mybb_op_audit_consola_mod`
       WHERE `log` LIKE '[CAMBIO\\_OBJETO] %' AND `tiempo` >= DATE_SUB(NOW(), INTERVAL 90 DAY)
       ORDER BY `id` DESC LIMIT 5001";
$q1_plano = "SELECT `id`, `tiempo`, `username`, `log` FROM `mybb_op_audit_consola_mod`
       WHERE `log` LIKE '[CAMBIO\\_OBJETO] %' AND `tiempo` >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
$q3 = "SELECT `id` FROM `mybb_op_objetos` WHERE `objeto_id` = 'obj42'";
$esperado_q1 = (int) mysqli_fetch_assoc(sql("SELECT COUNT(*) n FROM mybb_op_audit_consola_mod WHERE `log` LIKE '[CAMBIO\\_OBJETO] %' AND `tiempo` >= DATE_SUB(NOW(), INTERVAL 90 DAY)"))['n'];

// Antes de la migracion: recorrido completo.
$e = explicar($q1_plano);
comprobar('sin indice, la consulta de la marca y el periodo es ALL', $e['type'], 'ALL');
comprobar('sin indice, no usa clave', $e['key'], null);
// La Q1 completa (ORDER BY id DESC) recorre la clave primaria entera: tampoco usa el indice nuevo.
$e = explicar($q1);
comprobar('sin indice, Q1 completa no usa idx_hobj_log_tiempo', $e['key'] !== 'idx_hobj_log_tiempo', true);
comprobar('sin indice, Q1 completa recorre todo', in_array($e['type'], array('ALL', 'index'), true), true);
$e = explicar($q3);
comprobar('sin indice, busqueda por objeto_id es ALL', $e['type'], 'ALL');
$filas_antes = mysqli_num_rows(sql($q1));

// Migracion dos veces seguidas, sin error.
$migracion = file_get_contents(__DIR__ . '/../../docs/214_historial_objetos_indices.sql');
comprobar('la migracion existe', $migracion !== false && $migracion !== '', true);
comprobar('primera ejecucion sin error', script($migracion), null);
comprobar('segunda ejecucion sin error', script($migracion), null);
comprobar('indices de objetos tras migrar dos veces', indices('mybb_op_objetos'), array('PRIMARY', 'idx_objeto_id'));
comprobar('indices de auditoria tras migrar dos veces', indices('mybb_op_audit_consola_mod'), array('PRIMARY', 'idx_hobj_log_tiempo'));

// Definicion del indice 1: (log(16), tiempo).
$r = sql("SELECT COLUMN_NAME, SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mybb_op_audit_consola_mod' AND INDEX_NAME = 'idx_hobj_log_tiempo' ORDER BY SEQ_IN_INDEX");
$cols = array();
while ($f = mysqli_fetch_assoc($r)) {
    $cols[] = $f['COLUMN_NAME'] . ($f['SUB_PART'] !== null ? '(' . $f['SUB_PART'] . ')' : '');
}
comprobar('columnas del indice de auditoria', $cols, array('log(16)', 'tiempo'));

// Con la migracion: range sobre el indice, mismo resultado.
$e = explicar($q1_plano);
comprobar('con indice, la consulta de la marca y el periodo es range', $e['type'], 'range');
comprobar('con indice, la consulta plana usa idx_hobj_log_tiempo', $e['key'], 'idx_hobj_log_tiempo');
$e = explicar($q1);
comprobar('con indice, Q1 completa es range', $e['type'], 'range');
comprobar('con indice, Q1 usa idx_hobj_log_tiempo', $e['key'], 'idx_hobj_log_tiempo');
comprobar('Q1 lee muchas menos filas que la tabla', (int) $e['rows'] < 2000, true);
comprobar('Q1 devuelve filas', $filas_antes > 0, true);
comprobar('Q1 devuelve lo mismo con y sin indice', mysqli_num_rows(sql($q1)), $filas_antes);
comprobar('Q1 coincide con el recuento', $filas_antes, $esperado_q1);
$e = explicar($q3);
comprobar('con indice, busqueda por objeto_id usa idx_objeto_id', $e['key'], 'idx_objeto_id');

// Si ya existia un indice que empieza por objeto_id (otro nombre), el indice 2 no se crea.
sql("ALTER TABLE mybb_op_objetos DROP INDEX idx_objeto_id");
sql("ALTER TABLE mybb_op_objetos ADD INDEX otro_nombre (objeto_id)");
comprobar('con un indice previo sobre objeto_id no falla', script($migracion), null);
comprobar('con un indice previo no se crea otro', indices('mybb_op_objetos'), array('PRIMARY', 'otro_nombre'));
sql("ALTER TABLE mybb_op_objetos DROP INDEX otro_nombre");
comprobar('se recrea tras quitarlo', script($migracion), null);
comprobar('indices de objetos tras recrear', indices('mybb_op_objetos'), array('PRIMARY', 'idx_objeto_id'));

// Reversion: las dos sentencias comentadas al final del archivo.
$lineas = array();
foreach (explode("\n", $migracion) as $linea) {
    if (preg_match('/^-- (DROP INDEX .*;)$/', $linea, $m)) {
        $lineas[] = $m[1];
    }
}
comprobar('el archivo trae dos DROP INDEX comentados', count($lineas), 2);
comprobar('la reversion se ejecuta sin error', script(implode("\n", $lineas)), null);
comprobar('tras revertir, auditoria sin indice', indices('mybb_op_audit_consola_mod'), array('PRIMARY'));
comprobar('tras revertir, objetos sin indice', indices('mybb_op_objetos'), array('PRIMARY'));
comprobar('tras revertir, vuelve a ALL', explicar($q1_plano)['type'], 'ALL');
comprobar('los datos no cambian', (int) mysqli_fetch_assoc(sql('SELECT COUNT(*) n FROM mybb_op_audit_consola_mod'))['n'], 23000);
comprobar('se puede migrar otra vez', script($migracion), null);
comprobar('indices tras volver a migrar', indices('mybb_op_audit_consola_mod'), array('PRIMARY', 'idx_hobj_log_tiempo'));

// Texto del archivo: sin rayas largas y con la advertencia de la cabecera.
comprobar('sin rayas largas', strpos($migracion, "\xE2\x80\x94") === false, true);
comprobar('la cabecera avisa de la hora punta', stripos($migracion, 'hora punta') !== false, true);
comprobar('la cabecera dice que el indice 2 se puede omitir', stripos($migracion, 'OMITIR') !== false, true);

sql("DROP DATABASE `$base`");

if ($fallos) {
    fwrite(STDERR, "FALLOS (" . count($fallos) . "):\n - " . implode("\n - ", $fallos) . "\n");
    exit(1);
}
echo "OK indices_db: migracion idempotente, EXPLAIN range con indice y ALL sin el, reversion\n";
