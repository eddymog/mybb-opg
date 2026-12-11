<?php
/**
 * Pruebas puras del HTML del historial de objetos (#49): tipos de entrada, estructura, formato de valores, escape,
 * marcas, registros antiguos, retiradas, ficha y no fuga de lo reservado. Sin base de datos.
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
/** Verdadero si $texto contiene $aguja. */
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

// ── Ayudas (como en visibilidad.php) ─────────────────────────────────────────────────────────────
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
function reg($antes, $despues, $audit = 100)
{
    $payload = opg_objetos_cambio_construir($antes, $despues, array('origen' => 'objetos_modificar', 'autor' => 'Gretta'));
    $m = opg_objetos_interpretar_log(opg_objetos_cambio_serializar($payload), 'Gretta');
    $m['audit_id'] = $audit;
    $m['tiempo'] = '2026-12-05 10:32:00';
    return $m;
}
function editar($cambios, $audit = 100, $extra_antes = array())
{
    $antes = fila($extra_antes);
    return reg($antes, array_merge($antes, $cambios), $audit);
}
$VIS = opg_objetos_visor(0, false);
$DUE = opg_objetos_visor(261, false, array(array('id_objeto' => 5123, 'objeto_id' => 'KAT001', 'custom' => 0)));
$STA = opg_objetos_visor(1, true);
$COP = opg_objetos_visor(262, false, array(array('id_objeto' => 9001, 'objeto_id' => 'KAT001-262-3', 'custom' => 1, 'fecha_creacion' => '2026-11-01 00:00:00')), null, array(fila()));
/** HTML de una entrada para un visor (es_staff sale del visor salvo que el contexto lo fije); null si no hay vista. */
function html($m, $visor, $ctx = array())
{
    $v = opg_objetos_hist_vista($m, $visor);
    if ($v === null) {
        return null;
    }
    if (!isset($ctx['es_staff'])) {
        $ctx['es_staff'] = $visor['es_staff'];
    }
    return opg_objetos_vh_entrada($v, $ctx);
}
/** Etiquetas abiertas y cerradas equilibradas (ignora las vacías de HTML). */
function equilibrado($h)
{
    $vacias = array('img', 'br', 'col', 'input', 'meta', 'link', 'hr');
    preg_match_all('#<(/?)([a-z0-9]+)\b[^>]*?(/?)>#i', (string) $h, $m, PREG_SET_ORDER);
    $pila = array();
    foreach ($m as $t) {
        $n = strtolower($t[2]);
        if (in_array($n, $vacias, true) || $t[3] === '/') {
            continue;
        }
        if ($t[1] === '') {
            $pila[] = $n;
        } elseif (array_pop($pila) !== $n) {
            return false;
        }
    }
    return $pila === array();
}
function cuenta($h, $aguja)
{
    return substr_count((string) $h, $aguja);
}

// ── Estructura común (E-1: daño y valor) ─────────────────────────────────────────────────────────
$e1 = editar(array('dano' => '14+[FUEx1]', 'berries' => 6000));
$h = html($e1, $VIS);
p('estructura: equilibrado', equilibrado($h), true);
p('estructura: article con id y aria-labelledby', array(
    tiene($h, '<article class="ct-entrada ho-entrada ho-entrada--modificacion" id="cambio-100" aria-labelledby="cambio-100-titulo">'),
    tiene($h, '<h3 id="cambio-100-titulo">Katana Kiku</h3>')), array(true, true));
p('estructura: details cerrado', array(tiene($h, '<details class="ct-detalles">'), tiene($h, '<details class="ct-detalles" open')), array(true, false));
p('estructura: summary cuenta campos', tiene($h, 'Ver cambios (2 campos)'), true);
p('estructura: time datetime y fecha', tiene($h, '<time datetime="2026-12-05T10:32">05/12/2026</time></strong><span>10:32</span>'), true);
p('estructura: insignia con icono aria-hidden y texto', tiene($h, '<span class="ho-insignia ho-insignia--modificacion"><i class="fa-solid fa-pen" aria-hidden="true"></i></span>Ajuste de combate'), true);
p('estructura: ct-campos con nombres de grupo', tiene($h, '<div class="ct-campos" aria-label="Campos afectados"><span>Combate y uso</span><span>Precio y comercio</span></div>'), true);
p('estructura: h3 solo con el nombre', preg_match('#<h3[^>]*>([^<]*)</h3>#', $h, $mm) === 1 && $mm[1] === 'Katana Kiku', true);
p('estructura: chips de cabecera', array(tiene($h, '<span class="ct-chip ct-chip--id">KAT001</span>'), tiene($h, 'fa-khanda'), tiene($h, '<span class="ct-chip">Tier 2</span>')), array(true, true, true));
p('estructura: pie con autor y enlace permanente', array(tiene($h, 'Actualizado por Gretta'), tiene($h, '<a href="#cambio-100">'), tiene($h, 'Editar (staff)')), array(true, true, false));
p('estructura: sin style, link ni script', array(tiene($h, '<style'), tiene($h, '<link'), tiene($h, '<script')), array(false, false, false));
p('estructura: sin rayas largas', tiene($h, "\u{2014}"), false);
p('estructura: cabecera sin imagen del registro usa icono de categoría', tiene($h, '<span class="ho-miniatura"><i class="fa-solid fa-khanda"'), true);

