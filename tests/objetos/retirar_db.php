<?php
/**
 * Pruebas con MySQL de la retirada de objetos de op/staff/objetos_modificar.php (#45).
 *
 * Ejecuta objetos_retirar() de la propia pagina (entre los marcadores <objetos_retirar>), asi se prueba el codigo real. Usa el MySQL 5.7 desechable (ver tests/aventuras/bootstrap_db.php) con la base propia opg_hobj_45 y
 * tablas como en produccion: mybb_op_objetos MyISAM utf8, mybb_op_audit_consola_mod InnoDB utf8 con log TEXT,
 * mybb_op_inventario InnoDB con clave unica (objeto_id, uid) y sql_mode no estricto.
 */
putenv('OPG_TEST_AV_DB=opg_hobj_45');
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
$meta = array('origen' => 'objetos_modificar', 'uid' => 77, 'username' => "Gre'tta");

$pagina = file_get_contents(MYBB_ROOT . 'op/staff/objetos_modificar.php');
if (!preg_match('/\/\/ <objetos_retirar>\n(.*)\/\/ <\/objetos_retirar>/s', $pagina, $mm)) {
    fwrite(STDERR, "No se encontro objetos_retirar() en la pagina\n");
    exit(2);
}
eval($mm[1]);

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

function obj($id)
{
    return una('SELECT * FROM `mybb_op_objetos` WHERE `id` = ' . (int) $id);
}
function ultimo_audit()
{
    return una('SELECT * FROM `mybb_op_audit_consola_mod` ORDER BY `id` DESC LIMIT 1');
}

// ── 1. Retirada correcta ────────────────────────────────────────────────────────────────────────
$id = insertar_objeto(array('nombre' => "Kat'ana <b>"));
sql("INSERT INTO `mybb_op_inventario` (`objeto_id`, `uid`, `cantidad`) VALUES ('KAT001', 5, 2)");
$n = total_audit();
$r = objetos_retirar($db, $id, $meta);
prueba('retirada ok', $r, array('tipo' => 'ok',
    'texto' => 'Objeto «Kat&#039;ana &lt;b&gt;» retirado. Ahora figura como BORRKAT001 en la categoría «borrada».'));
prueba('objeto retirado', array(obj($id)['objeto_id'], obj($id)['categoria'], obj($id)['nombre'], obj($id)['berries']), array('BORRKAT001', 'borrada', "Kat'ana <b>", '5000'));
prueba('un registro nuevo', total_audit(), $n + 1);
$a = ultimo_audit();
prueba('razon y staff', array($a['razon'], $a['staff'], $a['username']), array('Cambio de objeto', '77', "Gre'tta"));
$m = opg_objetos_interpretar_log($a['log']);
prueba('registro confirmado con accion retirada', array($m['accion'], $m['estado'], $m['id_objeto'], $m['objeto_id_antes'], $m['objeto_id']), array('retirada', 'confirmado', $id, 'KAT001', 'BORRKAT001'));
$campos = array();
foreach ($m['cambios'] as $c) {
    $campos[$c['campo']] = array($c['antes'], $c['despues']);
}
prueba('cambios: id y categoria', $campos, array('objeto_id' => array('KAT001', 'BORRKAT001'), 'categoria' => array('Armas', 'borrada')));
prueba('texto legible', strpos(opg_objetos_log_a_texto($a['log']), 'retirado como BORRKAT001') !== false, true);
prueba('inventario sin tocar', una("SELECT COUNT(*) AS n FROM `mybb_op_inventario` WHERE `objeto_id` = 'KAT001'")['n'], '1');

// ── 2. Segunda retirada: se rechaza y no escribe nada ───────────────────────────────────────────
$n = total_audit();
$r = objetos_retirar($db, $id, $meta);
prueba('segunda retirada rechazada', $r, array('tipo' => 'err', 'texto' => 'Este objeto ya está retirado (su ID empieza por BORR). No se ha cambiado nada.'));
prueba('sin registro nuevo', total_audit(), $n);
prueba('objeto sin cambios', obj($id)['objeto_id'], 'BORRKAT001');

// Un objeto con ID BORR... pero categoria normal, o categoria borrada con otro ID, tambien se rechaza.
$b1 = insertar_objeto(array('objeto_id' => 'BORRX1', 'nombre' => 'X'));
$b2 = insertar_objeto(array('objeto_id' => 'Y1', 'nombre' => 'Y', 'categoria' => 'borrada'));
$b3 = insertar_objeto(array('objeto_id' => 'borrz1', 'nombre' => 'Z'));
foreach (array($b1, $b2, $b3) as $b) {
    prueba("rechazo de $b", objetos_retirar($db, $b, $meta)['tipo'], 'err');
}
prueba('ninguno cambiado', array(obj($b1)['objeto_id'], obj($b2)['objeto_id'], obj($b3)['objeto_id'], total_audit()), array('BORRX1', 'Y1', 'borrz1', $n));

