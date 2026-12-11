<?php
/**
 * Pruebas puras de los parámetros y la URL del catálogo de objetos (#54): validación, neutros, sesión, `q` seguro y
 * construcción de la URL. Sin base de datos.
 */
define('IN_MYBB', 1);
require __DIR__ . '/../../inc/plugins/lib/objetos_catalogo.php';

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
set_error_handler(function ($n, $m) {
    echo "AVISO PHP: {$m}\n";
    exit(1);
});

$n = opg_oc_neutros();
p('neutros', $n, array('q' => '', 'categoria' => '', 'subcategoria' => '', 'tier_min' => '', 'tier_max' => '', 'rareza' => '',
    'via' => '', 'origen' => '', 'oficio' => '', 'comerciable' => '', 'alcance' => 'todos', 'orden' => 'categoria', 'pagina' => 1, 'objeto' => ''));

// Entrada vacía
$r = opg_oc_leer_parametros(array());
p('vacio filtros', $r['filtros'], $n);
p('vacio invalido', $r['invalido'], false);
p('vacio sesion', $r['pide_sesion'], false);
$r = opg_oc_leer_parametros(null);
p('null filtros', $r['filtros'], $n);
$r = opg_oc_leer_parametros('basura');
p('cadena filtros', $r['filtros'], $n);

// Todo válido
$r = opg_oc_leer_parametros(array('q' => '  espada  ', 'categoria' => 'MATERIALES', 'subcategoria' => 'Partes', 'tier_min' => '2', 'tier_max' => '5',
    'rareza' => 'azul', 'via' => 'fabricacion', 'origen' => 'sin', 'oficio' => 'Herrero', 'comerciable' => 'si', 'alcance' => 'mios',
    'orden' => 'precio_desc', 'pagina' => '3', 'objeto' => 'PLC001'), true);
p('valido invalido', $r['invalido'], false);
p('valido filtros', $r['filtros'], array('q' => 'espada', 'categoria' => 'Materiales', 'subcategoria' => 'Partes', 'tier_min' => '2',
    'tier_max' => '5', 'rareza' => 'azul', 'via' => 'fabricacion', 'origen' => 'sin', 'oficio' => 'Herrero', 'comerciable' => 'si',
    'alcance' => 'mios', 'orden' => 'precio_desc', 'pagina' => 3, 'objeto' => 'PLC001'));

// Listas fijas: cada valor malo vuelve al neutro y marca invalido
foreach (array('rareza' => 'rojo', 'via' => 'regalo', 'origen' => 'x', 'comerciable' => 'quizas', 'orden' => 'random', 'categoria' => 'Transportes',
    'alcance' => 'todo', 'tier_min' => 'a', 'tier_max' => '-1', 'subcategoria' => "a\nb", 'oficio' => "a\x00b") as $k => $v) {
    $r = opg_oc_leer_parametros(array($k => $v), true);
    p("malo {$k} invalido", $r['invalido'], true);
    p("malo {$k} neutro", $r['filtros'][$k], $n[$k]);
}
// Mayúsculas en listas fijas: no se aceptan (solo la categoría es insensible)
$r = opg_oc_leer_parametros(array('rareza' => 'Azul'));
p('rareza mayuscula', $r['invalido'], true);
$r = opg_oc_leer_parametros(array('categoria' => 'armas'));
p('categoria minusculas', $r['filtros']['categoria'], 'Armas');
// Arrays y objetos
$r = opg_oc_leer_parametros(array('q' => array('x'), 'orden' => array('nombre')));
p('array invalido', $r['invalido'], true);
p('array q neutro', $r['filtros']['q'], '');
p('array orden neutro', $r['filtros']['orden'], 'categoria');
$r = opg_oc_leer_parametros(array('q' => new stdClass()));
p('objeto invalido', $r['invalido'], true);
// Un valor bueno y uno malo: el bueno se conserva
$r = opg_oc_leer_parametros(array('rareza' => 'verde', 'via' => 'zzz'));
p('mixto bueno', $r['filtros']['rareza'], 'verde');
p('mixto malo', $r['filtros']['via'], '');
p('mixto invalido', $r['invalido'], true);

// Alcance
$r = opg_oc_leer_parametros(array('alcance' => 'mios'), false);
p('mios sin sesion', $r['pide_sesion'], true);
p('mios sin sesion filtro', $r['filtros']['alcance'], 'todos');
p('mios sin sesion no invalido', $r['invalido'], false);
$r = opg_oc_leer_parametros(array('alcance' => 'mios'), true);
p('mios con sesion', $r['filtros']['alcance'], 'mios');
p('mios con sesion pide', $r['pide_sesion'], false);
$r = opg_oc_leer_parametros(array('alcance' => 'todos'), false);
p('todos sin sesion', array($r['filtros']['alcance'], $r['pide_sesion'], $r['invalido']), array('todos', false, false));

