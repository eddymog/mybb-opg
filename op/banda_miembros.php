<?php
/**
 * Acciones de bandas (AJAX, JSON). Ver inc/plugins/lib/bandas.php para el modelo
 * de identidades (principal / ficha secreta) y privacidad.
 */
define("IN_MYBB", 1);
define('THIS_SCRIPT', 'banda_miembros.php');
require_once "./../global.php";
require_once "./functions/op_functions.php";
require_once MYBB_ROOT . "inc/plugins/lib/bandas.php";

header('Content-Type: application/json; charset=utf-8');

function banda_json($data)
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function banda_error($msg) { banda_json(array('error' => $msg)); }

$uid = (int)$mybb->user['uid'];
if (!$uid) banda_error('No autenticado');
if ($mybb->request_method !== 'post') banda_error('Método no permitido');
if (!verify_post_check($mybb->get_input('post_code'), true)) banda_error('Token CSRF inválido');

banda_schema();

$action    = $mybb->get_input('action');
$es_staff  = banda_es_staff($uid);
$identidad = (int)$mybb->get_input('identidad');

function banda_texto($campo, $max, $obligatorio = false, $nombre = '')
{
    global $mybb;
    $v = trim($mybb->get_input($campo));
    if ($obligatorio && $v === '') banda_error("El campo $nombre es obligatorio");
    if (mb_strlen($v) > $max) banda_error("$nombre demasiado largo (máx. $max caracteres)");
    return $v;
}

function banda_bandera_valida($url)
{
    global $mybb;
    // mod_security responde 406 si un campo empieza por "http(s)://", así que el
    // formulario envía la URL sin esquema (bandera_tls=1 si era https) y aquí se repone.
    if ($url !== '' && $url[0] !== '/' && !preg_match('#^https?://#i', $url)) {
        $url = ($mybb->get_input('bandera_tls') === '0' ? 'http://' : 'https://') . $url;
    }
    if ($url !== '' && banda_url_imagen($url) === '') banda_error('La bandera debe ser una URL (https://...)');
    return $url;
}

// ─── crear ────────────────────────────────────────────────────────────────────
if ($action === 'crear') {
    $nombre      = banda_texto('nombre', 100, true, 'Nombre');
    $descripcion = banda_texto('descripcion', 5000, false, 'Descripción');
    $bandera     = banda_bandera_valida(banda_texto('bandera', 500, false, 'Bandera'));
    $etiqueta    = banda_texto('etiqueta', 40, false, 'Etiqueta');

    if ($err = banda_validar_identidad($uid, $identidad)) banda_error($err);

    $nombre_sql = $db->escape_string($nombre);
    if ($db->fetch_array($db->simple_select('op_bandas', 'id', "nombre='$nombre_sql'"))) {
        banda_error('Ya existe una tripulación con ese nombre');
    }

    $banda_id = $db->insert_query('op_bandas', array(
        'nombre'          => $nombre_sql,
        'owner_uid'       => $uid,
        'owner_identidad' => $identidad,
        'owner_rango'     => $db->escape_string('Capitán'),
        'descripcion'     => $db->escape_string($descripcion),
        'bandera'         => $db->escape_string($bandera),
        'etiqueta'        => $db->escape_string($etiqueta),
        'fecha'           => TIME_NOW,
    ));
    // Si tenía solicitudes pendientes con esa identidad, ya no tienen sentido.
    $db->delete_query('op_banda_invitaciones', "miembro_uid='$uid' AND tipo='solicitud' AND identidad='$identidad'");

    banda_json(array('ok' => true, 'banda_id' => (int)$banda_id));
}

