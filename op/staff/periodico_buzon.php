<?php
/**
 * Staff / narradores — revisión del buzón de prensa (noticias enviadas por los usuarios desde
 * op/buzon_prensa.php). Permite editar el texto, copiar su BBCode, aceptar, rechazar con nota
 * o añadirla como noticia a un borrador de la publicación. Lógica en inc/plugins/lib/periodico.php.
 */

define('IN_MYBB', 1);
define('THIS_SCRIPT', 'periodico_buzon.php');
require_once './../../global.php';
require_once './../functions/op_functions.php';
require_once MYBB_ROOT . 'inc/plugins/lib/periodico.php';

global $db, $mybb, $headerinclude, $header, $footer;

$uid = (int) $mybb->user['uid'];
if (!opg_periodico_puede_editar($uid)) {
    eval("\$page = \"" . $templates->get('sin_permisos') . "\";");
    output_page($page);
    exit;
}

opg_periodico_asegurar_esquema($db);
$estados = opg_buzon_estados();

$filtro_pub = $mybb->get_input('pub', MyBB::INPUT_STRING);
if (!opg_periodico_publicacion_valida($filtro_pub)) { $filtro_pub = ''; }
$filtro_estado = $mybb->get_input('estado', MyBB::INPUT_STRING);
if ($filtro_estado !== 'todas' && !isset($estados[$filtro_estado])) { $filtro_estado = 'pendiente'; }
$url_volver = 'periodico_buzon.php?estado=' . urlencode($filtro_estado) . ($filtro_pub !== '' ? '&pub=' . urlencode($filtro_pub) : '');

// ── Acciones ──────────────────────────────────────────────────────────────────
if ($mybb->request_method === 'post') {
    verify_post_check($mybb->get_input('my_post_key'));
    $accion = $mybb->get_input('accion', MyBB::INPUT_STRING);
    $noticia = opg_buzon_cargar($db, $mybb->get_input('id', MyBB::INPUT_INT));
    if (!$noticia) { error('Esa noticia ya no existe.'); }
    $where = "id='" . (int) $noticia['id'] . "'";
    $ahora = date('Y-m-d H:i:s');
    $mensaje = '';

    if ($accion === 'guardar') {
        $errores = array();
        $datos = opg_buzon_validar(array(
            'publicacion'   => $mybb->get_input('publicacion', MyBB::INPUT_STRING),
            'firma'         => $mybb->get_input('firma', MyBB::INPUT_STRING),
            'encabezado'    => $mybb->get_input('encabezado', MyBB::INPUT_STRING),
            'subencabezado' => $mybb->get_input('subencabezado', MyBB::INPUT_STRING),
            'contenido'     => $mybb->get_input('contenido', MyBB::INPUT_STRING),
        ), $errores);
        if (!$datos) { error(implode('<br>', array_map('opg_periodico_esc', $errores))); }
        $db->update_query('op_periodico_buzon', array(
            'publicacion' => $db->escape_string($datos['publicacion']), 'firma' => $db->escape_string($datos['firma']),
            'encabezado' => $db->escape_string($datos['encabezado']), 'subencabezado' => $db->escape_string($datos['subencabezado']),
            'contenido' => $db->escape_string($datos['contenido']),
        ), $where);
        $mensaje = 'Cambios guardados.';
    } elseif ($accion === 'aceptar' || $accion === 'rechazar' || $accion === 'pendiente') {
        $nuevo = $accion === 'aceptar' ? 'aceptada' : ($accion === 'rechazar' ? 'rechazada' : 'pendiente');
        $db->update_query('op_periodico_buzon', array(
            'estado' => $nuevo,
            'nota_revision' => $db->escape_string(my_substr(trim($mybb->get_input('nota_revision', MyBB::INPUT_STRING)), 0, 1000)),
            'revisor_uid' => $uid, 'fecha_revision' => $ahora,
        ), $where);
        $mensaje = 'Noticia marcada como: ' . $estados[$nuevo] . '.';
    } elseif ($accion === 'incluir') {
        $error = opg_buzon_incluir_en_edicion($db, $noticia, $mybb->get_input('periodico_id', MyBB::INPUT_INT), $uid);
        if ($error !== '') { error(opg_periodico_esc($error)); }
        $mensaje = 'Noticia añadida al borrador.';
    }
    redirect($url_volver, $mensaje !== '' ? $mensaje : 'Hecho.');
}

