<?php
/**
 * Pruebas con MySQL de pruebas de las consultas del catálogo de objetos (#55): Q1 a Q5 con $db inyectado, número de
 * consultas por visita (como máximo 5), búsqueda (nombre, id actual o anterior, descripción y efecto, sin
 * mayúsculas ni tildes), `q` con %, _, comillas y barras, exclusiones, duplicados, no fuga (razón y staff de la
 * auditoría, campos reservados), errores de lectura, y medidas (peso y tiempo con unas 1.200 filas, EXPLAIN).
 *
 * Usa el MySQL 5.7 desechable (ver tests/aventuras/bootstrap_db.php) con la base propia opg_co_55. Las tablas se crean
 * como en el volcado de producción (mybb_op_objetos MyISAM utf8; auditoría InnoDB utf8_unicode_ci con `log` TEXT y el
 * índice de docs/214_historial_objetos_indices.sql) y la conexión usa utf8 y sql_mode vacío.
 *
 *   php tests/objetos_catalogo/consulta_db.php
 */
putenv('OPG_TEST_AV_DB=opg_co_55');
require __DIR__ . '/../aventuras/bootstrap_db.php';
require MYBB_ROOT . 'inc/plugins/lib/objetos_catalogo.php';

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
function auditar($log, $dias, $username = 'Gretta', $razon = 'RAZONCENTINELA', $staff = 'STAFFCENTINELA')
{
    global $db;
    sql("INSERT INTO `mybb_op_audit_consola_mod` (`tiempo`, `staff`, `username`, `razon`, `log`) VALUES (DATE_SUB(NOW(), INTERVAL " . (int) $dias . " DAY), '"
        . $db->escape_string($staff) . "', '" . $db->escape_string($username) . "', '" . $db->escape_string($razon) . "', '" . $db->escape_string($log) . "')");
    return (int) $db->insert_id();
}
function cambio($antes, $despues, $dias)
{
    $payload = opg_objetos_cambio_construir($antes, $despues, array('origen' => 'objetos_modificar', 'autor' => 'Gretta', 'estado' => 'confirmado'));
    return auditar(opg_objetos_cambio_serializar($payload), $dias);
}
function nombres_de($items)
{
    return array_map(function ($i) {
        return $i['objeto_id'];
    }, $items);
}
/** Una visita completa como la hará la página: parámetros, consultas, filtros, orden, página y detalle. */
function visita($entrada, $uid = 0, $staff = false)
{
    global $db;
    $espia = new DbEspia($db);
    $par = opg_oc_leer_parametros($entrada, $uid > 0);
    $f = $par['filtros'];
    $c = opg_oc_consultar($espia, $f, $uid, $staff);
    $r = array('par' => $par, 'c' => $c, 'espia' => $espia, 'resultado' => array(), 'pagina' => null, 'det' => null, 'rec' => null, 'loc' => null);
    if ($c['error']) {
        $r['n'] = count($espia->sqls);
        return $r;
    }
    $r['resultado'] = opg_oc_ordenar(opg_oc_filtrar($c['items'], $f), $f['orden']);
    $r['rec'] = opg_oc_recuentos($c['items'], $f);
    $r['loc'] = opg_oc_localizar($r['resultado'], $c['items'], $f['objeto'], $c['mapa'], 48);
    $pagina = $r['loc']['estado'] === 'en_pagina' ? $r['loc']['pagina'] : $f['pagina'];
    $r['pagina'] = opg_oc_grupos_pagina($r['resultado'], $pagina, $f['orden'], 48);
    $r['det'] = opg_oc_consultar_pagina($espia, $r['pagina']['pag']['items'], $staff);
    $r['n'] = count($espia->sqls);
    return $r;
}