// ── Tabla de cambios ─────────────────────────────────────────────────────────────────────────────
p('tabla: caption oculto, th col y row', array(tiene($h, '<caption class="ho-oculto">Cambios de Katana Kiku</caption>'), cuenta($h, '<th scope="col">'), tiene($h, '<th scope="row">Daño</th>')), array(true, 3, true));
p('tabla: un tbody por grupo con fila de grupo', array(cuenta($h, '<tbody>'), tiene($h, '<tr class="ho-tabla__grupo"><th scope="rowgroup" colspan="3">Combate y uso</th></tr>'), tiene($h, 'Precio y comercio</th></tr>')), array(2, true, true));
p('tabla: valores con variación porcentual y miles', array(tiene($h, '5.000'), tiene($h, '6.000 <span class="ho-delta">(+20 %)</span>')), array(true, true));
p('tabla: etiquetas Antes/Ahora', array(tiene($h, '<span class="ho-tabla__etiqueta">Antes</span><span class="ct-valor ct-valor--antes">'), tiene($h, 'ct-valor--nuevo')), array(true, true));
$solo_uno = html(editar(array('dano' => '9')), $VIS);
p('tabla: un solo grupo, sin fila de grupo', array(tiene($solo_uno, 'ho-tabla__grupo'), tiene($solo_uno, 'Ver cambios (1 campo)')), array(false, true));
p('tabla: orden de grupos fijo', strpos($h, 'Combate y uso') < strpos($h, 'Precio y comercio'), true);

// ── Formato de valores (C-5) ─────────────────────────────────────────────────────────────────────
p('valor: miles', opg_objetos_vh_valor_html('berries', '1500000'), '1.500.000');
// tiempo_creacion está en HORAS. Formato: "N h" hasta 23 h, "D d" o "D d H h" desde 24 h (1 día = 24 h).
p('valor: tiempo_creacion en horas', array(opg_objetos_vh_valor_html('tiempo_creacion', '10'), opg_objetos_vh_valor_html('tiempo_creacion', '30'), opg_objetos_vh_valor_html('tiempo_creacion', '48'), opg_objetos_vh_valor_html('tiempo_creacion', '168')),
    array('10 h', '1 d 6 h', '2 d', '7 d'));
p('valor: tiempo_creacion cero y no fijado', array(opg_objetos_vh_valor_html('tiempo_creacion', '0'), opg_objetos_vh_valor_html('tiempo_creacion', '999999'), opg_objetos_vh_valor_html('tiempo_creacion', '12000000')),
    array('Sin tiempo de fabricación', 'Tiempo de fabricación no fijado', 'Tiempo de fabricación no fijado'));
p('valor: tiempo redondeos', array(opg_objetos_vh_tiempo(7200), opg_objetos_vh_tiempo(2700), opg_objetos_vh_tiempo(0)), array('2 h', '45 min', '0 min'));
p('valor: 9999999 sin precio fijado', opg_objetos_vh_valor_html('negro_berries', '9999999'), 'Sin precio fijado');
p('valor: comerciable invertido', array(opg_objetos_vh_valor_html('comerciable', '0'), opg_objetos_vh_valor_html('comerciable', '1')), array('Sí', 'No'));
p('valor: exclusivo invertido', array(opg_objetos_vh_valor_html('exclusivo', '0'), opg_objetos_vh_valor_html('exclusivo', '1')), array('Sí', 'No'));
p('valor: editable y negro directos', array(opg_objetos_vh_valor_html('editable', '1'), opg_objetos_vh_valor_html('negro', '0')), array('Sí', 'No'));
p('valor: color de rareza', array_map(function ($n) {
    return opg_objetos_vh_valor_html('imagen_id', (string) $n);
}, array(1, 2, 3, 4, 5, 6, 9, 0)), array('Gris', 'Verde', 'Azul', 'Morado', 'Dorado', 'Arcoíris', 'Arcoíris', 'Naranja'));
p('valor: vacío', opg_objetos_vh_valor_html('dano', ''), '<span class="ct-vacio">Sin valor</span>');
p('valor: abreviado', opg_objetos_vh_valor_html('efecto', 'abc', true, true), 'abc <span class="ho-abreviado">(texto abreviado en el registro)</span>');
p('delta: porcentaje con signo menos U+2212', opg_objetos_vh_delta('berries', '1000', '850'), '<span class="ho-delta">(' . "\u{2212}" . '15 %)</span>');
p('delta: antes sin valor', opg_objetos_vh_delta('berriesCrafteo', '0', '500'), '<span class="ho-delta">(antes sin valor)</span>');
p('delta: absoluta en las demás cifras', array(opg_objetos_vh_delta('espacios', '1', '3'), opg_objetos_vh_delta('cantidadMaxima', '1000', '998'), opg_objetos_vh_delta('tiempo_creacion', '10', '20')),
    array('<span class="ho-delta">(+2)</span>', '<span class="ho-delta">(' . "\u{2212}" . '2)</span>', '<span class="ho-delta">(+10 h)</span>'));
p('delta: tiempo_creacion en horas y sin marcador', array(opg_objetos_vh_delta('tiempo_creacion', '10', '34'), opg_objetos_vh_delta('tiempo_creacion', '48', '24'), opg_objetos_vh_delta('tiempo_creacion', '999999', '10')),
    array('<span class="ho-delta">(+1 d)</span>', '<span class="ho-delta">(' . "\u{2212}" . '1 d)</span>', ''));
p('delta: no en sí/no ni texto ni 9999999', array(opg_objetos_vh_delta('comerciable', '0', '1'), opg_objetos_vh_delta('dano', '1', '2'), opg_objetos_vh_delta('negro_berries', '9999999', '500')), array('', '', ''));
$neg = html(editar(array('negro' => 1, 'negro_berries' => 7777777, 'comerciable' => 1)), $VIS);
p('negro: precio con miles y Mercado negro como chip con icono', array(tiene($neg, '7.777.777'), tiene($neg, '<span class="ct-chip ho-chip--negro"><i class="fa-solid fa-mask" aria-hidden="true"></i> Mercado negro</span>'),
    tiene($neg, 'Sin precio fijado')), array(true, true, true));
