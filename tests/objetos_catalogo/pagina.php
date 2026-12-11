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

// ── Página inicial: 48 de 111, agrupada por categoría ─────────────────────────────────────────────
$r = visita(array());
$v = $r['vars'];
p('sin error', $r['error'], false);
p('visitante: consultas (catálogo, detalle y nombres no hacen falta)', $r['n'], 2);
p('48 tarjetas en la primera página', cuenta($v['oc_listado'], '<details class="oc-objeto'), 48);
p('páginas', array($r['pagina'], $r['paginas'], $r['total']), array(1, 3, 111));
tiene('resumen', $v['oc_resumen'], 'Mostrando 1 a 48 de 111 objetos');
tiene('categoría con total', $v['oc_listado'], '<h2 class="oc-categoria">Consumibles · 10</h2>');
tiene('paginación siguiente', $v['oc_paginacion'], 'href="/op/objetos.php?pagina=2"');
tiene('paginación sin anterior', $v['oc_paginacion'], 'Página 1 de 3');
no_tiene('sin marcas personales', $v['oc_listado'], 'Lo tienes');
tiene('opciones de categoría con recuento', $v['oc_opciones_categoria'], 'Armas (100)');
tiene('categoría sin objetos deshabilitada', $v['oc_opciones_categoria'], '<option value="Estructuras" disabled>Estructuras (0)</option>');
tiene('chip todos con total', $v['oc_chips_origen'], 'Todos <span class="ho-chip-accion__n">111</span>');
tiene('opción de tier', $v['oc_opciones_tier_min'], '<option value="3">Tier 3</option>');
tiene('oficio', $v['oc_opciones_oficio'], 'Alquimista (10)');
p('sin campo de alcance sin sesión', $v['oc_campo_alcance'], '');
p('sin nota ni filtros activos', array($v['oc_nota'], $v['oc_filtros_activos']), array('', ''));
p('sin origen oculto', $v['oc_origen_oculto'], '');
tiene('detalle de la ficha', $v['oc_listado'], 'Descripción del objeto');

// ── Páginas, recorte y filtros que reinician la página ────────────────────────────────────────────
$r = visita(array('pagina' => '3'));
tiene('última página: resumen', $r['vars']['oc_resumen'], 'Mostrando 97 a 111 de 111 objetos');
p('última página: 15 tarjetas', cuenta($r['vars']['oc_listado'], '<details class="oc-objeto'), 15);
$r = visita(array('pagina' => '99'));
p('página fuera de rango: recortada al total', $r['pagina'], 3);
tiene('página fuera de rango: aviso', $r['vars']['oc_nota'], 'La página pedida no existe. Se muestra la última (3).');
tiene('página fuera de rango: anterior', $r['vars']['oc_paginacion'], 'rel="prev" href="/op/objetos.php?pagina=2"');
$r = visita(array('pagina' => '2'));
tiene('categoría continúa', $r['vars']['oc_listado'], '(continuación)');
tiene('categoría continúa: aviso', $r['vars']['oc_listado'], 'continúa en la página siguiente');
$r = visita(array('categoria' => 'Consumibles', 'pagina' => '1', 'orden' => 'nombre'));
p('filtro de categoría: total', $r['total'], 10);
no_tiene('orden por nombre: sin encabezados', $r['vars']['oc_listado'], '<h2');
tiene('filtro activo', $r['vars']['oc_filtros_activos'], 'Categoría: Consumibles');
tiene('filtro activo con enlace de limpieza', $r['vars']['oc_filtros_activos'], 'Limpiar todos');
tiene('resumen con filtros', $r['vars']['oc_resumen'], 'de 10 objetos · 111 en el catálogo');
tiene('filtros avanzados cerrados con solo categoría', $r['vars']['oc_avanzados_open'] . '|', '|');
$r = visita(array('origen' => 'material', 'tier_min' => '1'));
tiene('origen conserva el filtro en el formulario', $r['vars']['oc_origen_oculto'], '<input type="hidden" name="origen" value="material">');
tiene('chip de origen activo', $r['vars']['oc_chips_origen'], 'ho-chip-accion--activa');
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
no_tiene('sin resultados: sin tarjetas', $r['vars']['oc_listado'], '<details class="oc-objeto');
p('sin resultados: sin paginación', $r['vars']['oc_paginacion'], '');
tiene('sin resultados: resumen', $r['vars']['oc_resumen'], '0 objetos');

