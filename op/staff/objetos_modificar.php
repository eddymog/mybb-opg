<?php
/**
 * Staff - Crear / modificar objetos
 *
 * Catálogo de mybb_op_objetos: ~30 campos repartidos en Identificación,
 * Información básica, comercial, de crafteo y técnica. La cascada de
 * categoría → subcategoría y la validación de esos dos combos siguen
 * viviendo en JS al final del template (staff_objetos_modificar.html), sin
 * tocar — es lógica de datos del juego, no de estilo.
 *
 * Reescrito por 2 problemas reales que tenía:
 * 1. Inyección SQL en casi todos los campos: solo `descripcion` pasaba por
 *    addslashes(); el resto (nombre, categoría, tier, oficio, crafteo_usuarios,
 *    los dos objeto_id...) se armaba directo en el UPDATE/INSERT sin escapar
 *    nada. Ahora todo pasa por $db->escape_string().
 * 2. CSRF: el <form> no llevaba my_post_key y el PHP nunca lo pedía — sobre
 *    una tabla que define atributos/precios de items del juego, eso es
 *    manipulación de economía vía un staff logueado sin que se dé cuenta.
 */

define("IN_MYBB", 1);
define('THIS_SCRIPT', 'objetos_modificar.php');
require_once "./../../global.php";
require_once "./../functions/op_functions.php";
require_once MYBB_ROOT . 'inc/plugins/lib/objetos_cambios.php';

global $templates, $mybb, $db;
$uid = (int) $mybb->user['uid'];

if (!is_mod($uid) && !is_staff($uid)) {
    $mensaje_redireccion = "No tienes acceso para entrar a esta página. ¿Seguro no te perdiste?";
    eval("\$page = \"".$templates->get("op_redireccion")."\";");
    output_page($page);
    exit;
}

define('OBJETOS_MSG_COOKIE', 'objetos_msg');

// ── Typeahead: catálogo con cientos de objetos, así que la búsqueda pega al
// servidor en vez de mandar todo el listado al cliente (datalist/chips no
// escala ahí). Busca por id o nombre, de solo lectura, sin CSRF porque no
// escribe nada — el permiso de arriba ya lo cubre.
if ($mybb->get_input('buscar_objeto', MyBB::INPUT_STRING) !== '') {
    header('Content-Type: application/json; charset=utf-8');
    $q = trim($mybb->get_input('buscar_objeto', MyBB::INPUT_STRING));
    $like = $db->escape_string(addcslashes($q, '%_'));
    $resultados = array();
    $query = $db->query("SELECT objeto_id, nombre FROM `mybb_op_objetos` WHERE objeto_id LIKE '%{$like}%' OR nombre LIKE '%{$like}%' ORDER BY nombre LIMIT 20");
    while ($r = $db->fetch_array($query)) {
        $resultados[] = array('id' => $r['objeto_id'], 'nombre' => $r['nombre']);
    }
    echo json_encode($resultados, JSON_UNESCAPED_UNICODE);
    exit;
}

// Campos de texto/número que se guardan tal cual (todo llega como string desde
// el form; los "numéricos" también, la tabla los castea sola al insertar).
$OBJETOS_CAMPOS = array(
    'categoria', 'subcategoria', 'tier', 'imagen_id', 'imagen_avatar',
    'berries', 'berriesCrafteo', 'cantidadMaxima', 'dano', 'bloqueo', 'efecto',
    'exclusivo', 'invisible', 'espacios', 'crafteo_usuarios', 'desbloquear',
    'oficio', 'tiempo_creacion', 'nivel', 'requisitos', 'escalado', 'editable',
    'comerciable', 'alcance', 'negro', 'negro_berries', 'fusion_tipo',
    'engastes', 'imagen',
);

function objetos_url($id = '')
{
    return 'objetos_modificar.php' . ($id !== '' ? '?objeto_id=' . rawurlencode($id) : '');
}

