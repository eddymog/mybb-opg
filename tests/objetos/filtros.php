<?php
/**
 * Pruebas puras de la página del historial de objetos (#50): validación de parámetros, URL, filtros, búsqueda con
 * alias y nombres, chips y recuentos, filtros activos, paginación, resumen, estados y días. Sin base de datos (la
 * consulta y la página completa se prueban en consulta_db.php).
 */
define('IN_MYBB', 1);
require __DIR__ . '/../../inc/plugins/lib/objetos_historial_vista.php';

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
function tiene($texto, $aguja)
{
    return strpos((string) $texto, $aguja) !== false;
}
set_error_handler(function ($n, $m) {
    global $fallos, $total;
    $total++;
    $fallos++;
    echo "FALLO aviso de PHP: {$m}\n";
    return true;
});

// ── Parámetros ───────────────────────────────────────────────────────────────────────────────────
$neutros = opg_objetos_vh_neutros();
$r = opg_objetos_vh_leer_parametros(array(), false, false);
p('parametros: vacío da neutros, sin avisos', array($r['filtros'], $r['invalido'], $r['pide_sesion']), array($neutros, false, false));
$r = opg_objetos_vh_leer_parametros(array('q' => '  katana  ', 'periodo' => '30', 'accion' => 'modificado', 'orden' => 'antiguos', 'categoria' => 'armas',
    'subcategoria' => 'Armas de Filo', 'tier' => '03', 'campo' => 'precio', 'autor' => 'Gretta', 'formato' => 'legacy', 'alcance' => 'mios', 'pagina' => '4'), false, true);
p('parametros: todos válidos', $r['filtros'], array('q' => 'katana', 'periodo' => '30', 'accion' => 'modificado', 'orden' => 'antiguos', 'categoria' => 'Armas',
    'subcategoria' => 'Armas de Filo', 'tier' => '3', 'campo' => 'precio', 'autor' => 'Gretta', 'formato' => 'legacy', 'alcance' => 'mios', 'cambio' => 0, 'pagina' => 4));
p('parametros: válidos no avisan', array($r['invalido'], $r['pide_sesion']), array(false, false));

$malos = array(
    'categoria' => "Armas' OR 1=1", 'periodo' => '999', 'tier' => 'abc', 'accion' => 'borrar', 'orden' => 'x', 'formato' => 'otro', 'campo' => 'no_existe',
    'alcance' => 'todos o mios', 'subcategoria' => str_repeat('a', 81), 'autor' => "mal\x01autor",
);
foreach ($malos as $k => $v) {
    $r = opg_objetos_vh_leer_parametros(array($k => $v), true, true);
    p("parametros: {$k} inválido vuelve al neutro y avisa", array($r['filtros'][$k], $r['invalido']), array($neutros[$k], true));
}
p('parametros: tier de tres cifras', opg_objetos_vh_leer_parametros(array('tier' => '123'))['invalido'], true);
p('parametros: tier negativo', opg_objetos_vh_leer_parametros(array('tier' => '-1'))['invalido'], true);
$r = opg_objetos_vh_leer_parametros(array('q' => array('a'), 'periodo' => array('7'), 'categoria' => array('Armas'), 'cambio' => array(1), 'pagina' => array(2)));
p('parametros: arrays se tratan como vacíos y avisan', array($r['filtros'], $r['invalido']), array($neutros, true));
p('parametros: UTF-8 inválido en autor', opg_objetos_vh_leer_parametros(array('autor' => "\xff\xfe"))['invalido'], true);
p('parametros: q con UTF-8 inválido queda vacía', opg_objetos_vh_leer_parametros(array('q' => "\xff\xfe"))['filtros']['q'], '');
p('parametros: q recorta a 120 caracteres', mb_strlen(opg_objetos_vh_leer_parametros(array('q' => str_repeat('ñ', 300)))['filtros']['q'], 'UTF-8'), 120);
p('parametros: q sin caracteres de control', opg_objetos_vh_leer_parametros(array('q' => "a\x00b\nc"))['filtros']['q'], 'a b c');
p('parametros: subcategoría inexistente pero con forma válida no avisa', opg_objetos_vh_leer_parametros(array('subcategoria' => 'Inventada'))['invalido'], false);