p('negro: la fila de grupo lleva el chip', cuenta($neg, 'ho-chip--negro') >= 2, true);
p('comerciable en tabla: invertido, sin 0 ni 1', array(tiene($neg, '<th scope="row">Se puede intercambiar</th>'), tiene($neg, 'ct-valor--antes">Sí</span>'), tiene($neg, 'ct-valor--nuevo">No</span>')), array(true, true, true));

// ── Textos largos y escape ───────────────────────────────────────────────────────────────────────
$largo = editar(array('efecto' => "Línea 1\nLínea <script>alert(1)</script>", 'nombre' => '<script>nom</script>', 'descripcion' => '<b>desc</b> "x"'));
$hl = html($largo, $VIS);
p('largo: bloque ct-diferencia con comparación', array(tiene($hl, '<div class="ct-diferencia"><strong>Efecto</strong><div class="ct-comparacion">'), tiene($hl, 'Línea 1<br />')), array(true, true));
p('escape: script en nombre, descripción y efecto', array(tiene($hl, '<script'), tiene($hl, '&lt;script&gt;alert(1)&lt;/script&gt;'), tiene($hl, '&lt;script&gt;nom&lt;/script&gt;'), tiene($hl, '&lt;b&gt;desc&lt;/b&gt;')), array(false, true, true, true));
p('escape: HTML con valores maliciosos sigue equilibrado', equilibrado($hl), true);
$abre = editar(array('efecto' => 'texto cortado'));
foreach ($abre['cambios'] as $i => $c) {
    $abre['cambios'][$i]['abreviado'] = true;
}
p('abreviado: nota en el valor', tiene(html($abre, $VIS), '<span class="ho-abreviado">(texto abreviado en el registro)</span>'), true);

// ── Imágenes ─────────────────────────────────────────────────────────────────────────────────────
p('imagen segura', array_map('opg_objetos_vh_imagen_segura', array('https://e.test/a.png', 'javascript:alert(1)', '//evil.test/x.png', '/images/op/a.png', 'data:image/png;base64,AA', ' ', 'http://', "/a\\b", 'ftp://x/y')),
    array('https://e.test/a.png', '', '', '/images/op/a.png', '', '', '', '', ''));
$jsimg = reg(null, fila(array('objeto_id' => 'KAT050', 'imagen' => 'javascript:alert(1)')), 131);
$hj = html($jsimg, $VIS);
p('imagen javascript: no se pinta, icono de categoría', array(tiene($hj, 'javascript:'), tiene($hj, '<img'), tiene($hj, 'fa-khanda')), array(false, false, true));
$dobleb = reg(null, fila(array('objeto_id' => 'KAT051', 'imagen' => '//evil.test/x.png')), 132);
p('imagen // no se pinta', tiene(html($dobleb, $VIS), 'evil.test'), false);
$okimg = reg(null, fila(array('objeto_id' => 'KAT052', 'imagen' => 'https://e.test/ok.png')), 133);
p('imagen válida: cabecera con img y la fila no repite la URL', array(tiene(html($okimg, $VIS), '<img src="https://e.test/ok.png" alt="" width="56" height="56" loading="lazy" decoding="async">'), cuenta(html($okimg, $VIS), 'ok.png')), array(true, 1));
$imgcambio = editar(array('imagen' => 'https://e.test/otra.png', 'dano' => '1'));
p('imagen cambiada: fila "Imagen actualizada"', tiene(html($imgcambio, $VIS), 'Imagen actualizada'), true);

// ── Alta ─────────────────────────────────────────────────────────────────────────────────────────
$alta = reg(null, fila(array('objeto_id' => 'KAT014', 'nombre' => 'Katana Shirasagi', 'tier' => 2, 'berries' => 6000, 'dano' => '14', 'crafteo_usuarios' => '352, 1044', 'subcategoria' => '')), 130);
$ha = html($alta, $VIS, array('nombres' => array('352' => 'Zoro <b>', 1044 => 'Sanji')));
p('alta: clase, insignia y texto', array(tiene($ha, 'ho-entrada--alta'), tiene($ha, 'ho-insignia--alta"><i class="fa-solid fa-plus" aria-hidden="true"></i></span>Nuevo objeto')), array(true, true));
p('alta: tabla de dos columnas con Valor inicial', array(tiene($ha, 'ho-tabla ho-tabla--alta'), tiene($ha, '<th scope="col">Valor inicial</th>'), tiene($ha, 'Antes'), tiene($ha, 'Ahora')), array(true, true, false, false));
p('alta: summary valores iniciales', tiene($ha, 'Ver valores iniciales ('), true);
p('alta: sin subcategoría vacía', tiene($ha, '<span class="ct-chip"></span>'), false);
p('alta: no lista vacíos', tiene($ha, '<th scope="row">Bloqueo</th>'), false);
p('alta: nombres escapados', array(tiene($ha, 'Zoro &lt;b&gt;'), tiene($ha, 'Zoro <b>')), array(true, false));
p('alta: pie dice Creado por', tiene($ha, 'Creado por Gretta'), true);
p('alta: equilibrado', equilibrado($ha), true);

