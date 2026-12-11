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
// Desde la #65 el CSS y el script del catálogo son archivos estáticos (jscripts/objetos_catalogo.*): la plantilla los enlaza
// después de headerinclude y el ancla #ID se resuelve en el script.
$css = file_get_contents(__DIR__ . '/../../jscripts/objetos_catalogo.css');
$js = file_get_contents(__DIR__ . '/../../jscripts/objetos_catalogo.js');
$comprobar(strpos($css, 'oc-icono--destacado') !== false, 'op_objetos: falta .oc-icono--destacado en la hoja');
$comprobar(strpos($js, 'location.hash') !== false, 'op_objetos: falta el script del ancla');
$comprobar(strpos($obj, 'headerinclude}') < strpos($obj, 'objetos_catalogo.css'), 'op_objetos: la hoja va despues de headerinclude');
$comprobar(strpos($obj, 'objetos_catalogo.js') !== false, 'op_objetos: falta el enlace al script');

// Sin "$" en la plantilla fuera de las variables (la interpolacion {$..} de MyBB lo rompe) y sin script en linea.
$sin_variables = preg_replace('/\{\$[A-Za-z_>\'\[\]-]+\}/', '', $obj);
$comprobar(strpos($sin_variables, '$') === false, 'op_objetos: hay "$" fuera de las variables');
$comprobar(!preg_match('#<script(?![^>]*\ssrc=)#i', $obj), 'op_objetos: hay un script en linea');

$comprobar(strpos($tec, 'ct-btn ct-btn--secundario" href="/op/historial_objetos.php"') !== false && strpos($tec, 'fa-boxes-stacked') !== false, 'historial_tecnicas: falta el enlace');
$comprobar(strpos($obj, "\xE2\x80\x94") === false, 'op_objetos: raya larga');

if ($fallos) { echo "FALLO\n- " . implode("\n- ", $fallos) . "\n"; exit(1); }
echo "OK enlaces del historial de objetos\n";
