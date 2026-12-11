<?php
/**
 * Plantilla compacta de la #65 (215 sección 12.4): la plantilla `op_objetos` evaluada como lo hace op/objetos.php con las
 * variables de opg_oc_construir no deja variables sin definir ni avisos, no lleva JavaScript propio ni `$` fuera de las
 * variables, enlaza los dos archivos estáticos y no menciona el mercado negro; y la hoja y el script cumplen las reglas
 * de estilo y seguridad del rediseño (solo oc-*, un @media por breakpoint al final, sin eval ni localStorage).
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

$raiz = __DIR__ . '/../..';
$plantilla = $raiz . '/templates/One_Piece_Gaiden_Templates/op_objetos.html';
$css_ruta = $raiz . '/jscripts/objetos_catalogo.css';
$js_ruta = $raiz . '/jscripts/objetos_catalogo.js';
$crudo = file_get_contents($plantilla);
$css = file_get_contents($css_ruta);
$js = file_get_contents($js_ruta);

// ── La plantilla ──
preg_match_all('/\{\$(oc_[a-z_]+)\}/', $crudo, $m);
$usadas = array_unique($m[1]);
t('la plantilla usa las variables oc_ del formulario y del listado', count($usadas) >= 14);
foreach (array('oc_chips_origen', 'oc_paginacion', 'oc_origen_oculto') as $retirada) {
    t("la plantilla ya no usa {$retirada}", !in_array($retirada, $usadas, true));
}
t('la plantilla usa oc_opciones_origen (el origen es un select)', in_array('oc_opciones_origen', $usadas, true));
$sin_variables = preg_replace('/\{\$(?:oc_[a-z_]+|headerinclude|header|footer|mybb->asset_url)\}/', '', $crudo);
t('ningún `$` fuera de las variables de la plantilla', strpos($sin_variables, '$') === false);
t('la plantilla no lleva JavaScript propio (solo enlaza el archivo)', !preg_match('#<script(?![^>]*\ssrc=)[^>]*>#i', $crudo));
t('la plantilla no lleva CSS en línea', stripos($crudo, '<style') === false);
t('enlaza la hoja con versión', preg_match('#<link rel="stylesheet" href="\{\$mybb->asset_url\}/jscripts/objetos_catalogo\.css\?v=[\w.-]+">#', $crudo) === 1);
t('enlaza el script con versión', preg_match('#<script src="\{\$mybb->asset_url\}/jscripts/objetos_catalogo\.js\?v=[\w.-]+" defer></script>#', $crudo) === 1);
foreach (array('plantilla' => $crudo, 'hoja' => $css, 'script' => $js) as $nombre => $texto) {
    t("{$nombre}: no menciona el mercado negro", stripos($texto, 'negro') === false);
    t("{$nombre}: no usa las clases del manejador global (item-outer, tooltip, tooltiptext)", !preg_match('/item-outer|tooltiptext|item-tooltip|[\s"\'.]tooltip\b/', $texto));
}
t('la plantilla no tiene paginación ni chips de origen', stripos($crudo, 'ct-paginacion') === false && stripos($crudo, 'ho-chip') === false);
foreach (array('q', 'categoria', 'origen', 'orden', 'subcategoria', 'tier_min', 'tier_max', 'rareza', 'via', 'oficio', 'comerciable') as $campo) {
    t("el formulario tiene el campo {$campo}", strpos($crudo, 'name="' . $campo . '"') !== false);
}
t('hay una sola etiqueta h1', substr_count($crudo, '<h1>') === 1);
t('los botones de historial llevan aria-label', substr_count($crudo, 'aria-label="Historial de') === 2);

// ── Evaluada con las variables reales ──
$db = new DbFalso();
$db->fichas = array(352 => 'Nami');
for ($i = 1; $i <= 30; $i++) {
    $db->catalogo[] = fila_cat(array('id' => (string) $i, 'objeto_id' => 'OBJ' . str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'nombre' => 'Objeto ' . $i,
        'categoria' => $i % 2 ? 'Armas' : 'Consumibles', 'subcategoria' => 'Sub', 'exclusivo' => $i % 3 ? '0' : '1'));
    $db->detalle[$i] = fila_det($i);
}
$db->inventario = array(array('objeto_id' => 'OBJ003', 'cantidad' => '1', 'id_objeto' => '3', 'custom' => '0', 'fecha_creacion' => '2024-01-01 00:00:00'));
$escenarios = array(
    'visitante' => array(array(), array('uid' => 0)),
    'con filtros' => array(array('categoria' => 'Armas', 'origen' => 'sin', 'orden' => 'nombre', 'rareza' => 'gris'), array('uid' => 0)),
    'objeto abierto' => array(array('objeto' => 'OBJ010'), array('uid' => 0)),
    'jugador' => array(array('alcance' => 'mios'), array('uid' => 77)),
    'staff con objeto' => array(array('objeto' => 'OBJ010'), array('uid' => 5, 'es_staff' => true)),
    'sin resultados' => array(array('rareza' => 'dorado'), array('uid' => 0)),
    'valores raros' => array(array('categoria' => 'Inventada', 'pagina' => 'x', 'q' => '"><script>'), array('uid' => 0)),
);
foreach ($escenarios as $nombre => $e) {
    $r = opg_oc_construir($db, $e[0], $e[1]);
    foreach ($usadas as $v) {
        t("{$nombre}: la variable {$v} está definida y es texto", array_key_exists($v, $r['vars']) && is_string($r['vars'][$v]));
    }
    $pagina = evaluar_plantilla($plantilla, $r['vars']);
    $esperada = pagina_esperada($plantilla, $r['vars']);
    t("{$nombre}: la página evaluada es la esperada (nada se interpreta)", $pagina === $esperada);
    t("{$nombre}: sin variables sin sustituir", strpos($pagina, '{$') === false);
    t("{$nombre}: el listado y el resumen están en la página", strpos($pagina, $r['vars']['oc_listado']) !== false && strpos($pagina, $r['vars']['oc_resumen']) !== false);
    t("{$nombre}: enlaza los dos archivos estáticos", strpos($pagina, 'https://foro.example/jscripts/objetos_catalogo.css?v=') !== false
        && strpos($pagina, 'https://foro.example/jscripts/objetos_catalogo.js?v=') !== false);
    t("{$nombre}: el select de origen lleva las opciones", strpos($pagina, '<select id="oc-origen" name="origen"><option value="">Todos</option>') !== false);
    t("{$nombre}: sin mercado negro en la página", stripos($pagina, 'mercado negro') === false);
    t("{$nombre}: el texto buscado no abre etiquetas", strpos($pagina, '"><script>') === false);
}
$r = opg_oc_construir($db, array('objeto' => 'OBJ010'), array('uid' => 0));
t('con objeto=ID la fila de ficha lleva "Cerrar ficha"', strpos($r['vars']['oc_listado'], 'oc-cierre-ficha') !== false && strpos($r['vars']['oc_listado'], 'Cerrar ficha') !== false);

// ── La hoja de estilo ──
t('la hoja no usa prefers-color-scheme', stripos($css, 'prefers-color-scheme') === false);
foreach (array(900, 700, 420) as $bp) {
    t("la hoja tiene un solo @media (max-width: {$bp}px)", substr_count($css, '@media (max-width: ' . $bp . 'px)') === 1);
}
t('la hoja tiene hover: none y prefers-reduced-motion', strpos($css, '@media (hover: none)') !== false && strpos($css, '@media (prefers-reduced-motion: reduce)') !== false);
$pos_media = strpos($css, '@media');
$resto = substr($css, $pos_media);
$sin_media = preg_replace('/@media[^{]*\{(?:[^{}]*\{[^{}]*\})*\s*\}/', '', $resto);
t('todos los @media van al final, sin reglas sueltas entre ellos', trim($sin_media) === '');
$sin_comentarios = preg_replace('#/\*.*?\*/#s', '', $css);
$lineas_hex = array();
foreach (explode("\n", $sin_comentarios) as $linea) {
    if (preg_match('/#[0-9a-fA-F]{3,8}\b/', preg_replace('/#fff\b/', '', $linea)) && strpos($linea, '--oc-rareza-') === false) {
        $lineas_hex[] = trim($linea);
    }
}
t('solo los colores de rareza llevan hex (y #fff)', !$lineas_hex);
if ($lineas_hex) {
    echo '  ' . implode("\n  ", array_slice($lineas_hex, 0, 5)) . "\n";
}
t('sin rgb() ni rgba() con color distinto del negro', !preg_match('/rgba?\(\s*(?!0\s*,\s*0\s*,\s*0)/', $sin_comentarios));
preg_match_all('/var\(\s*(--[a-z0-9-]+)/', $sin_comentarios, $vm);
$ajenas = array_filter(array_unique($vm[1]), function ($v) { return strpos($v, '--opg-') !== 0 && strpos($v, '--oc-') !== 0; });
t('solo variables --opg-* y --oc-*', !$ajenas);