// ── crafteo_usuarios con nombres y no fuga ───────────────────────────────────────────────────────
$cr = reg(fila(array('oficio' => 'Herrero', 'crafteo_usuarios' => '')), fila(array('oficio' => 'Herrero', 'crafteo_usuarios' => '352,1044,7')), 140);
$vcr = opg_objetos_hist_vista($cr, $VIS);
p('uids necesarios', opg_objetos_vh_uids_necesarios(array($vcr, $vcr)), array('352', '1044', '7'));
$hc = opg_objetos_vh_entrada($vcr, array('nombres' => array('352' => 'Zoro', '1044' => 'Sanji <i>')));
p('crafteo: lista de nombres escapados, desconocido y vacío', array(
    tiene($hc, '<ul class="ho-nombres"><li class="ct-chip">Zoro</li><li class="ct-chip">Sanji &lt;i&gt;</li><li class="ct-chip">Personaje desconocido</li></ul>'),
    tiene($hc, '<span class="ct-vacio">Cualquier personaje con el oficio</span>')), array(true, true));
p('crafteo: ningún UID como texto', array(tiene($hc, '352'), tiene($hc, '1044'), preg_match('#>\s*7\s*<#', $hc)), array(false, false, 0));
p('crafteo: fila sin enlaces ni variación', preg_match('#Quién puede fabricarlo</th>.*?</tr>#s', $hc, $mc) === 1 && !tiene($mc[0], '<a ') && !tiene($mc[0], 'ho-delta'), true);
p('crafteo: sin nombres en ctx todo es desconocido', cuenta(opg_objetos_vh_entrada($vcr, array()), 'Personaje desconocido'), 3);
p('crafteo: línea derivada y sin línea personal para otros', array(
    tiene($hc, '<section class="ho-consecuencias" aria-label="Qué cambia para ti">'), tiene($hc, 'fa-circle-minus'), tiene($hc, 'Ya no se puede fabricar libremente.'), tiene($hc, 'Ahora puedes fabricar')),
    array(true, true, true, false));
$h352 = opg_objetos_vh_entrada(opg_objetos_hist_vista($cr, opg_objetos_visor(352, false)), array('nombres' => array('352' => 'Zoro')));
p('crafteo: el afectado ve su línea con plus', array(tiene($h352, 'ho-consecuencias__personal'), tiene($h352, 'fa-circle-plus')), array(true, true));

// Centinelas de no fuga.
$cent = reg(fila(), fila(array('crafteo_usuarios' => '352,1044', 'fusion_tipo' => 'FUSIONCENTINELA', 'engastes' => 9, 'dano' => '3', 'negro_berries' => 7777777)), 150);
$cent['razon'] = 'RAZONCENTINELA';
$cent['staff'] = 999;
$ctx_n = array('nombres' => array('352' => 'Zoro', '1044' => 'Sanji'));
$hv = opg_objetos_vh_entrada(opg_objetos_hist_vista($cent, $VIS), $ctx_n);
p('no fuga visitante: ni fusión ni engastes ni razón ni staff ni UID', array(tiene($hv, 'FUSIONCENTINELA'), tiene($hv, 'Engastes'), tiene($hv, 'Tipo de fusión'), tiene($hv, 'RAZONCENTINELA'), tiene($hv, '999'),
    tiene($hv, '352'), tiene($hv, '1044'), tiene($hv, 'Solo staff'), tiene($hv, 'ho-chip--staff'), tiene($hv, 'Reservado')), array(false, false, false, false, false, false, false, false, false, false));
p('no fuga visitante: sí los nombres y el precio negro', array(tiene($hv, 'Zoro'), tiene($hv, 'Sanji'), tiene($hv, '7.777.777')), array(true, true, true));
$hv2 = opg_objetos_vh_entrada(opg_objetos_hist_vista($cent, $STA), array('es_staff' => false));
p('segunda barrera: vista de staff con es_staff falso no pinta reservados', array(tiene($hv2, 'FUSIONCENTINELA'), tiene($hv2, 'Solo staff')), array(false, false));
$hs = opg_objetos_vh_entrada(opg_objetos_hist_vista($cent, $STA), array('es_staff' => true) + $ctx_n);
p('staff: ve los reservados, nunca la razón ni el uid del staff', array(tiene($hs, 'FUSIONCENTINELA'), tiene($hs, 'Engastes'), tiene($hs, 'RAZONCENTINELA'), tiene($hs, '>999<'),
    cuenta($hs, '<span class="ct-chip ho-chip--staff">'), preg_match('#Tipo de fusión <span class="ct-chip ho-chip--staff">#', $hs)), array(true, true, false, false, 2, 1));
p('staff: Solo staff no está en la cabecera', tiene(substr($hs, 0, strpos($hs, '</header>')), 'ho-chip--staff'), false);
p('staff: entrada con campos públicos no es discontinua', tiene($hs, 'ho-entrada--solo-staff'), false);
$solo_res = reg(fila(), fila(array('fusion_tipo' => 'Rayo')), 151);
$hr = html($solo_res, $STA);
p('staff: entrada solo de reservados es discontinua con motivo', array(tiene($hr, 'ho-entrada--solo-staff'), tiene($hr, 'Solo lo ve el staff: campos reservados.'), html($solo_res, $VIS)), array(true, true, null));
$ficha_min = array('existe' => true, 'visible' => true, 'objeto_id' => 'KAT001');
p('staff: Editar (staff) solo para el staff', array(tiene(html($e1, $STA, array('ficha' => $ficha_min)), '/op/staff/objetos_modificar.php?objeto_id=KAT001'),
    tiene(html($e1, $VIS, array('ficha' => $ficha_min)), 'objetos_modificar')), array(true, false));