// ── 3. Objeto inexistente o id invalido ─────────────────────────────────────────────────────────
foreach (array(0, -3, 99999) as $mal) {
    $r = objetos_retirar($db, $mal, $meta);
    prueba("id interno $mal", $r, array('tipo' => 'err', 'texto' => 'No se ha encontrado el objeto que se quería retirar.'));
}
prueba('nada escrito', total_audit(), $n);

// ── 4. El ID destino ya existe ──────────────────────────────────────────────────────────────────
$a1 = insertar_objeto(array('objeto_id' => 'ESP001', 'nombre' => 'Espada'));
insertar_objeto(array('objeto_id' => 'BORRESP001', 'categoria' => 'borrada', 'nombre' => 'Vieja'));
$r = objetos_retirar($db, $a1, $meta);
prueba('destino ocupado', $r, array('tipo' => 'err', 'texto' => 'Ya existe un objeto retirado con el ID BORRESP001; cambia antes ese ID.'));
prueba('sin cambios por destino ocupado', array(obj($a1)['objeto_id'], obj($a1)['categoria'], total_audit()), array('ESP001', 'Armas', $n));

// ── 5. El registro falla: no se escribe el objeto ───────────────────────────────────────────────
$f1 = insertar_objeto(array('objeto_id' => 'FAL001', 'nombre' => 'Falla'));
$dbf->falla = true;
$r = objetos_retirar($dbf, $f1, $meta);
prueba('error si falla el registro', $r, array('tipo' => 'err', 'texto' => 'No se pudo registrar el cambio; no se ha guardado nada.'));
prueba('objeto sin retirar', array(obj($f1)['objeto_id'], obj($f1)['categoria']), array('FAL001', 'Armas'));
prueba('sin registros', total_audit(), $n);
$dbf->falla = false;

// ── 6. IDs con comillas y duplicados heredados: solo se retira la fila indicada ────────────────
$h1 = insertar_objeto(array('objeto_id' => "H'1; DROP TABLE mybb_op_inventario; --", 'nombre' => 'Hostil'));
$r = objetos_retirar($db, $h1, $meta);
prueba('id hostil', array($r['tipo'], obj($h1)['objeto_id'], obj($h1)['categoria']), array('ok', "BORRH'1; DROP TABLE mybb_op_inventario; --", 'borrada'));
prueba('inventario sigue existiendo', una('SELECT COUNT(*) AS n FROM `mybb_op_inventario`')['n'], '1');
$d1 = insertar_objeto(array('objeto_id' => 'DUP001', 'nombre' => 'Dup', 'berries' => 10));
$d2 = insertar_objeto(array('objeto_id' => 'DUP001', 'nombre' => 'Dup', 'berries' => 20));
$r = objetos_retirar($db, $d1, $meta);
prueba('duplicado: se retira la primera', array($r['tipo'], obj($d1)['objeto_id'], obj($d2)['objeto_id']), array('ok', 'BORRDUP001', 'DUP001'));
$r = objetos_retirar($db, $d2, $meta);
prueba('duplicado: la segunda choca con el destino', $r['tipo'] . ':' . $r['texto'], 'err:Ya existe un objeto retirado con el ID BORRDUP001; cambia antes ese ID.');

// ── 7. Pagina: CSRF, permiso, segundo paso y plantilla ──────────────────────────────────────────
$pos_post = strpos($pagina, "\$mybb->request_method == 'post' && \$mybb->get_input('accion', MyBB::INPUT_STRING) === 'retirar'");
$bloque = $pos_post !== false ? substr($pagina, $pos_post, 2200) : '';
prueba('rama retirar existe', $pos_post !== false, true);
prueba('rama retirar exige verify_post_check', strpos($bloque, 'verify_post_check') !== false, true);
prueba('permiso de staff antes de cualquier accion', strpos($pagina, 'is_mod($uid)') < $pos_post && strpos($pagina, 'exit;') < $pos_post, true);
prueba('el usuario sale de la sesion', strpos($bloque, "'uid'      => \$uid") !== false && strpos($bloque, 'get_input(\'uid\'') === false, true);
prueba('sin confirmar no escribe: solo llama a retirar con confirmar=1', preg_match('/get_input\(\'confirmar\', MyBB::INPUT_INT\) !== 1\) \{\s*\$resultado = null;/', $bloque) === 1, true);
$tpl = file_get_contents(MYBB_ROOT . 'templates/One_Piece_Gaiden_Templates/staff_objetos_modificar.html');
prueba('plantilla: boton fuera del formulario de edicion', strpos($tpl, 'Retirar objeto</button>') > strpos($tpl, '</form>', strpos($tpl, 'id="crear_objetos"')), true);
prueba('plantilla: my_post_key y accion en cada formulario de retirada', substr_count($tpl, 'name="accion" value="retirar"'), 2);
prueba('plantilla: confirmar=1 solo en "Si, retirar"', substr_count($tpl, 'name="confirmar" value="1"'), 1);
prueba('plantilla: clase peligro', substr_count($tpl, 'btn-op btn-op--sm btn-op--peligro'), 2);

foreach (array('mybb_op_objetos', 'mybb_op_audit_consola_mod', 'mybb_op_inventario') as $t) {
    $db->query("DROP TABLE IF EXISTS `$t`", 1);
}
resumen();