// ─── acciones del propio usuario sobre una invitación/solicitud (no requieren banda_id) ─
if (in_array($action, array('aceptar', 'rechazar', 'retirar'), true)) {
    $inv_id = (int)$mybb->get_input('inv_id');
    $inv = $db->fetch_array($db->simple_select('op_banda_invitaciones', '*', "id='$inv_id' AND miembro_uid='$uid'"));
    if (!$inv) banda_error('Invitación no encontrada');

    if ($action === 'aceptar') {
        if ($inv['tipo'] !== 'invitacion') banda_error('Esto es una solicitud, la acepta el líder');
        $banda = banda_get($inv['banda_id']);
        if (!$banda) {
            $db->delete_query('op_banda_invitaciones', "id='$inv_id'");
            banda_error('Esa tripulación ya no existe');
        }
        if ($err = banda_validar_identidad($uid, $identidad)) banda_error($err);
        if (banda_relacion($banda, $uid)) banda_error('Ya formas parte');

        $db->insert_query('op_banda_miembros', array(
            'banda_id'    => (int)$banda['id'],
            'owner_uid'   => (int)$banda['owner_uid'],
            'miembro_uid' => $uid,
            'identidad'   => $identidad,
            'rango'       => $db->escape_string('Miembro'),
            'fecha'       => TIME_NOW,
        ));
        $db->delete_query('op_banda_invitaciones', "id='$inv_id'");
        $db->delete_query('op_banda_invitaciones', "miembro_uid='$uid' AND tipo='solicitud' AND identidad='$identidad'");
        banda_json(array('ok' => true, 'banda_id' => (int)$banda['id']));
    }

    if ($action === 'rechazar' && $inv['tipo'] !== 'invitacion') banda_error('Acción no válida');
    if ($action === 'retirar' && $inv['tipo'] !== 'solicitud') banda_error('Acción no válida');
    $db->delete_query('op_banda_invitaciones', "id='$inv_id'");
    banda_json(array('ok' => true));
}

// ─── El resto necesita una banda ─────────────────────────────────────────────
$banda = banda_get($mybb->get_input('banda_id'));
if (!$banda) banda_error('Tripulación no encontrada');
$banda_id  = (int)$banda['id'];
$owner_uid = (int)$banda['owner_uid'];
$es_lider  = ($uid === $owner_uid) || $es_staff;

/** Fila de miembro de ESTA banda por su id. */
function banda_miembro_fila($banda_id, $miembro_id)
{
    global $db;
    $miembro_id = (int)$miembro_id;
    $m = $db->fetch_array($db->simple_select('op_banda_miembros', '*', "id='$miembro_id' AND banda_id='" . (int)$banda_id . "'"));
    if (!$m) banda_error('Miembro no encontrado');
    return $m;
}

switch ($action) {

// ─── solicitar unirse (lo pide el usuario) ───────────────────────────────────
case 'solicitar':
    if (banda_relacion($banda, $uid)) banda_error('Ya formas parte');
    if ($err = banda_validar_identidad($uid, $identidad)) banda_error($err);
    if ($db->fetch_array($db->simple_select('op_banda_invitaciones', 'id', "banda_id='$banda_id' AND miembro_uid='$uid'"))) {
        banda_error('Ya tienes una invitación o solicitud pendiente aquí');
    }
    $db->insert_query('op_banda_invitaciones', array(
        'banda_id'    => $banda_id,
        'owner_uid'   => $owner_uid,
        'miembro_uid' => $uid,
        'identidad'   => $identidad,
        'tipo'        => 'solicitud',
        'fecha'       => TIME_NOW,
    ));
    banda_json(array('ok' => true));

// ─── abandonar ───────────────────────────────────────────────────────────────
case 'abandonar':
    if ($uid === $owner_uid) banda_error('El líder no puede irse: cede el liderazgo o disuelve el grupo');
    if (!$db->fetch_array($db->simple_select('op_banda_miembros', 'id', "banda_id='$banda_id' AND miembro_uid='$uid'"))) {
        banda_error('No eres miembro');
    }
    $db->delete_query('op_banda_miembros', "banda_id='$banda_id' AND miembro_uid='$uid'");
    $db->delete_query('op_banda_barcos', "banda_id='$banda_id' AND owner_uid='$uid'");
    banda_json(array('ok' => true));
}

// ─── Chat y crónica: miembros (con la identidad con la que están) y staff ────
$mi_identidad = banda_identidad_en($banda, $uid);
$es_de_banda  = ($mi_identidad !== null);

