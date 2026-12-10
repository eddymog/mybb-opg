<?php
/** Pruebas puras del mapa de renombres, la resolución de registros antiguos y la base de una copia (#46). */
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
set_error_handler(function ($n, $m) {
    global $fallos, $total;
    $total++;
    $fallos++;
    echo "FALLO aviso de PHP: {$m}\n";
    return true;
});

function fila($extra = array())
{
    $base = array('id' => 5123, 'custom' => 0, 'objeto_id' => 'KAT001', 'nombre' => 'Katana', 'categoria' => 'Armas',
        'subcategoria' => 'Armas de Filo', 'tier' => 2, 'berries' => 5000, 'dano' => '12+[FUEx1]', 'descripcion' => 'Una espada');
    return array_merge($base, $extra);
}

/** Fila de la consulta Q2 (cabecera de 1.200 caracteres) de un cambio estructurado. */
function q2($audit_id, $tiempo, $interno, $antes_id, $despues_id, $estado = 'confirmado', $extra = array())
{
    $antes = fila(array('id' => $interno, 'objeto_id' => $antes_id));
    $despues = fila(array_merge(array('id' => $interno, 'objeto_id' => $despues_id), $extra));
    $payload = opg_objetos_cambio_construir($antes, $despues, array('origen' => 'objetos_modificar', 'autor' => 'Gretta', 'estado' => $estado, 'id' => $interno));
    return array('id' => $audit_id, 'tiempo' => $tiempo, 'cabecera' => substr(opg_objetos_cambio_serializar($payload), 0, 1200));
}

// ── Lectura de la cabecera ───────────────────────────────────────────────────────────────────────
$f = q2(10, '2026-01-01 10:00:00', 5123, 'KAT001', 'KATF001');
p('cabecera de renombre', opg_objetos_leer_cabecera($f['cabecera']), array('accion' => 'renombrado', 'id' => 5123, 'objeto_id_antes' => 'KAT001', 'objeto_id' => 'KATF001'));
$f = q2(11, '2026-01-01 10:00:00', 5124, 'KAT002', 'BORRKAT002', 'confirmado', array('categoria' => 'borrada'));
p('cabecera de retirada', opg_objetos_leer_cabecera($f['cabecera'])['accion'], 'retirada');
p('cabecera con id con comillas y barra', opg_objetos_leer_cabecera(q2(12, '2026-01-01 10:00:00', 9, 'A"B\\C', 'D"E')['cabecera'])['objeto_id_antes'], 'A"B\\C');
$largo = str_repeat('x', 255);
$c = opg_objetos_leer_cabecera(q2(13, '2026-01-01 10:00:00', 9, $largo, $largo . 'y')['cabecera']);
p('cabecera con ids de 255 caracteres dentro de 1.200', is_array($c) ? array(strlen($c['objeto_id_antes']), strlen($c['objeto_id'])) : null, array(255, 255));
$orden_diseno = OPG_OBJETOS_CAMBIO_MARCA . '{"v":1,"accion":"renombrado","estado":"confirmado","id":42,"objeto_id_antes":"AAA","objeto_id":"BBB","origen":"objetos_modificar","autor":"G"';
p('cabecera en el orden del diseño', opg_objetos_leer_cabecera($orden_diseno . '}')['objeto_id'], 'BBB');
$orden_json = OPG_OBJETOS_CAMBIO_MARCA . '{"v":1,"id":42,"accion":"retirada","objeto_id":"BORRAAA","objeto_id_antes":"AAA","estado":"confirmado"}';
p('log completo con otro orden de claves', opg_objetos_leer_cabecera($orden_json)['accion'], 'retirada');
$cortada = substr(q2(1, '2026-01-01 00:00:00', 9, 'A', 'B', 'confirmado', array('nombre' => str_repeat('n', 255)))['cabecera'], 0, 200);
p('cabecera cortada antes del estado no se acepta', opg_objetos_leer_cabecera($cortada), null);
foreach (array(null, 5, '', 'texto', OPG_OBJETOS_CAMBIO_MARCA . '{"v":2}', OPG_OBJETOS_CAMBIO_MARCA . '{"v":1,"accion":"actualizacion","estado":"confirmado","id":1,"objeto_id_antes":"A","objeto_id":"A","origen":"x"') as $i => $raro) {
    p('cabecera rara ' . $i, opg_objetos_leer_cabecera($raro), null);
}