// ── Renombrado ───────────────────────────────────────────────────────────────────────────────────
$ren = reg(fila(array('objeto_id' => 'KATW001')), fila(array('objeto_id' => 'KAT001', 'dano' => '99')), 160);
$hr1 = html($ren, $VIS);
p('renombrado: clase, icono, texto y summary', array(tiene($hr1, 'ho-entrada--renombrado'), tiene($hr1, 'fa-arrow-right-arrow-left'), tiene($hr1, '</span>Renombrado'), tiene($hr1, 'Ver detalle del renombre')), array(true, true, true, true));
p('renombrado: banda con ids y sin fila objeto_id', array(tiene($hr1, '<span class="ho-oculto">ID anterior: </span>KATW001'), tiene($hr1, '<span class="ho-oculto">ID nuevo: </span>KAT001'), tiene($hr1, '<th scope="row">ID</th>')), array(true, true, false));
p('renombrado: la tabla conserva los demás cambios', tiene($hr1, '<th scope="row">Daño</th>'), true);
p('renombrado: equilibrado', equilibrado($hr1), true);

// ── Retirada ─────────────────────────────────────────────────────────────────────────────────────
$ret = reg(fila(), fila(array('objeto_id' => 'BORRKAT001', 'categoria' => 'borrada')), 120);
$ficha_ok = array('existe' => true, 'visible' => true, 'objeto_id' => 'KAT001', 'nombre' => 'Katana', 'categoria' => 'Armas');
$hret = html($ret, $VIS, array('ficha' => $ficha_ok));
p('retirada: clase, texto y banda', array(tiene($hret, 'ho-entrada--retirada'), tiene($hret, 'Retirado del catálogo'), tiene($hret, '<div class="ho-retirada">'), tiene($hret, 'Este objeto ya no forma parte del catálogo.'), tiene($hret, 'Ya no se puede conseguir')), array(true, true, true, true, false));
p('retirada: sin ficha, tabla, enlace al catálogo ni BORR', array(tiene($hret, 'ho-ficha'), tiene($hret, '<table'), tiene($hret, 'objetos.php#'), tiene($hret, 'BORR'), tiene($hret, 'borrada')), array(false, false, false, false, false));
p('retirada: cabecera con el estado anterior y miniatura gris', array(tiene($hret, '<h3 id="cambio-120-titulo">Katana Kiku</h3>'), tiene($hret, 'ct-chip--id">KAT001<'), tiene($hret, 'ho-miniatura ho-miniatura--retirada')), array(true, true, true));
p('retirada: summary y equilibrado', array(tiene($hret, 'Ver detalle de la retirada'), equilibrado($hret)), array(true, true));
p('retirada: pie dice Retirado por', tiene($hret, 'Retirado por Gretta'), true);

// ── Nuevo en el catálogo y deja de estar (política alternativa CFF010) ───────────────────────────
$oculto_antes = fila(array('objeto_id' => 'BORRA9', 'categoria' => 'borrada', 'nombre' => 'Antiguo', 'dano' => 'CENTINELAANTES'));
$vuelve = reg($oculto_antes, fila(array('objeto_id' => 'BORRA9', 'nombre' => 'Vuelve', 'dano' => '7', 'subcategoria' => '', 'imagen' => '')), 122);
$hn = html($vuelve, $VIS);
p('nuevo: clase, icono y texto', array(tiene($hn, 'ho-entrada--publicado'), tiene($hn, 'ho-insignia--publicado"><i class="fa-solid fa-eye" aria-hidden="true"></i></span>Nuevo en el catálogo')), array(true, true));
p('nuevo: tabla de alta sin valores previos', array(tiene($hn, 'ho-tabla--alta'), tiene($hn, 'Valor inicial'), tiene($hn, 'CENTINELAANTES'), tiene($hn, 'Ver valores actuales (')), array(true, true, false, true));
p('nuevo: sin subcategoría ni imagen, icono de categoría', array(tiene($hn, '<span class="ct-chip"></span>'), tiene($hn, '<img'), tiene($hn, 'fa-khanda')), array(false, false, true));
$pol_cff = opg_objetos_hist_politica();
$pol_cff['excluir_cff010'] = 'si';
$deja = reg(fila(array('objeto_id' => 'CFF020', 'nombre' => 'Viejo', 'tier' => 2)), fila(array('objeto_id' => 'CFF010X', 'nombre' => 'NOMBRENUEVO', 'dano' => 'VALORNUEVO')), 121);
$hd = opg_objetos_vh_entrada(opg_objetos_hist_vista($deja, $VIS, array(), $pol_cff), array('ficha' => $ficha_ok));
p('deja: clase, icono y texto', array(tiene($hd, 'ho-entrada--despublicado'), tiene($hd, 'ho-insignia--despublicado"><i class="fa-solid fa-eye-slash" aria-hidden="true"></i></span>Deja de estar en el catálogo')), array(true, true));
p('deja: banda exacta, sin ficha, tabla, enlace ni valores nuevos', array(tiene($hd, '<strong>Ya no está en el catálogo</strong>'), tiene($hd, 'Ya no se puede conseguir por las vías habituales. Si lo tienes, sigue funcionando.'),
    tiene($hd, 'ho-ficha'), tiene($hd, '<table'), tiene($hd, 'objetos.php#'), tiene($hd, 'NOMBRENUEVO'), tiene($hd, 'VALORNUEVO'), tiene($hd, 'CFF010X')), array(true, true, false, false, false, false, false, false));
p('deja: summary y equilibrado', array(tiene($hd, 'Ver detalle</span>'), equilibrado($hd)), array(true, true));

