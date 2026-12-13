<?php
/**
 * Buzón de prensa: cualquier usuario con sesión envía noticias firmadas a El Gaviotazo,
 * la Prensa Rosa o Alas de la Libertad. Las revisan staff y narradores en
 * op/staff/periodico_buzon.php. Lógica común en inc/plugins/lib/periodico.php.
 */

define("IN_MYBB", 1);
define('THIS_SCRIPT', 'buzon_prensa.php');

require_once "./../global.php";
require_once MYBB_ROOT . 'inc/plugins/lib/periodico.php';

global $db, $mybb, $headerinclude, $header, $footer;

$uid = (int) $mybb->user['uid'];
if ($uid <= 0) {
    error_no_permission();
}

opg_periodico_asegurar_esquema($db);

$errores = array();
$aviso = '';
$preview_html = '';

// Firma por defecto: el nombre del personaje (o el de usuario si no tiene ficha).
$firma_defecto = (isset($g_ficha['nombre']) && trim((string) $g_ficha['nombre']) !== '') ? $g_ficha['nombre'] : $mybb->user['username'];

$valores = array(
    'publicacion'   => opg_periodico_publicacion_valida($mybb->get_input('publicacion', MyBB::INPUT_STRING)) ? $mybb->get_input('publicacion', MyBB::INPUT_STRING) : 'periodico',
    'firma'         => $firma_defecto,
    'encabezado'    => '',
    'subencabezado' => '',
    'contenido'     => '',
);

if ($mybb->request_method === 'post') {
    verify_post_check($mybb->get_input('my_post_key'));
    $accion = $mybb->get_input('accion', MyBB::INPUT_STRING);
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = $mybb->get_input($campo, MyBB::INPUT_STRING);
    }
    $datos = opg_buzon_validar($valores, $errores);

    if ($datos && $accion === 'preview') {
        $preview_html = '<section class="buzon-card"><h2>Vista previa</h2>' . opg_buzon_render($datos) . '</section>';
    } elseif ($datos && $accion === 'enviar') {
        $pendientes = (int) $db->fetch_field($db->simple_select('op_periodico_buzon', 'COUNT(*) AS c', "uid='{$uid}' AND estado='pendiente'"), 'c');
        if ($pendientes >= opg_buzon_max_pendientes()) {
            $errores[] = 'Ya tienes ' . $pendientes . ' noticias pendientes de revisión. Espera a que la redacción las revise antes de enviar más.';
        } else {
            $db->insert_query('op_periodico_buzon', array(
                'publicacion'   => $db->escape_string($datos['publicacion']),
                'uid'           => $uid,
                'firma'         => $db->escape_string($datos['firma']),
                'encabezado'    => $db->escape_string($datos['encabezado']),
                'subencabezado' => $db->escape_string($datos['subencabezado']),
                'contenido'     => $db->escape_string($datos['contenido']),
                'estado'        => 'pendiente',
                'fecha_envio'   => date('Y-m-d H:i:s'),
            ));
            redirect('buzon_prensa.php', '¡Noticia enviada a ' . opg_periodico_publicacion_nombre($datos['publicacion']) . '! La redacción la revisará.');
        }
    }
}

// ── Formulario ────────────────────────────────────────────────────────────────
$opciones = '';
foreach (opg_periodico_publicaciones() as $clave => $pub) {
    $sel = $clave === $valores['publicacion'] ? ' selected' : '';
    $opciones .= '<option value="' . opg_periodico_esc($clave) . '"' . $sel . '>' . opg_periodico_esc($pub['nombre']) . '</option>';
}
$post_key = generate_post_check();
$errores_html = $errores ? '<div class="buzon-alerta">' . implode('<br>', array_map('opg_periodico_esc', $errores)) . '</div>' : '';

