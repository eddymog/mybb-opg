<?php
/** Pruebas puras del registro de cambios de objetos (inc/plugins/lib/objetos_cambios.php). */
define('IN_MYBB', 1);
require __DIR__ . '/../../inc/plugins/lib/objetos_cambios.php';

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

function fila($extra = array())
{
    $base = array('id' => 5123, 'custom' => 0, 'objeto_id' => 'KAT001', 'nombre' => 'Katana', 'categoria' => 'Armas',
        'subcategoria' => 'Armas de Filo', 'tier' => 2, 'imagen_id' => 1, 'imagen_avatar' => '', 'imagen' => 'k.png',
        'berries' => 5000, 'berriesCrafteo' => 0, 'cantidadMaxima' => 1, 'dano' => '12+[FUEx1]', 'bloqueo' => '', 'efecto' => '',
        'alcance' => '', 'escalado' => '', 'requisitos' => '', 'exclusivo' => 0, 'invisible' => 0, 'espacios' => 1,
        'crafteo_usuarios' => '', 'desbloquear' => 10000, 'oficio' => '', 'nivel' => 0, 'tiempo_creacion' => 10000, 'editable' => 0,
        'comerciable' => 0, 'negro' => 0, 'negro_berries' => 9999999, 'fusion_tipo' => '', 'engastes' => 0, 'descripcion' => 'Una espada');
    return array_merge($base, $extra);
}
$meta = array('origen' => 'objetos_modificar', 'autor' => 'Gretta', 'estado' => 'confirmado');

// Catálogo
$campos = opg_objetos_cambio_campos();
p('32 campos', count($campos), 32);
$lista = array('objeto_id', 'nombre', 'descripcion', 'categoria', 'subcategoria', 'tier', 'imagen_id', 'imagen_avatar', 'imagen', 'berries',
    'berriesCrafteo', 'cantidadMaxima', 'dano', 'bloqueo', 'efecto', 'alcance', 'escalado', 'requisitos', 'exclusivo', 'invisible', 'espacios',
    'crafteo_usuarios', 'desbloquear', 'oficio', 'nivel', 'tiempo_creacion', 'editable', 'comerciable', 'negro', 'negro_berries', 'fusion_tipo', 'engastes');
$claves = array_keys($campos);
sort($claves);
$orden = $lista;
sort($orden);
p('los 32 campos de la lista', $claves, $orden);
p('nueve grupos', array_values(opg_objetos_cambio_grupos()), array('Identidad', 'Combate y uso', 'Precio y comercio', 'Fabricación', 'Inventario', 'Presentación', 'Disponibilidad', 'Mercado negro', 'Reservado'));
$usados = array();
foreach ($campos as $c) {
    $usados[$c['grupo']] = true;
    p('visibilidad válida ' . $c['columna'], in_array($c['visibilidad'], array('publica', 'imagen', 'transicion', 'privada', 'mercado_negro', 'solo_staff'), true), true);
    p('tipo válido ' . $c['columna'], in_array($c['tipo'], array('texto', 'entero', 'lista'), true), true);
}
p('cada grupo tiene campos', count($usados), 9);
foreach (array('custom', 'desbloqueado', 'fecha_creacion', 'id') as $no) {
    p("$no no es campo registrado", isset($campos[$no]), false);
}
p('crafteo es privada', $campos['crafteo_usuarios']['visibilidad'], 'privada');
p('negro es mercado negro', $campos['negro_berries']['visibilidad'], 'mercado_negro');
p('fusion solo staff', $campos['fusion_tipo']['visibilidad'], 'solo_staff');
p('invisible transicion', $campos['invisible']['visibilidad'], 'transicion');
p('imagen clase imagen', $campos['imagen']['visibilidad'], 'imagen');
p('marca de 16 caracteres', strlen(OPG_OBJETOS_CAMBIO_MARCA), 16);
p('marca', OPG_OBJETOS_CAMBIO_MARCA, '[CAMBIO_OBJETO] ');
p('maximo', OPG_OBJETOS_CAMBIO_MAX_BYTES, 60000);

