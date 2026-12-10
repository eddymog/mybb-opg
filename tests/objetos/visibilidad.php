<?php
/**
 * Pruebas puras de lo que ve cada visor en el historial de objetos (#47, 112-GD sección 7 con la política de
 * transparencia total del 2026-12-10). Sin base de datos.
 *
 * Los ejemplos E-1 a E-15 de 112-GD se resuelven con la política elegida: donde el ejemplo ocultaba algo por
 * invisibilidad, copia o mercado negro, ahora es público (se anota en cada prueba). Solo los campos reservados
 * (fusion_tipo, engastes) siguen siendo del staff.
 */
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

// ── Ayudas ───────────────────────────────────────────────────────────────────────────────────────
/** Fila de mybb_op_objetos (los 32 campos más id y custom) con valores de un catálogo corriente. */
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
/** Modelo común de un cambio estructurado, pasado por serializar e interpretar como en producción. */
function reg($antes, $despues, $audit = 100, $accion_meta = array())
{
    $payload = opg_objetos_cambio_construir($antes, $despues, array_merge(array('origen' => 'objetos_modificar', 'autor' => 'Gretta'), $accion_meta));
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
$VIS = opg_objetos_visor(0, false);                                       // visitante sin sesión
$USU = opg_objetos_visor(500, false);                                     // usuario sin relación
$DUE = opg_objetos_visor(261, false, array(array('id_objeto' => 5123, 'objeto_id' => 'KAT001', 'custom' => 0)));
$STA = opg_objetos_visor(1, true);
$todos = array('visitante' => $VIS, 'usuario' => $USU, 'dueño' => $DUE, 'staff' => $STA);
function vista($m, $visor, $ctx = array())
{
    return opg_objetos_hist_vista($m, $visor, $ctx);
}
function campos_de($v)
{
    $c = array();
    foreach ($v['filas'] as $f) {
        $c[] = $f['campo'];
    }
    return $c;
}
function claves_lineas($v)
{
    $c = array();
    foreach ($v['lineas'] as $l) {
        $c[] = $l['clave'];
    }
    return $c;
}
function textos_lineas($v)
{
    $c = array();
    foreach ($v['lineas'] as $l) {
        $c[] = $l['texto'];
    }
    return $c;
}
function fila_de($v, $campo)
{
    foreach ($v['filas'] as $f) {
        if ($f['campo'] === $campo) {
            return $f;
        }
    }
    return null;
}

// ── Política ─────────────────────────────────────────────────────────────────────────────────────
$pol = opg_objetos_hist_politica();
p('política: valores elegidos', array($pol['invisibles'], $pol['mercado_negro'], $pol['copias_dueno'], $pol['copias'], $pol['precio'],
    $pol['mis_objetos'], $pol['crafteo_usuarios'], $pol['antiguos'], $pol['reservados']),
    array('C', 'C', 'todos', 'B', 'A', 'A', 'B', 'A', 'staff'));
p('visor: sin sesión no es staff aunque se pida', opg_objetos_visor(0, true)['es_staff'], false);
p('visor: inventario sin fila de objeto no cuenta', opg_objetos_visor(5, false, array(array('id_objeto' => null, 'objeto_id' => 'X', 'custom' => 0)))['poseidos'], array());

// ── E-1. Katana visible: daño 12 a 14 y valor 5.000 a 6.000 ──────────────────────────────────────
$e1 = editar(array('dano' => '14+[FUEx1]', 'berries' => 6000));
foreach ($todos as $quien => $visor) {
    $v = vista($e1, $visor);
    p("E-1 {$quien}: tipo y filas", array($v['tipo'], campos_de($v)), array('actualizacion', array('dano', 'berries')));
    p("E-1 {$quien}: antes y ahora", array(fila_de($v, 'dano')['antes'], fila_de($v, 'dano')['despues'], fila_de($v, 'berries')['antes'], fila_de($v, 'berries')['despues']),
        array('12+[FUEx1]', '14+[FUEx1]', '5000', '6000'));
    p("E-1 {$quien}: sin líneas de disponibilidad", $v['lineas'], array());
    p("E-1 {$quien}: grupos por peso", $v['grupos'], array('combate', 'precio'));
}
p('E-1 usuario: sin marcas', vista($e1, $USU)['marcas'], array());
p('E-1 dueño: Lo tienes', vista($e1, $DUE)['marcas'], array('tuyo'));
$COP = opg_objetos_visor(261, false, array(array('id_objeto' => 9001, 'objeto_id' => 'KAT001-261-3', 'custom' => 1, 'fecha_creacion' => '2026-11-01 00:00:00')),
    null, array(fila()));
$v = vista($e1, $COP);
p('E-1 copia fabricada antes: marca y aviso (D-7 A)', array($v['marcas'], textos_lineas(array('lineas' => array())), $v['avisos'][0]['texto']),
    array(array('copia'), array(), 'Tu copia KAT001-261-3 conserva los valores con los que se fabricó. Este cambio no la modifica.'));
$COP2 = opg_objetos_visor(261, false, array(array('id_objeto' => 9002, 'objeto_id' => 'KAT001-261-4', 'custom' => 1, 'fecha_creacion' => '2026-12-20 00:00:00')),
    null, array(fila()));
p('E-1 copia fabricada después: aviso distinto', vista($e1, $COP2)['avisos'][0]['texto'], 'Tu copia ya se fabricó con estos valores.');
p('E-1 copia sin fecha usa el aviso general', vista($e1, opg_objetos_visor(261, false, array(array('id_objeto' => 9003, 'objeto_id' => 'KAT001-261-5', 'custom' => 1)), null, array(fila())))['avisos'][0]['clave'], 'copia_conserva');
p('E-1 N-1 no: dueño de una copia no ve entradas ocultas (la excepción es solo con el id exacto)', vista(editar(array('dano' => 'x'), 101, array('invisible' => 1, 'categoria' => 'Armas')), $COP) === null, false);

// ── E-2. Tier de 3 a 4 en un objeto no exclusivo ─────────────────────────────────────────────────
$e2 = reg(fila(array('objeto_id' => 'BOT010', 'tier' => 3)), fila(array('objeto_id' => 'BOT010', 'tier' => 4)));
foreach ($todos as $quien => $visor) {
    $v = vista($e2, $visor);
    p("E-2 {$quien}: tier visible (D-6 A)", array(campos_de($v), fila_de($v, 'tier')['antes'], fila_de($v, 'tier')['despues']), array(array('tier'), '3', '4'));
    p("E-2 {$quien}: deja de venderse y sigue intercambiable", textos_lineas($v), array('Deja de venderse en la tienda.'));
}

// ── E-3. Solo entra en el mercado negro (antes solo con acceso; ahora público, U-2 C) ─────────────
$e3 = editar(array('negro' => 1, 'negro_berries' => 250000));
foreach ($todos as $quien => $visor) {
    $v = vista($e3, $visor);
    p("E-3 {$quien}: hay entrada (U-2 C)", $v !== null, true);
    p("E-3 {$quien}: filas negro y precio", campos_de($v), array('negro', 'negro_berries'));
    p("E-3 {$quien}: valores", array(fila_de($v, 'negro_berries')['antes'], fila_de($v, 'negro_berries')['despues']), array('9999999', '250000'));
    p("E-3 {$quien}: línea Entra en el mercado negro", textos_lineas($v), array('Entra en el mercado negro.'));
    p("E-3 {$quien}: etiqueta de grupo", $v['grupos'], array('mercado_negro'));
}

// ── E-4. Mismo guardado que E-3 y además sube el daño ────────────────────────────────────────────
$e4 = editar(array('negro' => 1, 'negro_berries' => 250000, 'dano' => '20'));
foreach ($todos as $quien => $visor) {
    p("E-4 {$quien}: entrada completa para todos", campos_de(vista($e4, $visor)), array('dano', 'negro', 'negro_berries'));
}

// ── E-5. Receta que pasa a exclusiva: crafteo_usuarios vacío a 352 ───────────────────────────────
$e5 = editar(array('crafteo_usuarios' => '352', 'oficio' => 'Herrero', 'nivel' => 2), 100, array('oficio' => 'Herrero', 'nivel' => 2));
$e5 = reg(fila(array('oficio' => 'Herrero', 'nivel' => 2)), fila(array('oficio' => 'Herrero', 'nivel' => 2, 'crafteo_usuarios' => '352')));
foreach ($todos as $quien => $visor) {
    $v = vista($e5, $visor);
    $f = fila_de($v, 'crafteo_usuarios');
    p("E-5 {$quien}: la vista lleva los UID de antes y después (D-9 B)", array($f['uids_antes'], $f['uids_despues']), array(array(), array('352')));
    p("E-5 {$quien}: sin texto crudo de UID", array($f['antes'], $f['despues']), array('', ''));
    p("E-5 {$quien}: ya no se fabrica libremente", textos_lineas($v), array('Ya no se puede fabricar libremente.'));
}
$u352 = opg_objetos_visor(352, false);
p('E-5 usuario 352: línea personal', textos_lineas(vista($e5, $u352)), array('Ya no se puede fabricar libremente.', 'Ahora puedes fabricar este objeto.'));
p('E-5 usuario 352: la línea personal va marcada', array_column(vista($e5, $u352)['lineas'], 'personal'), array(false, true));
$e5b = reg(fila(array('oficio' => 'Herrero', 'crafteo_usuarios' => '352')), fila(array('oficio' => 'Herrero', 'crafteo_usuarios' => '352,1044')));
p('E-5b entre dos listas: todos ven los UID y 1044 ve su línea', array(
    campos_de(vista($e5b, $VIS)), fila_de(vista($e5b, $VIS), 'crafteo_usuarios')['uids_despues'],
    textos_lineas(vista($e5b, opg_objetos_visor(1044, false))), textos_lineas(vista($e5b, $VIS))),
    array(array('crafteo_usuarios'), array('352', '1044'), array('Ahora puedes fabricar este objeto.'), array()));
$e5c = reg(fila(array('oficio' => 'Herrero', 'crafteo_usuarios' => '352, 1044')), fila(array('oficio' => 'Herrero', 'crafteo_usuarios' => '1044')));
p('E-5c sale el 352', textos_lineas(vista($e5c, $u352)), array('Ya no puedes fabricar este objeto.'));
p('E-5c "35" no es 352 (comparación exacta)', textos_lineas(vista($e5c, opg_objetos_visor(35, false))), array());
$e5d = reg(fila(array('oficio' => 'Herrero', 'crafteo_usuarios' => '352')), fila(array('oficio' => 'Herrero', 'crafteo_usuarios' => '')));
p('E-5d la receta se abre', textos_lineas(vista($e5d, $VIS)), array('Ahora puede fabricarlo cualquier personaje con el oficio indicado.'));
p('E-5 búsqueda no encuentra UID', opg_objetos_hist_coincide(vista($e5, $VIS), '352'), false);

// ── E-6. Objeto invisible de evento, editado tres veces y publicado (U-1 C: todo público) ────────
$ev = array('objeto_id' => 'EVT020', 'invisible' => 1, 'exclusivo' => 1, 'nombre' => 'Reliquia');
for ($i = 1; $i <= 3; $i++) {
    $e = reg(fila($ev + array('efecto' => 'e' . ($i - 1))), fila($ev + array('efecto' => 'e' . $i)), 200 + $i);
    foreach ($todos as $quien => $visor) {
        $v = vista($e, $visor);
        p("E-6 edición {$i} {$quien}: público aunque sea invisible", array($v !== null ? $v['tipo'] : null,$v !== null ? campos_de($v) : null), array('actualizacion', array('efecto')));
    }
    p("E-6 edición {$i} staff: no es Solo staff", vista($e, $STA)['solo_staff'], false);
}
$e6p = reg(fila($ev), fila(array_merge($ev, array('invisible' => 0))), 204);
p('E-6 publicación: accion publicado', $e6p['accion'], 'publicado');
foreach ($todos as $quien => $visor) {
    $v = vista($e6p, $visor);
    p("E-6 publicación {$quien}: fila Aparece en el catálogo", array($v['tipo'], campos_de($v), fila_de($v, 'invisible')['despues']), array('actualizacion', array('invisible'), '0'));
}

// ── E-7 y E-8. Invisibles fabricables o a la venta (U-1 C: igual que con la opción B) ────────────
$e7 = reg(fila(array('invisible' => 1, 'oficio' => 'Herrero', 'tiempo_creacion' => 3600)), fila(array('invisible' => 1, 'oficio' => 'Herrero', 'tiempo_creacion' => 7200)));
p('E-7 visitante: Cambio en la fabricación', array(campos_de(vista($e7, $VIS)), vista($e7, $VIS)['grupos']), array(array('tiempo_creacion'), array('fabricacion')));
$e8 = reg(fila(array('invisible' => 1, 'berries' => 800, 'tier' => 1)), fila(array('invisible' => 1, 'berries' => 600, 'tier' => 1)));
p('E-8 visitante: Cambio de precio', array(campos_de(vista($e8, $VIS)), fila_de(vista($e8, $VIS), 'berries')['despues']), array(array('berries'), '600'));

// ── E-9. Renombre ───────────────────────────────────────────────────────────────────────────────
$e9 = reg(fila(), fila(array('objeto_id' => 'KATF001')), 109);
p('E-9 acción', $e9['accion'], 'renombrado');
foreach ($todos as $quien => $visor) {
    $v = vista($e9, $visor);
    p("E-9 {$quien}: tipo, cabecera y alias", array($v['tipo'], $v['cabecera']['objeto_id'], $v['alias'], campos_de($v)), array('renombrado', 'KATF001', array('KAT001', 'KATF001'), array('objeto_id')));
    p("E-9 {$quien}: se encuentra por id viejo y nuevo", array(opg_objetos_hist_coincide($v, 'kat001'), opg_objetos_hist_coincide($v, 'KATF001')), array(true, true));
}
$p9 = opg_objetos_visor(261, false, array(array('id_objeto' => 9001, 'objeto_id' => 'KAT001-261-3', 'custom' => 1, 'fecha_creacion' => '2026-01-01 00:00:00')),
    opg_objetos_alias_construir(array(array('id' => 109, 'tiempo' => '2026-12-05 10:32:00', 'log' => opg_objetos_cambio_serializar(opg_objetos_cambio_construir(fila(), fila(array('objeto_id' => 'KATF001')), array('autor' => 'Gretta')))))),
    array(fila(array('objeto_id' => 'KATF001'))));
p('E-9 la copia del prefijo viejo cuenta como copia de KATF001', array(vista($e9, $p9)['marcas'], count(vista($e9, $p9)['avisos'])), array(array('copia'), 1));
p('E-9 poseedor tras el renombre: Lo tienes en antes y después', array(vista($e9, $DUE)['marcas'], vista($e1, $DUE)['marcas']), array(array('tuyo'), array('tuyo')));

// ── E-10. Staff edita una copia de jugador (U-4 y D-2 B: público) ────────────────────────────────
$e10 = reg(fila(array('id' => 9010, 'custom' => 1, 'objeto_id' => 'ROPA004-261-4', 'bloqueo' => '10')), fila(array('id' => 9010, 'custom' => 1, 'objeto_id' => 'ROPA004-261-4', 'bloqueo' => '5')), 110);
foreach ($todos as $quien => $visor) {
    $v = vista($e10, $visor);
    p("E-10 {$quien}: la copia es pública", array($v['tipo'], campos_de($v), $v['solo_staff']), array('actualizacion', array('bloqueo'), false));
}
$dcopia = opg_objetos_visor(261, false, array(array('id_objeto' => 9010, 'objeto_id' => 'ROPA004-261-4', 'custom' => 1, 'fecha_creacion' => '2026-01-01')), null, array());
p('E-10 dueño de la copia: Cambio del staff en tu objeto', vista($e10, $dcopia)['marcas'], array('cambio_staff'));
p('E-10 visitante y usuario sin marcas', array(vista($e10, $VIS)['marcas'], vista($e10, $USU)['marcas']), array(array(), array()));

// ── E-11. Solo cambian fusion_tipo y engastes: solo staff ────────────────────────────────────────
$e11 = editar(array('fusion_tipo' => 'Rayo', 'engastes' => 2));
p('E-11 visitante: nada', vista($e11, $VIS), null);
p('E-11 usuario: nada', vista($e11, $USU), null);
p('E-11 dueño: nada', vista($e11, $DUE), null);
$v = vista($e11, $STA);
p('E-11 staff: entrada Solo staff con motivo', array(campos_de($v), $v['solo_staff'], $v['motivo_staff'], $v['grupos']), array(array('fusion_tipo', 'engastes'), true, 'campos reservados', array('reservado')));
$e11b = editar(array('fusion_tipo' => 'Rayo', 'dano' => '99'));
p('E-11b mezcla: el visitante ve el daño y no la fusión', campos_de(vista($e11b, $VIS)), array('dano'));
p('E-11b mezcla: el staff ve ambos y no es Solo staff', array(campos_de(vista($e11b, $STA)), vista($e11b, $STA)['solo_staff']), array(array('dano', 'fusion_tipo'), false));
$pol_todos = $pol;
$pol_todos['reservados'] = 'todos';
p('E-11 con la política "reservados = todos" (valor alternativo) los ve cualquiera', campos_de(opg_objetos_hist_vista($e11, $VIS, array(), $pol_todos)), array('fusion_tipo', 'engastes'));

// ── E-12. comerciable de 0 a 1 ───────────────────────────────────────────────────────────────────
$e12 = editar(array('comerciable' => 1));
foreach ($todos as $quien => $visor) {
    $v = vista($e12, $visor);
    p("E-12 {$quien}: fila y línea", array(campos_de($v), fila_de($v, 'comerciable')['despues'], textos_lineas($v)), array(array('comerciable'), '1', array('Ya no se puede intercambiar.')));
}

// ── E-13. Creación única de personaje, invisible (U-1 C: público) ────────────────────────────────
$e13 = reg(fila(array('objeto_id' => '352MI001', 'invisible' => 1, 'crafteo_usuarios' => '352', 'dano' => '5')), fila(array('objeto_id' => '352MI001', 'invisible' => 1, 'crafteo_usuarios' => '352', 'dano' => '9')), 113);
foreach ($todos as $quien => $visor) {
    $v = vista($e13, $visor);
    p("E-13 {$quien}: público", array($v['tipo'], campos_de($v), $v['solo_staff']), array('actualizacion', array('dano'), false));
}
p('E-13 usuario 352 con el objeto: Lo tienes', vista($e13, opg_objetos_visor(352, false, array(array('id_objeto' => 5123, 'objeto_id' => '352MI001', 'custom' => 0))))['marcas'], array('tuyo'));

// ── E-14. Guardar sin cambios: no hay registro ───────────────────────────────────────────────────
p('E-14 sin cambios no genera payload', opg_objetos_cambio_construir(fila(), fila(), array('autor' => 'G')), null);
$vacio = opg_objetos_interpretar_log(opg_objetos_cambio_serializar(opg_objetos_cambio_construir(fila(), fila(), array('autor' => 'G', 'estado' => 'sin_cambios'), true)), 'G');
p('E-14 estado sin_cambios: ninguna vista', array(vista($vacio, $VIS), vista($vacio, $STA)), array(null, null));

// ── E-15. Registro antiguo de una copia (D-12 A: público) ────────────────────────────────────────
$a15 = opg_objetos_interpretar_log('Objeto KAT001-261-4 (modificado por Xavi): nombre=Katana, categoria=Armas, subcategoria=Armas de Filo.', 'Xavi');
$a15['audit_id'] = 15;
$a15['tiempo'] = '2024-03-14 12:00:00';
$res15 = opg_objetos_resolver_antiguo($a15, opg_objetos_alias_construir(array()), array(array('id' => 9020, 'objeto_id' => 'KAT001-261-4', 'custom' => 1)));
foreach ($todos as $quien => $visor) {
    $v = vista($a15, $visor, array('resolucion' => $res15));
    p("E-15 {$quien}: antiguo público aunque sea una copia", array($v['tipo'], $v['formato'], $v['solo_staff'], $v['filas'], $v['lineas']), array('antiguo_actualizacion', 'legacy', false, array(), array()));
    p("E-15 {$quien}: estado tras el cambio", $v['estado_tras'], array('nombre' => 'Katana', 'categoria' => 'Armas', 'subcategoria' => 'Armas de Filo'));
}
// Antiguo sin objeto actual: sigue siendo público.
$sinobj = opg_objetos_resolver_antiguo($a15, opg_objetos_alias_construir(array()), array());
p('antiguo sin objeto actual: público', vista($a15, $VIS, array('resolucion' => $sinobj)) !== null, true);
// Sin excepción de dueño: la marca solo sale por pertenencia resuelta, no hay variante oculta.
$res_due = opg_objetos_resolver_antiguo($a15, opg_objetos_alias_construir(array()), array(array('id' => 5123, 'objeto_id' => 'KAT001-261-4', 'custom' => 0)));
p('antiguo: pertenencia por id resuelto, sin tuyo_oculto', array(vista($a15, $DUE, array('resolucion' => $res_due))['marcas'], vista($a15, $DUE)['marcas']), array(array('tuyo'), array()));
// Antiguo de crear, con valores iniciales y sin imagen en la lista de valores.
$crear = opg_objetos_interpretar_log("Nuevo objeto creado de objeto ID KAT009 (Gretta).\nEl nuevo objeto posee:\noid=KAT009,\nnombre=Katana,\ncategoria=Armas,\ndano=14,\nberries=5000,\ncantidadMaxima=1,\nimagen=https://e.test/k.png,\ndescripcion=Una espada.", 'Gretta');
$crear['audit_id'] = 16;
$vc = vista($crear, $VIS);
p('antiguo alta: tipo, valores y cabecera', array($vc['tipo'], $vc['valores']['dano'], $vc['cabecera']['nombre'], isset($vc['valores']['imagen'])), array('antiguo_alta', '14', 'Katana', false));
// Retirada antigua: dudosa, solo staff.
$ret = opg_objetos_interpretar_log('Remover técnica ID KAT001 (Katana). Nuevo ID de la técnica: BORRKAT001. Tipo: borrada.', 'Gretta');
p('retirada antigua dudosa: nadie salvo el staff', array(vista($ret, $VIS), vista($ret, $DUE), vista($ret, $STA)['solo_staff'], vista($ret, $STA)['motivo_staff']),
    array(null, null, true, 'retirada antigua sin confirmar'));

// ── Instantánea frente a estado actual; transiciones ─────────────────────────────────────────────
// El registro se evalúa con su instantánea: el objeto "hoy" no existe para la vista.
p('la vista se pinta con el registro (cabecera)', vista($e1, $VIS)['cabecera'], array('objeto_id' => 'KAT001', 'nombre' => 'Katana Kiku', 'categoria' => 'Armas', 'subcategoria' => '', 'tier' => '2', 'imagen' => ''));
// Retirada: público antes, no público después.
$ret_n = reg(fila(), fila(array('objeto_id' => 'BORRKAT001', 'categoria' => 'borrada')), 120);
p('retirada: acción', $ret_n['accion'], 'retirada');
foreach ($todos as $quien => $visor) {
    $v = vista($ret_n, $visor);
    p("retirada {$quien}: Retirado con la cabecera del antes", array($v['tipo'], $v['cabecera']['objeto_id'], $v['cabecera']['nombre'], $v['cabecera']['categoria'], $v['alias']), array('retirada', 'KAT001', 'Katana Kiku', 'Armas', array('KAT001')));
}
p('retirada: no cuenta lo que ya no existe', opg_objetos_hist_es_publico(opg_objetos_instantanea(fila(array('categoria' => 'borrada'))), 'BORRKAT001'), false);
p('un id BORR sin categoría borrada sigue siendo público', opg_objetos_hist_es_publico(opg_objetos_instantanea(fila()), 'BORRACHO01'), true);
// Deja de estar en el catálogo: pasa de público a no público sin ser una retirada (aquí por la política alternativa
// que excluye CFF010; con la política elegida solo la retirada deja de ser pública).
$pol_cff = $pol;
$pol_cff['excluir_cff010'] = 'si';
$deja = reg(fila(array('objeto_id' => 'CFF020', 'nombre' => 'Viejo', 'tier' => 2)), fila(array('objeto_id' => 'CFF010X', 'nombre' => 'NOMBRENUEVO', 'tier' => 3, 'dano' => 'VALORNUEVO')), 121);
p('deja: es un renombre', $deja['accion'], 'renombrado');
p('deja: con la política elegida es una entrada normal', vista($deja, $VIS)['tipo'], 'renombrado');
$vv = opg_objetos_hist_vista($deja, $VIS, array(), $pol_cff);
p('deja: visitante ve Deja de estar en el catálogo con el antes y sin valores nuevos', array($vv['tipo'], $vv['filas'], $vv['lineas'], $vv['cabecera']['nombre'], $vv['cabecera']['tier'], $vv['cabecera']['objeto_id']), array('deja_catalogo', array(), array(), 'Viejo', '2', 'CFF020'));
$json = json_encode($vv);
p('deja: no filtra valores nuevos', array(strpos($json, 'NOMBRENUEVO'), strpos($json, 'VALORNUEVO'), strpos($json, 'CFF010X')), array(false, false, false));
p('deja: usuario igual que visitante', opg_objetos_hist_vista($deja, $USU, array(), $pol_cff)['tipo'], 'deja_catalogo');
$vo = opg_objetos_hist_vista($deja, $DUE, array(), $pol_cff);
p('deja: el dueño exacto ve el cambio completo con Lo tienes · no aparece', array($vo['tipo'], campos_de($vo) !== array(), $vo['marcas']), array('renombrado', true, array('tuyo_oculto')));
$vs = opg_objetos_hist_vista($deja, $STA, array(), $pol_cff);
p('deja: el staff ve el cambio completo como Solo staff', array($vs['tipo'], $vs['solo_staff'], $vs['motivo_staff']), array('renombrado', true, 'objeto fuera del catálogo'));
// No público a público: "Nuevo en el catálogo" sin revelar cambios previos.
$oculto_antes = fila(array('objeto_id' => 'BORRA9', 'categoria' => 'borrada', 'nombre' => 'Antiguo', 'dano' => 'CENTINELAANTES'));
$vuelve = reg($oculto_antes, fila(array('objeto_id' => 'BORRA9', 'nombre' => 'Vuelve', 'dano' => '7')), 122);
$vn = vista($vuelve, $VIS);
p('nuevo: tipo, valores sin antes y cabecera del después', array($vn['tipo'], fila_de($vn, 'dano')['antes'], fila_de($vn, 'dano')['despues'], $vn['cabecera']['nombre'], $vn['lineas']), array('nuevo_catalogo', null, '7', 'Vuelve', array()));
p('nuevo: no revela los valores previos', strpos(json_encode($vn), 'CENTINELAANTES'), false);
p('nuevo: el staff ve el cambio con antes y ahora', fila_de(vista($vuelve, $STA), 'dano')['antes'], 'CENTINELAANTES');
// Escenario "publicar, ocultar, editar" con nombre centinela: una entrada que fue pública sigue siéndolo, la oculta no se filtra.
$oc = reg(fila(array('objeto_id' => 'BORRA9', 'categoria' => 'borrada')), fila(array('objeto_id' => 'BORRA9', 'categoria' => 'borrada', 'nombre' => 'NOMBRECENTINELA', 'imagen' => 'IMGCENTINELA')), 123);
p('editar oculto: visitante y usuario no tienen entrada', array(vista($oc, $VIS), vista($oc, $USU)), array(null, null));
p('editar oculto: el staff sí, como Solo staff', array(vista($oc, $STA)['solo_staff'], vista($oc, $STA)['motivo_staff']), array(true, 'objeto fuera del catálogo'));
p('entrada pública anterior sigue pública y no revela lo posterior', array(vista($e1, $VIS) !== null, strpos(json_encode(vista($e1, $VIS)), 'NOMBRECENTINELA')), array(true, false));

// ── Alta ─────────────────────────────────────────────────────────────────────────────────────────
$alta = reg(null, fila(array('objeto_id' => 'KAT014', 'nombre' => 'Katana Shirasagi', 'tier' => 2, 'berries' => 6000, 'dano' => '14', 'crafteo_usuarios' => '352, 1044')), 130);
foreach ($todos as $quien => $visor) {
    $v = vista($alta, $visor);
    p("alta {$quien}: valores iniciales, sin Antes y sin líneas derivadas", array($v['tipo'], fila_de($v, 'dano')['antes'], fila_de($v, 'dano')['despues'], $v['lineas']), array('alta', null, '14', array()));
    p("alta {$quien}: no lista campos vacíos", fila_de($v, 'bloqueo'), null);
}
p('alta: UID de crafteo como lista', fila_de(vista($alta, $VIS), 'crafteo_usuarios')['uids_despues'], array('352', '1044'));
p('alta: reservados solo para el staff', array(fila_de(vista($alta, $VIS), 'engastes'), fila_de(vista($alta, $STA), 'engastes')['despues']), array(null, '0'));
$alta_f = reg(null, fila(array('objeto_id' => 'KAT015', 'fusion_tipo' => 'Rayo')), 131);
p('alta con fusion_tipo: staff lo ve, visitante no', array(fila_de(vista($alta_f, $VIS), 'fusion_tipo'), fila_de(vista($alta_f, $STA), 'fusion_tipo')['despues']), array(null, 'Rayo'));

// ── Imágenes, campos y no fuga ───────────────────────────────────────────────────────────────────
$img = editar(array('imagen' => 'https://e.test/IMGSECRETA.png', 'dano' => '1'));
$v = vista($img, $VIS);
p('imagen: fila sin valor ("Imagen actualizada")', array(fila_de($v, 'imagen')['sin_valor'], fila_de($v, 'imagen')['antes'], fila_de($v, 'imagen')['despues']), array(true, '', ''));
p('imagen: la URL no sale en las filas ni en la búsqueda', array(strpos(json_encode($v['filas']), 'IMGSECRETA'), opg_objetos_hist_coincide($v, 'IMGSECRETA')), array(false, false));
$solo_img = editar(array('imagen' => 'https://e.test/otra.png'));
p('solo imagen: entrada con la fila', campos_de(vista($solo_img, $VIS)), array('imagen'));

// Campos desconocidos (modelo manipulado): solo staff, etiqueta aparte.
$raro = editar(array('dano' => '1'));
$raro['cambios'][] = array('campo' => 'receta_secreta', 'antes' => 'a', 'despues' => 'RECETACENTINELA');
p('campo desconocido: visitante no lo ve', strpos(json_encode(vista($raro, $VIS)), 'RECETACENTINELA'), false);
$fr = fila_de(vista($raro, $STA), 'receta_secreta');
p('campo desconocido: el staff lo ve como Campo no reconocido', array($fr['etiqueta'], $fr['clase']), array('Campo no reconocido', 'desconocida'));
$solo_raro = editar(array('dano' => '1'));
$solo_raro['cambios'] = array(array('campo' => 'receta_secreta', 'antes' => 'a', 'despues' => 'b'));
p('solo campo desconocido: visitante null, staff Solo staff', array(vista($solo_raro, $VIS), vista($solo_raro, $STA)['solo_staff']), array(null, true));

// Centinelas de no fuga sobre la vista completa.
$cent = reg(fila(array('crafteo_usuarios' => '', 'razon' => 'x')), fila(array('crafteo_usuarios' => 'UIDCENTINELA352,1044', 'fusion_tipo' => 'FUSIONCENTINELA', 'engastes' => 9, 'dano' => '3')), 140);
$vj = json_encode(vista($cent, $VIS));
p('no fuga: ni fusión ni engastes en la vista pública', array(strpos($vj, 'FUSIONCENTINELA'), strpos($vj, '"engastes"')), array(false, false));
p('vista: sin el payload original', array(array_key_exists('cambios', vista($cent, $VIS)), array_key_exists('vis_antes', vista($cent, $VIS)), array_key_exists('vis_despues', vista($cent, $VIS)),
    array_key_exists('razon', vista($cent, $STA)), array_key_exists('staff', vista($cent, $STA)), array_key_exists('despues', vista($cent, $STA))), array(false, false, false, false, false, false));
p('vista: el autor es el de la columna', vista($e1, $VIS)['autor'], 'Gretta');

// ── Estados, autor inconsistente, null por visor ─────────────────────────────────────────────────
foreach (array('pendiente', 'fallido', 'sin_cambios') as $estado) {
    $m = $e1;
    $m['estado'] = $estado;
    p("estado {$estado}: ninguna vista", array(vista($m, $VIS), vista($m, $STA)), array(null, null));
}
$falso = $e1;
$falso['autor_consistente'] = false;
p('autor inconsistente: solo staff con motivo', array(vista($falso, $VIS), vista($falso, $DUE), vista($falso, $STA)['solo_staff'], vista($falso, $STA)['motivo_staff']),
    array(null, null, true, 'registro con autor inconsistente'));
p('entradas basura: null sin avisos', array(opg_objetos_hist_vista(null, $VIS), opg_objetos_hist_vista(array(), $VIS), opg_objetos_hist_vista($e1, null) !== null), array(null, null, true));

// ── Líneas con todos los casos ───────────────────────────────────────────────────────────────────
$l1 = reg(fila(array('exclusivo' => 1)), fila(array('exclusivo' => 0)));
p('línea: ahora se vende en la tienda', textos_lineas(vista($l1, $VIS)), array('Ahora se vende en la tienda.'));
$l2 = reg(fila(array('comerciable' => 1)), fila(array('comerciable' => 0)));
p('línea: ahora se puede intercambiar', textos_lineas(vista($l2, $VIS)), array('Ahora se puede intercambiar.'));
$l3 = reg(fila(array('negro' => 1)), fila(array('negro' => 0)));
p('línea: sale del mercado negro', textos_lineas(vista($l3, $VIS)), array('Sale del mercado negro.'));
$l4 = reg(fila(array('tier' => 6, 'negro' => 1)), fila(array('tier' => 5, 'negro' => 1)));
p('línea: tier 6 a 5 entra en el mercado negro e intercambiable', claves_lineas(vista($l4, $VIS)), array('intercambio', 'mercado_negro'));

// ── Búsqueda ─────────────────────────────────────────────────────────────────────────────────────
$vb = vista($e1, $VIS);
p('búsqueda: nombre, id, etiqueta y valor', array(opg_objetos_hist_coincide($vb, 'katana'), opg_objetos_hist_coincide($vb, 'kat001'), opg_objetos_hist_coincide($vb, 'valor en berries'), opg_objetos_hist_coincide($vb, '14+[FUEx1]')), array(true, true, true, true));
p('búsqueda: lo que no está no coincide y vacío coincide', array(opg_objetos_hist_coincide($vb, 'zzz'), opg_objetos_hist_coincide($vb, '')), array(false, true));
p('búsqueda: nunca en campos filtrados', opg_objetos_hist_coincide(vista($cent, $VIS), 'FUSIONCENTINELA'), false);
p('búsqueda: texto antiguo', opg_objetos_hist_coincide(vista($crear, $VIS), 'una espada'), true);
p('búsqueda: sin imagen', opg_objetos_hist_coincide(vista($crear, $VIS), 'e.test'), false);

echo $fallos === 0 ? "OK visibilidad ({$total} comprobaciones)\n" : "{$fallos} fallo(s) de {$total}\n";
exit($fallos === 0 ? 0 : 1);
