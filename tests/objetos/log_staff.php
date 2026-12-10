<?php
/** Pruebas puras del texto legible del log del staff para registros de objetos. */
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
        'subcategoria' => 'Armas de Filo', 'tier' => 2, 'imagen_id' => 1, 'imagen_avatar' => '', 'imagen' => '',
        'berries' => 5000, 'berriesCrafteo' => 0, 'cantidadMaxima' => 1, 'dano' => '12+[FUEx1]', 'bloqueo' => '', 'efecto' => '',
        'alcance' => '', 'escalado' => '', 'requisitos' => '', 'exclusivo' => 0, 'invisible' => 0, 'espacios' => 1,
        'crafteo_usuarios' => '', 'desbloquear' => 10000, 'oficio' => '', 'nivel' => 0, 'tiempo_creacion' => 10000, 'editable' => 0,
        'comerciable' => 0, 'negro' => 0, 'negro_berries' => 9999999, 'fusion_tipo' => '', 'engastes' => 0, 'descripcion' => '');
    return array_merge($base, $extra);
}
function texto($antes, $despues, $estado = 'confirmado')
{
    $pl = opg_objetos_cambio_construir($antes, $despues, array('origen' => 'objetos_modificar', 'autor' => 'Gretta', 'estado' => $estado), true);
    return opg_objetos_log_a_texto(opg_objetos_cambio_serializar($pl));
}

// Modificación
$t = texto(fila(), fila(array('dano' => '14+[FUEx1]', 'berries' => 6000, 'oficio' => 'Herrero')));
p('modificacion cabecera', strpos($t, "Objeto KAT001 (modificado por Gretta): Katana.\nCambios:") === 0, true);
p('modificacion campo con flecha', strpos($t, "- Daño: 12+[FUEx1] → 14+[FUEx1]") !== false, true);
p('modificacion numerico', strpos($t, "- Valor en berries: 5000 → 6000") !== false, true);
p('modificacion vacio', strpos($t, "- Oficio: (vacío) → Herrero") !== false, true);
p('sin rayas largas', strpos($t, "\u{2014}") === false, true);

// Alta
$t = texto(null, fila(array('descripcion' => 'Una espada')));
p('alta cabecera', strpos($t, "Objeto KAT001 (creado por Gretta): Katana.\nValores iniciales:") === 0, true);
p('alta valor', strpos($t, "- Nombre: Katana") !== false, true);
p('alta omite vacios', strpos($t, 'Bloqueo') === false, true);
p('alta incluye descripcion', strpos($t, '- Descripción: Una espada') !== false, true);

// Renombre
$t = texto(fila(), fila(array('objeto_id' => 'KAT002')));
p('renombre cabecera', strpos($t, 'Objeto KAT001 renombrado a KAT002 (por Gretta): Katana.') === 0, true);
p('renombre campo', strpos($t, '- ID: KAT001 → KAT002') !== false, true);

// Retirada
$t = texto(fila(), fila(array('objeto_id' => 'BORRKAT001', 'categoria' => 'borrada')));
p('retirada cabecera', strpos($t, 'Objeto KAT001 retirado como BORRKAT001 (por Gretta)') === 0, true);
p('retirada categoria', strpos($t, '- Categoría: Armas → borrada') !== false, true);

// Publicado
$t = texto(fila(array('invisible' => 1)), fila(array('invisible' => 0)));
p('publicado', strpos($t, 'Objeto KAT001 (publicado en el catálogo por Gretta)') === 0, true);

// Pendiente, sin cambios, fallido
$t = texto(fila(), fila(array('dano' => 'x')), 'pendiente');
p('pendiente', strpos($t, 'Cambio sin confirmar. Objeto KAT001') === 0, true);
$t = texto(fila(), fila(), 'sin_cambios');
p('sin cambios', $t, 'Guardado sin cambios. Objeto KAT001 (modificado por Gretta): Katana.');
$t = texto(fila(), fila(array('dano' => 'x')), 'fallido');
p('fallido', strpos($t, 'Cambio fallido (no se aplicó). ') === 0, true);

// Abreviado
$t = texto(fila(), fila(array('descripcion' => str_repeat('a', 4000))));
p('abreviado marcado', strpos($t, '(abreviado)') !== false, true);

// Entradas que no son de objetos
p('texto antiguo', opg_objetos_log_a_texto('Objeto KAT001 (modificado por X): nombre=a, categoria=b, subcategoria=c.'), '');
p('json roto', opg_objetos_log_a_texto(OPG_OBJETOS_CAMBIO_MARCA . '{'), '');
p('modelo ajeno', opg_objetos_cambio_a_texto(array('formato' => 'legacy')), '');
p('modelo no array', opg_objetos_cambio_a_texto(null), '');
p('log de tecnicas', opg_objetos_log_a_texto('[CAMBIO_TECNICA] {"version":1}'), '');

echo $fallos === 0 ? "OK objetos/log_staff: $total pruebas\n" : "CON FALLOS: $fallos de $total\n";
exit($fallos === 0 ? 0 : 1);
