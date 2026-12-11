<?php
/**
 * Pruebas con MySQL de pruebas de la ficha bajo demanda (#63): la condición del catálogo es la misma en Q3 y en la
 * ficha (200 si y solo si el objeto sale en Q3), 404 de lo excluido, `custom` y categorías no permitidas, columnas
 * reservadas solo para el staff, marcas personales con copias y renombres, número de consultas (máximo 6) y medidas
 * (peso y tiempo de cada ficha). Si existe el volcado de solo lectura de datos reales (variable OPG_CATALOGO_REAL,
 * JSON con las filas de mybb_op_objetos) se carga y se comprueba objeto por objeto; si no, se usan filas sintéticas.
 *
 * Usa el MySQL 5.7 desechable (ver tests/aventuras/bootstrap_db.php) con la base propia opg_co_63.
 *
 *   php tests/objetos_catalogo/ficha_db.php
 */
putenv('OPG_TEST_AV_DB=opg_co_63');
require __DIR__ . '/../aventuras/bootstrap_db.php';
require MYBB_ROOT . 'inc/plugins/lib/objetos_catalogo_vista.php';

mysqli_set_charset($db->link, 'utf8');
$db->query("SET SESSION sql_mode = ''", 1);
foreach (array('mybb_op_objetos', 'mybb_op_audit_consola_mod', 'mybb_op_inventario', 'mybb_op_fichas') as $t) {
    $db->query("DROP TABLE IF EXISTS `$t`", 1);
}
sql("CREATE TABLE `mybb_op_objetos` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `objeto_id` varchar(255) CHARACTER SET utf8 COLLATE utf8_unicode_ci NOT NULL,
  `categoria` text NOT NULL, `subcategoria` text NOT NULL, `nombre` text NOT NULL,
  `tier` int(10) NOT NULL DEFAULT '0', `imagen_id` int(10) NOT NULL DEFAULT '0', `imagen_avatar` text NOT NULL,
  `berries` int(11) NOT NULL DEFAULT '0', `cantidadMaxima` int(4) NOT NULL DEFAULT '1', `dano` text NOT NULL,
  `bloqueo` text NOT NULL, `efecto` text NOT NULL, `alcance` text NOT NULL, `exclusivo` tinyint(1) NOT NULL DEFAULT '0',
  `invisible` int(11) NOT NULL DEFAULT '0', `espacios` int(10) NOT NULL DEFAULT '0', `imagen` text NOT NULL,
  `desbloquear` int(20) NOT NULL DEFAULT '10000', `desbloqueado` int(10) NOT NULL DEFAULT '1',
  `oficio` varchar(255) NOT NULL DEFAULT '', `nivel` int(10) NOT NULL DEFAULT '0', `tiempo_creacion` int(100) NOT NULL DEFAULT '10000',
  `requisitos` text NOT NULL, `escalado` text NOT NULL, `editable` int(10) NOT NULL DEFAULT '0', `custom` int(10) NOT NULL DEFAULT '0',
  `descripcion` text NOT NULL, `comerciable` int(1) NOT NULL DEFAULT '0', `crafteo_usuarios` varchar(255) NOT NULL DEFAULT '',
  `negro` int(10) NOT NULL DEFAULT '0', `negro_berries` int(100) NOT NULL DEFAULT '9999999', `fusion_tipo` varchar(255) NOT NULL DEFAULT '',
  `engastes` int(10) NOT NULL DEFAULT '0', `fecha_creacion` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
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
sql("CREATE TABLE `mybb_op_inventario` (
  `id` int(3) NOT NULL AUTO_INCREMENT,
  `objeto_id` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `uid` int(10) NOT NULL, `cantidad` int(10) NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `objeto_uid` (`objeto_id`,`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci");
sql("CREATE TABLE `mybb_op_fichas` (`fid` int(10) NOT NULL, `nombre` varchar(50) COLLATE utf8_unicode_ci NOT NULL, PRIMARY KEY (`fid`)) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci");
ejecutar_script($db, file_get_contents(MYBB_ROOT . 'docs/214_historial_objetos_indices.sql'));

/** Doble que delega en $db y apunta el SQL. `escape_string_like` es el de MyBB 1.8 (escapa también la barra invertida). */
class DbEspia
{
    public $sqls = array();
    private $real;
    public function __construct($real)
    {
        $this->real = $real;
    }
    public function query($sql, $hide = 0)
    {
        $this->sqls[] = $sql;
        return $this->real->query($sql, $hide);
    }
    public function fetch_array($q)
    {
        return $this->real->fetch_array($q);
    }
    public function escape_string($s)
    {
        return $this->real->escape_string($s);
    }
    public function escape_string_like($s)
    {
        return $this->real->escape_string(str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string) $s));
    }
}

function fobj($o = array())
{
    $base = array('custom' => 0, 'objeto_id' => 'KAT001', 'nombre' => 'Katana Kiku', 'categoria' => 'Armas',
        'subcategoria' => 'Armas de Filo', 'tier' => 2, 'dano' => '12+[FUEx1]', 'bloqueo' => '', 'efecto' => '', 'alcance' => '',
        'escalado' => '', 'requisitos' => '', 'berries' => 5000, 'comerciable' => 0, 'oficio' => '', 'nivel' => 0, 'berriesCrafteo' => 0,
        'tiempo_creacion' => 0, 'desbloquear' => 0, 'crafteo_usuarios' => '', 'espacios' => 1, 'cantidadMaxima' => 1,
        'descripcion' => 'Un objeto de prueba.', 'imagen' => 'https://e.test/a.png', 'imagen_avatar' => '', 'imagen_id' => 2, 'editable' => 0,
        'exclusivo' => 0, 'invisible' => 0, 'negro' => 0, 'negro_berries' => 9999999, 'fusion_tipo' => '', 'engastes' => 0);
    return array_merge($base, $o);
}
function objeto($o = array())
{
    global $db;
    $f = fobj($o);
    $cols = array();
    $vals = array();
    foreach ($f as $c => $v) {
        $cols[] = "`$c`";
        $vals[] = "'" . $db->escape_string($v) . "'";
    }
    sql('INSERT INTO `mybb_op_objetos` (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
    return (int) $db->insert_id();
}
function ficha($id, $uid = 0, $staff = false, $metodo = 'GET')
{
    global $db;
    $espia = new DbEspia($db);
    $r = opg_oc_construir_ficha($espia, (string) $id, array('uid' => $uid, 'es_staff' => $staff, 'metodo' => $metodo));
    $r['n'] = count($espia->sqls);
    return $r;
}

// ── Datos ────────────────────────────────────────────────────────────────────────────────────────
$real = getenv('OPG_CATALOGO_REAL');
$filas_reales = $real !== false && is_file($real) ? json_decode(file_get_contents($real), true) : null;
$con_reales = is_array($filas_reales) && count($filas_reales) > 100;
if ($con_reales) {
    $uids = array();
    foreach ($filas_reales as $fr) {
        $fr['fusion_tipo'] = 'FUSIONCENTINELA';
        $fr['engastes'] = 7;
        $cols = array();
        $vals = array();
        foreach ($fr as $c => $v) {
            $cols[] = "`$c`";
            $vals[] = "'" . $db->escape_string($v) . "'";
        }
        sql('INSERT INTO `mybb_op_objetos` (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
        foreach (opg_objetos_hist_uids($fr['crafteo_usuarios']) as $u) {
            $uids[(int) $u] = true;
        }
    }
    foreach (array_keys($uids) as $u) {
        sql("INSERT INTO `mybb_op_fichas` (`fid`, `nombre`) VALUES ($u, 'Personaje $u')");
    }
}
$sint = array();
$sint['kat'] = objeto(array('objeto_id' => 'SKAT001', 'nombre' => 'Katana Kiku', 'fusion_tipo' => 'FUSIONSINT', 'engastes' => 9));
$sint['hos'] = objeto(array('objeto_id' => 'SHOS001', 'nombre' => '{$mybb} ${x} <script>alert(1)</script> "c" \'s\'', 'descripcion' => '{$mybb}<b onmouseover=x>'));
$sint['kit'] = objeto(array('objeto_id' => 'SKIT001', 'nombre' => 'Kit de herrería', 'categoria' => 'MATERIALES', 'subcategoria' => 'Herrero', 'tier' => 3, 'exclusivo' => 1));
$sint['fab'] = objeto(array('objeto_id' => 'SFAB001', 'nombre' => 'Fabricable', 'exclusivo' => 1, 'oficio' => 'Herrero', 'nivel' => 2, 'berriesCrafteo' => 100,
    'tiempo_creacion' => 3, 'crafteo_usuarios' => '352'));
$sint['exc'] = array(objeto(array('objeto_id' => 'LLST001', 'nombre' => 'Excluido a mano')), objeto(array('objeto_id' => 'NEKA', 'nombre' => 'Excluido NEKA')),
    objeto(array('objeto_id' => 'CFF010X', 'nombre' => 'Excluido por prefijo')), objeto(array('objeto_id' => 'STRA001', 'nombre' => 'Barco', 'categoria' => 'Transportes')),
    objeto(array('objeto_id' => 'SKAT001-77-1', 'nombre' => 'Copia', 'custom' => 1)), objeto(array('objeto_id' => 'SFAB001-77-1', 'nombre' => 'Copia 2', 'custom' => 1)),
    objeto(array('objeto_id' => 'VIEJO-77-1', 'nombre' => 'Copia de un objeto renombrado', 'custom' => 1)));
sql("INSERT INTO `mybb_op_fichas` (`fid`, `nombre`) VALUES (352, 'Zoro Roronoa') ON DUPLICATE KEY UPDATE `nombre` = 'Zoro Roronoa'");

// ── La condición: 200 si y solo si sale en Q3 ────────────────────────────────────────────────────
$q3 = array();
foreach (opg_objetos_vh_leer_filas($db, opg_oc_sql_catalogo($db, '')) as $fila) {
    $q3[(int) $fila['id']] = true;
}
$todos = opg_objetos_vh_leer_filas($db, 'SELECT `id`, `objeto_id`, `categoria`, `custom` FROM `mybb_op_objetos`');
$distintos = 0;
$no_catalogo = 0;
$maximo = 0;
$cuerpo404 = ficha(99999999)['html'];
$tamanos = array();
$t0 = microtime(true);
foreach ($todos as $fila) {
    $id = (int) $fila['id'];
    $r = ficha($id);
    $esperado = isset($q3[$id]) ? 200 : 404;
    if ($r['estado'] !== $esperado) {
        $distintos++;
        echo "FALLO id $id ({$fila['objeto_id']}): {$r['estado']} != $esperado\n";
    }
    if ($esperado === 404) {
        $no_catalogo++;
        if ($r['html'] !== $cuerpo404) {
            $distintos++;
            echo "FALLO 404 con cuerpo distinto id $id\n";
        }
    } else {
        $tamanos[$id] = strlen($r['html']);
    }
    $maximo = max($maximo, $r['n']);
}
$ms = (microtime(true) - $t0) * 1000 / max(1, count($todos));
prueba('200 si y solo si Q3 lo lista (' . count($todos) . ' filas, ' . $no_catalogo . ' fuera del catálogo)', $distintos, 0);
prueba('un visitante hace como máximo 3 consultas (ficha, nombres y kits)', $maximo <= 3, true);
prueba('hay filas fuera del catálogo para comprobar el 404', $no_catalogo >= 6, true);

// ── Staff, jugador y visitante ───────────────────────────────────────────────────────────────────
$r = ficha($sint['kat']);
prueba('visitante sin columnas reservadas', strpos($r['html'], 'FUSIONSINT'), false);
$r = ficha($sint['kat'], 77, false);
prueba('jugador sin columnas reservadas', strpos($r['html'], 'FUSIONSINT'), false);
prueba('jugador sin Editar', strpos($r['html'], 'Editar'), false);
$r = ficha($sint['kat'], 5, true);
prueba('staff con reservadas', strpos($r['html'], 'FUSIONSINT') !== false, true);
prueba('staff con Editar', strpos($r['html'], 'Editar') !== false, true);
$r = ficha($sint['kat'], 0, true);
prueba('es_staff sin sesión no cuenta', strpos($r['html'], 'FUSIONSINT'), false);
$r = ficha($sint['hos']);
prueba('hostil: sin script ni evento', array(strpos($r['html'], '<script'), strpos($r['html'], '<b onmouseover')), array(false, false));
$r = ficha($sint['fab']);
prueba('nombres de personaje y no el UID', array(strpos($r['html'], 'Zoro Roronoa') !== false, strpos($r['html'], '>352<')), array(true, false));
prueba('fabricable con kit existente enlaza a los kits', strpos($r['html'], 'categoria=Materiales&amp;subcategoria=') !== false, true);
$r = ficha(0);
prueba('id 0 es 400', $r['estado'], 400);
prueba('POST es 405', ficha($sint['kat'], 0, false, 'POST')['estado'], 405);

// ── Marcas personales con copias, bases y renombres ──────────────────────────────────────────────
sql("INSERT INTO `mybb_op_inventario` (`objeto_id`, `uid`, `cantidad`) VALUES ('SKAT001', 77, 2), ('SKAT001-77-1', 77, 1), ('SFAB001-77-1', 77, 1), ('VIEJO-77-1', 77, 1)");
$r = ficha($sint['kat'], 77);
prueba('Lo tienes (2 copias)', strpos($r['html'], 'Lo tienes en tu inventario (2 copias)') !== false, true);
prueba('Tienes una copia', strpos($r['html'], 'Tienes una copia de este objeto') !== false, true);
prueba('con copias de otros objetos y un prefijo sin base: inventario, ficha, bases y renombres', $r['n'], 4);
$r = ficha($sint['fab'], 77);
prueba('la copia de otro objeto cuenta en su base', strpos($r['html'], 'Tienes una copia de este objeto') !== false, true);
prueba('y no marca Lo tienes', strpos($r['html'], 'Lo tienes'), false);
prueba('peor caso real: como máximo 6 consultas', $r['n'] <= 6, true);
$r = ficha($sint['kat'], 78);
prueba('otro jugador no ve marcas', strpos($r['html'], 'Lo tienes'), false);
// Renombre: VIEJO pasó a ser SKAT001 (el id interno es el de la katana).
$E = fobj(array('id' => $sint['kat'], 'objeto_id' => 'SKAT001'));
$payload = opg_objetos_cambio_construir(array_merge($E, array('objeto_id' => 'VIEJO')), $E, array('origen' => 'objetos_modificar', 'autor' => 'Gretta', 'estado' => 'confirmado'));
sql("INSERT INTO `mybb_op_audit_consola_mod` (`staff`, `username`, `razon`, `log`) VALUES ('STAFFCENTINELA', 'Gretta', 'RAZONCENTINELA', '"
    . $db->escape_string(opg_objetos_cambio_serializar($payload)) . "')");
$r = ficha($sint['kat'], 77);
prueba('la copia de un id anterior se resuelve por el renombre', substr_count($r['html'], 'Tienes una copia de este objeto'), 1);
prueba('la razón y el staff de la auditoría no salen', array(strpos($r['html'], 'RAZONCENTINELA'), strpos($r['html'], 'STAFFCENTINELA')), array(false, false));

// ── EXPLAIN ──────────────────────────────────────────────────────────────────────────────────────
$e = array();
$q = $db->query('EXPLAIN ' . opg_oc_sql_ficha($db, $sint['kat'], true));
while ($f = $db->fetch_array($q)) {
    $e[] = $f;
}
prueba('EXPLAIN: la ficha usa la clave primaria', $e[0]['key'], 'PRIMARY');

// ── Medidas ──────────────────────────────────────────────────────────────────────────────────────
if ($tamanos) {
    sort($tamanos);
    $n = count($tamanos);
    echo sprintf("INFO %d fichas: media %d bytes, mediana %d, p95 %d, máxima %d; %.2f ms por ficha de visitante (datos %s)\n", $n,
        array_sum($tamanos) / $n, $tamanos[(int) ($n / 2)], $tamanos[(int) ($n * 0.95)], $tamanos[$n - 1], $ms, $con_reales ? 'reales' : 'sintéticos');
    // Por tipo: tienda, fabricación (con y sin receta exclusiva), creación única, sin vía, kit y fabricable con kit.
    $tipos = array();
    foreach (opg_objetos_vh_leer_filas($db, opg_oc_sql_catalogo($db, '')) as $fila) {
        $it = opg_oc_preparar_item($fila);
        $tipo = isset($it['vias']['unica']) ? 'unica' : (opg_oc_es_kit($it) ? 'kit' : (isset($it['vias']['fabricacion'])
            ? ($it['uids_receta'] ? 'fabricacion con receta exclusiva' : 'fabricacion') : (isset($it['vias']['tienda']) ? 'tienda'
            : (isset($it['vias']['negro']) ? 'marcador negro' : 'sin via'))));
        $r = ficha((int) $fila['id']);
        $tipos[$tipo][] = array(strlen($r['html']), $r['n']);
    }
    ksort($tipos);
    foreach ($tipos as $tipo => $lista) {
        echo sprintf("INFO tipo %-34s %4d fichas, media %5d bytes, consultas %s\n", $tipo, count($lista),
            array_sum(array_column($lista, 0)) / count($lista), implode('-', array_unique(array_column($lista, 1))));
    }
    $gz = 0;
    foreach (array_slice(array_keys($tamanos), 0, 1) as $_) {
        $gz = strlen(gzencode(ficha($sint['fab'])['html'], 6));
    }
    echo 'INFO ejemplo gzip de una ficha fabricable: ' . strlen(ficha($sint['fab'])['html']) . ' bytes -> ' . $gz . "\n";
}

foreach (array('mybb_op_objetos', 'mybb_op_audit_consola_mod', 'mybb_op_inventario', 'mybb_op_fichas') as $t) {
    $db->query("DROP TABLE IF EXISTS `$t`", 1);
}
resumen();
