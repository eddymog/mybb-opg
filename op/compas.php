<?php
/**
 * MyBB 1.8
 * Copyright 2014 MyBB Group, All Rights Reserved
 *
 * Website: http://www.mybb.com
 * License: http://www.mybb.com/about/license
 *
 */

define("IN_MYBB", 1);
define('THIS_SCRIPT', 'compas.php');
require_once "./../global.php";
require "./../inc/config.php";
require_once "./functions/op_functions.php";
global $templates, $mybb;

$query_npcs = $db->query(" SELECT * FROM `mybb_op_npcs` ORDER BY `mybb_op_npcs`.`nombre` ASC ");
// $query_npcs_usuarios = $db->query(" SELECT * FROM `mybb_op_npcs_usuarios` ORDER BY `mybb_op_npcs_usuarios`.`nombre` ASC ");
// $query_mascotas = $db->query(" SELECT * FROM `mybb_op_mascotas` ORDER BY `mybb_op_mascotas`.`nombre` ASC ");

$npcs = array();
// $npcs_usuarios = array();
// $mascotas = array();

$get_akuma = $_POST["get_akuma"];
$akuma_uid = $_POST["akuma_uid"];
$npc_input_id = $mybb->get_input('npc_id');
$action = $mybb->get_input('action');

// API para obtener datos de un NPC específico
if ($action == 'get_npc' && $npc_input_id) {
    header('Content-type: application/json');
    $npc_id = $db->escape_string($npc_input_id);
    $query_npc = $db->query("SELECT * FROM `mybb_op_npcs` WHERE `npc_id` = '$npc_id' LIMIT 1");
    
    if ($db->num_rows($query_npc) > 0) {
        $npc_data = $db->fetch_array($query_npc);
        
        // No mostrar información oculta (???)
        if (substr($npc_data['avatar1'], 0, 3) == "???") {
            $npc_data['avatar'] = '/images/op/misc/AvatarOculto_One_Piece_Gaiden_Foro_Rol.png';
        } else {
            $npc_data['avatar'] = $npc_data['avatar1'];
        }
        
        $response = array(
            'npc_id' => $npc_data['npc_id'],
            'nombre' => $npc_data['nombre'],
            'avatar' => $npc_data['avatar'],
            'color' => $npc_data['color'],
            'faccion' => $npc_data['faccion'],
            'rango' => $npc_data['rango'],
            'nivel' => $npc_data['nivel']
        );
        
        echo json_encode($response, JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode(array('error' => 'NPC no encontrado'));
    }
    return;
}

if ($get_akuma == 'true') {
    header('Content-type: application/json');
    $response = array();
    $timestamp = time();
    $akuma_post = null;

    if (substr($akuma_uid, 0, 3) == "???") {
        $response[0] = array(
            'nombre' => '¿?',
            'imagen' => '/images/op/uploads/AkumaMisteriosa_One_Piece_Gaiden_Foro_Rol.png',
            'timestamp' => $timestamp
        );
    } else {
        $query_akuma_post = $db->query(" SELECT * FROM mybb_op_akumas WHERE akuma_id='$akuma_uid' "); 
        while ($f = $db->fetch_array($query_akuma_post)) { $akuma_post = $f; }
    
        $response[0] = array(
            'nombre' => $akuma_post['nombre'],
            'imagen' => $akuma_post['imagen'],
            'timestamp' => $timestamp
        );
    }

    echo json_encode($response); 
    return;
}

// while ($q = $db->fetch_array($query_npcs_usuarios)) {
//     array_push($npcs_usuarios, $q);
//     array_push($npcs, $q);
// }

// while ($q = $db->fetch_array($query_mascotas)) {
//     array_push($mascotas, $q);
//     array_push($npcs, $q);
// }

while ($npc = $db->fetch_array($query_npcs)) {

    // if (substr($npc['faccion'], 0, 3) == "???") { $npc['faccion'] = '???'; }
    if (substr($npc['raza'], 0, 3) == "???") { $npc['raza'] = '???'; }
    if (substr($npc['altura'], 0, 3) == "???") { $npc['altura'] = '???'; }
    if (substr($npc['peso'], 0, 3) == "???") { $npc['peso'] = '???'; }
    if (substr($npc['sexo'], 0, 3) == "???") { $npc['sexo'] = '???'; }
    if (substr($npc['edad'], 0, 3) == "???") { $npc['edad'] = '???'; }
    if (substr($npc['temporada'], 0, 3) == "???") { $npc['temporada'] = '???'; }
    if (substr($npc['sangre'], 0, 3) == "???") { $npc['sangre'] = '???'; }
    if (substr($npc['rango'], 0, 3) == "???") { $npc['rango'] = '???'; }
    if (substr($npc['extra'], 0, 3) == "???") { $npc['extra'] = '???'; }

    if (substr($npc['nivel'], 0, 3) == "???") { $npc['nivel'] = '?'; }
    if (substr($npc['vitalidad'], 0, 3) == "???") { $npc['vitalidad'] = '???'; }
    if (substr($npc['energia'], 0, 3) == "???") { $npc['energia'] = '???'; }
    if (substr($npc['haki'], 0, 3) == "???") { $npc['haki'] = '???'; }


    if (substr($npc['avatar1'], 0, 3) == "???") { $npc['avatar1'] = '/images/op/misc/AvatarOculto_One_Piece_Gaiden_Foro_Rol.png'; }
    if (substr($npc['avatar2'], 0, 3) == "???") { $npc['avatar2'] = '/images/op/misc/WantePerfilOculto_One_Piece_Gaiden_Foro_Rol.png'; }

    if (substr($npc['apariencia'], 0, 3) == "???") { $npc['apariencia'] = '???'; }
    if (substr($npc['personalidad'], 0, 3) == "???") { $npc['personalidad'] = '???'; }
    if (substr($npc['historia1'], 0, 3) == "???") { $npc['historia1'] = '???'; }
    if (substr($npc['historia2'], 0, 3) == "???") { $npc['historia2'] = '???'; }
    if (substr($npc['historia3'], 0, 3) == "???") { $npc['historia3'] = '???'; }

    if (substr($npc['resistencia'], 0, 3) == "???") { $npc['resistencia'] = '???'; }
    if (substr($npc['fuerza'], 0, 3) == "???") { $npc['fuerza'] = '???'; }
    if (substr($npc['destreza'], 0, 3) == "???") { $npc['destreza'] = '???'; }
    if (substr($npc['agilidad'], 0, 3) == "???") { $npc['agilidad'] = '???'; }
    if (substr($npc['voluntad'], 0, 3) == "???") { $npc['voluntad'] = '???'; }
    if (substr($npc['control_akuma'], 0, 3) == "???") { $npc['control_akuma'] = '???'; }
    if (substr($npc['reflejos'], 0, 3) == "???") { $npc['reflejos'] = '???'; }
    if (substr($npc['punteria'], 0, 3) == "???") { $npc['punteria'] = '???'; }
    if (substr($npc['vitalidad'], 0, 3) == "???") { $npc['vitalidad'] = '???'; }
    if (substr($npc['energia'], 0, 3) == "???") { $npc['energia'] = '???'; }
    if (substr($npc['haki'], 0, 3) == "???") { $npc['haki'] = '???'; }

    if (substr($npc['hao'], 0, 3) == "???") { $npc['hao'] = '???'; }
    if (substr($npc['kenbun'], 0, 3) == "???") { $npc['kenbun'] = '???'; }
    if (substr($npc['buso'], 0, 3) == "???") { $npc['buso'] = '???'; }
    if (substr($npc['estilo_combate'], 0, 3) == "???") { $npc['estilo_combate'] = '???'; }

    array_push($npcs, $npc);
}

$npcs_json = json_encode($npcs);

// Verificar si el usuario tiene NPCs/mascotas propios (npc_id comienza con {uid}-)
$escaped_uid = $db->escape_string($g_uid);
$query_own_npc = $db->query("SELECT npc_id FROM mybb_op_npcs WHERE npc_id LIKE '{$escaped_uid}-%' LIMIT 1");
$g_has_own_npc = ($g_uid > 0 && $db->num_rows($query_own_npc) > 0);
// $npcs_usuarios_json = json_encode($npcs_usuarios);

// ── Árbol jerárquico de facciones ────────────────────────────────────────────
// La forma de cada árbol sigue las guías de facción (op/punkrecords): no es una
// lista lineal (el Gobierno Mundial se ramifica bajo el Gorosei y la Marina tiene
// cargos especiales aparte), así que se define aquí. De mybb_op_facciones_rangos
// solo se usan los valores/nombres para reconocer el rango de cada personaje.
// Se colocan los personajes de jugador (fichas aprobadas; los muertos, marcados) y los NPCs
// no mascota con rango visible.

$jerarquia_facciones = array(
    'Marina'         => array('titulo' => 'Marina',                  'alias' => array('marina')),
    'CipherPol'      => array('titulo' => 'Gobierno Mundial',        'alias' => array('cipherpol', 'cp', 'gobierno', 'gobiernomundial', 'gm')),
    'Revolucionario' => array('titulo' => 'Ejército Revolucionario', 'alias' => array('revolucionario', 'revolucionarios', 'revo', 'ejercitorevolucionario')),
);

// Rangos de cada facción: valor => [nombre que se muestra, alias de texto con que puede venir escrito].
// Los valores que no están en la tabla de rangos (GM*, Gorosei) son cargos que de momento solo
// pueden tener los NPCs; si se añaden a la tabla con ese mismo valor se reconocerán también en fichas.
$jerarquia_rangos_def = array(
    'Marina' => array(
        'ReclutaM' => array('Recluta', array()),
        'SoldadoM' => array('Soldado Raso', array('soldado')),
        'SargentoM' => array('Sargento', array()),
        'Suboficial' => array('Suboficial', array()),
        'Alferez' => array('Alférez', array()),
        'Teniente' => array('Teniente', array()),
        'ComandanteM' => array('Comandante', array()),
        'Capitan' => array('Capitán', array()),
        'Comodoro' => array('Comodoro', array()),
        'ContraAlmirante' => array('Contralmirante', array('contraalmirante')),
        'Vicealmirante' => array('Vicealmirante', array()),
        'Almirante' => array('Almirante', array()),
        'AlmiranteFlota' => array('Almirante de Flota', array()),
        'Instructor' => array('Instructor', array()),
        'Inspector' => array('Inspector General', array('inspector')),
        'HeroeDeLaMarina' => array('Héroe de la Marina', array('heroe')),
    ),
    'CipherPol' => array(
        'CP1' => array('CP1', array()), 'CP2' => array('CP2', array()), 'CP3' => array('CP3', array()),
        'CP4' => array('CP4', array()), 'CP5' => array('CP5', array()), 'CP6' => array('CP6', array()),
        'CP7' => array('CP7', array()), 'CP8' => array('CP8', array()), 'CP9' => array('CP9', array()),
        'CPComisario' => array('Comisario de Cipher Pol', array('comisario')),
        'CPAegis0' => array('CP Aigis Zero', array('cp0', 'cpaegis0', 'aigiszero', 'cpaigis0')),
        'CPMasquerade' => array('CP Aigis Zero Masquerade', array('cp0masquerade', 'masquerade', 'cpaegis0masquerade')),
        'CPComandanteEjecutivo' => array('Comandante Ejecutivo', array()),
        'GMEspadaDevota' => array('Espada Devota de Dios', array('espadadevota')),
        'CPCaballeroDivino' => array('Caballero de Dios', array('caballerodivino', 'caballerosdedios')),
        'GMCaballeroComandante' => array('Comandante de los Caballeros de Dios', array('comandantedeloscaballeros')),
        'CPComandanteSupremo' => array('Comandante Supremo de los Caballeros de Dios', array('comandantesupremo')),
        'GMComandanteJefe' => array('Comandante en Jefe', array()),
        'Gorosei' => array('Gorosei', array('cincoancianos')),
        'GMOculto' => array('???', array()),
    ),
    'Revolucionario' => array(
        'ReclutaR' => array('Recluta', array()),
        'SoldadoR' => array('Soldado', array('soldadoraso')),
        'SargentoR' => array('Sargento', array()),
        'AgenteR' => array('Agente', array()),
        'Oficial' => array('Oficial', array()),
        'Mariscal' => array('Mariscal', array('mariscalrevolucionario')),
        'General' => array('General', array()),
        'ComandanteAdjunto' => array('Comandante Adjunto', array()),
        'ComandanteR' => array('Comandante', array('comandanterevolucionario')),
        'JefePersonal' => array('Jefe de Personal', array()),
        'ComandanteSupremo' => array('Comandante Supremo', array()),
    ),
);

// Rangos secretos según las guías: sólo el staff ve quién los ocupa.
$jerarquia_secretos = array('CP9', 'CPAegis0', 'CPMasquerade', 'CPComandanteEjecutivo', 'GMOculto');

// Forma de cada árbol, de arriba abajo. 'cadena' = niveles (cada nivel, rangos lado a lado);
// un elemento array('seccion' => ...) es un rótulo; 'ramas' = bloques que cuelgan del último nivel;
// 'aparte' = cargos fuera de la cadena.
$jerarquia_forma = array(
    'Marina' => array(
        'cadena' => array(
            array('seccion' => 'Oficiales de Alto Rango'),
            array('AlmiranteFlota'), array('Almirante'), array('Vicealmirante'), array('ContraAlmirante'), array('Comodoro'),
            array('seccion' => 'Oficiales'),
            array('Capitan'), array('ComandanteM'), array('Teniente'), array('Alferez'),
            array('seccion' => 'Soldados de la Marina'),
            array('Suboficial'), array('SargentoM'), array('SoldadoM'), array('ReclutaM'),
        ),
        'aparte' => array('titulo' => 'Cargos especiales', 'rangos' => array('HeroeDeLaMarina', 'Inspector', 'Instructor')),
    ),
    'CipherPol' => array(
        'cadena' => array(array('GMOculto'), array('Gorosei')),
        'ramas' => array(
            array('titulo' => 'Mando militar', 'cadena' => array(array('GMComandanteJefe'))),
            array('titulo' => 'Caballeros de Dios', 'cadena' => array(
                array('CPComandanteSupremo'), array('GMCaballeroComandante'), array('CPCaballeroDivino'), array('GMEspadaDevota'),
            )),
            array('titulo' => 'Cipher Pol', 'cadena' => array(
                array('seccion' => 'Rangos secretos'),
                array('CPComandanteEjecutivo'), array('CPMasquerade'), array('CPAegis0'), array('CP9'),
                array('seccion' => 'Rango especial'),
                array('CPComisario'),
                array('seccion' => 'Rangos públicos'),
                array('CP8'), array('CP7'), array('CP6'), array('CP5'), array('CP4'), array('CP3'), array('CP2'), array('CP1'),
            )),
        ),
    ),
    'Revolucionario' => array(
        'cadena' => array(
            array('ComandanteSupremo'), array('JefePersonal'), array('ComandanteR'), array('ComandanteAdjunto'),
            array('General'), array('Mariscal'), array('Oficial'), array('AgenteR'), array('SargentoR'), array('SoldadoR'), array('ReclutaR'),
        ),
    ),
);

// Minúsculas, sin acentos ni espacios/guiones: 'Vice Almirante' == 'Vicealmirante'.
function compas_norm($texto)
{
    $t = mb_strtolower(trim((string) $texto), 'UTF-8');
    $t = strtr($t, array('á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n'));
    $t = preg_replace('/[^a-z0-9]/', '', $t);
    return str_replace('cipherpol', 'cp', $t); // 'Cipher Pol 9' == 'CP9'
}

function compas_faccion_jerarquia($faccion, $jerarquia_facciones)
{
    $n = compas_norm($faccion);
    foreach ($jerarquia_facciones as $clave => $f) {
        if ($n === compas_norm($clave) || in_array($n, $f['alias'], true)) {
            return $clave;
        }
    }
    return null;
}

// Índice por facción: texto normalizado => valor. Incluye clave, nombre de la guía, alias
// y el nombre visible que tenga el rango en la tabla de rangos (si existe).
$jerarquia_indice = array();
foreach ($jerarquia_rangos_def as $fac => $rangos) {
    foreach ($rangos as $valor => $def) {
        $jerarquia_indice[$fac][compas_norm($valor)] = $valor;
        $jerarquia_indice[$fac][compas_norm($def[0])] = $valor;
        foreach ($def[1] as $alias) {
            $jerarquia_indice[$fac][compas_norm($alias)] = $valor;
        }
    }
}
if ($db->table_exists('op_facciones_rangos')) {
    $claves_sql = "'" . implode("','", array_map(array($db, 'escape_string'), array_keys($jerarquia_facciones))) . "'";
    $q_rangos = $db->query("SELECT faccion, valor, nombre_visible FROM " . TABLE_PREFIX . "op_facciones_rangos WHERE faccion IN ({$claves_sql})");
    while ($r = $db->fetch_array($q_rangos)) {
        if (isset($jerarquia_rangos_def[$r['faccion']][$r['valor']]) && $r['nombre_visible'] !== '') {
            $n = compas_norm($r['nombre_visible']);
            if (!isset($jerarquia_indice[$r['faccion']][$n])) {
                $jerarquia_indice[$r['faccion']][$n] = $r['valor'];
            }
        }
    }
}

function compas_rango_jerarquia($fac, $rango, $jerarquia_indice)
{
    $n = compas_norm($rango);
    return ($n !== '' && isset($jerarquia_indice[$fac][$n])) ? $jerarquia_indice[$fac][$n] : null;
}

$jerarquia_miembros = array(); // facción => valor de rango ('' = no reconocido) => [miembros]

// Personajes de jugador
$q_pj = $db->query("SELECT fid, nombre, faccion, rango, avatar1, muerto FROM mybb_op_fichas WHERE aprobada_por <> 'sin_aprobar'");
while ($pj = $db->fetch_array($q_pj)) {
    $fac = compas_faccion_jerarquia($pj['faccion'], $jerarquia_facciones);
    if ($fac === null) continue;
    $valor = compas_rango_jerarquia($fac, $pj['rango'], $jerarquia_indice);
    $jerarquia_miembros[$fac][$valor ?? ''][] = array(
        'tipo' => 'usuario', 'uid' => (int) $pj['fid'], 'nombre' => $pj['nombre'],
        'avatar' => $pj['avatar1'], 'rango_texto' => $pj['rango'],
        'muerto' => (int) $pj['muerto'] === 1,
    );
}

// NPCs (oficiales y de usuario; las mascotas no tienen rango en la facción)
foreach ($npcs as $idx => $npc) {
    if (preg_match('/^\d+-PET/i', (string) $npc['npc_id'])) continue;
    if ($npc['rango'] === '???' || trim((string) $npc['rango']) === '') continue; // rango oculto: no revelarlo
    $fac = compas_faccion_jerarquia($npc['faccion'], $jerarquia_facciones);
    if ($fac === null) continue;
    $valor = compas_rango_jerarquia($fac, $npc['rango'], $jerarquia_indice);
    $jerarquia_miembros[$fac][$valor ?? ''][] = array(
        'tipo' => preg_match('/^\d+-NPC/i', (string) $npc['npc_id']) ? 'npc_usuario' : 'npc',
        'idx' => $idx, 'nombre' => $npc['nombre'], 'avatar' => $npc['avatar1'], 'rango_texto' => $npc['rango'],
    );
}

$jerarquia_ver_secretos = !empty($g_is_staff);

function compas_nodo_rango($fac, $valor, $jerarquia_rangos_def, $jerarquia_miembros, $jerarquia_secretos, $ver_secretos)
{
    $miembros = $jerarquia_miembros[$fac][$valor] ?? array();
    // Vivos primero, muertos al final; dentro de cada grupo, por nombre.
    usort($miembros, function ($a, $b) {
        $ma = !empty($a['muerto']); $mb = !empty($b['muerto']);
        if ($ma !== $mb) return $ma ? 1 : -1;
        return strcasecmp($a['nombre'], $b['nombre']);
    });
    $secreto = in_array($valor, $jerarquia_secretos, true);
    $nodo = array('valor' => $valor, 'nombre' => $jerarquia_rangos_def[$fac][$valor][0], 'secreto' => $secreto);
    if ($secreto && !$ver_secretos) {
        $nodo['clasificado'] = true;
        $nodo['miembros'] = array();
    } else {
        $nodo['miembros'] = $miembros;
    }
    return $nodo;
}

function compas_bloque($fac, $bloque, $def, $miembros, $secretos, $ver)
{
    $out = array('titulo' => $bloque['titulo'] ?? '', 'cadena' => array(), 'ramas' => array());
    foreach ($bloque['cadena'] ?? array() as $nivel) {
        if (isset($nivel['seccion'])) {
            $out['cadena'][] = array('seccion' => $nivel['seccion']);
            continue;
        }
        $fila = array();
        foreach ($nivel as $valor) {
            $fila[] = compas_nodo_rango($fac, $valor, $def, $miembros, $secretos, $ver);
        }
        $out['cadena'][] = array('rangos' => $fila);
    }
    foreach ($bloque['ramas'] ?? array() as $rama) {
        $out['ramas'][] = compas_bloque($fac, $rama, $def, $miembros, $secretos, $ver);
    }
    return $out;
}

$jerarquia = array();
foreach ($jerarquia_facciones as $fac => $info) {
    $forma = $jerarquia_forma[$fac];
    $aparte = null;
    if (!empty($forma['aparte'])) {
        $aparte = array('titulo' => $forma['aparte']['titulo'], 'rangos' => array());
        foreach ($forma['aparte']['rangos'] as $valor) {
            $aparte['rangos'][] = compas_nodo_rango($fac, $valor, $jerarquia_rangos_def, $jerarquia_miembros, $jerarquia_secretos, $jerarquia_ver_secretos);
        }
    }
    $jerarquia[] = array(
        'clave'     => $fac,
        'titulo'    => $info['titulo'],
        'arbol'     => compas_bloque($fac, $forma, $jerarquia_rangos_def, $jerarquia_miembros, $jerarquia_secretos, $jerarquia_ver_secretos),
        'aparte'    => $aparte,
        'sin_rango' => $jerarquia_ver_secretos ? ($jerarquia_miembros[$fac][''] ?? array()) : array(),
    );
}
$jerarquia_json = json_encode($jerarquia, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_INVALID_UTF8_SUBSTITUTE);
if ($jerarquia_json === false) $jerarquia_json = '[]';

$debugFile = dirname(__FILE__) . '/error_compas_debug.log';

function compas_debug_log($templateName, $templateContent, $e, $debugFile) {
    $errLine = $e->getLine();
    $lines = explode("\n", $templateContent);
    $start = max(0, $errLine - 4);
    $end   = min(count($lines) - 1, $errLine + 2);
    $snippet = '';
    for ($i = $start; $i <= $end; $i++) {
        $marker = ($i === $errLine - 1) ? ' >>> ' : '     ';
        $snippet .= $marker . ($i + 1) . ': ' . $lines[$i] . "\n";
    }
    $log = "[" . date('c') . "] TEMPLATE: {$templateName}\n"
         . "ERROR: " . $e->getMessage() . "\n"
         . "SNIPPET:\n" . $snippet . "\n";
    @file_put_contents($debugFile, $log, FILE_APPEND);
}

// Catálogo de disciplinas (BD, ver OPG Catálogos) para que op_compas_script.html
// genere su propia rejilla de disciplinas dinámicamente, igual que
// op/personaje.php hace para op_ficha_belico.html.
$op_disciplinas_catalogo_json = function_exists('op_ficha_disciplinas_catalogo')
    ? json_encode(op_ficha_disciplinas_catalogo(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    : '[]';

// Evaluar en el scope principal para que {$op_compas_css} y {$op_compas_script}
// estén disponibles cuando se evalúe op_compas.
try {
    $_tpl_css = $templates->get("op_compas_css");
    eval("\$op_compas_css = \"" . $_tpl_css . "\";");
} catch (Throwable $e) {
    compas_debug_log('op_compas_css', $_tpl_css, $e, $debugFile);
    header($_SERVER['SERVER_PROTOCOL'] . ' 500 Internal Server Error', true, 500);
    echo 'Internal Server Error.'; exit;
}

try {
    $_tpl_script = $templates->get("op_compas_script");
    eval("\$op_compas_script = \"" . $_tpl_script . "\";");
} catch (Throwable $e) {
    compas_debug_log('op_compas_script', $_tpl_script, $e, $debugFile);
    header($_SERVER['SERVER_PROTOCOL'] . ' 500 Internal Server Error', true, 500);
    echo 'Internal Server Error.'; exit;
}

try {
    $_tpl_compas = $templates->get("op_compas");
    eval("\$page = \"" . $_tpl_compas . "\";");
    output_page($page);
} catch (Throwable $e) {
    compas_debug_log('op_compas', $_tpl_compas, $e, $debugFile);
    header($_SERVER['SERVER_PROTOCOL'] . ' 500 Internal Server Error', true, 500);
    echo 'Internal Server Error.'; exit;
} 

// if ($g_is_staff) {
//     eval("\$page = \"".$templates->get("op_npcs")."\";");
//     output_page($page); 
// } else {
//     $mensaje_redireccion = "No puedes acceder a esta página aún.";
//     eval("\$page = \"".$templates->get("op_redireccion")."\";");
//     output_page($page);
// }


