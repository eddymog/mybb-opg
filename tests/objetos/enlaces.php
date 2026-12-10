<?php
// Comprobacion estatica (#51): tarjeta del historial en el catalogo, ancla #ID y enlace desde tecnicas.
$base = __DIR__ . '/../../templates/One_Piece_Gaiden_Templates/';
$fallos = [];
$comprobar = function ($condicion, $mensaje) use (&$fallos) { if (!$condicion) { $fallos[] = $mensaje; } };

$obj = file_get_contents($base . 'op_objetos.html');
$tec = file_get_contents($base . 'op_historial_tecnicas.html');
$ref = file_get_contents($base . 'op_tecnicas.html');

$comprobar(strpos($obj, 'href="/op/historial_objetos.php"') !== false, 'op_objetos: falta el enlace al historial');
$comprobar(strpos($obj, 'Historial de objetos') !== false, 'op_objetos: falta el titulo de la tarjeta');
$comprobar((bool) preg_match('/<div id="objetos"[^>]*>\s*<a class="ht-cta"/', $obj), 'op_objetos: la tarjeta debe ser el primer hijo de #objetos');
$comprobar(strpos($obj, '.ho-objeto-destacado') !== false, 'op_objetos: falta .ho-objeto-destacado');
$comprobar(strpos($obj, 'location.hash') !== false, 'op_objetos: falta el script del ancla');
$comprobar(strpos($obj, 'class="item-outer" id="` + objeto.objeto_id') !== false, 'op_objetos: los objetos deben tener id igual a objeto_id');
$comprobar(strpos($obj, 'headerinclude}') < strpos($obj, '<style>'), 'op_objetos: el <style> va despues de headerinclude');

// El CSS de .ht-cta debe ser copia literal del de op_tecnicas.
preg_match('/\.ht-cta \{.*?(?=\n\s*<\/style>)/s', $ref, $r);
preg_match('/\.ht-cta \{.*?(?=\n\s*#objetos > \.ht-cta)/s', $obj, $o);
$comprobar(!empty($r[0]) && !empty($o[0]) && trim($r[0]) === trim($o[0]), 'op_objetos: el CSS de .ht-cta no es copia de op_tecnicas');

// Sin "$" en el script nuevo (la interpolacion {$..} de MyBB lo rompe).
$i = strpos($obj, 'function destacarObjetoDelAncla');
$comprobar($i !== false && strpos(substr($obj, $i), '$') === false, 'op_objetos: hay "$" en el script del ancla');

$comprobar(strpos($tec, 'ct-btn ct-btn--secundario" href="/op/historial_objetos.php"') !== false && strpos($tec, 'fa-boxes-stacked') !== false, 'historial_tecnicas: falta el enlace');
$comprobar(strpos($obj, "\xE2\x80\x94") === false, 'op_objetos: raya larga');

if ($fallos) { echo "FALLO\n- " . implode("\n- ", $fallos) . "\n"; exit(1); }
echo "OK enlaces del historial de objetos\n";