// ── Listado ───────────────────────────────────────────────────────────────────
$filtros = '<nav class="buzon-filtros"><strong>Estado:</strong> ';
foreach (array_merge($estados, array('todas' => 'Todas')) as $clave => $nombre) {
    $url = 'periodico_buzon.php?estado=' . $clave . ($filtro_pub !== '' ? '&pub=' . $filtro_pub : '');
    $filtros .= '<a href="' . opg_periodico_esc($url) . '"' . ($clave === $filtro_estado ? ' class="activo"' : '') . '>' . opg_periodico_esc($nombre) . '</a>';
}
$filtros .= '<br><strong>Periódico:</strong> <a href="' . opg_periodico_esc('periodico_buzon.php?estado=' . $filtro_estado) . '"' . ($filtro_pub === '' ? ' class="activo"' : '') . '>Todos</a>';
foreach (opg_periodico_publicaciones() as $clave => $pub) {
    $filtros .= '<a href="' . opg_periodico_esc('periodico_buzon.php?estado=' . $filtro_estado . '&pub=' . $clave) . '"' . ($clave === $filtro_pub ? ' class="activo"' : '') . '>' . opg_periodico_esc($pub['nombre']) . '</a>';
}
$filtros .= '</nav>';

$condiciones = array();
if ($filtro_estado !== 'todas') { $condiciones[] = "b.estado='" . $db->escape_string($filtro_estado) . "'"; }
if ($filtro_pub !== '') { $condiciones[] = "b.publicacion='" . $db->escape_string($filtro_pub) . "'"; }
$where_sql = $condiciones ? 'WHERE ' . implode(' AND ', $condiciones) : '';
$q = $db->query("SELECT b.*, u.username AS autor_usuario, r.username AS revisor_usuario
    FROM " . TABLE_PREFIX . "op_periodico_buzon b
    LEFT JOIN " . TABLE_PREFIX . "users u ON u.uid = b.uid
    LEFT JOIN " . TABLE_PREFIX . "users r ON r.uid = b.revisor_uid
    {$where_sql}
    ORDER BY b.fecha_envio " . ($filtro_estado === 'pendiente' ? 'ASC' : 'DESC') . " LIMIT 50");

$post_key = opg_periodico_esc(generate_post_check());
$borradores_cache = array();
$tarjetas = '';
while ($n = $db->fetch_array($q)) {
    $id = (int) $n['id'];
    $estado = isset($estados[$n['estado']]) ? $n['estado'] : 'pendiente';
    $oculto = '<input type="hidden" name="my_post_key" value="' . $post_key . '"><input type="hidden" name="id" value="' . $id . '">';
    $accion_url = opg_periodico_esc($url_volver);

    $opciones_pub = '';
    foreach (opg_periodico_publicaciones() as $clave => $pub) {
        $opciones_pub .= '<option value="' . opg_periodico_esc($clave) . '"' . ($clave === $n['publicacion'] ? ' selected' : '') . '>' . opg_periodico_esc($pub['nombre']) . '</option>';
    }

    if (!isset($borradores_cache[$n['publicacion']])) { $borradores_cache[$n['publicacion']] = opg_buzon_borradores($db, $n['publicacion']); }
    $opciones_borrador = '';
    foreach ($borradores_cache[$n['publicacion']] as $b) {
        $opciones_borrador .= '<option value="' . (int) $b['id'] . '">Edición ' . (int) $b['numero'] . ' · ' . opg_periodico_esc($b['titulo']) . '</option>';
    }
    $form_incluir = $opciones_borrador !== ''
        ? '<form method="post" action="' . $accion_url . '" class="buzon-acciones">' . $oculto . '<input type="hidden" name="accion" value="incluir">'
            . '<select name="periodico_id">' . $opciones_borrador . '</select>'
            . '<button type="submit" class="btn-op btn-op--primario" onclick="return confirm(\'¿Añadir esta noticia al final de la última página de ese borrador?\')">Añadir como noticia al borrador</button></form>'
        : '<p class="buzon-ayuda">No hay borradores de ' . opg_periodico_esc(opg_periodico_publicacion_nombre($n['publicacion'])) . '. Crea uno en <a href="periodico.php">la gestión del periódico</a> para añadirle la noticia, o copia el BBCode.</p>';

    $revision = $n['revisor_usuario'] ? '<div class="buzon-ayuda">Revisada por ' . opg_periodico_esc($n['revisor_usuario']) . ($n['fecha_revision'] ? ' el ' . my_date('d/m/Y H:i', strtotime($n['fecha_revision'])) : '') . ($n['nota_revision'] !== '' ? ' · Nota: ' . opg_periodico_esc($n['nota_revision']) : '') . '</div>' : '';
    $incluida = (int) $n['periodico_id'] > 0 ? ' · <a href="periodico_editar.php?id=' . (int) $n['periodico_id'] . '">ver edición</a>' : '';

    $tarjetas .= '<section class="buzon-card" id="noticia-' . $id . '">'
        . '<div><span class="buzon-estado buzon-estado--' . $estado . '">' . opg_periodico_esc($estados[$estado]) . '</span> '
        . '<strong>' . opg_periodico_esc(opg_periodico_publicacion_nombre($n['publicacion'])) . '</strong> · '
        . my_date('d/m/Y H:i', strtotime($n['fecha_envio'])) . ' · Firma: <strong>' . opg_periodico_esc($n['firma']) . '</strong>'
        . ' · Enviada por <a href="/member.php?action=profile&amp;uid=' . (int) $n['uid'] . '">' . opg_periodico_esc($n['autor_usuario'] ?: ('UID ' . (int) $n['uid'])) . '</a>' . $incluida . '</div>'
        . $revision
        . '<div style="margin-top:10px">' . opg_buzon_render($n) . '</div>'

        . '<details style="margin-top:10px"><summary><strong>Editar texto / copiar BBCode</strong></summary>'
        . '<form method="post" action="' . $accion_url . '" class="buzon-form">' . $oculto . '<input type="hidden" name="accion" value="guardar">'
        . '<label>Periódico</label><select name="publicacion">' . $opciones_pub . '</select>'
        . '<label>Firma</label><input type="text" name="firma" maxlength="120" value="' . opg_periodico_esc($n['firma']) . '">'
        . '<label>Encabezado</label><input type="text" name="encabezado" maxlength="255" value="' . opg_periodico_esc($n['encabezado']) . '">'
        . '<label>Subencabezado</label><input type="text" name="subencabezado" maxlength="500" value="' . opg_periodico_esc($n['subencabezado']) . '">'
        . '<label>Contenido (BBCode)</label><textarea name="contenido">' . opg_periodico_esc($n['contenido']) . '</textarea>'
        . '<div class="buzon-acciones"><button type="submit" class="btn-op btn-op--secundario">Guardar cambios</button></div></form>'
        . '<label style="display:block;margin-top:12px;font-weight:bold">BBCode completo (encabezado, subencabezado, contenido y firma)</label>'
        . '<textarea readonly id="bbcode-' . $id . '" style="width:100%;min-height:160px;font-family:monospace;box-sizing:border-box">' . opg_periodico_esc(opg_buzon_bbcode($n)) . '</textarea>'
        . '<div class="buzon-acciones"><button type="button" class="opg-chip" onclick="buzonCopiar(' . $id . ', this)">Copiar BBCode</button></div>'
        . '</details>'

        . '<form method="post" action="' . $accion_url . '" class="buzon-acciones">' . $oculto
        . '<input type="text" name="nota_revision" maxlength="1000" placeholder="Nota para el autor (opcional; recomendable al rechazar)" style="flex:1;min-width:220px;padding:6px">'
        . ($estado !== 'aceptada' ? '<button type="submit" name="accion" value="aceptar" class="btn-op btn-op--primario">Aceptar</button>' : '')
        . ($estado !== 'rechazada' ? '<button type="submit" name="accion" value="rechazar" class="opg-chip chip-peligro">Rechazar</button>' : '')
        . ($estado !== 'pendiente' ? '<button type="submit" name="accion" value="pendiente" class="opg-chip">Devolver a pendiente</button>' : '')
        . '</form>'
        . $form_incluir
        . '</section>';
}
if ($tarjetas === '') { $tarjetas = '<p class="buzon-card">No hay noticias con estos filtros.</p>'; }

$script = '<script>function buzonCopiar(id, boton){var t=document.getElementById("bbcode-"+id);t.select();'
    . 'var ok=function(){boton.textContent="¡Copiado!";setTimeout(function(){boton.textContent="Copiar BBCode";},1500);};'
    . 'if(navigator.clipboard){navigator.clipboard.writeText(t.value).then(ok,function(){document.execCommand("copy");ok();});}else{document.execCommand("copy");ok();}}</script>';

$page = '<!doctype html><html><head><title>Buzón de prensa · Staff</title>' . $headerinclude . opg_buzon_css() . '</head><body>' . $header
    . '<div class="indice"><div class="mainBackground"><div class="secondBackground"><div class="thirdBackground"><div class="buzon">'
    . '<h1>Buzón de prensa</h1><p>Noticias enviadas por los usuarios. <a href="periodico.php">Volver a la gestión del periódico</a></p>'
    . $filtros . $tarjetas
    . '</div></div></div></div></div>' . $script . $footer . '</body></html>';
output_page($page);
