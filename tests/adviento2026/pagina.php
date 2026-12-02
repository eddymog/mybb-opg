<?php
$raiz = dirname(__DIR__, 2);
$pagina = file_get_contents($raiz . '/op/adviento2026.php');
$plantilla = file_get_contents($raiz . '/templates/One_Piece_Gaiden_Templates/op_adviento2026.html');
$javascript = file_get_contents($raiz . '/jscripts/adviento2026.js');
$tablero = $raiz . '/images/op/adviento2026/calendario-fondo.png';
$regalo = $raiz . '/images/op/adviento2026/regalo-cerrado.png';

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
ap_prueba('pagina no calcula estadisticas ocultas',
    strpos($pagina, 'opg_adviento2026_cargar_estadisticas(') === false);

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
ap_prueba('formulario progresivo real', strpos($pagina, '<form method="post"') !== false
    && strpos($pagina, 'name="my_post_key"') !== false);
ap_prueba('plantilla MyBB completa', strpos($plantilla, '{$headerinclude}') !== false
    && strpos($plantilla, '{$header}') !== false && strpos($plantilla, '{$footer}') !== false);
ap_prueba('marco habitual de op', strpos($plantilla, 'mainBackground') !== false
    && strpos($plantilla, 'secondBackground') !== false && strpos($plantilla, 'thirdBackground') !== false);
ap_prueba('calendario semantico sobre tablero proporcional', strpos($plantilla, '<ol class="adv-calendario"') !== false
    && strpos($plantilla, 'aspect-ratio: 2027 / 1520') !== false
    && strpos($pagina, '--adv-x:') !== false && strpos($pagina, '--adv-y:') !== false
    && strpos($pagina, '$posicionesColumnas = array(70, 342, 613, 885, 1157, 1428, 1700)') !== false
    && strpos($pagina, '$posicionesFilas = array(510, 677, 844, 1010, 1176)') !== false
    && strpos($plantilla, 'width: 12.68%') !== false);
ap_prueba('puertas con estado y nombre accesible', strpos($pagina, '$rotulo = \'Casilla \'') !== false
    && strpos($pagina, 'aria-label="') !== false
    && strpos($pagina, 'adv-puerta__estado') !== false && strpos($pagina, 'data-estado=') !== false);
ap_prueba('casilla abierta no muestra etiqueta redundante', strpos($pagina, "\$estado !== 'abierta'") !== false
    && strpos($javascript, '<span class="adv-puerta__estado">Abierta</span>') === false);
ap_prueba('premio abierto puede consultarse sin nueva entrega', strpos($pagina, 'adv-puerta adv-puerta--consultar') !== false
    && strpos($pagina, 'data-premio="') !== false
    && strpos($javascript, "event.target.closest('.adv-puerta--consultar')") !== false
    && strpos($javascript, "abrirDialogo(consultar.getAttribute('data-premio')") !== false
    && strpos($plantilla, '.adv-puerta--consultar:hover .adv-puerta__premio') !== false);
ap_prueba('casilla futura comunica bloqueo sin texto visible', strpos($pagina, "\$estado !== 'futura'") !== false
    && strpos($plantilla, '.adv-dia--futura .adv-puerta::after') !== false
    && strpos($plantilla, 'grayscale(.38) saturate(.58) brightness(.72)') !== false);
ap_prueba('accion real evita doble envio', strpos($pagina, 'class="btn-op btn-op--primario adv-abrir"') !== false
    && strpos($javascript, 'button.disabled = true') !== false
    && strpos($javascript, "form.dataset.submitting = 'true'") !== false);
ap_prueba('dialogo accesible y foco gestionado', strpos($plantilla, 'role="dialog"') !== false
    && strpos($plantilla, 'aria-modal="true"') !== false
    && strpos($javascript, "event.key === 'Escape'") !== false
    && strpos($javascript, 'devolverFoco') !== false);
ap_prueba('video aleatorio precede al premio', strpos($javascript, "'/images/op/adviento2026/adviento1.mp4'") !== false
    && strpos($javascript, "'/images/op/adviento2026/adviento2.mp4'") !== false
    && strpos($javascript, 'Math.floor(Math.random() * videosApertura.length)') !== false
    && strpos($javascript, 'mostrarVideoApertura(nombre, puertaAbierta || celda)') !== false
    && strpos($javascript, "addEventListener('ended', terminarVideoApertura)") !== false);
