<?php
/**
 * Pruebas de opg_oc_construir (#57) sin base de datos (doble de $db): paginación de 48, página recortada al total,
 * objeto= (en página, oculto, inexistente), filtros, recuentos en las opciones, orden plano, estados, errores,
 * número de consultas y variables que debe tener la plantilla.
 */
define('IN_MYBB', 1);
require __DIR__ . '/../../inc/plugins/lib/objetos_catalogo_vista.php';
require __DIR__ . '/harness_db_falso.php';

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
    t($nombre . ' (no contiene ' . $aguja . ')', strpos($html, $aguja) === false);
}
set_error_handler(function ($n, $m) {
    echo "AVISO PHP: {$m}\n";
    exit(1);
});

// 100 armas "Espadas" (tier 1), 10 consumibles y 1 material; objeto_id con orden alfabético estable.
$db = new DbFalso();
$id = 0;
for ($i = 1; $i <= 100; $i++) {
    $id++;
    $db->catalogo[] = fila_cat(array('id' => (string) $id, 'objeto_id' => 'ESP' . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
        'nombre' => 'Espada ' . str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'tier' => (string) (1 + $i % 3), 'berries' => (string) (100 * $i),
        'exclusivo' => $i % 2 ? '0' : '1'));
    $db->detalle[$id] = fila_det($id);
}
for ($i = 1; $i <= 10; $i++) {
    $id++;
    $db->catalogo[] = fila_cat(array('id' => (string) $id, 'objeto_id' => 'POC' . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
        'nombre' => 'Poción ' . $i, 'categoria' => 'Consumibles', 'subcategoria' => 'Curación', 'tier' => '1', 'oficio' => 'Alquimista',
        'nivel' => '1', 'berriesCrafteo' => '50', 'tiempo_creacion' => '2'));
    $db->detalle[$id] = fila_det($id);
}
$id++;
$db->catalogo[] = fila_cat(array('id' => (string) $id, 'objeto_id' => 'PAR001', 'nombre' => 'Parte de hierro', 'categoria' => 'MATERIALES', 'subcategoria' => 'Partes', 'exclusivo' => '1'));
$db->detalle[$id] = fila_det($id);
$db->inventario = array(array('objeto_id' => 'POC003', 'cantidad' => '4', 'id_objeto' => '103', 'custom' => '0', 'fecha_creacion' => '2024-01-01 00:00:00'));

function visita($entrada, $uid = 0, $staff = false)
{
    global $db;
    $db->sqls = array();
    $r = opg_oc_construir($db, $entrada, array('uid' => $uid, 'es_staff' => $staff));
    $r['n'] = count($db->sqls);
    return $r;
}
function cuenta($html, $aguja)
{
    return substr_count($html, $aguja);
}

// ── Una sola página: todos los objetos, agrupados por categoría ────────────────────────────────────
$r = visita(array());
$v = $r['vars'];
p('sin error', $r['error'], false);
p('visitante: consultas (solo el catálogo: sin Q4 ni Q5)', $r['n'], 1);
p('111 iconos en una sola página', cuenta($v['oc_listado'], '<li class="oc-item">'), 111);
p('sin tarjetas con ficha en línea', cuenta($v['oc_listado'], '<details'), 0);
p('sin ficha abierta sin objeto=', cuenta($v['oc_listado'], 'oc-ficha-fila'), 0);
p('páginas', array($r['pagina'], $r['paginas'], $r['total']), array(1, 1, 111));
p('resumen sin filtros', $v['oc_resumen'], '<div class="ct-resultados-barra"><p class="ct-total">111 objetos</p></div>');
tiene('categoría con total', $v['oc_listado'], '<h2 class="oc-categoria">Consumibles · 10</h2>');
tiene('categoría con total (armas)', $v['oc_listado'], '<h2 class="oc-categoria">Armas · 100</h2>');
tiene('subcategoría con recuento', $v['oc_listado'], '<h3 class="oc-subcategoria">Espadas · 100</h3>');
no_tiene('sin continuaciones', $v['oc_listado'], 'continúa en la página siguiente');
no_tiene('sin continuaciones (texto)', $v['oc_listado'], '(continuación)');
p('sin paginación (compatibilidad: vacía)', $v['oc_paginacion'], '');
p('sin chips de origen (compatibilidad: vacíos)', $v['oc_chips_origen'], '');
no_tiene('sin marcas personales', $v['oc_listado'], 'Lo tienes');
tiene('opciones de categoría con recuento', $v['oc_opciones_categoria'], 'Armas (100)');
tiene('categoría sin objetos deshabilitada', $v['oc_opciones_categoria'], '<option value="Estructuras" disabled>Estructuras (0)</option>');
tiene('select de origen: todos', $v['oc_opciones_origen'], '<option value="">Todos</option>');
tiene('select de origen: recuento de material', $v['oc_opciones_origen'], '>Material de fabricación (');
tiene('select de origen: opción sin etiqueta', $v['oc_opciones_origen'], 'Sin etiqueta (');
tiene('opción de tier', $v['oc_opciones_tier_min'], '<option value="3">Tier 3</option>');
tiene('oficio', $v['oc_opciones_oficio'], 'Alquimista (10)');
p('sin campo de alcance sin sesión', $v['oc_campo_alcance'], '');
p('sin nota ni filtros activos', array($v['oc_nota'], $v['oc_filtros_activos']), array('', ''));
p('sin origen oculto', $v['oc_origen_oculto'], '');
no_tiene('sin ficha en el listado', $v['oc_listado'], 'Descripción del objeto');