// Actualización simple
$antes = fila();
$despues = fila(array('dano' => '14+[FUEx1]', 'berries' => '6000'));
$pl = opg_objetos_cambio_construir($antes, $despues, $meta);
p('claves en orden', array_keys($pl), array('v', 'accion', 'id', 'objeto_id_antes', 'objeto_id', 'nombre', 'origen', 'autor', 'estado', 'vis_antes', 'vis_despues', 'cambios'));
p('accion actualizacion', $pl['accion'], 'actualizacion');
p('id interno', $pl['id'], 5123);
p('dos cambios', count($pl['cambios']), 2);
p('cambio dano', $pl['cambios'][0], array('campo' => 'dano', 'antes' => '12+[FUEx1]', 'despues' => '14+[FUEx1]'));
p('cambio berries cadenas', $pl['cambios'][1], array('campo' => 'berries', 'antes' => '5000', 'despues' => '6000'));
$log = opg_objetos_cambio_serializar($pl);
p('prefijo exacto', strpos($log, '[CAMBIO_OBJETO] {"v":1,"accion":"') === 0, true);
p('prefijo con cabecera completa', strpos($log, '[CAMBIO_OBJETO] {"v":1,"accion":"actualizacion","id":5123,"objeto_id_antes":"KAT001","objeto_id":"KAT001","nombre":"Katana","origen":"objetos_modificar","autor":"Gretta","estado":"confirmado","vis_antes":{') === 0, true);
$d = json_decode(substr($log, 16), true);
p('orden de claves tras serializar', array_keys($d), array_keys($pl));
p('JSON sin uid', strpos($log, 'staff') === false && strpos($log, 'uid') === false, true);

// Instantánea
$vis = $pl['vis_antes'];
p('nueve claves en vis_antes', array_keys($vis), array('custom', 'invisible', 'exclusivo', 'tier', 'comerciable', 'negro', 'oficio_vacio', 'crafteo_vacio', 'categoria'));
p('nueve claves en vis_despues', array_keys($pl['vis_despues']), array_keys($vis));
p('vis oficio vacio', $vis['oficio_vacio'], 1);
p('vis crafteo vacio', $vis['crafteo_vacio'], 1);
p('vis tier entero', $vis['tier'], 2);
$v2 = opg_objetos_instantanea(fila(array('oficio' => 'Herrero', 'crafteo_usuarios' => ' 35,352 ', 'categoria' => str_repeat('ñ', 80))));
p('vis oficio no vacio', $v2['oficio_vacio'], 0);
p('vis crafteo no vacio', $v2['crafteo_vacio'], 0);
p('vis categoria 60', mb_strlen($v2['categoria'], 'UTF-8'), 60);
p('instantanea sin uid', strpos(json_encode($v2), '35') === false, true);
p('crafteo solo espacios es vacio', opg_objetos_instantanea(fila(array('crafteo_usuarios' => '   ')))['crafteo_vacio'], 1);
p('crafteo NULL es vacio', opg_objetos_instantanea(fila(array('crafteo_usuarios' => null)))['crafteo_vacio'], 1);

// Sin diferencias
p('sin diferencias es null', opg_objetos_cambio_construir($antes, fila(), $meta), null);
p('espacios en los extremos', opg_objetos_cambio_construir($antes, fila(array('nombre' => '  Katana  ', 'dano' => " 12+[FUEx1]\n")), $meta), null);
$a = fila(array('descripcion' => "linea1\nlinea2"));
p('CRLF no es diferencia', opg_objetos_cambio_construir($a, fila(array('descripcion' => "linea1\r\nlinea2")), $meta), null);
p('CR suelto no es diferencia', opg_objetos_cambio_construir($a, fila(array('descripcion' => "linea1\rlinea2")), $meta), null);
p('entero vacio igual a 0', opg_objetos_cambio_construir(fila(array('nivel' => 0)), fila(array('nivel' => '')), $meta), null);
p('lista reordenada no es cambio', opg_objetos_cambio_construir(fila(array('crafteo_usuarios' => '352, 1044')), fila(array('crafteo_usuarios' => '1044,352,')), $meta), null);
$pl2 = opg_objetos_cambio_construir(fila(array('crafteo_usuarios' => '35')), fila(array('crafteo_usuarios' => '352')), $meta);
p('35 frente a 352 si es cambio', $pl2['cambios'][0]['campo'], 'crafteo_usuarios');
p('permitir_vacio da payload sin cambios', opg_objetos_cambio_construir($antes, fila(), $meta, true)['cambios'], array());

