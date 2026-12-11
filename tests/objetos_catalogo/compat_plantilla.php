<?php
/**
 * Compatibilidad hacia atrás de la #64 (215 sección 12.5): el PHP nuevo se publica antes que la plantilla de la #65, así
 * que la plantilla `op_objetos` que hay publicada (copia congelada en plantilla_publicada_antes_65.html, la de `main`
 * antes de la #65) tiene que pintarse con las variables nuevas sin variables sin definir ni avisos de PHP, y la página
 * tiene que conservar el listado de iconos, el resumen y el formulario con sus valores.
 */
define('IN_MYBB', 1);
require __DIR__ . '/../../inc/plugins/lib/objetos_catalogo_vista.php';
require __DIR__ . '/harness_db_falso.php';

$fallos = 0;
$total = 0;
function t($nombre, $cond)
{
    global $fallos, $total;
    $total++;
    if (!$cond) {
        $fallos++;
        echo "FALLO {$nombre}\n";
    }
}
set_error_handler(function ($n, $m) {
    echo "AVISO PHP (variable sin definir o similar): {$m}\n";
    exit(1);
});

$plantilla = __DIR__ . '/plantilla_publicada_antes_65.html';
$crudo = file_get_contents($plantilla);
preg_match_all('/\{\$(oc_[a-z_]+)\}/', $crudo, $m);
$usadas = array_unique($m[1]);
t('la plantilla vigente usa variables oc_', count($usadas) >= 15);

$db = new DbFalso();
$db->fichas = array(352 => 'Nami');
for ($i = 1; $i <= 30; $i++) {
    $db->catalogo[] = fila_cat(array('id' => (string) $i, 'objeto_id' => 'OBJ' . str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'nombre' => 'Objeto ' . $i,
        'categoria' => $i % 2 ? 'Armas' : 'Consumibles', 'subcategoria' => 'Sub', 'exclusivo' => $i % 3 ? '0' : '1'));
    $db->detalle[$i] = fila_det($i);
}
$db->inventario = array(array('objeto_id' => 'OBJ003', 'cantidad' => '1', 'id_objeto' => '3', 'custom' => '0', 'fecha_creacion' => '2024-01-01 00:00:00'));

$escenarios = array(
    'visitante' => array(array(), array('uid' => 0), true),
    'con filtros y origen' => array(array('categoria' => 'Armas', 'origen' => 'sin', 'orden' => 'nombre', 'pagina' => '4'), array('uid' => 0), true),
    'objeto abierto' => array(array('objeto' => 'OBJ010'), array('uid' => 0), true),
    'jugador' => array(array('alcance' => 'mios'), array('uid' => 77), true),
    'staff con objeto' => array(array('objeto' => 'OBJ010'), array('uid' => 5, 'es_staff' => true), true),
    'sin resultados' => array(array('rareza' => 'dorado'), array('uid' => 0), false),
    'valores raros' => array(array('categoria' => 'Inventada', 'pagina' => 'x'), array('uid' => 0), true),
);
foreach ($escenarios as $nombre => $e) {
    $r = opg_oc_construir($db, $e[0], $e[1]);
    t("{$nombre}: sin error de lectura", $r['error'] === false);
    foreach ($usadas as $v) {
        t("{$nombre}: la variable {$v} está definida y es texto", array_key_exists($v, $r['vars']) && is_string($r['vars'][$v]));
    }
    $pagina = evaluar_plantilla($plantilla, $r['vars']);
    t("{$nombre}: la página evaluada es la esperada (nada se interpreta)", $pagina === pagina_esperada($plantilla, $r['vars']));
    t("{$nombre}: sin variables sin sustituir", strpos($pagina, '{$oc_') === false);
    t("{$nombre}: el listado está en la página", strpos($pagina, $r['vars']['oc_listado']) !== false);
    t("{$nombre}: el listado lleva iconos (o el estado vacío)", $e[2] ? strpos($r['vars']['oc_listado'], 'class="oc-item"') !== false
        : strpos($r['vars']['oc_listado'], 'ct-sin-resultados') !== false);
    t("{$nombre}: el resumen está en la página", $r['vars']['oc_resumen'] !== '' && strpos($pagina, $r['vars']['oc_resumen']) !== false);
    t("{$nombre}: las variables retiradas van vacías", $r['vars']['oc_paginacion'] === '' && $r['vars']['oc_chips_origen'] === '');
}
$r = opg_oc_construir($db, array('origen' => 'unica'), array('uid' => 0));
t('el origen elegido se conserva en el formulario antiguo', $r['vars']['oc_origen_oculto'] === '<input type="hidden" name="origen" value="unica">');
t('oc_opciones_origen es nueva: la plantilla vigente no la usa', !in_array('oc_opciones_origen', $usadas, true) && is_string($r['vars']['oc_opciones_origen']));

if ($fallos > 0) {
    echo "FALLARON {$fallos} de {$total} comprobaciones\n";
    exit(1);
}
echo "OK compatibilidad con la plantilla vigente ({$total} comprobaciones)\n";
