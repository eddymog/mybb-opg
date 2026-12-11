<?php
/**
 * Pruebas con MySQL de pruebas de la página del catálogo de objetos (#57): opg_oc_construir con la base real y la
 * plantilla evaluada como MyBB. Cuenta las consultas por visita (como máximo 5), comprueba la búsqueda con caracteres
 * hostiles, la no fuga con datos reales y mide el peso del HTML de la página con todos los objetos (unas 1.200 filas, #64).
 *
 * Usa el MySQL 5.7 desechable (ver tests/aventuras/bootstrap_db.php) con la base propia opg_co_64; mismas tablas que
 * consulta_db.php.
 *
 *   php tests/objetos_catalogo/construir_db.php
 */
putenv('OPG_TEST_AV_DB=opg_co_64');
require __DIR__ . '/../aventuras/bootstrap_db.php';
require MYBB_ROOT . 'inc/plugins/lib/objetos_catalogo_vista.php';
require __DIR__ . '/harness_db_falso.php';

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
// Índices de producción de #48 (idx_hobj_log_tiempo en la auditoría, idx_objeto_id en el catálogo).
ejecutar_script($db, file_get_contents(MYBB_ROOT . 'docs/214_historial_objetos_indices.sql'));

/**
 * Doble que delega en $db, apunta el SQL y, si se pide, hace fallar las consultas que casen con $fallar.
 * `escape_string_like` es el de MyBB 1.8 (escapa también la barra invertida), distinto del del doble de pruebas.
 */
