<?php
/**
 * Pruebas puras de opg_oc_localizar (#55): página del objeto por id actual o anterior, aviso si los filtros lo ocultan
 * o no existe, tolerancia a entradas raras. Sin base de datos.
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
    global $fallos, $total;
    $total++;
    $fallos++;
    echo "FALLO aviso de PHP: {$m}\n";
    return true;
});

/** El tamaño de página de estas pruebas es 48 (la página ya no pagina, pero la función sigue aceptándolo). */
function loc48($r, $t, $o, $m, $pp = 48)
{
    return opg_oc_localizar($r, $t, $o, $m, $pp);
}
function gp48($o, $p, $ord = 'categoria', $pp = 48)
{
    return opg_oc_grupos_pagina($o, $p, $ord, $pp);
}

function fila($id, $objeto_id, $cat, $tier)
{
    return array('id' => (string) $id, 'objeto_id' => $objeto_id, 'nombre' => sprintf('Obj %03d', $id), 'categoria' => $cat, 'subcategoria' => 'S', 'tier' => (string) $tier,
        'imagen_id' => '1', 'berries' => '10', 'exclusivo' => '1', 'invisible' => '0', 'negro' => '0', 'oficio' => '', 'comerciable' => '0',
        'crafteo_usuarios' => '', 'berriesCrafteo' => '0', 'tiempo_creacion' => '0', 'oc_coincide' => '1');
}
// 100 objetos de Armas (ids 1 a 100) y 3 de Consumibles (ids 101 a 103): por categoría, Consumibles va primero.
$filas = array();
for ($i = 1; $i <= 100; $i++) {
    $filas[] = fila($i, sprintf('ARM%03d', $i), 'Armas', 1);
}
for ($i = 101; $i <= 103; $i++) {
    $filas[] = fila($i, sprintf('CON%03d', $i), 'Consumibles', 1);
}
$mapa = opg_objetos_alias_construir(array(
    array('id' => 1, 'tiempo' => '2024-01-01 00:00:00', 'cabecera' => '[CAMBIO_OBJETO] {"v":1,"accion":"renombrado","estado":"confirmado","id":50,"objeto_id_antes":"VIEJA050","objeto_id":"ARM050","origen":"x"}'),
    array('id' => 2, 'tiempo' => '2024-02-01 00:00:00', 'cabecera' => '[CAMBIO_OBJETO] {"v":1,"accion":"renombrado","estado":"confirmado","id":50,"objeto_id_antes":"ARM050","objeto_id":"ARM050B","origen":"x"}'),
));
$todos = opg_oc_preparar($filas, '');
$neutros = opg_oc_neutros();
$orden = opg_oc_ordenar($todos, 'categoria');
p('catálogo de prueba', array(count($todos), $orden[0]['objeto_id'], $orden[3]['objeto_id']), array(103, 'CON101', 'ARM001'));

$l = loc48($orden, $todos, 'CON101', null);
p('localizar: el primero está en la página 1', array($l['estado'], $l['pagina'], $l['id'], $l['objeto_id'], $l['por_alias']), array('en_pagina', 1, 101, 'CON101', false));
$l = loc48($orden, $todos, 'ARM001', null);
p('localizar: tras los consumibles, la posición 4', array($l['estado'], $l['pagina']), array('en_pagina', 1));
$l = loc48($orden, $todos, 'arm046', null);
p('localizar: sin distinguir mayúsculas; el elemento 49 abre la página 2', array($l['estado'], $l['pagina'], $l['id']), array('en_pagina', 2, 46));
$l = loc48($orden, $todos, '  ARM045 ', null);
p('localizar: espacios; el elemento 48 sigue en la página 1', array($l['estado'], $l['pagina']), array('en_pagina', 1));
$l = loc48($orden, $todos, 'ARM100', null);
p('localizar: el último abre la página 3', array($l['pagina']), array(3));
$l = loc48($orden, $todos, 'ARM100', null, 10);
p('localizar: con otro tamaño de página', $l['pagina'], 11);
p('localizar: la página coincide con la de grupos_pagina', gp48($orden, 3)['pag']['pagina'], 3);
foreach (array('CON101', 'ARM001', 'ARM045', 'ARM046', 'ARM100') as $oid) {
    $l = loc48($orden, $todos, $oid, null);
    $g = gp48($orden, $l['pagina']);
    $ids_pag = array_map(function ($i) {
        return $i['objeto_id'];
    }, $g['pag']['items']);
    p("localizar: {$oid} está de verdad en su página", in_array($oid, $ids_pag, true), true);
}