// Tier
$r = opg_oc_leer_parametros(array('tier_min' => '03'));
p('tier 03', $r['filtros']['tier_min'], '3');
$r = opg_oc_leer_parametros(array('tier_min' => '100'));
p('tier 3 digitos', array($r['invalido'], $r['filtros']['tier_min']), array(true, ''));
$r = opg_oc_leer_parametros(array('tier_min' => '5', 'tier_max' => '2'));
p('rango al reves', array($r['invalido'], $r['filtros']['tier_min'], $r['filtros']['tier_max']), array(true, '', ''));
$r = opg_oc_leer_parametros(array('tier_min' => '4', 'tier_max' => '4'));
p('rango igual', array($r['invalido'], $r['filtros']['tier_min'], $r['filtros']['tier_max']), array(false, '4', '4'));
$r = opg_oc_leer_parametros(array('tier_max' => '0'));
p('tier_max 0', array($r['invalido'], $r['filtros']['tier_max']), array(false, '0'));

// Página
$r = opg_oc_leer_parametros(array('pagina' => '0'));
p('pagina 0', array($r['filtros']['pagina'], $r['invalido']), array(1, false));
$r = opg_oc_leer_parametros(array('pagina' => '9999999'));
p('pagina enorme: se ignora sin aviso', array($r['filtros']['pagina'], $r['invalido']), array(1, false));
foreach (array('x', '-3', '2.5', '99999999999', '1x', ' ', '0x1') as $pg) {
    $r = opg_oc_leer_parametros(array('pagina' => $pg));
    p("pagina {$pg}: sin aviso", array($r['filtros']['pagina'], $r['invalido']), array(1, false));
}
$r = opg_oc_leer_parametros(array('pagina' => array('1')));
p('pagina como array: sin aviso', array($r['filtros']['pagina'], $r['invalido']), array(1, false));
$r = opg_oc_leer_parametros(array('pagina' => '12'));
p('pagina 12', $r['filtros']['pagina'], 12);

// q: controles, 4 bytes, largo, UTF-8 roto, comillas intactas (el escape es de la consulta)
$r = opg_oc_leer_parametros(array('q' => "esp\x00ada\r\n\tlarga"));
p('q controles', $r['filtros']['q'], 'esp ada larga');
$r = opg_oc_leer_parametros(array('q' => "espada \u{1F5E1} fuego"));
p('q 4 bytes', $r['filtros']['q'], 'espada  fuego');
p('q 4 bytes sin bytes largos', preg_match('/[\x{10000}-\x{10FFFF}]/u', $r['filtros']['q']), 0);
$r = opg_oc_leer_parametros(array('q' => str_repeat('ñ', 300)));
p('q largo', mb_strlen($r['filtros']['q'], 'UTF-8'), 120);
$r = opg_oc_leer_parametros(array('q' => str_repeat('a', 119) . ' bbb'));
p('q recorte sin espacio final', $r['filtros']['q'], str_repeat('a', 119));
$r = opg_oc_leer_parametros(array('q' => "a\xFFb"));
p('q utf8 roto', array($r['filtros']['q'], $r['invalido']), array('', true));
$r = opg_oc_leer_parametros(array('q' => "' OR 1=1 --"));
p('q comillas intactas', $r['filtros']['q'], "' OR 1=1 --");
$r = opg_oc_leer_parametros(array('q' => "\u{1F5E1}"));
p('q solo 4 bytes', $r['filtros']['q'], '');
$r = opg_oc_leer_parametros(array('q' => '   '));
p('q espacios', $r['filtros']['q'], '');