// ── Construcción del mapa: solo confirmados de renombre y retirada ────────────────────────────────
$filas = array(
    q2(10, '2026-01-01 10:00:00', 5123, 'KAT001', 'KATF001'),
    q2(11, '2026-02-01 10:00:00', 5123, 'KATF001', 'KATG001'),
    q2(12, '2026-03-01 10:00:00', 7000, 'ESP001', 'BORRESP001', 'confirmado', array('categoria' => 'borrada')),
    q2(13, '2026-03-02 10:00:00', 7001, 'PEN001', 'PEN002', 'pendiente'),
    q2(14, '2026-03-03 10:00:00', 7002, 'FAL001', 'FAL002', 'fallido'),
    q2(15, '2026-03-04 10:00:00', 7003, 'SIN001', 'SIN002', 'sin_cambios'),
    q2(16, '2026-03-05 10:00:00', 7004, 'MIN001', 'min001'),            // solo mayúsculas: actualización
    q2(17, '2026-03-06 10:00:00', 7005, 'DOC001', 'DOC001', 'confirmado', array('nombre' => 'Otro')), // actualización
    array('id' => 18, 'tiempo' => '2026-03-07 10:00:00', 'cabecera' => 'Objeto OLD001 (modificado por X): nombre=a, categoria=b, subcategoria=c.'),
    array('id' => 19, 'tiempo' => '2026-03-08 10:00:00', 'cabecera' => 'Remover técnica ID T1 (x). Nuevo ID de la técnica: BORRT1. Tipo: borrada.'),
    array('id' => 20, 'tiempo' => '2026-03-09 10:00:00', 'cabecera' => '[CAMBIO_OBJETO] {roto'),
    'no es fila', null, array('sin_id' => 1),
);
$mapa = opg_objetos_alias_construir($filas);
p('mapa: ids viejos', array_keys($mapa['por_antes']), array('KAT001', 'KATF001', 'ESP001'));
p('mapa: entrada', $mapa['por_antes']['KAT001'][0], array('id' => 5123, 'audit_id' => 10, 'tiempo' => '2026-01-01 10:00:00', 'objeto_id_antes' => 'KAT001', 'objeto_id' => 'KATF001'));
p('mapa: por id interno ordenado', $mapa['por_id'][5123], array('KAT001', 'KATF001', 'KATG001'));
p('mapa: retirada incluida', $mapa['por_id'][7000], array('ESP001', 'BORRESP001'));
p('mapa: pendientes, fallidos y sin cambios fuera', array(isset($mapa['por_id'][7001]), isset($mapa['por_id'][7002]), isset($mapa['por_id'][7003])), array(false, false, false));
p('mapa: renombre solo de mayusculas fuera', isset($mapa['por_antes']['MIN001']), false);
p('mapa: actualizacion fuera', isset($mapa['por_id'][7005]), false);
p('mapa: antiguos y ajenos fuera', isset($mapa['por_antes']['OLD001']) || isset($mapa['por_antes']['T1']), false);
p('mapa vacio', opg_objetos_alias_construir(array()), array('por_antes' => array(), 'por_id' => array()));
p('mapa de algo que no es lista', opg_objetos_alias_construir('x'), array('por_antes' => array(), 'por_id' => array()));
// Con el log completo (periodo=todo) y en cualquier orden de llegada.
$completo = array(array('id' => 11, 'tiempo' => '2026-02-01 10:00:00', 'log' => opg_objetos_cambio_serializar(opg_objetos_cambio_construir(fila(array('objeto_id' => 'KATF001')), fila(array('objeto_id' => 'KATG001')), array('autor' => 'G', 'id' => 5123)))),
    array('id' => 10, 'tiempo' => '2026-01-01 10:00:00', 'log' => opg_objetos_cambio_serializar(opg_objetos_cambio_construir(fila(), fila(array('objeto_id' => 'KATF001')), array('autor' => 'G', 'id' => 5123)))));
p('mapa desde log completo y desordenado', opg_objetos_alias_construir($completo)['por_id'][5123], array('KAT001', 'KATF001', 'KATG001'));
// Nunca lee razon ni staff.
$con_extra = $filas[0];
$con_extra['razon'] = 'Apertura';
$con_extra['staff'] = 12;
p('razon y staff no cambian el mapa', opg_objetos_alias_construir(array($con_extra)), opg_objetos_alias_construir(array($filas[0])));