// ── Datos ────────────────────────────────────────────────────────────────────────────────────────
sql("INSERT INTO `mybb_op_fichas` (`fid`, `nombre`) VALUES (352, 'Zoro Roronoa'), (1044, 'Sanji Vinsmoke')");
$kat = objeto(array('objeto_id' => 'KAT001', 'nombre' => 'Katana Kiku', 'efecto' => 'Corta ÁRBOLES enteros', 'descripcion' => 'Una hoja afilada.', 'exclusivo' => 0));
$esp = objeto(array('objeto_id' => 'ESP001', 'nombre' => 'Espada Ancha', 'subcategoria' => 'Espadas', 'tier' => 1, 'descripcion' => 'Ancha y pesada.'));
$poc = objeto(array('objeto_id' => 'POC001', 'nombre' => 'Poción', 'categoria' => 'Consumibles', 'subcategoria' => 'Curación', 'tier' => 1, 'oficio' => 'Alquimista',
    'nivel' => 2, 'berriesCrafteo' => 150, 'tiempo_creacion' => 5, 'crafteo_usuarios' => 'UIDCENTINELA9,352,1044', 'fusion_tipo' => 'FUSIONCENTINELA', 'engastes' => 9,
    'descripcion' => 'Cura el 100% de la vida.', 'imagen' => 'javascript:alert(1)'));
$par = objeto(array('objeto_id' => 'PAR001', 'nombre' => 'Parte de Hierro', 'categoria' => 'MATERIALES', 'subcategoria' => 'Partes', 'tier' => 1, 'exclusivo' => 1));
$rar = objeto(array('objeto_id' => 'RAR001', 'nombre' => 'Rareza Negra', 'categoria' => 'Especiales', 'subcategoria' => 'Raros', 'tier' => 3, 'exclusivo' => 1,
    'invisible' => 1, 'negro' => 1, 'negro_berries' => 2000000, 'imagen_id' => 9));
$uni = objeto(array('objeto_id' => '12-Katana', 'nombre' => 'Katana Única', 'subcategoria' => 'Espadas', 'tier' => 4, 'exclusivo' => 1));
$ob = objeto(array('objeto_id' => 'OBR001', 'nombre' => "Daga de O'Brien", 'categoria' => 'Utensilios', 'subcategoria' => 'Dagas', 'tier' => 1, 'descripcion' => 'Una daga de comillas "dobles".'));
$pct = objeto(array('objeto_id' => 'PCT001', 'nombre' => '100% Algodón', 'categoria' => 'Utensilios', 'subcategoria' => 'Telas', 'tier' => 1, 'descripcion' => 'Tela suave.'));
$gui = objeto(array('objeto_id' => 'GUI001', 'nombre' => 'Hilo_largo', 'categoria' => 'Utensilios', 'subcategoria' => 'Telas', 'tier' => 1, 'descripcion' => 'Un hilo.'));
$bar = objeto(array('objeto_id' => 'BAR001', 'nombre' => 'Barra \\ invertida', 'categoria' => 'Utensilios', 'subcategoria' => 'Telas', 'tier' => 1, 'descripcion' => 'Con barra.'));
$emo = objeto(array('objeto_id' => 'EMO001', 'nombre' => 'Amuleto', 'categoria' => 'Especiales', 'subcategoria' => 'Raros', 'tier' => 2, 'descripcion' => 'Brilla.'));
// Duplicado: el id menor (el primero que se inserta) tiene el nombre que ordena después.
$dup1 = objeto(array('objeto_id' => 'DUP001', 'nombre' => 'Zeta primero', 'categoria' => 'Utensilios', 'subcategoria' => 'Raros', 'tier' => 1));
$dup2 = objeto(array('objeto_id' => 'dup001', 'nombre' => 'Alfa segundo', 'categoria' => 'Utensilios', 'subcategoria' => 'Raros', 'tier' => 1));
// Filas que no deben entrar.
objeto(array('objeto_id' => 'LLST001', 'nombre' => 'Excluido a mano'));
objeto(array('objeto_id' => 'NEKA', 'nombre' => 'Excluido NEKA'));
objeto(array('objeto_id' => 'CFF010X', 'nombre' => 'Excluido por prefijo'));
objeto(array('objeto_id' => 'TRA001', 'nombre' => 'Barco de transporte', 'categoria' => 'Transportes'));
$copia = objeto(array('objeto_id' => 'KAT001-77-1', 'nombre' => 'Katana Kiku copia', 'custom' => 1));
objeto(array('objeto_id' => 'ESP001-77-1', 'nombre' => 'Espada Ancha copia', 'custom' => 1, 'categoria' => 'Armas'));
// Renombre: ESPF001 pasó a ser ESP001 (el id interno es el de la espada).
$E = fobj(array('id' => $esp, 'objeto_id' => 'ESP001'));
cambio(array_merge($E, array('objeto_id' => 'ESPF001')), $E, 30);
// Registros de auditoría que no son renombres, con razón y staff centinela.
auditar('Cambio a técnica ID 5 (Golpe)', 2);
// Inventario del jugador 77: la katana (3), la poción (1), la espada sin unidades y una copia de la katana.
sql("INSERT INTO `mybb_op_inventario` (`objeto_id`, `uid`, `cantidad`) VALUES ('KAT001', 77, 3), ('POC001', 77, 1), ('ESP001', 77, 0), ('KAT001-77-1', 77, 1)");
$validos = array('KAT001', 'ESP001', 'POC001', 'PAR001', 'RAR001', '12-Katana', 'OBR001', 'PCT001', 'GUI001', 'BAR001', 'EMO001', 'DUP001');