switch ($action) {

case 'chat_leer':
    if (!$es_de_banda && !$es_staff) banda_error('El chat es solo para los miembros');
    banda_json(array('ok' => true, 'mensajes' => banda_chat_mensajes($banda, $uid,
        (int)$mybb->get_input('desde'), (int)$mybb->get_input('antes'))));

case 'chat_enviar':
    if (!$es_de_banda) banda_error('Solo los miembros pueden escribir en el chat');
    $msg = trim($mybb->get_input('mensaje'));
    // Mismo motivo que la bandera: mod_security corta un campo que empieza por "http(s)://",
    // así que el formulario lo envía sin esquema y aquí se repone.
    $esquema = $mybb->get_input('esquema');
    if ($esquema === 'https' || $esquema === 'http') $msg = $esquema . '://' . $msg;
    if ($msg === '') banda_error('El mensaje está vacío');
    if (mb_strlen($msg) > 1000) banda_error('Mensaje demasiado largo (máx. 1000 caracteres)');
    $ult = $db->fetch_array($db->simple_select('op_banda_chat', 'fecha', "banda_id='$banda_id' AND uid='$uid'",
        array('order_by' => 'id', 'order_dir' => 'DESC', 'limit' => 1)));
    if ($ult && TIME_NOW - (int)$ult['fecha'] < 2) banda_error('Espera un momento antes de enviar otro mensaje');
    $db->insert_query('op_banda_chat', array(
        'banda_id'  => $banda_id,
        'uid'       => $uid,
        'identidad' => (int)$mi_identidad,
        'mensaje'   => $db->escape_string($msg),
        'fecha'     => TIME_NOW,
    ));
    banda_json(array('ok' => true));

case 'chat_borrar':
    $mid = (int)$mybb->get_input('mensaje_id');
    $m = $db->fetch_array($db->simple_select('op_banda_chat', 'uid', "id='$mid' AND banda_id='$banda_id'"));
    if (!$m) banda_error('Mensaje no encontrado');
    if ((int)$m['uid'] !== $uid && !$es_lider) banda_error('Solo puedes borrar tus mensajes');
    $db->delete_query('op_banda_chat', "id='$mid'");
    banda_json(array('ok' => true));

case 'tema_anadir':
    if (!$es_de_banda && !$es_staff) banda_error('Solo los miembros pueden añadir temas a la crónica');
    $tid = (int)$mybb->get_input('tid');
    $t = $tid ? $db->fetch_array($db->simple_select('threads', 'tid, fid, visible', "tid='$tid'")) : null;
    if (!$t || (int)$t['visible'] !== 1) banda_error('Tema no encontrado');
    $perm = forum_permissions((int)$t['fid']);
    if (empty($perm['canview']) || empty($perm['canviewthreads'])) banda_error('Tema no encontrado');
    if ($db->fetch_array($db->simple_select('op_banda_temas', 'id', "banda_id='$banda_id' AND tid='$tid'"))) {
        banda_error('Ese tema ya está en la crónica');
    }
    $nota = banda_texto('nota', 255, false, 'Nota');
    $db->insert_query('op_banda_temas', array(
        'banda_id'  => $banda_id,
        'tid'       => $tid,
        'nota'      => $db->escape_string($nota),
        'uid'       => $uid,
        'identidad' => $es_de_banda ? (int)$mi_identidad : 0,
        'fecha'     => TIME_NOW,
    ));
    banda_json(array('ok' => true));

case 'vot_crear':
    if (!$es_de_banda) banda_error('Solo los miembros pueden proponer votaciones');
    $pregunta = banda_texto('pregunta', 255, true, 'Pregunta');
    $ops = array();
    foreach ((array)($_POST['opciones'] ?? array()) as $o) {
        $o = trim((string)$o);
        if ($o === '') continue;
        if (mb_strlen($o) > 100) banda_error('Cada opción admite 100 caracteres como máximo');
        $ops[] = $o;
    }
    if (count($ops) < 2) banda_error('Pon al menos dos opciones');
    if (count($ops) > 8) banda_error('Como máximo ocho opciones');
    $dias = max(0, min(30, (int)$mybb->get_input('dias')));
    $db->insert_query('op_banda_votaciones', array(
        'banda_id'  => $banda_id,
        'pregunta'  => $db->escape_string($pregunta),
        'opciones'  => $db->escape_string(json_encode(array_values($ops), JSON_UNESCAPED_UNICODE)),
        'uid'       => $uid,
        'identidad' => (int)$mi_identidad,
        'cierre'    => $dias ? TIME_NOW + $dias * 86400 : 0,
        'cerrada'   => 0,
        'fecha'     => TIME_NOW,
    ));
    banda_json(array('ok' => true));

case 'vot_votar':
    if (!$es_de_banda) banda_error('Solo los miembros pueden votar');
    $vid = (int)$mybb->get_input('votacion_id');
    $v = $db->fetch_array($db->simple_select('op_banda_votaciones', '*', "id='$vid' AND banda_id='$banda_id'"));
    if (!$v) banda_error('Votación no encontrada');
    if (!banda_votacion_abierta($v)) banda_error('Esta votación ya está cerrada');
    $ops = json_decode($v['opciones'], true);
    $op = (int)$mybb->get_input('opcion');
    if (!is_array($ops) || $op < 0 || $op >= count($ops)) banda_error('Opción no válida');
    // Se guarda la identidad con la que vota: si luego deja la banda, su voto sigue mostrándose
    // con ese personaje (con la secreta, nunca con el principal).
    $db->write_query("REPLACE INTO " . TABLE_PREFIX . "op_banda_votos (votacion_id, uid, opcion, identidad, fecha) VALUES ('$vid', '$uid', '$op', '" . (int)$mi_identidad . "', '" . TIME_NOW . "')");
    banda_json(array('ok' => true));

case 'vot_cerrar':
case 'vot_borrar':
    $vid = (int)$mybb->get_input('votacion_id');
    $v = $db->fetch_array($db->simple_select('op_banda_votaciones', 'uid', "id='$vid' AND banda_id='$banda_id'"));
    if (!$v) banda_error('Votación no encontrada');
    if ((int)$v['uid'] !== $uid && !$es_lider) banda_error('Solo el líder o quien la propuso puede hacerlo');
    if ($action === 'vot_cerrar') {
        $db->update_query('op_banda_votaciones', array('cerrada' => 1), "id='$vid'");
    } else {
        $db->delete_query('op_banda_votos', "votacion_id='$vid'");
        $db->delete_query('op_banda_votaciones', "id='$vid'");
    }
    banda_json(array('ok' => true));

// ─── Flota: cada miembro (con su personaje principal) aporta sus barcos; el líder, los de cualquiera ─
case 'barco_vincular':
case 'barco_quitar':
    $barco_id = trim($mybb->get_input('barco_id'));
    $dueno    = (int)$mybb->get_input('dueno');
    if ($barco_id === '' || !$dueno) banda_error('Falta el barco');
    if ($action === 'barco_quitar') {
        if (!$es_lider && $dueno !== $uid) banda_error('Solo el líder o el dueño del barco pueden quitarlo de la flota');
        $db->delete_query('op_banda_barcos', "banda_id='$banda_id' AND owner_uid='$dueno' AND barco_id='" . $db->escape_string($barco_id) . "'");
        banda_json(array('ok' => true));
    }
    $duenos = banda_flota_duenos($banda);
    if (!isset($duenos[$dueno])) banda_error('Solo se pueden añadir barcos de miembros que estén con su personaje principal (con la ficha secreta se descubriría tu cuenta)');
    if (!$es_lider && $dueno !== $uid) banda_error('Solo puedes añadir tus propios barcos');
    $barcos = banda_barcos_de($dueno);
    if (!isset($barcos[$barco_id])) banda_error('Ese barco no pertenece a ese miembro');
    $db->write_query("INSERT IGNORE INTO " . TABLE_PREFIX . "op_banda_barcos (banda_id, barco_id, owner_uid, anadido_por, fecha) VALUES ('$banda_id', '"
        . $db->escape_string($barco_id) . "', '$dueno', '$uid', '" . TIME_NOW . "')");
    banda_json(array('ok' => true));

case 'tema_quitar':
    $id = (int)$mybb->get_input('tema_id');
    $bt = $db->fetch_array($db->simple_select('op_banda_temas', 'uid', "id='$id' AND banda_id='$banda_id'"));
    if (!$bt) banda_error('Tema no encontrado en la crónica');
    if ((int)$bt['uid'] !== $uid && !$es_lider) banda_error('Solo el líder o quien lo añadió puede quitarlo');
    $db->delete_query('op_banda_temas', "id='$id'");
    banda_json(array('ok' => true));
}