// Alta
$alta = opg_objetos_cambio_construir(null, fila(array('id' => 9, 'tier' => '3')), $meta);
p('alta accion', $alta['accion'], 'alta');
p('alta vis_antes null', $alta['vis_antes'], null);
p('alta vis_despues con nueve claves', count($alta['vis_despues']), 9);
p('alta incluye los 32 campos', count($alta['cambios']), 32);
$todos_antes_vacios = true;
$todas_cadenas = true;
foreach ($alta['cambios'] as $c) {
    if ($c['antes'] !== '') {
        $todos_antes_vacios = false;
    }
    if (!is_string($c['antes']) || !is_string($c['despues'])) {
        $todas_cadenas = false;
    }
}
p('alta antes vacio', $todos_antes_vacios, true);
p('alta todo cadenas', $todas_cadenas, true);
p('alta objeto_id_antes vacio', $alta['objeto_id_antes'], '');
$alta2 = opg_objetos_cambio_construir(null, fila(), $meta);
p('alta con campos vacios sigue incluyendo los 32', count($alta2['cambios']), 32);
foreach ($pl['cambios'] as $c) {
    p('cadenas ' . $c['campo'], is_string($c['antes']) && is_string($c['despues']), true);
}
foreach ($alta['cambios'] as $c) {
    p('campo registrado ' . $c['campo'], in_array($c['campo'], $lista, true), true);
}

// Acciones y prioridad
p('retirada', opg_objetos_cambio_construir($antes, fila(array('objeto_id' => 'BORRKAT001', 'categoria' => 'borrada')), $meta)['accion'], 'retirada');
p('retirada gana a renombrado', opg_objetos_cambio_accion(fila(), fila(array('objeto_id' => 'BORRKAT001', 'categoria' => 'borrada', 'invisible' => 1))), 'retirada');
p('BORR sin categoria borrada es renombrado', opg_objetos_cambio_accion(fila(), fila(array('objeto_id' => 'BORRKAT001'))), 'renombrado');
p('ya retirado no es retirada', opg_objetos_cambio_accion(fila(array('objeto_id' => 'BORRA', 'categoria' => 'borrada')), fila(array('objeto_id' => 'BORRA', 'categoria' => 'borrada', 'nombre' => 'x'))), 'actualizacion');
p('renombrado', opg_objetos_cambio_construir($antes, fila(array('objeto_id' => 'KAT002')), $meta)['accion'], 'renombrado');
$ren = opg_objetos_cambio_construir($antes, fila(array('objeto_id' => 'KAT002')), $meta);
p('renombrado ids', array($ren['objeto_id_antes'], $ren['objeto_id'], $ren['id']), array('KAT001', 'KAT002', 5123));
p('renombrado cambio objeto_id', $ren['cambios'][0], array('campo' => 'objeto_id', 'antes' => 'KAT001', 'despues' => 'KAT002'));
p('renombre gana a publicado', opg_objetos_cambio_accion(fila(array('invisible' => 1)), fila(array('objeto_id' => 'KAT002', 'invisible' => 0))), 'renombrado');
p('solo mayusculas es actualizacion', opg_objetos_cambio_construir($antes, fila(array('objeto_id' => 'kat001')), $meta)['accion'], 'actualizacion');
p('publicado', opg_objetos_cambio_construir(fila(array('invisible' => 1)), fila(array('invisible' => 0)), $meta)['accion'], 'publicado');
p('ocultar es actualizacion', opg_objetos_cambio_construir($antes, fila(array('invisible' => 1)), $meta)['accion'], 'actualizacion');
p('alta gana a todo', opg_objetos_cambio_accion(null, fila(array('objeto_id' => 'BORRX', 'categoria' => 'borrada'))), 'alta');