// ── Registros antiguos ───────────────────────────────────────────────────────────────────────────
$a15 = opg_objetos_interpretar_log('Objeto KAT001-261-4 (modificado por Xavi): nombre=Katana, categoria=Armas, subcategoria=Armas de Filo.', 'Xavi');
$a15['audit_id'] = 15;
$a15['tiempo'] = '2024-03-14 12:00:00';
$ha15 = html($a15, $VIS, array('ficha' => $ficha_ok));
p('antiguo actualización: clase, icono y texto', array(tiene($ha15, 'ho-entrada--antiguo'), tiene($ha15, 'ho-insignia--antiguo"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span>Registro antiguo · Actualización')), array(true, true));
p('antiguo actualización: nota, estado tras el cambio y Detalle no conservado', array(
    tiene($ha15, 'Registro antiguo: el objeto se actualizó, pero en esa fecha no se guardaba qué cambió.'), tiene($ha15, 'Estado tras el cambio'), tiene($ha15, '<dt>Subcategoría</dt><dd>Armas de Filo</dd>'), tiene($ha15, '<span>Detalle no conservado</span>')), array(true, true, true, true));
p('antiguo actualización: sin Antes, Ahora, ct-comparacion ni tabla', array(tiene($ha15, 'Antes'), tiene($ha15, 'Ahora'), tiene($ha15, 'ct-comparacion'), tiene($ha15, '<table')), array(false, false, false, false));
p('antiguo: lleva la ficha cuando el objeto existe', tiene($ha15, 'ho-ficha__nombre'), true);
p('antiguo: equilibrado', equilibrado($ha15), true);
$crear = opg_objetos_interpretar_log("Nuevo objeto creado de objeto ID KAT009 (Gretta).\nEl nuevo objeto posee:\noid=KAT009,\nnombre=Katana <b>,\ncategoria=Armas,\ndano=14,\nberries=5000,\ncantidadMaxima=1,\nimagen=https://e.test/k.png,\ndescripcion=Una espada.", 'Gretta');
$crear['audit_id'] = 16;
$crear['tiempo'] = '2024-03-10 09:00:00';
$hcr = html($crear, $VIS);
p('antiguo alta: texto, Valores conservados y dos columnas', array(tiene($hcr, 'Registro antiguo · Alta'), tiene($hcr, 'Registro antiguo: se conservan solo algunos valores iniciales.'), tiene($hcr, 'Valores conservados'), tiene($hcr, 'ho-tabla--alta'), tiene($hcr, '5.000')), array(true, true, true, true, true));
p('antiguo alta: sin Antes, Ahora ni tres columnas', array(tiene($hcr, 'Antes'), tiene($hcr, 'Ahora'), tiene($hcr, 'ct-comparacion'), cuenta($hcr, '<th scope="col">')), array(false, false, false, 2));
p('antiguo alta: escape del nombre', array(tiene($hcr, 'Katana &lt;b&gt;'), tiene($hcr, 'Katana <b>')), array(true, false));
p('antiguo alta: la URL de la imagen guardada no sale como valor', cuenta($hcr, 'k.png'), 1);
$ret_a = opg_objetos_interpretar_log('Remover técnica ID KAT001 (Katana). Nuevo ID de la técnica: BORRKAT001. Tipo: borrada.', 'Gretta');
$ret_a['audit_id'] = 17;
$ret_a['tiempo'] = '2024-03-11 09:00:00';
$hra = html($ret_a, $STA, array('ficha' => $ficha_ok));
p('antiguo retirada (staff): texto, sin tabla, ficha ni enlace', array(tiene($hra, 'Registro antiguo · Retirada'), tiene($hra, 'Registro antiguo: se retiró un elemento con este ID. El registro no guarda más datos.'),
    tiene($hra, '<table'), tiene($hra, 'ho-ficha'), tiene($hra, 'objetos.php#'), tiene($hra, 'Antes'), tiene($hra, 'Ahora'), tiene($hra, 'ho-entrada--solo-staff')), array(true, true, false, false, false, false, false, true));
p('antiguo alta: pie dice Creado por', tiene($hcr, 'Creado por Gretta'), true);
p('antiguo retirada: pie dice Retirado por', tiene($hra, 'Retirado por Gretta'), true);
p('antiguo actualización: pie dice Actualizado por', tiene($ha15, 'Actualizado por Xavi'), true);
p('columnas por clase y sin style en línea', array(tiene($hcr, '<col class="ho-col-campo"><col class="ho-col-valor">'), tiene($h, '<col class="ho-col-campo"><col class="ho-col-antes"><col class="ho-col-ahora">'),
    tiene($h, 'style="'), tiene($hcr, 'style="'), tiene($hl, 'style="')), array(true, true, false, false, false));
$sin_tiempo = $a15;
$sin_tiempo['tiempo'] = '';
p('antiguo sin tiempo: fecha no conservada y sin time', array(tiene(html($sin_tiempo, $VIS), 'Fecha no conservada'), tiene(html($sin_tiempo, $VIS), '<time')), array(true, false));

// ── Ficha ────────────────────────────────────────────────────────────────────────────────────────
$ficha = array('existe' => true, 'visible' => true, 'objeto_id' => 'KAT001', 'nombre' => 'Katana de <Wano>', 'categoria' => 'Armas', 'subcategoria' => 'Espadas', 'tier' => 3,
    'berries' => 1500, 'espacios' => 2, 'dano' => '<b>2d6</b> ' . str_repeat('x', 80), 'bloqueo' => '', 'alcance' => 'Corto', 'imagen_avatar' => 'javascript:x', 'imagen' => '//e.test/a.png', 'icono' => '/images/op/iconos/k.jpg');
$hf = html($e1, $VIS, array('ficha' => $ficha));
p('ficha: estructura y datos', array(tiene($hf, '<section class="ho-ficha" aria-label="Estado actual del objeto">'), tiene($hf, '<span class="ho-ficha__titulo">Estado actual</span>'),
    tiene($hf, '<strong class="ho-ficha__nombre">Katana de &lt;Wano&gt;</strong>'), tiene($hf, 'KAT001 · Armas · Espadas · Tier 3')), array(true, true, true, true));
