<?php
/**
 * Pruebas puras de las reglas del catálogo de objetos (#54): exclusiones, categorías, vías, origen, intercambio,
 * rareza, plegado y elemento preparado. Con ejemplos reales de producción. Sin base de datos.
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

function fila($extra)
{
    return array_merge(array('id' => '1', 'objeto_id' => 'X001', 'nombre' => 'X', 'categoria' => 'Armas', 'subcategoria' => 'Espadas',
        'tier' => '1', 'imagen_id' => '1', 'imagen_avatar' => '', 'imagen' => '', 'berries' => '100', 'exclusivo' => '1',
        'invisible' => '0', 'negro' => '0', 'negro_berries' => '9999999', 'oficio' => '', 'nivel' => '0', 'comerciable' => '0',
        'crafteo_usuarios' => '', 'berriesCrafteo' => '0', 'tiempo_creacion' => '0', 'desbloquear' => '', 'fecha_creacion' => '2024-01-01'), $extra);
}

// Exclusiones
p('excl lista', opg_oc_excluidos(), array('ids' => array('NEKA'), 'prefijos' => array('CFF010')));
p('excl LLST001 (ya no está excluido)', opg_oc_es_excluido('LLST001'), false);
p('excl minusculas', opg_oc_es_excluido('neka'), true);
p('excl prefijo', opg_oc_es_excluido('CFF010'), true);
p('excl prefijo largo', opg_oc_es_excluido('CFF010-02'), true);
p('excl no', opg_oc_es_excluido('CFF011'), false);
p('excl NEKA2 no', opg_oc_es_excluido('NEKA2'), false);

// Categorías
p('categorias', opg_oc_categorias(), array('Consumibles', 'Armas', 'Utensilios', 'Estructuras', 'Materiales', 'Especiales'));
p('canon MATERIALES', opg_oc_categoria_canonica('MATERIALES'), 'Materiales');
p('canon armas', opg_oc_categoria_canonica(' armas '), 'Armas');
p('canon Transportes', opg_oc_categoria_canonica('Transportes'), '');
p('canon vacio', opg_oc_categoria_canonica(null), '');

// En catálogo
p('cat ok', opg_oc_en_catalogo(fila(array('custom' => '0'))), true);
p('cat sin custom', opg_oc_en_catalogo(fila(array())), true);
p('cat custom 1', opg_oc_en_catalogo(fila(array('custom' => '1'))), false);
p('cat MATERIALES', opg_oc_en_catalogo(fila(array('categoria' => 'MATERIALES', 'custom' => 0))), true);
p('cat Transportes', opg_oc_en_catalogo(fila(array('categoria' => 'Transportes'))), false);
p('cat LLST001 (Llamada con Staff, ahora visible)', opg_oc_en_catalogo(fila(array('objeto_id' => 'LLST001'))), true);
p('cat CFF010x', opg_oc_en_catalogo(fila(array('objeto_id' => 'CFF010-5'))), false);
p('cat no array', opg_oc_en_catalogo(null), false);

// Creación única
p('unica 261INV305', opg_oc_es_creacion_unica('261INV305'), true);
p('unica 74MED201', opg_oc_es_creacion_unica('74MED201'), true);
p('unica 310ING301', opg_oc_es_creacion_unica('310ING301'), true);
p('unica no PLC001', opg_oc_es_creacion_unica('PLC001'), false);

// Intercambiable
p('interc tier5', opg_oc_es_intercambiable(fila(array('tier' => '5', 'comerciable' => '0'))), true);
p('interc tier6', opg_oc_es_intercambiable(fila(array('tier' => '6', 'comerciable' => '0'))), false);
p('interc akuma t8', opg_oc_es_intercambiable(fila(array('tier' => '8', 'subcategoria' => 'Akuma no Mi'))), true);
p('interc comerciable 1', opg_oc_es_intercambiable(fila(array('tier' => '1', 'comerciable' => '1'))), false);
p('interc akuma com 1', opg_oc_es_intercambiable(fila(array('tier' => '8', 'subcategoria' => 'akuma no mi', 'comerciable' => '1'))), false);

// Vías: creación única sustituye a las demás
$u = fila(array('objeto_id' => '261INV305', 'exclusivo' => '0', 'tier' => '2', 'oficio' => 'Inventor', 'negro' => '1', 'comerciable' => '0'));
p('unica vias', opg_oc_vias($u), array('unica' => array('intercambio' => true)));
p('unica origen', opg_oc_origen($u, opg_oc_vias($u)), 'unica');
$u2 = fila(array('objeto_id' => '74MED201', 'tier' => '7', 'comerciable' => '1'));
p('unica sin intercambio', opg_oc_vias($u2), array('unica' => array('intercambio' => false)));

// Tienda: materiales "Partes de..." de tienda
$plc = fila(array('objeto_id' => 'PLC001', 'categoria' => 'MATERIALES', 'subcategoria' => 'Partes', 'tier' => '1', 'exclusivo' => '0', 'berries' => '5000', 'invisible' => '1'));
p('PLC001 vias', opg_oc_vias($plc), array('tienda' => array('berries' => 5000)));
p('PLC001 origen', opg_oc_origen($plc, opg_oc_vias($plc)), 'material');
$pafm = fila(array('objeto_id' => 'PAFM003', 'categoria' => 'Materiales', 'subcategoria' => 'partes', 'tier' => '3', 'exclusivo' => '0', 'berries' => '90000'));
p('PAFM003 vias', array_keys(opg_oc_vias($pafm)), array('tienda'));
p('PAFM003 origen', opg_oc_origen($pafm, opg_oc_vias($pafm)), 'material');
p('tienda tier 4 no', array_keys(opg_oc_vias(fila(array('exclusivo' => '0', 'tier' => '4')))), array());
p('tienda exclusivo 1 no', array_keys(opg_oc_vias(fila(array('exclusivo' => '1', 'tier' => '1')))), array());

// Fabricación abierta
$ptb = fila(array('objeto_id' => 'PTBYS005', 'categoria' => 'Materiales', 'subcategoria' => 'Partes', 'tier' => '5', 'exclusivo' => '1',
    'oficio' => 'Herrero', 'nivel' => '4', 'berriesCrafteo' => '250000', 'tiempo_creacion' => '48', 'desbloquear' => 'Herrería avanzada'));
p('PTBYS005 vias', opg_oc_vias($ptb), array('fabricacion' => array('oficio' => 'Herrero', 'nivel' => 4, 'berries' => 250000,
    'horas' => 48, 'desbloquear' => 'Herrería avanzada', 'uids' => array(), 'exclusiva' => false)));
p('PTBYS005 origen', opg_oc_origen($ptb, opg_oc_vias($ptb)), 'material');
$pges = fila(array('objeto_id' => 'PGES005', 'categoria' => 'Materiales', 'subcategoria' => 'Partes', 'tier' => '5', 'oficio' => 'Ingeniero', 'tiempo_creacion' => '0.5'));
p('PGES005 horas decimales', opg_oc_vias($pges)['fabricacion']['horas'], 0.5);

// Receta exclusiva con uids
$ddmn = fila(array('objeto_id' => 'DDMN003-352-01', 'categoria' => 'Utensilios', 'subcategoria' => 'Den Den Mushi', 'tier' => '3', 'exclusivo' => '1',
    'oficio' => 'Ingeniero', 'nivel' => '2', 'crafteo_usuarios' => '352, 410,352', 'tiempo_creacion' => '999999'));
$v = opg_oc_vias($ddmn);
p('DDMN uids', $v['fabricacion']['uids'], array('352', '410'));
p('DDMN exclusiva', $v['fabricacion']['exclusiva'], true);
p('DDMN horas no fijado', $v['fabricacion']['horas'], null);
p('DDMN origen', opg_oc_origen($ddmn, $v), '');
p('horas 12000000', opg_oc_horas('12000000'), null);
p('horas 998', opg_oc_horas('998'), 998);
p('horas basura', opg_oc_horas('abc'), null);
p('horas vacio', opg_oc_horas(''), null);

// Mercado negro
$neg = fila(array('objeto_id' => 'NEG201', 'categoria' => 'Consumibles', 'subcategoria' => 'Pociones', 'tier' => '3', 'exclusivo' => '1', 'negro' => '1', 'negro_berries' => '750000'));
p('negro vias (marcador interno sin precio)', opg_oc_vias($neg), array('negro' => array()));
p('negro solo: origen vacio', opg_oc_origen($neg, opg_oc_vias($neg)), '');
$neg2 = fila(array('objeto_id' => 'NEG202', 'tier' => '5', 'exclusivo' => '1', 'negro' => '1', 'negro_berries' => '9999999'));
p('negro 9999999 sigue siendo marcador', opg_oc_vias($neg2), array('negro' => array()));
p('negro tier 6 no', opg_oc_vias(fila(array('tier' => '6', 'exclusivo' => '1', 'negro' => '1'))), array());
p('negro tier 0 no', opg_oc_vias(fila(array('tier' => '0', 'exclusivo' => '1', 'negro' => '1'))), array());
p('negro precio vacio sin via', opg_oc_vias(fila(array('tier' => '2', 'exclusivo' => '1', 'negro' => '1', 'negro_berries' => ''))), array());
p('negro precio 0 sin via', opg_oc_vias(fila(array('tier' => '2', 'exclusivo' => '1', 'negro' => '1', 'negro_berries' => '0'))), array());
p('negro precio 0 origen recompensa', opg_oc_origen(fila(array('tier' => '2', 'exclusivo' => '1', 'negro' => '1', 'negro_berries' => '0')), array()), 'recompensa');
p('negro id con sufijo sin via', opg_oc_vias(fila(array('objeto_id' => 'ABC001-2', 'tier' => '2', 'exclusivo' => '1', 'negro' => '1', 'negro_berries' => '500'))), array());
p('negro id con guion sin cifras si', array_keys(opg_oc_vias(fila(array('objeto_id' => 'ABC-X', 'tier' => '2', 'exclusivo' => '1', 'negro' => '1', 'negro_berries' => '500')))), array('negro'));
p('negro precio normal', opg_oc_vias(fila(array('tier' => '2', 'exclusivo' => '1', 'negro' => '1', 'negro_berries' => '1200'))), array('negro' => array()));

// Tienda y fabricación a la vez; negro con tienda no es origen negro
$ambas = fila(array('objeto_id' => 'ESP101', 'tier' => '2', 'exclusivo' => '0', 'berries' => '300', 'oficio' => 'Herrero', 'nivel' => '1', 'berriesCrafteo' => '200', 'tiempo_creacion' => '2'));
p('ambas claves', array_keys(opg_oc_vias($ambas)), array('tienda', 'fabricacion'));
p('ambas origen', opg_oc_origen($ambas, opg_oc_vias($ambas)), '');
$neg_tienda = fila(array('tier' => '2', 'exclusivo' => '0', 'negro' => '1', 'negro_berries' => '5'));
p('negro+tienda origen', opg_oc_origen($neg_tienda, opg_oc_vias($neg_tienda)), '');

// Sin vía: Wazamono, Especiales, MT
$waz = fila(array('objeto_id' => 'WAZ501', 'categoria' => 'Especiales', 'subcategoria' => 'Wazamono', 'tier' => '5', 'exclusivo' => '1', 'invisible' => '1'));
p('WAZ501 vias', opg_oc_vias($waz), array());
p('WAZ501 origen', opg_oc_origen($waz, opg_oc_vias($waz)), 'recompensa');
$hlw = fila(array('objeto_id' => 'HLW501', 'categoria' => 'Especiales', 'subcategoria' => 'Súper Especial', 'tier' => '5', 'exclusivo' => '1'));
p('HLW501 origen', opg_oc_origen($hlw, opg_oc_vias($hlw)), 'recompensa');
$mt = fila(array('objeto_id' => 'MT1011', 'categoria' => 'Especiales', 'subcategoria' => 'MT', 'tier' => '4', 'exclusivo' => '1'));
p('MT1011 origen', opg_oc_origen($mt, opg_oc_vias($mt)), 'recompensa');
p('origen no array', opg_oc_origen(null, array()), '');
p('origen vias nulo', opg_oc_origen($waz, null), 'recompensa');

// Material con vía de mercado negro gana material
$mn = fila(array('objeto_id' => 'PNG001', 'categoria' => 'Materiales', 'subcategoria' => 'Partes', 'tier' => '4', 'exclusivo' => '1', 'negro' => '1'));
p('material antes de negro', opg_oc_origen($mn, opg_oc_vias($mn)), 'material');
// Materiales que no son Partes
$mm = fila(array('objeto_id' => 'MAD001', 'categoria' => 'Materiales', 'subcategoria' => 'Madera', 'tier' => '1', 'exclusivo' => '0'));
p('materiales no partes', opg_oc_origen($mm, opg_oc_vias($mm)), '');

// Rareza
p('rareza 1', opg_oc_rareza('1'), 'gris');
p('rareza 2', opg_oc_rareza(2), 'verde');
p('rareza 3', opg_oc_rareza('3'), 'azul');
p('rareza 4', opg_oc_rareza('4'), 'morado');
p('rareza 5', opg_oc_rareza('5'), 'dorado');
p('rareza 6', opg_oc_rareza('6'), 'arcoiris');
p('rareza 99', opg_oc_rareza('99'), 'arcoiris');
p('rareza 0', opg_oc_rareza('0'), 'naranja');
p('rareza -1', opg_oc_rareza('-1'), 'naranja');
p('rareza vacia', opg_oc_rareza(''), 'naranja');
p('rareza null', opg_oc_rareza(null), 'naranja');
p('rarezas claves', array_keys(opg_oc_rarezas()), array('gris', 'verde', 'azul', 'morado', 'dorado', 'arcoiris', 'naranja'));

// Plegar
p('plegar tildes', opg_oc_plegar('  Súper   ESPECIAL '), 'super especial');
p('plegar ñ', opg_oc_plegar('Cañón'), 'canon');
p('plegar vacio', opg_oc_plegar(null), '');
p('plegar tab', opg_oc_plegar("Akuma\tno\nMi"), 'akuma no mi');
p('plegar utf8 roto da UTF-8 valido', mb_check_encoding(opg_oc_plegar("a\xFFb"), 'UTF-8'), true);

// Elemento preparado
$it = opg_oc_preparar_item(fila(array('id' => '77', 'objeto_id' => 'PLC001', 'nombre' => 'Parte de Lámina', 'categoria' => 'MATERIALES',
    'subcategoria' => 'Partes', 'tier' => '1', 'imagen_id' => '2', 'imagen_avatar' => '', 'imagen' => 'https://x.test/a.png', 'exclusivo' => '0',
    'berries' => '5000', 'invisible' => '1', 'oc_coincide' => '0', 'pos_sql' => '12', 'oficio' => ' Herrero ', 'crafteo_usuarios' => '9,10')));
p('item claves', array_keys($it), array('id', 'objeto_id', 'nombre', 'categoria', 'subcategoria', 'tier', 'rareza', 'imagen', 'berries',
    'invisible', 'fecha', 'pos_sql', 'oficio', 'intercambiable', 'vias', 'origen', 'uids_receta', 'coincide', 'tuyo', 'cantidad', 'copias'));
p('item id', $it['id'], 77);
p('item categoria', $it['categoria'], 'Materiales');
p('item tier', $it['tier'], 1);
p('item rareza', $it['rareza'], 'verde');
p('item imagen', $it['imagen'], 'https://x.test/a.png');
p('item invisible', $it['invisible'], true);
p('item coincide', $it['coincide'], false);
p('item pos_sql', $it['pos_sql'], 12);
p('item oficio', $it['oficio'], 'Herrero');
p('item vias', array_keys($it['vias']), array('tienda', 'fabricacion'));
p('item origen', $it['origen'], 'material');
p('item uids', $it['uids_receta'], array('9', '10'));
p('item visor', array($it['tuyo'], $it['cantidad'], $it['copias']), array(false, 0, 0));
p('item intercambiable', $it['intercambiable'], true);

$it2 = opg_oc_preparar_item(fila(array('imagen_avatar' => 'javascript:alert(1)', 'imagen' => '/images/op/a.png', 'invisible' => '0')));
p('item imagen respaldo', $it2['imagen'], '/images/op/a.png');
p('item invisible 0', $it2['invisible'], false);
p('item coincide por defecto', $it2['coincide'], true);
p('item sin uids', $it2['uids_receta'], array());
$it3 = opg_oc_preparar_item(fila(array('imagen_avatar' => 'data:x', 'imagen' => '//evil/x.png')));
p('item imagen insegura', $it3['imagen'], '');
$it4 = opg_oc_preparar_item(fila(array('objeto_id' => '261INV305', 'oficio' => 'Inventor', 'crafteo_usuarios' => '261')));
p('item unica sin uids', $it4['uids_receta'], array());
p('item unica origen', $it4['origen'], 'unica');
$it5 = opg_oc_preparar_item(null);
p('item nulo id', $it5['id'], 0);
p('item nulo origen', $it5['origen'], 'recompensa');

if ($fallos > 0) {
    echo "FALLARON {$fallos} de {$total}\n";
    exit(1);
}
echo "OK reglas del catálogo de objetos ({$total} comprobaciones)\n";