// Normalización de valores
p('normalizar entero vacio', opg_objetos_cambio_normalizar_valor('nivel', ''), '0');
p('normalizar entero null', opg_objetos_cambio_normalizar_valor('nivel', null), '0');
p('normalizar entero texto', opg_objetos_cambio_normalizar_valor('nivel', ' 12abc'), '12');
p('normalizar entero decimal', opg_objetos_cambio_normalizar_valor('berries', '5.6'), '6');
p('normalizar texto', opg_objetos_cambio_normalizar_valor('nombre', "  a\r\nb \r"), "a\nb");
p('normalizar array', opg_objetos_cambio_normalizar_valor('nombre', array(1)), '');

// Escalera de tamaño
$largo = str_repeat('日本語', 7000);
$pl3 = opg_objetos_cambio_construir($antes, fila(array('descripcion' => $largo, 'efecto' => $largo, 'escalado' => $largo, 'requisitos' => $largo, 'imagen' => $largo, 'imagen_avatar' => $largo)), $meta);
$log3 = opg_objetos_cambio_serializar($pl3);
p('largos: cabe', $log3 !== false && strlen($log3) <= 60000, true);
$d3 = json_decode(substr($log3, 16), true);
p('largos: JSON valido', is_array($d3), true);
$abre = array();
foreach ($d3['cambios'] as $c) {
    $abre[$c['campo']] = !empty($c['abreviado']);
    p('largo cortado ' . $c['campo'], mb_strlen($c['despues'], 'UTF-8') <= 3000, true);
}
p('largos marcados abreviado', $abre['descripcion'] && $abre['efecto'] && $abre['imagen_avatar'], true);

$emoji = str_repeat("\u{1F600}", 500);
$cortos = array();
$previos = array();
foreach (array('dano', 'bloqueo', 'alcance', 'categoria', 'subcategoria', 'oficio', 'fusion_tipo', 'crafteo_usuarios', 'nombre', 'objeto_id') as $c) {
    $cortos[$c] = $emoji;
    $previos[$c] = 'a';
}
$pl4 = opg_objetos_cambio_construir(fila($previos), fila($cortos), $meta);
$log4 = opg_objetos_cambio_serializar($pl4);
p('emoji: cabe', $log4 !== false && strlen($log4) <= 60000, true);
p('emoji: JSON valido', is_array(json_decode(substr($log4, 16), true)), true);
p('emoji: sin bytes de 4', preg_match('/[\x{10000}-\x{10FFFF}]/u', $log4), 0);
p('emoji: pares sustitutos', strpos($log4, '\\ud83d\\ude00') !== false, true);

$un_emoji = opg_objetos_cambio_serializar(opg_objetos_cambio_construir($antes, fila(array('nombre' => "Katana \u{1F600}")), $meta));
p('emoji: par sustituto exacto', strpos($un_emoji, '"despues":"Katana \\ud83d\\ude00"') !== false, true);
p('emoji: decodifica igual', json_decode(substr($un_emoji, 16), true)['cambios'][0]['despues'], "Katana \u{1F600}");

// Alta con todos los textos enormes
$enorme = array();
foreach ($campos as $col => $info) {
    if ($info['tipo'] === 'texto') {
        $enorme[$col] = str_repeat("\u{1F600}", 3000);
    }
}
$pl5 = opg_objetos_cambio_construir(null, fila($enorme), $meta);
$log5 = opg_objetos_cambio_serializar($pl5);
p('alta enorme cabe', $log5 !== false && strlen($log5) <= 60000, true);
p('alta enorme valida', is_array(json_decode(substr($log5, 16), true)), true);