// campo=reservado: solo staff.
$r = opg_objetos_vh_leer_parametros(array('campo' => 'reservado'), false, true);
p('parametros: campo=reservado sin staff', array($r['filtros']['campo'], $r['invalido']), array('', true));
$r = opg_objetos_vh_leer_parametros(array('campo' => 'reservado'), true, true);
p('parametros: campo=reservado con staff', array($r['filtros']['campo'], $r['invalido']), array('reservado', false));
p('parametros: nueve grupos para staff, ocho para el resto', array(count(opg_objetos_vh_grupos_filtro(true)), count(opg_objetos_vh_grupos_filtro(false)),
    isset(opg_objetos_vh_grupos_filtro(false)['reservado']), isset(opg_objetos_vh_grupos_filtro(false)['mercado_negro'])), array(9, 8, false, true));
// alcance=mios sin sesión: neutro y nota de inicio de sesión (no es "filtro no válido").
$r = opg_objetos_vh_leer_parametros(array('alcance' => 'mios'), false, false);
p('parametros: alcance=mios sin sesión', array($r['filtros']['alcance'], $r['invalido'], $r['pide_sesion']), array('todos', false, true));
// cambio=N: se ignora el resto y no hay avisos.
$r = opg_objetos_vh_leer_parametros(array('cambio' => '123', 'q' => 'x', 'categoria' => 'mal', 'alcance' => 'mios'), false, false);
p('parametros: cambio ignora el resto', array($r['filtros'], $r['invalido'], $r['pide_sesion']), array(array_merge($neutros, array('cambio' => 123)), false, false));
p('parametros: cambio inválido queda ausente', array(opg_objetos_vh_leer_parametros(array('cambio' => '0'))['filtros']['cambio'], opg_objetos_vh_leer_parametros(array('cambio' => '1; DROP'))['filtros']['cambio'],
    opg_objetos_vh_leer_parametros(array('cambio' => '-5'))['filtros']['cambio']), array(0, 0, 0));
p('parametros: pagina inválida es 1', array(opg_objetos_vh_leer_parametros(array('pagina' => '0'))['filtros']['pagina'], opg_objetos_vh_leer_parametros(array('pagina' => 'x'))['filtros']['pagina']), array(1, 1));
p('parametros: avanzados activos', array(opg_objetos_vh_avanzados_activos($neutros), opg_objetos_vh_avanzados_activos(array_merge($neutros, array('tier' => '2'))),
    opg_objetos_vh_avanzados_activos(array_merge($neutros, array('q' => 'a', 'accion' => 'creado', 'periodo' => '7')))), array(false, true, false));
p('parametros: hay filtros (el periodo y el orden no cuentan)', array(opg_objetos_vh_hay_filtros($neutros), opg_objetos_vh_hay_filtros(array_merge($neutros, array('periodo' => '7', 'orden' => 'antiguos'))),
    opg_objetos_vh_hay_filtros(array_merge($neutros, array('accion' => 'creado')))), array(false, false, true));

// ── URL ──────────────────────────────────────────────────────────────────────────────────────────
p('url: sin filtros', opg_objetos_vh_url($neutros), '/op/historial_objetos.php');
p('url: omite neutros, cambio y página 1', opg_objetos_vh_url(array_merge($neutros, array('cambio' => 5, 'pagina' => 1, 'accion' => 'creado'))), '/op/historial_objetos.php?accion=creado');
p('url: &amp; en HTML y & plano', array(opg_objetos_vh_url(array_merge($neutros, array('q' => 'a b', 'tier' => '2', 'pagina' => 3))),
    opg_objetos_vh_url(array_merge($neutros, array('q' => 'a b', 'tier' => '2', 'pagina' => 3)), array(), false)),
    array('/op/historial_objetos.php?q=a+b&amp;tier=2&amp;pagina=3', '/op/historial_objetos.php?q=a+b&tier=2&pagina=3'));
p('url: valores hostiles codificados', opg_objetos_vh_url(array_merge($neutros, array('q' => '"><script>')), array(), false), '/op/historial_objetos.php?q=%22%3E%3Cscript%3E');
p('url: sobre sustituye', opg_objetos_vh_url(array_merge($neutros, array('accion' => 'creado', 'pagina' => 4)), array('accion' => 'todas', 'pagina' => 1)), '/op/historial_objetos.php');

