<?php
// Comprobación estática (#58): objetos_unicos.php redirige al catálogo y el header ya no lo enlaza.
$raiz = dirname(__DIR__, 2);
$fallos = [];
$php = file_get_contents($raiz . '/op/objetos_unicos.php');
if (strpos($php, "header('Location: /op/objetos.php', true, 301)") === false) { $fallos[] = 'falta la cabecera 301 a /op/objetos.php'; }
if (stripos($php, 'global.php') !== false || stripos($php, 'IN_MYBB') !== false) { $fallos[] = 'no debe cargar global.php'; }
$hdr = file_get_contents($raiz . '/templates/One_Piece_Gaiden_Templates/header.html');
if (strpos($hdr, 'objetos_unicos') !== false) { $fallos[] = 'el header aún enlaza objetos_unicos'; }
if (strpos($hdr, '/op/objetos.php') === false) { $fallos[] = 'el header perdió la entrada Objetos'; }
if ($fallos) { echo "FALLO: " . implode('; ', $fallos) . "\n"; exit(1); }
echo "OK redireccion objetos_unicos\n";
