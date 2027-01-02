<?php
/**
 * Pruebas de la ficha bajo demanda (#63) sin base de datos (doble de $db): validación del id (400), 404 genérico
 * (inexistente, excluidos, custom, categoría no permitida), 405, cabeceras, visibilidad por visor, marcas personales,
 * kits y nombres, número de consultas, SQL (columnas explícitas, condición compartida con Q3) y no fuga.
 */
define('IN_MYBB', 1);
require __DIR__ . '/../../inc/plugins/lib/objetos_catalogo_vista.php';

$fallos = 0;
$total = 0;
function p($nombre, $actual, $esperado)
{
    global $fallos, $total;
    $total++;
    if ($actual !== $esperado) {
        $fallos++;
        echo "FALLO {$nombre}: " . var_export($actual, true) . ' != ' . var_export($esperado, true) . "\n";
    }
}
function t($nombre, $cond)
{
    p($nombre, (bool) $cond, true);
}
function tiene($nombre, $html, $aguja)
{
    t($nombre . ' (contiene ' . $aguja . ')', strpos($html, $aguja) !== false);
}
function no_tiene($nombre, $html, $aguja)
{
    t($nombre . ' (no contiene ' . $aguja . ')', stripos($html, $aguja) === false);
}
set_error_handler(function ($n, $m) {
    echo "AVISO PHP: {$m}\n";
    exit(1);
});

/** Doble de $db: interpreta solo las consultas de la ficha y devuelve únicamente las columnas pedidas. */
class DbFicha
{
    public $objetos = array();
    public $inventario = array();
    public $fichas = array();
    public $sqls = array();
    public $fallar = null;
    public $todo = false; // entrega también columnas no pedidas (para probar que el HTML no las pinta)

    private function conjunto($filas)
    {
        $r = new stdClass();
        $r->filas = array_values($filas);
        return $r;
    }
    private function columnas($sql, $fila)
    {
        if ($this->todo) {
            return $fila;
        }
        preg_match('/^SELECT (?:DISTINCT )?(.*?) FROM /s', $sql, $m);
        $cols = array();
        foreach (explode(',', $m[1]) as $c) {
            $c = trim(str_replace('`', '', $c));
            if (array_key_exists($c, $fila)) {
                $cols[$c] = $fila[$c];
            }
        }
        return $cols;
    }
    public function query($sql, $hide = 0)
    {
        $this->sqls[] = $sql;
        if ($this->fallar !== null && preg_match($this->fallar, $sql)) {
            return false;
        }
        if (preg_match('/FROM `mybb_op_objetos` WHERE `id` = (\d+) AND /', $sql, $m)) {
            $out = array();
            foreach ($this->objetos as $o) {
                if ((int) $o['id'] === (int) $m[1] && opg_oc_en_catalogo($o)) {
                    $out[] = $this->columnas($sql, $o);
                }
            }
            return $this->conjunto($out);
        }
        if (strpos($sql, 'SELECT DISTINCT `subcategoria`, `tier`') === 0) {
            $out = array();
            foreach ($this->objetos as $o) {
                if (opg_oc_en_catalogo($o) && $o['categoria'] === 'Materiales' && (int) $o['tier'] > 0) {
                    $out[] = $this->columnas($sql, $o);
                }
            }
            return $this->conjunto($out);
        }
        if (strpos($sql, 'SELECT `id`, `objeto_id`, `custom` FROM `mybb_op_objetos`') === 0) {
            preg_match('/`objeto_id` IN \((.*?)\) AND/', $sql, $m);
            $ids = array();
            foreach (explode(',', $m[1]) as $x) {
                $ids[strtoupper(trim($x, "'"))] = true;
            }
            $out = array();
            foreach ($this->objetos as $o) {
                if (isset($ids[strtoupper($o['objeto_id'])]) && opg_oc_en_catalogo($o)) {
                    $out[] = $this->columnas($sql, $o);
                }
            }
            return $this->conjunto($out);
        }
        if (strpos($sql, 'FROM `mybb_op_inventario`') !== false) {
            return $this->conjunto($this->inventario);
        }
        if (strpos($sql, 'mybb_op_audit_consola_mod') !== false) {
            return $this->conjunto(array());
        }
        if (strpos($sql, 'FROM `mybb_op_fichas`') !== false) {
            preg_match('/IN \(([0-9,]*)\)/', $sql, $m);
            $ids = array_flip(array_filter(explode(',', $m[1]), 'strlen'));
            $out = array();
            foreach ($this->fichas as $fid => $nombre) {
                if (isset($ids[(string) $fid])) {
                    $out[] = array('fid' => $fid, 'nombre' => $nombre);
                }
            }
            return $this->conjunto($out);
        }
        fwrite(STDERR, "Consulta no esperada: $sql\n");
        exit(3);
    }
    public function fetch_array($q)
    {
        return array_shift($q->filas);
    }
    public function escape_string($s)
    {
        return addslashes((string) $s);
    }
    public function escape_string_like($s)
    {
        return addslashes(str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string) $s));
    }
}