ap_prueba('fallo de video no bloquea la recompensa', strpos($javascript, "addEventListener('error', terminarVideoApertura)") !== false
    && strpos($javascript, 'videoApertura.play().catch(terminarVideoApertura)') !== false
    && strpos($plantilla, 'id="adv-video-reproductor"') !== false);
ap_prueba('video de apertura mantiene un tamano contenido', strpos($plantilla, 'width: min(620px, 90vw)') !== false
    && strpos($plantilla, 'max-height: 70vh') !== false);
ap_prueba('video usa volumen reducido y puede omitirse', strpos($javascript, 'videoApertura.volume = 0.3') !== false
    && strpos($plantilla, 'id="adv-video-cerrar"') !== false
    && strpos($plantilla, 'aria-label="Saltar animacion"') !== false
    && strpos($javascript, "cerrarVideo.addEventListener('click', terminarVideoApertura)") !== false
    && strpos($javascript, "event.key === 'Escape'") !== false);
ap_prueba('lenguaje de Adviento sin referencias de travesia', stripos($pagina, 'travesia') === false
    && stripos($pagina, 'tripulacion') === false
    && stripos($plantilla, 'travesia') === false
    && stripos($plantilla, 'tripulacion') === false
    && stripos($plantilla, 'tripulantes') === false
    && stripos($plantilla, 'camarote') === false);
ap_prueba('movimiento reducido completo', strpos($plantilla, '@media (prefers-reduced-motion: reduce)') !== false
    && strpos($javascript, 'prefers-reduced-motion: reduce') !== false
    && strpos($plantilla, '.adv-abrir::after') !== false);
ap_prueba('hover ilumina el regalo sin desplazarlo', strpos($plantilla, 'radial-gradient(circle at 50% 47%') !== false
    && strpos($plantilla, 'brightness(1.1) saturate(1.16) contrast(1.04)') !== false
    && strpos($plantilla, '.adv-abrir:hover, .adv-abrir:focus-visible { transform: none;') !== false
    && strpos($plantilla, 'translateY(-2px)') === false
    && strpos($plantilla, 'linear-gradient(90deg, transparent, rgba(255,255,255,.58), transparent)') === false);
ap_prueba('efectos limitados y pausables', strpos($javascript, 'visibilitychange') !== false
    && strpos($javascript, 'crearNieve') !== false && strpos($javascript, 'limpiarCelebracion') !== false
    && strpos($javascript, 'pausarCelebracion();') !== false
    && strpos($javascript, 'reanudarCelebracion();') !== false
    && strpos($plantilla, '.adv-is-paused .adv-destello') !== false
    && strpos($plantilla, '.adv-is-paused .adv-dia--revelada') !== false);
ap_prueba('el tablero sustituye al banner y abre la pagina',
    strpos($plantilla, 'class="adv-hero"') === false
    && strpos($plantilla, '/images/op/adviento2026/banner.webp') === false
    && preg_match('/<main class="thirdBackground[^>]*>\s*<section class="adv-calendario-marco"/', $plantilla) === 1);
ap_prueba('tablero responsive conserva alineacion y permite desplazamiento',
    strpos($plantilla, '.adv-tablero-scroll') !== false
    && strpos($plantilla, 'overflow-x: auto') !== false
    && strpos($plantilla, 'min-width: 760px') !== false
    && strpos($plantilla, 'max-width:1480px') !== false);
ap_prueba('usa exactamente los dos recursos proporcionados', is_file($tablero) && is_file($regalo)
    && strpos($plantilla, '/images/op/adviento2026/calendario-fondo.png?v=20261202') !== false
    && strpos($plantilla, '/images/op/adviento2026/regalo-cerrado.png?v=20261202') !== false);
ap_prueba('javascript solo revela la respuesta', strpos($javascript, 'payload.data.nombre') !== false
    && strpos($javascript, 'CFD002') === false && strpos($javascript, 'Cofre Dial') === false);
ap_prueba('no renderiza bloque de estadisticas', strpos($plantilla, 'adv-estadisticas') === false
    && strpos($plantilla, 'adv-metricas') === false
    && strpos($plantilla, 'adv-ranking') === false
    && strpos($plantilla, 'adv-actividad') === false
    && strpos($javascript, 'actualizarEstadisticas') === false);

echo ($fallos ? 'CON FALLOS' : 'OK') . " Adviento 2026 pagina: {$pruebas} pruebas, {$fallos} fallos\n";
exit($fallos ? 1 : 0);
