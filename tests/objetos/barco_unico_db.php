<?php
/**
 * Pruebas con MySQL de op/barco_unico.php (acciones crear y editar) con el registro de cambios de objetos (#44).
 *
 * Ejecuta la página real como proceso aparte (php barco_unico.php) dentro de un árbol temporal con un global.php
 * de pruebas que aporta la sesión, la petición ($_POST desde OPG_BU_REQ) y un $db con insert_query/update_query
 * como los de MyBB (que NO escapan). Usa el MySQL 5.7 desechable (ver tests/aventuras/bootstrap_db.php) con la
 * base propia opg_hobj_44, tablas como en producción y sql_mode vacío.
 */
putenv('OPG_TEST_AV_DB=opg_hobj_44');
require __DIR__ . '/../aventuras/bootstrap_db.php';
require MYBB_ROOT . 'inc/plugins/lib/objetos_cambios.php';

mysqli_set_charset($db->link, 'utf8');
$db->query("SET SESSION sql_mode = ''", 1);

foreach (array('mybb_op_objetos', 'mybb_op_audit_consola_mod', 'mybb_op_barcos') as $t) {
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
sql("CREATE TABLE `mybb_op_barcos` (
  `barco_id` varchar(255) NOT NULL,
  `nombre_barco` varchar(255) NOT NULL DEFAULT '',
  `vitalidad` int(11) NOT NULL DEFAULT '0',
  `espacios` int(11) NOT NULL DEFAULT '0',
  `velocidad` int(11) NOT NULL DEFAULT '0',
  `tiempo_viaje` int(11) NOT NULL DEFAULT '0',
  `resistencia` int(11) NOT NULL DEFAULT '0',
  `espacios_mejora` int(11) NOT NULL DEFAULT '0',
  `ruputura` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`barco_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8");

// ── Árbol temporal con la página real y un global.php de pruebas ─────────────────────────────────
$arbol = sys_get_temp_dir() . '/opg_bu_44_' . getmypid();
@mkdir($arbol . '/op/functions', 0777, true);
copy(MYBB_ROOT . 'op/barco_unico.php', $arbol . '/op/barco_unico.php');
file_put_contents($arbol . '/op/functions/op_functions.php', "<?php\n");
file_put_contents($arbol . '/global.php', '<?php
putenv("OPG_TEST_AV_DB=opg_hobj_44");
require ' . var_export(MYBB_ROOT . 'tests/aventuras/bootstrap_db.php', true) . ';
class DbPagina extends DbShim
{
    public function __construct($link) { $this->link = $link; }
    public function query($sql, $hide_errors = 0, $write = 0) { return parent::query($sql, 1, $write); }
    public function simple_select($tabla, $campos = "*", $where = "")
    {
        return $this->query("SELECT $campos FROM mybb_$tabla" . ($where !== "" ? " WHERE $where" : ""));
    }
    public function insert_query($tabla, $datos)
    {
        $c = array(); $v = array();
        foreach ($datos as $k => $x) { $c[] = "`$k`"; $v[] = "\'$x\'"; }
        $this->query("INSERT INTO mybb_$tabla (" . implode(",", $c) . ") VALUES (" . implode(",", $v) . ")");
        return $this->insert_id();
    }
    public function update_query($tabla, $datos, $where = "")
    {
        $s = array();
        foreach ($datos as $k => $x) { $s[] = "`$k`=\'$x\'"; }
        return $this->query("UPDATE mybb_$tabla SET " . implode(",", $s) . ($where !== "" ? " WHERE $where" : ""));
    }
}
class MybbPagina
{
    public $user = array("uid" => 77, "username" => "Gre\'tta");
    public function get_input($k) { return isset($_POST[$k]) ? (string) $_POST[$k] : ""; }
}
$db = new DbPagina($db->link);
mysqli_set_charset($db->link, "utf8");
$db->query("SET SESSION sql_mode = \'\'");
$mybb = new MybbPagina();
$GLOBALS["roles"]["staff"] = array(77);
$req = json_decode(getenv("OPG_BU_REQ"), true);
$_POST = $req["post"];
if (!empty($req["sin_permisos"])) { $mybb->user["uid"] = 0; }
function verify_post_check($codigo, $silencioso = false) { return $codigo === "ok"; }
');

function llamar($post, $extra = array())
{
    global $arbol;
    $post = array_merge(array('post_code' => 'ok'), $post);
    putenv('OPG_BU_REQ=' . json_encode(array_merge(array('post' => $post), $extra)));
    $salida = shell_exec('cd ' . escapeshellarg($arbol . '/op') . ' && php barco_unico.php 2>&1');
    $json = json_decode((string) $salida, true);
    return $json === null ? 'SALIDA: ' . $salida : $json;
}
function total_audit()
{
    return (int) una('SELECT COUNT(*) AS n FROM `mybb_op_audit_consola_mod`')['n'];
}
function ultimo_log()
{
    return opg_objetos_interpretar_log(una('SELECT `log` FROM `mybb_op_audit_consola_mod` ORDER BY `id` DESC LIMIT 1')['log']);
}
function campos_de($m)
{
    $c = array();
    foreach ($m['cambios'] as $x) {
        $c[] = $x['campo'];
    }
    sort($c);
    return $c;
}

$nombre = "Sunny's \"Go\" \\ barco";
$base = array('barco_id' => 'BARCO44', 'nombre' => $nombre, 'imagen' => 'http://x/y.png', 'descripcion' => "Un barco 'bonito'",
    'oficio' => 'Carpintero', 'crafteo_usuarios' => '5,6', 'nivel' => '3', 'berriesCrafteo' => '1000',
    'vitalidad' => '100', 'espacios' => '8', 'velocidad' => '5', 'tiempo_viaje' => '2', 'resistencia' => '4', 'espacios_mejora' => '1', 'ruputura' => '0');

// ── Permisos y CSRF: sin cambios de formato ──────────────────────────────────────────────────────
prueba('sin permisos', llamar(array_merge($base, array('action' => 'crear')), array('sin_permisos' => 1)), array('error' => 'Sin permisos'));
prueba('csrf invalido', llamar(array_merge($base, array('action' => 'crear', 'post_code' => 'mal'))), array('error' => 'Token CSRF inválido'));
prueba('accion desconocida', llamar(array('action' => 'zzz')), array('error' => 'Acción no reconocida'));
prueba('nada escrito aun', total_audit(), 0);

// ── 1. Alta ──────────────────────────────────────────────────────────────────────────────────────
prueba('crear responde igual', llamar(array_merge($base, array('action' => 'crear'))), array('ok' => true, 'barco_id' => 'BARCO44'));
$fila = una("SELECT * FROM `mybb_op_objetos` WHERE `objeto_id` = 'BARCO44'");
prueba('el nombre se guarda tal cual (con comilla y barra)', $fila['nombre'], $nombre);
prueba('categoria y custom', array($fila['categoria'], $fila['subcategoria'], $fila['custom'], $fila['cantidadMaxima']), array('Transportes', 'barcos', '0', '1'));
prueba('barco escrito', una("SELECT `nombre_barco`, `vitalidad` FROM `mybb_op_barcos` WHERE `barco_id` = 'BARCO44'"), array('nombre_barco' => $nombre, 'vitalidad' => '100'));
prueba('un registro del alta', total_audit(), 1);
$m = ultimo_log();
prueba('alta confirmada con origen barco_unico', array($m['estado'], $m['accion'], $m['origen'], $m['autor']), array('confirmado', 'alta', 'barco_unico', "Gre'tta"));
prueba('el id interno del alta', $m['id_objeto'], (int) $fila['id']);
prueba('el nombre releido es el real', $m['despues']['nombre'], $nombre);
prueba('crafteo_usuarios en el alta', $m['despues']['crafteo_usuarios'], '5,6');

// ── 2. Guardar sin cambios: ni registro ──────────────────────────────────────────────────────────
$antes_fila = una("SELECT * FROM `mybb_op_objetos` WHERE `objeto_id` = 'BARCO44'");
prueba('editar identico responde ok', llamar(array_merge($base, array('action' => 'editar'))), array('ok' => true));
prueba('editar identico (nombre con comilla) no crea registro', total_audit(), 1);
prueba('la fila del objeto no cambia', una("SELECT * FROM `mybb_op_objetos` WHERE `objeto_id` = 'BARCO44'"), $antes_fila);

// ── 3. Crear duplicado ───────────────────────────────────────────────────────────────────────────
prueba('crear con id existente', llamar(array_merge($base, array('action' => 'crear'))), array('error' => 'Ya existe un barco con ese ID'));
prueba('sin registro nuevo', total_audit(), 1);
prueba('una sola fila de objeto', (int) una("SELECT COUNT(*) AS n FROM `mybb_op_objetos` WHERE `objeto_id` = 'BARCO44'")['n'], 1);

// ── 4. Edición con cambios ───────────────────────────────────────────────────────────────────────
$nuevo = array_merge($base, array('action' => 'editar', 'descripcion' => 'Otra descripcion', 'nivel' => '4', 'vitalidad' => '150'));
prueba('editar responde igual', llamar($nuevo), array('ok' => true));
prueba('un registro mas', total_audit(), 2);
$m = ultimo_log();
prueba('edicion confirmada', array($m['estado'], $m['accion'], $m['origen']), array('confirmado', 'actualizacion', 'barco_unico'));
prueba('solo cambian descripcion y nivel (la comilla no es cambio; vitalidad es de op_barcos)', campos_de($m), array('descripcion', 'nivel'));
prueba('antes y despues', array($m['antes']['descripcion'], $m['despues']['descripcion'], $m['antes']['nivel'], $m['despues']['nivel']),
    array("Un barco 'bonito'", 'Otra descripcion', '3', '4'));
prueba('objeto actualizado', una("SELECT `descripcion`, `nivel`, `nombre` FROM `mybb_op_objetos` WHERE `objeto_id` = 'BARCO44'"),
    array('descripcion' => 'Otra descripcion', 'nivel' => '4', 'nombre' => $nombre));
prueba('barco actualizado', una("SELECT `vitalidad` FROM `mybb_op_barcos` WHERE `barco_id` = 'BARCO44'")['vitalidad'], '150');
prueba('segundo guardado identico no crea registro', array(llamar($nuevo), total_audit()), array(array('ok' => true), 2));

// solo cambian las estadisticas del barco: sin registro de objeto
$solo_stats = array_merge($nuevo, array('velocidad' => '9'));
prueba('cambio solo de estadisticas', array(llamar($solo_stats), total_audit()), array(array('ok' => true), 2));
prueba('estadistica guardada', una("SELECT `velocidad` FROM `mybb_op_barcos` WHERE `barco_id` = 'BARCO44'")['velocidad'], '9');

// ── 5. Barco sin fila en objetos (editar crea la fila) ───────────────────────────────────────────
sql("INSERT INTO `mybb_op_barcos` (`barco_id`, `nombre_barco`) VALUES ('HUERFANO', 'Huerfano')");
$h = array_merge($base, array('action' => 'editar', 'barco_id' => 'HUERFANO', 'nombre' => 'Huerfano'));
prueba('editar crea el objeto que faltaba', llamar($h), array('ok' => true));
$m = ultimo_log();
prueba('registro de alta', array($m['accion'], $m['estado'], $m['objeto_id']), array('alta', 'confirmado', 'HUERFANO'));
prueba('3 registros en total', total_audit(), 3);

// ── 6. Crear sobre un objeto ya existente (sin barco): actualiza y registra ──────────────────────
sql("INSERT INTO `mybb_op_objetos` (`objeto_id`, `categoria`, `subcategoria`, `nombre`, `imagen_avatar`, `dano`, `bloqueo`, `efecto`, `alcance`, `imagen`, `requisitos`, `escalado`, `descripcion`)
    VALUES ('PREVIO44', 'Transportes', 'barcos', 'Previo', '', '', '', '', '', '', '', '', 'x')");
$p = array_merge($base, array('action' => 'crear', 'barco_id' => 'PREVIO44', 'nombre' => 'Previo nuevo'));
prueba('crear sobre objeto existente', llamar($p), array('ok' => true, 'barco_id' => 'PREVIO44'));
$m = ultimo_log();
prueba('registro de actualizacion', array($m['accion'], $m['estado'], in_array('nombre', campos_de($m), true)), array('actualizacion', 'confirmado', true));
prueba('una sola fila de objeto', (int) una("SELECT COUNT(*) AS n FROM `mybb_op_objetos` WHERE `objeto_id` = 'PREVIO44'")['n'], 1);

// ── 7. Duplicados de objeto_id: un registro por fila ─────────────────────────────────────────────
sql("INSERT INTO `mybb_op_objetos` (`objeto_id`, `categoria`, `subcategoria`, `nombre`, `imagen_avatar`, `dano`, `bloqueo`, `efecto`, `alcance`, `imagen`, `requisitos`, `escalado`, `descripcion`)
    VALUES ('BARCO44', 'Transportes', 'barcos', 'Duplicado', '', '', '', '', '', '', '', '', 'x')");
$n = total_audit();
prueba('editar con duplicado', llamar(array_merge($nuevo, array('descripcion' => 'Tercera'))), array('ok' => true));
prueba('un registro por fila con cambios', total_audit(), $n + 2);
prueba('todas las filas actualizadas', una("SELECT COUNT(*) AS n FROM `mybb_op_objetos` WHERE `objeto_id` = 'BARCO44' AND `descripcion` = 'Tercera'")['n'], '2');
prueba('ninguno queda pendiente', (int) una("SELECT COUNT(*) AS n FROM `mybb_op_audit_consola_mod` WHERE `log` LIKE '%\"estado\":\"pendiente\"%'")['n'], 0);

// ── 8. Si el registro no se puede abrir, no se escribe nada ──────────────────────────────────────
sql('RENAME TABLE `mybb_op_audit_consola_mod` TO `mybb_op_audit_oculta`');
$e = array_merge($nuevo, array('barco_id' => 'HUERFANO', 'nombre' => 'Huerfano', 'descripcion' => 'No debe guardarse', 'vitalidad' => '777'));
$r = llamar($e);
prueba('editar con registro caido: error en el JSON', is_array($r) && isset($r['error']) && !isset($r['ok']), true);
prueba('el barco no se escribe', una("SELECT `vitalidad` FROM `mybb_op_barcos` WHERE `barco_id` = 'HUERFANO'")['vitalidad'] !== '777', true);
prueba('el objeto no se escribe', una("SELECT `descripcion` FROM `mybb_op_objetos` WHERE `objeto_id` = 'HUERFANO'")['descripcion'], 'Un barco \'bonito\'');
$c = array_merge($base, array('action' => 'crear', 'barco_id' => 'NUEVO44X', 'nombre' => 'Nuevo X'));
$r = llamar($c);
prueba('crear con registro caido: error en el JSON', is_array($r) && isset($r['error']) && !isset($r['ok']), true);
prueba('no se crea ni el barco ni el objeto', array(una("SELECT COUNT(*) AS n FROM `mybb_op_barcos` WHERE `barco_id` = 'NUEVO44X'")['n'],
    una("SELECT COUNT(*) AS n FROM `mybb_op_objetos` WHERE `objeto_id` = 'NUEVO44X'")['n']), array('0', '0'));
sql('RENAME TABLE `mybb_op_audit_oculta` TO `mybb_op_audit_consola_mod`');

// Limpieza: la base y el árbol son propios de esta prueba.
foreach (array('global.php', 'op/barco_unico.php', 'op/functions/op_functions.php') as $f) {
    @unlink($arbol . '/' . $f);
}
@rmdir($arbol . '/op/functions');
@rmdir($arbol . '/op');
@rmdir($arbol);
foreach (array('mybb_op_objetos', 'mybb_op_audit_consola_mod', 'mybb_op_barcos') as $t) {
    $db->query("DROP TABLE IF EXISTS `$t`", 1);
}
resumen();
