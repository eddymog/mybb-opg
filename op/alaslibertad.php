<?php
/**
 * Alas de la Libertad — tercera publicación del sistema de periódicos
 * (mismas tablas y editor que El Gaviotazo y la Prensa Rosa; ver inc/plugins/lib/periodico.php).
 */

define("IN_MYBB", 1);
define('THIS_SCRIPT', 'alaslibertad.php');

require_once "./../global.php";

require_once MYBB_ROOT . 'inc/plugins/lib/periodico.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$publicacion = 'alas_libertad';
$publicacion_nombre = opg_periodico_publicacion_nombre($publicacion);
$publicacion_clase = 'periodico-publicacion--alas-libertad';
$publicacion_ruta = opg_periodico_publicacion_ruta($publicacion);

$numero = $mybb->get_input('edicion', MyBB::INPUT_INT);
if (!$numero) { $numero = $mybb->get_input('numero', MyBB::INPUT_INT); }
$slug = $mybb->get_input('slug', MyBB::INPUT_STRING);
$edicion = opg_periodico_buscar_publico($db, $numero, $slug, $publicacion);

if (($numero > 0 || $slug !== '') && !$edicion) {
    error('No se encontró esa edición de ' . $publicacion_nombre . '.');
}

$anio = $mybb->get_input('anio', MyBB::INPUT_INT);
$archivo_html = '';
foreach (opg_periodico_archivo_publico($db, $anio, $publicacion) as $archivo) {
    $imagen = $archivo['portada'] !== '' ? '<img src="' . opg_periodico_esc($archivo['portada']) . '" alt="">' : '';
    $archivo_html .= '<a class="periodico-archivo__item" href="' . $publicacion_ruta . '?edicion=' . (int) $archivo['numero'] . '">' . $imagen . '<span><small>Edición ' . (int) $archivo['numero'] . ' · ' . my_date('d/m/Y', strtotime($archivo['fecha_publicacion'])) . '</small><strong>' . opg_periodico_esc($archivo['titulo']) . '</strong></span></a>';
}
if ($archivo_html === '') { $archivo_html = '<p>No hay ediciones en este archivo.</p>'; }

if ($edicion) {
    $periodico_html = opg_periodico_render_edicion($edicion);
    $periodico_titulo = opg_periodico_esc($edicion['titulo']);
} else {
    // Publicación nueva: todavía sin ediciones. En vez de un error, una portada vacía con enlace al buzón.
    $periodico_titulo = 'Próximamente';
    $periodico_html = '<section class="periodico-edicion publicacion-alas-libertad"><header class="periodico-masthead">'
        . '<span>' . opg_periodico_esc(mb_strtoupper($publicacion_nombre)) . '</span>'
        . '<h1>Aún no hay ninguna edición publicada</h1>'
        . '<p>¿Tienes una historia que contar? Envíala a la redacción desde el <a href="buzon_prensa.php?publicacion=' . $publicacion . '">buzón de prensa</a>.</p>'
        . '</header></section>';
}
eval("\$page = \"".$templates->get("op_periodico_edicion")."\";");
output_page($page);