// ── Sin sesión, sin búsqueda: una sola consulta de catálogo ──────────────────────────────────────
$v = visita(array());
prueba('anónimo: sin errores', array($v['c']['error'], $v['det']['error']), array(false, false));
prueba('anónimo: Q3 hace una consulta; la página, Q4 y Q5 (recetas exclusivas)', array($v['c']['consultas'], $v['det']['consultas'], $v['n']), array(1, 2, 3));
$ids = nombres_de($v['c']['items']);
sort($ids);
$esperado = $validos;
sort($esperado);
prueba('anónimo: ni excluidos, ni Transportes, ni copias; el duplicado una vez', $ids, $esperado);
prueba('anónimo: MATERIALES sale como Materiales', array_values(array_filter($v['c']['items'], function ($i) {
    return $i['objeto_id'] === 'PAR001';
}))[0]['categoria'], 'Materiales');
$dup = array_values(array_filter($v['c']['items'], function ($i) {
    return opg_objetos_clave_id($i['objeto_id']) === 'DUP001';
}));
prueba('duplicados: gana el id menor', array(count($dup), $dup[0]['id'], $dup[0]['nombre']), array(1, $dup1, 'Zeta primero'));
$q3 = $v['espia']->sqls[0];
prueba('Q3: la consulta de catálogo no trae textos largos ni campos reservados', array(
    strpos($q3, 'SELECT `id`, `objeto_id`') === 0, strpos(substr($q3, 0, strpos($q3, ' FROM ')), 'descripcion') === false,
    strpos(substr($q3, 0, strpos($q3, ' FROM ')), 'efecto') === false, strpos($q3, 'fusion_tipo') === false, strpos($q3, 'engastes') === false,
), array(true, true, true, true, true));
prueba('Q3: sin búsqueda la columna calculada es 1', strpos($q3, '(1) AS `oc_coincide`') !== false, true);
prueba('anónimo: tuyo y copias a cero sin sesión', array_unique(array_map(function ($i) {
    return array($i['tuyo'], $i['cantidad'], $i['copias']);
}, $v['c']['items']), SORT_REGULAR), array(array(false, 0, 0)));
prueba('anónimo: recuento total', $v['rec']['total'], count($validos));
prueba('anónimo: página única con todos', array($v['pagina']['pag']['total'], $v['pagina']['pag']['paginas']), array(count($validos), 1));
// Q4 y Q5.
$q4 = $v['espia']->sqls[1];
prueba('Q4: sin staff no se seleccionan los campos reservados', array(strpos($q4, 'fusion_tipo') === false, strpos($q4, 'engastes') === false), array(true, true));
prueba('Q4: trae los textos largos de la página', array($v['det']['detalle'][$kat]['efecto'], $v['det']['detalle'][$esp]['descripcion']), array('Corta ÁRBOLES enteros', 'Ancha y pesada.'));
prueba('Q4: no trae la fila reservada', array_key_exists('fusion_tipo', $v['det']['detalle'][$poc]) || array_key_exists('engastes', $v['det']['detalle'][$poc]), false);
prueba('Q5: nombres de los UID de la receta (el desconocido no sale)', $v['det']['nombres'], array('352' => 'Zoro Roronoa', '1044' => 'Sanji Vinsmoke'));
prueba('Q4 solo pide los ids de la página', preg_match('/`id` IN \(([\d,]+)\)/', $q4, $m) === 1 && count(explode(',', $m[1])) === count($validos), true);

