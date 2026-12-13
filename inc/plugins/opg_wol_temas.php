<?php
/**
 * OPG - Tema en la actividad de los usuarios
 *
 * Las URL showthread.php?pid=X no llevan tid, y MyBB solo busca el mensaje con action=showpost, así
 * que el perfil y "Quién está en línea" mostraban "Leyendo tema" sin decir cuál. Se tratan como
 * showpost, que ya resuelve el tema a partir del mensaje y respeta los permisos de quien mira.
 *
 * Solo los administradores (cancp) ven la actividad real; el resto ve un texto genérico, tanto en
 * el perfil como en "Quién está en línea".
 */

if (!defined('IN_MYBB')) {
    die('Direct access not allowed.');
}

$plugins->add_hook('fetch_wol_activity_end', 'opg_wol_temas_resolver');
// Prioridad alta: debe ejecutarse después de los plugins que cambian el texto de la actividad.
$plugins->add_hook('build_friendly_wol_location_end', 'opg_wol_temas_ocultar', 99);
$plugins->add_hook('online_start', 'opg_wol_temas_orden');

function opg_wol_temas_info()
{
    return array(
        'name'          => 'Tema en la actividad de los usuarios',
        'description'   => 'Muestra qué tema lee un usuario también al entrar por un enlace a un mensaje, y reserva la actividad a los administradores.',
        'website'       => '',
        'author'        => 'Cascabelles',
        'authorsite'    => '',
        'version'       => '1.0',
        'compatibility' => '18*',
    );
}

function opg_wol_temas_resolver(&$actividad)
{
    global $parameters, $pid_list;

    if ($actividad['activity'] !== 'showthread' || !empty($actividad['tid'])) {
        return;
    }

    $pid = isset($parameters['pid']) ? (int) $parameters['pid'] : 0;
    if ($pid > 0) {
        $pid_list[$pid] = $pid;
        $actividad['activity'] = 'showpost';
        $actividad['pid'] = $pid;
    }
}

function opg_wol_temas_ocultar(&$datos)
{
    global $mybb;

    if ((int) $mybb->usergroup['cancp'] === 1) {
        return;
    }

    $datos['location_name'] = 'Actividad privada';
    // MyBB sustituye el texto después de este hook si la página no estaba permitida.
    $datos['user_activity']['nopermission'] = 0;
}

// Ordenar por ubicación agruparía a quienes están en la misma página, aunque el texto esté oculto.
function opg_wol_temas_orden()
{
    global $mybb;

    if ((int) $mybb->usergroup['cancp'] !== 1 && $mybb->get_input('sortby') === 'location') {
        $mybb->input['sortby'] = 'username';
    }
}