// ── pagina se acepta y se ignora; filtros ─────────────────────────────────────────────────────────
foreach (array('3', '99', '2', '0') as $pg) {
    $r = visita(array('pagina' => $pg));
    p("pagina={$pg}: se ignora, 111 iconos", cuenta($r['vars']['oc_listado'], '<li class="oc-item">'), 111);
    p("pagina={$pg}: sin nota de filtro no válido", $r['vars']['oc_nota'], '');
    p("pagina={$pg}: una página", array($r['pagina'], $r['paginas']), array(1, 1));
}
$r = visita(array('categoria' => 'Consumibles', 'pagina' => '1', 'orden' => 'nombre'));
p('filtro de categoría: total', $r['total'], 10);
no_tiene('orden por nombre: sin encabezados', $r['vars']['oc_listado'], '<h2');
no_tiene('orden por nombre: sin subencabezados', $r['vars']['oc_listado'], '<h3');
p('orden por nombre: una cuadrícula', cuenta($r['vars']['oc_listado'], '<ul class="oc-grid">'), 1);
tiene('filtro activo', $r['vars']['oc_filtros_activos'], 'Categoría: Consumibles');
tiene('filtro activo con enlace de limpieza', $r['vars']['oc_filtros_activos'], 'Limpiar todos');
no_tiene('el enlace de quitar filtro no lleva pagina', $r['vars']['oc_filtros_activos'], 'pagina=');
p('resumen con filtros', $r['vars']['oc_resumen'], '<div class="ct-resultados-barra"><p class="ct-total">10 de 111 objetos</p></div>');
tiene('enlace del icono conserva los filtros', $r['vars']['oc_listado'], 'href="/op/objetos.php?categoria=Consumibles&amp;orden=nombre&amp;objeto=POC001#POC001"');
tiene('filtros avanzados cerrados con solo categoría', $r['vars']['oc_avanzados_open'] . '|', '|');
$r = visita(array('origen' => 'material', 'tier_min' => '1'));
tiene('origen conserva el filtro en el formulario (plantilla vigente)', $r['vars']['oc_origen_oculto'], '<input type="hidden" name="origen" value="material">');
tiene('select de origen: opción elegida', $r['vars']['oc_opciones_origen'], '<option value="material" selected>');
p('sin chips de origen aunque haya filtro', $r['vars']['oc_chips_origen'], '');
p('avanzados abiertos con tier', $r['vars']['oc_avanzados_open'], ' open');

// ── Valores manipulados y búsqueda sin resultados ─────────────────────────────────────────────────
$r = visita(array('categoria' => 'Inventada', 'orden' => 'xx', 'tier_min' => '5', 'tier_max' => '2'));
tiene('inválido: nota', $r['vars']['oc_nota'], 'no era válido y se ha restablecido');
p('inválido: se muestra todo', $r['total'], 111);
$r = visita(array('alcance' => 'mios'));
tiene('Mis objetos sin sesión: nota', $r['vars']['oc_nota'], 'Inicia sesión</a> para ver tus objetos');
p('Mis objetos sin sesión: se muestra todo', $r['total'], 111);
$r = visita(array('rareza' => 'dorado'));
tiene('sin resultados: estado', $r['vars']['oc_listado'], 'Ningún objeto coincide con estos filtros.');
no_tiene('sin resultados: sin iconos', $r['vars']['oc_listado'], 'oc-item');
p('sin resultados: sin paginación', $r['vars']['oc_paginacion'], '');
tiene('sin resultados: resumen', $r['vars']['oc_resumen'], '0 de 111 objetos');

