<?php
/** Pruebas puras de la interpretación de registros antiguos de objetos (#46, 214-DP 5.1). */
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

// Cualquier aviso de PHP es un fallo.
set_error_handler(function ($n, $m) {
    global $fallos, $total;
    $total++;
    $fallos++;
    echo "FALLO aviso de PHP: {$m}\n";
    return true;
});

// ── 1. Alta de objetos_crear.php (133) ───────────────────────────────────────────────────────────
$crear = <<<'LOG'
Nuevo objeto creado de objeto ID KAT009 (Katana de Kiku, la gran espada).
El nuevo objeto posee:
oid=KAT009,
nombre=Katana de Kiku, la gran espada,
categoria=Armas,
calidad=,
dano=14+[FUEx1],
berries=5000,
cantidadMaxima=1,
unidades=,
imagen=https://ejemplo.test/k.png,
descripcion=Una espada, muy afilada.
Segunda línea con coma, otra coma y comillas \'simples\'.
Tercera con a\b y calidad=3, unidades=4
LOG;
$m = opg_objetos_interpretar_log($crear);
p('crear: modelo', is_array($m), true);
p('crear: formato y accion', array($m['formato'], $m['accion'], $m['estado'], $m['dudoso']), array('legacy', 'alta', 'confirmado', false));
p('crear: objeto_id', $m['objeto_id'], 'KAT009');
p('crear: nombre con comas', $m['nombre'], 'Katana de Kiku, la gran espada');
p('crear: valores', $m['valores']['nombre'], 'Katana de Kiku, la gran espada');
p('crear: categoria', $m['valores']['categoria'], 'Armas');
p('crear: dano', $m['valores']['dano'], '14+[FUEx1]');
p('crear: berries y cantidadMaxima', array($m['valores']['berries'], $m['valores']['cantidadMaxima']), array('5000', '1'));
p('crear: imagen', $m['valores']['imagen'], 'https://ejemplo.test/k.png');
p('crear: descripcion con comas, saltos y barras', $m['valores']['descripcion'],
    "Una espada, muy afilada.\nSegunda línea con coma, otra coma y comillas \\'simples\\'.\nTercera con a\\b y calidad=3, unidades=4");
p('crear: sin calidad ni unidades', array(array_key_exists('calidad', $m['valores']), array_key_exists('unidades', $m['valores'])), array(false, false));
p('crear: sin oid en valores', array_key_exists('oid', $m['valores']), false);
p('crear: claves del modelo comun', array_keys($m) === array_keys(opg_objetos_interpretar_log(opg_objetos_cambio_serializar(opg_objetos_cambio_construir(null, array('id' => 1, 'objeto_id' => 'A', 'nombre' => 'n'), array('autor' => 'x')))) ?: array()), true);

// Con saltos de línea CRLF y sin descripcion.
$crlf = "Nuevo objeto creado de objeto ID X1 (Algo).\r\nEl nuevo objeto posee:\r\noid=X1,\r\nnombre=Nombre,\r\ncategoria=Armas,\r\nimagen=a.png,";
$m = opg_objetos_interpretar_log($crlf);
p('crear CRLF', is_array($m) ? array($m['nombre'], $m['valores']['categoria'], $m['valores']['imagen'], isset($m['valores']['descripcion'])) : null, array('Nombre', 'Armas', 'a.png', false));
p('crear sin cuerpo reconocible', opg_objetos_interpretar_log("Nuevo objeto creado de objeto ID X1 (Algo).\nEl nuevo objeto posee:\nnada"), null);
p('crear sin segunda cabecera', opg_objetos_interpretar_log('Nuevo objeto creado de objeto ID X1 (Algo).'), null);

// ── 2. objetos_modificar.php (49 y 248) ──────────────────────────────────────────────────────────
$mod = 'Objeto KAT001 (modificado por Gretta): nombre=Katana, de Kiku, categoria=Armas, subcategoria=Armas de Filo.';
$m = opg_objetos_interpretar_log($mod, 'Gretta');
p('modificar: formato y accion', array($m['formato'], $m['accion'], $m['objeto_id'], $m['autor'], $m['origen']), array('legacy', 'actualizacion', 'KAT001', 'Gretta', 'objetos_modificar'));
p('modificar: estado_tras con nombre con comas', $m['estado_tras'], array('nombre' => 'Katana, de Kiku', 'categoria' => 'Armas', 'subcategoria' => 'Armas de Filo'));
p('modificar: nombre', $m['nombre'], 'Katana, de Kiku');
p('modificar: sin valores', $m['valores'], array());
p('modificar: autor consistente', $m['autor_consistente'], true);
p('modificar: autor inconsistente', opg_objetos_interpretar_log($mod, 'Otro')['autor_consistente'], false);
p('modificar: sin username de columna', opg_objetos_interpretar_log($mod)['autor_consistente'], true);

$cre = 'Objeto ROPA004-261-4 (creado por Gretta): nombre=Camisa, categoria=Ropa, subcategoria=Torso.';
$m = opg_objetos_interpretar_log($cre);
p('creado: accion y estado_tras', array($m['accion'], $m['objeto_id'], $m['estado_tras']['subcategoria'], $m['valores']['categoria']), array('alta', 'ROPA004-261-4', 'Torso', 'Ropa'));

