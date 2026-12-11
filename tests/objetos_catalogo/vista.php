<?php
/**
 * Pruebas puras del HTML del catálogo de objetos (#56): tarjeta, ficha, vías, etiquetas de origen, filtros,
 * resumen, paginación y estados, con ejemplos reales de cada vía y cada origen y valores centinela de no fuga.
 * Sin base de datos.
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
    t($nombre . ' (no contiene ' . $aguja . ')', strpos($html, $aguja) === false);
}
set_error_handler(function ($n, $m) {
    echo "AVISO PHP: {$m}\n";
    exit(1);
});

function fila($extra)
{
    return array_merge(array('id' => '1', 'objeto_id' => 'X001', 'nombre' => 'X', 'categoria' => 'Armas', 'subcategoria' => 'Espadas',
        'tier' => '1', 'imagen_id' => '1', 'imagen_avatar' => '', 'imagen' => '', 'berries' => '100', 'exclusivo' => '1',
        'invisible' => '0', 'negro' => '0', 'negro_berries' => '9999999', 'oficio' => '', 'nivel' => '0', 'comerciable' => '0',
        'crafteo_usuarios' => '', 'berriesCrafteo' => '0', 'tiempo_creacion' => '0', 'desbloquear' => '', 'fecha_creacion' => '2024-01-01'), $extra);
}
function item($extra, $detalle = null)
{
    $it = opg_oc_preparar_item(fila($extra));
    if ($detalle !== null) {
        $it['detalle'] = $detalle;
    }
    return $it;
}

// ── Etiquetas de origen ───────────────────────────────────────────────────────────────────────────
$o = opg_oc_html_origen('unica');
tiene('origen unica', $o, 'oc-origen--unica');
tiene('origen unica icono', $o, 'fa-wand-magic-sparkles');
tiene('origen unica texto', $o, 'Creación única');
$o = opg_oc_html_origen('material');
tiene('origen material', $o, 'oc-origen--material');
tiene('origen material icono', $o, 'fa-cubes');
tiene('origen material texto', $o, 'Material de fabricación');
p('origen negro ya no existe', opg_oc_html_origen('negro'), '');
$o = opg_oc_html_origen('recompensa');
tiene('origen recompensa', $o, 'oc-origen--recompensa');
tiene('origen recompensa icono', $o, 'fa-gift');
tiene('origen recompensa texto', $o, 'Recompensa o evento');
p('origen vacio', opg_oc_html_origen(''), '');
p('origen raro', opg_oc_html_origen('<script>'), '');

// ── Tarjeta: ejemplos reales de cada origen ───────────────────────────────────────────────────────
$unica = item(array('id' => '5', 'objeto_id' => '261INV305', 'nombre' => 'Invento de Eddy', 'categoria' => 'Utensilios', 'subcategoria' => 'Inventos',
    'exclusivo' => '0', 'tier' => '2', 'oficio' => 'Inventor', 'negro' => '1', 'comerciable' => '0', 'imagen_id' => '3', 'imagen' => '/images/op/inv.png'));
$h = opg_oc_html_objeto($unica, array());
tiene('unica li', $h, '<li class="oc-item"><details class="oc-objeto oc-objeto--azul" id="261INV305">');
tiene('unica summary', $h, '<summary class="oc-resumen">');
tiene('unica nombre', $h, '<strong class="oc-nombre">Invento de Eddy</strong>');
tiene('unica subcat', $h, '<span class="oc-subcategoria">Inventos</span>');
tiene('unica tier', $h, 'Tier 2');
tiene('unica rareza punto', $h, 'oc-punto--azul');
tiene('unica rareza nombre', $h, '</span>Azul</span>');
tiene('unica origen', $h, 'oc-origen--unica');
no_tiene('unica sin precio de tienda', $h, 'oc-precio');
tiene('unica imagen lazy', $h, 'loading="lazy" decoding="async"');
tiene('unica imagen tam', $h, 'width="64" height="64" ');
tiene('unica imagen src', $h, 'src="/images/op/inv.png"');
tiene('unica alt vacio', $h, 'alt=""');
tiene('unica chevron', $h, 'oc-chevron');
tiene('unica ficha', $h, '<div class="oc-ficha">');
t('unica cierra', substr($h, -strlen('</details></li>')) === '</details></li>');
no_tiene('unica cerrada', $h, ' open>');
no_tiene('sin style en linea', $h, 'style=');

$ab = opg_oc_html_objeto($unica, array('abierto' => true, 'destacado' => true));
tiene('abierto', $ab, ' open>');
tiene('destacado', $ab, 'oc-objeto--destacado');

$mat = item(array('id' => '9', 'objeto_id' => 'PLC001', 'nombre' => 'Parte de Lámina', 'categoria' => 'MATERIALES', 'subcategoria' => 'Partes',
    'tier' => '1', 'exclusivo' => '0', 'berries' => '5000', 'invisible' => '1', 'imagen_id' => '9'));
$h = opg_oc_html_objeto($mat, array());
tiene('material origen', $h, 'oc-origen--material');
tiene('material precio', $h, '<span class="ct-chip oc-precio" title="Precio en la tienda"><i class="fa-solid fa-store" aria-hidden="true"></i> 5.000 B</span>');
tiene('material rareza arcoiris', $h, 'oc-objeto--arcoiris');
tiene('material rareza texto', $h, 'Arcoíris');
tiene('material icono categoria', $h, 'fa-cubes');
no_tiene('material no negro', $h, 'ho-chip--negro');

$neg = item(array('id' => '11', 'objeto_id' => 'NEG201', 'nombre' => 'Elixir', 'categoria' => 'Consumibles', 'subcategoria' => 'Pociones', 'tier' => '3',
    'exclusivo' => '1', 'negro' => '1', 'negro_berries' => '750000', 'imagen_id' => '4'));
$h = opg_oc_html_objeto($neg, array());
no_tiene('negro solo sin etiqueta de origen', $h, 'oc-origen');
no_tiene('negro sin precio tienda', $h, 'oc-precio');
tiene('negro rareza morado', $h, 'oc-punto--morado');

$rec = item(array('id' => '12', 'objeto_id' => 'WAZ501', 'nombre' => 'Wazamono', 'categoria' => 'Especiales', 'subcategoria' => 'Wazamono', 'tier' => '5',
    'exclusivo' => '1', 'invisible' => '1', 'imagen_id' => '0'));
$h = opg_oc_html_objeto($rec, array());
tiene('recompensa origen', $h, 'oc-origen--recompensa');
tiene('recompensa rareza naranja', $h, 'oc-punto--naranja');

$sin = item(array('id' => '13', 'objeto_id' => 'ESP101', 'nombre' => 'Espada', 'tier' => '2', 'exclusivo' => '0', 'berries' => '1500', 'oficio' => 'Herrero',
    'nivel' => '1', 'berriesCrafteo' => '200', 'tiempo_creacion' => '2'));
$h = opg_oc_html_objeto($sin, array());
no_tiene('sin etiqueta de origen', $h, 'oc-origen');
no_tiene('sin etiqueta mercado negro', $h, 'ho-chip--negro');
tiene('tienda precio miles', $h, '1.500 B');

// Sin imagen o imagen peligrosa: icono de categoría
foreach (array('javascript:alert(1)' => 'js', '//evil.example/x.png' => 'doble barra', 'data:text/html,x' => 'data', '' => 'vacia') as $url => $n) {
    $x = item(array('imagen_avatar' => $url, 'imagen' => $url, 'categoria' => 'Armas'));
    $h = opg_oc_html_objeto($x, array());
    no_tiene('imagen ' . $n, $h, '<img');
    tiene('imagen ' . $n . ' icono', $h, 'fa-khanda');
}

// Marcas personales solo con sesión
$mio = $unica;
$mio['tuyo'] = true;
$mio['cantidad'] = 3;
$mio['copias'] = 1;
$h = opg_oc_html_objeto($mio, array('con_sesion' => true));
tiene('marca tuyo', $h, 'Lo tienes</span>');
tiene('marca copia', $h, 'Tienes una copia</span>');
tiene('aviso copias', $h, 'Lo tienes en tu inventario (3 copias).');
tiene('aviso una copia', $h, 'Tienes una copia de este objeto.');
$h = opg_oc_html_objeto($mio, array());
no_tiene('sin sesion sin tuyo', $h, 'Lo tienes');
no_tiene('sin sesion sin copia', $h, 'Tienes una copia');
$mio['cantidad'] = 1;
tiene('aviso una', opg_oc_html_objeto($mio, array('con_sesion' => true)), '(1 copia).');

// ── Ficha: cómo conseguirlo ───────────────────────────────────────────────────────────────────────
$h = opg_oc_html_vias($unica, array());
tiene('vias unica', $h, 'oc-via oc-via--unica');
tiene('vias unica texto', $h, 'Solo la puede fabricar su creador.');
tiene('vias unica intercambio', $h, 'Se puede conseguir por intercambio.');
no_tiene('vias unica sin tienda', $h, 'oc-via--tienda');
$u2 = item(array('objeto_id' => '74MED201', 'tier' => '7', 'comerciable' => '1'));
no_tiene('vias unica no intercambiable', opg_oc_html_vias($u2, array()), 'por intercambio');

$h = opg_oc_html_vias($sin, array());
tiene('vias tienda', $h, 'oc-via--tienda');
tiene('vias tienda icono', $h, 'fa-store');
tiene('vias tienda texto', $h, 'Se vende en la tienda por 1.500 berries.');
tiene('vias fab', $h, 'oc-via--fabricacion');
tiene('vias fab icono', $h, 'fa-hammer');
tiene('vias fab oficio', $h, 'Herrero');
tiene('vias fab coste', $h, '200 berries');
tiene('vias fab tiempo', $h, '2 h');
tiene('vias fab abierta', $h, 'Cualquier personaje con el oficio y nivel indicados.');
no_tiene('vias fab sin desbloqueo', $h, 'Se desbloquea');

$ptb = item(array('objeto_id' => 'PTBYS005', 'categoria' => 'Materiales', 'subcategoria' => 'Partes', 'tier' => '5', 'oficio' => 'Herrero', 'nivel' => '4',
    'berriesCrafteo' => '250000', 'tiempo_creacion' => '48', 'desbloquear' => '40'));
$h = opg_oc_html_vias($ptb, array());
tiene('PTBYS005 tiempo dias', $h, '2 d');
tiene('etiqueta Tiempo', $h, '<li><span class="oc-via__etiqueta">Tiempo</span> 2 d</li>');
tiene('PTBYS005 desbloqueo', $h, 'Se desbloquea con 40 puntos');
tiene('PTBYS005 coste', $h, '250.000 berries');
$pges = item(array('objeto_id' => 'PGES005', 'tier' => '5', 'oficio' => 'Ingeniero', 'tiempo_creacion' => '2.5'));
tiene('horas decimales', opg_oc_html_vias($pges, array()), '2 h 30 min');
$un = item(array('objeto_id' => 'PGES006', 'tier' => '5', 'oficio' => 'Ingeniero', 'tiempo_creacion' => '1', 'desbloquear' => '1'));
$t30 = item(array('objeto_id' => 'T030', 'oficio' => 'Cocinero', 'tiempo_creacion' => '30'));
tiene('30 h', opg_oc_html_vias($t30, array()), 'Tiempo</span> 1 d 6 h</li>');
$t10 = item(array('objeto_id' => 'T010', 'oficio' => 'Cocinero', 'tiempo_creacion' => '10'));
tiene('10 h', opg_oc_html_vias($t10, array()), 'Tiempo</span> 10 h</li>');
tiene('desbloqueo singular', opg_oc_html_vias($un, array()), 'Se desbloquea con 1 punto<');

// Tiempo no fijado: nunca "0 h"
$ddmn = item(array('objeto_id' => 'DDMN003-352-01', 'categoria' => 'Utensilios', 'subcategoria' => 'Den Den Mushi', 'tier' => '3', 'oficio' => 'Ingeniero',
    'nivel' => '2', 'crafteo_usuarios' => '352, 410, 999', 'tiempo_creacion' => '999999'));
$h = opg_oc_html_vias($ddmn, array('352' => 'Eddy <b>Luffy</b>', '410' => 'Nami'));
tiene('no fijado', $h, 'Tiempo</span> No fijado</li>');
no_tiene('no fijado sin repetir la etiqueta', $h, 'Tiempo de fabricación no fijado');
no_tiene('no fijado sin 0 h', $h, '0 h');
tiene('exclusiva nombre', $h, '<li class="ct-chip">Nami</li>');
tiene('exclusiva nombre escapado', $h, 'Eddy &lt;b&gt;Luffy&lt;/b&gt;');
tiene('exclusiva desconocido', $h, '<li class="ct-chip">Personaje desconocido</li>');
no_tiene('exclusiva sin uid 352', $h, '352');
no_tiene('exclusiva sin uid 410', $h, '410');
no_tiene('exclusiva sin uid 999', $h, '999');
no_tiene('exclusiva sin frase abierta', $h, 'Cualquier personaje');
$h = opg_oc_html_vias(item(array('objeto_id' => 'T001', 'oficio' => 'Cocinero', 'tiempo_creacion' => '0')), array());
tiene('tiempo cero', $h, 'Sin tiempo de fabricación');
no_tiene('tiempo cero sin 0 h', $h, '0 h');
$h = opg_oc_html_vias(item(array('objeto_id' => 'T002', 'oficio' => 'Cocinero', 'tiempo_creacion' => '12000000')), array());
tiene('12 millones no fijado', $h, 'Tiempo</span> No fijado</li>');

// Mercado negro: marcador interno, nunca se pinta (D-19)
$prohibidos = array('mercado negro', 'fa-mask', 'ho-chip--negro', 'oc-via--negro', 'oc-insignia--negro', '750.000', 'sin precio fijado');
$h = opg_oc_html_vias($neg, array());
p('negro solo: la seccion se omite', $h, '');
$neg2 = item(array('objeto_id' => 'NEG202', 'tier' => '5', 'exclusivo' => '1', 'negro' => '1', 'negro_berries' => '9999999'));
p('negro sin precio: la seccion se omite', opg_oc_html_vias($neg2, array()), '');
$neg3 = item(array('objeto_id' => 'NEG203', 'tier' => '2', 'exclusivo' => '0', 'berries' => '300', 'negro' => '1', 'negro_berries' => '800000'));
$h = opg_oc_html_vias($neg3, array());
tiene('negro con tienda: sale la tienda', $h, 'oc-via--tienda');
no_tiene('negro con tienda sin Sin vía conocida', $h, 'Sin vía conocida');
foreach (array($h, opg_oc_html_objeto($neg, array()), opg_oc_html_objeto($neg3, array())) as $i => $hh) {
    foreach ($prohibidos as $x) {
        no_tiene('sin rastro de mercado negro en el html ' . $i, strtolower($hh), $x);
    }
}

$h = opg_oc_html_vias($rec, array());
tiene('vias ninguna', $h, 'oc-via--ninguna');
tiene('vias ninguna icono', $h, 'fa-circle-question');
tiene('vias ninguna texto', $h, 'No se puede conseguir por las vías habituales (recompensa o evento).');
no_tiene('vias ninguna sin tienda', $h, 'oc-via--tienda');

$amb = item(array('objeto_id' => 'ESP102', 'tier' => '2', 'exclusivo' => '0', 'berries' => '300', 'oficio' => 'Herrero', 'negro' => '1', 'negro_berries' => '900'));
$h = opg_oc_html_vias($amb, array());
t('dos bandas (el marcador negro no se pinta)', substr_count($h, 'class="oc-via oc-via--') === 2);
no_tiene('con vias sin banda ninguna', $h, 'oc-via--ninguna');

// ── Ficha: datos, no fuga, pie ────────────────────────────────────────────────────────────────────
$det = array('descripcion' => "Línea 1\nLínea <script>alert(1)</script> \"x\"", 'efecto' => 'Quema', 'dano' => '1d6', 'bloqueo' => '2', 'alcance' => 'Cuerpo a cuerpo',
    'escalado' => 'Fuerza', 'requisitos' => 'Fuerza 5', 'espacios' => '2', 'cantidadMaxima' => '99', 'editable' => '1',
    'fusion_tipo' => 'SENTINELA_FUSION', 'engastes' => '7777');
$it = item(array('id' => '20', 'objeto_id' => 'ARM001', 'nombre' => 'Espada <i>', 'tier' => '3', 'exclusivo' => '0', 'berries' => '1200', 'imagen_id' => '2',
    'comerciable' => '0'), $det);
$h = opg_oc_html_objeto($it, array('es_staff' => false));
no_tiene('nofuga fusion_tipo', $h, 'SENTINELA_FUSION');
no_tiene('nofuga engastes', $h, '7777');
no_tiene('nofuga etiqueta fusion', $h, 'Tipo de fusión');
no_tiene('nofuga etiqueta engastes', $h, 'Engastes');
no_tiene('nofuga solo staff', $h, 'Solo staff');
no_tiene('nofuga editar', $h, 'Editar');
no_tiene('nofuga ruta staff', $h, 'objetos_modificar');
no_tiene('script escapado', $h, '<script>');
tiene('script escapado texto', $h, '&lt;script&gt;alert(1)&lt;/script&gt;');
tiene('comillas escapadas', $h, '&quot;x&quot;');
no_tiene('nombre escapado', $h, 'Espada <i>');
tiene('nombre escapado texto', $h, 'Espada &lt;i&gt;');
tiene('descripcion salto', $h, 'Línea 1<br />');
tiene('ficha desc', $h, 'class="ct-valor oc-descripcion"');
tiene('historial enlace', $h, '/op/historial_objetos.php?q=ARM001&amp;periodo=todo');
tiene('historial texto', $h, 'Ver historial');
foreach (array('Identidad', 'Combate y uso', 'Precio y comercio', 'Inventario', 'Presentación') as $g) {
    tiene('grupo ' . $g, $h, '<span class="oc-grupo__titulo">' . $g . '</span>');
}
no_tiene('sin grupo reservado', $h, 'oc-grupo--reservado');
foreach (array('ID', 'Categoría', 'Subcategoría', 'Tier', 'Color de rareza', 'Requisitos de uso', 'Escalado', 'Daño', 'Efecto', 'Bloqueo', 'Alcance',
    'Valor en berries', 'Se puede intercambiar', 'Se vende en la tienda', 'Espacios', 'Cantidad máxima', 'Se puede personalizar') as $et) {
    tiene('etiqueta ' . $et, $h, '<dt>' . $et . '</dt>');
}
tiene('rareza verde en datos', $h, '<dd class="ct-valor">Verde</dd>');
tiene('berries en datos', $h, '<dd class="ct-valor">1.200</dd>');
tiene('personalizable si', $h, '<dt>Se puede personalizar</dt><dd class="ct-valor">Sí</dd>');
tiene('tienda si', $h, '<dt>Se vende en la tienda</dt><dd class="ct-valor">Sí</dd>');
t('orden: descripcion, vias, datos, pie', strpos($h, 'oc-descripcion') < strpos($h, 'class="oc-vias"') && strpos($h, 'class="oc-vias"') < strpos($h, 'class="oc-datos-seccion"')
    && strpos($h, 'class="oc-datos-seccion"') < strpos($h, 'oc-ficha__pie'));

// Staff
$h = opg_oc_html_objeto($it, array('es_staff' => true));
tiene('staff fusion', $h, 'SENTINELA_FUSION');
tiene('staff engastes', $h, '7777');
tiene('staff etiqueta', $h, '<dt>Tipo de fusión ');
tiene('staff solo staff', $h, 'Solo staff');
tiene('staff grupo reservado', $h, 'oc-grupo--reservado');
tiene('staff editar', $h, 'href="/op/staff/objetos_modificar.php?objeto_id=ARM001"');

// Campos vacíos ocultos y ficha sin detalle
$h = opg_oc_html_ficha(item(array('objeto_id' => 'ARM002')), array());
no_tiene('sin detalle sin desc', $h, 'oc-descripcion');
no_tiene('sin detalle sin combate', $h, 'oc-grupo--combate');
no_tiene('sin detalle sin inventario', $h, 'oc-grupo--inventario');
no_tiene('sin Sin valor', $h, 'Sin valor');
tiene('con detalle minimo identidad', $h, 'oc-grupo--identidad');

// ID raro: escapado en id, href y consulta
$raro = item(array('objeto_id' => 'A"B<C&D', 'nombre' => 'Raro'));
$h = opg_oc_html_objeto($raro, array('es_staff' => true));
no_tiene('id raro sin comilla cruda', $h, 'id="A"B');
tiene('id raro attr', $h, 'id="A&quot;B&lt;C&amp;D"');
tiene('id raro url', $h, 'q=A%22B%3CC%26D&amp;periodo=todo');
tiene('id raro editar', $h, 'objeto_id=A%22B%3CC%26D"');

// ── Listado ───────────────────────────────────────────────────────────────────────────────────────
$plano = opg_oc_html_listado_plano(array($unica, $mat), array());
tiene('plano seccion', $plano, '<section class="oc-listado"');
t('plano una grid', substr_count($plano, '<ul class="oc-grid">') === 1);
no_tiene('plano sin h2', $plano, '<h2');
no_tiene('plano sin h3', $plano, '<h3');
t('plano dos tarjetas', substr_count($plano, '<details') === 2);

$grupos = array(
    array('categoria' => 'Armas', 'categoria_total' => 126, 'subcategoria' => 'Espadas', 'items' => array($it), 'continuacion' => false, 'continua' => false),
    array('categoria' => 'Armas', 'categoria_total' => 126, 'subcategoria' => 'Lanzas', 'items' => array($sin), 'continuacion' => false, 'continua' => true),
    array('categoria' => 'Materiales', 'categoria_total' => 263, 'subcategoria' => 'Partes', 'items' => array($mat), 'continuacion' => true, 'continua' => false),
);
$h = opg_oc_html_listado_grupos($grupos, array());
t('un h2 por categoria', substr_count($h, '<h2 class="oc-categoria">') === 2);
tiene('h2 Armas', $h, '<h2 class="oc-categoria">Armas · 126</h2>');
tiene('h2 Materiales', $h, '<h2 class="oc-categoria">Materiales · 263</h2>');
t('un h3 por grupo', substr_count($h, '<h3 class="oc-subcategoria">') === 3);
tiene('h3 continuacion', $h, '<h3 class="oc-subcategoria">Partes (continuación)</h3>');
tiene('h3 normal', $h, '<h3 class="oc-subcategoria">Espadas</h3>');
tiene('continua', $h, '<p class="oc-continua">Esta subcategoría continúa en la página siguiente.</p>');
t('continua una vez', substr_count($h, 'oc-continua') === 1);
t('una grid por grupo', substr_count($h, '<ul class="oc-grid">') === 3);
t('no h1', strpos($h, '<h1') === false);
$h = opg_oc_html_listado_grupos(array(array('categoria' => 'Armas<script>', 'subcategoria' => '', 'items' => array())), array());
tiene('h2 escapado', $h, 'Armas&lt;script&gt;');
no_tiene('h2 sin h3 sin subcat', $h, '<h3');

// ── Controles ─────────────────────────────────────────────────────────────────────────────────────
$o = opg_oc_html_opciones_categoria(array('Armas' => 126, 'Consumibles' => 0, 'Utensilios' => 5), 'Utensilios');
tiene('cat primera', $o, '<option value="">Todas las categorías</option>');
tiene('cat recuento', $o, '>Armas (126)</option>');
tiene('cat vacia desactivada', $o, '<option value="Consumibles" disabled>Consumibles (0)</option>');
tiene('cat elegida', $o, '<option value="Utensilios" selected>Utensilios (5)</option>');
$o = opg_oc_html_opciones_categoria(array('Armas' => 0), 'Armas');
tiene('cat elegida con 0 no desactivada', $o, '<option value="Armas" selected>Armas (0)</option>');
tiene('orden', opg_oc_html_opciones_orden('nombre'), '<option value="nombre" selected>Por nombre</option>');
$o = opg_oc_html_opciones_subcategoria(array('Armas' => array('Espadas' => 40, 'Lanzas' => 0), 'Utensilios' => array('Inventos' => 3)), 'inventos');
tiene('sub optgroup', $o, '<optgroup label="Armas">');
tiene('sub desactivada', $o, '<option value="Lanzas" disabled>Lanzas (0)</option>');
tiene('sub elegida', $o, '<option value="Inventos" selected>Inventos (3)</option>');
tiene('sub extra', opg_oc_html_opciones_subcategoria(array(), 'Rara<x>'), '<option value="Rara&lt;x&gt;" selected>Rara&lt;x&gt;</option>');
tiene('tier', opg_oc_html_opciones_tier(array(1, 2, 3), '2', 'Cualquiera'), '<option value="2" selected>Tier 2</option>');
tiene('rareza', opg_oc_html_opciones_rareza(array('gris' => 3, 'verde' => 0), ''), '<option value="verde" disabled>Verde (0)</option>');
tiene('rareza todas', opg_oc_html_opciones_rareza(array(), ''), 'Todas las rarezas');
tiene('via', opg_oc_html_opciones_via(array('tienda' => 10), 'tienda'), '<option value="tienda" selected>Tienda (10)</option>');
tiene('via primera', opg_oc_html_opciones_via(array(), ''), 'Cualquier vía');
tiene('oficio', opg_oc_html_opciones_oficio(array('Herrero' => 20, 'Cocinero' => 0), ''), '<option value="Cocinero" disabled>Cocinero (0)</option>');
tiene('comerciable', opg_oc_html_opciones_comerciable(array('si' => 9, 'no' => 4), 'no'), '<option value="no" selected>No se puede intercambiar (4)</option>');
p('alcance sin sesion', opg_oc_html_campo_alcance(array('alcance' => 'todos'), false), '');
tiene('alcance con sesion', opg_oc_html_campo_alcance(array('alcance' => 'mios'), true), '<option value="mios" selected>Mis objetos</option>');
p('avanzados cerrado', opg_oc_html_avanzados_open(opg_oc_neutros()), '');
p('avanzados abierto', opg_oc_html_avanzados_open(array_merge(opg_oc_neutros(), array('rareza' => 'gris'))), ' open');
p('avanzados q no abre', opg_oc_html_avanzados_open(array_merge(opg_oc_neutros(), array('q' => 'x', 'categoria' => 'Armas'))), '');

// Chips de origen
$rec_o = array('todos' => 100, 'unica' => 10, 'material' => 0, 'recompensa' => 2, 'sin' => 83);
$f = array_merge(opg_oc_neutros(), array('categoria' => 'Armas', 'pagina' => 4, 'origen' => 'unica'));
$h = opg_oc_html_chips_origen($rec_o, $f);
tiene('chips nav', $h, '<nav class="ho-chips" aria-label="Filtrar por origen">');
tiene('chips titulo', $h, 'Origen</span>');
tiene('chip activo', $h, 'ho-chip-accion ho-chip-accion--activa" aria-current="true" href="/op/objetos.php?categoria=Armas&amp;origen=unica"');
tiene('chip todos quita origen y pagina', $h, 'href="/op/objetos.php?categoria=Armas"');
tiene('chip vacio sin enlace', $h, '<span class="ho-chip-accion ho-chip-accion--vacia" aria-disabled="true">');
tiene('chip texto material', $h, 'Material de fabricación');
tiene('chip recuento', $h, '<span class="ho-chip-accion__n">83</span>');
tiene('chip sin etiqueta', $h, 'origen=sin');

// Filtros activos
p('activos vacio', opg_oc_html_filtros_activos(opg_oc_neutros()), '');
$f = array_merge(opg_oc_neutros(), array('q' => 'sable<x>', 'categoria' => 'Armas', 'tier_min' => '2', 'tier_max' => '4', 'rareza' => 'dorado', 'via' => 'ninguna',
    'origen' => 'sin', 'oficio' => 'Herrero', 'comerciable' => 'si', 'alcance' => 'mios', 'orden' => 'nombre', 'pagina' => 3, 'subcategoria' => 'Espadas'));
$h = opg_oc_html_filtros_activos($f);
tiene('activos grupo', $h, 'role="group" aria-label="Filtros activos"');
tiene('activos q escapado', $h, 'Búsqueda: sable&lt;x&gt;');
no_tiene('activos q no crudo', $h, 'sable<x>');
tiene('activos tier desde', $h, 'Tier desde: 2');
tiene('activos tier hasta', $h, 'Tier hasta: 4');
tiene('activos rareza', $h, 'Rareza: Dorado');
tiene('activos via', $h, 'Vía: Sin vía conocida');
tiene('activos origen', $h, 'Origen: Sin etiqueta');
tiene('activos oficio', $h, 'Oficio: Herrero');
tiene('activos comerciable', $h, '<span>Se puede intercambiar</span>');
tiene('activos mios', $h, 'Mis objetos');
tiene('activos orden', $h, 'Orden: Por nombre');
tiene('activos aria', $h, 'aria-label="Quitar filtro: Rareza Dorado"');
tiene('activos limpiar', $h, '<a class="ct-limpiar" href="/op/objetos.php">Limpiar todos</a>');
no_tiene('quitar vuelve a pagina 1', $h, 'pagina=3');
$solo = opg_oc_html_filtros_activos(array_merge(opg_oc_neutros(), array('categoria' => 'Armas', 'rareza' => 'gris')));
tiene('quitar categoria', $solo, 'href="/op/objetos.php?rareza=gris"');
tiene('quitar rareza', $solo, 'href="/op/objetos.php?categoria=Armas"');

// Resumen
$pag = array('total' => 1198, 'desde' => 1, 'hasta' => 48, 'paginas' => 25);
p('resumen sin filtros', opg_oc_texto_resumen(opg_oc_neutros(), $pag, 1198), 'Mostrando 1 a 48 de 1.198 objetos');
p('resumen con filtros', opg_oc_texto_resumen(array_merge(opg_oc_neutros(), array('categoria' => 'Armas')), array('total' => 126, 'desde' => 49, 'hasta' => 96, 'paginas' => 3), 1198),
    'Mostrando 49 a 96 de 126 objetos · 1.198 en el catálogo');
p('resumen una pagina', opg_oc_texto_resumen(opg_oc_neutros(), array('total' => 30, 'desde' => 1, 'hasta' => 30, 'paginas' => 1), 30), '30 objetos');
p('resumen uno', opg_oc_texto_resumen(array_merge(opg_oc_neutros(), array('q' => 'a')), array('total' => 1, 'desde' => 1, 'hasta' => 1, 'paginas' => 1), 1198),
    'Mostrando 1 a 1 de 1 objeto · 1.198 en el catálogo');
p('resumen cero', opg_oc_texto_resumen(array_merge(opg_oc_neutros(), array('q' => 'zz')), array('total' => 0, 'desde' => 0, 'hasta' => 0, 'paginas' => 1), 1198), '0 objetos · 1.198 en el catálogo');
tiene('resumen html', opg_oc_html_resumen(opg_oc_neutros(), $pag, 1198), '<p class="ct-total">Mostrando 1 a 48 de 1.198 objetos</p>');

// Paginación
p('paginacion una', opg_oc_html_paginacion(opg_oc_neutros(), 1, 1), '');
$f = array_merge(opg_oc_neutros(), array('q' => 'sable', 'orden' => 'tier'));
$h = opg_oc_html_paginacion($f, 2, 5);
tiene('pag prev', $h, 'rel="prev" href="/op/objetos.php?q=sable&amp;orden=tier"');
tiene('pag next', $h, 'rel="next" href="/op/objetos.php?q=sable&amp;orden=tier&amp;pagina=3"');
tiene('pag texto', $h, 'Página 2 de 5');
tiene('pag aria', $h, 'aria-label="Páginas del catálogo"');
$h = opg_oc_html_paginacion($f, 99, 5);
tiene('pag recorta', $h, 'Página 5 de 5');
no_tiene('pag ultima sin siguiente', $h, 'rel="next"');
$h = opg_oc_html_paginacion($f, 1, 5);
no_tiene('pag primera sin anterior', $h, 'rel="prev"');

// Notas y estados
p('nota vacia', opg_oc_html_nota(false, false), '');
tiene('nota invalido', opg_oc_html_nota(true, false), 'Algún filtro de la dirección no era válido y se ha restablecido.');
tiene('nota sesion', opg_oc_html_nota(false, true), '<a href="/member.php?action=login">Inicia sesión</a> para ver tus objetos.');
tiene('nota no existe', opg_oc_html_nota(false, false, array('id' => 'ZZ<9', 'estado' => 'no_existe')), 'El objeto «ZZ&lt;9» no está en el catálogo.');
$h = opg_oc_html_nota(false, false, array('id' => 'ARM 1', 'estado' => 'oculto'));
tiene('nota oculto', $h, 'está oculto por los filtros actuales');
tiene('nota oculto enlace', $h, 'href="/op/objetos.php?objeto=ARM%201#ARM%201"');

$h = opg_oc_html_estado(array_merge(opg_oc_neutros(), array('q' => 'zzz')));
tiene('estado vacio', $h, 'Ningún objeto coincide con estos filtros.');
tiene('estado limpiar', $h, '>Limpiar filtros</a>');
tiene('estado caja', $h, '<div class="ct-sin-resultados">');
$h = opg_oc_html_estado(array_merge(opg_oc_neutros(), array('alcance' => 'mios', 'categoria' => 'Armas')));
tiene('estado mios con filtros', $h, 'No tienes ningún objeto que coincida con estos filtros.');
$h = opg_oc_html_estado(array_merge(opg_oc_neutros(), array('alcance' => 'mios')));
tiene('estado mios sin objetos', $h, 'Todavía no tienes objetos del catálogo.');
no_tiene('estado mios sin boton', $h, 'Limpiar filtros');
$h = opg_oc_html_estado(opg_oc_neutros(), true);
tiene('estado sesion', $h, 'Inicia sesión para ver tus objetos.');
tiene('estado sesion boton', $h, '<a class="ct-btn ct-btn--primario" href="/member.php?action=login">Iniciar sesión</a>');
$h = opg_oc_html_error();
tiene('error', $h, 'No se pudo cargar el catálogo.');
tiene('error alert', $h, 'role="alert"');

// ── Global: sin rayas largas, sin style en línea ──────────────────────────────────────────────────
$pagina = opg_oc_html_listado_grupos($grupos, array('es_staff' => true, 'con_sesion' => true))
    . opg_oc_html_chips_origen($rec_o, $f) . opg_oc_html_filtros_activos($f) . opg_oc_html_paginacion($f, 2, 5) . opg_oc_html_estado($f)
    . opg_oc_html_vias($ddmn, array('352' => 'A', '410' => 'B'));
no_tiene('global sin raya larga', $pagina, "\u{2014}");
no_tiene('global sin style', $pagina, ' style=');
no_tiene('global sin onclick', $pagina, ' onclick=');

echo $fallos === 0 ? "OK vista catalogo ({$total} comprobaciones)\n" : "{$fallos} FALLOS de {$total}\n";
exit($fallos === 0 ? 0 : 1);