// ── Guardado con historial (#43) ─────────────────────────────────────────────
// Secuencia: leer las filas de partida, abrir un registro pendiente por fila
// con cambios, escribir el objeto (UPDATE o INSERT de siempre), mover el
// inventario si es un renombre (despues del UPDATE) y cerrar cada registro.
// Si un registro no se puede abrir, no se escribe nada. Vive entre marcadores
// para que tests/objetos/modificar_db.php ejecute este mismo codigo.

// <objetos_guardar>
function objetos_guardar($db, $campos, $objeto_id_old, $objeto_id_new, $meta)
{
    $err = function ($texto) { return array('tipo' => 'err', 'texto' => $texto); };

    $inicio = $objeto_id_old !== '' ? $objeto_id_old : $objeto_id_new;
    $filas = opg_objetos_registro_filas($db, $inicio);
    if (!$filas && $objeto_id_old !== '' && $objeto_id_old !== $objeto_id_new) {
        // El ID viejo ya no existe: se edita el objeto que tenga el ID nuevo, como hasta ahora.
        $inicio = $objeto_id_new;
        $filas = opg_objetos_registro_filas($db, $inicio);
    }
    $es_rename = $filas && $objeto_id_old !== '' && $objeto_id_old !== $objeto_id_new
        && $inicio === $objeto_id_old;

    if ($es_rename) {
        // Un ID nuevo que ya usa otra fila crearia un duplicado.
        $propios = array();
        foreach ($filas as $f) {
            $propios[] = (int) $f['id'];
        }
        $q = $db->query("SELECT `id` FROM `mybb_op_objetos` WHERE `objeto_id` = '" . $db->escape_string($objeto_id_new)
            . "' AND `id` NOT IN (" . implode(',', $propios) . ") LIMIT 1");
        if ($q && $db->fetch_array($q)) {
            return $err('Ya existe otro objeto con el ID ' . $objeto_id_new . '.');
        }
        // Con otro ID (no solo mayusculas) el inventario nuevo chocaria con la clave unica (objeto_id, uid).
        if (opg_objetos_clave_id($objeto_id_old) !== opg_objetos_clave_id($objeto_id_new)) {
            $q = $db->query("SELECT COUNT(*) AS n FROM `mybb_op_inventario` WHERE `objeto_id` = '" . $db->escape_string($objeto_id_new) . "'");
            $r = $q ? $db->fetch_array($q) : null;
            if ($r && (int) $r['n'] > 0) {
                return $err('Hay inventarios con el ID ' . $objeto_id_new . '; revísalos antes de renombrar.');
            }
        }
    }

    $esperado = $campos;
    $esperado['objeto_id'] = $objeto_id_new;

    // Registros a abrir: uno por fila con cambios esperados (calculado antes, porque abrir() devuelve 0
    // tanto si no hay cambios como si falla el registro).
    $con_cambios = array();
    foreach ($filas as $fila) {
        $despues = $fila;
        foreach (opg_objetos_cambio_campos() as $col => $info) {
            if (array_key_exists($col, $esperado)) {
                $despues[$col] = $esperado[$col];
            }
        }
        if (opg_objetos_cambio_construir($fila, $despues, array('id' => (int) $fila['id'])) !== null) {
            $con_cambios[] = $fila;
        }
    }
    if ($filas && !$con_cambios) {
        return array('tipo' => 'ok', 'texto' => 'No había cambios que guardar.');
    }

    $abiertos = array();
    $fallo = false;
    if (!$filas) {
        $aud = opg_objetos_registro_abrir($db, null, $esperado, $meta);
        if ($aud > 0) {
            $abiertos[] = array('audit' => $aud, 'antes' => null);
        } else {
            $fallo = true;
        }
    }
    foreach ($con_cambios as $fila) {
        $aud = opg_objetos_registro_abrir($db, $fila, $esperado, $meta);
        if ($aud > 0) {
            $abiertos[] = array('audit' => $aud, 'antes' => $fila);
        } else {
            $fallo = true;
            break;
        }
    }
    if ($fallo) {
        // Los registros ya abiertos se cierran: sin escritura previa quedan como "sin_cambios".
        foreach ($abiertos as $a) {
            opg_objetos_registro_cerrar($db, $a['audit'], $a['antes'], $a['antes'] ? (int) $a['antes']['id'] : 0);
        }
        return $err('No se pudo registrar el cambio; no se ha guardado nada.');
    }

    $set = array();
    foreach ($campos as $col => $val) {
        $set[] = "`{$col}`='" . $db->escape_string($val) . "'";
    }
    $set[] = "`objeto_id`='" . $db->escape_string($objeto_id_new) . "'";

    $id_nuevo = 0;
    if ($filas) {
        $db->query("UPDATE `mybb_op_objetos` SET " . implode(', ', $set) . " WHERE `objeto_id`='" . $db->escape_string($inicio) . "'");
        if ($es_rename) {
            $db->query("UPDATE `mybb_op_inventario` SET `objeto_id`='" . $db->escape_string($objeto_id_new) . "' WHERE objeto_id='" . $db->escape_string($objeto_id_old) . "'");
        }
    } else {
        $cols = array('objeto_id');
        $vals = array("'" . $db->escape_string($objeto_id_new) . "'");
        foreach ($campos as $col => $val) {
            $cols[] = $col;
            $vals[] = "'" . $db->escape_string($val) . "'";
        }
        $db->query("INSERT INTO `mybb_op_objetos` (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', $vals) . ")");
        $id_nuevo = (int) $db->insert_id();
    }

    foreach ($abiertos as $a) {
        opg_objetos_registro_cerrar($db, $a['audit'], $a['antes'], $a['antes'] ? (int) $a['antes']['id'] : $id_nuevo);
    }
    return array('tipo' => 'ok', 'texto' => 'Objeto guardado.');
}
// </objetos_guardar>