// ── Datos de prueba ──────────────────────────────────────────────────────────────────────────────
function fila($o = array())
{
    $base = array('id' => 5123, 'custom' => 0, 'objeto_id' => 'KAT001', 'nombre' => 'Katana Kiku', 'categoria' => 'Armas',
        'subcategoria' => 'Armas de Filo', 'tier' => 2, 'dano' => '12+[FUEx1]', 'bloqueo' => '', 'efecto' => '', 'alcance' => '',
        'escalado' => '', 'requisitos' => '', 'berries' => 5000, 'comerciable' => 0, 'oficio' => '', 'nivel' => 0, 'berriesCrafteo' => 0,
        'tiempo_creacion' => 0, 'desbloquear' => 0, 'crafteo_usuarios' => '', 'espacios' => 1, 'cantidadMaxima' => 1,
        'descripcion' => 'Una katana.', 'imagen' => 'https://e.test/a.png', 'imagen_avatar' => '', 'imagen_id' => 2, 'editable' => 0,
        'exclusivo' => 0, 'invisible' => 0, 'negro' => 0, 'negro_berries' => 9999999, 'fusion_tipo' => '', 'engastes' => 0);
    return array_merge($base, $o);
}
function reg($antes, $despues, $audit, $tiempo, $autor = 'Gretta')
{
    $payload = opg_objetos_cambio_construir($antes, $despues, array('origen' => 'objetos_modificar', 'autor' => $autor));
    $m = opg_objetos_interpretar_log(opg_objetos_cambio_serializar($payload), $autor);
    $m['audit_id'] = $audit;
    $m['tiempo'] = $tiempo;
    return $m;
}
$VIS = opg_objetos_visor(0, false);
$STA = opg_objetos_visor(1, true);
$mapa_vacio = opg_objetos_alias_construir(array());
$kat = fila();
$modelos = array(
    reg($kat, fila(array('dano' => '14+[FUEx1]')), 100, '2026-12-05 10:32:00'),
    reg($kat, fila(array('berries' => 6000)), 101, '2026-12-06 11:00:00', 'Nami'),
    reg($kat, fila(array('objeto_id' => 'KATF001')), 102, '2026-12-07 09:00:00'),
    reg(null, fila(array('id' => 6001, 'objeto_id' => 'POC001', 'nombre' => 'Pocion', 'categoria' => 'Consumibles', 'subcategoria' => 'Curacion', 'tier' => 1, 'dano' => '')), 103, '2026-12-08 12:00:00'),
    reg(fila(array('id' => 7001, 'objeto_id' => 'ESC001', 'nombre' => 'Escudo', 'categoria' => 'Armas', 'subcategoria' => 'Escudos', 'tier' => 3, 'crafteo_usuarios' => '352')),
        fila(array('id' => 7001, 'objeto_id' => 'ESC001', 'nombre' => 'Escudo', 'categoria' => 'Armas', 'subcategoria' => 'Escudos', 'tier' => 3, 'crafteo_usuarios' => '352,1044')), 105, '2026-12-09 08:00:00'),
);
$ant = opg_objetos_interpretar_log("Objeto HAC001 (modificado por Gretta):\nnombre=Hacha, categoria=Armas, subcategoria=Hachas.", 'Gretta');
$ant['audit_id'] = 104;
$ant['tiempo'] = '2026-11-20 10:00:00';
$modelos[] = $ant;
$items = array();
foreach ($modelos as $m) {
    $v = opg_objetos_hist_vista($m, $VIS);
    p('datos: la vista de ' . $m['audit_id'] . ' existe', $v !== null, true);
    $obj = $m['formato'] === 'legacy' ? 0 : (int) $m['id_objeto'];
    $items[] = opg_objetos_vh_item($v, $obj, null, array('352' => 'Zoro Roronoa', '1044' => 'Sanji'));
}
function ids($lista)
{
    return array_map(function ($it) {
        return $it['v']['audit_id'];
    }, $lista);
}
function f($o = array())
{
    return array_merge(opg_objetos_vh_neutros(), $o);
}

// ── Tipos de acción ──────────────────────────────────────────────────────────────────────────────
p('accion de tipo: nuevo en catálogo cuenta como nuevo y deja catálogo como actualizado', array(opg_objetos_vh_accion_de_tipo('nuevo_catalogo'), opg_objetos_vh_accion_de_tipo('deja_catalogo'),
    opg_objetos_vh_accion_de_tipo('antiguo_alta'), opg_objetos_vh_accion_de_tipo('antiguo_retirada'), opg_objetos_vh_accion_de_tipo('renombrado')), array('creado', 'modificado', 'creado', 'retirado', 'renombrado'));