// ── Staff: Q4 sí selecciona los reservados ───────────────────────────────────────────────────────
$v = visita(array(), 5, true);
$q4 = $v['espia']->sqls[count($v['espia']->sqls) - 2];
prueba('staff: Q4 incluye fusion_tipo y engastes', array(strpos($q4, 'fusion_tipo') !== false, strpos($q4, 'engastes') !== false), array(true, true));
prueba('staff: el detalle trae los reservados', array($v['det']['detalle'][$poc]['fusion_tipo'], $v['det']['detalle'][$poc]['engastes']), array('FUSIONCENTINELA', '9'));

// ── Con sesión (uid 77), sin búsqueda: Q1, Q3 y la página ────────────────────────────────────────
$v = visita(array(), 77, false);
prueba('con sesión: Q1, Q3, Q4 y Q5; sin Q2 (la base de la copia está en el catálogo)', array($v['c']['consultas'], $v['n']), array(2, 4));
prueba('con sesión: Q1 usa el uid de la sesión', strpos($v['espia']->sqls[0], 'i.`uid` = 77') !== false, true);
$por = array();
foreach ($v['c']['items'] as $i) {
    $por[$i['objeto_id']] = $i;
}
prueba('con sesión: tuyo y cantidad', array($por['KAT001']['tuyo'], $por['KAT001']['cantidad'], $por['POC001']['tuyo'], $por['POC001']['cantidad']), array(true, 3, true, 1));
prueba('con sesión: lo que no tienes y lo de cantidad cero', array($por['PAR001']['tuyo'], $por['ESP001']['tuyo']), array(false, false));
prueba('con sesión: copia de la katana', array($por['KAT001']['copias'], $por['ESP001']['copias']), array(1, 0));
$v2 = visita(array('alcance' => 'mios'), 77, false);
prueba('mis objetos: lo tuyo y lo que tiene copia', nombres_de($v2['resultado']), nombres_de(opg_oc_ordenar(array($por['POC001'], $por['KAT001']), 'categoria')));
prueba('mis objetos: sin sesión no filtra y avisa', array(count(visita(array('alcance' => 'mios'))['resultado']), visita(array('alcance' => 'mios'))['par']['pide_sesion']), array(count($validos), true));