// ─── A partir de aquí: solo líder o staff ────────────────────────────────────
if (!$es_lider) banda_error('Solo el líder puede hacer esto');

switch ($action) {

case 'editar':
    $nombre      = banda_texto('nombre', 100, true, 'Nombre');
    $descripcion = banda_texto('descripcion', 5000, false, 'Descripción');
    $bandera     = banda_bandera_valida(banda_texto('bandera', 500, false, 'Bandera'));
    $owner_rango = banda_texto('owner_rango', 50, false, 'Rango del líder');
    $etiqueta    = banda_texto('etiqueta', 40, false, 'Etiqueta');
    $nombre_sql  = $db->escape_string($nombre);
    if ($db->fetch_array($db->simple_select('op_bandas', 'id', "nombre='$nombre_sql' AND id<>'$banda_id'"))) {
        banda_error('Ya existe otra tripulación con ese nombre');
    }
    $db->update_query('op_bandas', array(
        'nombre'      => $nombre_sql,
        'descripcion' => $db->escape_string($descripcion),
        'bandera'     => $db->escape_string($bandera),
        'owner_rango' => $db->escape_string($owner_rango !== '' ? $owner_rango : 'Capitán'),
        'reclutando'  => $mybb->get_input('reclutando') ? 1 : 0,
        'etiqueta'    => $db->escape_string($etiqueta),
    ), "id='$banda_id'");
    banda_json(array('ok' => true));

case 'bs_guardar':
    // Igual que la ficha: el navegador manda solo el ID del vídeo (un enlace con https:// lo corta el cortafuegos).
    require_once MYBB_ROOT . 'inc/plugins/lib/banda_sonora.php';
    $bs = opg_banda_sonora_desde_id($mybb->get_input('video_id'));
    if (!$bs['ok'] && !$bs['vacio']) banda_error('Ese enlace de YouTube no es válido');
    $db->update_query('op_bandas', array('banda_sonora' => $db->escape_string($bs['canonica'])), "id='$banda_id'");
    banda_json(array('ok' => true));

case 'com_crear':
    $titulo = banda_texto('titulo', 150, true, 'Título');
    $contenido = trim($mybb->get_input('contenido'));
    // Mismo arreglo que el chat: si el texto empieza por un enlace, llega sin el esquema.
    $esq = $mybb->get_input('esquema');
    if ($esq === 'https' || $esq === 'http') $contenido = $esq . '://' . $contenido;
    if ($contenido === '') banda_error('El comunicado está vacío');
    if (mb_strlen($contenido) > 20000) banda_error('Comunicado demasiado largo');
    $publico = $mybb->get_input('publico') ? 1 : 0;
    $fijado  = $mybb->get_input('fijado') ? 1 : 0;
    $db->insert_query('op_banda_comunicados', array(
        'banda_id'  => $banda_id,
        'titulo'    => $db->escape_string($titulo),
        'contenido' => $db->escape_string($contenido),
        'uid'       => $uid,
        'identidad' => $mi_identidad !== null ? (int)$mi_identidad : 0,
        'publico'   => $publico,
        'fijado'    => $fijado,
        'fecha'     => TIME_NOW,
    ));
    banda_json(array('ok' => true));

case 'com_fijar':
case 'com_publico':
case 'com_borrar':
    $cid = (int)$mybb->get_input('comunicado_id');
    $c = $db->fetch_array($db->simple_select('op_banda_comunicados', 'id, fijado, publico', "id='$cid' AND banda_id='$banda_id'"));
    if (!$c) banda_error('Comunicado no encontrado');
    if ($action === 'com_borrar') {
        $db->delete_query('op_banda_comunicados', "id='$cid'");
    } elseif ($action === 'com_fijar') {
        $db->update_query('op_banda_comunicados', array('fijado' => empty($c['fijado']) ? 1 : 0), "id='$cid'");
    } else {
        $db->update_query('op_banda_comunicados', array('publico' => empty($c['publico']) ? 1 : 0), "id='$cid'");
    }
    banda_json(array('ok' => true));

case 'barco':
    $barco_id = trim($mybb->get_input('barco_id'));
    if ($barco_id !== '') {
        $barcos = banda_barcos_de($owner_uid);
        if (!isset($barcos[$barco_id])) banda_error('Ese barco no pertenece al líder');
    }
    $db->update_query('op_bandas', array('barco_id' => $db->escape_string($barco_id)), "id='$banda_id'");
    banda_json(array('ok' => true));

case 'invitar':
    $quien = trim($mybb->get_input('miembro'));
    if ($quien === '') banda_error('Indica el usuario a invitar');
    $target = ctype_digit($quien)
        ? $db->fetch_array($db->simple_select('users', 'uid, username', "uid='" . (int)$quien . "'"))
        : $db->fetch_array($db->simple_select('users', 'uid, username', "username='" . $db->escape_string($quien) . "'"));
    if (!$target) banda_error('Usuario no encontrado');
    $tuid = (int)$target['uid'];
    if (banda_relacion($banda, $tuid)) banda_error('Ese usuario ya forma parte');
    if (!banda_identidades_libres($tuid)) banda_error('Ese usuario no tiene ningún personaje libre para unirse a una tripulación');
    if ($db->fetch_array($db->simple_select('op_banda_invitaciones', 'id', "banda_id='$banda_id' AND miembro_uid='$tuid'"))) {
        banda_error('Ese usuario ya tiene una invitación o solicitud pendiente');
    }
    $db->insert_query('op_banda_invitaciones', array(
        'banda_id'    => $banda_id,
        'owner_uid'   => $owner_uid,
        'miembro_uid' => $tuid,
        'identidad'   => 0,
        'tipo'        => 'invitacion',
        'fecha'       => TIME_NOW,
    ));
    banda_json(array('ok' => true, 'username' => $target['username']));

case 'cancelar_invitacion':
case 'rechazar_solicitud':
    $inv_id = (int)$mybb->get_input('inv_id');
    $tipo = $action === 'cancelar_invitacion' ? 'invitacion' : 'solicitud';
    $db->delete_query('op_banda_invitaciones', "id='$inv_id' AND banda_id='$banda_id' AND tipo='$tipo'");
    banda_json(array('ok' => true));

case 'aceptar_solicitud':
    $inv_id = (int)$mybb->get_input('inv_id');
    $inv = $db->fetch_array($db->simple_select('op_banda_invitaciones', '*', "id='$inv_id' AND banda_id='$banda_id' AND tipo='solicitud'"));
    if (!$inv) banda_error('Solicitud no encontrada');
    $suid = (int)$inv['miembro_uid'];
    if ($err = banda_validar_identidad($suid, (int)$inv['identidad'])) {
        $db->delete_query('op_banda_invitaciones', "id='$inv_id'");
        banda_error('No se puede aceptar: ese personaje ya está en otra tripulación o ya no existe');
    }
    if (banda_relacion($banda, $suid)) {
        $db->delete_query('op_banda_invitaciones', "id='$inv_id'");
        banda_error('Ya forma parte');
    }
    $db->insert_query('op_banda_miembros', array(
        'banda_id'    => $banda_id,
        'owner_uid'   => $owner_uid,
        'miembro_uid' => $suid,
        'identidad'   => (int)$inv['identidad'],
        'rango'       => $db->escape_string('Miembro'),
        'fecha'       => TIME_NOW,
    ));
    $db->delete_query('op_banda_invitaciones', "id='$inv_id'");
    banda_json(array('ok' => true));

case 'rango':
    $m = banda_miembro_fila($banda_id, $mybb->get_input('miembro_id'));
    $rango = banda_texto('rango', 50, true, 'Rango');
    $db->update_query('op_banda_miembros', array('rango' => $db->escape_string($rango)), "id='" . (int)$m['id'] . "'");
    banda_json(array('ok' => true));

case 'ordenar':
    // Orden de los miembros elegido por el líder (el líder siempre va primero)
    $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $mybb->get_input('orden'))))));
    if (!$ids) banda_error('Orden vacío');
    $validos = array();
    $q = $db->simple_select('op_banda_miembros', 'id', "banda_id='$banda_id'");
    while ($r = $db->fetch_array($q)) $validos[(int)$r['id']] = true;
    $casos = '';
    $pos = 0;
    foreach ($ids as $id) if (isset($validos[$id])) $casos .= ' WHEN ' . $id . ' THEN ' . (++$pos);
    if ($casos === '') banda_error('Esos miembros ya no están en la banda');
    $db->write_query("UPDATE " . TABLE_PREFIX . "op_banda_miembros SET orden = CASE id$casos ELSE 0 END WHERE banda_id = '$banda_id'");
    banda_json(array('ok' => true));