p('tipos de las vistas', array_map(function ($it) {
    return $it['v']['tipo'];
}, $items), array('actualizacion', 'actualizacion', 'renombrado', 'alta', 'actualizacion', 'antiguo_actualizacion'));

// ── Filtros ──────────────────────────────────────────────────────────────────────────────────────
p('filtrar: neutros devuelve todo', ids(opg_objetos_vh_filtrar($items, f())), array(100, 101, 102, 103, 105, 104));
p('filtrar: accion=creado', ids(opg_objetos_vh_filtrar($items, f(array('accion' => 'creado')))), array(103));
p('filtrar: accion=modificado incluye antiguos', ids(opg_objetos_vh_filtrar($items, f(array('accion' => 'modificado')))), array(100, 101, 105, 104));
p('filtrar: accion=renombrado', ids(opg_objetos_vh_filtrar($items, f(array('accion' => 'renombrado')))), array(102));
p('filtrar: accion=retirado sin retiradas', ids(opg_objetos_vh_filtrar($items, f(array('accion' => 'retirado')))), array());
p('filtrar: formato=legacy', ids(opg_objetos_vh_filtrar($items, f(array('formato' => 'legacy')))), array(104));
p('filtrar: formato=estructurado', ids(opg_objetos_vh_filtrar($items, f(array('formato' => 'estructurado')))), array(100, 101, 102, 103, 105));
p('filtrar: categoria', ids(opg_objetos_vh_filtrar($items, f(array('categoria' => 'Consumibles')))), array(103));
p('filtrar: categoria sin mayúsculas', ids(opg_objetos_vh_filtrar($items, f(array('categoria' => 'consumibles')))), array(103));
p('filtrar: tier', ids(opg_objetos_vh_filtrar($items, f(array('tier' => '3')))), array(105));
p('filtrar: subcategoría (la del registro cuando existe)', ids(opg_objetos_vh_filtrar($items, f(array('subcategoria' => 'curacion')))), array(103));
p('filtrar: subcategoría inexistente da vacío', ids(opg_objetos_vh_filtrar($items, f(array('subcategoria' => 'Inventada')))), array());
p('filtrar: campo precio', ids(opg_objetos_vh_filtrar($items, f(array('campo' => 'precio')))), array(101, 103));
p('filtrar: campo combate (un alta solo cuenta los grupos con valores)', ids(opg_objetos_vh_filtrar($items, f(array('campo' => 'combate')))), array(100));
p('filtrar: autor sin mayúsculas', ids(opg_objetos_vh_filtrar($items, f(array('autor' => 'nami')))), array(101));
p('filtrar: alcance=mios sin marcas no devuelve nada', ids(opg_objetos_vh_filtrar($items, f(array('alcance' => 'mios')))), array());
p('filtrar: combina filtros', ids(opg_objetos_vh_filtrar($items, f(array('categoria' => 'Armas', 'accion' => 'modificado', 'autor' => 'Gretta')))), array(100, 105, 104));
p('filtrar: ignorar accion y formato', ids(opg_objetos_vh_filtrar($items, f(array('accion' => 'creado', 'formato' => 'legacy')), array('accion', 'formato'))), array(100, 101, 102, 103, 105, 104));
// Búsqueda.
p('buscar: por nombre', ids(opg_objetos_vh_filtrar($items, f(array('q' => 'pocion')))), array(103));
p('buscar: por id nuevo encuentra el historial hecho con el id anterior', ids(opg_objetos_vh_filtrar($items, f(array('q' => 'KATF001')))), array(100, 101, 102));
p('buscar: por id anterior encuentra también el renombre', ids(opg_objetos_vh_filtrar($items, f(array('q' => 'kat001')))), array(100, 101, 102));
p('buscar: por nombre de personaje de crafteo_usuarios', ids(opg_objetos_vh_filtrar($items, f(array('q' => 'sanji')))), array(105));
p('buscar: nunca por UID', ids(opg_objetos_vh_filtrar($items, f(array('q' => '1044')))), array());
p('buscar: en un registro antiguo', ids(opg_objetos_vh_filtrar($items, f(array('q' => 'hachas')))), array(104));
p('buscar: sin coincidencias', ids(opg_objetos_vh_filtrar($items, f(array('q' => 'zzzz')))), array());