$multi = "Objeto KAT001 (modificado por Gretta): nombre=Katana\ncon salto, categoria=Armas, subcategoria=Espadas.\n";
p('modificar con salto de linea', opg_objetos_interpretar_log($multi)['nombre'], "Katana\ncon salto");
p('modificar sin subcategoria', opg_objetos_interpretar_log('Objeto KAT001 (modificado por G): nombre=a, categoria=b.'), null);
p('modificar con verbo ajeno', opg_objetos_interpretar_log('Objeto KAT001 (borrado por G): nombre=a, categoria=b, subcategoria=c.'), null);

// ── 3. Retirada antigua ───────────────────────────────────────────────────────────────────────────
$ret = 'Remover técnica ID KAT005 (Katana vieja). Nuevo ID de la técnica: BORRKAT005. Tipo: borrada.';
$m = opg_objetos_interpretar_log($ret);
p('retirada: reconocida', is_array($m), true);
p('retirada: modelo', array($m['formato'], $m['accion'], $m['objeto_id_antes'], $m['objeto_id'], $m['dudoso']), array('legacy', 'retirada', 'KAT005', 'BORRKAT005', true));
p('tecnica con estilo: borrada no se reconoce', opg_objetos_interpretar_log('Remover técnica ID T12 (Golpe). Nuevo ID de la técnica: BORRT12. estilo: borrada.'), null);
p('akuma no se reconoce', opg_objetos_interpretar_log('Remover akuma ID A1 (Gomu). Nuevo ID de la akuma: BORRA1. Tipo: borrada.'), null);
p('virtud no se reconoce', opg_objetos_interpretar_log('Remover virtud ID V1 (Fuerte). Nuevo ID de la virtud: BORRV1. Tipo: borrada.'), null);
p('retirada con BORR de otro id', opg_objetos_interpretar_log('Remover técnica ID KAT005 (x). Nuevo ID de la técnica: BORRKAT006. Tipo: borrada.'), null);
p('retirada sin Tipo', opg_objetos_interpretar_log('Remover técnica ID KAT005 (x). Nuevo ID de la técnica: BORRKAT005.'), null);

// ── 4. Todo lo demás da null sin avisos ──────────────────────────────────────────────────────────
$ajenos = array(
    'Modificar técnica ID T1 (Golpe): estilo=Espada, tier=2.',
    'Ficha de 261 modificada: berries=5000',
    'Se añadió el objeto KAT001 al inventario de 261',
    '',
    '   ',
    OPG_OBJETOS_CAMBIO_MARCA . '{roto',
    OPG_OBJETOS_CAMBIO_MARCA . '{"v":2,"accion":"actualizacion"}',
    OPG_OBJETOS_CAMBIO_MARCA . '{"v":"1","accion":"actualizacion","estado":"confirmado","id":1,"objeto_id_antes":"A","objeto_id":"A","origen":"objetos_modificar","autor":"x","nombre":"n","vis_antes":null,"vis_despues":null,"cambios":[]}',
    OPG_OBJETOS_CAMBIO_MARCA . '{"v":1,"cambios":"no es lista"}',
    "Nuevo objeto creado de objeto ID \xff\xfe (x).\nEl nuevo objeto posee:\nnombre=a",
    "Objeto \xff (modificado por X): nombre=a, categoria=b, subcategoria=c.",
);
foreach ($ajenos as $i => $texto) {
    p('ajeno ' . $i, opg_objetos_interpretar_log($texto), null);
}
foreach (array(null, 5, 1.5, true, array(), array('log' => 'x'), new stdClass()) as $i => $raro) {
    p('tipo raro ' . $i, opg_objetos_interpretar_log($raro), null);
}

// ── 5. Nunca lee razon ni staff ───────────────────────────────────────────────────────────────────
// La interpretación recibe solo el texto del log; ni el modelo ni la firma admiten esas columnas.
$firma = (new ReflectionFunction('opg_objetos_interpretar_antiguo'))->getParameters();
p('firma sin razon ni staff', array_map(function ($x) { return $x->getName(); }, $firma), array('log', 'username_columna'));
$m = opg_objetos_interpretar_log($mod);
p('el modelo antiguo no trae razon ni staff', array(array_key_exists('razon', $m), array_key_exists('staff', $m)), array(false, false));

// ── 6. Texto para el staff: el modelo antiguo no se pinta como estructurado ──────────────────────
p('texto del staff vacio para antiguos', opg_objetos_log_a_texto($mod), '');

// ── 7. Los registros estructurados siguen igual ───────────────────────────────────────────────────
$est = opg_objetos_cambio_serializar(opg_objetos_cambio_construir(null, array('id' => 7, 'objeto_id' => 'ZZ1', 'nombre' => 'Z'), array('autor' => 'Gretta')));
$m = opg_objetos_interpretar_log($est);
p('estructurado sigue igual', is_array($m) ? array($m['formato'], $m['accion'], $m['objeto_id']) : null, array('estructurado', 'alta', 'ZZ1'));

restore_error_handler();
if ($fallos) {
    echo "CON FALLOS: {$fallos} de {$total}\n";
    exit(1);
}
echo "OK objetos/antiguos: {$total} pruebas\n";