/** Fila de mybb_op_objetos (catálogo y detalle juntos). */
function obj($extra = array())
{
    static $n = 0;
    $n++;
    return array_merge(array('id' => (string) $n, 'objeto_id' => 'X' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'nombre' => 'Objeto ' . $n,
        'categoria' => 'Armas', 'subcategoria' => 'Espadas', 'tier' => '1', 'imagen_id' => '2', 'imagen_avatar' => '', 'imagen' => '',
        'berries' => '1500', 'exclusivo' => '0', 'invisible' => '0', 'negro' => '0', 'negro_berries' => '9999999', 'oficio' => '', 'nivel' => '0',
        'comerciable' => '0', 'crafteo_usuarios' => '', 'berriesCrafteo' => '0', 'tiempo_creacion' => '0', 'desbloquear' => '0',
        'fecha_creacion' => '2024-01-01 00:00:00', 'custom' => '0',
        'descripcion' => 'Descripción ' . $n, 'efecto' => 'Efecto de prueba', 'dano' => '10', 'bloqueo' => '', 'alcance' => '', 'escalado' => '',
        'requisitos' => '', 'espacios' => '1', 'cantidadMaxima' => '1', 'editable' => '0', 'fusion_tipo' => 'FUSIONCENTINELA', 'engastes' => '7'), $extra);
}

$hostil = '{$mybb} ${x} <script>alert(1)</script> "comillas" \'simples\' `tilde`';
$db = new DbFicha();
$db->objetos = array(
    obj(array('id' => '1', 'objeto_id' => 'ESP001', 'nombre' => 'Espada normal', 'imagen_id' => '3', 'imagen_avatar' => 'https://i.imgur.com/a.png')),
    obj(array('id' => '2', 'objeto_id' => 'HOS001', 'nombre' => $hostil, 'descripcion' => $hostil, 'efecto' => $hostil, 'subcategoria' => $hostil)),
    obj(array('id' => '3', 'objeto_id' => 'FAB001', 'nombre' => 'Fabricable', 'exclusivo' => '1', 'oficio' => 'Herrero', 'nivel' => '2',
        'berriesCrafteo' => '300', 'tiempo_creacion' => '4', 'crafteo_usuarios' => '9990777,352', 'categoria' => 'Armas')),
    obj(array('id' => '4', 'objeto_id' => '15-CREA-1', 'nombre' => 'Creación única', 'exclusivo' => '1')),
    obj(array('id' => '5', 'objeto_id' => 'CFF010Z', 'nombre' => 'EXCLUIDOLLST')),
    obj(array('id' => '6', 'objeto_id' => 'NEKA', 'nombre' => 'EXCLUIDONEKA')),
    obj(array('id' => '7', 'objeto_id' => 'CFF010X', 'nombre' => 'EXCLUIDOCFF')),
    obj(array('id' => '8', 'objeto_id' => 'TRA001', 'nombre' => 'EXCLUIDOTRANSPORTE', 'categoria' => 'Transportes')),
    obj(array('id' => '9', 'objeto_id' => 'ESP001-77-1', 'nombre' => 'EXCLUIDACOPIA', 'custom' => '1')),
    obj(array('id' => '10', 'objeto_id' => 'SINVIA', 'nombre' => 'Sin vía', 'exclusivo' => '1')),
    obj(array('id' => '11', 'objeto_id' => 'KIT001', 'nombre' => 'Kit de herrería', 'categoria' => 'Materiales', 'subcategoria' => 'Herrero', 'tier' => '3', 'exclusivo' => '1')),
    obj(array('id' => '12', 'objeto_id' => 'MARC001', 'nombre' => 'Solo marcador', 'exclusivo' => '1', 'negro' => '1', 'negro_berries' => '5000')),
    obj(array('id' => '13', 'objeto_id' => 'COC001', 'nombre' => 'Fabricable sin kit', 'exclusivo' => '1', 'oficio' => 'Cocinero', 'nivel' => '1', 'berriesCrafteo' => '10')),
);
$db->fichas = array(9990777 => 'Maestro Herrero');

