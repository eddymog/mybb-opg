<?php
/**
 * OPG - Bandas
 *
 * Registro de bandas/organizaciones (piratas, marines, CP, civiles...) en
 * op/banda.php. Este plugin:
 *  - crea/amplía las tablas mybb_op_bandas, mybb_op_banda_miembros y
 *    mybb_op_banda_invitaciones (identidad principal/secreta, rangos, barco);
 *  - inserta en la BD las plantillas op_banda_* que falten (template_sync solo
 *    actualiza plantillas existentes);
 *  - procesa el BBCode [banda=ID].
 */

if (!defined('IN_MYBB')) {
    die('Direct access not allowed.');
}

require_once MYBB_ROOT . 'inc/plugins/lib/bandas.php';
if (is_file(MYBB_ROOT . 'inc/plugins/lib/spoiler.php')) {
    require_once MYBB_ROOT . 'inc/plugins/lib/spoiler.php';
}

$plugins->add_hook('postbit', 'op_bandas_bbcode');
$plugins->add_hook('postbit_prev', 'op_bandas_bbcode');

function op_bandas_info()
{
    return array(
        'name'          => 'OPG - Tripulaciones',
        'description'   => 'Registro de tripulaciones (op/banda.php): tablas, plantillas y BBCode [banda=ID].',
        'website'       => '',
        'author'        => 'Cascabelles',
        'authorsite'    => '',
        'version'       => '1.0',
        'codename'      => 'op_bandas',
        'compatibility' => '18*',
    );
}

function op_bandas_activate()
{
    banda_schema();
    op_bandas_instalar_plantillas();
}

function op_bandas_deactivate()
{
    // Los datos de las bandas se conservan.
}

function op_bandas_instalar_plantillas()
{
    global $db;

    // Mismo set que el resto de plantillas del juego.
    $ref = $db->fetch_array($db->simple_select('templates', 'sid', "title IN ('op_banda','op_index') AND sid > 0", array('limit' => 1)));
    $sid = $ref ? (int)$ref['sid'] : -1;

    foreach (array('op_banda', 'op_banda_portada', 'op_banda_crear', 'op_banda_registro') as $t) {
        $f = MYBB_ROOT . 'templates/One_Piece_Gaiden_Templates/' . $t . '.html';
        if (!is_file($f)) continue;
        $existe = $db->fetch_array($db->simple_select('templates', 'tid', "title='" . $db->escape_string($t) . "' AND sid='$sid'"));
        if ($existe) continue;
        $db->insert_query('templates', array(
            'title'    => $db->escape_string($t),
            'template' => $db->escape_string(rtrim(file_get_contents($f))),
            'sid'      => $sid,
            'version'  => '1836',
            'dateline' => TIME_NOW,
        ));
    }
}

function op_bandas_bbcode(&$post)
{
    if (stripos($post['message'], '[banda=') === false) {
        return;
    }
    static $cache = array();
    $post['message'] = preg_replace_callback('#\[banda=(\d{1,9})\]#i', function ($m) use (&$cache) {
        $id = (int)$m[1];
        if (!isset($cache[$id])) {
            $cache[$id] = banda_render_bbcode($id);
        }
        return $cache[$id];
    }, $post['message']);
}