case 'expulsar':
    $m = banda_miembro_fila($banda_id, $mybb->get_input('miembro_id'));
    $db->delete_query('op_banda_miembros', "id='" . (int)$m['id'] . "'");
    $db->delete_query('op_banda_barcos', "banda_id='$banda_id' AND owner_uid='" . (int)$m['miembro_uid'] . "'");
    banda_json(array('ok' => true));

case 'ceder':
    $m = banda_miembro_fila($banda_id, $mybb->get_input('miembro_id'));
    // El nuevo líder sale de la tabla de miembros; el antiguo entra como miembro con su misma identidad.
    $db->delete_query('op_banda_miembros', "id='" . (int)$m['id'] . "'");
    $db->insert_query('op_banda_miembros', array(
        'banda_id'    => $banda_id,
        'owner_uid'   => (int)$m['miembro_uid'],
        'miembro_uid' => $owner_uid,
        'identidad'   => (int)$banda['owner_identidad'],
        'rango'       => $db->escape_string('Miembro'),
        'fecha'       => TIME_NOW,
    ));
    $db->update_query('op_bandas', array(
        'owner_uid'       => (int)$m['miembro_uid'],
        'owner_identidad' => (int)$m['identidad'],
        'owner_rango'     => $db->escape_string($m['rango'] !== '' && $m['rango'] !== 'Miembro' ? $m['rango'] : 'Capitán'),
    ), "id='$banda_id'");
    $db->update_query('op_banda_miembros', array('owner_uid' => (int)$m['miembro_uid']), "banda_id='$banda_id'");
    $db->update_query('op_banda_invitaciones', array('owner_uid' => (int)$m['miembro_uid']), "banda_id='$banda_id'");
    banda_json(array('ok' => true));

case 'disolver':
    $db->delete_query('op_banda_miembros', "banda_id='$banda_id'");
    $db->delete_query('op_banda_invitaciones', "banda_id='$banda_id'");
    $db->delete_query('op_banda_chat', "banda_id='$banda_id'");
    $db->delete_query('op_banda_temas', "banda_id='$banda_id'");
    $db->delete_query('op_banda_comunicados', "banda_id='$banda_id'");
    $db->write_query("DELETE v FROM " . TABLE_PREFIX . "op_banda_votos v INNER JOIN " . TABLE_PREFIX . "op_banda_votaciones x ON x.id = v.votacion_id WHERE x.banda_id = '$banda_id'");
    $db->delete_query('op_banda_votaciones', "banda_id='$banda_id'");
    $db->delete_query('op_banda_barcos', "banda_id='$banda_id'");
    $db->delete_query('op_bandas', "id='$banda_id'");
    banda_json(array('ok' => true));
}

banda_error('Acción no reconocida');