$formulario = '<section class="buzon-card"><h2>Enviar una noticia</h2>'
    . '<form method="post" action="buzon_prensa.php" class="buzon-form">'
    . '<input type="hidden" name="my_post_key" value="' . opg_periodico_esc($post_key) . '">'
    . '<label for="publicacion">Periódico</label><select id="publicacion" name="publicacion">' . $opciones . '</select>'
    . '<label for="firma">Firma</label><input type="text" id="firma" name="firma" maxlength="120" required value="' . opg_periodico_esc($valores['firma']) . '">'
    . '<div class="buzon-ayuda">Nombre con el que aparecerá firmada la noticia. La redacción ve igualmente quién la envía.</div>'
    . '<label for="encabezado">Encabezado</label><input type="text" id="encabezado" name="encabezado" maxlength="255" required value="' . opg_periodico_esc($valores['encabezado']) . '">'
    . '<label for="subencabezado">Subencabezado</label><input type="text" id="subencabezado" name="subencabezado" maxlength="500" required value="' . opg_periodico_esc($valores['subencabezado']) . '">'
    . '<label for="contenido">Contenido</label><textarea id="contenido" name="contenido" required>' . opg_periodico_esc($valores['contenido']) . '</textarea>'
    . '<div class="buzon-ayuda">Admite BBCode: [b], [i], [u], [color], [size], [list][*], [quote]… Imágenes con [img]https://…[/img] (enlaces https o de /images/op/uploads/).</div>'
    . '<div class="buzon-acciones">'
    . '<button type="submit" name="accion" value="preview" class="btn-op btn-op--secundario">Vista previa</button>'
    . '<button type="submit" name="accion" value="enviar" class="btn-op btn-op--primario">Enviar a la redacción</button>'
    . '</div></form></section>';

// ── Mis envíos ────────────────────────────────────────────────────────────────
$estados = opg_buzon_estados();
$filas = '';
$q = $db->simple_select('op_periodico_buzon', 'id,publicacion,encabezado,estado,nota_revision,fecha_envio', "uid='{$uid}'", array('order_by' => 'fecha_envio', 'order_dir' => 'DESC', 'limit' => 50));
while ($n = $db->fetch_array($q)) {
    $estado = isset($estados[$n['estado']]) ? $n['estado'] : 'pendiente';
    $nota = ($n['nota_revision'] !== '') ? '<div class="buzon-ayuda">Nota de la redacción: ' . opg_periodico_esc($n['nota_revision']) . '</div>' : '';
    $filas .= '<tr><td>' . my_date('d/m/Y H:i', strtotime($n['fecha_envio'])) . '</td>'
        . '<td>' . opg_periodico_esc(opg_periodico_publicacion_nombre($n['publicacion'])) . '</td>'
        . '<td>' . opg_periodico_esc($n['encabezado']) . $nota . '</td>'
        . '<td><span class="buzon-estado buzon-estado--' . $estado . '">' . opg_periodico_esc($estados[$estado]) . '</span></td></tr>';
}
$mis_envios = '<section class="buzon-card"><h2>Mis envíos</h2>'
    . ($filas !== '' ? '<table class="buzon-tabla"><tr><th>Fecha</th><th>Periódico</th><th>Encabezado</th><th>Estado</th></tr>' . $filas . '</table>' : '<p>Todavía no has enviado ninguna noticia.</p>')
    . '</section>';

$page = '<!doctype html><html><head><title>Buzón de prensa</title>' . $headerinclude . opg_buzon_css() . '</head><body>' . $header
    . '<div class="indice"><div class="mainBackground"><div class="secondBackground"><div class="thirdBackground"><div class="buzon">'
    . '<h1>Buzón de prensa</h1>'
    . '<p>Envía tus noticias a <a href="periodico.php">El Gaviotazo</a>, la <a href="prensarosa.php">Prensa Rosa</a> o <a href="alaslibertad.php">Alas de la Libertad</a>. El staff y los narradores decidirán si se publican.</p>'
    . $errores_html . $preview_html . $formulario . $mis_envios
    . '</div></div></div></div></div>' . $footer . '</body></html>';
output_page($page);