$GET = array('metodo' => 'GET');

// ── Validación del id ─────────────────────────────────────────────────────────────────────────────
foreach (array('1' => 1, '123456789' => 123456789, '000000001' => 1) as $v => $esperado) {
    p("id válido $v", opg_oc_id_ficha((string) $v), $esperado);
}
foreach (array('', '0', '00', '1234567890', '-1', '+1', '1.5', ' 1', '1 ', '1e3', '0x1', 'abc', '1;DROP', "1\n", array('1'), array(), null, 1, 1.0, true) as $i => $v) {
    p('id inválido #' . $i, opg_oc_id_ficha($v), null);
}

// ── 200 de un visitante ───────────────────────────────────────────────────────────────────────────
$db->sqls = array();
$r = opg_oc_construir_ficha($db, '1', $GET + array('uid' => 0));
p('200 visitante', $r['estado'], 200);
tiene('panel cabecera', $r['html'], '<header class="oc-panel__cabecera oc-panel__cabecera--');
tiene('nombre', $r['html'], 'Espada normal');
tiene('miniatura', $r['html'], 'https://i.imgur.com/a.png');
tiene('chip tier', $r['html'], 'Tier 1');
tiene('ficha', $r['html'], 'class="oc-ficha"');
tiene('cómo conseguirlo', $r['html'], 'Cómo conseguirlo');
tiene('Ver historial', $r['html'], 'Ver historial');
no_tiene('sin Editar', $r['html'], 'Editar');
no_tiene('sin fusion', $r['html'], 'FUSIONCENTINELA');
no_tiene('sin mercado negro', $r['html'], 'mercado negro');
no_tiene('sin marcas de sesión', $r['html'], 'Lo tienes');
p('visitante: una consulta', $r['consultas'], 1);
p('SQL del visitante', count($db->sqls), 1);
no_tiene('SQL sin SELECT *', $db->sqls[0], 'SELECT *');
no_tiene('SQL visitante sin fusion_tipo', $db->sqls[0], 'fusion_tipo');
no_tiene('SQL visitante sin engastes', $db->sqls[0], 'engastes');
tiene('SQL con el id entero', $db->sqls[0], '`id` = 1 AND ');
no_tiene('sin wrapper de página', $r['html'], '<html');
// La cabecera del panel es nueva y la ficha es la de siempre.
t('el panel termina con una ficha (cabecera + opg_oc_html_ficha)', strpos($r['html'], '<div class="oc-ficha">') > strpos($r['html'], '</header>'));

// ── Cabeceras ─────────────────────────────────────────────────────────────────────────────────────
$h = opg_oc_cabeceras_ficha(200);
p('cabeceras 200', $h, array('Content-Type: text/html; charset=utf-8', 'Cache-Control: private, no-store, max-age=0', 'Pragma: no-cache',
    'X-Content-Type-Options: nosniff', 'X-Robots-Tag: noindex'));
p('cabeceras de la respuesta', $r['cabeceras'], $h);
p('cabeceras 404 no se cachean', opg_oc_cabeceras_ficha(404), $h);
p('cabeceras 400 no se cachean', opg_oc_cabeceras_ficha(400), $h);
p('cabeceras 405 con Allow', opg_oc_cabeceras_ficha(405), array_merge($h, array('Allow: GET')));