p('ficha: stats en orden, solo con valor, texto plano cortado', array(tiene($hf, '<div><dt>Valor</dt><dd>1.500</dd></div><div><dt>Espacios</dt><dd>2</dd></div>'), tiene($hf, 'Bloqueo'), tiene($hf, '<dt>Alcance</dt><dd>Corto</dd>'),
    tiene($hf, '<dt>Daño</dt><dd>2d6 ' . str_repeat('x', 56) . '...</dd>')), array(true, false, true, true));
p('ficha: imagen insegura se salta y se usa el icono de /images', array(tiene($hf, 'javascript:'), tiene($hf, '//e.test'), tiene($hf, '<img src="/images/op/iconos/k.jpg" alt="" width="72" height="72" loading="lazy" decoding="async">')), array(false, false, true));
p('ficha: enlace al catálogo, sin encabezados y sin Editar para el visitante', array(tiene($hf, '<a class="opg-chip" href="/op/objetos.php?objeto=KAT001#KAT001">'), preg_match('#<h[1-6]#', substr($hf, strpos($hf, '<section class="ho-ficha"'), 1200)), tiene($hf, 'Editar (staff)')), array(true, 0, false));
$transp = $ficha;
$transp['categoria'] = 'Transportes';
$mal = array('objeto_id' => 'a b&"<', 'categoria' => 'Armas');
p('ficha: id escapado en parámetro y fragmento', tiene(html($e1, $VIS, array('ficha' => array_merge($ficha, $mal))), 'href="/op/objetos.php?objeto=a%20b%26%22%3C#a%20b%26%22%3C"'), true);
$excl = array_merge($ficha, array('objeto_id' => 'CFF010X'));
p('ficha: excluido sin enlace', tiene(html($e1, $VIS, array('ficha' => $excl)), 'Ver en el catálogo'), false);
p('ficha_ctx: invisible en catálogo es visible; custom, Transportes y BORR no', array(
    opg_objetos_vh_ficha_ctx(fila(array('invisible' => 1)))['visible'], opg_objetos_vh_ficha_ctx(fila(array('custom' => 1)))['visible'],
    opg_objetos_vh_ficha_ctx(fila(array('categoria' => 'Transportes')))['visible'],
    opg_objetos_vh_ficha_ctx(fila(array('objeto_id' => 'BORRX1', 'categoria' => 'borrada')))['visible']), array(true, false, false, false));
if (function_exists('opg_oc_en_catalogo') || is_file(__DIR__ . '/../../inc/plugins/lib/objetos_catalogo.php')) {
    require_once __DIR__ . '/../../inc/plugins/lib/objetos_catalogo.php';
    $difiere = array();
    foreach (array('KAT001', 'llst001', 'NEKA', 'CFF010A', 'cff0109', 'BORR1', '12AB') as $oid) {
        foreach (array('Armas', 'ARMAS', 'Transportes', 'borrada', '', 'Especiales') as $cat) {
            foreach (array(null, '0', '1', 0, 1) as $cu) {
                $fl = array('objeto_id' => $oid, 'categoria' => $cat);
                if ($cu !== null) { $fl['custom'] = $cu; }
                if (opg_objetos_vh_en_catalogo($fl) !== opg_oc_en_catalogo($fl)) { $difiere[] = json_encode($fl); }
            }
        }
    }
    p('opg_objetos_vh_en_catalogo coincide con opg_oc_en_catalogo', $difiere, array());
}
p('ficha: Transportes sin Ver en el catálogo', tiene(html($e1, $VIS, array('ficha' => $transp)), 'Ver en el catálogo'), false);
$oculto_f = $ficha;
$oculto_f['visible'] = false;
p('ficha: no visible: visitante nota; staff ficha sin enlace', array(
    tiene(html($e1, $VIS, array('ficha' => $oculto_f)), '<p class="ho-nota"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Este objeto ya no está en el catálogo público.</p>'),
    tiene(html($e1, $VIS, array('ficha' => $oculto_f)), 'ho-ficha__nombre'),
    tiene(html($e1, $STA, array('ficha' => $oculto_f)), 'ho-ficha__nombre'),
    tiene(html($e1, $STA, array('ficha' => $oculto_f)), 'Ver en el catálogo')), array(true, false, true, false));
p('ficha: no existe: nota', tiene(html($e1, $VIS, array('ficha' => array('existe' => false))), 'ya no está en el catálogo público'), true);
p('ficha: sin dato de ficha, nada', array(tiene($h, 'ho-ficha'), tiene($h, 'ho-nota')), array(false, false));
p('ficha: antes del bloque del tipo', strpos($hf, 'ho-ficha"') < strpos($hf, '<table'), true);

// ── Marcas y avisos ──────────────────────────────────────────────────────────────────────────────
$hd1 = html($e1, $DUE);
p('marca tuyo', tiene($hd1, '<span class="ct-chip ho-chip--tuyo"><i class="fa-solid fa-check" aria-hidden="true"></i> Lo tienes</span>'), true);
$oc = reg(fila(array('objeto_id' => 'BORRA9', 'categoria' => 'borrada')), fila(array('objeto_id' => 'BORRA9', 'categoria' => 'borrada', 'nombre' => 'X', 'dano' => '5')), 123);
$oc['id_objeto'] = 5123;
$hoc = html($oc, $DUE);
p('marca tuyo_oculto', tiene($hoc, '<span class="ct-chip ho-chip--tuyo ho-chip--oculto"><i class="fa-solid fa-eye-slash" aria-hidden="true"></i> Lo tienes · no aparece en el catálogo</span>'), true);
$hcop = html($e1, $COP);
p('marca copia y aviso fuera del details', array(tiene($hcop, '<span class="ct-chip ho-chip--copia"><i class="fa-solid fa-clone" aria-hidden="true"></i> Tienes una copia</span>'),
    tiene($hcop, '<p class="ho-nota ho-nota--copia"><i class="fa-solid fa-clone" aria-hidden="true"></i> Tu copia <code>KAT001-262-3</code> conserva los valores con los que se fabricó. Este cambio no la modifica.</p>'),
    strpos($hcop, 'ho-nota--copia') < strpos($hcop, '<details')), array(true, true, true));