// ── Retirada con historial (#45) ─────────────────────────────────────────────
// Retirar un objeto = renombrarlo a BORR + su ID y pasarlo a la categoria "borrada" (como hacia
// objetos_crear.php). Se localiza por id interno; el registro se abre antes y se cierra despues.
// No toca mybb_op_inventario. Vive entre marcadores para que tests/objetos/retirar_db.php la ejecute.

// <objetos_retirar>
/** Comprueba que se puede retirar. Devuelve array('err' => texto) o array('fila' => fila, 'destino' => 'BORR...'). */
function objetos_retirar_validar($db, $id_interno)
{
    $fila = (int) $id_interno > 0 ? opg_objetos_registro_fila($db, (int) $id_interno) : null;
    if ($fila === null) {
        return array('err' => 'No se ha encontrado el objeto que se quería retirar.');
    }
    $categoria = strtolower(trim((string) $fila['categoria']));
    if (strncmp(opg_objetos_clave_id(trim((string) $fila['objeto_id'])), 'BORR', 4) === 0 || $categoria === 'borrada') {
        return array('err' => 'Este objeto ya está retirado (su ID empieza por BORR). No se ha cambiado nada.');
    }
    $destino = 'BORR' . $fila['objeto_id'];
    if (opg_objetos_id_ocupado($db, $destino, (int) $fila['id'])) {
        return array('err' => 'Ya existe un objeto retirado con el ID ' . htmlspecialchars($destino, ENT_QUOTES, 'UTF-8') . '; cambia antes ese ID.');
    }
    return array('fila' => $fila, 'destino' => $destino);
}

function objetos_retirar($db, $id_interno, $meta)
{
    $v = objetos_retirar_validar($db, $id_interno);
    if (isset($v['err'])) {
        return array('tipo' => 'err', 'texto' => $v['err']);
    }
    $fila = $v['fila'];
    $destino = $v['destino'];

    $aud = opg_objetos_registro_abrir($db, $fila, array('objeto_id' => $destino, 'categoria' => 'borrada'), $meta);
    if ($aud <= 0) {
        return array('tipo' => 'err', 'texto' => 'No se pudo registrar el cambio; no se ha guardado nada.');
    }
    $db->query("UPDATE `mybb_op_objetos` SET `objeto_id`='" . $db->escape_string($destino) . "', `categoria`='borrada' WHERE `id`=" . (int) $fila['id']
        . " AND `objeto_id`='" . $db->escape_string($fila['objeto_id']) . "'");
    opg_objetos_registro_cerrar($db, $aud, $fila, (int) $fila['id']);

    return array('tipo' => 'ok', 'texto' => 'Objeto «' . htmlspecialchars((string) $fila['nombre'], ENT_QUOTES, 'UTF-8') . '» retirado. Ahora figura como '
        . htmlspecialchars($destino, ENT_QUOTES, 'UTF-8') . ' en la categoría «borrada».');
}
// </objetos_retirar>

