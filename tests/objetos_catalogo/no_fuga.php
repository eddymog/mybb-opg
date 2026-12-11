<?php
/**
 * No fuga e integración de la plantilla del catálogo de objetos (#57), sin base de datos (doble de $db).
 *
 *  1. Evalúa la plantilla `op_objetos` como MyBB (addslashes y eval) con datos hostiles ({$ y ${ en nombre, descripción,
 *     subcategoría, oficio, búsqueda, nombre de personaje...) y comprueba que la página es exactamente la plantilla con
 *     cada variable sustituida por su valor: nada de lo que viene de la base ni de la URL se interpreta.
 *  2. Centinelas sobre la salida completa de opg_oc_construir: un visitante no ve fusion_tipo, engastes, la razón o el
 *     staff de la auditoría, el UID de `crafteo_usuarios`, ni filas excluidas (LLST001, NEKA, CFF010, Transportes, custom=1).
 *     El staff sí ve los dos campos reservados (control).
 */
define('IN_MYBB', 1);
require __DIR__ . '/../../inc/plugins/lib/objetos_catalogo_vista.php';
require __DIR__ . '/harness_db_falso.php';

$fallos = 0;
$total = 0;
function t($nombre, $cond)
{
    global $fallos, $total;
    $total++;
    if (!$cond) {
        $fallos++;
        echo "FALLO {$nombre}\n";
    }
}
function tiene($nombre, $html, $aguja)
{
    t($nombre . ' (contiene ' . $aguja . ')', strpos($html, $aguja) !== false);
}
function no_tiene($nombre, $html, $aguja)
{
    t($nombre . ' (no contiene ' . $aguja . ')', strpos($html, $aguja) === false);
}
set_error_handler(function ($n, $m) {
    echo "AVISO PHP: {$m}\n";
    exit(1);
});

$plantilla = __DIR__ . '/../../templates/One_Piece_Gaiden_Templates/op_objetos.html';
$hostil = '{$mybb->user[\'username\']} ${x} {$db} "comillas" \\n \\\\ \' $ <b>negrita</b> `tick`';

$db = new DbFalso();
$db->fichas = array(352 => 'Nami {$mybb} ${y}', 1044 => 'Sanji');
$db->catalogo = array(
    fila_cat(array('id' => '1', 'objeto_id' => 'HOS001', 'nombre' => 'Hostil ' . $hostil, 'subcategoria' => 'Sub ' . $hostil, 'categoria' => 'Armas',
        'imagen' => 'javascript:alert(1)', 'oficio' => 'Oficio ' . $hostil, 'nivel' => '2', 'berriesCrafteo' => '100', 'tiempo_creacion' => '5',
        'crafteo_usuarios' => '9990777,352', 'exclusivo' => '1')),
    fila_cat(array('id' => '2', 'objeto_id' => 'VIS002', 'nombre' => 'Invisible visible', 'invisible' => '1', 'categoria' => 'Especiales', 'subcategoria' => 'Raros')),
    fila_cat(array('id' => '3', 'objeto_id' => 'NEG003', 'nombre' => 'Negro', 'negro' => '1', 'negro_berries' => '500000', 'tier' => '3', 'exclusivo' => '1', 'categoria' => 'Consumibles', 'subcategoria' => 'Pociones')),
    fila_cat(array('id' => '4', 'objeto_id' => '12-Unica', 'nombre' => 'Única', 'exclusivo' => '1', 'tier' => '4')),
    // Filas que no deben salir aunque lleguen.
    fila_cat(array('id' => '5', 'objeto_id' => 'LLST001', 'nombre' => 'EXCLUIDOLLST')),
    fila_cat(array('id' => '6', 'objeto_id' => 'NEKA', 'nombre' => 'EXCLUIDONEKA')),
    fila_cat(array('id' => '7', 'objeto_id' => 'CFF010X', 'nombre' => 'EXCLUIDOCFF')),
    fila_cat(array('id' => '8', 'objeto_id' => 'TRA001', 'nombre' => 'EXCLUIDOTRANSPORTE', 'categoria' => 'Transportes')),
    fila_cat(array('id' => '9', 'objeto_id' => 'HOS001-77-1', 'nombre' => 'EXCLUIDACOPIA', 'custom' => '1')),
);
foreach (array(1, 2, 3, 4, 5, 6, 7, 8, 9) as $i) {
    $db->detalle[$i] = fila_det($i, $i === 1 ? array('descripcion' => 'Desc ' . $hostil, 'efecto' => 'Efecto ' . $hostil) : array());
}
$db->inventario = array(array('objeto_id' => 'HOS001', 'cantidad' => '2', 'id_objeto' => '1', 'custom' => '0', 'fecha_creacion' => '2024-01-01 00:00:00'));