// Ordenar de otra forma cambia la página.
$por_nombre = opg_oc_ordenar($todos, 'nombre');
$l = loc48($por_nombre, $todos, 'CON103', null);
$g = gp48($por_nombre, $l['pagina'], 'nombre');
p('localizar: con orden por nombre sigue siendo coherente', in_array('CON103', array_map(function ($i) {
    return $i['objeto_id'];
}, $g['pag']['items']), true), true);

// Filtros que lo ocultan.
$f = array_merge($neutros, array('categoria' => 'Consumibles'));
$filtrado = opg_oc_ordenar(opg_oc_filtrar($todos, $f), 'categoria');
$l = loc48($filtrado, $todos, 'ARM001', null);
p('localizar: el filtro lo oculta', array($l['estado'], $l['pagina'], $l['id'], $l['objeto_id']), array('oculto', null, 1, 'ARM001'));
$l = loc48($filtrado, $todos, 'CON102', null);
p('localizar: el que sí cumple el filtro', array($l['estado'], $l['pagina']), array('en_pagina', 1));
$l = loc48(array(), $todos, 'ARM001', null);
p('localizar: resultado vacío: oculto', $l['estado'], 'oculto');

// No existe.
$l = loc48($orden, $todos, 'NOEXISTE', $mapa);
p('localizar: no existe', array($l['estado'], $l['pagina'], $l['id'], $l['objeto_id'], $l['por_alias']), array('no_existe', null, 0, '', false));
$l = loc48($orden, $todos, "x' OR 1=1; --", null);
p('localizar: texto raro no existe y no rompe', $l['estado'], 'no_existe');
foreach (array('', '   ', null) as $vacio) {
    $l = loc48($orden, $todos, $vacio, null);
    p('localizar: sin objeto pedido', array($l['estado'], $l['pagina'], $l['id']), array('ninguno', null, 0));
}
p('localizar: catálogo vacío', loc48(array(), array(), 'ARM001', null)['estado'], 'no_existe');
p('localizar: entradas que no son listas', loc48(null, null, 'ARM001', null)['estado'], 'no_existe');

// Id anterior (renombres): VIEJA050 -> ARM050 -> ARM050B.
$l = loc48($orden, $todos, 'VIEJA050', $mapa);
p('alias: la cadena acaba en un id que no existe hoy', $l['estado'], 'no_existe');
$mapa2 = opg_objetos_alias_construir(array(
    array('id' => 1, 'tiempo' => '2024-01-01 00:00:00', 'cabecera' => '[CAMBIO_OBJETO] {"v":1,"accion":"renombrado","estado":"confirmado","id":50,"objeto_id_antes":"VIEJA050","objeto_id":"ARM050","origen":"x"}'),
));
$l = loc48($orden, $todos, 'vieja050', $mapa2);
p('alias: llega al objeto actual', array($l['estado'], $l['pagina'], $l['id'], $l['objeto_id'], $l['por_alias']), array('en_pagina', 2, 50, 'ARM050', true));
$l = loc48($filtrado, $todos, 'VIEJA050', $mapa2);
p('alias: oculto por los filtros', array($l['estado'], $l['objeto_id'], $l['por_alias']), array('oculto', 'ARM050', true));
$l = loc48($orden, $todos, 'ARM050', $mapa2);
p('el id actual no cuenta como alias', array($l['estado'], $l['por_alias']), array('en_pagina', false));
// Un id anterior que hoy también existe como objeto: gana el objeto que existe con ese id.
$mapa3 = opg_objetos_alias_construir(array(
    array('id' => 1, 'tiempo' => '2024-01-01 00:00:00', 'cabecera' => '[CAMBIO_OBJETO] {"v":1,"accion":"renombrado","estado":"confirmado","id":50,"objeto_id_antes":"ARM007","objeto_id":"ARM050","origen":"x"}'),
));
$l = loc48($orden, $todos, 'ARM007', $mapa3);
p('alias: un id que existe hoy gana al renombre', array($l['id'], $l['por_alias']), array(7, false));

echo ($fallos === 0 ? 'OK' : 'CON FALLOS') . ": localizar objetos del catálogo, {$total} pruebas, {$fallos} fallos\n";
exit($fallos === 0 ? 0 : 1);
