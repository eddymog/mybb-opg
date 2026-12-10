<?php
/**
 * Pruebas con MySQL de la secuencia de guardado de op/staff/objetos_modificar.php (#43).
 *
 * Ejecuta la funcion objetos_guardar() de la propia pagina (entre los marcadores <objetos_guardar>), asi se prueba
 * el codigo real. Usa el MySQL 5.7 desechable (ver tests/aventuras/bootstrap_db.php) con la base propia opg_hobj_43 y
 * tablas como en produccion: mybb_op_objetos MyISAM utf8, mybb_op_audit_consola_mod InnoDB utf8 con log TEXT,
 * mybb_op_inventario InnoDB con clave unica (objeto_id, uid) y sql_mode no estricto.
 */
putenv('OPG_TEST_AV_DB=opg_hobj_43');
require __DIR__ . '/../aventuras/bootstrap_db.php';
require MYBB_ROOT . 'inc/plugins/lib/objetos_cambios.php';

mysqli_set_charset($db->link, 'utf8');
$db->query("SET SESSION sql_mode = ''", 1);

foreach (array('mybb_op_objetos', 'mybb_op_audit_consola_mod', 'mybb_op_inventario') as $t) {
    $db->query("DROP TABLE IF EXISTS `$t`", 1);
}
sql("CREATE TABLE `mybb_op_inventario` (
  `id` int(3) NOT NULL AUTO_INCREMENT,
  `objeto_id` varchar(255) CHARACTER SET utf8 COLLATE utf8_unicode_ci NOT NULL,
  `uid` int(10) NOT NULL,
  `cantidad` int(10) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `objeto_uid` (`objeto_id`,`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8");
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

// Carga la funcion real de la pagina.
$pagina = file_get_contents(MYBB_ROOT . 'op/staff/objetos_modificar.php');
if (!preg_match('/\/\/ <objetos_guardar>\n(.*)\/\/ <\/objetos_guardar>/s', $pagina, $mm)) {
    fwrite(STDERR, "No se encontro objetos_guardar() en la pagina\n");
    exit(2);
}
eval($mm[1]);

/** Doble de $db que hace fallar el INSERT en la tabla de registro cuando se activa. */
class DbFalla extends DbShim
{
    public $falla = false;
    public function __construct($link)
    {
        $this->link = $link;
    }
    public function query($sql, $hide_errors = 0, $write = 0)
    {
        if ($this->falla && strpos($sql, 'INSERT INTO `mybb_op_audit_consola_mod`') === 0) {
            return false;
        }
        return parent::query($sql, $hide_errors, $write);
    }
}
$dbf = new DbFalla($db->link);

function formulario($extra = array())
{
    return array_merge(array(
        'nombre' => 'Katana', 'descripcion' => 'Una espada', 'categoria' => 'Armas', 'subcategoria' => 'Armas de Filo',
        'tier' => '2', 'berries' => '5000', 'dano' => '12+[FUEx1]', 'imagen_id' => '0', 'imagen_avatar' => '', 'cantidadMaxima' => '1',
        'bloqueo' => '', 'efecto' => '', 'exclusivo' => '0', 'invisible' => '0', 'espacios' => '0', 'crafteo_usuarios' => '',
        'desbloquear' => '10000', 'oficio' => '', 'tiempo_creacion' => '10000', 'nivel' => '0', 'requisitos' => '', 'escalado' => '',
        'editable' => '0', 'comerciable' => '0', 'alcance' => '', 'negro' => '0', 'negro_berries' => '9999999', 'fusion_tipo' => '',
        'engastes' => '0', 'imagen' => '', 'berriesCrafteo' => '0',
    ), $extra);
}
function guardar($old, $new, $campos, $dbx = null)
{
    global $db;
    return objetos_guardar($dbx ?: $db, $campos, $old, $new, array('origen' => 'objetos_modificar', 'uid' => 77, 'username' => "Gre'tta"));
}
function filas_obj($oid)
{
    return opg_objetos_registro_filas($GLOBALS['db'], $oid);
}
function ultimo_audit()
{
    return una('SELECT * FROM `mybb_op_audit_consola_mod` ORDER BY `id` DESC LIMIT 1');
}
function inv_de($oid)
{
    global $db;
    return una("SELECT COUNT(*) AS n FROM `mybb_op_inventario` WHERE `objeto_id` = '" . $db->escape_string($oid) . "'")['n'];
}

// ── 1. berries 5000 a 6000: un registro confirmado con un unico cambio ──────────────────────────
$id = insertar_objeto();
$n0 = total_audit();
$r = guardar('KAT001', 'KAT001', formulario(array('berries' => '6000')));
prueba('guardar devuelve ok', $r, array('tipo' => 'ok', 'texto' => 'Objeto guardado.'));
prueba('berries guardado', una("SELECT `berries` FROM `mybb_op_objetos` WHERE `id` = $id")['berries'], '6000');
prueba('un registro nuevo', total_audit(), $n0 + 1);
$a = ultimo_audit();
prueba('razon Cambio de objeto', $a['razon'], 'Cambio de objeto');
prueba('staff de la sesion', array($a['staff'], $a['username']), array('77', "Gre'tta"));
$m = opg_objetos_interpretar_log($a['log']);
prueba('confirmado', $m['estado'], 'confirmado');
prueba('un unico cambio', array(count($m['cambios']), $m['cambios'][0]['campo'], $m['cambios'][0]['antes'], $m['cambios'][0]['despues']), array(1, 'berries', '5000', '6000'));
prueba('sin log antiguo', una("SELECT COUNT(*) AS n FROM `mybb_op_audit_consola_mod` WHERE `log` LIKE 'Objeto %'")['n'], '0');
prueba('texto legible', strpos(opg_objetos_log_a_texto($a['log']), '- Valor en berries: 5000 → 6000') !== false, true);

// ── 2. Guardar sin cambios no escribe nada ───────────────────────────────────────────────────────
$n = total_audit();
$r = guardar('KAT001', 'KAT001', formulario(array('berries' => '6000')));
prueba('sin cambios', $r, array('tipo' => 'ok', 'texto' => 'No había cambios que guardar.'));
prueba('sin cambios no escribe registro', total_audit(), $n);
$r = guardar('', 'KAT001', formulario(array('berries' => '6000')));
prueba('sin cambios tambien sin id viejo', $r['texto'], 'No había cambios que guardar.');
prueba('seguimos con el mismo numero de registros', total_audit(), $n);

// ── 3. Renombre: conserva el id interno y mueve el inventario ───────────────────────────────────
sql("INSERT INTO `mybb_op_inventario` (`objeto_id`, `uid`, `cantidad`) VALUES ('KAT001', 5, 2), ('KAT001', 6, 1), ('OTRO', 5, 9)");
$n = total_audit();
$r = guardar('KAT001', 'KATF001', formulario(array('berries' => '6000')));
prueba('renombre ok', $r['tipo'], 'ok');
prueba('id interno conservado', una("SELECT `id`, `objeto_id` FROM `mybb_op_objetos` WHERE `objeto_id` = 'KATF001'"), array('id' => (string) $id, 'objeto_id' => 'KATF001'));
prueba('ya no existe el id viejo', count(filas_obj('KAT001')), 0);
prueba('inventario movido', inv_de('KATF001'), '2');
prueba('inventario ajeno intacto', inv_de('OTRO'), '1');
prueba('un registro por el renombre', total_audit(), $n + 1);
$m = opg_objetos_interpretar_log(ultimo_audit()['log']);
prueba('registro de renombre', array($m['accion'], $m['estado'], $m['objeto_id_antes'], $m['objeto_id'], $m['id_objeto']), array('renombrado', 'confirmado', 'KAT001', 'KATF001', $id));

// ── 4. Renombre hacia un id ocupado: no escribe nada ────────────────────────────────────────────
$otro = insertar_objeto(array('objeto_id' => 'ESP001', 'nombre' => 'Espada'));
$n = total_audit();
$r = guardar('KATF001', 'ESP001', formulario(array('berries' => '7777')));
prueba('rechazo por id ocupado', $r, array('tipo' => 'err', 'texto' => 'Ya existe otro objeto con el ID ESP001.'));
prueba('no escribe registro', total_audit(), $n);
prueba('objeto intacto', una("SELECT `objeto_id`, `berries` FROM `mybb_op_objetos` WHERE `id` = $id"), array('objeto_id' => 'KATF001', 'berries' => '6000'));
prueba('inventario intacto', inv_de('KATF001'), '2');
prueba('el otro objeto intacto', una("SELECT `nombre` FROM `mybb_op_objetos` WHERE `id` = $otro")['nombre'], 'Espada');

// Renombre hacia un id con inventario huerfano: rechazado antes de escribir.
sql("INSERT INTO `mybb_op_inventario` (`objeto_id`, `uid`, `cantidad`) VALUES ('HUER001', 5, 1)");
$r = guardar('KATF001', 'HUER001', formulario());
prueba('rechazo por inventario del id nuevo', $r['tipo'] . ':' . $r['texto'], 'err:Hay inventarios con el ID HUER001; revísalos antes de renombrar.');
prueba('sigue sin escribir', total_audit(), $n);

// Renombre solo de mayusculas: permitido y sin chocar con su propio inventario.
$r = guardar('KATF001', 'katf001', formulario(array('berries' => '6000')));
prueba('renombre de mayusculas ok', $r['tipo'], 'ok');
prueba('inventario sigue', inv_de('KATF001'), '2');
guardar('katf001', 'KATF001', formulario(array('berries' => '6000')));

// ── 5. Copias de jugadores (custom=1) se registran igual ────────────────────────────────────────
$cop = insertar_objeto(array('objeto_id' => 'COP001', 'nombre' => 'Copia', 'custom' => 1));
$n = total_audit();
$r = guardar('COP001', 'COP001', formulario(array('nombre' => 'Copia mejorada')));
prueba('copia guardada', $r['tipo'], 'ok');
prueba('copia registrada', total_audit(), $n + 1);
$m = opg_objetos_interpretar_log(ultimo_audit()['log']);
prueba('registro de la copia', array($m['estado'], $m['id_objeto']), array('confirmado', $cop));

// ── 6. Alta ─────────────────────────────────────────────────────────────────────────────────────
$n = total_audit();
$r = guardar('', 'NUE001', formulario(array('nombre' => 'Nuevo')));
prueba('alta ok', $r, array('tipo' => 'ok', 'texto' => 'Objeto guardado.'));
$fn = filas_obj('NUE001');
prueba('alta crea la fila', count($fn), 1);
prueba('alta registrada', total_audit(), $n + 1);
$m = opg_objetos_interpretar_log(ultimo_audit()['log']);
prueba('alta confirmada con el id nuevo', array($m['accion'], $m['estado'], $m['id_objeto']), array('alta', 'confirmado', (int) $fn[0]['id']));

// ── 7. El registro falla: no se escribe el objeto ───────────────────────────────────────────────
$dbf->falla = true;
$n = total_audit();
$r = guardar('KATF001', 'KATF001', formulario(array('berries' => '1')), $dbf);
prueba('error si falla el registro', $r, array('tipo' => 'err', 'texto' => 'No se pudo registrar el cambio; no se ha guardado nada.'));
prueba('objeto sin escribir', una("SELECT `berries` FROM `mybb_op_objetos` WHERE `id` = $id")['berries'], '6000');
$r = guardar('', 'FALLA01', formulario(), $dbf);
prueba('alta con registro fallido', $r['tipo'], 'err');
prueba('alta no escrita', count(filas_obj('FALLA01')), 0);
$r = guardar('KATF001', 'KATF002', formulario(array('berries' => '1')), $dbf);
prueba('renombre con registro fallido', $r['tipo'], 'err');
prueba('renombre no escrito, inventario intacto', array(count(filas_obj('KATF001')), inv_de('KATF001')), array(1, '2'));
prueba('nada en el registro', total_audit(), $n);
$dbf->falla = false;

// ── 8. Filas duplicadas heredadas: un registro por fila ─────────────────────────────────────────
insertar_objeto(array('objeto_id' => 'DUP001', 'nombre' => 'Dup', 'berries' => 10));
insertar_objeto(array('objeto_id' => 'DUP001', 'nombre' => 'Dup', 'berries' => 20));
$n = total_audit();
$r = guardar('DUP001', 'DUP001', formulario(array('nombre' => 'Dup', 'berries' => '30')));
prueba('duplicados guardados', $r['tipo'], 'ok');
prueba('dos registros', total_audit(), $n + 2);
prueba('ambas filas actualizadas', una("SELECT COUNT(*) AS n FROM `mybb_op_objetos` WHERE `objeto_id` = 'DUP001' AND `berries` = 30")['n'], '2');
$ms = array();
$q = $db->query('SELECT `log` FROM `mybb_op_audit_consola_mod` ORDER BY `id` DESC LIMIT 2');
while ($f = $db->fetch_array($q)) {
    $ms[] = opg_objetos_interpretar_log($f['log'])['estado'];
}
prueba('ambos confirmados', $ms, array('confirmado', 'confirmado'));

// ── 9. Valores hostiles ─────────────────────────────────────────────────────────────────────────
$r = guardar('KATF001', 'KATF001', formulario(array('nombre' => "x'; DROP TABLE mybb_op_inventario; -- \\", 'berries' => '6000')));
prueba('valor hostil', $r['tipo'], 'ok');
prueba('inventario sigue existiendo', inv_de('KATF001'), '2');
prueba('nombre hostil guardado como dato', filas_obj('KATF001')[0]['nombre'], "x'; DROP TABLE mybb_op_inventario; -- \\");

// ── 10. Log del staff ───────────────────────────────────────────────────────────────────────────
$fuente = file_get_contents(MYBB_ROOT . 'op/staff/log_consola_mod.php');
prueba('log_consola_mod carga la libreria y usa el texto legible', strpos($fuente, 'objetos_cambios.php') !== false && strpos($fuente, 'opg_objetos_log_a_texto') !== false, true);
prueba('el detalle sigue escapado', strpos($fuente, 'nl2br(htmlspecialchars($detalle_log') !== false, true);
$pend = opg_objetos_cambio_serializar(opg_objetos_cambio_construir(
    array('id' => 1, 'objeto_id' => 'A1', 'nombre' => 'A', 'berries' => 1),
    array('id' => 1, 'objeto_id' => 'A1', 'nombre' => 'A', 'berries' => 2),
    array('estado' => 'pendiente', 'autor' => 'Staff')
));
prueba('pendiente se lee como sin confirmar', strpos(opg_objetos_log_a_texto($pend), 'Cambio sin confirmar.') === 0, true);
prueba('un log antiguo no se interpreta', opg_objetos_log_a_texto('Objeto X (modificado por Y): nombre=Z.'), '');
prueba('un log de tecnicas no se interpreta', opg_objetos_log_a_texto('[CAMBIO_TECNICA] {"v":1}'), '');

foreach (array('mybb_op_objetos', 'mybb_op_audit_consola_mod', 'mybb_op_inventario') as $t) {
    $db->query("DROP TABLE IF EXISTS `$t`", 1);
}
resumen();