// ── POST: crear/modificar ────────────────────────────────────────────────────

$retirar_confirmar = '';

// ── POST: retirar (dos pasos: sin confirmar=1 solo se muestra el aviso y no se escribe nada) ──
if ($mybb->request_method == 'post' && $mybb->get_input('accion', MyBB::INPUT_STRING) === 'retirar') {
    verify_post_check($mybb->get_input('my_post_key'));

    $id_interno = $mybb->get_input('id_interno', MyBB::INPUT_INT);
    $objeto_id_actual = trim($mybb->get_input('objeto_id', MyBB::INPUT_STRING));
    $v = objetos_retirar_validar($db, $id_interno);

    if (isset($v['err'])) {
        $resultado = array('tipo' => 'err', 'texto' => $v['err']);
    } elseif ($mybb->get_input('confirmar', MyBB::INPUT_INT) !== 1) {
        $resultado = null;
        $retirar_confirmar = '1'; // sigue al formulario de abajo, que pinta la confirmacion
    } else {
        $resultado = objetos_retirar($db, $id_interno, array(
            'origen'   => 'objetos_modificar',
            'uid'      => $uid,
            'username' => (string) $mybb->user['username'],
        ));
    }

    if ($resultado !== null) {
        my_setcookie(OBJETOS_MSG_COOKIE, base64_encode(json_encode(array('tipo' => $resultado['tipo'], 'texto' => $resultado['texto']))), 15, true);
        $destino_url = $resultado['tipo'] === 'ok' ? 'BORR' . $v['fila']['objeto_id'] : $objeto_id_actual;
        header('Location: ' . objetos_url($destino_url));
        exit;
    }
}

if ($mybb->request_method == 'post' && $retirar_confirmar === '') {
    verify_post_check($mybb->get_input('my_post_key'));

    $objeto_id_old = trim($mybb->get_input('objeto_id_old', MyBB::INPUT_STRING));
    $objeto_id_new = trim($mybb->get_input('objeto_id', MyBB::INPUT_STRING));
    $nombre        = trim($mybb->get_input('nombre', MyBB::INPUT_STRING));
    $descripcion   = trim($mybb->get_input('descripcion', MyBB::INPUT_STRING));
    $categoria     = trim($mybb->get_input('categoria', MyBB::INPUT_STRING));
    $subcategoria  = trim($mybb->get_input('subcategoria', MyBB::INPUT_STRING));

    $error = '';
    $mensaje_ok = 'Objeto guardado.';
    if ($objeto_id_new === '') { $error = 'El objeto ID es obligatorio.'; }
    elseif ($nombre === '') { $error = 'El nombre es obligatorio.'; }
    elseif ($categoria === '') { $error = 'La categoría es obligatoria.'; }
    elseif ($subcategoria === '') { $error = 'La subcategoría es obligatoria.'; }
    elseif ($descripcion === '') { $error = 'La descripción es obligatoria.'; }

    if ($error === '') {
        $campos = array('nombre' => $nombre, 'descripcion' => $descripcion, 'categoria' => $categoria, 'subcategoria' => $subcategoria);
        foreach ($OBJETOS_CAMPOS as $campo) {
            $campos[$campo] = trim($mybb->get_input($campo, MyBB::INPUT_STRING));
        }

        $resultado = objetos_guardar($db, $campos, $objeto_id_old, $objeto_id_new, array(
            'origen'   => 'objetos_modificar',
            'uid'      => $uid,
            'username' => (string) $mybb->user['username'],
        ));
        if ($resultado['tipo'] === 'err') {
            $error = $resultado['texto'];
        } else {
            $mensaje_ok = $resultado['texto'];
        }
    }

    my_setcookie(OBJETOS_MSG_COOKIE, base64_encode(json_encode(array(
        'tipo'  => $error !== '' ? 'err' : 'ok',
        'texto' => $error !== '' ? $error : $mensaje_ok,
    ))), 15, true);
    header('Location: ' . objetos_url($error !== '' ? $objeto_id_old : $objeto_id_new));
    exit;
}