// Versión mínima: tantos cambios que ningún escalón cabe
$pl7 = $pl5;
$pl7['cambios'] = array();
for ($i = 0; $i < 200; $i++) {
    $pl7['cambios'][] = array('campo' => 'dano', 'antes' => str_repeat("\u{1F600}", 500), 'despues' => str_repeat("\u{1F600}", 500));
}
$log7 = opg_objetos_cambio_serializar($pl7);
p('version minima cabe y es valida', $log7 !== false && strlen($log7) <= 60000 && is_array(json_decode(substr($log7, 16), true)), true);
$d7 = json_decode(substr($log7, 16), true);
p('version minima sin valores', $d7['cambios'][0]['antes'] === '' && !empty($d7['cambios'][0]['abreviado']), true);
p('version minima interpretable', is_array(opg_objetos_interpretar_log($log7)), true);
$pl6 = $pl5;
$pl6['cambios'] = array();
for ($i = 0; $i < 3000; $i++) {
    $pl6['cambios'][] = array('campo' => 'dano', 'antes' => 'a', 'despues' => 'b');
}
$log6 = opg_objetos_cambio_serializar($pl6);
p('sin cabida: false, nunca truncado', $log6 === false || (strlen($log6) <= 60000 && is_array(json_decode(substr($log6, 16), true))), true);

// UTF-8 inválido
$malo = "Katana \xC3\x28 rota \xFF";
$pl8 = opg_objetos_cambio_construir($antes, fila(array('nombre' => $malo, 'descripcion' => "abc\x80def")), $meta);
$log8 = opg_objetos_cambio_serializar($pl8);
p('utf8 invalido serializa', $log8 !== false && is_array(json_decode(substr($log8, 16), true)), true);
p('utf8 invalido interpretable', is_array(opg_objetos_interpretar_log($log8)), true);

// Abreviado exacto
$pl9 = opg_objetos_cambio_construir($antes, fila(array('descripcion' => str_repeat('a', 3001), 'nombre' => str_repeat('n', 300), 'dano' => str_repeat('d', 501))), $meta);
$d9 = json_decode(substr(opg_objetos_cambio_serializar($pl9), 16), true);
$por = array();
foreach ($d9['cambios'] as $c) {
    $por[$c['campo']] = $c;
}
p('descripcion 3000', mb_strlen($por['descripcion']['despues']), 3000);
p('descripcion abreviado', $por['descripcion']['abreviado'], true);
p('nombre 255', mb_strlen($por['nombre']['despues']), 255);
p('dano corto 500', mb_strlen($por['dano']['despues']), 500);
p('nombre cortado en la cabecera', mb_strlen($d9['nombre']), 255);
$exacto = opg_objetos_cambio_construir($antes, fila(array('descripcion' => str_repeat('a', 3000))), $meta);
$dx = json_decode(substr(opg_objetos_cambio_serializar($exacto), 16), true);
p('3000 exactos no se marcan', isset($dx['cambios'][0]['abreviado']), false);

// Interpretación
$m = opg_objetos_interpretar_log($log);
p('interpretar estructurado', $m['formato'], 'estructurado');
p('interpretar accion y estado', array($m['accion'], $m['estado'], $m['id_objeto'], $m['autor'], $m['origen']), array('actualizacion', 'confirmado', 5123, 'Gretta', 'objetos_modificar'));
p('interpretar cambios', $m['cambios'][0], array('campo' => 'dano', 'antes' => '12+[FUEx1]', 'despues' => '14+[FUEx1]'));
p('interpretar antes y despues', array($m['antes']['berries'], $m['despues']['berries']), array('5000', '6000'));
p('interpretar autor consistente', opg_objetos_interpretar_log($log, 'gretta')['autor_consistente'], true);
p('interpretar autor inconsistente', opg_objetos_interpretar_log($log, 'Otro')['autor_consistente'], false);
$ma = opg_objetos_interpretar_log(opg_objetos_cambio_serializar($alta));
p('interpretar alta vis_antes null', $ma['vis_antes'], null);
p('texto sin marca', opg_objetos_interpretar_log('Objeto KAT001 (modificado por X): nombre=a, categoria=b, subcategoria=c.'), null);
p('marca sin json', opg_objetos_interpretar_log(OPG_OBJETOS_CAMBIO_MARCA . '{roto'), null);
p('marca vacia', opg_objetos_interpretar_log(OPG_OBJETOS_CAMBIO_MARCA), null);
p('no es texto', opg_objetos_interpretar_log(null), null);
p('no es texto 2', opg_objetos_interpretar_log(array('x')), null);