// ── Orden y paginación ───────────────────────────────────────────────────────────────────────────
p('orden: recientes', ids(opg_objetos_vh_ordenar($items, 'recientes')), array(105, 104, 103, 102, 101, 100));
p('orden: antiguos', ids(opg_objetos_vh_ordenar($items, 'antiguos')), array(100, 101, 102, 103, 104, 105));
$cien = array();
for ($i = 1; $i <= 60; $i++) {
    $cien[] = array('v' => array('audit_id' => $i));
}
$pg = opg_objetos_vh_paginar($cien, 2);
p('paginar: segunda página', array(count($pg['items']), $pg['pagina'], $pg['paginas'], $pg['desde'], $pg['hasta'], $pg['total']), array(25, 2, 3, 26, 50, 60));
$pg = opg_objetos_vh_paginar($cien, 999);
p('paginar: página 999 se limita a la última', array($pg['pagina'], count($pg['items']), $pg['desde'], $pg['hasta']), array(3, 10, 51, 60));
$pg = opg_objetos_vh_paginar(array(), 5);
p('paginar: sin resultados', array($pg['pagina'], $pg['paginas'], $pg['desde'], $pg['hasta']), array(1, 1, 0, 0));

// ── Chips y recuentos ────────────────────────────────────────────────────────────────────────────
$h = opg_objetos_vh_chips($items, f());
p('chips: nav accesible con seis chips', array(tiene($h, '<nav class="ho-chips" aria-label="Filtrar por tipo de cambio">'), substr_count($h, 'ho-chip-accion__n')), array(true, 6));
p('chips: Todos activo con aria-current y su recuento', tiene($h, '<a class="ho-chip-accion ho-chip-accion--activa" aria-current="true" href="/op/historial_objetos.php"><span class="ho-insignia ho-insignia--todas"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></span>Todos <span class="ho-chip-accion__n">6</span></a>'), true);
p('chips: Nuevos enlace con accion=creado', tiene($h, 'href="/op/historial_objetos.php?accion=creado"><span class="ho-insignia ho-insignia--alta"><i class="fa-solid fa-plus" aria-hidden="true"></i></span>Nuevos <span class="ho-chip-accion__n">1</span>'), true);
p('chips: Actualizados cuenta antiguos de actualización', tiene($h, 'Actualizados <span class="ho-chip-accion__n">4</span>'), true);
p('chips: Renombrados', tiene($h, 'Renombrados <span class="ho-chip-accion__n">1</span>'), true);
p('chips: Retirados con 0 es un span sin enlace y aria-disabled', tiene($h, '<span class="ho-chip-accion ho-chip-accion--vacia" aria-disabled="true"><span class="ho-insignia ho-insignia--retirada"><i class="fa-solid fa-box-archive" aria-hidden="true"></i></span>Retirados <span class="ho-chip-accion__n">0</span></span>'), true);
p('chips: Registros antiguos con formato=legacy y sin accion', tiene($h, 'href="/op/historial_objetos.php?formato=legacy"><span class="ho-insignia ho-insignia--antiguo"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span>Registros antiguos <span class="ho-chip-accion__n">1</span>'), true);
p('chips: solo uno activo', substr_count($h, 'aria-current="true"'), 1);
// Conservan los demás filtros y vuelven a la página 1.
$h2 = opg_objetos_vh_chips($items, f(array('q' => 'katana', 'categoria' => 'Armas', 'pagina' => 3, 'accion' => 'modificado')));
p('chips: conservan filtros y quitan la página', array(tiene($h2, 'href="/op/historial_objetos.php?q=katana&amp;accion=renombrado&amp;categoria=Armas"'), tiene($h2, 'pagina=')), array(true, false));
p('chips: Actualizados activo', tiene($h2, 'aria-current="true" href="/op/historial_objetos.php?q=katana&amp;accion=modificado&amp;categoria=Armas"><span class="ho-insignia ho-insignia--modificacion">'), true);
p('chips: Todos quita accion y formato', tiene($h2, 'href="/op/historial_objetos.php?q=katana&amp;categoria=Armas"><span class="ho-insignia ho-insignia--todas">'), true);
// Los recuentos respetan los demás filtros (categoría Consumibles: solo hay un nuevo).
$h3 = opg_objetos_vh_chips($items, f(array('categoria' => 'Consumibles')));
p('chips: recuentos con filtros', array(tiene($h3, 'Todos <span class="ho-chip-accion__n">1</span>'), tiene($h3, 'Actualizados <span class="ho-chip-accion__n">0</span>'), tiene($h3, 'ho-chip-accion--vacia" aria-disabled="true"><span class="ho-insignia ho-insignia--modificacion">')), array(true, true, true));
// Un chip activo con 0 resultados sigue siendo enlace.
$h4 = opg_objetos_vh_chips($items, f(array('accion' => 'retirado')));
p('chips: activo sin resultados sigue siendo enlace', tiene($h4, '<a class="ho-chip-accion ho-chip-accion--activa" aria-current="true"'), true);
p('chips: separador de miles', tiene(opg_objetos_vh_chips(array_fill(0, 1204, $items[0]), f()), 'Todos <span class="ho-chip-accion__n">1.204</span>'), true);

