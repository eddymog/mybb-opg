<?php
/**
 * Staff - Modo espejo.
 *
 * Exclusivo de las cuentas de OP_MODO_ESPEJO_ADMIN_UIDS (10, 315 y 850): permite reflejar la sesion de cualquier usuario
 * para debug, sin tocar su contrasena. Ver docs/100_Requirements_ModoEspejo.md,
 * docs/200_DesignPlan_ModoEspejo.md y docs/300_ImplementationPlan_ModoEspejo.md.
 */

define("IN_MYBB", 1);
define('THIS_SCRIPT', 'modo_espejo.php');
require_once "./../../global.php";
require_once "./../functions/op_functions.php";
require_once MYBB_ROOT . 'inc/plugins/op_modo_espejo.php';

global $templates, $mybb, $db;

$accion = $mybb->get_input('accion', MyBB::INPUT_STRING);

// "volver" se procesa ANTES del gate de permisos: durante el modo espejo
// el uid activo ya no es el de la cuenta autorizada, es el del usuario objetivo.
if ($mybb->request_method == 'post' && $accion === 'volver') {
    verify_post_check($mybb->get_input('my_post_key'));

    $retorno = op_modo_espejo_parsear_retorno($mybb->cookies[OP_MODO_ESPEJO_COOKIE_RETORNO] ?? '');
    $objetivoUidQueSeDejaba = (int) $mybb->user['uid'];

    my_unsetcookie(OP_MODO_ESPEJO_COOKIE_RETORNO);
    my_unsetcookie(OP_MODO_ESPEJO_COOKIE_ACTIVO);

    if ($retorno && op_modo_espejo_loginkey_admin_valido($retorno['admin_uid'], $retorno['admin_loginkey'])) {
        my_setcookie('mybbuser', $retorno['mybbuser_original'], 0, true);
        log_audit(
            $retorno['admin_uid'],
            'FID ' . $retorno['admin_uid'],
            '[ModoEspejo][Finalizado]',
            "Se dejo de reflejar FID {$objetivoUidQueSeDejaba}."
        );
    } else {
        my_unsetcookie('mybbuser');
    }

    header('Location: ' . $mybb->settings['bburl'] . '/index.php');
    exit;
}

if (!op_modo_espejo_es_admin($mybb->user['uid'])) {
    eval("\$page = \"".$templates->get("sin_permisos")."\";");
    output_page($page);
    exit;
}

function me_html($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

if ($mybb->request_method == 'post' && $accion === 'activar') {
    verify_post_check($mybb->get_input('my_post_key'));

    $objetivoFid = (int) $mybb->get_input('objetivo_fid', MyBB::INPUT_INT);
    $error = '';
    if ($objetivoFid <= 0) {
        $error = 'Falta el FID objetivo.';
    } elseif ($objetivoFid === (int) $mybb->user['uid']) {
        $error = 'No se puede activar el modo espejo sobre la propia cuenta.';
    } elseif (op_modo_espejo_es_admin($objetivoFid)) {
        // Reflejar otra cuenta autorizada daría sus permisos y su loginkey en la cookie de retorno.
        $error = 'No se puede activar el modo espejo sobre otra cuenta con acceso al modo espejo.';
    }

    $objetivo = null;
    if ($error === '') {
        $objetivo = $db->fetch_array($db->simple_select(
            'users', 'uid,username,loginkey', "uid='{$objetivoFid}'", array('limit' => 1)
        ));
        if (!$objetivo) {
            $error = 'Ese FID no existe.';
        }
    }

    if ($error === '') {
        $expiraEn = TIME_NOW + OP_MODO_ESPEJO_TTL;
        $retornoValor = $mybb->cookies['mybbuser'] . '|' . $expiraEn;

        my_setcookie(OP_MODO_ESPEJO_COOKIE_RETORNO, $retornoValor, OP_MODO_ESPEJO_TTL, true);
        my_setcookie(OP_MODO_ESPEJO_COOKIE_ACTIVO, $objetivo['uid'] . '|' . $objetivo['username'] . '|' . $expiraEn, OP_MODO_ESPEJO_TTL, true);
        my_setcookie('mybbuser', $objetivo['uid'] . '_' . $objetivo['loginkey'], OP_MODO_ESPEJO_TTL, true);

        log_audit(
            (int) $mybb->user['uid'],
            $mybb->user['username'],
            '[ModoEspejo][Activado]',
            "Objetivo: FID {$objetivo['uid']} ({$objetivo['username']}). Expira: " . my_date('d/m/Y H:i', $expiraEn) . '.'
        );

        header('Location: ' . $mybb->settings['bburl'] . '/index.php');
        exit;
    }
}

$ya_activo = !empty($mybb->cookies[OP_MODO_ESPEJO_COOKIE_ACTIVO]);
$me_objetivo_actual = '';
if ($ya_activo) {
    list(, $me_objetivo_actual) = array_pad(explode('|', $mybb->cookies[OP_MODO_ESPEJO_COOKIE_ACTIVO], 2), 2, '');
}
$me_objetivo_actual_esc = me_html($me_objetivo_actual);
$me_error_esc = isset($error) && $error !== '' ? me_html($error) : '';
$post_key = generate_post_check();

eval("\$page = \"".$templates->get("staff_modo_espejo")."\";");
output_page($page);
