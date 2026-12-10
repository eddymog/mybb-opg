<?php
/**
 * Pruebas con MySQL de pruebas de la página del historial de objetos (#50): consultas, periodo, marca escapada, tope,
 * número de consultas por visita, visibilidad y no fuga en el HTML completo de la página, errores, plantilla y EXPLAIN.
 *
 * Usa el MySQL 5.7 desechable (ver tests/aventuras/bootstrap_db.php) con la base propia opg_hobj_50. Las tablas se crean
 * como en el volcado de producción (mybb_op_objetos MyISAM utf8; auditoría InnoDB utf8_unicode_ci con `log` TEXT) y la
 * conexión usa utf8 y sql_mode vacío.
 *
 *   php tests/objetos/consulta_db.php
 */
putenv('OPG_TEST_AV_DB=opg_hobj_50');
require __DIR__ . '/../aventuras/bootstrap_db.php';
require MYBB_ROOT . 'inc/plugins/lib/objetos_historial_vista.php';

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

/** Doble que delega en $db y apunta el SQL (y, si se pide, hace fallar las consultas que casen con $fallar). */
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
        return $this->real->escape_string_like($s);
    }
}

function fobj($o = array())
{
    $base = array('id' => 0, 'custom' => 0, 'objeto_id' => 'KAT001', 'nombre' => 'Katana Kiku', 'categoria' => 'Armas',
        'subcategoria' => 'Armas de Filo', 'tier' => 2, 'dano' => '12+[FUEx1]', 'bloqueo' => '', 'efecto' => '', 'alcance' => '',
        'escalado' => '', 'requisitos' => '', 'berries' => 5000, 'comerciable' => 0, 'oficio' => '', 'nivel' => 0, 'berriesCrafteo' => 0,
        'tiempo_creacion' => 0, 'desbloquear' => 0, 'crafteo_usuarios' => '', 'espacios' => 1, 'cantidadMaxima' => 1,
        'descripcion' => 'Una katana.', 'imagen' => 'https://e.test/a.png', 'imagen_avatar' => '', 'imagen_id' => 2, 'editable' => 0,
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
/** Inserta una fila de auditoría con el tiempo desplazado $dias días hacia atrás; devuelve su id. */
function auditar($log, $dias, $username = 'Gretta', $razon = 'RAZONCENTINELA', $staff = '999')
{
    global $db;
    sql("INSERT INTO `mybb_op_audit_consola_mod` (`tiempo`, `staff`, `username`, `razon`, `log`) VALUES (DATE_SUB(NOW(), INTERVAL " . (int) $dias . " DAY), '"
        . $db->escape_string($staff) . "', '" . $db->escape_string($username) . "', '" . $db->escape_string($razon) . "', '" . $db->escape_string($log) . "')");
    return (int) $db->insert_id();
}
/** Registro nuevo (confirmado salvo que se pida otro estado) de pasar de $antes a $despues. */
function cambio($antes, $despues, $dias, $autor = 'Gretta', $estado = 'confirmado')
{
    $payload = opg_objetos_cambio_construir($antes, $despues, array('origen' => 'objetos_modificar', 'autor' => $autor, 'estado' => $estado));
    return auditar(opg_objetos_cambio_serializar($payload), $dias, $autor);
}
function espiar($db)
{
    return new DbEspia($db);
}
/** Entradas (id de auditoría) que salen en el HTML de la lista, en orden. */
function entradas_html($html)
{
    preg_match_all('/<article class="ct-entrada[^"]*" id="cambio-(\d+)"/', $html, $m);
    return array_map('intval', $m[1]);
}
/** Pinta la plantilla como lo hace MyBB (addslashes y eval) con las variables dadas. */
function pintar($vars)
{
    $plantilla = file_get_contents(MYBB_ROOT . 'templates/One_Piece_Gaiden_Templates/op_historial_objetos.html');
    $plantilla = str_replace("\\'", "'", addslashes($plantilla));
    $headerinclude = '';
    $header = '';
    $footer = '';
    extract($vars);
    $page = '';
    eval("\$page = \"" . $plantilla . "\";");
    return $page;
}
function visita($entrada, $uid = 0, $staff = false)
{
    global $db;
    $espia = espiar($db);
    $r = opg_objetos_vh_construir($espia, $entrada, array('uid' => $uid, 'es_staff' => $staff), time());
    return array('r' => $r, 'sqls' => $espia->sqls, 'n' => count($espia->sqls), 'html' => pintar($r['vars']));
}

// ── Datos ────────────────────────────────────────────────────────────────────────────────────────
$GLOBALS['roles']['staff'] = array(1);
sql("INSERT INTO `mybb_op_fichas` (`fid`, `nombre`) VALUES (352, 'Zoro Roronoa'), (1044, 'Sanji Vinsmoke')");
$A = fobj(array('objeto_id' => 'KAT001'));
$a_id = objeto($A);
$A['id'] = $a_id;
$a_100 = cambio($A, array_merge($A, array('dano' => '14+[FUEx1]')), 6);
$a_101 = cambio($A, array_merge($A, array('berries' => 6000)), 29);
$a_102 = cambio($A, array_merge($A, array('nombre' => 'Katana Kiku Nueva')), 89);
$a_103 = cambio($A, array_merge($A, array('tier' => 3)), 91);

$B = fobj(array('objeto_id' => 'ESPF001', 'nombre' => 'Espada Fuerte', 'categoria' => 'Armas', 'subcategoria' => 'Espadas'));
$b_id = objeto($B);
$B['id'] = $b_id;
$b_ren = cambio(array_merge($B, array('objeto_id' => 'ESP001')), $B, 200, 'Nami');
$b_upd = cambio($B, array_merge($B, array('dano' => '20')), 3);

$C = fobj(array('objeto_id' => 'POC001', 'nombre' => 'Poción {$mybb->user[\'uid\']} ${x} "</script>', 'categoria' => 'Consumibles', 'subcategoria' => 'Curación', 'tier' => 1,
    'imagen' => 'javascript:alert(1)', 'crafteo_usuarios' => 'UIDCENTINELA9,352,1044', 'fusion_tipo' => 'FUSIONCENTINELA', 'engastes' => 9));
$c_id = objeto($C);
$C['id'] = $c_id;
$c_alta = cambio(null, array_merge($C, array('crafteo_usuarios' => '', 'fusion_tipo' => '', 'engastes' => 0)), 2);
$c_upd = cambio(array_merge($C, array('crafteo_usuarios' => '352', 'fusion_tipo' => '', 'engastes' => 0)), $C, 1);

$D = fobj(array('objeto_id' => 'RES001', 'nombre' => 'Reservado', 'categoria' => 'Especiales', 'subcategoria' => 'Raros', 'tier' => 4));
$d_id = objeto($D);
$D['id'] = $d_id;
$d_upd = cambio($D, array_merge($D, array('fusion_tipo' => 'FUSIONCENTINELA')), 4);

$E = fobj(array('objeto_id' => 'INV001', 'nombre' => 'Invisible', 'categoria' => 'Especiales', 'subcategoria' => 'Raros', 'tier' => 5, 'invisible' => 1));
$e_id = objeto($E);
$E['id'] = $e_id;
$e_upd = cambio($E, array_merge($E, array('dano' => '99')), 5);

// Registros que no deben entrar: marca parecida, pendiente, ajeno.
$falso = auditar('[CAMBIOXOBJETO] ' . substr(opg_objetos_cambio_serializar(opg_objetos_cambio_construir($A, array_merge($A, array('dano' => '1')), array('autor' => 'Gretta'))), 16), 1);
$pendiente = cambio($A, array_merge($A, array('dano' => '77')), 1, 'Gretta', 'pendiente');
auditar('Cambio a técnica ID 5 (Golpe)', 1);
// Registros antiguos.
$ant_mod = auditar("Objeto KAT001 (modificado por Gretta):\nnombre=Katana Vieja, categoria=Armas, subcategoria=Armas de Filo.", 150);
$ant_alta = auditar("Nuevo objeto creado de objeto ID OLD01 (Viejo).\nEl nuevo objeto posee:\noid=OLD01\nnombre=Viejo\ncategoria=Armas\ncalidad=1\ndano=3\nberries=100\ncantidadMaxima=1\nunidades=1\nimagen=\ndescripcion=Algo", 120);
$ant_ret = auditar('Remover técnica ID OLD02 (Cosa). Nuevo ID de la técnica: BORROLD02. Tipo: borrada.', 100);
// Un jugador (uid 77) tiene la katana.
sql("INSERT INTO `mybb_op_inventario` (`objeto_id`, `uid`, `cantidad`) VALUES ('KAT001', 77, 1), ('RES001', 77, 0)");

// ── 1. Consulta de registros: marca escapada ─────────────────────────────────────────────────────
$espia = espiar($db);
$r = opg_objetos_vh_consultar($espia, opg_objetos_vh_neutros(), 0, false);
$ids_modelos = array_map(function ($m) {
    return $m['audit_id'];
}, $r['modelos']);
sort($ids_modelos);
prueba('consulta: error falso', $r['error'], false);
prueba('consulta: la marca va escapada y no casa con [CAMBIOXOBJETO]', in_array($falso, $ids_modelos, true), false);
prueba('consulta: el SQL escapa el guion bajo de la marca (como lo hace escape_string_like)', strpos($espia->sqls[0], "LIKE '[CAMBIO\\\\_OBJETO] %'") !== false, true);
prueba('consulta: el pendiente se descarta', in_array($pendiente, $ids_modelos, true), false);
prueba('consulta: registros del periodo de 90 días', $ids_modelos, array($a_100, $a_101, $a_102, $b_upd, $c_alta, $c_upd, $d_upd, $e_upd));
$espia2 = espiar($db);
$r_staff = opg_objetos_vh_consultar($espia2, opg_objetos_vh_neutros(), 1, true);
$ids_staff = array_map(function ($m) {
    return $m['audit_id'];
}, $r_staff['modelos']);
sort($ids_staff);
prueba('consulta: la visibilidad se decide después (la consulta del staff trae lo mismo en el periodo)', $ids_staff, $ids_modelos);
// El patrón de la retirada antigua solo se pide al staff.
prueba('consulta: patrón de retirada antigua solo para el staff', array(strpos(implode("\n", $espia->sqls), 'Remover t_cnica') !== false, strpos(implode("\n", $espia2->sqls), 'Remover t_cnica') !== false), array(false, true));
prueba('consulta: ninguna consulta pide razon ni staff', preg_match('/`razon`|`staff`|\*/', implode("\n", array_merge($espia->sqls, $espia2->sqls))), 0);

// ── 2. Periodo con filas de 6, 29, 89 y 91 días ──────────────────────────────────────────────────
$por_periodo = function ($periodo) use ($db, $a_100, $a_101, $a_102, $a_103) {
    $r = opg_objetos_vh_consultar(espiar($db), array_merge(opg_objetos_vh_neutros(), array('periodo' => $periodo)), 0, false);
    $ids = array_map(function ($m) {
        return $m['audit_id'];
    }, $r['modelos']);
    sort($ids);
    return array_values(array_intersect($ids, array($a_100, $a_101, $a_102, $a_103)));
};
prueba('periodo 7: solo la de 6 días', $por_periodo('7'), array($a_100));
prueba('periodo 30: 6 y 29 días', $por_periodo('30'), array($a_100, $a_101));
prueba('periodo 90: 6, 29 y 89 días (no la de 91)', $por_periodo('90'), array($a_100, $a_101, $a_102));
prueba('periodo todo: las cuatro', $por_periodo('todo'), array($a_100, $a_101, $a_102, $a_103));
prueba('periodo: valor hostil no llega a SQL', preg_match('/INTERVAL \d+ DAY/', opg_objetos_vh_sql_periodo('7 DAY) OR 1=1 --')), 0);
prueba('periodo: solo enteros de la lista', array(opg_objetos_vh_sql_periodo('7'), opg_objetos_vh_sql_periodo('todo'), opg_objetos_vh_sql_periodo('999')),
    array(' AND `tiempo` >= DATE_SUB(NOW(), INTERVAL 7 DAY)', '', ''));

// ── 3. Consulta de renombres sin periodo ─────────────────────────────────────────────────────────
$espia = espiar($db);
$r = opg_objetos_vh_consultar($espia, array_merge(opg_objetos_vh_neutros(), array('periodo' => '7')), 0, false);
prueba('renombres: el de 200 días entra en el mapa aunque el periodo sea 7', isset($r['mapa']['por_antes']['ESP001']), true);
prueba('renombres: lee solo la cabecera', strpos(implode("\n", $espia->sqls), 'LEFT(`log`, 2000)') !== false, true);
$espia = espiar($db);
$r = opg_objetos_vh_consultar($espia, array_merge(opg_objetos_vh_neutros(), array('periodo' => 'todo')), 0, false);
prueba('periodo=todo: no ejecuta la consulta de renombres', strpos(implode("\n", $espia->sqls), 'LEFT(`log`, 2000)'), false);
prueba('periodo=todo: el mapa sale de los registros leídos', isset($r['mapa']['por_antes']['ESP001']), true);

// ── 4. Tope de candidatos ────────────────────────────────────────────────────────────────────────
$antes_filas = (int) una('SELECT COUNT(*) AS n FROM `mybb_op_audit_consola_mod`')['n'];
$relleno = array();
for ($i = 0; $i < 5003; $i++) {
    $relleno[] = "(NOW(), '1', 'x', 'r', '[CAMBIO_OBJETO] {\"v\":2}')";
}
sql('INSERT INTO `mybb_op_audit_consola_mod` (`tiempo`, `staff`, `username`, `razon`, `log`) VALUES ' . implode(',', $relleno));
$espia = espiar($db);
$r = opg_objetos_vh_consultar($espia, opg_objetos_vh_neutros(), 0, false);
prueba('tope: se piden 5.001 filas como máximo', strpos($espia->sqls[0], 'LIMIT 5001') !== false, true);
prueba('tope: se alcanza', $r['tope'], true);
$v = visita(array(), 0, false);
prueba('tope: sin aviso para el público', strpos($v['html'], 'caben en una consulta'), false);
$v = visita(array(), 1, true);
prueba('tope: aviso para el staff', strpos($v['html'], 'Hay más cambios de los que caben en una consulta; acota el periodo') !== false, true);
sql("DELETE FROM `mybb_op_audit_consola_mod` WHERE `log` = '[CAMBIO_OBJETO] {\"v\":2}'");
$v = visita(array(), 1, true);
prueba('tope: sin aviso cuando no se alcanza', strpos($v['html'], 'caben en una consulta'), false);

// ── 5. Página completa: visitante ────────────────────────────────────────────────────────────────
$vis = visita(array(), 0, false);
$h = $vis['html'];
$esperado = array($a_100, $a_101, $a_102, $b_upd, $c_alta, $c_upd, $e_upd);
rsort($esperado);
prueba('visitante: entradas del periodo (sin las reservadas), la más reciente primero', entradas_html($h), $esperado);
prueba('visitante: la entrada solo reservada no existe', strpos($h, 'id="cambio-' . $d_upd), false);
prueba('visitante: la entrada del objeto invisible sí (transparencia total)', strpos($h, 'id="cambio-' . $e_upd . '"') !== false, true);
foreach (array('FUSIONCENTINELA', 'RAZONCENTINELA', 'Engastes', 'Tipo de fusión', '>999<', 'UIDCENTINELA', 'Solo staff', 'Editar (staff)', 'javascript:', 'razon') as $c) {
    prueba("visitante: el HTML no contiene {$c}", strpos($h, $c), false);
}
prueba('visitante: nombres de personaje sin UID ni enlace', array(strpos($h, 'Zoro Roronoa') !== false, strpos($h, 'Sanji Vinsmoke') !== false, strpos($h, 'Personaje desconocido') !== false,
    preg_match('/>(352|1044)</', $h)), array(true, true, true, 0));
prueba('visitante: texto de usuario sin interpretar ni sin escapar', array(strpos($h, 'Poción {$mybb-&gt;user[&#039;uid&#039;]} ${x} &quot;&lt;/script&gt;') !== false, strpos($h, '"</script>')), array(true, false));
prueba('visitante: sin sesión no hay campo personal', strpos($h, 'ho-alcance'), false);
preg_match('/<select id="ho-campo"[^>]*>(.*?)<\/select>/s', $h, $mc);
prueba('visitante: ocho grupos de campo más "Cualquier campo"', array(substr_count($mc[1], '<option'), strpos($mc[1], 'reservado')), array(9, false));
prueba('visitante: chips con recuentos y sin enlace al vacío', array(strpos($h, 'Todos <span class="ho-chip-accion__n">7</span>') !== false, strpos($h, 'ho-chip-accion--vacia" aria-disabled="true"') !== false), array(true, true));
prueba('visitante: resumen', strpos($h, '<p class="ct-total">7 cambios en los últimos 90 días</p>') !== false, true);
prueba('visitante: sin aviso de registros antiguos', strpos($h, 'no se guardaba qué cambiaba'), false);
prueba('visitante: cabecera con el texto de las copias', strpos($h, 'conservan los valores con los que se fabricaron.') !== false, true);
prueba('visitante: formulario con accion oculta', strpos($h, '<input type="hidden" name="accion" value="todas">') !== false, true);
prueba('visitante: avanzados cerrados', preg_match('/<details class="ct-filtros-avanzados">/', $h), 1);
prueba('visitante: consultas por visita (máximo 7)', $vis['n'] <= 7, true);
prueba('visitante: sin inventario', strpos(implode("\n", $vis['sqls']), 'mybb_op_inventario'), false);
prueba('visitante: ninguna consulta pide razon ni staff', preg_match('/`razon`|`staff`/', implode("\n", $vis['sqls'])), 0);
echo "INFO consultas visitante (periodo 90): {$vis['n']}\n";

// ── 6. Página completa: staff ────────────────────────────────────────────────────────────────────
$sta = visita(array(), 1, true);
$hs = $sta['html'];
prueba('staff: ve la entrada reservada con su motivo', array(strpos($hs, 'id="cambio-' . $d_upd . '"') !== false, strpos($hs, 'FUSIONCENTINELA') !== false, strpos($hs, 'Solo lo ve el staff') !== false), array(true, true, true));
prueba('staff: nunca la razón ni el UID del staff', array(strpos($hs, 'RAZONCENTINELA'), strpos($hs, '>999<')), array(false, false));
preg_match('/<select id="ho-campo"[^>]*>(.*?)<\/select>/s', $hs, $mcs);
prueba('staff: nueve grupos de campo más "Cualquier campo"', array(substr_count($mcs[1], '<option'), strpos($mcs[1], 'value="reservado"') !== false), array(10, true));
prueba('staff: enlace de edición', strpos($hs, '/op/staff/objetos_modificar.php?objeto_id=') !== false, true);
echo "INFO consultas staff (periodo 90): {$sta['n']}\n";

// ── 7. Con sesión: mis objetos ───────────────────────────────────────────────────────────────────
$ses = visita(array(), 77, false);
prueba('sesión: campo personal y marca "Lo tienes"', array(strpos($ses['html'], 'id="ho-alcance"') !== false, strpos($ses['html'], 'Lo tienes') !== false), array(true, true));
prueba('sesión: consulta el inventario', strpos(implode("\n", $ses['sqls']), 'FROM `mybb_op_inventario`') !== false, true);
prueba('sesión: inventario con cantidad 0 no cuenta', strpos($ses['html'], 'id="cambio-' . $d_upd), false);
$mios = visita(array('alcance' => 'mios'), 77, false);
prueba('mis objetos: solo las del objeto que tiene', entradas_html($mios['html']), array($a_102, $a_101, $a_100));
prueba('mis objetos: filtro activo y resumen', array(strpos($mios['html'], 'aria-label="Quitar filtro: Mis objetos"') !== false, strpos($mios['html'], 'Mostrando 1 a 3 de 3 cambios · 7 cambios en los últimos 90 días') !== false), array(true, true));
$sin = visita(array('alcance' => 'mios'), 0, false);
prueba('mis objetos sin sesión: nota de inicio de sesión y todo el historial', array(strpos($sin['html'], 'Inicia sesión</a> para ver los cambios de tus objetos.') !== false, count(entradas_html($sin['html']))), array(true, 7));
$nada = visita(array('alcance' => 'mios', 'q' => 'zzzz'), 77, false);
prueba('mis objetos sin coincidencias', strpos($nada['html'], 'Ninguno de tus objetos cambió en este periodo.') !== false, true);
echo "INFO consultas con sesión (periodo 90): {$ses['n']}\n";
prueba('sesión: máximo 7 consultas', $ses['n'] <= 7 && $mios['n'] <= 7, true);

// ── 8. Parámetros manipulados ────────────────────────────────────────────────────────────────────
foreach (array(array('categoria', "Armas' OR 1=1"), array('periodo', '999'), array('tier', 'abc'), array('campo', 'reservado'), array('accion', "x'; DROP TABLE mybb_op_objetos; --")) as $par) {
    $x = visita(array($par[0] => $par[1]), 0, false);
    prueba("manipulado {$par[0]}: nota y neutro", array(strpos($x['html'], 'Algún filtro de la dirección no era válido y se ha restablecido.') !== false, count(entradas_html($x['html']))), array(true, 7));
}
prueba('la tabla de objetos sigue existiendo', (int) una('SELECT COUNT(*) AS n FROM `mybb_op_objetos`')['n'] > 0, true);
$x = visita(array('subcategoria' => 'Inventada'), 0, false);
prueba('subcategoría inexistente: estado vacío sin nota', array(strpos($x['html'], 'Sin cambios encontrados.') !== false, strpos($x['html'], 'no era válido')), array(true, false));
$x = visita(array('categoria' => 'Consumibles'), 0, false);
prueba('categoría: filtra', entradas_html($x['html']), array($c_upd, $c_alta));
$x = visita(array('tier' => '1', 'accion' => 'creado'), 0, false);
prueba('tier y acción', entradas_html($x['html']), array($c_alta));
$x = visita(array('campo' => 'precio'), 0, false);
prueba('campo precio', entradas_html($x['html']), array($c_alta, $a_101));
$x = visita(array('autor' => 'Gretta', 'periodo' => '7'), 0, false);
prueba('autor y periodo', entradas_html($x['html']), array($e_upd, $c_upd, $c_alta, $b_upd, $a_100));
$x = visita(array('orden' => 'antiguos'), 0, false);
$esperado = array($a_100, $a_101, $a_102, $b_upd, $c_alta, $c_upd, $e_upd);
sort($esperado);
prueba('orden antiguos', entradas_html($x['html']), $esperado);

// ── 9. Búsqueda: alias, nombres de personaje ─────────────────────────────────────────────────────
$x = visita(array('q' => 'ESP001', 'periodo' => '7'), 0, false);
prueba('buscar el id anterior (renombre fuera del periodo) encuentra el historial del objeto', entradas_html($x['html']), array($b_upd));
$x = visita(array('q' => 'sanji'), 0, false);
prueba('buscar por nombre de personaje de crafteo_usuarios', entradas_html($x['html']), array($c_upd));
prueba('buscar por nombre: una sola consulta de nombres', $x['n'] <= 7 && substr_count(implode("\n", $x['sqls']), 'mybb_op_fichas') === 1, true);
$x = visita(array('q' => '1044'), 0, false);
prueba('buscar por UID no encuentra nada', entradas_html($x['html']), array());
$x = visita(array('q' => 'poción'), 0, false);
prueba('buscar por nombre del objeto (con tilde)', entradas_html($x['html']), array($c_upd, $c_alta));

// ── 10. Antiguos y periodo todo ──────────────────────────────────────────────────────────────────
$t = visita(array('periodo' => 'todo'), 0, false);
$ids_t = entradas_html($t['html']);
prueba('todo: incluye antiguos y renombre, sin la retirada antigua (solo staff)', array(in_array($ant_mod, $ids_t, true), in_array($ant_alta, $ids_t, true), in_array($ant_ret, $ids_t, true), in_array($b_ren, $ids_t, true)),
    array(true, true, false, true));
prueba('todo: aviso único de antiguos con fecha', substr_count($t['html'], 'Antes del 10/12/2026 no se guardaba qué cambiaba en cada objeto.'), 1);
prueba('todo: resumen', strpos($t['html'], '11 cambios en todo el historial') !== false, true);
prueba('todo: chip Registros antiguos', strpos($t['html'], 'Registros antiguos <span class="ho-chip-accion__n">2</span>') !== false, true);
$ts = visita(array('periodo' => 'todo'), 1, true);
prueba('todo: el staff ve la retirada antigua', in_array($ant_ret, entradas_html($ts['html']), true), true);
$x = visita(array('formato' => 'legacy', 'periodo' => 'todo'), 0, false);
prueba('formato legacy', entradas_html($x['html']), array($ant_alta, $ant_mod));
$x = visita(array('accion' => 'renombrado', 'periodo' => 'todo'), 0, false);
prueba('acción renombrado', entradas_html($x['html']), array($b_ren));
echo "INFO consultas periodo todo: {$t['n']}; staff: {$ts['n']}\n";

// ── 11. cambio=N ─────────────────────────────────────────────────────────────────────────────────
$x = visita(array('cambio' => (string) $a_103), 0, false);
prueba('cambio: una entrada fuera del periodo habitual', array(entradas_html($x['html']), strpos($x['html'], '<nav class="ho-chips"'), strpos($x['html'], '<nav class="ct-paginacion"'), strpos($x['html'], 'class="ct-filtros-activos"')), array(array($a_103), false, false, false));
$x = visita(array('cambio' => (string) $d_upd), 0, false);
prueba('cambio oculto: mismo estado que uno inexistente', $x['html'] === visita(array('cambio' => '99999999'), 0, false)['html'], true);
prueba('cambio oculto: sin la entrada ni chips', array(strpos($x['html'], 'Sin cambios encontrados.') !== false, strpos($x['html'], 'id="cambio-' . $d_upd), strpos($x['html'], '<nav class="ho-chips"')), array(true, false, false));
$x = visita(array('cambio' => (string) $d_upd), 1, true);
prueba('cambio de staff: visible', entradas_html($x['html']), array($d_upd));
$x = visita(array('cambio' => (string) $pendiente), 1, true);
prueba('cambio pendiente: no existe ni para el staff', entradas_html($x['html']), array());

// ── 12. Paginación ───────────────────────────────────────────────────────────────────────────────
$lote = array();
$base_f = $A;
for ($i = 0; $i < 60; $i++) {
    $payload = opg_objetos_cambio_construir($base_f, array_merge($base_f, array('espacios' => 10 + $i)), array('origen' => 'objetos_modificar', 'autor' => 'Lote'));
    $lote[] = "(DATE_SUB(NOW(), INTERVAL " . (int) ($i % 3) . " HOUR), '1', 'Lote', 'r', '" . $db->escape_string(opg_objetos_cambio_serializar($payload)) . "')";
}
sql('INSERT INTO `mybb_op_audit_consola_mod` (`tiempo`, `staff`, `username`, `razon`, `log`) VALUES ' . implode(',', $lote));
$p1 = visita(array('autor' => 'Lote'), 0, false);
prueba('paginación: 25 por página y resumen', array(count(entradas_html($p1['html'])), strpos($p1['html'], 'Mostrando 1 a 25 de 60 cambios') !== false, strpos($p1['html'], '<span>Página 1 de 3</span>') !== false), array(25, true, true));
prueba('paginación: el enlace conserva el filtro', strpos($p1['html'], 'rel="next" href="/op/historial_objetos.php?autor=Lote&amp;pagina=2"') !== false, true);
$p3 = visita(array('autor' => 'Lote', 'pagina' => '3'), 0, false);
prueba('paginación: última página', array(count(entradas_html($p3['html'])), strpos($p3['html'], 'Mostrando 51 a 60') !== false), array(10, true));
$p9 = visita(array('autor' => 'Lote', 'pagina' => '999'), 0, false);
prueba('paginación: página 999 se limita', strpos($p9['html'], '<span>Página 3 de 3</span>') !== false, true);
prueba('paginación: sin enlace "siguiente" en la última', strpos($p9['html'], 'rel="next"'), false);
prueba('paginación: los ids no se repiten y el día agrupa', array(count(array_unique(entradas_html($p1['html']))), strpos($p1['html'], '<h2 class="ct-grupo-fecha"><span>Hoy</span></h2>') !== false), array(25, true));

// ── 13. Error de lectura ─────────────────────────────────────────────────────────────────────────
foreach (array('registros nuevos' => '/LIKE \'\[CAMBIO/', 'antiguos' => '/Nuevo objeto creado/', 'renombres' => '/LEFT\(`log`, 2000\)/',
    'inventario' => '/mybb_op_inventario/', 'catálogo' => '/FROM `mybb_op_objetos` WHERE/', 'fichas' => '/mybb_op_fichas/') as $que => $patron) {
    $espia = espiar($db);
    $espia->fallar = $patron;
    $r = opg_objetos_vh_construir($espia, array('autor' => 'Gretta', 'periodo' => '7'), array('uid' => 77, 'es_staff' => false), time());
    $html = pintar($r['vars']);
    prueba("error en {$que}: estado de error sin datos", array($r['error'], strpos($html, 'role="alert">No se pudo cargar el historial. Inténtalo de nuevo en unos minutos.</p>') !== false,
        strpos($html, 'id="cambio-'), strpos($html, 'class="ct-total"'), strpos($html, '<nav class="ct-paginacion"'), strpos($html, '<nav class="ho-chips"')), array(true, true, false, false, false, false));
}

// ── 14. Plantilla ────────────────────────────────────────────────────────────────────────────────
$plantilla = file_get_contents(MYBB_ROOT . 'templates/One_Piece_Gaiden_Templates/op_historial_objetos.html');
$estilo = substr($plantilla, strpos($plantilla, '<style>'), strpos($plantilla, '</style>') - strpos($plantilla, '<style>'));
preg_match_all('/#[0-9a-fA-F]{3,6}\b/', $estilo, $hex);
prueba('plantilla: solo #fff como hexadecimal', array_values(array_unique($hex[0])), array('#fff'));
prueba('plantilla: tres @media (900, 700 y 420) al final', array(substr_count($estilo, '@media'), preg_match('/@media \(max-width: 900px\).*@media \(max-width: 700px\).*@media \(max-width: 420px\)[^@]*$/s', $estilo)), array(3, 1));
prueba('plantilla: sin prefers-color-scheme, Font Awesome ni JSON incrustado', array(strpos($plantilla, 'prefers-color-scheme'), strpos($plantilla, 'font-awesome'), strpos($plantilla, 'JSON.parse'), strpos($plantilla, '<link')), array(false, false, false, false));
prueba('plantilla: sin $ salvo las variables de plantilla', strpos(preg_replace('/\{\$[a-z_]+\}/', '', $plantilla), '$'), false);
prueba('plantilla: sin style en línea', strpos(substr($plantilla, strpos($plantilla, '</style>')), ' style="'), false);
prueba('plantilla: solo literales de color permitidos', preg_match_all('/rgba\((?!0,0,0,\.(14|2|22|28|3|35)\))/', $estilo), 0);
prueba('plantilla: foco visible y objetivo táctil', array(strpos($estilo, 'box-shadow: var(--opg-foco)') !== false, substr_count($estilo, 'min-height: 44px') >= 8), array(true, true));
prueba('plantilla: ninguna clase del HTML de #49 se queda sin CSS', array_values(array_filter(array('ho-ficha__stats', 'ho-col-ahora', 'ho-col-valor', 'ho-estado-tras', 'ho-consecuencias__personal', 'ho-miniatura--retirada', 'ho-nota--copia',
    'ho-nota--staff', 'ho-chip--cambio-staff', 'ho-chip--negro', 'ho-entrada--solo-staff', 'ho-tabla__etiqueta', 'ho-abreviado', 'ho-delta', 'ho-nombres', 'ho-renombre__ids', 'ho-despublicado', 'ho-retirada', 'ct-comparacion', 'ct-nota-historica',
    'ho-chip-accion--vacia', 'ho-chip-accion--activa', 'ho-insignia--despublicado', 'ho-insignia--publicado', 'ho-miniatura--grande'), function ($c) use ($estilo) {
    return strpos($estilo, '.' . $c) === false;
})), array());

// ── 15. EXPLAIN con volumen de producción ────────────────────────────────────────────────────────
sql("INSERT INTO `mybb_op_audit_consola_mod` (`tiempo`, `staff`, `username`, `razon`, `log`)
     SELECT NOW(), '1', 'mod', 'x', CONCAT('Baneo de usuario ', id) FROM `mybb_op_audit_consola_mod` LIMIT 100");
for ($i = 0; $i < 8; $i++) {
    sql("INSERT INTO `mybb_op_audit_consola_mod` (`tiempo`, `staff`, `username`, `razon`, `log`)
         SELECT NOW(), '1', 'mod', 'x', CONCAT('Otra accion de moderacion ', id, ' ', RAND()) FROM `mybb_op_audit_consola_mod` WHERE `log` NOT LIKE '[CAMBIO\\_OBJETO]%' LIMIT 5000");
}
sql('ANALYZE TABLE `mybb_op_audit_consola_mod`');
$total_audit = (int) una('SELECT COUNT(*) AS n FROM `mybb_op_audit_consola_mod`')['n'];
echo "INFO filas de auditoría para EXPLAIN: {$total_audit}\n";
function explicar($sql)
{
    $f = una('EXPLAIN ' . $sql);
    return $f ? array('type' => $f['type'], 'key' => $f['key'], 'rows' => $f['rows']) : null;
}
$espia = espiar($db);
opg_objetos_vh_consultar($espia, opg_objetos_vh_neutros(), 77, false);
$consultas = $espia->sqls;
$q1 = $consultas[0];
$q2 = $consultas[2];
prueba('explain: la consulta 1 es la de registros nuevos y la 3 la de renombres', array(strpos($q1, "`log` LIKE '[CAMBIO\\\\_OBJETO] %'") !== false, strpos($q2, 'LEFT(`log`, 2000)') !== false), array(true, true));
$sin_q1 = explicar($q1);
$sin_q1b = explicar($consultas[1]);
$sin_q2 = explicar($q2);
echo 'INFO EXPLAIN sin índices: Q1 ' . json_encode($sin_q1) . ' | Q1b antiguos ' . json_encode($sin_q1b) . ' | Q2 ' . json_encode($sin_q2) . "\n";
prueba('explain sin índices: recorre la tabla (ALL o index por clave primaria)', array(in_array($sin_q1['type'], array('ALL', 'index'), true), $sin_q1['key'] !== 'idx_hobj_log_tiempo'), array(true, true));
$antes_idx = entradas_html(visita(array('autor' => 'Gretta'), 0, false)['html']);
ejecutar_script($db, file_get_contents(MYBB_ROOT . 'docs/214_historial_objetos_indices.sql'));
sql('ANALYZE TABLE `mybb_op_audit_consola_mod`');
$con_q1 = explicar($q1);
$con_q1b = explicar($consultas[1]);
$con_q2 = explicar($q2);
echo 'INFO EXPLAIN con la migración de #48: Q1 ' . json_encode($con_q1) . ' | Q1b antiguos ' . json_encode($con_q1b) . ' | Q2 ' . json_encode($con_q2) . "\n";
prueba('explain con índice: Q1 es un rango sobre idx_hobj_log_tiempo', array($con_q1['type'], $con_q1['key']), array('range', 'idx_hobj_log_tiempo'));
prueba('explain con índice: Q2 usa idx_hobj_log_tiempo', $con_q2['key'], 'idx_hobj_log_tiempo');
prueba('explain con índice: los antiguos también son un rango', array($con_q1b['type'], $con_q1b['key']), array('range', 'idx_hobj_log_tiempo'));
prueba('explain: con el índice Q1 lee muchas menos filas que sin él', (int) $con_q1['rows'] < (int) $sin_q1['rows'] / 10, true);
$q3 = null;
foreach ($consultas as $s) {
    if (strpos($s, 'FROM `mybb_op_objetos` WHERE') !== false) {
        $q3 = $s;
    }
}
echo 'INFO EXPLAIN Q3 (catálogo con idx_objeto_id): ' . json_encode(explicar($q3)) . "\n";
// Con índice, la página sigue dando lo mismo.
$otra = visita(array('autor' => 'Gretta'), 0, false);
prueba('con el índice la página no cambia', entradas_html($otra['html']), $antes_idx);

// Limpieza: la base es propia de esta prueba.
foreach (array('mybb_op_objetos', 'mybb_op_audit_consola_mod', 'mybb_op_inventario', 'mybb_op_fichas') as $t) {
    $db->query("DROP TABLE IF EXISTS `$t`", 1);
}
resumen();
