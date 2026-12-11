<?php
/**
 * Pruebas puras del catálogo en memoria (#55): preparar (duplicados, alias, visor), filtrar, recuentos (cada dimensión
 * sin su propio filtro), ordenar (estable, precio con los no vendidos al final) y grupos de página (continuación).
 * Sin base de datos.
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

function fila($extra)
{
    return array_merge(array('id' => '1', 'objeto_id' => 'X001', 'nombre' => 'X', 'categoria' => 'Armas', 'subcategoria' => 'Espadas',
        'tier' => '1', 'imagen_id' => '1', 'imagen_avatar' => '', 'imagen' => '', 'berries' => '100', 'exclusivo' => '1',
        'invisible' => '0', 'negro' => '0', 'negro_berries' => '9999999', 'oficio' => '', 'nivel' => '0', 'comerciable' => '0',
        'crafteo_usuarios' => '', 'berriesCrafteo' => '0', 'tiempo_creacion' => '0', 'desbloquear' => '', 'fecha_creacion' => '2024-01-01 10:00:00',
        'oc_coincide' => '1'), $extra);
}
function ids($items)
{
    return array_map(function ($i) {
        return $i['id'];
    }, $items);
}
$neutros = opg_oc_neutros();
function con($cambios)
{
    return array_merge(opg_oc_neutros(), $cambios);
}

// Catálogo de ejemplo.
$filas = array(
    fila(array('id' => '1', 'objeto_id' => 'KAT001', 'nombre' => 'Katana Kiku', 'tier' => '2', 'exclusivo' => '0', 'berries' => '5000', 'imagen_id' => '3',
        'fecha_creacion' => '2024-03-01 00:00:00')),
    fila(array('id' => '2', 'objeto_id' => 'ESP001', 'nombre' => 'Espada Ancha', 'tier' => '1', 'exclusivo' => '0', 'berries' => '300', 'oficio' => 'Herrero',
        'nivel' => '2', 'berriesCrafteo' => '150', 'tiempo_creacion' => '5', 'crafteo_usuarios' => '352, 1044', 'fecha_creacion' => '2024-05-01 00:00:00')),
    fila(array('id' => '3', 'objeto_id' => 'PAR001', 'nombre' => 'Parte de Hierro', 'categoria' => 'MATERIALES', 'subcategoria' => 'Partes', 'tier' => '1', 'exclusivo' => '1',
        'berries' => '50', 'fecha_creacion' => '2024-04-01 00:00:00')),
    fila(array('id' => '4', 'objeto_id' => 'POC001', 'nombre' => 'Poción', 'categoria' => 'Consumibles', 'subcategoria' => 'Curación', 'tier' => '1', 'exclusivo' => '0',
        'berries' => '80', 'imagen_id' => '2', 'fecha_creacion' => '2024-02-01 00:00:00')),
    fila(array('id' => '5', 'objeto_id' => '12-Katana', 'nombre' => 'Katana Única', 'categoria' => 'Armas', 'subcategoria' => 'Espadas', 'tier' => '4', 'comerciable' => '0',
        'fecha_creacion' => '')),
    fila(array('id' => '6', 'objeto_id' => 'RAR001', 'nombre' => 'Rareza Negra', 'categoria' => 'Especiales', 'subcategoria' => 'Raros', 'tier' => '3', 'exclusivo' => '1',
        'negro' => '1', 'negro_berries' => '2000000', 'comerciable' => '1', 'invisible' => '1', 'imagen_id' => '9', 'fecha_creacion' => '2024-06-01 00:00:00')),
    fila(array('id' => '7', 'objeto_id' => 'PAN001', 'nombre' => 'Pan', 'categoria' => 'Consumibles', 'subcategoria' => 'Comida', 'tier' => '1', 'exclusivo' => '0',
        'berries' => '10', 'fecha_creacion' => '2024-02-01 00:00:00')),
    fila(array('id' => '8', 'objeto_id' => 'LLST001', 'nombre' => 'Excluido')),
    fila(array('id' => '9', 'objeto_id' => 'TRA001', 'nombre' => 'Barco', 'categoria' => 'Transportes')),
);
$items = opg_oc_preparar($filas, '');
p('preparar: excluidos y Transportes fuera', ids($items), array(1, 2, 3, 4, 5, 6, 7));
p('preparar: categoría canónica', $items[2]['categoria'], 'Materiales');
p('preparar: pos_sql de la posición', array($items[0]['pos_sql'], $items[6]['pos_sql']), array(1, 7));
p('preparar: sin búsqueda todos coinciden', array_unique(array_map(function ($i) {
    return $i['coincide'];
}, $items)), array(true));

// Duplicados: gana el id menor, en el sitio de la primera aparición.
$dup = opg_oc_preparar(array(fila(array('id' => '20', 'objeto_id' => 'DUP001', 'nombre' => 'Segundo')), fila(array('id' => '5', 'objeto_id' => 'dup001', 'nombre' => 'Primero')),
    fila(array('id' => '30', 'objeto_id' => 'OTRO', 'nombre' => 'Otro')), fila(array('id' => '9', 'objeto_id' => 'DUP001', 'nombre' => 'Intermedio'))));
p('duplicados: gana el id menor', array_map(function ($i) {
    return array($i['id'], $i['nombre']);
}, $dup), array(array(5, 'Primero'), array(30, 'Otro')));
$dup2 = opg_oc_preparar(array(fila(array('id' => '5', 'objeto_id' => 'DUP001', 'nombre' => 'A')), fila(array('id' => '20', 'objeto_id' => 'DUP001', 'nombre' => 'B'))));
p('duplicados: el menor ya primero se queda', array(count($dup2), $dup2[0]['id']), array(1, 5));

// Búsqueda con alias: la columna decide, y un id anterior que contenga q también cuenta.
$mapa = opg_objetos_alias_construir(array(
    array('id' => 100, 'tiempo' => '2024-01-01 00:00:00', 'cabecera' => '[CAMBIO_OBJETO] {"v":1,"accion":"renombrado","estado":"confirmado","id":2,"objeto_id_antes":"ESPF001","objeto_id":"ESP001","origen":"objetos_modificar"}'),
));
$con_q = array(
    fila(array('id' => '2', 'objeto_id' => 'ESP001', 'nombre' => 'Espada Ancha', 'oc_coincide' => '0')),
    fila(array('id' => '3', 'objeto_id' => 'KAT001', 'nombre' => 'Katana', 'oc_coincide' => '0')),
    fila(array('id' => '4', 'objeto_id' => 'POC001', 'nombre' => 'Poción', 'oc_coincide' => '1')),
);
$r = opg_oc_preparar($con_q, 'espf', $mapa);
p('alias: mapa de prueba bien formado', isset($mapa['por_id'][2]), true);
p('alias: coincide por id anterior, la columna y no coincide', array_map(function ($i) {
    return $i['coincide'];
}, $r), array(true, false, true));
p('alias: sin tilde ni mayúsculas', array_map(function ($i) {
    return $i['coincide'];
}, opg_oc_preparar($con_q, 'EsPf', $mapa))[0], true);
p('alias: sin mapa no coincide', opg_oc_preparar($con_q, 'espf', null)[0]['coincide'], false);
p('alias: lista sin el id actual', opg_oc_alias_de(2, 'ESP001', $mapa), array('ESPF001'));
p('alias: objeto sin renombres', opg_oc_alias_de(3, 'KAT001', $mapa), array());
p('filtrar: búsqueda siempre se aplica', ids(opg_oc_filtrar($r, $neutros)), array(2, 4));
p('filtrar: ni ignorando una dimensión se salta q', ids(opg_oc_filtrar($r, $neutros, opg_oc_dimensiones())), array(2, 4));

// Visor: tuyo, cantidad, copias.
$visor = array('uid' => 7, 'es_staff' => false, 'poseidos' => array(1 => true, 4 => true), 'copias_propias' => array(), 'copias_base' => array(2 => array(array('objeto_id' => 'ESP001-7-1', 'fecha_creacion' => null))));
$inv = array(array('objeto_id' => 'KAT001', 'cantidad' => '3', 'id_objeto' => '1', 'custom' => '0'), array('objeto_id' => 'KAT001', 'cantidad' => '2', 'id_objeto' => '1', 'custom' => '0'),
    array('objeto_id' => 'POC001', 'cantidad' => '1', 'id_objeto' => '4', 'custom' => '0'), array('objeto_id' => 'ESP001-7-1', 'cantidad' => '1', 'id_objeto' => '99', 'custom' => '1'));
$v = opg_oc_preparar($filas, '', null, $visor, $inv);
p('visor: tuyo', array_map(function ($i) {
    return $i['tuyo'];
}, $v), array(true, false, false, true, false, false, false));
p('visor: cantidad suma filas y no cuenta copias', array($v[0]['cantidad'], $v[3]['cantidad'], $v[1]['cantidad']), array(5, 1, 0));
p('visor: copias', array($v[0]['copias'], $v[1]['copias']), array(0, 1));
p('visor: alcance mios incluye copias', ids(opg_oc_filtrar($v, con(array('alcance' => 'mios')))), array(1, 2, 4));
p('visor: sin visor nada es tuyo', opg_oc_filtrar(opg_oc_preparar($filas, ''), con(array('alcance' => 'mios'))), array());

// Filtros.
p('filtrar: neutros devuelven todo y conservan el orden', ids(opg_oc_filtrar($items, $neutros)), array(1, 2, 3, 4, 5, 6, 7));
p('filtrar: categoría', ids(opg_oc_filtrar($items, con(array('categoria' => 'Consumibles')))), array(4, 7));
p('filtrar: subcategoría sin mayúsculas ni tildes', ids(opg_oc_filtrar($items, con(array('subcategoria' => 'CURACION')))), array(4));
p('filtrar: tier mínimo', ids(opg_oc_filtrar($items, con(array('tier_min' => '3')))), array(5, 6));
p('filtrar: tier máximo', ids(opg_oc_filtrar($items, con(array('tier_max' => '1')))), array(2, 3, 4, 7));
p('filtrar: rango de tier', ids(opg_oc_filtrar($items, con(array('tier_min' => '2', 'tier_max' => '3')))), array(1, 6));
p('filtrar: tier exacto', ids(opg_oc_filtrar($items, con(array('tier_min' => '4', 'tier_max' => '4')))), array(5));
p('filtrar: rareza', ids(opg_oc_filtrar($items, con(array('rareza' => 'verde')))), array(4));
p('filtrar: rareza arcoíris', ids(opg_oc_filtrar($items, con(array('rareza' => 'arcoiris')))), array(6));
p('filtrar: vía tienda', ids(opg_oc_filtrar($items, con(array('via' => 'tienda')))), array(1, 2, 4, 7));
p('filtrar: vía fabricación', ids(opg_oc_filtrar($items, con(array('via' => 'fabricacion')))), array(2));
p('filtrar: vía mercado negro', ids(opg_oc_filtrar($items, con(array('via' => 'negro')))), array(6));
p('filtrar: vía sin vía conocida', ids(opg_oc_filtrar($items, con(array('via' => 'ninguna')))), array(3));
p('filtrar: origen creación única', ids(opg_oc_filtrar($items, con(array('origen' => 'unica')))), array(5));
p('filtrar: origen material', ids(opg_oc_filtrar($items, con(array('origen' => 'material')))), array(3));
p('filtrar: origen mercado negro', ids(opg_oc_filtrar($items, con(array('origen' => 'negro')))), array(6));
p('filtrar: origen recompensa (sin vías y sin otra etiqueta): la parte es material', ids(opg_oc_filtrar($items, con(array('origen' => 'recompensa')))), array());
p('filtrar: origen recompensa con un objeto sin vías', ids(opg_oc_filtrar(opg_oc_preparar(array(fila(array('id' => '30', 'objeto_id' => 'EVE001', 'exclusivo' => '1'))), ''), con(array('origen' => 'recompensa')))), array(30));
p('filtrar: origen sin etiqueta', ids(opg_oc_filtrar($items, con(array('origen' => 'sin')))), array(1, 2, 4, 7));
p('filtrar: oficio plegado', ids(opg_oc_filtrar($items, con(array('oficio' => 'herrero')))), array(2));
p('filtrar: comerciable sí (regla de intercambio, comerciable invertido)', ids(opg_oc_filtrar($items, con(array('comerciable' => 'si')))), array(1, 2, 3, 4, 5, 7));
p('filtrar: comerciable no', ids(opg_oc_filtrar($items, con(array('comerciable' => 'no')))), array(6));
p('filtrar: combinados en Y', ids(opg_oc_filtrar($items, con(array('categoria' => 'Armas', 'tier_min' => '2', 'via' => 'tienda')))), array(1));
p('filtrar: sin resultados', ids(opg_oc_filtrar($items, con(array('categoria' => 'Utensilios')))), array());
p('filtrar: ignorar una dimensión', ids(opg_oc_filtrar($items, con(array('categoria' => 'Consumibles', 'rareza' => 'gris')), array('categoria'))), array(2, 3, 5, 7));
p('filtrar: valor de filtro con basura no rompe', ids(opg_oc_filtrar($items, con(array('subcategoria' => "x' OR 1=1", 'oficio' => '%')))), array());
p('filtrar: lista vacía y no array', array(opg_oc_filtrar(array(), $neutros), opg_oc_filtrar(null, $neutros)), array(array(), array()));

// Recuentos: cada dimensión sin su propio filtro.
$rc = opg_oc_recuentos($items, $neutros);
p('recuentos: total', $rc['total'], 7);
p('recuentos: categorías con ceros', $rc['categoria'], array('Consumibles' => 2, 'Armas' => 3, 'Utensilios' => 0, 'Estructuras' => 0, 'Materiales' => 1, 'Especiales' => 1));
p('recuentos: rareza', $rc['rareza'], array('gris' => 4, 'verde' => 1, 'azul' => 1, 'morado' => 0, 'dorado' => 0, 'arcoiris' => 1, 'naranja' => 0));
p('recuentos: vía', $rc['via'], array('tienda' => 4, 'fabricacion' => 1, 'negro' => 1, 'ninguna' => 1));
p('recuentos: origen', $rc['origen'], array('unica' => 1, 'material' => 1, 'negro' => 1, 'recompensa' => 0, 'sin' => 4));
p('recuentos: tier', $rc['tier'], array(1 => 4, 2 => 1, 3 => 1, 4 => 1));
p('recuentos: oficio', $rc['oficio'], array('herrero' => array('nombre' => 'Herrero', 'n' => 1)));
p('recuentos: subcategorías', array_map(function ($s) {
    return array($s['nombre'], $s['n'], $s['categorias']);
}, $rc['subcategoria']), array('comida' => array('Comida', 1, array('Consumibles')), 'curacion' => array('Curación', 1, array('Consumibles')),
    'espadas' => array('Espadas', 3, array('Armas')), 'partes' => array('Partes', 1, array('Materiales')), 'raros' => array('Raros', 1, array('Especiales'))));
p('recuentos: comerciable', $rc['comerciable'], array('si' => 6, 'no' => 1));
p('recuentos: alcance', $rc['alcance'], array('todos' => 7, 'mios' => 0));

// Con categoría=Consumibles: la categoría se cuenta sin su filtro; las demás dimensiones, sin los de otras.
$rc = opg_oc_recuentos($items, con(array('categoria' => 'Consumibles')));
p('recuentos con categoría: total', $rc['total'], 2);
p('recuentos con categoría: la propia dimensión ignora su filtro', $rc['categoria']['Armas'], 3);
p('recuentos con categoría: rareza solo cuenta consumibles', $rc['rareza'], array('gris' => 1, 'verde' => 1, 'azul' => 0, 'morado' => 0, 'dorado' => 0, 'arcoiris' => 0, 'naranja' => 0));
p('recuentos con categoría: opciones sin resultados salen con 0', $rc['subcategoria']['espadas']['n'], 0);
$rc = opg_oc_recuentos($items, con(array('categoria' => 'Armas', 'rareza' => 'azul')));
p('recuentos: categoría cuenta con el filtro de rareza', $rc['categoria'], array('Consumibles' => 0, 'Armas' => 1, 'Utensilios' => 0, 'Estructuras' => 0, 'Materiales' => 0, 'Especiales' => 0));
p('recuentos: rareza cuenta con el filtro de categoría', $rc['rareza']['gris'], 2);
p('recuentos: total con dos filtros', $rc['total'], 1);
$rc = opg_oc_recuentos($items, con(array('tier_min' => '2', 'tier_max' => '3')));
p('recuentos: tier ignora el rango propio', $rc['tier'], array(1 => 4, 2 => 1, 3 => 1, 4 => 1));
p('recuentos: otras dimensiones sí lo aplican', $rc['categoria']['Armas'], 1);
$rc = opg_oc_recuentos($items, con(array('via' => 'tienda', 'origen' => 'sin')));
p('recuentos: vía sin su filtro con origen', $rc['via'], array('tienda' => 4, 'fabricacion' => 1, 'negro' => 0, 'ninguna' => 0));
p('recuentos: origen sin su filtro con vía', $rc['origen'], array('unica' => 0, 'material' => 0, 'negro' => 0, 'recompensa' => 0, 'sin' => 4));
$rc = opg_oc_recuentos($v, con(array('alcance' => 'mios')));
p('recuentos: alcance mios', $rc['alcance'], array('todos' => 7, 'mios' => 3));
p('recuentos: total con mis objetos', $rc['total'], 3);
$rc = opg_oc_recuentos($r, $neutros);
p('recuentos: respetan la búsqueda', $rc['total'], 2);
p('recuentos: lista vacía', opg_oc_recuentos(array(), $neutros)['total'], 0);
// Los recuentos de una opción coinciden con filtrar de verdad.
foreach (array('categoria' => 'Armas', 'rareza' => 'gris', 'via' => 'tienda', 'origen' => 'sin', 'comerciable' => 'si') as $dim => $valor) {
    $f = con(array('categoria' => 'Armas', 'comerciable' => 'si'));
    $esperado = count(opg_oc_filtrar($items, array_merge($f, array($dim => $valor)), array()));
    $rc = opg_oc_recuentos($items, $f);
    $n = $dim === 'comerciable' ? $rc['comerciable']['si'] : $rc[$dim][$valor];
    p("recuentos: coincide con filtrar ({$dim}={$valor})", $n, $esperado);
}

// Orden.
p('ordenar: categoría (orden de hoy), subcategoría, tier y nombre', ids(opg_oc_ordenar($items, 'categoria')), array(7, 4, 2, 1, 5, 3, 6));
p('ordenar: orden desconocido es categoría', ids(opg_oc_ordenar($items, 'x')), array(7, 4, 2, 1, 5, 3, 6));
p('ordenar: nombre', ids(opg_oc_ordenar($items, 'nombre')), array(2, 1, 5, 7, 3, 4, 6));
p('ordenar: tier', ids(opg_oc_ordenar($items, 'tier')), array(2, 7, 3, 4, 1, 6, 5));
p('ordenar: precio ascendente, no vendidos al final', ids(opg_oc_ordenar($items, 'precio_asc')), array(7, 4, 2, 1, 5, 3, 6));
p('ordenar: precio descendente, no vendidos al final', ids(opg_oc_ordenar($items, 'precio_desc')), array(1, 2, 4, 7, 5, 3, 6));
p('ordenar: recientes, sin fecha al final', ids(opg_oc_ordenar($items, 'recientes')), array(6, 2, 3, 1, 7, 4, 5));
$empate = array();
foreach (array(30, 10, 20) as $id) {
    $empate[] = opg_oc_preparar_item(fila(array('id' => (string) $id, 'objeto_id' => 'E' . $id, 'nombre' => 'Igual', 'exclusivo' => '0', 'berries' => '100', 'fecha_creacion' => '2024-01-01 00:00:00')));
}
foreach (array('categoria', 'nombre', 'tier', 'precio_asc', 'precio_desc') as $o) {
    p("ordenar: empates por id ({$o})", ids(opg_oc_ordenar($empate, $o)), array(10, 20, 30));
}
p('ordenar: recientes empatados por id descendente', ids(opg_oc_ordenar($empate, 'recientes')), array(30, 20, 10));
p('ordenar: nombres plegados (tildes y mayúsculas)', ids(opg_oc_ordenar(array(
    opg_oc_preparar_item(fila(array('id' => '1', 'objeto_id' => 'A1', 'nombre' => 'Zeta'))), opg_oc_preparar_item(fila(array('id' => '2', 'objeto_id' => 'A2', 'nombre' => 'árbol'))),
    opg_oc_preparar_item(fila(array('id' => '3', 'objeto_id' => 'A3', 'nombre' => 'Arco'))), opg_oc_preparar_item(fila(array('id' => '4', 'objeto_id' => 'A4', 'nombre' => 'ñu')))), 'nombre')), array(2, 3, 4, 1));
p('ordenar: no pierde ni duplica', count(opg_oc_ordenar($items, 'precio_desc')), 7);
p('ordenar: vacío', opg_oc_ordenar(array(), 'nombre'), array());

// Grupos de página.
function masivo($cat, $sub, $n, &$id)
{
    $o = array();
    for ($i = 0; $i < $n; $i++) {
        $id++;
        $o[] = opg_oc_preparar_item(fila(array('id' => (string) $id, 'objeto_id' => 'M' . $id, 'nombre' => sprintf('N%03d', $id), 'categoria' => $cat, 'subcategoria' => $sub)));
    }
    return $o;
}
$id = 0;
$grande = array_merge(masivo('Consumibles', 'Comida', 30, $id), masivo('Consumibles', 'Curación', 40, $id), masivo('Armas', 'Espadas', 20, $id));
$ord = opg_oc_ordenar($grande, 'categoria');
p('grupos: total', count($ord), 90);
$g1 = opg_oc_grupos_pagina($ord, 1, 'categoria', 48);
p('grupos p1: paginación', array($g1['pag']['pagina'], $g1['pag']['paginas'], $g1['pag']['desde'], $g1['pag']['hasta'], $g1['pag']['total']), array(1, 2, 1, 48, 90));
p('grupos p1: dos grupos', array_map(function ($g) {
    return array($g['categoria'], $g['subcategoria'], count($g['items']));
}, $g1['grupos']), array(array('Consumibles', 'Comida', 30), array('Consumibles', 'Curación', 18)));
p('grupos p1: banderas del primero', array($g1['grupos'][0]['cat_nueva'], $g1['grupos'][0]['cat_continuacion'], $g1['grupos'][0]['sub_continuacion'], $g1['grupos'][0]['sub_continua'], $g1['grupos'][0]['cat_continua']), array(true, false, false, false, false));
p('grupos p1: banderas del segundo', array($g1['grupos'][1]['cat_nueva'], $g1['grupos'][1]['sub_continua'], $g1['grupos'][1]['cat_continua']), array(false, true, true));
p('grupos p1: totales', array($g1['grupos'][0]['cat_total'], $g1['grupos'][1]['sub_total']), array(70, 40));
$g2 = opg_oc_grupos_pagina($ord, 2, 'categoria', 48);
p('grupos p2: grupos', array_map(function ($g) {
    return array($g['categoria'], $g['subcategoria'], count($g['items']));
}, $g2['grupos']), array(array('Consumibles', 'Curación', 22), array('Armas', 'Espadas', 20)));
p('grupos p2: continuación de categoría y subcategoría', array($g2['grupos'][0]['cat_nueva'], $g2['grupos'][0]['cat_continuacion'], $g2['grupos'][0]['sub_continuacion'], $g2['grupos'][0]['sub_continua']), array(true, true, true, false));
p('grupos p2: la categoría nueva no es continuación', array($g2['grupos'][1]['cat_nueva'], $g2['grupos'][1]['cat_continuacion'], $g2['grupos'][1]['sub_continuacion'], $g2['grupos'][1]['cat_continua']), array(true, false, false, false));
$todos_p = array();
foreach (array($g1, $g2) as $g) {
    foreach ($g['grupos'] as $gr) {
        foreach ($gr['items'] as $it) {
            $todos_p[] = $it['id'];
        }
    }
}
p('grupos: las páginas juntas son el resultado sin repetir', $todos_p, ids($ord));
// Subcategoría que termina justo al acabar la página: no hay continuación.
$g = opg_oc_grupos_pagina($ord, 1, 'categoria', 30);
p('grupos: corte exacto entre subcategorías, la categoría continúa y la subcategoría no', array($g['grupos'][0]['sub_continua'], $g['grupos'][0]['cat_continua']), array(false, true));
$g = opg_oc_grupos_pagina($ord, 2, 'categoria', 30);
p('grupos: tras el corte exacto, la categoría es continuación y la subcategoría no', array($g['grupos'][0]['cat_nueva'], $g['grupos'][0]['cat_continuacion'], $g['grupos'][0]['sub_continuacion']), array(true, true, false));
p('grupos: página fuera de rango se recorta', opg_oc_grupos_pagina($ord, 99, 'categoria', 48)['pag']['pagina'], 2);
p('grupos: vacío', array(opg_oc_grupos_pagina(array(), 1)['grupos'], opg_oc_grupos_pagina(array(), 1)['pag']['total']), array(array(), 0));
$plano = opg_oc_grupos_pagina(opg_oc_ordenar($grande, 'nombre'), 1, 'nombre', 48);
p('grupos: otro orden da un grupo plano', array(count($plano['grupos']), $plano['grupos'][0]['plano'], count($plano['grupos'][0]['items']), $plano['grupos'][0]['cat_nueva']), array(1, true, 48, false));
p('grupos: la constante es 48', OPG_OC_POR_PAGINA, 48);
$gd = opg_oc_grupos_pagina($ord, 1);
p('grupos: 48 por defecto', count($gd['pag']['items']), 48);

echo ($fallos === 0 ? 'OK' : 'CON FALLOS') . ": filtros del catálogo, {$total} pruebas, {$fallos} fallos\n";
exit($fallos === 0 ? 0 : 1);