/** Una visita completa: variables, página evaluada y esperada. */
function visita_hostil($entrada, $sesion)
{
    global $db, $plantilla;
    $r = opg_oc_construir($db, $entrada, $sesion);
    $evaluada = evaluar_plantilla($plantilla, $r['vars']);
    $esperada = pagina_esperada($plantilla, $r['vars']);
    return array('r' => $r, 'pagina' => $evaluada, 'esperada' => $esperada);
}

$escenarios = array(
    'visitante' => array(array(), array('uid' => 0)),
    'visitante con búsqueda hostil' => array(array('q' => $hostil, 'subcategoria' => $hostil, 'oficio' => $hostil), array('uid' => 0)),
    'visitante con objeto hostil' => array(array('objeto' => $hostil), array('uid' => 0)),
    'visitante con objeto real' => array(array('objeto' => 'HOS001'), array('uid' => 0)),
    'visitante con valores raros' => array(array('categoria' => array('x'), 'orden' => '{$mybb}', 'pagina' => '${x}', 'tier_min' => '9', 'tier_max' => '1'), array('uid' => 0)),
    'jugador' => array(array(), array('uid' => 77)),
    'jugador con Mis objetos' => array(array('alcance' => 'mios'), array('uid' => 77)),
    'staff' => array(array(), array('uid' => 5, 'es_staff' => true)),
    'staff con objeto' => array(array('objeto' => 'HOS001'), array('uid' => 5, 'es_staff' => true)),
    'jugador con objeto' => array(array('objeto' => 'HOS001'), array('uid' => 77)),
);
$paginas = array();
foreach ($escenarios as $nombre => $e) {
    $v = visita_hostil($e[0], $e[1]);
    $paginas[$nombre] = $v['pagina'];
    t($nombre . ': sin error de lectura', $v['r']['error'] === false);
    t($nombre . ': la plantilla evaluada es la esperada (nada se interpreta)', $v['pagina'] === $v['esperada']);
    no_tiene($nombre . ': sin JSON.parse', $v['pagina'], 'JSON.parse');
    no_tiene($nombre . ': sin objetos_array_json', $v['pagina'], 'objetos_array_json');
}

// Los datos hostiles llegan escapados y completos: una sola vez, sin interpretarse.
$p = $paginas['visitante'];
tiene('nombre hostil escapado', $p, 'Hostil {$mybb-&gt;user[&#039;username&#039;]} ${x} {$db} &quot;comillas&quot;');
no_tiene('sin etiqueta b crudo', $p, '<b>negrita</b>');
$p = $paginas['visitante con búsqueda hostil'];
tiene('búsqueda hostil en el campo', $p, 'value="{$mybb-&gt;user[&#039;username&#039;]} ${x} {$db} &quot;comillas&quot;');
no_tiene('búsqueda hostil sin comillas sueltas', $p, 'value="{$mybb->user');

// ── No fuga de datos reservados y de filas excluidas ───────────────────────────────────────────────
$centinelas = array('FUSIONCENTINELA', '9990777', 'RAZONCENTINELA', 'STAFFCENTINELA', 'EXCLUIDOLLST', 'EXCLUIDONEKA', 'EXCLUIDOCFF',
    'EXCLUIDOTRANSPORTE', 'EXCLUIDACOPIA', 'LLST001', 'CFF010X', 'TRA001');
foreach (array('visitante', 'visitante con objeto real', 'jugador', 'jugador con objeto', 'jugador con Mis objetos', 'staff', 'staff con objeto') as $nombre) {
    foreach ($centinelas as $c) {
        if ($nombre === 'staff con objeto' && $c === 'FUSIONCENTINELA') {
            continue;
        }
        no_tiene($nombre, $paginas[$nombre], $c);
    }
}
foreach (array('Fusión', 'Engastes', 'Solo staff', 'Editar') as $c) {
    no_tiene('visitante sin ' . $c, $paginas['visitante'], $c);
    no_tiene('visitante con objeto sin ' . $c, $paginas['visitante con objeto real'], $c);
    no_tiene('jugador sin ' . $c, $paginas['jugador'], $c);
    no_tiene('jugador con objeto sin ' . $c, $paginas['jugador con objeto'], $c);
}
// El listado ligero nunca lleva la ficha: ni siquiera para el staff.
no_tiene('staff: el listado ligero sin fusion_tipo', $paginas['staff'], 'FUSIONCENTINELA');
no_tiene('staff: el listado ligero sin Editar', $paginas['staff'], 'Editar');
tiene('staff ve fusion_tipo en el panel abierto', $paginas['staff con objeto'], 'FUSIONCENTINELA');
tiene('staff ve Editar en el panel abierto', $paginas['staff con objeto'], 'Editar');
tiene('staff ve Solo staff en el panel abierto', $paginas['staff con objeto'], 'Solo staff');
no_tiene('UID de la receta no se pinta para el staff', $paginas['staff con objeto'], '9990777');
tiene('nombre de la receta exclusiva en el panel abierto', $paginas['visitante con objeto real'], 'Nami {$mybb} ${y}');
tiene('descripción hostil escapada en el panel abierto', $paginas['visitante con objeto real'], 'Desc {$mybb-&gt;user[&#039;username&#039;]} ${x}');
t('el panel abierto es uno solo', substr_count($paginas['visitante con objeto real'], 'oc-ficha-fila') === 1);
t('sin objeto= no hay panel', substr_count($paginas['visitante'], 'oc-ficha-fila') === 0);

