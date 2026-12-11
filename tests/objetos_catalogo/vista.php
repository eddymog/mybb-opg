<?php
/**
 * Pruebas puras del HTML del catálogo de objetos (#56): tarjeta, ficha, vías, etiquetas de origen, filtros,
 * resumen y estados (listado de iconos de la #64), con ejemplos reales de cada vía y cada origen y valores centinela de no fuga.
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

// ── Tarjeta ligera: ejemplos reales de cada origen (215 12.2) ────────────────────────────────────
$unica = item(array('id' => '5', 'objeto_id' => '261INV305', 'nombre' => 'Invento de Eddy', 'categoria' => 'Utensilios', 'subcategoria' => 'Inventos',
    'exclusivo' => '0', 'tier' => '2', 'oficio' => 'Inventor', 'negro' => '1', 'comerciable' => '0', 'imagen_id' => '3', 'imagen' => '/images/op/inv.png'));
$h = opg_oc_html_objeto($unica, array());
tiene('unica li', $h, '<li class="oc-item"><a class="oc-icono oc-icono--azul" id="261INV305" data-id="5" href="/op/objetos.php?objeto=261INV305#261INV305">');
t('unica una sola li', substr_count($h, '<li') === 1 && substr($h, -9) === '</a></li>');
tiene('unica nombre', $h, '<span class="oc-nombre">Invento de Eddy</span>');
no_tiene('la franja de rareza la pinta el CSS (sin elemento)', $h, 'oc-franja');
tiene('unica texto para lectores', $h, '<span class="oc-sr">Rareza Azul, Tier 2</span>');
tiene('unica origen', $h, '<i class="oc-marca oc-marca--unica fa-solid fa-wand-magic-sparkles" role="img" title="Creación única" aria-label="Creación única"></i>');
no_tiene('sin subcategoría ni chips', $h, 'oc-subcategoria');
no_tiene('sin precio de tienda', $h, 'oc-precio');
no_tiene('sin ficha en línea', $h, 'oc-ficha');
no_tiene('sin details', $h, '<details');
tiene('unica imagen lazy', $h, 'loading="lazy" decoding="async"');
tiene('unica imagen tam', $h, 'width="56" height="56" ');
tiene('unica imagen directa en el enlace (sin envoltorio)', $h, '"><img src="/images/op/inv.png" alt="" width="56" height="56" loading="lazy" decoding="async"><span class="oc-nombre">');
tiene('unica imagen src', $h, 'src="/images/op/inv.png"');
tiene('unica alt vacio', $h, 'alt=""');
no_tiene('unica cerrada: sin aria-expanded', $h, 'aria-expanded');
no_tiene('unica sin destacado', $h, 'oc-icono--destacado');
no_tiene('sin style en linea', $h, 'style=');
no_tiene('sin marcas personales sin sesión', $h, 'Lo tienes');

// Objeto abierto: icono destacado y fila de ficha justo después (con el panel completo)
$ab = opg_oc_html_objeto($unica, array('objeto_abierto' => $unica));
tiene('abierto: destacado', $ab, 'oc-icono oc-icono--azul oc-icono--destacado"');
tiene('abierto: aria-expanded', $ab, ' aria-expanded="true">');
tiene('abierto: fila de ficha', $ab, '</a></li><li class="oc-ficha-fila"><header class="oc-panel__cabecera oc-panel__cabecera--azul">');
tiene('abierto: ficha completa', $ab, '<div class="oc-ficha">');
$otro = item(array('id' => '6', 'objeto_id' => 'OTRO1'));
$ab2 = opg_oc_html_objeto($otro, array('objeto_abierto' => $unica));
no_tiene('otro objeto: sin destacado', $ab2, 'oc-icono--destacado');
no_tiene('otro objeto: sin ficha', $ab2, 'oc-ficha-fila');

// Enlace con filtros
$h = opg_oc_html_objeto($unica, array('url_base' => opg_oc_url(array_merge(opg_oc_neutros(), array('categoria' => 'Armas', 'orden' => 'nombre', 'pagina' => 3)))));
tiene('enlace conserva filtros, sin pagina', $h, 'href="/op/objetos.php?categoria=Armas&amp;orden=nombre&amp;objeto=261INV305#261INV305"');

$mat = item(array('id' => '9', 'objeto_id' => 'PLC001', 'nombre' => 'Parte de Lámina', 'categoria' => 'MATERIALES', 'subcategoria' => 'Partes',
    'tier' => '1', 'exclusivo' => '0', 'berries' => '5000', 'invisible' => '1', 'imagen_id' => '9'));
$h = opg_oc_html_objeto($mat, array());
tiene('material origen', $h, 'oc-marca--material fa-solid fa-cubes" role="img" title="Material de fabricación" aria-label="Material de fabricación"');
tiene('material rareza arcoiris', $h, 'oc-icono--arcoiris');
tiene('material rareza texto', $h, 'Rareza Arcoíris, Tier 1');
tiene('material icono categoria', $h, 'fa-cubes');
no_tiene('material no negro', $h, 'ho-chip--negro');
no_tiene('invisible sin staff: sin ojo tachado', $h, 'fa-eye-slash');
$h = opg_oc_html_objeto($mat, array('es_staff' => true));
tiene('invisible para staff: ojo tachado', $h, 'oc-marca--invisible fa-solid fa-eye-slash" role="img" title="Objeto invisible (solo staff)" aria-label="Objeto invisible (solo staff)"');
tiene('invisible para staff: icono', $h, 'fa-eye-slash');
$vis = item(array('id' => '10', 'objeto_id' => 'VIS001', 'invisible' => '0'));
no_tiene('visible para staff: sin ojo', opg_oc_html_objeto($vis, array('es_staff' => true)), 'fa-eye-slash');

$neg = item(array('id' => '11', 'objeto_id' => 'NEG201', 'nombre' => 'Elixir', 'categoria' => 'Consumibles', 'subcategoria' => 'Pociones', 'tier' => '3',
    'exclusivo' => '1', 'negro' => '1', 'negro_berries' => '750000', 'imagen_id' => '4'));
$h = opg_oc_html_objeto($neg, array());
no_tiene('negro solo sin insignia de origen', $h, 'oc-marca--origen');
tiene('negro rareza morado', $h, 'oc-icono--morado');

$rec = item(array('id' => '12', 'objeto_id' => 'WAZ501', 'nombre' => 'Wazamono', 'categoria' => 'Especiales', 'subcategoria' => 'Wazamono', 'tier' => '5',
    'exclusivo' => '1', 'invisible' => '1', 'imagen_id' => '0'));
$h = opg_oc_html_objeto($rec, array());
tiene('recompensa origen', $h, 'oc-marca--recompensa fa-solid fa-gift" role="img" title="Recompensa o evento" aria-label="Recompensa o evento"');
tiene('recompensa rareza naranja', $h, 'oc-icono--naranja');

$sin = item(array('id' => '13', 'objeto_id' => 'ESP101', 'nombre' => 'Espada', 'tier' => '2', 'exclusivo' => '0', 'berries' => '1500', 'oficio' => 'Herrero',
    'nivel' => '1', 'berriesCrafteo' => '200', 'tiempo_creacion' => '2'));
$h = opg_oc_html_objeto($sin, array());
no_tiene('sin etiqueta de origen', $h, 'oc-marca');
no_tiene('sin etiqueta mercado negro', $h, 'ho-chip--negro');

// Imagen del propio sitio: ruta relativa; de otro sitio: URL completa
$h = opg_oc_html_objeto(item(array('imagen' => 'https://onepiecegaiden.com/images/op/a.png')), array());
tiene('imagen del sitio: ruta relativa', $h, '<img src="/images/op/a.png"');
$h = opg_oc_html_objeto(item(array('imagen' => 'https://otro.example/a.png')), array());
tiene('imagen externa: URL completa', $h, '<img src="https://otro.example/a.png"');
$h = opg_oc_html_objeto(item(array('imagen' => 'https://onepiecegaiden.com.evil.example/a.png')), array());
tiene('imagen de un dominio parecido: URL completa', $h, '<img src="https://onepiecegaiden.com.evil.example/a.png"');

// Sin imagen o imagen peligrosa: icono de categoría
foreach (array('javascript:alert(1)' => 'js', '//evil.example/x.png' => 'doble barra', 'data:text/html,x' => 'data', '' => 'vacia') as $url => $n) {
    $x = item(array('imagen_avatar' => $url, 'imagen' => $url, 'categoria' => 'Armas'));
    $h = opg_oc_html_objeto($x, array());
    no_tiene('imagen ' . $n, $h, '<img');
    tiene('imagen ' . $n . ' icono', $h, 'fa-khanda');
}

// objeto_id vacío o con solo espacios: sin id ni fragmento, enlace a la misma lista
foreach (array('' => 'vacío', '   ' => 'espacios') as $vacio => $nom) {
    $sinid = item(array('id' => '77', 'objeto_id' => $vacio, 'nombre' => 'Sin id'));
    $h = opg_oc_html_objeto($sinid, array());
    no_tiene("id {$nom}: sin atributo id", $h, ' id="');
    no_tiene("id {$nom}: sin fragmento", $h, '#');
    no_tiene("id {$nom}: sin objeto=", $h, 'objeto=');
    tiene("id {$nom}: data-id entero", $h, 'data-id="77"');
    tiene("id {$nom}: enlace a la misma lista", $h, 'href="/op/objetos.php"');
    $h = opg_oc_html_objeto($sinid, array('url_base' => '/op/objetos.php?categoria=Armas'));
    tiene("id {$nom}: la lista conserva los filtros", $h, 'href="/op/objetos.php?categoria=Armas"');
}

// Sitio para acortar imágenes (O1)
p('sitio: bburl con barra final', opg_oc_sitio('https://foro.example/'), 'https://foro.example');
p('sitio: http válido', opg_oc_sitio('http://foro.example'), 'http://foro.example');
foreach (array('', 'foro.example', 'javascript:alert(1)', 'ftp://x.example', 'https://', 'https://a b.example', '//x.example') as $mal) {
    p('sitio inválido (' . $mal . '): constante', opg_oc_sitio($mal), OPG_OC_SITIO);
}
$h = opg_oc_html_objeto(item(array('imagen' => 'https://foro.example/images/a.png')), array('sitio' => 'https://foro.example'));
tiene('sitio propio: ruta relativa', $h, '<img src="/images/a.png"');
$h = opg_oc_html_objeto(item(array('imagen' => 'https://foro.example.evil.test/a.png')), array('sitio' => 'https://foro.example'));
tiene('sitio parecido: no se acorta', $h, '<img src="https://foro.example.evil.test/a.png"');

// Marcas personales solo con sesión
$mio = $unica;
$mio['tuyo'] = true;
$mio['cantidad'] = 3;
$mio['copias'] = 1;
$h = opg_oc_html_objeto($mio, array('con_sesion' => true));
tiene('marca tuyo', $h, '<i class="oc-marca oc-marca--tuyo fa-solid fa-check" role="img" title="Lo tienes" aria-label="Lo tienes"></i>');
tiene('marca copia', $h, '<i class="oc-marca oc-marca--copia fa-solid fa-clone" role="img" title="Tienes una copia" aria-label="Tienes una copia"></i>');
tiene('marcas en su contenedor', $h, '<span class="oc-marcas">');
$h = opg_oc_html_objeto($mio, array());
no_tiene('sin sesion sin tuyo', $h, 'Lo tienes');
no_tiene('sin sesion sin copia', $h, 'Tienes una copia');
// El aviso de copias vive en el panel
$h = opg_oc_html_panel($mio, array('con_sesion' => true));
tiene('aviso copias', $h, 'Lo tienes en tu inventario (3 copias).');
tiene('aviso una copia', $h, 'Tienes una copia de este objeto.');
$mio['cantidad'] = 1;
tiene('aviso una', opg_oc_html_panel($mio, array('con_sesion' => true)), '(1 copia).');

// Clases que captura el manejador global de headerinclude: nunca en el listado ni en el panel
$todo = opg_oc_html_objeto($mio, array('con_sesion' => true, 'es_staff' => true, 'objeto_abierto' => $mio))
    . opg_oc_html_listado_plano(array($unica, $mat, $neg, $rec, $sin), array('es_staff' => true, 'con_sesion' => true));
foreach (array('item-outer', 'tooltiptext', 'item-tooltip', 'tooltip') as $prohibida) {
    no_tiene('sin la clase ' . $prohibida . ' (headerinclude)', $todo, $prohibida);
}
preg_match_all('/class="([^"]*)"/', $todo, $clases);
$sueltas = array();
foreach ($clases[1] as $lista_clases) {
    foreach (preg_split('/\s+/', $lista_clases) as $c1) {
        if (in_array($c1, array('item-outer', 'tooltiptext', 'item-tooltip', 'tooltip'), true)) {
            $sueltas[] = $c1;
        }
    }
}
p('ninguna clase capturada por headerinclude', $sueltas, array());
no_tiene('sin mercado negro', strtolower($todo), 'mercado negro');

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
foreach (array($h, opg_oc_html_objeto($neg, array()), opg_oc_html_objeto($neg3, array()), opg_oc_html_panel($neg, array()), opg_oc_html_panel($neg3, array())) as $i => $hh) {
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
$h = opg_oc_html_panel($it, array('es_staff' => false));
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
$h = opg_oc_html_panel($it, array('es_staff' => true));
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
$h = opg_oc_html_panel($raro, array('es_staff' => true));
$hl = opg_oc_html_objeto($raro, array('es_staff' => true));
no_tiene('id raro sin comilla cruda', $hl, 'id="A"B');
tiene('id raro attr', $hl, 'id="A&quot;B&lt;C&amp;D"');
tiene('id raro enlace', $hl, 'objeto=A%22B%3CC%26D#A%22B%3CC%26D"');
tiene('id raro url', $h, 'q=A%22B%3CC%26D&amp;periodo=todo');
tiene('id raro editar', $h, 'objeto_id=A%22B%3CC%26D"');

// ── Listado ───────────────────────────────────────────────────────────────────────────────────────
$plano = opg_oc_html_listado_plano(array($unica, $mat), array());
tiene('plano seccion', $plano, '<section class="oc-listado"');
t('plano una grid', substr_count($plano, '<ul class="oc-grid">') === 1);
no_tiene('plano sin h2', $plano, '<h2');
no_tiene('plano sin h3', $plano, '<h3');
t('plano dos iconos', substr_count($plano, '<li class="oc-item">') === 2);

$grupos = array(
    array('categoria' => 'Armas', 'categoria_total' => 126, 'subcategoria' => 'Espadas', 'subcategoria_total' => 40, 'items' => array($it)),
    array('categoria' => 'Armas', 'categoria_total' => 126, 'subcategoria' => 'Lanzas', 'subcategoria_total' => 1, 'items' => array($sin)),
    array('categoria' => 'Materiales', 'categoria_total' => 263, 'subcategoria' => 'Partes', 'subcategoria_total' => 12, 'items' => array($mat)),
);
$h = opg_oc_html_listado_grupos($grupos, array());
t('un h2 por categoria', substr_count($h, '<h2 class="oc-categoria">') === 2);
tiene('h2 Armas', $h, '<h2 class="oc-categoria">Armas · 126</h2>');
tiene('h2 Materiales', $h, '<h2 class="oc-categoria">Materiales · 263</h2>');
t('un h3 por grupo', substr_count($h, '<h3 class="oc-subcategoria">') === 3);
tiene('h3 con recuento', $h, '<h3 class="oc-subcategoria">Partes · 12</h3>');
tiene('h3 normal', $h, '<h3 class="oc-subcategoria">Espadas · 40</h3>');
no_tiene('sin continuaciones', $h, 'continúa');
no_tiene('sin continuación', $h, 'continuación');
t('una grid por grupo', substr_count($h, '<ul class="oc-grid">') === 3);
t('no h1', strpos($h, '<h1') === false);
$h = opg_oc_html_listado_grupos(array(array('categoria' => 'Armas<script>', 'subcategoria' => '', 'items' => array())), array());
tiene('h2 escapado', $h, 'Armas&lt;script&gt;');
no_tiene('h2 sin h3 sin subcat', $h, '<h3');

// opg_oc_grupos_todos: todo en una página, sin continuaciones
$lista = array();
for ($i = 1; $i <= 130; $i++) {
    $lista[] = item(array('id' => (string) $i, 'objeto_id' => 'G' . $i, 'nombre' => 'G' . $i, 'categoria' => $i <= 100 ? 'Armas' : 'Consumibles',
        'subcategoria' => $i % 2 ? 'Impares' : 'Pares'));
}
$lista = opg_oc_ordenar($lista, 'categoria');
$gt = opg_oc_grupos_todos($lista, 'categoria');
p('grupos_todos total', $gt['total'], 130);
p('grupos_todos: cuatro grupos', count($gt['grupos']), 4);
$n_items = 0;
$banderas = array();
foreach ($gt['grupos'] as $g) {
    $n_items += count($g['items']);
    $banderas[] = array($g['cat_continuacion'], $g['cat_continua'], $g['sub_continuacion'], $g['sub_continua']);
}
p('grupos_todos: todos los elementos', $n_items, 130);
p('grupos_todos: banderas siempre false', array_unique(array_map('json_encode', $banderas)), array(json_encode(array(false, false, false, false))));
$tot = array();
foreach ($gt['grupos'] as $g) {
    $tot[$g['categoria'] . '/' . $g['subcategoria']] = array($g['cat_total'], $g['sub_total']);
}
p('grupos_todos: totales de categoría y subcategoría', $tot, array('Consumibles/Impares' => array(30, 15), 'Consumibles/Pares' => array(30, 15),
    'Armas/Impares' => array(100, 50), 'Armas/Pares' => array(100, 50)));
$gp = opg_oc_grupos_todos($lista, 'nombre');
p('grupos_todos plano: un grupo con todo', array(count($gp['grupos']), count($gp['grupos'][0]['items']), $gp['grupos'][0]['plano']), array(1, 130, true));
p('grupos_todos vacío', opg_oc_grupos_todos(array(), 'categoria'), array('total' => 0, 'grupos' => array()));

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

// Select de origen (#64)
$rec_o = array('unica' => 10, 'material' => 0, 'recompensa' => 2, 'sin' => 83);
$f = array_merge(opg_oc_neutros(), array('categoria' => 'Armas', 'pagina' => 4, 'origen' => 'unica'));
$h = opg_oc_html_opciones_origen($rec_o, 'unica');
tiene('origen todos', $h, '<option value="">Todos</option>');
tiene('origen elegido', $h, '<option value="unica" selected>Creación única (10)</option>');
tiene('origen vacio desactivado', $h, '<option value="material" disabled>Material de fabricación (0)</option>');
tiene('origen recompensa', $h, '<option value="recompensa">Recompensa o evento (2)</option>');
tiene('origen sin etiqueta', $h, '<option value="sin">Sin etiqueta (83)</option>');
p('origen: cuatro opciones más Todos', substr_count($h, '<option '), 5);
no_tiene('origen sin mercado negro', strtolower($h), 'negro');
$h = opg_oc_html_opciones_origen(array('unica' => 0, 'material' => 0, 'recompensa' => 0, 'sin' => 0), 'unica');
tiene('origen elegido con 0 no se desactiva', $h, '<option value="unica" selected>Creación única (0)</option>');
no_tiene('origen sin recuentos: sin cifras', opg_oc_html_opciones_origen(null, ''), '(');
tiene('origen valor extraño se conserva escapado', opg_oc_html_opciones_origen($rec_o, 'x<y'), '<option value="x&lt;y" selected>x&lt;y</option>');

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
$pag = array('total' => 1198);
p('resumen sin filtros', opg_oc_texto_resumen(opg_oc_neutros(), $pag, 1198), '1.198 objetos');
p('resumen con filtros', opg_oc_texto_resumen(array_merge(opg_oc_neutros(), array('categoria' => 'Armas')), array('total' => 126), 1198), '126 de 1.198 objetos');
p('resumen sin filtros, pocos', opg_oc_texto_resumen(opg_oc_neutros(), array('total' => 30), 30), '30 objetos');
p('resumen uno', opg_oc_texto_resumen(array_merge(opg_oc_neutros(), array('q' => 'a')), array('total' => 1), 1198), '1 de 1.198 objetos');
p('resumen un objeto', opg_oc_texto_resumen(opg_oc_neutros(), array('total' => 1), 1), '1 objeto');
p('resumen cero', opg_oc_texto_resumen(array_merge(opg_oc_neutros(), array('q' => 'zz')), array('total' => 0), 1198), '0 de 1.198 objetos');
p('resumen ignora pagina', opg_oc_texto_resumen(array_merge(opg_oc_neutros(), array('pagina' => 5)), $pag, 1198), '1.198 objetos');
tiene('resumen html', opg_oc_html_resumen(opg_oc_neutros(), $pag, 1198), '<p class="ct-total">1.198 objetos</p>');

// opg_oc_html_paginacion ya no se usa en la página (la limpieza es la #66), pero sigue existiendo
$f = array_merge(opg_oc_neutros(), array('q' => 'sable', 'orden' => 'tier'));
p('paginacion una', opg_oc_html_paginacion($f, 1, 1), '');
tiene('paginacion sigue siendo válida', opg_oc_html_paginacion($f, 2, 5), 'Página 2 de 5');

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
    . opg_oc_html_opciones_origen($rec_o, '') . opg_oc_html_filtros_activos($f) . opg_oc_html_estado($f)
    . opg_oc_html_vias($ddmn, array('352' => 'A', '410' => 'B'));
no_tiene('global sin raya larga', $pagina, "\u{2014}");
no_tiene('global sin style', $pagina, ' style=');
no_tiene('global sin onclick', $pagina, ' onclick=');

echo $fallos === 0 ? "OK vista catalogo ({$total} comprobaciones)\n" : "{$fallos} FALLOS de {$total}\n";
exit($fallos === 0 ? 0 : 1);