// ── 400, 405 ──────────────────────────────────────────────────────────────────────────────────────
foreach (array('', '0', 'abc', '1234567890', array('1'), '-3', '1 OR 1=1') as $i => $v) {
    $db->sqls = array();
    $x = opg_oc_construir_ficha($db, $v, $GET);
    p('400 #' . $i, $x['estado'], 400);
    p('400 sin consultas #' . $i, count($db->sqls), 0);
}
foreach (array('POST', 'HEAD', 'PUT', 'DELETE', 'OPTIONS', 'post') as $m) {
    $db->sqls = array();
    $x = opg_oc_construir_ficha($db, '1', array('uid' => 5, 'metodo' => $m));
    p("405 $m", $x['estado'], 405);
    p("405 $m sin consultas", count($db->sqls), 0);
    tiene("405 $m Allow", implode("\n", $x['cabeceras']), 'Allow: GET');
}
p('GET en minúsculas se acepta', opg_oc_construir_ficha($db, '1', array('metodo' => 'get'))['estado'], 200);

// ── 404 genérico ──────────────────────────────────────────────────────────────────────────────────
$cuerpo404 = opg_oc_construir_ficha($db, '99999', $GET)['html'];
p('404 inexistente', opg_oc_construir_ficha($db, '99999', $GET)['estado'], 404);
foreach (array('CFF010Z' => '5', 'NEKA' => '6', 'CFF010X' => '7', 'Transportes' => '8', 'custom' => '9') as $nombre => $id) {
    $x = opg_oc_construir_ficha($db, $id, array('uid' => 5, 'es_staff' => true, 'metodo' => 'GET'));
    p("404 $nombre", $x['estado'], 404);
    p("404 $nombre mismo cuerpo", $x['html'], $cuerpo404);
    p("404 $nombre mismas cabeceras", $x['cabeceras'], opg_oc_cabeceras_ficha(404));
}
no_tiene('404 sin nombres', $cuerpo404, 'EXCLUIDO');

// ── Visibilidad por visor ─────────────────────────────────────────────────────────────────────────
$db->sqls = array();
$db->inventario = array();
$jugador = opg_oc_construir_ficha($db, '1', array('uid' => 77, 'es_staff' => false, 'metodo' => 'GET'));
no_tiene('jugador sin Editar', $jugador['html'], 'Editar');
no_tiene('jugador sin fusion', $jugador['html'], 'FUSIONCENTINELA');
foreach ($db->sqls as $s) {
    if (strpos($s, 'mybb_op_objetos') !== false) {
        no_tiene('SQL jugador sin fusion_tipo', $s, 'fusion_tipo');
    }
}
$db->todo = true;
$jugador2 = opg_oc_construir_ficha($db, '1', array('uid' => 77, 'es_staff' => false, 'metodo' => 'GET'));
no_tiene('aunque la base los entregue, jugador sin fusion', $jugador2['html'], 'FUSIONCENTINELA');
$visit2 = opg_oc_construir_ficha($db, '1', array('uid' => 0, 'es_staff' => true, 'metodo' => 'GET'));
no_tiene('es_staff sin sesión no cuenta', $visit2['html'], 'Editar');
no_tiene('es_staff sin sesión sin fusion', $visit2['html'], 'FUSIONCENTINELA');
$db->todo = false;
$db->sqls = array();
$staff = opg_oc_construir_ficha($db, '1', array('uid' => 5, 'es_staff' => true, 'metodo' => 'GET'));
tiene('staff con Editar', $staff['html'], 'Editar');
tiene('staff con reservado', $staff['html'], 'FUSIONCENTINELA');
tiene('SQL staff con fusion_tipo', $db->sqls[0], '`fusion_tipo`, `engastes`');

