<?php
// Comprobacion estatica (#51): tarjeta del historial en el catalogo, ancla #ID y enlace desde tecnicas.
$base = __DIR__ . '/../../templates/One_Piece_Gaiden_Templates/';
$fallos = [];
$comprobar = function ($condicion, $mensaje) use (&$fallos) { if (!$condicion) { $fallos[] = $mensaje; } };

$obj = file_get_contents($base . 'op_objetos.html');
$tec = file_get_contents($base . 'op_historial_tecnicas.html');

// Catálogo unificado (#57): sustituye la tarjeta .ht-cta; la cabecera enlaza al historial y el script resuelve el ancla #ID.
$comprobar(strpos($obj, 'href="/op/historial_objetos.php"') !== false, 'op_objetos: falta el enlace al historial');
$comprobar(strpos($obj, 'Historial de objetos') !== false, 'op_objetos: falta el titulo del enlace');
$comprobar(strpos($obj, 'ht-cta') === false, 'op_objetos: la tarjeta .ht-cta debe haber desaparecido');
$comprobar(strpos($obj, 'oc-objeto--destacado') !== false, 'op_objetos: falta .oc-objeto--destacado');
$comprobar(strpos($obj, 'location.hash') !== false, 'op_objetos: falta el script del ancla');
$comprobar(strpos($obj, 'headerinclude}') < strpos($obj, '<style>'), 'op_objetos: el <style> va despues de headerinclude');

// Sin "$" en el script (la interpolacion {$..} de MyBB lo rompe): solo se comprueba el script.
$i = strpos($obj, '<script>');
$comprobar($i !== false && strpos(substr($obj, $i, strpos($obj, '</script>') - $i), '$') === false, 'op_objetos: hay "$" en el script');

$comprobar(strpos($tec, 'ct-btn ct-btn--secundario" href="/op/historial_objetos.php"') !== false && strpos($tec, 'fa-boxes-stacked') !== false, 'historial_tecnicas: falta el enlace');
$comprobar(strpos($obj, "\xE2\x80\x94") === false, 'op_objetos: raya larga');

if ($fallos) { echo "FALLO\n- " . implode("\n- ", $fallos) . "\n"; exit(1); }
echo "OK enlaces del historial de objetos\n";