// ── Cadenas ───────────────────────────────────────────────────────────────────────────────────────
$r = opg_objetos_alias_resolver($mapa, 'KAT001');
p('cadena KAT001 a KATG001', array($r['estado'], $r['objeto_id'], $r['id_objeto'], $r['saltos']), array('resuelto', 'KATG001', 5123, 2));
p('cadena desde el intermedio', opg_objetos_alias_resolver($mapa, 'KATF001')['objeto_id'], 'KATG001');
p('cadena con clave en minusculas', opg_objetos_alias_resolver($mapa, ' kat001 ')['objeto_id'], 'KATG001');
p('el final no tiene alias', opg_objetos_alias_resolver($mapa, 'KATG001')['estado'], 'sin_alias');
p('id sin alias', opg_objetos_alias_resolver($mapa, 'ZZZ')['estado'], 'sin_alias');
p('retirada resuelve a BORR', opg_objetos_alias_resolver($mapa, 'ESP001')['objeto_id'], 'BORRESP001');
p('mapa invalido', opg_objetos_alias_resolver(null, 'KAT001')['estado'], 'sin_alias');

// Ciclo A -> B -> A.
$ciclo = opg_objetos_alias_construir(array(q2(1, '2026-01-01 00:00:00', 1, 'A', 'B'), q2(2, '2026-01-02 00:00:00', 1, 'B', 'A')));
$r = opg_objetos_alias_resolver($ciclo, 'A');
p('ciclo termina sin resolver', array($r['estado'], $r['objeto_id']), array('ciclo', null));
p('ciclo desde B', opg_objetos_alias_resolver($ciclo, 'B')['estado'], 'ciclo');
// Autociclo por tres.
$ciclo3 = opg_objetos_alias_construir(array(q2(1, '2026-01-01 00:00:00', 1, 'A', 'B'), q2(2, '2026-01-02 00:00:00', 1, 'B', 'C'), q2(3, '2026-01-03 00:00:00', 1, 'C', 'A')));
p('ciclo de tres', opg_objetos_alias_resolver($ciclo3, 'B')['estado'], 'ciclo');

// Cadena de 20 y de 21 saltos.
function cadena($n)
{
    $filas = array();
    for ($i = 0; $i < $n; $i++) {
        $filas[] = q2($i + 1, '2026-01-01 00:00:00', 1, 'C' . $i, 'C' . ($i + 1));
    }
    return opg_objetos_alias_construir($filas);
}
$r = opg_objetos_alias_resolver(cadena(20), 'C0');
p('cadena de 20 saltos resuelve', array($r['estado'], $r['objeto_id'], $r['saltos']), array('resuelto', 'C20', 20));
$r = opg_objetos_alias_resolver(cadena(21), 'C0');
p('cadena de 21 saltos sin resolver', array($r['estado'], $r['objeto_id']), array('largo', null));

// ── Id reutilizado (QA-12) ────────────────────────────────────────────────────────────────────────
$reuso = opg_objetos_alias_construir(array(
    q2(1, '2026-01-10 00:00:00', 100, 'A', 'B'),   // el objeto 100 deja de ser A
    q2(2, '2026-03-10 00:00:00', 200, 'A', 'C'),   // otro objeto nuevo A, renombrado después
));
p('reuso: antes del primer renombre va al primero', opg_objetos_alias_resolver($reuso, 'A', '2026-01-05 00:00:00')['objeto_id'], 'B');
p('reuso: entre ambos va al segundo', opg_objetos_alias_resolver($reuso, 'A', '2026-02-01 00:00:00')['objeto_id'], 'C');
p('reuso: entre ambos devuelve el id interno del segundo', opg_objetos_alias_resolver($reuso, 'A', '2026-02-01 00:00:00')['id_objeto'], 200);
p('reuso: despues de ambos, sin resolver', opg_objetos_alias_resolver($reuso, 'A', '2026-06-01 00:00:00')['estado'], 'ambiguo');
p('reuso: sin fecha, sin resolver', opg_objetos_alias_resolver($reuso, 'A')['estado'], 'ambiguo');
p('reuso: fecha ilegible, sin resolver', opg_objetos_alias_resolver($reuso, 'A', 'no es fecha')['estado'], 'ambiguo');
p('reuso: fecha como entero', opg_objetos_alias_resolver($reuso, 'A', strtotime('2026-01-05 00:00:00'))['objeto_id'], 'B');
$empate = opg_objetos_alias_construir(array(q2(1, '2026-01-10 00:00:00', 100, 'A', 'B'), q2(2, '2026-01-10 00:00:00', 200, 'A', 'C')));
p('reuso: empate con destinos distintos, sin resolver', opg_objetos_alias_resolver($empate, 'A', '2026-01-01 00:00:00')['estado'], 'ambiguo');
$mismo = opg_objetos_alias_construir(array(q2(1, '2026-01-10 00:00:00', 100, 'A', 'B'), q2(2, '2026-01-10 00:00:00', 100, 'A', 'b')));
p('reuso: empate con el mismo destino resuelve', opg_objetos_alias_resolver($mismo, 'A', '2026-01-01 00:00:00')['estado'], 'resuelto');

