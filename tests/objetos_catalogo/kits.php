<?php
/**
 * Pruebas de los kits de fabricación en la ficha del catálogo (#61, D-14): la copia del mapa de familias de oficio
 * frente al original (op/functions/op_functions.php), la regla de kit, los textos y el HTML. Sin base de datos.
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

function fila($extra)
{
    return array_merge(array('id' => '1', 'objeto_id' => 'X001', 'nombre' => 'X', 'categoria' => 'Armas', 'subcategoria' => 'Espadas',
        'tier' => '1', 'imagen_id' => '1', 'imagen_avatar' => '', 'imagen' => '', 'berries' => '100', 'exclusivo' => '1',
        'invisible' => '0', 'negro' => '0', 'negro_berries' => '9999999', 'oficio' => '', 'nivel' => '0', 'comerciable' => '0',
        'crafteo_usuarios' => '', 'berriesCrafteo' => '0', 'tiempo_creacion' => '0', 'desbloquear' => '', 'fecha_creacion' => '2024-01-01'), $extra);
}
function item($extra)
{
    return opg_oc_preparar_item(fila($extra));
}

// ── El mapa de familias es idéntico al de oficioFamilia() ──────────────────────────────────────────
$fuente = file_get_contents(__DIR__ . '/../../op/functions/op_functions.php');
t('se lee op_functions.php', $fuente !== false && $fuente !== '');
$ok = preg_match('/function oficioFamilia\(\$oficio_name\)\s*\{\s*static \$familias = (array\(.*?\n    \));/s', $fuente, $m) === 1;
t('se encuentra el mapa en oficioFamilia()', $ok);
$original = array();
if ($ok) {
    $original = eval('return ' . $m[1] . ';');
}
t('el original tiene entradas', is_array($original) && count($original) >= 30);
p('la copia coincide con oficioFamilia() (claves, valores y orden)', opg_oc_familias_oficio(), $original);
// Y la función se comporta igual con cada oficio del original.
foreach ($original as $oficio => $familia) {
    p('familia de ' . $oficio, opg_oc_familia_de($oficio), $familia);
}
p('oficio desconocido es su propia familia', opg_oc_familia_de('Pirata'), 'Pirata');
p('sin tildes ni mayúsculas', opg_oc_familia_de(' medico '), 'Médico');
p('cartografo sin tilde', opg_oc_familia_de('CARTOGRAFO'), 'Navegante');

// El mapa del JS (op_crafteo.html) también coincide con la copia (salvo las identidades, que el JS no lista).
$js = file_get_contents(__DIR__ . '/../../templates/One_Piece_Gaiden_Templates/op_crafteo.html');
t('se encuentra el mapa de op_crafteo.html', $js !== false && preg_match("/const mapeo = \{(.*?)\};/s", $js, $mj) === 1);
if (isset($mj[1])) {
    preg_match_all("/'([^']+)':\s*'([^']+)'/", $mj[1], $pares, PREG_SET_ORDER);
    $mapa_js = array();
    foreach ($pares as $par) {
        $mapa_js[$par[1]] = $par[2];
    }
    $sin_id = array_filter($original, function ($f, $o) {
        return $f !== $o;
    }, ARRAY_FILTER_USE_BOTH);
    ksort($mapa_js);
    ksort($sin_id);
    p('el mapa de op_crafteo.html coincide con el de oficioFamilia()', $mapa_js, $sin_id);
}

// ── Especialidades y oficios conocidos ─────────────────────────────────────────────────────────────
p('especialidades de Artesano', opg_oc_especialidades('Artesano'), array('Herrero', 'Modista'));
p('especialidades de Recolector', opg_oc_especialidades('Recolector'), array('Agreste', 'Mayorista'));
p('Partes no es oficio', opg_oc_oficio_conocido('Partes'), '');
p('vacío no es oficio', opg_oc_oficio_conocido(''), '');
p('medico es Médico', opg_oc_oficio_conocido('medico'), 'Médico');

// ── Regla de kit ───────────────────────────────────────────────────────────────────────────────────
$kit3 = item(array('objeto_id' => 'KAR03', 'categoria' => 'MATERIALES', 'subcategoria' => 'Artesano', 'tier' => '3', 'exclusivo' => '0'));
$partes = item(array('objeto_id' => 'PAR01', 'categoria' => 'Materiales', 'subcategoria' => 'Partes', 'tier' => '2'));
$arma_art = item(array('objeto_id' => 'ARM01', 'categoria' => 'Armas', 'subcategoria' => 'Artesano', 'tier' => '2'));
$kit0 = item(array('objeto_id' => 'KAR00', 'categoria' => 'Materiales', 'subcategoria' => 'Artesano', 'tier' => '0'));
t('kit de Artesano', opg_oc_es_kit($kit3));
t('Partes no es kit', !opg_oc_es_kit($partes));
t('un arma con subcategoría de oficio no es kit', !opg_oc_es_kit($arma_art));
t('tier 0 no es kit', !opg_oc_es_kit($kit0));
t('null no es kit', !opg_oc_es_kit(null));
p('datos del kit', opg_oc_datos_kit($kit3), array('oficio' => 'Artesano', 'tier' => 3, 'pct' => 30, 'especialidades' => array('Herrero', 'Modista')));
p('porcentaje por tier', array_map(function ($t) {
    $k = opg_oc_datos_kit(item(array('categoria' => 'Materiales', 'subcategoria' => 'Médico', 'tier' => (string) $t)));
    return $k['pct'];
}, array(1, 2, 3, 4, 5)), array(10, 20, 30, 40, 50));
p('kit con subcategoría en mayúsculas usa el nombre canónico', opg_oc_datos_kit(item(array('categoria' => 'Materiales', 'subcategoria' => 'MERCADER', 'tier' => '1')))['oficio'], 'Mercader');
p('kit de un oficio con tilde de otra forma', opg_oc_datos_kit(item(array('categoria' => 'Materiales', 'subcategoria' => 'medico', 'tier' => '1')))['especialidades'],
    array('Farmacólogo', 'Doctor'));
p('kit de una especialidad no lista especialidades', opg_oc_datos_kit(item(array('categoria' => 'Materiales', 'subcategoria' => 'Herrero', 'tier' => '2')))['especialidades'], array());
p('Partes sin datos', opg_oc_datos_kit($partes), null);

$existentes = opg_oc_kits_existentes(array($kit3, $partes, $arma_art, item(array('categoria' => 'Materiales', 'subcategoria' => 'médico', 'tier' => '1'))));
p('kits existentes', $existentes, array('artesano' => 'Artesano', 'medico' => 'médico'));

$herrero = item(array('objeto_id' => 'ESP01', 'oficio' => 'Herrero', 'nivel' => '2', 'berriesCrafteo' => '5000'));
$cocina_sin_kit = item(array('objeto_id' => 'COM01', 'oficio' => 'Mercader', 'nivel' => '1'));
$unica = item(array('objeto_id' => '74ESP101', 'oficio' => 'Herrero'));
$no_fab = item(array('objeto_id' => 'TIE01'));
p('fabricable: familia y enlace', opg_oc_kits_para($herrero, $existentes), array('familia' => 'Artesano', 'subcategoria' => 'Artesano'));
p('fabricable de la familia sin kits', opg_oc_kits_para($cocina_sin_kit, $existentes), null);
p('fabricable sin comprobar kits', opg_oc_kits_para($cocina_sin_kit, null), array('familia' => 'Mercader', 'subcategoria' => 'Mercader'));
p('una creación única no es fabricable', opg_oc_kits_para($unica, null), null);
p('un objeto no fabricable', opg_oc_kits_para($no_fab, null), null);
p('solo hay kit con el nombre de la especialidad', opg_oc_kits_para($herrero, array('herrero' => 'Herrero')), array('familia' => 'Artesano', 'subcategoria' => 'Herrero'));
p('oficio con tilde distinta', opg_oc_kits_para(item(array('oficio' => 'Medico')), $existentes), array('familia' => 'Médico', 'subcategoria' => 'médico'));

// ── Textos ─────────────────────────────────────────────────────────────────────────────────────────
p('texto fabricable', opg_oc_texto_kits('fabricable', array('familia' => 'Artesano')),
    'Puedes abaratar su fabricación con un kit de Artesano: reduce el coste y el tiempo un 10 % por cada tier del kit (de T1 a T5, hasta un 50 %). El kit se consume al fabricar y su descuento se acumula con los demás.');
p('texto kit con especialidades', opg_oc_texto_kits('kit', array('oficio' => 'Artesano', 'pct' => 30, 'especialidades' => array('Herrero', 'Modista'))),
    'Con este kit, fabricar objetos de Artesano (y de sus especialidades, Herrero y Modista) cuesta un 30 % menos y tarda un 30 % menos. Se consume al fabricar y su descuento se acumula con los demás.');
p('lista de tres', opg_oc_texto_lista(array('A', 'B', 'C')), 'A, B y C');
p('texto kit sin especialidades', opg_oc_texto_kits('kit', array('oficio' => 'Herrero', 'pct' => 10, 'especialidades' => array())),
    'Con este kit, fabricar objetos de Herrero cuesta un 10 % menos y tarda un 10 % menos. Se consume al fabricar y su descuento se acumula con los demás.');
p('clave desconocida', opg_oc_texto_kits('nada'), '');
foreach (array('titulo_fabricable', 'titulo_kit', 'fabricable', 'kit', 'enlace_fabricable', 'enlace_kit') as $c) {
    no_tiene('sin raya larga en ' . $c, opg_oc_texto_kits($c, array('familia' => 'A', 'oficio' => 'B', 'pct' => 10)), "\xE2\x80\x94");
}

// ── HTML ───────────────────────────────────────────────────────────────────────────────────────────
$ctx = array('kits' => $existentes);
$h = opg_oc_html_kits($herrero, $ctx);
tiene('fabricable: banda', $h, 'oc-via oc-via--kit');
tiene('fabricable: texto', $h, 'Puedes abaratar su fabricación con un kit de Artesano: reduce el coste y el tiempo un 10 % por cada tier del kit (de T1 a T5, hasta un 50 %). El kit se consume al fabricar y su descuento se acumula con los demás.');
tiene('fabricable: enlace al filtro de kits', $h, 'href="/op/objetos.php?categoria=Materiales&amp;subcategoria=Artesano"');
tiene('fabricable: texto del enlace', $h, 'Ver los kits de Artesano');
no_tiene('fabricable: no es el texto del kit', $h, 'Con este kit');
p('familia sin kits no pinta nada', opg_oc_html_kits($cocina_sin_kit, $ctx), '');
p('sin contexto de kits un fabricable no pinta (no cambia lo existente)', opg_oc_html_kits($herrero), '');
t('sin contexto un kit sí pinta', opg_oc_html_kits($kit3) !== '');
p('con kits vacíos tampoco', opg_oc_html_kits($herrero, array('kits' => array())), '');
p('una creación única no pinta', opg_oc_html_kits($unica, $ctx), '');
p('un objeto no fabricable no pinta', opg_oc_html_kits($no_fab, $ctx), '');

$h = opg_oc_html_kits($kit3, $ctx);
tiene('kit: banda', $h, 'oc-via--kit');
tiene('kit: texto', $h, 'Con este kit, fabricar objetos de Artesano (y de sus especialidades, Herrero y Modista) cuesta un 30 % menos');
tiene('kit: enlace a Herrero', $h, 'href="/op/objetos.php?oficio=Herrero"');
tiene('kit: enlace a Modista', $h, 'href="/op/objetos.php?oficio=Modista"');
tiene('kit: texto de enlace Modista', $h, 'Ver los objetos de Modista');
p('kit de familia: tres enlaces', substr_count($h, 'class="oc-enlace"'), 3);
p('kit de especialidad suelta: un enlace', substr_count(opg_oc_html_kits(item(array('categoria' => 'Materiales', 'subcategoria' => 'Herrero', 'tier' => '2')), $ctx), 'class="oc-enlace"'), 1);
tiene('kit: enlace al filtro por oficio', $h, 'href="/op/objetos.php?oficio=Artesano"');
no_tiene('kit: no es el texto del fabricable', $h, 'Puedes abaratar');
p('Partes no pinta nada', opg_oc_html_kits($partes, $ctx), '');
p('un arma de subcategoría Artesano no pinta nada', opg_oc_html_kits($arma_art, $ctx), '');

// Escape: el nombre sale de datos, nunca se pinta crudo.
$raro = item(array('categoria' => 'Materiales', 'subcategoria' => 'Médico', 'tier' => '2'));
$raro['subcategoria'] = 'Médico"><script>';
p('subcategoría rara no es kit (no pinta nada)', opg_oc_html_kits($raro, $ctx), '');
$fab_raro = item(array('oficio' => 'X"><b>', 'nivel' => '1'));
$h = opg_oc_html_kits($fab_raro, array('kits' => array(opg_oc_plegar('X"><b>') => 'X"><b>')));
no_tiene('oficio raro escapado', $h, '<b>');
tiene('oficio raro escapado en el texto', $h, 'X&quot;&gt;&lt;b&gt;');

// En la ficha y en "Cómo conseguirlo".
$f = opg_oc_html_ficha($herrero, $ctx);
tiene('ficha: lleva la banda de kits', $f, 'oc-via--kit');
t('ficha: los kits van dentro de Cómo conseguirlo, tras la fabricación', strpos($f, 'oc-via--fabricacion') < strpos($f, 'oc-via--kit') && strpos($f, 'oc-via--kit') < strpos($f, '</section>'));
no_tiene('ficha de un objeto no fabricable sin kits', opg_oc_html_ficha($no_fab, $ctx), 'oc-via--kit');
tiene('ficha de un kit', opg_oc_html_ficha($kit3, $ctx), 'Con este kit');
no_tiene('ficha de Partes sin kits', opg_oc_html_ficha($partes, $ctx), 'oc-via--kit');
tiene('panel con contexto', opg_oc_html_panel($herrero, $ctx), 'oc-via--kit');
no_tiene('la tarjeta ligera no lleva kits', opg_oc_html_objeto($herrero, $ctx), 'oc-via--kit');
no_tiene('sin contexto la ficha de un fabricable no cambia', opg_oc_html_ficha($herrero), 'oc-via--kit');


// ── Cableado en la página (opg_oc_construir con el doble de $db) ───────────────────────────────────
$db = new DbFalso();
$filas = array(
    fila_cat(array('id' => '1', 'objeto_id' => 'ESP001', 'nombre' => 'Espada de prueba', 'oficio' => 'Herrero', 'nivel' => '1', 'berriesCrafteo' => '100')),
    fila_cat(array('id' => '2', 'objeto_id' => 'MER001', 'nombre' => 'Fardo', 'categoria' => 'Utensilios', 'subcategoria' => 'Carga', 'oficio' => 'Mercader', 'nivel' => '1')),
    fila_cat(array('id' => '3', 'objeto_id' => 'KIT003', 'nombre' => 'Kit de artesano', 'categoria' => 'MATERIALES', 'subcategoria' => 'Artesano', 'tier' => '3', 'exclusivo' => '1')),
    fila_cat(array('id' => '4', 'objeto_id' => 'PAR004', 'nombre' => 'Parte', 'categoria' => 'MATERIALES', 'subcategoria' => 'PARTES', 'tier' => '2', 'exclusivo' => '1')),
);
foreach ($filas as $fl) {
    $db->catalogo[] = $fl;
    $db->detalle[(int) $fl['id']] = fila_det($fl['id']);
}
$r = opg_oc_construir($db, array('objeto' => 'ESP001'), array('uid' => 0, 'es_staff' => false));
$lst = $r['vars']['oc_listado'];
tiene('página: el objeto fabricable de Herrero enlaza a los kits de Artesano', $lst, 'Puedes abaratar su fabricación con un kit de Artesano');
tiene('página: enlace al filtro de kits', $lst, 'href="/op/objetos.php?categoria=Materiales&amp;subcategoria=Artesano"');
$rk = opg_oc_construir($db, array('objeto' => 'KIT003'), array('uid' => 0, 'es_staff' => false));
tiene('página: el kit (abierto) dice cuánto abarata', $rk['vars']['oc_listado'], 'cuesta un 30 % menos y tarda un 30 % menos');
p('página: el objeto abierto lleva una banda de kit', substr_count($lst, 'oc-via oc-via--kit'), 1);
$r = opg_oc_construir($db, array(), array('uid' => 0, 'es_staff' => false));
p('página sin objeto=: el listado ligero no lleva bandas de kit', substr_count($r['vars']['oc_listado'], 'oc-via'), 0);
$r = opg_oc_construir($db, array('objeto' => 'MER001'), array('uid' => 0, 'es_staff' => false));
p('página: Mercader no tiene kits', substr_count($r['vars']['oc_listado'], 'oc-via--kit'), 0);

// ── Comprobación de cordura con datos reales (si el volcado existe) ────────────────────────────────
$volcado = getenv('OPG_CATALOGO_REAL');
if ($volcado && is_file($volcado)) {
    $filas = json_decode(file_get_contents($volcado), true);
    $items = array_map('opg_oc_preparar_item', $filas);
    $kits = opg_oc_kits_existentes($items);
    $fab = $con = 0;
    $sin = array();
    foreach ($items as $it) {
        if (isset($it['vias']['fabricacion'])) {
            $fab++;
            if (opg_oc_kits_para($it, $kits) !== null) {
                $con++;
            } else {
                $sin[opg_oc_familia_de($it['oficio'])] = true;
            }
        }
    }
    echo 'Datos reales: ' . $fab . ' fabricables, ' . $con . ' con kit, ' . count(array_filter($items, 'opg_oc_es_kit')) . ' kits en '
        . count($kits) . ' subcategorías (' . implode(', ', $kits) . '). Familias sin kits: ' . implode(', ', array_keys($sin)) . "\n";
}

if ($fallos) {
    echo "FALLARON {$fallos} de {$total}\n";
    exit(1);
}
echo "OK kits ({$total} comprobaciones)\n";