// ── Con sesión ────────────────────────────────────────────────────────────────────────────────────
$r = visita(array(), 77);
p('jugador: consultas (inventario y catálogo)', $r['n'], 2);
tiene('jugador: campo de alcance', $r['vars']['oc_campo_alcance'], 'Mis objetos');
$r = visita(array('alcance' => 'mios', 'categoria' => 'Consumibles'), 77);
p('Mis objetos: solo el poseído', $r['total'], 1);
tiene('Mis objetos: marca', $r['vars']['oc_listado'], 'title="Lo tienes" aria-label="Lo tienes"');
$r = visita(array('alcance' => 'mios', 'categoria' => 'Armas'), 77);
tiene('Mis objetos sin resultados', $r['vars']['oc_listado'], 'No tienes ningún objeto que coincida con estos filtros.');

// ── objeto= ───────────────────────────────────────────────────────────────────────────────────────
$r = visita(array('objeto' => 'ESP098'));
$l = $r['vars']['oc_listado'];
p('objeto=: consultas (catálogo, renombres y detalle)', $r['n'], 3);
p('objeto=: sigue siendo una página', array($r['pagina'], $r['paginas'], $r['total']), array(1, 1, 111));
tiene('objeto=: aria-expanded', $l, ' aria-expanded="true">');
p('objeto=: un solo icono destacado', cuenta($l, 'oc-icono--destacado'), 1);
p('objeto=: un solo aria-expanded', cuenta($l, 'aria-expanded'), 1);
p('objeto=: una sola fila de ficha', cuenta($l, '<li class="oc-ficha-fila">'), 1);
t('objeto=: la fila va justo después de su icono', preg_match('#id="ESP098"[^>]*aria-expanded="true">(?:(?!</li>).)*</a></li><li class="oc-ficha-fila"><header class="oc-panel__cabecera#s', $l) === 1);
tiene('objeto=: panel con la descripción', $l, 'Descripción del objeto');
tiene('objeto=: Ver historial', $l, 'Ver historial');
no_tiene('objeto=: sin aviso', $r['vars']['oc_nota'], 'no está en el catálogo');
$r = visita(array('objeto' => 'esp098', 'pagina' => '1'));
tiene('objeto sin distinguir mayúsculas y con pagina que no manda', $r['vars']['oc_listado'], 'id="ESP098"');
p('objeto sin distinguir mayúsculas: ficha abierta', cuenta($r['vars']['oc_listado'], 'oc-ficha-fila'), 1);
$r = visita(array('objeto' => 'ESP098'), 77);
p('objeto= con sesión: consultas (inventario, catálogo, renombres y detalle)', $r['n'], 4);
$r = visita(array('objeto' => 'NOEXISTE', 'categoria' => 'Armas'));
tiene('objeto inexistente: aviso', $r['vars']['oc_nota'], 'El objeto «NOEXISTE» no está en el catálogo.');
p('objeto inexistente: sin ficha', cuenta($r['vars']['oc_listado'], 'oc-ficha-fila'), 0);
$r = visita(array('objeto' => 'POC001', 'categoria' => 'Armas'));
tiene('objeto oculto por filtros: aviso', $r['vars']['oc_nota'], 'oculto por los filtros actuales');
tiene('objeto oculto: enlace sin filtros', $r['vars']['oc_nota'], 'href="/op/objetos.php?objeto=POC001#POC001"');
p('objeto oculto: sin ficha ni detalle (Q4)', array(cuenta($r['vars']['oc_listado'], 'oc-ficha-fila'), $r['n']), array(0, 2));
$r = visita(array('objeto' => '<script>alert(1)</script>'));
no_tiene('objeto hostil escapado', $r['vars']['oc_nota'], '<script>');