// Los invisibles salen con su etiqueta; ningún visitante necesita sesión para ver el catálogo.
tiene('invisible visible para visitante', $paginas['visitante'], 'Invisible visible');
no_tiene('sin mercado negro para visitante', strtolower($paginas['visitante']), 'mercado negro');
no_tiene('sin precio de mercado negro', $paginas['visitante'], '500.000');
no_tiene('sin fa-mask', $paginas['visitante'], 'fa-mask');
tiene('creación única para visitante', $paginas['visitante'], 'title="Creación única"');
no_tiene('sin marcas personales para visitante', $paginas['visitante'], 'Lo tienes');
tiene('marca personal para jugador', $paginas['jugador'], 'Lo tienes');

// Estado de error de lectura: ningún dato parcial.
$db->fallar = '/WHERE `id` IN \(/';
$v = visita_hostil(array('objeto' => 'HOS001'), array('uid' => 0));
t('error de Q4: error', $v['r']['error'] === true);
tiene('error de Q4: aviso', $v['pagina'], 'No se pudo cargar el catálogo');
no_tiene('error de Q4: sin datos', $v['pagina'], 'Hostil');
no_tiene('error de Q4: sin iconos', $v['r']['vars']['oc_listado'], 'oc-item');
no_tiene('error de Q4: sin resumen', $v['pagina'], '<p class="ct-total"');
$db->fallar = '/FROM `mybb_op_objetos` WHERE `custom`/';
$v = visita_hostil(array(), array('uid' => 0));
t('error de Q3: error', $v['r']['error'] === true);
no_tiene('error de Q3: sin datos', $v['pagina'], 'Hostil');
$db->fallar = null;

// El manejador global de headerinclude secuestra .item-outer, .tooltiptext y .tooltip: nunca en el HTML del catálogo.
foreach (array('visitante', 'visitante con objeto real', 'staff con objeto', 'jugador con objeto') as $nombre) {
    $r1 = opg_oc_construir($db, $escenarios[$nombre][0], $escenarios[$nombre][1]);
    preg_match_all('/class="([^"]*)"/', $r1['vars']['oc_listado'], $cl);
    $prohibidas = array();
    foreach ($cl[1] as $lc) {
        foreach (preg_split('/\s+/', $lc) as $c1) {
            if (in_array($c1, array('item-outer', 'tooltiptext', 'item-tooltip', 'tooltip'), true)) {
                $prohibidas[] = $c1;
            }
        }
    }
    t($nombre . ': ninguna clase capturada por headerinclude', $prohibidas === array());
    no_tiene($nombre . ': el listado no menciona mercado negro', strtolower($r1['vars']['oc_listado']), 'mercado negro');
}

// ── Comprobaciones estáticas de CSS de la plantilla ────────────────────────────────────────────────
$css = file_get_contents($plantilla);
t('foco del resumen: contorno interior (el halo exterior lo recorta overflow:hidden)',
    preg_match('/\.oc-resumen:focus-visible\s*\{[^}]*outline:\s*3px solid[^}]*outline-offset:\s*-3px[^}]*box-shadow:\s*none/', $css) === 1);
t('foco de los enlaces de la ficha: contorno',
    preg_match('/\.oc-objeto \.oc-ficha :focus-visible\s*\{[^}]*outline:\s*3px solid[^}]*box-shadow:\s*none/', $css) === 1);
t('respaldo de :has separado: regla propia de .oc-item--abierto',
    preg_match('/^\s*\.oc-item--abierto\s*\{\s*grid-column:\s*1 \/ -1;\s*\}/m', $css) === 1);
t('regla :has propia', preg_match('/^\s*\.oc-item:has\(> \.oc-objeto\[open\]\)\s*\{\s*grid-column:\s*1 \/ -1;\s*\}/m', $css) === 1);
t('ninguna regla junta :has con la clase de respaldo', preg_match('/\.oc-item--abierto\s*,[^{]*:has\(/', $css) === 0);

if ($fallos > 0) {
    echo "FALLARON {$fallos} de {$total} comprobaciones\n";
    exit(1);
}
echo "OK no fuga catalogo ({$total} comprobaciones)\n";