// ── Marcas personales ─────────────────────────────────────────────────────────────────────────────
$db->inventario = array(array('objeto_id' => 'ESP001', 'cantidad' => '3', 'id_objeto' => '1', 'custom' => '0', 'fecha_creacion' => '2024-01-01 00:00:00'));
$db->sqls = array();
$x = opg_oc_construir_ficha($db, '1', array('uid' => 77, 'metodo' => 'GET'));
tiene('Lo tienes', $x['html'], 'Lo tienes en tu inventario (3 copias)');
no_tiene('sin copia', $x['html'], 'Tienes una copia');
tiene('marca en la cabecera', substr($x['html'], 0, strpos($x['html'], '</header>')), 'Lo tienes');
p('inventario + ficha', $x['consultas'], 2);
// Copia propia del mismo objeto: sin consulta de bases.
$db->inventario = array(array('objeto_id' => 'ESP001-77-1', 'cantidad' => '1', 'id_objeto' => '9', 'custom' => '1', 'fecha_creacion' => '2024-02-01 00:00:00'));
$x = opg_oc_construir_ficha($db, '1', array('uid' => 77, 'metodo' => 'GET'));
tiene('Tienes una copia', $x['html'], 'Tienes una copia de este objeto');
no_tiene('no lo tienes', $x['html'], 'Lo tienes');
p('copia propia: 2 consultas', $x['consultas'], 2);
// Copia de otro objeto del catálogo: la copia no cuenta para este.
$db->inventario = array(array('objeto_id' => 'HOS001-77-1', 'cantidad' => '1', 'id_objeto' => '50', 'custom' => '1', 'fecha_creacion' => '2024-02-01 00:00:00'));
$x = opg_oc_construir_ficha($db, '1', array('uid' => 77, 'metodo' => 'GET'));
no_tiene('copia ajena no cuenta', $x['html'], 'Tienes una copia');
p('copia de otro objeto: 3 consultas (inventario, ficha y bases)', $x['consultas'], 3);
$x = opg_oc_construir_ficha($db, '2', array('uid' => 77, 'metodo' => 'GET'));
tiene('la copia cuenta en su base', $x['html'], 'Tienes una copia de este objeto');
// Copia cuya base ya no existe (renombrada): se pide Q2 y, sin renombre, no cuenta.
$db->inventario = array(array('objeto_id' => 'VIEJO-77-1', 'cantidad' => '1', 'id_objeto' => '51', 'custom' => '1', 'fecha_creacion' => '2024-02-01 00:00:00'));
$x = opg_oc_construir_ficha($db, '1', array('uid' => 77, 'metodo' => 'GET'));
p('base sin resolver: 4 consultas (con renombres)', $x['consultas'], 4);
$db->inventario = array();

// ── Hostil, fabricación, kits y nombres ───────────────────────────────────────────────────────────
$x = opg_oc_construir_ficha($db, '2', $GET);
p('hostil 200', $x['estado'], 200);
no_tiene('hostil sin script', $x['html'], '<script');
no_tiene('hostil sin comillas dobles sueltas', preg_replace('/="[^"]*"/', '', $x['html']), '"comillas"');
tiene('hostil escapado', $x['html'], '&lt;script&gt;');
tiene('hostil conserva {$mybb}', $x['html'], '{$mybb}');
// Evaluado como plantilla MyBB no se interpreta nada: el HTML no contiene PHP ejecutable por sí mismo.
$x = opg_oc_construir_ficha($db, '3', $GET);
$sql_fab = $db->sqls;
tiene('fabricación', $x['html'], 'Fabricación');
tiene('nombre de personaje', $x['html'], 'Maestro Herrero');
no_tiene('nunca el UID', $x['html'], '9990777');
tiene('kits de herrería', $x['html'], 'Kits de fabricación');
tiene('enlace a los kits', $x['html'], 'subcategoria=Herrero');
$x = opg_oc_construir_ficha($db, '13', $GET);
no_tiene('sin kit de ese oficio no hay nota', $x['html'], 'Kits de fabricación');
p('fabricable sin recetas: ficha + kits', $x['consultas'], 2);
$x = opg_oc_construir_ficha($db, '3', $GET);
p('fabricación exclusiva: ficha + nombres + kits', $x['consultas'], 3);
$x = opg_oc_construir_ficha($db, '11', $GET);
tiene('un kit', $x['html'], 'Kit de fabricación');
p('un kit no consulta kits', $x['consultas'], 1);
$x = opg_oc_construir_ficha($db, '4', $GET);
tiene('creación única', $x['html'], 'Creación única');
$x = opg_oc_construir_ficha($db, '10', $GET);
tiene('sin vía', $x['html'], 'Sin vía conocida');
$x = opg_oc_construir_ficha($db, '12', $GET);
no_tiene('solo negro: nada de negro', $x['html'], 'negro');
p('solo negro 200', $x['estado'], 200);