// ── Registro antiguo y objeto actual ──────────────────────────────────────────────────────────────
$actuales = array(
    fila(array('id' => 5123, 'objeto_id' => 'KATG001')),
    fila(array('id' => 6000, 'objeto_id' => 'ESP009')),
    fila(array('id' => 6001, 'objeto_id' => 'DUP001')),
    fila(array('id' => 6002, 'objeto_id' => 'DUP001', 'invisible' => 1)),
);
function antiguo($id, $tiempo = '2026-01-05 00:00:00')
{
    $m = opg_objetos_interpretar_log("Objeto {$id} (modificado por Gretta): nombre=x, categoria=y, subcategoria=z.");
    $m['tiempo'] = $tiempo;
    return $m;
}
$r = opg_objetos_resolver_antiguo(antiguo('KAT001'), $mapa, $actuales);
p('antiguo: por alias al id actual', array($r['estado'], $r['via'], count($r['filas']), $r['filas'][0]['id']), array('resuelto', 'alias', 1, 5123));
$r = opg_objetos_resolver_antiguo(antiguo('ESP009'), $mapa, $actuales);
p('antiguo: por objeto_id', array($r['estado'], $r['via'], $r['filas'][0]['id']), array('resuelto', 'objeto_id', 6000));
$r = opg_objetos_resolver_antiguo(antiguo('esp009'), $mapa, $actuales);
p('antiguo: clave normalizada', $r['estado'], 'resuelto');
$r = opg_objetos_resolver_antiguo(antiguo('DUP001'), $mapa, $actuales);
p('antiguo: varias filas se devuelven todas', array($r['estado'], count($r['filas'])), array('resuelto', 2));
$r = opg_objetos_resolver_antiguo(antiguo('NOEXISTE'), $mapa, $actuales);
p('antiguo: sin objeto', array($r['estado'], $r['via'], $r['filas']), array('sin_objeto', 'objeto_id', array()));
$r = opg_objetos_resolver_antiguo(antiguo('ESP001'), $mapa, $actuales);
p('antiguo: alias a una fila que ya no existe, sin objeto y sin volver al id viejo', array($r['estado'], $r['via'], $r['alias']), array('sin_objeto', 'alias', 'resuelto'));
$r = opg_objetos_resolver_antiguo(antiguo('A'), $ciclo, array(fila(array('id' => 1, 'objeto_id' => 'A'))));
p('antiguo: ciclo, sin objeto', array($r['estado'], $r['alias']), array('sin_objeto', 'ciclo'));
$r = opg_objetos_resolver_antiguo(antiguo('A', '2026-06-01 00:00:00'), $reuso, array(fila(array('id' => 1, 'objeto_id' => 'A'))));
p('antiguo: id reutilizado ambiguo, sin objeto', array($r['estado'], $r['alias']), array('sin_objeto', 'ambiguo'));
p('antiguo: entradas invalidas', opg_objetos_resolver_antiguo(null, $mapa, $actuales)['estado'], 'sin_objeto');
p('antiguo: filas invalidas', opg_objetos_resolver_antiguo(antiguo('KAT001'), $mapa, null)['estado'], 'sin_objeto');
// Retirada antigua: se une a la fila BORR<id>.
$ret = opg_objetos_interpretar_log('Remover técnica ID KAT500 (x). Nuevo ID de la técnica: BORRKAT500. Tipo: borrada.');
$ret['tiempo'] = '2026-01-05 00:00:00';
p('retirada antigua con fila BORR', opg_objetos_resolver_antiguo($ret, $mapa, array(fila(array('id' => 8, 'objeto_id' => 'BORRKAT500', 'categoria' => 'borrada'))))['estado'], 'resuelto');
p('retirada antigua sin fila BORR', opg_objetos_resolver_antiguo($ret, $mapa, $actuales)['estado'], 'sin_objeto');