// ── El script ──
t('el script no usa eval, Function ni localStorage', !preg_match('/\beval\s*\(|new\s+Function|localStorage|sessionStorage|document\.write/', $js));
t('el script no usa manejadores en línea', !preg_match('/\bon(click|load|error|mouseover)\s*=/i', $js));
t('el script pide la ficha por ?ficha= con el id interno', strpos($js, "'?ficha=' + encodeURIComponent(id)") !== false);
t('el script cubre Escape, aria-expanded, aria-controls y aria-busy', strpos($js, 'Escape') !== false && strpos($js, 'aria-expanded') !== false
    && strpos($js, 'aria-controls') !== false && strpos($js, 'aria-busy') !== false);
t('el script abre a los 250 ms', strpos($js, 'RETARDO_ABRIR = 250') !== false);
t('el script detecta el éxito por response.ok o .oc-panel__cabecera', strpos($js, 'r.ok || hayCabecera') !== false && strpos($js, 'p.oc-panel__error') !== false);
t('el script tiene "Reintentar" y un error propio', strpos($js, 'Reintentar') !== false && strpos($js, 'No se pudo cargar la ficha.') !== false);
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
if ($node !== '') {
    exec(escapeshellarg($node) . ' --check ' . escapeshellarg($js_ruta) . ' 2>&1', $salida, $codigo);
    t('node --check del script', $codigo === 0);
}

if ($fallos > 0) {
    echo "FALLARON {$fallos} de {$total} comprobaciones\n";
    exit(1);
}
echo "OK plantilla compacta, hoja y script ({$total} comprobaciones)\n";