// ── Máximo de consultas: el peor caso ─────────────────────────────────────────────────────────────
$db->inventario = array(array('objeto_id' => 'VIEJO-77-1', 'cantidad' => '1', 'id_objeto' => '51', 'custom' => '1', 'fecha_creacion' => '2024-02-01 00:00:00'),
    array('objeto_id' => 'HOS001-77-1', 'cantidad' => '1', 'id_objeto' => '50', 'custom' => '1', 'fecha_creacion' => '2024-02-01 00:00:00'));
$db->sqls = array();
$x = opg_oc_construir_ficha($db, '3', array('uid' => 77, 'es_staff' => true, 'metodo' => 'GET'));
p('peor caso: seis consultas', $x['consultas'], 6);
p('peor caso: el contador coincide con el SQL', count($db->sqls), 6);
$db->inventario = array();

// ── Errores de lectura ────────────────────────────────────────────────────────────────────────────
foreach (array('/`id` = 1 AND/', '/mybb_op_inventario/', '/mybb_op_fichas/', '/DISTINCT/') as $patron) {
    $db->fallar = $patron;
    $db->inventario = array(array('objeto_id' => 'ESP001', 'cantidad' => '1', 'id_objeto' => '1', 'custom' => '0', 'fecha_creacion' => '2024-01-01 00:00:00'));
    $id = strpos($patron, 'fichas') !== false || strpos($patron, 'DISTINCT') !== false ? '3' : '1';
    $x = opg_oc_construir_ficha($db, $id, array('uid' => 77, 'metodo' => 'GET'));
    p("fallo $patron", $x['estado'], 500);
    no_tiene("fallo $patron sin datos", $x['html'], 'Espada');
    p("fallo $patron cabeceras", $x['cabeceras'], opg_oc_cabeceras_ficha(500));
}
$db->fallar = null;

// ── La condición del catálogo es la misma en Q3 y en la ficha ─────────────────────────────────────
$cond = opg_oc_sql_condicion_catalogo($db);
tiene('condición: custom', $cond, '`custom` = 0');
tiene('condición: categorías', $cond, "`categoria` IN ('");
no_tiene('condición: LLST001 ya no se excluye', $cond, 'LLST001');
tiene('condición: CFF010', $cond, 'CFF010');
no_tiene('condición: sin Transportes', $cond, 'Transportes');
tiene('Q3 usa la condición', opg_oc_sql_catalogo($db, ''), ' WHERE ' . $cond . ' ORDER BY ');
tiene('ficha usa la condición', opg_oc_sql_ficha($db, 5, false), ' AND ' . $cond . ' LIMIT 1');
tiene('kits usan la condición', opg_oc_sql_kits($db), $cond);
tiene('bases usan la condición', opg_oc_sql_bases($db, array("A'B")), $cond);
tiene('bases escapan', opg_oc_sql_bases($db, array("A'B")), "A\\'B");
p('ficha: id siempre entero', substr_count(opg_oc_sql_ficha($db, '12abc', false), '`id` = 12 AND'), 1);
no_tiene('ficha sin SELECT *', opg_oc_sql_ficha($db, 1, true), 'SELECT *');

// ── No fuga con datos hostiles en todos los visores ───────────────────────────────────────────────
$centinelas = array('FUSIONCENTINELA', '9990777', 'EXCLUIDOLLST', 'EXCLUIDONEKA', 'EXCLUIDOCFF', 'EXCLUIDOTRANSPORTE', 'EXCLUIDACOPIA', 'mercado negro');
$db->todo = true;
foreach (array(array('uid' => 0), array('uid' => 77), array('uid' => 0, 'es_staff' => true)) as $ses) {
    foreach (array('1', '2', '3', '4', '10', '11', '12', '13') as $id) {
        $x = opg_oc_construir_ficha($db, $id, $ses + array('metodo' => 'GET'));
        foreach ($centinelas as $c) {
            no_tiene("no fuga id $id uid {$ses['uid']} $c", $x['html'], $c);
        }
        no_tiene("sin etiqueta script id $id", $x['html'], '<script');
    }
}

if ($fallos > 0) {
    echo "FALLARON {$fallos} de {$total}\n";
    exit(1);
}
echo "OK ficha del catálogo ({$total} comprobaciones)\n";
