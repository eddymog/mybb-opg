<?php
$raiz = dirname(__DIR__, 2);
$pagina = file_get_contents($raiz . '/op/adviento2026.php');
$plantilla = file_get_contents($raiz . '/templates/One_Piece_Gaiden_Templates/op_adviento2026.html');

$fallos = 0;
$pruebas = 0;
function ap_prueba($nombre, $cumple)
{
    global $fallos, $pruebas;
    $pruebas++;
    if (!$cumple) {
        $fallos++;
        echo "FALLA: {$nombre}\n";
    }
}

ap_prueba('usa el uid de la sesion', strpos($pagina, "\$mybb->user['uid']") !== false
    && strpos($pagina, "get_input('uid") === false);
ap_prueba('exige ficha aprobada', strpos($pagina, 'does_ficha_exist($uid)') !== false);
ap_prueba('protege el POST con CSRF', strpos($pagina, 'verify_post_check') !== false);
ap_prueba('recalcula Madrid al reclamar', substr_count($pagina, 'opg_adviento2026_contexto_fecha()') >= 2);
ap_prueba('valida el dia antes del motor', strpos($pagina, 'opg_adviento2026_validar_reclamo') !== false);
ap_prueba('consulta una vez las completadas', substr_count($pagina, 'opg_adviento2026_entregas_completadas(') === 1);

$codigos = array('login_required', 'character_required', 'invalid_csrf', 'event_inactive',
    'invalid_day', 'wrong_day', 'already_claimed', 'claim_pending', 'delivery_failed');
foreach ($codigos as $codigo) {
    ap_prueba('contrato incluye ' . $codigo, strpos($pagina . file_get_contents(
        $raiz . '/inc/plugins/lib/adviento2026.php'
    ), "'{$codigo}'") !== false);
}
ap_prueba('contrato siempre contiene cuatro campos', strpos($pagina,
    "'success' => (bool)\$success, 'code' => (string)\$code, 'message' => (string)\$message, 'data' => \$data"
) !== false);

ap_prueba('no publica el catalogo en GET', strpos($pagina, 'opg_adviento2026_catalogo') === false
    && strpos($plantilla, 'CFD002') === false && strpos($plantilla, 'Cofre Dial') === false);
ap_prueba('escapa el contenido variable', strpos($pagina, 'htmlspecialchars') !== false);
ap_prueba('sin display_errors ni log web', strpos($pagina, 'display_errors') === false
    && strpos($pagina, 'error_log') === false);
ap_prueba('formulario progresivo real', strpos($pagina, '<form method="post">') !== false
    && strpos($pagina, 'name="my_post_key"') !== false);
ap_prueba('plantilla MyBB completa', strpos($plantilla, '{$headerinclude}') !== false
    && strpos($plantilla, '{$header}') !== false && strpos($plantilla, '{$footer}') !== false);
ap_prueba('marco habitual de op', strpos($plantilla, 'mainBackground') !== false
    && strpos($plantilla, 'secondBackground') !== false && strpos($plantilla, 'thirdBackground') !== false);

echo ($fallos ? 'CON FALLOS' : 'OK') . " Adviento 2026 pagina: {$pruebas} pruebas, {$fallos} fallos\n";
exit($fallos ? 1 : 0);