$COP2 = opg_objetos_visor(262, false, array(array('id_objeto' => 9002, 'objeto_id' => 'KAT001-262-4', 'custom' => 1, 'fecha_creacion' => '2026-12-20 00:00:00')), null, array(fila()));
p('aviso: copia posterior', tiene(html($e1, $COP2), '<p class="ho-nota ho-nota--copia"><i class="fa-solid fa-clone" aria-hidden="true"></i> Tu copia ya se fabricó con estos valores.</p>'), true);
$ecop = reg(fila(array('objeto_id' => 'KAT001-262-3', 'custom' => 1, 'id' => 9001)), fila(array('objeto_id' => 'KAT001-262-3', 'custom' => 1, 'id' => 9001, 'dano' => '7')), 124);
$hcs = html($ecop, $COP);
p('marca cambio del staff en tu objeto', tiene($hcs, '<span class="ct-chip ho-chip--cambio-staff"><i class="fa-solid fa-user-gear" aria-hidden="true"></i> Cambio del staff en tu objeto</span>'), true);
p('sin marcas para quien no tiene nada', array(tiene($h, 'ho-chip--tuyo'), tiene($h, 'ho-chip--copia'), tiene($h, 'ho-nota')), array(false, false, false));

// ── Líneas "Qué cambia para ti" ──────────────────────────────────────────────────────────────────
$l1 = reg(fila(array('exclusivo' => 1)), fila(array('exclusivo' => 0)), 170);
$hl1 = html($l1, $VIS);
p('líneas: no a sí con icono, tras la tabla y antes del pie', array(tiene($hl1, 'fa-circle-plus'), tiene($hl1, 'Ahora se vende en la tienda.'), strpos($hl1, '</table>') < strpos($hl1, 'ho-consecuencias'), strpos($hl1, 'ho-consecuencias') < strpos($hl1, '<footer')), array(true, true, true, true));
$l2 = reg(fila(array('exclusivo' => 0)), fila(array('exclusivo' => 1)), 171);
p('líneas: deja de venderse con circle-minus', array(tiene(html($l2, $VIS), 'fa-circle-minus'), tiene(html($l2, $VIS), 'Deja de venderse en la tienda.')), array(true, true));
p('líneas: sin líneas no hay sección', tiene($h, 'ho-consecuencias'), false);

// ── Título según el grupo de mayor peso ──────────────────────────────────────────────────────────
$titulos = array(array('dano', '9', 'Ajuste de combate'), array('berries', '9', 'Cambio de precio'), array('nivel', '3', 'Cambio en la fabricación'), array('exclusivo', '1', 'Cambio de disponibilidad'),
    array('espacios', '9', 'Cambio de inventario'), array('imagen_id', '4', 'Retoque de presentación'), array('nombre', 'Otro', 'Actualizado'), array('negro', '1', 'Actualizado'));
foreach ($titulos as $t) {
    $hh = html(editar(array($t[0] => $t[1])), $VIS);
    p("título {$t[0]}", tiene($hh, '</span>' . $t[2] . '</span><h3'), true);
}
p('título: gana el grupo de más peso', tiene(html(editar(array('berries' => 9, 'dano' => 'z')), $VIS), '</span>Ajuste de combate</span>'), true);
$inv = html(reg(fila(array('invisible' => 1)), fila(array('invisible' => 0, 'dano' => '3'))), $VIS);
p('invisible nunca es fila ni cuenta', array(tiene($inv, 'Aparece en el catálogo'), tiene($inv, 'Ver cambios (1 campo)')), array(false, true));

// ── Robustez ─────────────────────────────────────────────────────────────────────────────────────
p('entradas basura: cadena vacía sin avisos', array(opg_objetos_vh_entrada(null), opg_objetos_vh_entrada(array()), opg_objetos_vh_entrada(array('tipo' => 'raro', 'cabecera' => array(), 'audit_id' => 1)),
    opg_objetos_vh_entradas(null), opg_objetos_vh_uids_necesarios(null)), array('', '', '', '', array()));
p('entradas: concatena y salta las inválidas', cuenta(opg_objetos_vh_entradas(array(opg_objetos_hist_vista($e1, $VIS), null, opg_objetos_hist_vista($alta, $VIS))), '<article'), 2);
p('los nueve tipos tienen clase, icono y texto', array_map(function ($t) {
    return $t['clase'] !== '' && strpos($t['icono'], 'fa-') === 0 && $t['texto'] !== '';
}, opg_objetos_vh_tipos()), array_fill_keys(array('alta', 'actualizacion', 'renombrado', 'retirada', 'nuevo_catalogo', 'deja_catalogo', 'antiguo_alta', 'antiguo_actualizacion', 'antiguo_retirada'), true));
p('enlace_base se escapa', tiene(html($e1, $VIS, array('enlace_base' => '/op/x.php?a="1"')), 'href="/op/x.php?a=&quot;1&quot;#cambio-100"'), true);
p('sin rayas largas en la librería', strpos(file_get_contents(__DIR__ . '/../../inc/plugins/lib/objetos_historial_vista.php'), "\u{2014}"), false);

echo $fallos === 0 ? "OK vista ({$total} comprobaciones)\n" : "{$fallos} fallo(s) de {$total}\n";
exit($fallos === 0 ? 0 : 1);
