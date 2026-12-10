<?php
/**
 * Agrupación por día del historial de técnicas (#53): debe seguir la zona del foro (my_date), no date() de PHP.
 * Ejecuta las funciones de op/historial_tecnicas.php entre los marcadores <ct_fechas>.
 */
date_default_timezone_set('UTC');
if (!function_exists('my_date')) {
    function my_date($formato, $ts)
    {
        return date($formato, $ts + 8 * 3600); // el foro va 8 h por delante de PHP
    }
}
$fuente = file_get_contents(__DIR__ . '/../../op/historial_tecnicas.php');
if (!preg_match('/\/\/ <ct_fechas>(.*?)\/\/ <\/ct_fechas>/s', $fuente, $m)) {
    echo "FALLO: no se encontró el bloque <ct_fechas>\n";
    exit(1);
}
eval($m[1]);

$fallos = 0;
function p($nombre, $actual, $esperado)
{
    global $fallos;
    if ($actual !== $esperado) {
        $fallos++;
        echo "FALLO {$nombre}: " . var_export($actual, true) . ' != ' . var_export($esperado, true) . "\n";
    }
}

$ahora = strtotime('2026-12-10 20:00:00'); // 04:00 del 11 en el foro
p('día del foro: 20:30 UTC pasa al día siguiente', ct_dia_foro('2026-12-10 20:30:00'), '2026-12-11');
p('día del foro: 10:00 UTC sigue el mismo día', ct_dia_foro('2026-12-10 10:00:00'), '2026-12-10');
p('Hoy según el foro (aunque en PHP sea el día anterior)', ct_fecha_grupo('2026-12-10 17:00:00', $ahora), 'Hoy');
p('Ayer según el foro', ct_fecha_grupo('2026-12-10 10:00:00', $ahora), 'Ayer');
p('fecha completa según el foro', ct_fecha_grupo('2026-12-09 10:00:00', $ahora), '09/12/2026');
p('la etiqueta coincide con la fecha pintada', ct_fecha_grupo('2026-12-08 20:30:00', $ahora), my_date('d/m/Y', strtotime('2026-12-08 20:30:00')));
p('la página no agrupa con date()', preg_match("/(?<![_a-z])date\\('Y-m-d'/", $fuente), 0);

if ($fallos > 0) {
    echo "FALLOS: {$fallos}\n";
    exit(1);
}
echo "OK agrupacion_dias: 7 comprobaciones\n";