// ── Con sesión ────────────────────────────────────────────────────────────────────────────────────
$r = visita(array(), 77);
p('jugador: consultas (inventario, catálogo y detalle)', $r['n'], 3);
tiene('jugador: campo de alcance', $r['vars']['oc_campo_alcance'], 'Mis objetos');
$r = visita(array('alcance' => 'mios', 'categoria' => 'Consumibles'), 77);
p('Mis objetos: solo el poseído', $r['total'], 1);
tiene('Mis objetos: marca', $r['vars']['oc_listado'], 'Lo tienes');
tiene('Mis objetos: cantidad', $r['vars']['oc_listado'], '(4 copias)');
$r = visita(array('alcance' => 'mios', 'categoria' => 'Armas'), 77);
tiene('Mis objetos sin resultados', $r['vars']['oc_listado'], 'No tienes ningún objeto que coincida con estos filtros.');

// ── objeto= ───────────────────────────────────────────────────────────────────────────────────────
$r = visita(array('objeto' => 'ESP098'));
p('objeto lejano: página 3', $r['pagina'], 3);
$r2 = visita(array('objeto' => 'ESP098'));
tiene('objeto lejano: tarjeta abierta y destacada', $r2['vars']['oc_listado'], 'id="ESP098" open>');
tiene('objeto lejano: clase destacada', $r2['vars']['oc_listado'], 'oc-objeto--destacado" id="ESP098"');
p('solo una tarjeta abierta', cuenta($r2['vars']['oc_listado'], ' open>'), 1);
no_tiene('objeto lejano: sin aviso', $r2['vars']['oc_nota'], 'no está en el catálogo');
$r = visita(array('objeto' => 'esp098', 'pagina' => '1'));
p('objeto sin distinguir mayúsculas y con pagina que no manda', $r['pagina'], 3);
$r = visita(array('objeto' => 'NOEXISTE', 'categoria' => 'Armas'));
tiene('objeto inexistente: aviso', $r['vars']['oc_nota'], 'El objeto «NOEXISTE» no está en el catálogo.');
$r = visita(array('objeto' => 'POC001', 'categoria' => 'Armas'));
tiene('objeto oculto por filtros: aviso', $r['vars']['oc_nota'], 'oculto por los filtros actuales');
tiene('objeto oculto: enlace sin filtros', $r['vars']['oc_nota'], 'href="/op/objetos.php?objeto=POC001#POC001"');
p('objeto oculto: la página sigue siendo la pedida', $r['pagina'], 1);
$r = visita(array('objeto' => '<script>alert(1)</script>'));
no_tiene('objeto hostil escapado', $r['vars']['oc_nota'], '<script>');

// ── Orden plano y staff ───────────────────────────────────────────────────────────────────────────
$r = visita(array('orden' => 'precio_desc'));
p('orden plano: una cuadrícula', cuenta($r['vars']['oc_listado'], '<ul class="oc-grid">'), 1);
tiene('orden activo', $r['vars']['oc_filtros_activos'], 'Orden: Precio de tienda, de mayor a menor');
$r = visita(array(), 5, true);
tiene('staff: fusion_tipo', $r['vars']['oc_listado'], 'FUSIONCENTINELA');
tiene('staff: Editar', $r['vars']['oc_listado'], '/op/staff/objetos_modificar.php?objeto_id=');
$r = visita(array(), 5, false);
no_tiene('no staff: sin fusion_tipo', $r['vars']['oc_listado'], 'FUSIONCENTINELA');

// ── Errores: sin ningún dato parcial ──────────────────────────────────────────────────────────────
foreach (array('Q3' => '/FROM `mybb_op_objetos` WHERE `custom`/', 'Q4' => '/WHERE `id` IN \(/', 'Q1' => '/FROM `mybb_op_inventario`/') as $nombre => $re) {
    $db->fallar = $re;
    $r = visita(array(), 77);
    t("error {$nombre}: error", $r['error'] === true);
    tiene("error {$nombre}: aviso", $r['vars']['oc_listado'], 'role="alert"');
    p("error {$nombre}: sin resumen ni paginación", array($r['vars']['oc_resumen'], $r['vars']['oc_paginacion'], $r['vars']['oc_chips_origen']), array('', '', ''));
    no_tiene("error {$nombre}: sin tarjetas", $r['vars']['oc_listado'], 'oc-objeto');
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
    t("la librería construye {$nombre}: la plantilla la usa", in_array($nombre, $m[1], true));
}

if ($fallos > 0) {
    echo "FALLARON {$fallos} de {$total} comprobaciones\n";
    exit(1);
}
echo "OK pagina catalogo ({$total} comprobaciones)\n";