// ── Filtros activos ──────────────────────────────────────────────────────────────────────────────
p('activos: ninguno no pinta nada', opg_objetos_vh_html_filtros_activos(f()), '');
$h = opg_objetos_vh_html_filtros_activos(f(array('categoria' => 'Armas', 'tier' => '2', 'q' => 'katana', 'pagina' => 2)));
p('activos: cada chip se quita solo con aria-label', array(tiene($h, '<a class="ct-filtro-chip" href="/op/historial_objetos.php?q=katana&amp;tier=2" aria-label="Quitar filtro: Categoría Armas"><span>Categoría: Armas</span>'),
    tiene($h, 'aria-label="Quitar filtro: Tier 2"'), tiene($h, 'aria-label="Quitar filtro: Búsqueda katana"'), tiene($h, '<a class="ct-limpiar" href="/op/historial_objetos.php">Limpiar todos</a>'), tiene($h, 'pagina=')), array(true, true, true, true, false));
p('activos: valor hostil escapado', tiene(opg_objetos_vh_html_filtros_activos(f(array('autor' => '"><b>'))), '"><b>'), false);
p('activos: periodo y orden', array_keys(opg_objetos_vh_filtros_activos_lista(f(array('periodo' => 'todo', 'orden' => 'antiguos')))), array('periodo', 'orden'));

// ── Resumen ──────────────────────────────────────────────────────────────────────────────────────
$pag = function ($total, $pagina = 1) {
    return opg_objetos_vh_paginar(array_fill(0, $total, array('v' => array())), $pagina);
};
p('resumen: una página sin filtros', opg_objetos_vh_texto_resumen(f(array('periodo' => '30')), $pag(12), 12), '12 cambios en los últimos 30 días');
p('resumen: un solo cambio en singular', opg_objetos_vh_texto_resumen(f(), $pag(1), 1), '1 cambio en los últimos 90 días');
p('resumen: con filtros', opg_objetos_vh_texto_resumen(f(array('categoria' => 'Armas')), $pag(132), 410), 'Mostrando 1 a 25 de 132 cambios · 410 cambios en los últimos 90 días');
p('resumen: separador de miles y todo el historial', opg_objetos_vh_texto_resumen(f(array('periodo' => 'todo', 'q' => 'a')), $pag(1204, 2), 1204), 'Mostrando 26 a 50 de 1.204 cambios · 1.204 cambios en todo el historial');
p('resumen: sin filtros y varias páginas', opg_objetos_vh_texto_resumen(f(), $pag(60), 60), 'Mostrando 1 a 25 de 60 cambios en los últimos 90 días');
p('resumen: sin resultados', array(opg_objetos_vh_texto_resumen(f(), $pag(0), 0), opg_objetos_vh_texto_resumen(f(array('q' => 'a')), $pag(0), 8)), array('0 cambios en los últimos 90 días', '0 cambios · 8 cambios en los últimos 90 días'));

// ── Nota, aviso y paginación ─────────────────────────────────────────────────────────────────────
p('nota: filtro no válido', opg_objetos_vh_html_nota(true, false), '<p class="ho-nota"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <span>Algún filtro de la dirección no era válido y se ha restablecido.</span></p>');
p('nota: inicio de sesión con enlace', tiene(opg_objetos_vh_html_nota(false, true), '<a href="/member.php?action=login">Inicia sesión</a> para ver los cambios de tus objetos.'), true);
p('nota: sin avisos no pinta nada', opg_objetos_vh_html_nota(false, false), '');
p('aviso antiguos: fecha de #43', tiene(opg_objetos_vh_html_aviso_antiguos(), 'Antes del 10/12/2026 no se guardaba qué cambiaba en cada objeto. Esos registros aparecen como Registro antiguo.'), true);
p('constante de inicio', OPG_OBJETOS_CAMBIO_INICIO, 1796916415);
p('paginación: una página no pinta nada', opg_objetos_vh_html_paginacion(f(), 1, 1), '');
$h = opg_objetos_vh_html_paginacion(f(array('q' => 'a', 'categoria' => 'Armas')), 2, 3);
p('paginación: conserva filtros y numera', array(tiene($h, '<nav class="ct-paginacion" aria-label="Páginas del historial">'), tiene($h, 'rel="prev" href="/op/historial_objetos.php?q=a&amp;categoria=Armas"'),
    tiene($h, 'rel="next" href="/op/historial_objetos.php?q=a&amp;categoria=Armas&amp;pagina=3"'), tiene($h, '<span>Página 2 de 3</span>')), array(true, true, true, true));