// ── Base de una copia ─────────────────────────────────────────────────────────────────────────────
p('prefijo BASE-uid-n', opg_objetos_copia_prefijo('KAT001-261-3'), 'KAT001');
p('prefijo BASE-n (barco)', opg_objetos_copia_prefijo('BARCO01-4'), 'BARCO01');
p('prefijo con guion en la base', opg_objetos_copia_prefijo('A-B-12-3'), 'A-B');
p('prefijo con guion y un solo numero', opg_objetos_copia_prefijo('A-B-12'), 'A-B');
p('sin patron de copia', opg_objetos_copia_prefijo('KAT001'), null);
p('sin patron con letras', opg_objetos_copia_prefijo('KAT001-x'), null);
p('prefijo de algo que no es texto', opg_objetos_copia_prefijo(null), null);

$catalogo = array(fila(array('id' => 5123, 'objeto_id' => 'KATG001')), fila(array('id' => 9000, 'objeto_id' => 'BARCO01')),
    fila(array('id' => 9001, 'objeto_id' => 'BARCO', 'custom' => 0)), fila(array('id' => 9002, 'objeto_id' => 'BARCO01-4', 'custom' => 1)));
$b = opg_objetos_copia_base('KAT001-261-3', $mapa, $catalogo);
p('copia tras renombre es de KATG001', array($b['base_objeto_id'], $b['base_id'], $b['via']), array('KATG001', 5123, 'alias'));
$mapa1 = opg_objetos_alias_construir(array(q2(10, '2026-01-01 10:00:00', 5123, 'KAT001', 'KATF001')));
$cat1 = array(fila(array('id' => 5123, 'objeto_id' => 'KATF001')));
$b = opg_objetos_copia_base('KAT001-261-3', $mapa1, $cat1);
p('copia KAT001-261-3 cuenta como copia de KATF001', array($b['prefijo'], $b['base_objeto_id'], $b['base_id'], $b['via']), array('KAT001', 'KATF001', 5123, 'alias'));
$b = opg_objetos_copia_base('BARCO01-4', $mapa, $catalogo);
p('barco BARCO01-4 resuelve su base', array($b['base_objeto_id'], $b['base_id'], $b['via']), array('BARCO01', 9000, 'catalogo'));
$b = opg_objetos_copia_base('barco01-4', $mapa, $catalogo);
p('base con clave normalizada', $b['base_id'], 9000);
// Si el prefijo existe hoy en el catalogo, gana la fila actual aunque haya un alias.
$cat_reuso = array(fila(array('id' => 9500, 'objeto_id' => 'KAT001')), fila(array('id' => 5123, 'objeto_id' => 'KATG001')));
$b = opg_objetos_copia_base('KAT001-261-3', $mapa, $cat_reuso);
p('si el prefijo existe hoy en el catalogo, gana la fila actual', array($b['base_objeto_id'], $b['base_id'], $b['via']), array('KAT001', 9500, 'catalogo'));
// Una copia con el mismo prefijo no cuenta como catalogo.
$b = opg_objetos_copia_base('KAT001-261-3', $mapa, array(fila(array('id' => 9600, 'objeto_id' => 'KAT001', 'custom' => 1))));
p('una copia no es base', $b['via'], 'alias');
$b = opg_objetos_copia_base('ZZZ001-261-3', $mapa, $catalogo);
p('sin base', array($b['prefijo'], $b['base_objeto_id'], $b['base_id'], $b['via']), array('ZZZ001', null, null, null));
p('no es patron de copia', opg_objetos_copia_base('KAT001', $mapa, $catalogo), null);
// Id reutilizado y fecha de la copia.
$b = opg_objetos_copia_base('A-5-1', $reuso, array(), '2026-01-05 00:00:00');
p('copia fabricada antes del primer renombre', $b['base_objeto_id'], 'B');
$b = opg_objetos_copia_base('A-5-1', $reuso, array(), '2026-02-05 00:00:00');
p('copia fabricada entre los dos renombres', $b['base_objeto_id'], 'C');
$b = opg_objetos_copia_base('A-5-1', $reuso, array());
p('copia con id reutilizado y sin fecha, sin base', $b['via'], null);
// Una copia no distingue a BARCO-2 de catalogo: el llamador decide por custom; con la fila de catalogo con ese id exacto no hay prefijo en catalogo.
p('BARCO-2 de catalogo (custom 0) lo decide el llamador, no esta funcion', opg_objetos_copia_prefijo('BARCO-2'), 'BARCO');

restore_error_handler();
if ($fallos) {
    echo "CON FALLOS: {$fallos} de {$total}\n";
    exit(1);
}
echo "OK objetos/renombres: {$total} pruebas\n";