// ── Búsqueda ─────────────────────────────────────────────────────────────────────────────────────
function buscar($q, $uid = 0)
{
    $v = visita(array('q' => $q), $uid, false);
    if ($v['c']['error']) {
        return 'ERROR';
    }
    $n = nombres_de($v['resultado']);
    sort($n);
    return $n;
}
prueba('buscar: por nombre', buscar('Kiku'), array('KAT001'));
prueba('buscar: por nombre sin mayúsculas', buscar('kIKU'), array('KAT001'));
prueba('buscar: por nombre con varias coincidencias', buscar('katana'), array('12-Katana', 'KAT001'));
prueba('buscar: por tilde (poción / POCION)', array(buscar('pocion'), buscar('POCIÓN'), buscar('Poción')), array(array('POC001'), array('POC001'), array('POC001')));
prueba('buscar: por id actual', buscar('esp001'), array('ESP001'));
prueba('buscar: por parte del id', buscar('kat0'), array('KAT001'));
prueba('buscar: por id anterior (renombre)', buscar('ESPF001'), array('ESP001'));
prueba('buscar: por id anterior sin mayúsculas ni resto', buscar('espf'), array('ESP001'));
prueba('buscar: por descripción', array(buscar('pesada'), buscar('AFILADA')), array(array('ESP001'), array('KAT001')));
prueba('buscar: por efecto sin tildes', array(buscar('arboles'), buscar('árboles'), buscar('ÁRBOLES')), array(array('KAT001'), array('KAT001'), array('KAT001')));
prueba('buscar: id exacto de creación única', buscar('12-katana'), array('12-Katana'));
prueba('buscar: sin resultados', buscar('nadie-lo-tiene'), array());
prueba('buscar: Q2 se hace con búsqueda (Q3 más Q2, sin sesión)', array(visita(array('q' => 'kiku'))['c']['consultas']), array(2));
prueba('buscar: con sesión, búsqueda y receta exclusiva en la página son las cinco consultas', array(visita(array('q' => 'pocion'), 77)['n'], count(visita(array('q' => 'pocion'), 77)['resultado'])), array(5, 1));
prueba('buscar: con sesión y búsqueda sin receta son cuatro', visita(array('q' => 'kiku'), 77)['n'], 4);
prueba('buscar: el visor sigue marcando lo tuyo', visita(array('q' => 'kiku'), 77)['resultado'][0]['tuyo'], true);

$filas_q3 = opg_objetos_vh_leer_filas($db, opg_oc_sql_catalogo($db, 'kiku'));
prueba('Q3 con búsqueda: evalúa los textos largos pero no los transfiere', array(isset($filas_q3[0]['descripcion']), isset($filas_q3[0]['efecto']), isset($filas_q3[0]['fusion_tipo']), isset($filas_q3[0]['oc_coincide'])), array(false, false, false, true));
// q con caracteres especiales: no rompe y no amplía la consulta.
prueba('q=%: solo lo que contiene un % de verdad', buscar('%'), array('PCT001', 'POC001'));
prueba('q=100%: literal', buscar('100%'), array('PCT001', 'POC001'));
prueba('q=_: solo el guion bajo literal', buscar('_'), array('GUI001'));
prueba('q=o_larg: el _ no es comodín', buscar('o_larg'), array('GUI001'));
prueba('q=hilo larg: el espacio no es el guion bajo', buscar('hilo larg'), array());
prueba("q=': solo la comilla de O'Brien", buscar("'"), array('OBR001'));
prueba('q=comillas dobles: solo la descripción que las trae', buscar('"dobles"'), array('OBR001'));
prueba('q=barra invertida: solo la que la trae', buscar('\\'), array('BAR001'));
prueba('q=barra y comilla no rompe el SQL', buscar("\\'"), array());
prueba('q con inyección clásica no amplía nada', array(buscar("' OR '1'='1"), buscar("x' OR 1=1 -- "), buscar("%' OR 1=1 OR '%")), array(array(), array(), array()));
prueba('q con punto y coma y DROP no hace nada', array(buscar("'; DROP TABLE mybb_op_objetos; --"), una('SELECT COUNT(*) AS n FROM `mybb_op_objetos`')['n'] > 0), array(array(), true));
prueba('q de solo espacios es como sin búsqueda', count(buscar('    ')), count($validos));
// Directamente a la librería (sin pasar por opg_oc_leer_parametros): se defiende sola.
$espia = new DbEspia($db);
$c = opg_oc_consultar($espia, array('q' => "😀katana\x00\x07", 'objeto' => ''), 0, false);
$n = nombres_de(opg_oc_filtrar($c['items'], opg_oc_neutros()));
sort($n);
prueba('q con emoji y controles: se limpian y la consulta funciona', array($c['error'], $n), array(false, array('12-Katana', 'KAT001')));
prueba('q con emoji: el SQL no lleva caracteres de 4 bytes ni controles', preg_match('/[\x{10000}-\x{10FFFF}\x00-\x08]/u', $espia->sqls[0]), 0);
$espia = new DbEspia($db);
$c = opg_oc_consultar($espia, array('q' => "\xff\xfekatana"), 0, false);
prueba('q con UTF-8 inválido: se ignora', array($c['error'], count($c['items'])), array(false, count($validos)));
$espia = new DbEspia($db);
$c = opg_oc_consultar($espia, array('q' => str_repeat('ñ', 400)), 0, false);
prueba('q muy larga: se recorta a 120', array($c['error'], preg_match('/ñ{120}/u', $espia->sqls[0]), preg_match('/ñ{121}/u', $espia->sqls[0])), array(false, 1, 0));
$espia = new DbEspia($db);
opg_oc_consultar($espia, array('q' => 'kiku'), 0, false);
prueba('q llega escapada con escape_string_like', strpos($espia->sqls[0], "`nombre` LIKE '%kiku%'") !== false, true);