class DbEspia
{
    public $sqls = array();
    public $fallar = null;
    private $real;
    public function __construct($real)
    {
        $this->real = $real;
    }
    public function query($sql, $hide = 0)
    {
        $this->sqls[] = $sql;
        if ($this->fallar !== null && preg_match($this->fallar, $sql)) {
            return false;
        }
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
    $base = array('id' => 0, 'custom' => 0, 'objeto_id' => 'KAT001', 'nombre' => 'Katana Kiku', 'categoria' => 'Armas',
        'subcategoria' => 'Armas de Filo', 'tier' => 2, 'dano' => '12+[FUEx1]', 'bloqueo' => '', 'efecto' => '', 'alcance' => '',
        'escalado' => '', 'requisitos' => '', 'berries' => 5000, 'comerciable' => 0, 'oficio' => '', 'nivel' => 0, 'berriesCrafteo' => 0,
        'tiempo_creacion' => 0, 'desbloquear' => 0, 'crafteo_usuarios' => '', 'espacios' => 1, 'cantidadMaxima' => 1,
        'descripcion' => 'Un objeto de prueba.', 'imagen' => 'https://e.test/a.png', 'imagen_avatar' => '', 'imagen_id' => 2, 'editable' => 0,
        'exclusivo' => 0, 'invisible' => 0, 'negro' => 0, 'negro_berries' => 9999999, 'fusion_tipo' => '', 'engastes' => 0);
    return array_merge($base, $o);
}
/** Inserta la fila en el catálogo y devuelve su id interno. */
function objeto($o = array())
{
    global $db;
    $f = fobj($o);
    unset($f['id']);
    $cols = array();
    $vals = array();
    foreach ($f as $c => $v) {
        $cols[] = "`$c`";
        $vals[] = "'" . $db->escape_string($v) . "'";
    }
    sql('INSERT INTO `mybb_op_objetos` (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
    return (int) $db->insert_id();
}

function auditar($log, $dias)
{
    global $db;
    sql("INSERT INTO `mybb_op_audit_consola_mod` (`tiempo`, `staff`, `username`, `razon`, `log`) VALUES (DATE_SUB(NOW(), INTERVAL " . (int) $dias . " DAY), 'STAFFCENTINELA', 'u', 'RAZONCENTINELA', '"
        . $db->escape_string($log) . "')");
}
/** Una visita completa con el doble que apunta el SQL: variables, consultas y página evaluada con la plantilla. */
function visita($entrada, $uid = 0, $staff = false)
{
    global $db;
    $espia = new DbEspia($db);
    $r = opg_oc_construir($espia, $entrada, array('uid' => $uid, 'es_staff' => $staff));
    $r['n'] = count($espia->sqls);
    $r['sqls'] = $espia->sqls;
    $plantilla = MYBB_ROOT . 'templates/One_Piece_Gaiden_Templates/op_objetos.html';
    $r['html'] = evaluar_plantilla($plantilla, $r['vars']);
    $r['esperada'] = pagina_esperada($plantilla, $r['vars']);
    return $r;
}

// ── Datos con campos reservados, hostiles y excluidos ────────────────────────────────────────────
$hostil = '{$mybb->user[\'username\']} ${x} "comillas" \\ 100% _guion';
sql("INSERT INTO `mybb_op_fichas` (`fid`, `nombre`) VALUES (352, 'Zoro {\$mybb} \${y}'), (1044, 'Sanji')");
objeto(array('objeto_id' => 'HOS001', 'nombre' => 'Hostil ' . $hostil, 'descripcion' => 'Desc ' . $hostil, 'efecto' => 'Efecto ' . $hostil,
    'subcategoria' => 'Sub ' . $hostil, 'oficio' => 'Alquimista', 'nivel' => 2, 'berriesCrafteo' => 150, 'tiempo_creacion' => 999999,
    'crafteo_usuarios' => '9990777,352,1044', 'fusion_tipo' => 'FUSIONCENTINELA', 'engastes' => 9, 'exclusivo' => 1));
objeto(array('objeto_id' => 'ESP001', 'nombre' => 'Espada Ancha', 'tier' => 1, 'fusion_tipo' => 'FUSIONCENTINELA'));
objeto(array('objeto_id' => 'NEG001', 'nombre' => 'Rareza Negra', 'negro' => 1, 'negro_berries' => 2000000, 'invisible' => 1, 'exclusivo' => 1, 'categoria' => 'Especiales', 'subcategoria' => 'Raros'));
objeto(array('objeto_id' => '12-Katana', 'nombre' => 'Katana Única', 'exclusivo' => 1, 'tier' => 4));
objeto(array('objeto_id' => 'LLST001', 'nombre' => 'EXCLUIDOLLST'));
objeto(array('objeto_id' => 'CFF010X', 'nombre' => 'EXCLUIDOCFF'));
objeto(array('objeto_id' => 'TRA001', 'nombre' => 'EXCLUIDOTRANSPORTE', 'categoria' => 'Transportes'));
objeto(array('objeto_id' => 'ESP001-77-1', 'nombre' => 'EXCLUIDACOPIA', 'custom' => 1));
auditar('Cambio a técnica ID 5 (Golpe)', 2);
sql("INSERT INTO `mybb_op_inventario` (`objeto_id`, `uid`, `cantidad`) VALUES ('ESP001', 77, 2), ('ESP001-77-1', 77, 1)");

// ── Consultas por visita (máximo 5) y plantilla sin interpretar ─────────────────────────────────
$v = visita(array());
prueba('anónimo: sin error', $v['error'], false);
prueba('anónimo: consultas (solo el catálogo: sin detalle ni nombres)', $v['n'], 1);
prueba('anónimo: la página evaluada es la esperada', $v['html'] === $v['esperada'], true);
$v = visita(array('q' => $hostil), 77);
prueba('jugador con búsqueda: consultas (inventario, catálogo y renombres)', $v['n'], 3);
prueba('búsqueda hostil: sin error ni interpretación', array($v['error'], $v['html'] === $v['esperada']), array(false, true));
prueba('búsqueda hostil encuentra el objeto', strpos($v['vars']['oc_listado'], 'HOS001') !== false, true);
$v = visita(array('q' => '%'));
prueba('búsqueda %: solo coincide lo que contiene %', array($v['error'], strpos($v['vars']['oc_listado'], 'ESP001') === false), array(false, true));
$v = visita(array('q' => "'; DROP TABLE mybb_op_objetos; --"));
prueba('búsqueda con inyección: sin error y sin resultados', array($v['error'], strpos($v['vars']['oc_listado'], 'Ningún objeto coincide') !== false), array(false, true));
$v = visita(array('objeto' => 'ESP001', 'q' => 'zzz'), 0);
prueba('objeto oculto por la búsqueda: aviso', strpos($v['vars']['oc_nota'], 'oculto por los filtros') !== false, true);
$v = visita(array('objeto' => 'HOS001'));
prueba('objeto= destaca el icono y lo marca como expandido', strpos($v['vars']['oc_listado'], 'oc-icono--destacado" id="HOS001"') !== false
    && strpos($v['vars']['oc_listado'], 'aria-expanded="true"') !== false, true);
prueba('objeto= abre una sola ficha', substr_count($v['vars']['oc_listado'], '<li class="oc-ficha-fila">'), 1);
prueba('objeto=: consultas (catálogo, renombres, detalle y nombres de recetas)', $v['n'], 4);
prueba('objeto=: la página evaluada es la esperada', $v['html'] === $v['esperada'], true);

// ── No fuga con datos reales ─────────────────────────────────────────────────────────────────────
foreach (array(array(0, false), array(77, false)) as $s) {
    $v = visita(array(), $s[0], $s[1]);
    foreach (array('FUSIONCENTINELA', '9990777', 'RAZONCENTINELA', 'STAFFCENTINELA', 'EXCLUIDOLLST', 'EXCLUIDOCFF', 'EXCLUIDOTRANSPORTE', 'EXCLUIDACOPIA') as $c) {
        prueba("no fuga uid {$s[0]}: sin {$c}", strpos($v['html'], $c) === false, true);
    }
    $pidio = false;
    foreach ($v['sqls'] as $sql) {
        $pidio = $pidio || strpos($sql, 'fusion_tipo') !== false || strpos($sql, 'engastes') !== false || strpos($sql, '`razon`') !== false;
    }
    prueba("no fuga uid {$s[0]}: ninguna consulta pide fusion_tipo, engastes ni la razón", $pidio, false);
}
$v = visita(array(), 5, true);
prueba('staff: el listado ligero no lleva fusion_tipo', strpos($v['html'], 'FUSIONCENTINELA') === false, true);
$v = visita(array('objeto' => 'HOS001'), 5, true);
prueba('staff ve fusion_tipo en el panel abierto', strpos($v['html'], 'FUSIONCENTINELA') !== false, true);
prueba('staff no ve el UID de la receta', strpos($v['html'], '9990777') === false, true);
$v = visita(array('objeto' => 'HOS001'));
prueba('visitante: el panel abierto no lleva fusion_tipo', strpos($v['html'], 'FUSIONCENTINELA') === false, true);
prueba('nombre de personaje en la receta exclusiva', strpos($v['html'], 'Zoro {$mybb} ${y}') !== false, true);
prueba('tiempo no fijado sin repetir la etiqueta', array(strpos($v['html'], 'Tiempo</span> No fijado</li>') !== false, strpos($v['html'], 'Tiempo de fabricación no fijado') === false), array(true, true));

// ── Peso con unas 1.200 filas ────────────────────────────────────────────────────────────────────
$lote = array();
$categorias = array('Armas', 'Consumibles', 'Utensilios', 'Estructuras', 'MATERIALES', 'Especiales');
for ($i = 1; $i <= 1200; $i++) {
    $lote[] = fobj(array('objeto_id' => 'MAS' . str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'nombre' => 'Objeto de prueba número ' . $i, 'categoria' => $categorias[$i % 6],
        'subcategoria' => 'Subcategoría ' . ($i % 17), 'tier' => 1 + ($i % 6), 'imagen_id' => 1 + ($i % 7), 'exclusivo' => $i % 3 === 0 ? 1 : 0, 'berries' => 100 * $i,
        'oficio' => $i % 4 === 0 ? 'Herrero' : '', 'nivel' => $i % 5, 'berriesCrafteo' => 50 * $i, 'tiempo_creacion' => $i % 40,
        'crafteo_usuarios' => $i % 50 === 0 ? '352,1044' : '', 'descripcion' => str_repeat('Texto de la descripción del objeto. ', 5),
        'efecto' => str_repeat('Efecto del objeto. ', 5), 'dano' => '12+[FUEx1]', 'requisitos' => 'FUE 10', 'escalado' => 'FUE', 'invisible' => $i % 9 === 0 ? 1 : 0,
        'negro' => $i % 11 === 0 ? 1 : 0, 'negro_berries' => 1000 * $i, 'imagen' => 'https://e.test/i/' . $i . '.png'));
}
foreach (array_chunk($lote, 200) as $trozo) {
    $cols = array_keys($trozo[0]);
    unset($cols[array_search('id', $cols)]);
    $valores = array();
    foreach ($trozo as $o) {
        unset($o['id']);
        $valores[] = "('" . implode("','", array_map(array($db, 'escape_string'), array_values($o))) . "')";
    }
    sql('INSERT INTO `mybb_op_objetos` (`' . implode('`,`', $cols) . '`) VALUES ' . implode(',', $valores));
}
sql('ANALYZE TABLE `mybb_op_objetos`');
$t0 = microtime(true);
$v = visita(array(), 77);
$ms = (microtime(true) - $t0) * 1000;
$bytes = strlen($v['html']);
$listado = strlen($v['vars']['oc_listado']);
echo sprintf("INFO página con todos los objetos (%d), con sesión: HTML %.1f KB (listado %.1f KB; %.1f KB con gzip); %d consultas; %.0f ms\n",
    $v['total'], $bytes / 1024, $listado / 1024, strlen(gzencode($v['html'])) / 1024, $v['n'], $ms);
// Con el catálogo real el peso se mide con peso_real.php en el QA; aquí solo se vigila que no se dispare.
// El HTML total incluye la hoja de estilos y el script de la plantilla vigente (la #65 los saca a archivos): se vigila el listado.
prueba('peso del listado con 1.200 objetos: menos de 500 KB (objetivo de la #64; el dato real se mide con peso_real.php)', $listado < 500 * 1024, true);
prueba('consultas con 1.200 objetos: máximo 3', $v['n'] <= 3, true);
prueba('1.200 objetos: un icono por objeto en una sola página', substr_count($v['html'], '<li class="oc-item">') >= 1200, true);
prueba('1.200 objetos: sin fichas en línea', substr_count($v['html'], '<li class="oc-ficha-fila">'), 0);
$v = visita(array('objeto' => 'MAS0600'));
prueba('objeto lejano: una sola ficha abierta, con el icono expandido', array(substr_count($v['html'], '<li class="oc-ficha-fila">'),
    substr_count($v['html'], 'aria-expanded="true"')), array(1, 1));
prueba('objeto lejano: consultas (catálogo, renombres, detalle y nombres)', $v['n'] <= 4, true);
$v = visita(array('pagina' => '5'));
prueba('pagina se ignora', array($v['error'], substr_count($v['html'], '<li class="oc-item">') >= 1200, $v['vars']['oc_nota']), array(false, true, ''));

foreach (array('mybb_op_objetos', 'mybb_op_audit_consola_mod', 'mybb_op_inventario', 'mybb_op_fichas') as $t) {
    $db->query("DROP TABLE IF EXISTS `$t`", 1);
}
resumen();