p('paginación: primera página sin anterior', tiene(opg_objetos_vh_html_paginacion(f(), 1, 3), 'Anterior'), false);
p('paginación: última sin siguiente', tiene(opg_objetos_vh_html_paginacion(f(), 3, 3), 'Siguiente'), false);

// ── Estados ──────────────────────────────────────────────────────────────────────────────────────
$h = opg_objetos_vh_html_estado(f());
p('estado vacío', array(tiene($h, 'fa-box-open'), tiene($h, '<strong>Sin cambios en este periodo.</strong>'), tiene($h, 'Todavía no hay cambios del catálogo en los últimos 90 días.'),
    tiene($h, 'href="/op/historial_objetos.php?periodo=todo">Ver todo el historial</a>')), array(true, true, true, true));
$h = opg_objetos_vh_html_estado(f(array('periodo' => '7')));
p('estado vacío con el periodo real', tiene($h, 'en los últimos 7 días.'), true);
$h = opg_objetos_vh_html_estado(f(array('periodo' => 'todo')));
p('estado vacío con todo: sin botón', array(tiene($h, 'Todavía no hay cambios registrados.'), tiene($h, '<a')), array(true, false));
$h = opg_objetos_vh_html_estado(f(array('q' => 'x')));
p('estado sin resultados con filtros', array(tiene($h, 'fa-filter-circle-xmark'), tiene($h, '<strong>Sin cambios encontrados.</strong>'), tiene($h, 'Prueba a quitar algún filtro o consulta todo el historial.'),
    tiene($h, 'ct-btn--primario" href="/op/historial_objetos.php">Limpiar filtros</a>')), array(true, true, true, true));
$h = opg_objetos_vh_html_estado(f(array('alcance' => 'mios')));
p('estado mis objetos sin coincidencias', array(tiene($h, 'fa-briefcase'), tiene($h, '<strong>Ninguno de tus objetos cambió en este periodo.</strong>'), tiene($h, 'Limpiar filtros')), array(true, true, true));
$h = opg_objetos_vh_html_estado(f(array('cambio' => 9)));
p('estado cambio no visible o inexistente', array(tiene($h, '<strong>Sin cambios encontrados.</strong>'), tiene($h, 'fa-filter-circle-xmark')), array(true, true));
p('estado error', opg_objetos_vh_html_error(), '<p class="aviso err" role="alert">No se pudo cargar el historial. Inténtalo de nuevo en unos minutos.</p>');

// ── Días con reloj inyectado (QA-24) ─────────────────────────────────────────────────────────────
$ahora = mktime(23, 59, 0, 12, 10, 2026);
p('día: hoy a las 23:59', opg_objetos_vh_etiqueta_dia('2026-12-10 00:05:00', $ahora), 'Hoy');
p('día: ayer', opg_objetos_vh_etiqueta_dia('2026-12-09 23:59:59', $ahora), 'Ayer');
p('día: con fecha y día de la semana', opg_objetos_vh_etiqueta_dia('2026-11-17 10:00:00', $ahora), 'martes 17/11/2026');
$ahora = mktime(0, 1, 0, 12, 11, 2026);
p('día: pasada la medianoche el de las 23:59 es ayer', array(opg_objetos_vh_etiqueta_dia('2026-12-10 23:59:00', $ahora), opg_objetos_vh_etiqueta_dia('2026-12-11 00:00:30', $ahora)), array('Ayer', 'Hoy'));
p('día: sin fecha', opg_objetos_vh_etiqueta_dia('', $ahora), 'Fecha no conservada');
p('día: cada día de la semana', array_map(function ($d) use ($ahora) {
    return explode(' ', opg_objetos_vh_etiqueta_dia('2026-11-' . $d . ' 10:00:00', $ahora))[0];
}, array('01', '02', '03', '04', '05', '06', '07')), array('domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'));