// Texto que nunca llega a SQL: forma
$r = opg_oc_leer_parametros(array('subcategoria' => str_repeat('a', 81)));
p('subcategoria larga', array($r['invalido'], $r['filtros']['subcategoria']), array(true, ''));
$r = opg_oc_leer_parametros(array('subcategoria' => str_repeat('ñ', 80)));
p('subcategoria 80', array($r['invalido'], mb_strlen($r['filtros']['subcategoria'], 'UTF-8')), array(false, 80));
$r = opg_oc_leer_parametros(array('oficio' => "x\u{1F5E1}"));
p('oficio 4 bytes', $r['invalido'], true);
$r = opg_oc_leer_parametros(array('objeto' => str_repeat('a', 256)));
p('objeto largo', array($r['invalido'], $r['filtros']['objeto']), array(true, ''));
$r = opg_oc_leer_parametros(array('objeto' => str_repeat('a', 255)));
p('objeto 255', array($r['invalido'], strlen($r['filtros']['objeto'])), array(false, 255));
$r = opg_oc_leer_parametros(array('objeto' => 'ALGO', 'q' => 'x', 'categoria' => 'Armas'));
p('objeto no borra filtros', array($r['filtros']['objeto'], $r['filtros']['q'], $r['filtros']['categoria']), array('ALGO', 'x', 'Armas'));
$r = opg_oc_leer_parametros(array('desconocido' => 'x'));
p('parametro desconocido ignorado', array($r['filtros'], $r['invalido']), array($n, false));

// Listas públicas
p('vias filtro', array_keys(opg_oc_vias_filtro()), array('tienda', 'fabricacion', 'ninguna'));
p('origenes', array_keys(opg_oc_origenes()), array('unica', 'material', 'recompensa', 'sin'));
p('comerciables', array_keys(opg_oc_comerciables()), array('si', 'no'));
p('ordenes', array_keys(opg_oc_ordenes()), array('categoria', 'nombre', 'tier', 'precio_asc', 'precio_desc', 'recientes'));

// hay_filtros
p('hay_filtros neutros', opg_oc_hay_filtros($n), false);
p('hay_filtros q', opg_oc_hay_filtros(array_merge($n, array('q' => 'a'))), true);
p('hay_filtros orden no cuenta', opg_oc_hay_filtros(array_merge($n, array('orden' => 'tier', 'pagina' => 4, 'objeto' => 'X'))), false);
p('hay_filtros mios', opg_oc_hay_filtros(array_merge($n, array('alcance' => 'mios'))), true);

// URL
p('url neutros', opg_oc_url($n), '/op/objetos.php');
p('url vacio', opg_oc_url(array()), '/op/objetos.php');
p('url omite objeto', opg_oc_url(array_merge($n, array('objeto' => 'PLC001'))), '/op/objetos.php');
p('url pagina 1 omitida', opg_oc_url(array_merge($n, array('pagina' => 1, 'q' => 'a')), array(), false), '/op/objetos.php?q=a');
p('url nunca emite pagina (#64)', opg_oc_url(array_merge($n, array('pagina' => 2)), array(), false), '/op/objetos.php');
p('url pagina 0 por sobre', opg_oc_url($n, array('pagina' => 0), false), '/op/objetos.php');
p('url sobre', opg_oc_url(array_merge($n, array('categoria' => 'Armas', 'pagina' => 3)), array('pagina' => 1, 'tier_min' => '2'), false),
    '/op/objetos.php?categoria=Armas&tier_min=2');
p('url orden fijo', opg_oc_url(array_merge($n, array('pagina' => 2, 'orden' => 'tier', 'q' => 'a', 'alcance' => 'mios')), array(), false),
    '/op/objetos.php?q=a&alcance=mios&orden=tier');
p('url html', opg_oc_url(array_merge($n, array('q' => 'a', 'rareza' => 'azul'))), '/op/objetos.php?q=a&amp;rareza=azul');
p('url codifica', opg_oc_url(array_merge($n, array('q' => 'a&b "c" ñ')), array(), false), '/op/objetos.php?q=a%26b%20%22c%22%20%C3%B1');
p('url html codifica', opg_oc_url(array_merge($n, array('q' => '<x>'))), '/op/objetos.php?q=%3Cx%3E');
p('url sobre quita q', opg_oc_url(array_merge($n, array('q' => 'a', 'via' => 'negro')), array('q' => ''), false), '/op/objetos.php?via=negro');
parse_str(substr(opg_oc_url(array_merge($n, array('q' => 'x&y=z', 'categoria' => 'Armas', 'pagina' => 5)), array(), false), strlen('/op/objetos.php?')), $volver);
$r = opg_oc_leer_parametros($volver);
p('url ida y vuelta filtros', array($r['filtros']['q'], $r['filtros']['categoria'], $r['filtros']['pagina'], $r['invalido']), array('x&y=z', 'Armas', 1, false));

if ($fallos > 0) {
    echo "FALLARON {$fallos} de {$total}\n";
    exit(1);
}
echo "OK parámetros y URL del catálogo de objetos ({$total} comprobaciones)\n";