// ── sitio desde bburl llega a las imágenes ────────────────────────────────────────────────────────
$db->catalogo[0]['imagen'] = 'https://foro.example/img/a.png';
$db->catalogo[1]['imagen'] = 'https://onepiecegaiden.com/img/b.png';
$r = opg_oc_construir($db, array(), array('uid' => 0, 'sitio' => 'https://foro.example/'));
tiene('sitio de bburl: su imagen sale relativa', $r['vars']['oc_listado'], '<img src="/img/a.png"');
tiene('sitio de bburl: la constante ya no se acorta', $r['vars']['oc_listado'], '<img src="https://onepiecegaiden.com/img/b.png"');
$r = opg_oc_construir($db, array(), array('uid' => 0, 'sitio' => 'no es una url'));
tiene('sitio inválido: se usa la constante', $r['vars']['oc_listado'], '<img src="/img/b.png"');
$r = opg_oc_construir($db, array(), array('uid' => 0));
tiene('sin sitio: se usa la constante', $r['vars']['oc_listado'], '<img src="/img/b.png"');
$db->catalogo[0]['imagen'] = '';
$db->catalogo[1]['imagen'] = '';

// ── Orden plano y staff ───────────────────────────────────────────────────────────────────────────
$r = visita(array('orden' => 'precio_desc'));
p('orden plano: una cuadrícula', cuenta($r['vars']['oc_listado'], '<ul class="oc-grid">'), 1);
tiene('orden activo', $r['vars']['oc_filtros_activos'], 'Orden: Precio de tienda, de mayor a menor');
$r = visita(array('objeto' => 'ESP001'), 5, true);
tiene('staff: fusion_tipo en el panel abierto', $r['vars']['oc_listado'], 'FUSIONCENTINELA');
tiene('staff: Editar en el panel abierto', $r['vars']['oc_listado'], '/op/staff/objetos_modificar.php?objeto_id=');
$r = visita(array('objeto' => 'ESP001'), 5, false);
no_tiene('no staff: sin fusion_tipo', $r['vars']['oc_listado'], 'FUSIONCENTINELA');
$r = visita(array(), 5, true);
no_tiene('staff: el listado ligero no lleva fichas', $r['vars']['oc_listado'], 'FUSIONCENTINELA');

// ── Errores: sin ningún dato parcial ──────────────────────────────────────────────────────────────
foreach (array('Q3' => '/FROM `mybb_op_objetos` WHERE `custom`/', 'Q4' => '/WHERE `id` IN \(/', 'Q1' => '/FROM `mybb_op_inventario`/') as $nombre => $re) {
    $db->fallar = $re;
    $r = visita($nombre === 'Q4' ? array('objeto' => 'ESP098') : array(), 77);
    t("error {$nombre}: error", $r['error'] === true);
    tiene("error {$nombre}: aviso", $r['vars']['oc_listado'], 'role="alert"');
    p("error {$nombre}: sin resumen ni paginación", array($r['vars']['oc_resumen'], $r['vars']['oc_paginacion'], $r['vars']['oc_chips_origen']), array('', '', ''));
    no_tiene("error {$nombre}: sin iconos", $r['vars']['oc_listado'], 'oc-item');
    no_tiene("error {$nombre}: sin datos", implode('', $r['vars']), 'Espada');
}
$db->fallar = null;

// ── Variables que usa la plantilla ────────────────────────────────────────────────────────────────
$plantilla = file_get_contents(__DIR__ . '/../../templates/One_Piece_Gaiden_Templates/op_objetos.html');
preg_match_all('/\{\$(oc_[a-z_]+)\}/', $plantilla, $m);
$r = visita(array());
foreach (array_unique($m[1]) as $nombre) {
    t("la plantilla usa {$nombre}: la construye la librería", array_key_exists($nombre, $r['vars']));
}
foreach (array_keys($r['vars']) as $nombre) {
    // oc_origen_oculto, oc_chips_origen y oc_paginacion siguen definidas (vacías) solo por compatibilidad con la plantilla
    // anterior a la #65; la #66 las retirará.
    $compat = array('oc_origen_oculto', 'oc_chips_origen', 'oc_paginacion');
    t("la librería construye {$nombre}: la plantilla la usa", in_array($nombre, $m[1], true) || in_array($nombre, $compat, true));
}

if ($fallos > 0) {
    echo "FALLARON {$fallos} de {$total} comprobaciones\n";
    exit(1);
}
echo "OK pagina catalogo ({$total} comprobaciones)\n";