function mutar($log, $fn)
{
    $d = json_decode(substr($log, 16), true);
    $d = $fn($d);
    return OPG_OBJETOS_CAMBIO_MARCA . json_encode($d);
}
p('version 2', opg_objetos_interpretar_log(mutar($log, function ($d) { $d['v'] = 2; return $d; })), null);
p('version como cadena', opg_objetos_interpretar_log(mutar($log, function ($d) { $d['v'] = '1'; return $d; })), null);
p('id como cadena', opg_objetos_interpretar_log(mutar($log, function ($d) { $d['id'] = '5'; return $d; })), null);
p('cambios no lista', opg_objetos_interpretar_log(mutar($log, function ($d) { $d['cambios'] = 'x'; return $d; })), null);
p('cambios sin lista (objeto)', opg_objetos_interpretar_log(mutar($log, function ($d) { $d['cambios'] = array('a' => array('campo' => 'dano', 'antes' => '', 'despues' => '')); return $d; })), null);
p('antes numerico', opg_objetos_interpretar_log(mutar($log, function ($d) { $d['cambios'][0]['antes'] = 5; return $d; })), null);
p('antes null', opg_objetos_interpretar_log(mutar($log, function ($d) { $d['cambios'][0]['antes'] = null; return $d; })), null);
p('antes array', opg_objetos_interpretar_log(mutar($log, function ($d) { $d['cambios'][0]['antes'] = array(); return $d; })), null);
p('campo desconocido', opg_objetos_interpretar_log(mutar($log, function ($d) { $d['cambios'][0]['campo'] = 'receta_secreta'; return $d; })), null);
p('accion desconocida', opg_objetos_interpretar_log(mutar($log, function ($d) { $d['accion'] = 'borrado'; return $d; })), null);
p('estado desconocido', opg_objetos_interpretar_log(mutar($log, function ($d) { $d['estado'] = 'x'; return $d; })), null);
p('origen desconocido', opg_objetos_interpretar_log(mutar($log, function ($d) { $d['origen'] = 'x'; return $d; })), null);
p('objeto_id vacio', opg_objetos_interpretar_log(mutar($log, function ($d) { $d['objeto_id'] = ''; return $d; })), null);
foreach (array('accion', 'id', 'objeto_id_antes', 'objeto_id', 'nombre', 'origen', 'autor', 'estado', 'vis_antes', 'vis_despues', 'cambios') as $k) {
    p("falta $k", opg_objetos_interpretar_log(mutar($log, function ($d) use ($k) { unset($d[$k]); return $d; })), null);
}
p('vis_despues incompleta', opg_objetos_interpretar_log(mutar($log, function ($d) { unset($d['vis_despues']['negro']); return $d; })), null);
p('vis_antes incompleta', opg_objetos_interpretar_log(mutar($log, function ($d) { unset($d['vis_antes']['tier']); return $d; })), null);
p('vis_despues null', opg_objetos_interpretar_log(mutar($log, function ($d) { $d['vis_despues'] = null; return $d; })), null);
p('json no es objeto', opg_objetos_interpretar_log(OPG_OBJETOS_CAMBIO_MARCA . '"texto"'), null);
p('json lista', opg_objetos_interpretar_log(OPG_OBJETOS_CAMBIO_MARCA . '[1,2]'), null);

echo $fallos === 0 ? "OK objetos/cambios: $total pruebas\n" : "CON FALLOS: $fallos de $total\n";
exit($fallos === 0 ? 0 : 1);