// ── GET: formulario ──────────────────────────────────────────────────────────

$objeto_id = trim($mybb->get_input('objeto_id', MyBB::INPUT_STRING));
$post_key = generate_post_check();

$msg_ok = '';
$msg_err = '';
if (!empty($mybb->cookies[OBJETOS_MSG_COOKIE])) {
    $msg = json_decode(base64_decode($mybb->cookies[OBJETOS_MSG_COOKIE]), true);
    if (is_array($msg) && isset($msg['tipo'], $msg['texto'])) {
        if ($msg['tipo'] === 'ok') { $msg_ok = $msg['texto']; } else { $msg_err = $msg['texto']; }
    }
    my_unsetcookie(OBJETOS_MSG_COOKIE);
}

$objeto = null;
if ($objeto_id !== '') {
    $objeto = $db->fetch_array($db->query("SELECT * FROM `mybb_op_objetos` WHERE objeto_id='" . $db->escape_string($objeto_id) . "'"));
}

if ($retirar_confirmar === '1') {
    // El segundo paso trabaja sobre el id interno recibido (puede haber IDs duplicados heredados).
    $fila_retirar = opg_objetos_registro_fila($db, $mybb->get_input('id_interno', MyBB::INPUT_INT));
    if ($fila_retirar !== null) {
        $objeto = $db->fetch_array($db->query("SELECT * FROM `mybb_op_objetos` WHERE id=" . (int) $fila_retirar['id']));
        $objeto_id = (string) $objeto['objeto_id'];
    }
}

// $objeto_esc: mismos campos, ya escapados con htmlspecialchars para pintar en
// el template (value="{$objeto_esc['x']}"). El original interpolaba {$objeto['x']}
// crudo — un nombre/descripción con comillas rompía el atributo o inyectaba HTML.
$OBJETOS_CAMPOS_FORM = array_merge(array('nombre', 'descripcion', 'categoria', 'subcategoria'), $OBJETOS_CAMPOS);
$objeto_esc = array();
foreach ($OBJETOS_CAMPOS_FORM as $campo) {
    $objeto_esc[$campo] = htmlspecialchars($objeto ? (string) $objeto[$campo] : '', ENT_QUOTES, 'UTF-8');
}
$objeto_id_esc = htmlspecialchars($objeto_id, ENT_QUOTES, 'UTF-8');

// Bloque "Retirar objeto" (#45): el boton solo al editar un objeto que existe y no esta retirado.
$retirar_boton = '';
$retirar_id_interno = 0;
$retirar_id_esc = '';
$retirar_url_cancelar = '';
if ($objeto) {
    $retirar_id_interno = (int) $objeto['id'];
    $retirar_id_esc = htmlspecialchars((string) $objeto['objeto_id'], ENT_QUOTES, 'UTF-8');
    $retirar_url_cancelar = htmlspecialchars(objetos_url((string) $objeto['objeto_id']), ENT_QUOTES, 'UTF-8');
    $ya_retirado = strncmp(opg_objetos_clave_id(trim((string) $objeto['objeto_id'])), 'BORR', 4) === 0
        || strtolower(trim((string) $objeto['categoria'])) === 'borrada';
    if ($ya_retirado) {
        $retirar_confirmar = '';
    } elseif ($retirar_confirmar === '') {
        $retirar_boton = '1';
    }
} else {
    $retirar_confirmar = '';
}

eval("\$page = \"".$templates->get("staff_objetos_modificar")."\";");
output_page($page);