// ── Opciones ─────────────────────────────────────────────────────────────────────────────────────
$op = opg_objetos_vh_opciones_dinamicas($items);
p('opciones: autores únicos y ordenados', $op['autores'], array('Gretta', 'Nami'));
p('opciones: tiers de las vistas visibles', $op['tiers'], array('1', '2', '3'));
p('opciones: subcategorías por categoría', $op['subcategorias'], array('Armas' => array('Hachas'), 'Consumibles' => array('Curacion')));
$con_fila = array(opg_objetos_vh_item($items[0]['v'], 5123, fila()));
p('filtrar: la subcategoría se completa con la fila actual cuando el registro no la trae', array($con_fila[0]['subcat'], ids(opg_objetos_vh_filtrar($con_fila, f(array('subcategoria' => 'armas de filo'))))), array('Armas de Filo', array(100)));
$h = opg_objetos_vh_html_subcategorias($op['subcategorias'], 'Escudos');
p('opciones: optgroup y selección', array(tiene($h, '<optgroup label="Armas">'), tiene($h, '<option value="Escudos" selected>Escudos</option>')), array(true, true));
p('opciones: un valor elegido fuera de la lista se conserva escapado', tiene(opg_objetos_vh_html_opciones(array('1' => 'Tier 1'), '"><x', 'Todos'), '<option value="&quot;&gt;&lt;x" selected>'), true);

// Historial único de un objeto renombrado cuyo renombre queda fuera del periodo: los id del mapa de alias cuentan.
$solo_nuevo = array(opg_objetos_vh_item($items[0]['v'], 5123, null, array(), array('KAT000', 'KAT001')), opg_objetos_vh_item($items[3]['v'], 6001));
p('buscar: id anterior que solo está en el mapa de alias', ids(opg_objetos_vh_filtrar($solo_nuevo, f(array('q' => 'kat000')))), array(100));
p('buscar: el id extra no se repite en los alias', $solo_nuevo[0]['alias'], array('KAT001', 'KAT000'));

// ── Zona del foro: un my_date() con desfase de +8 h debe mandar sobre date() (D-1) ───────────────
date_default_timezone_set('UTC');
if (!function_exists('my_date')) {
    function my_date($formato, $ts)
    {
        return date($formato, $ts + 8 * 3600);
    }
}
$ts = strtotime('2026-12-10 20:30:00');
p('zona: fecha y hora siguen a my_date (20:30 pasa a 04:30 del día siguiente)', opg_objetos_vh_fecha('2026-12-10 20:30:00'), array('2026-12-11T04:30', '11/12/2026', '04:30'));
p('zona: tiempo numérico', opg_objetos_vh_fecha((string) $ts), array('2026-12-11T04:30', '11/12/2026', '04:30'));
p('zona: el datetime sigue siendo válido', preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', opg_objetos_vh_fecha('2026-12-10 20:30:00')[0]), 1);
p('zona: el día de agrupación sigue al foro', opg_objetos_vh_dia('2026-12-10 20:30:00'), '2026-12-11');
$ahora = strtotime('2026-12-10 20:00:00'); // 04:00 del 11 en el foro
p('zona: Hoy y Ayer según el foro', array(opg_objetos_vh_etiqueta_dia('2026-12-10 17:00:00', $ahora), opg_objetos_vh_etiqueta_dia('2026-12-10 10:00:00', $ahora),
    opg_objetos_vh_etiqueta_dia('2026-12-09 10:00:00', $ahora)), array('Hoy', 'Ayer', 'miércoles 09/12/2026'));
p('zona: fecha del aviso de antiguos con my_date', tiene(opg_objetos_vh_html_aviso_antiguos(), 'Antes del 10/12/2026 '), true);
p('zona: entrada pinta la hora del foro', tiene(opg_objetos_vh_entrada(opg_objetos_hist_vista(reg(fila(), fila(array('dano' => '1')), 300, '2026-12-10 20:30:00'), $VIS), array()), '<time datetime="2026-12-11T04:30">11/12/2026</time></strong><span>04:30</span>'), true);

if ($fallos > 0) {
    echo "FALLOS: {$fallos} de {$total}\n";
    exit(1);
}
echo "OK filtros: {$total} comprobaciones\n";