// ── objeto=ID por id actual o anterior ───────────────────────────────────────────────────────────
$v = visita(array('objeto' => 'ESPF001'));
prueba('objeto=: por id anterior se localiza (Q2 se hace por objeto=)', array($v['loc']['estado'], $v['loc']['objeto_id'], $v['loc']['por_alias'], $v['c']['consultas']), array('en_pagina', 'ESP001', true, 2));
$v = visita(array('objeto' => 'POC001', 'categoria' => 'Armas'));
prueba('objeto=: los filtros lo ocultan', array($v['loc']['estado'], $v['loc']['id']), array('oculto', $poc));
$v = visita(array('objeto' => 'NOEXISTE'));
prueba('objeto=: no existe', $v['loc']['estado'], 'no_existe');
$v = visita(array('objeto' => 'LLST001'));
prueba('objeto=: un excluido no existe en el catálogo', $v['loc']['estado'], 'no_existe');
$v = visita(array('pagina' => '999'));
prueba('página fuera de rango se recorta', $v['pagina']['pag']['pagina'], 1);

// ── Fallos de lectura: estado de error sin datos ─────────────────────────────────────────────────
foreach (array('Q3 catálogo' => '/FROM `mybb_op_objetos` WHERE `custom` = 0/', 'Q1 inventario' => '/FROM `mybb_op_inventario`/', 'Q2 renombres' => '/FROM `mybb_op_audit_consola_mod`/') as $nombre => $re) {
    $espia = new DbEspia($db);
    $espia->fallar = $re;
    $c = opg_oc_consultar($espia, array('q' => 'kiku', 'objeto' => ''), 77, false);
    prueba("error: {$nombre} fallida da error y no hay datos", array($c['error'], $c['items']), array(true, array()));
}
$espia = new DbEspia($db);
$c = opg_oc_consultar($espia, opg_oc_neutros(), 0, false);
$espia->fallar = '/`id` IN \(/';
$d = opg_oc_consultar_pagina($espia, $c['items'], false);
prueba('error: Q4 fallida da error', array($d['error'], $d['detalle']), array(true, array()));
$espia->fallar = '/FROM `mybb_op_fichas`/';
$d = opg_oc_consultar_pagina($espia, $c['items'], false);
prueba('error: Q5 fallida da error sin detalle', array($d['error'], $d['detalle']), array(true, array()));
prueba('página vacía: sin consultas', opg_oc_consultar_pagina(new DbEspia($db), array(), false), array('error' => false, 'detalle' => array(), 'nombres' => array(), 'consultas' => 0));

// ── No fuga: razón y staff de la auditoría, y reservados sin staff ───────────────────────────────
$v = visita(array('q' => 'espf', 'objeto' => 'ESPF001'), 77, false);
$q2 = null;
foreach ($v['espia']->sqls as $s) {
    if (strpos($s, 'mybb_op_audit_consola_mod') !== false) {
        $q2 = $s;
    }
}
prueba('Q2: no lee razón ni staff, solo id, tiempo y cabecera', array($q2 !== null, strpos($q2, '`razon`') === false, strpos($q2, '`staff`') === false, strpos($q2, '`username`') === false,
    strpos($q2, 'SELECT `id`, `tiempo`, LEFT(`log`, 2000) AS `cabecera` FROM') === 0), array(true, true, true, true, true));
$vuelco = json_encode(array($v['c']['items'], $v['c']['mapa'], $v['c']['visor'], $v['resultado'], $v['rec'], $v['loc'], $v['pagina'], $v['det']), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
foreach (array('RAZONCENTINELA', 'STAFFCENTINELA', 'FUSIONCENTINELA', 'Excluido', 'Barco de transporte', 'Katana Kiku copia', 'Espada Ancha copia') as $c) {
    prueba("no fuga: '{$c}' no sale en nada de lo que devuelve la librería", strpos($vuelco, $c), false);
}
prueba('no fuga: un UID sin ficha no sale en los nombres ni en el detalle', array(strpos(json_encode($v['det']['nombres']), 'UIDCENTINELA9'), strpos(json_encode($v['det']['detalle']), 'UIDCENTINELA9')), array(false, false));
prueba('no fuga: los elementos no llevan el texto de la receta', array_key_exists('crafteo_usuarios', $v['c']['items'][0]), false);
$v = visita(array(), 5, true);
prueba('staff: sí ve los reservados en el detalle (y nada más sale por Q3)', array(strpos(json_encode($v['c']['items']), 'FUSIONCENTINELA'), strpos(json_encode($v['det']['detalle']), 'FUSIONCENTINELA') !== false), array(false, true));

// ── EXPLAIN y medidas con unas 1.200 filas ───────────────────────────────────────────────────────
function explicar($sql)
{
    global $db;
    $r = $db->query('EXPLAIN ' . $sql, 1);
    $filas = array();
    while ($r && $f = mysqli_fetch_assoc($r)) {
        $filas[] = array('table' => $f['table'], 'type' => $f['type'], 'key' => $f['key'], 'rows' => $f['rows']);
    }
    return $filas;
}
$lote = array();
$categorias = array('Armas', 'Consumibles', 'Utensilios', 'Estructuras', 'MATERIALES', 'Especiales');
for ($i = 1; $i <= 1200; $i++) {
    $cat = $categorias[$i % 6];
    $lote[] = fobj(array('objeto_id' => 'MAS' . str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'nombre' => 'Objeto de prueba ' . $i, 'categoria' => $cat,
        'subcategoria' => 'Sub ' . ($i % 17), 'tier' => 1 + ($i % 6), 'imagen_id' => 1 + ($i % 7), 'exclusivo' => $i % 3 === 0 ? 1 : 0, 'berries' => 100 * $i,
        'oficio' => $i % 4 === 0 ? 'Herrero' : '', 'nivel' => $i % 5, 'berriesCrafteo' => 50 * $i, 'tiempo_creacion' => $i % 40,
        'crafteo_usuarios' => $i % 50 === 0 ? '352,1044' : '', 'descripcion' => str_repeat('Texto largo de la descripción. ', 12),
        'efecto' => str_repeat('Efecto largo. ', 8), 'invisible' => $i % 9 === 0 ? 1 : 0, 'negro' => $i % 11 === 0 ? 1 : 0, 'negro_berries' => 1000 * $i,
        'imagen' => 'https://e.test/i/' . $i . '.png'));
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
// La auditoría de producción tiene unas 23.000 filas: con 2 el optimizador no usaría el índice.
for ($k = 0; $k < 20; $k++) {
    $vals = array();
    for ($j = 0; $j < 200; $j++) {
        $vals[] = "(DATE_SUB(NOW(), INTERVAL " . ($j % 300) . " DAY), 's', 'u', 'r', 'Cambio a técnica ID " . ($k * 200 + $j) . " (Golpe)')";
    }
    sql('INSERT INTO `mybb_op_audit_consola_mod` (`tiempo`, `staff`, `username`, `razon`, `log`) VALUES ' . implode(',', $vals));
}
sql('ANALYZE TABLE `mybb_op_audit_consola_mod`');
$t0 = microtime(true);
$v = visita(array('q' => 'prueba', 'orden' => 'precio_desc', 'pagina' => '3'), 77, false);
$ms = (microtime(true) - $t0) * 1000;
prueba('carga de 1.200: sin errores y como máximo cinco consultas', array($v['c']['error'], $v['n'] <= 5), array(false, true));
prueba('carga de 1.200: la página tiene 48 elementos', count($v['pagina']['pag']['items']), 48);
prueba('carga de 1.200: el catálogo tiene 1.200 más los 12 de siempre', count($v['c']['items']), 1212);
$t0 = microtime(true);
opg_objetos_vh_leer_filas($db, opg_oc_sql_catalogo($db, 'prueba'));
$ms_q3 = (microtime(true) - $t0) * 1000;
$t0 = microtime(true);
$items = opg_oc_consultar($db, opg_oc_neutros(), 0, false)['items'];
$ms_sql_y_preparar = (microtime(true) - $t0) * 1000;
$t0 = microtime(true);
$f = array_merge(opg_oc_neutros(), array('categoria' => 'Armas', 'tier_min' => '2'));
$res = opg_oc_ordenar(opg_oc_filtrar($items, $f), 'nombre');
opg_oc_recuentos($items, $f);
opg_oc_grupos_pagina($res, 2, 'nombre', 48);
$ms_php = (microtime(true) - $t0) * 1000;
echo sprintf("INFO medidas con %d objetos: visita completa %.1f ms; Q3 sola %.1f ms; Q3 y preparar %.1f ms; filtrar, ordenar, recuentos y página %.1f ms; memoria %.1f MB\n",
    count($items), $ms, $ms_q3, $ms_sql_y_preparar, $ms_php, memory_get_peak_usage(true) / 1048576);
echo 'INFO EXPLAIN Q3: ' . json_encode(explicar(opg_oc_sql_catalogo($db, 'prueba'))) . "\n";
echo 'INFO EXPLAIN Q1: ' . json_encode(explicar(opg_oc_sql_inventario(77))) . "\n";
echo 'INFO EXPLAIN Q2: ' . json_encode(explicar(opg_oc_sql_renombres($db))) . "\n";
echo 'INFO EXPLAIN Q4: ' . json_encode(explicar(opg_oc_sql_detalle(array(1, 2, 3), false))) . "\n";
$e2 = explicar(opg_oc_sql_renombres($db));
prueba('EXPLAIN: Q2 usa idx_hobj_log_tiempo', $e2[0]['key'], 'idx_hobj_log_tiempo');
$e4 = explicar(opg_oc_sql_detalle(array(1, 2, 3), false));
prueba('EXPLAIN: Q4 usa la clave primaria', $e4[0]['key'], 'PRIMARY');
$e1 = explicar(opg_oc_sql_inventario(77));
prueba('EXPLAIN: Q1 usa idx_objeto_id para el cruce', in_array('idx_objeto_id', array_column($e1, 'key'), true), true);
// Peso de las 48 fichas con detalle (datos, sin HTML): referencia para el QA de la página.
$d = opg_oc_consultar_pagina($db, $v['pagina']['pag']['items'], false);
echo 'INFO bytes de los datos de una página de 48 (elementos + detalle, JSON): ' . strlen(json_encode(array($v['pagina']['pag']['items'], $d['detalle']))) . "\n";

foreach (array('mybb_op_objetos', 'mybb_op_audit_consola_mod', 'mybb_op_inventario', 'mybb_op_fichas') as $t) {
    $db->query("DROP TABLE IF EXISTS `$t`", 1);
}
resumen();
