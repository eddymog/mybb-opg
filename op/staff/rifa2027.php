<?php
/** Consola de staff de la Rifa de Año Nuevo 2027: catálogo de premios. */

define('IN_MYBB', 1);
define('THIS_SCRIPT', 'rifa2027.php');
require_once './../../global.php';
require_once './../functions/op_functions.php';
require_once MYBB_ROOT . 'inc/plugins/lib/rifa2027_catalogo.php';
require_once MYBB_ROOT . 'inc/plugins/lib/rifa2027_store.php';

global $mybb, $db, $header, $headerinclude, $footer;
$staffUid = (int)$mybb->user['uid'];
if ($staffUid <= 0 || !is_staff($staffUid)) {
    error_no_permission();
}

function rf_staff_e($valor)
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function rf_staff_mensaje($tipo, $texto)
{
    $clase = $tipo === 'ok' ? 'ok' : ($tipo === 'aviso' ? 'alerta' : 'err');
    return '<p class="aviso ' . $clase . '">' . rf_staff_e($texto) . '</p>';
}

function rf_staff_lista_errores($tipo, $titulo, $errores)
{
    if (!$errores) {
        return '';
    }
    $clase = $tipo === 'ok' ? 'ok' : ($tipo === 'aviso' ? 'alerta' : 'err');
    $items = '';
    foreach ($errores as $e) {
        $items .= '<li>' . rf_staff_e($e) . '</li>';
    }
    return '<div class="aviso ' . $clase . '"><strong>' . rf_staff_e($titulo) . '</strong><ul class="rf-lista">' . $items . '</ul></div>';
}

function rf_staff_auditar($texto)
{
    global $mybb;
    if (function_exists('log_audit')) {
        log_audit((int)$mybb->user['uid'], (string)$mybb->user['username'], '[Rifa 2027]', $texto);
    }
}

function rf_staff_pct($fraccion)
{
    return number_format($fraccion * 100, 3, ',', '.') . ' %';
}

function rf_staff_entrega_texto($premio)
{
    $etiquetas = opg_rifa_tipos_recurso();
    if ($premio['tipo'] === 'objeto') {
        $texto = $premio['objeto_id'] . ' x ' . (int)$premio['cantidad_entrega'];
    } else {
        $texto = number_format((int)$premio['cantidad_entrega'], 0, ',', '.') . ' ' . (isset($etiquetas[$premio['tipo']]) ? $etiquetas[$premio['tipo']] : $premio['tipo']);
    }
    foreach ($premio['extras'] as $extra) {
        $texto .= ' + ' . ($extra['tipo'] === 'objeto'
            ? $extra['id'] . ' x ' . (int)$extra['cantidad']
            : number_format((int)$extra['cantidad'], 0, ',', '.') . ' ' . (isset($etiquetas[$extra['tipo']]) ? $etiquetas[$extra['tipo']] : $extra['tipo']));
    }
    return $texto;
}

function rf_staff_json($datos)
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    if (!defined('RIFA_PRUEBAS')) {
        exit;
    }
}

function rf_staff_buscar_objetos($texto)
{
    global $db;
    $texto = trim((string)$texto);
    if ($texto === '' || strlen($texto) > 60) {
        return array();
    }
    $like = $db->escape_string_like($texto);
    $tabla = $db->table_prefix . 'op_objetos';
    $consulta = $db->write_query("SELECT objeto_id, nombre, tier FROM `{$tabla}` WHERE objeto_id LIKE '%{$like}%' OR nombre LIKE '%{$like}%' ORDER BY objeto_id LIMIT 15", 1);
    $filas = array();
    while ($consulta && ($fila = $db->fetch_array($consulta))) {
        $filas[] = $fila;
    }
    return $filas;
}

if (isset($_GET['buscar_objeto']) && opg_rifa_tablas_listas()) {
    $idBuscado = trim((string)$_GET['buscar_objeto']);
    $info = $idBuscado !== '' && strlen($idBuscado) <= 255 && preg_match('/^[A-Za-z0-9_\-+ ]+$/D', $idBuscado)
        ? opg_rifa_objetos_info(array($idBuscado)) : array();
    $fila = $info ? reset($info) : null;
    rf_staff_json($fila
        ? array('existe' => true, 'id' => $fila['objeto_id'], 'nombre' => trim((string)$fila['nombre']), 'tier' => (int)$fila['tier'])
        : array('existe' => false));
}

if (!opg_rifa_tablas_listas()) {
    $cuerpo = rf_staff_mensaje('error', 'Las tablas de la Rifa 2027 no están instaladas. Hay que ejecutar docs/rifa2027_migration.sql.');
    $estado = null;
} else {
    $cuerpo = '';
}

$mensajes = '';
$editarId = max(0, $mybb->get_input('editar', MyBB::INPUT_INT));
$formulario = array();

if (opg_rifa_tablas_listas() && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
        $mensajes .= rf_staff_mensaje('error', 'La sesión del formulario venció. Recarga la página.');
    } else {
        $accion = $mybb->get_input('action');
        $id = max(0, $mybb->get_input('id', MyBB::INPUT_INT));
        if ($accion === 'guardar_premio') {
            $formulario = array(
                'tier' => $mybb->get_input('tier'),
                'tipo' => $mybb->get_input('tipo'),
                'objeto_id' => $mybb->get_input('objeto_id'),
                'cantidad_entrega' => $mybb->get_input('cantidad_entrega'),
                'unidades' => $mybb->get_input('unidades'),
                'ilimitado' => $mybb->get_input('ilimitado'),
                'nombre' => $mybb->get_input('nombre'),
                'extras' => $mybb->get_input('extras'),
            );
            $resultado = opg_rifa_guardar_premio($formulario, $id);
            if ($resultado['ok']) {
                $p = opg_rifa_premio_por_id($resultado['id']);
                rf_staff_auditar(($id > 0 ? 'Edita' : 'Crea') . ' premio #' . (int)$resultado['id'] . ' ('
                    . ($p ? $p['nombre'] : '') . '), tier ' . $formulario['tier'] . '.');
                $mensajes .= rf_staff_mensaje('ok', $id > 0 ? 'Premio actualizado.' : 'Premio añadido.');
                $formulario = array();
                $editarId = 0;
            } else {
                $mensajes .= rf_staff_lista_errores('error', 'No se guardó el premio:', $resultado['errores']);
                $editarId = $id;
            }
        } elseif ($accion === 'borrar_premio') {
            $previo = opg_rifa_premio_por_id($id);
            $resultado = opg_rifa_borrar_premio($id);
            if ($resultado['ok']) {
                rf_staff_auditar('Borra premio #' . $id . ' (' . ($previo ? $previo['nombre'] : '') . ').');
                $mensajes .= rf_staff_mensaje('ok', 'Premio borrado.');
            } else {
                $mensajes .= rf_staff_lista_errores('error', 'No se borró el premio:', $resultado['errores']);
            }
        } elseif ($accion === 'cambiar_unidades') {
            $previo = opg_rifa_premio_por_id($id);
            $resultado = opg_rifa_cambiar_unidades($id, $mybb->get_input('unidades'));
            if ($resultado['ok']) {
                rf_staff_auditar('Cambia las unidades del premio #' . $id . ' (' . ($previo ? $previo['nombre'] : '') . ') de '
                    . ($previo ? (int)$previo['unidades_iniciales'] : 0) . ' a ' . (int)$mybb->get_input('unidades', MyBB::INPUT_INT) . '.');
                $mensajes .= rf_staff_mensaje('ok', 'Unidades actualizadas.');
            } else {
                $mensajes .= rf_staff_lista_errores('error', 'No se cambiaron las unidades:', $resultado['errores']);
            }
        } elseif ($accion === 'mover_premio') {
            $resultado = opg_rifa_mover_premio($id, $mybb->get_input('direccion'));
            if ($resultado['ok']) {
                rf_staff_auditar('Reordena premio #' . $id . ' (' . $mybb->get_input('direccion') . ').');
            } else {
                $mensajes .= rf_staff_lista_errores('error', 'No se movió el premio:', $resultado['errores']);
            }
        } elseif ($accion === 'iniciar' || $accion === 'pausar' || $accion === 'reanudar') {
            $r = $accion === 'iniciar' ? opg_rifa_iniciar() : ($accion === 'pausar' ? opg_rifa_pausar() : opg_rifa_reanudar());
            if ($r['success']) {
                rf_staff_auditar('Acción de control: ' . $accion . '.');
                $mensajes .= rf_staff_mensaje('ok', $accion === 'iniciar' ? 'La rifa está en curso. El catálogo quedó bloqueado.' : ($accion === 'pausar' ? 'La rifa está en pausa.' : 'La rifa se reanudó.'));
            } else {
                $mensajes .= is_array($r['data']) && $r['data'] ? rf_staff_lista_errores('error', $r['message'], $r['data']) : rf_staff_mensaje('error', $r['message']);
            }
        } elseif ($accion === 'conceder_iniciales') {
            $desde = max(0, $mybb->get_input('desde', MyBB::INPUT_INT));
            $r = opg_rifa_conceder_iniciales($desde, 200);
            rf_staff_auditar('Concesión inicial desde uid ' . $desde . ': ' . $r['concedidos'] . ' personas, ' . $r['papeletas'] . ' papeletas, ' . count($r['omitidos']) . ' omitidas.');
            $texto = 'Lote procesado: ' . $r['procesados'] . ' personas con Calabazas Podridas, ' . $r['concedidos'] . ' con papeletas nuevas ('
                . $r['calabazas'] . ' calabazas, ' . $r['papeletas'] . ' papeletas), ' . $r['ya_concedidos'] . ' ya concedidas antes.';
            $mensajes .= rf_staff_mensaje('ok', $texto);
            if ($r['omitidos']) {
                $lista = array();
                foreach ($r['omitidos'] as $uidOm => $nOm) {
                    $lista[] = 'Usuario ' . (int)$uidOm . ': ' . (int)$nOm . ' calabazas (sin ficha activa y aprobada)';
                }
                $mensajes .= rf_staff_lista_errores('aviso', 'Personas omitidas en este lote:', $lista);
            }
            if ($r['siguiente'] !== null) {
                $siguienteDesde = (int)$r['siguiente'];
                $mensajes .= '<form method="post" class="rf-inline"><input type="hidden" name="my_post_key" value="' . rf_staff_e($mybb->post_code) . '"><input type="hidden" name="action" value="conceder_iniciales"><input type="hidden" name="desde" value="' . $siguienteDesde . '"><button type="submit" class="btn-op">Procesar el siguiente lote</button></form>';
            } else {
                $mensajes .= rf_staff_mensaje('ok', 'Concesión inicial completa: no quedan más lotes.');
            }
        } elseif ($accion === 'revertir_canje') {
            $r = opg_rifa_revertir_canje($id);
            if ($r['success']) {
                rf_staff_auditar('Revierte canje #' . $id . ' (' . $r['data']['premio'] . ', usuario ' . (int)$r['data']['uid'] . ').');
                $mensajes .= rf_staff_mensaje('ok', $r['message']);
            } else {
                $mensajes .= rf_staff_mensaje('error', $r['message']);
            }
        } else {
            $mensajes .= rf_staff_mensaje('error', 'Acción no reconocida.');
        }
    }
}

if (opg_rifa_tablas_listas()) {
    $config = opg_rifa_config();
    $modoCatalogo = opg_rifa_catalogo_modo($config);
    $bloqueado = $modoCatalogo === 'cerrado';
    $estado = opg_rifa_estado_catalogo();
    $tiers = opg_rifa_tiers();
    $postKey = rf_staff_e($mybb->post_code);
    $acentos = array(
        'comun' => 'var(--opg-gris-bloqueado)', 'infrecuente' => 'var(--opg-verde-exito)', 'raro' => 'var(--opg-azul)',
        'mitico' => 'var(--opg-morado)', 'legendario' => 'var(--opg-dorado)',
    );

    $estadoTexto = array('sin_iniciar' => 'Sin iniciar', 'en_curso' => 'En curso', 'pausada' => 'Pausada', 'terminada' => 'Terminada');
    $cuerpo .= '<div class="rf-chips"><span class="opg-chip">Rifa: <strong>'
        . rf_staff_e($config ? ($estadoTexto[$config['estado']] ?? $config['estado']) : 'sin configuración') . '</strong></span>'
        . '<span class="opg-chip">Catálogo: <strong>' . ($modoCatalogo === 'cerrado' ? 'bloqueado (solo lectura)' : ($modoCatalogo === 'pausa' ? 'abierto con la rifa en pausa (solo altas y premios sin entregar)' : 'editable')) . '</strong></span></div>';

    $cuerpo .= $mensajes;
    $cuerpo .= rf_staff_lista_errores('error', 'El catálogo todavía no se puede usar para iniciar la rifa:', $estado['errores']);
    if ($estado['faltantes']) {
        $cuerpo .= rf_staff_lista_errores('aviso', 'Objetos que faltan por crear o revisar:', $estado['faltantes']);
    }
    if (!$estado['errores']) {
        $cuerpo .= rf_staff_mensaje('ok', 'El catálogo pasa todas las validaciones.');
    }

    /* Control de la rifa */
    $est = $config ? $config['estado'] : 'sin_iniciar';
    $formAccion = function ($accionNombre, $etiqueta, $confirmar = '', $clase = 'btn-op') use ($postKey) {
        return '<form method="post" class="rf-inline"><input type="hidden" name="my_post_key" value="' . $postKey . '"><input type="hidden" name="action" value="' . $accionNombre . '">'
            . '<button type="submit" class="' . $clase . '"' . ($confirmar !== '' ? ' onclick="return confirm(\'' . $confirmar . '\');"' : '') . '>' . $etiqueta . '</button></form>';
    };
    $botones = '';
    if ($est === 'sin_iniciar') {
        $botones .= $formAccion('iniciar', 'Iniciar la rifa', '¿Iniciar la rifa? El catálogo se bloqueará y no se podrá editar.');
    } elseif ($est === 'en_curso') {
        $botones .= $formAccion('pausar', 'Pausar', '¿Pausar la rifa? Nadie podrá canjear ni comprar hasta reanudarla.');
    } elseif ($est === 'pausada') {
        $botones .= $formAccion('reanudar', 'Reanudar');
    }
    $botones .= $formAccion('conceder_iniciales', 'Conceder papeletas iniciales (Calabazas Podridas)', '¿Conceder una papeleta por cada Calabaza Podrida? Es seguro repetirlo: nadie recibe dos veces.');
    $tCanjes = opg_rifa_tabla('canjes');
    $tCon = opg_rifa_tabla('concesiones');
    $nCanjes = (int)$db->fetch_field($db->write_query("SELECT COUNT(*) AS n FROM `{$tCanjes}` WHERE revertido = 0", 1), 'n');
    $nConcesiones = (int)$db->fetch_field($db->write_query("SELECT COALESCE(SUM(papeletas),0) AS n FROM `{$tCon}`", 1), 'n');
    $cuerpo .= '<section><h2 class="rf-seccion-titulo">Control de la rifa</h2><div class="rf-chips"><span class="opg-chip">Canjes hechos: <strong>' . $nCanjes
        . '</strong></span><span class="opg-chip">Papeletas iniciales concedidas: <strong>' . $nConcesiones . '</strong></span></div>'
        . '<p class="rf-nota">La rifa termina sola cuando se agota el último premio limitado. No hay cierre manual.</p><div class="rf-acciones-control">' . $botones . '</div></section>';

    $formRevertir = function ($canjeId) use ($postKey) {
        return '<form method="post" class="rf-inline"><input type="hidden" name="my_post_key" value="' . $postKey . '"><input type="hidden" name="action" value="revertir_canje"><input type="hidden" name="id" value="' . (int)$canjeId . '">'
            . '<button type="submit" class="opg-chip chip-peligro" onclick="return confirm(\'¿Revertir este canje? Se devuelve la papeleta y se retira el premio.\');">Revertir</button></form>';
    };

    /* Últimos canjes */
    $filasCanjes = '';
    $porPagina = 30;
    $totalCanjes = opg_rifa_total_canjes();
    $paginas = max(1, (int)ceil($totalCanjes / $porPagina));
    $pagina = min($paginas, max(1, $mybb->get_input('pagina_canjes', MyBB::INPUT_INT)));
    foreach (opg_rifa_ultimos_canjes($porPagina, ($pagina - 1) * $porPagina) as $c) {
        $rev = (int)$c['revertido'] === 1;
        $filasCanjes .= '<tr><td>#' . (int)$c['id'] . '</td><td>' . rf_staff_e(date('d/m H:i', (int)$c['fecha'])) . '</td><td>' . rf_staff_e($c['personaje'] !== null && $c['personaje'] !== '' ? $c['personaje'] : 'Usuario ' . (int)$c['uid'])
            . '</td><td>' . rf_staff_e($c['nombre']) . '</td><td>' . rf_staff_e($c['tier']) . '</td><td>'
            . ($rev ? '<span class="rf-mal">revertido</span>' : $formRevertir($c['id'])) . '</td></tr>';
    }
    $enlacePagina = function ($n, $texto, $actual = false) {
        return $actual ? '<strong class="opg-chip">' . $texto . '</strong>' : '<a class="opg-chip" href="?pagina_canjes=' . (int)$n . '#canjes">' . $texto . '</a>';
    };
    $navegacion = '';
    if ($paginas > 1) {
        $navegacion = '<nav class="rf-chips" aria-label="Páginas de canjes">'
            . ($pagina > 1 ? $enlacePagina($pagina - 1, '&laquo; Más recientes') : '');
        $ultimoMostrado = 0;
        for ($n = 1; $n <= $paginas; $n++) {
            if ($n === 1 || $n === $paginas || abs($n - $pagina) <= 2) {
                if ($n - $ultimoMostrado > 1) {
                    $navegacion .= '<span>&hellip;</span>';
                }
                $navegacion .= $enlacePagina($n, (string)$n, $n === $pagina);
                $ultimoMostrado = $n;
            }
        }
        $navegacion .= ($pagina < $paginas ? $enlacePagina($pagina + 1, 'Más antiguos &raquo;') : '') . '</nav>';
    }
    $cuerpo .= '<section id="canjes"><h2 class="rf-seccion-titulo">Canjes</h2><p class="rf-nota">Total: ' . (int)$totalCanjes . ' canjes (página ' . (int)$pagina . ' de ' . (int)$paginas . '). Cualquiera se puede revertir, también los más antiguos, si la persona aún conserva lo que recibió.</p>'
        . $navegacion . ($filasCanjes === ''
        ? '<p class="opg-vacio">Todavía no hay canjes.</p>'
        : '<div class="rf-scroll"><table class="rf-tabla"><thead><tr><th>Canje</th><th>Fecha</th><th>Personaje</th><th>Premio</th><th>Tier</th><th>Acción</th></tr></thead><tbody>' . $filasCanjes . '</tbody></table></div>')
        . $navegacion . '</section>';

    /* Resumen por tier */
    $teselas = '';
    foreach ($estado['resumen'] as $tier => $r) {
        $teselas .= '<div class="rf-tier" style="--rf-acento: ' . $acentos[$tier] . ';"><span class="rf-tier-nombre">' . rf_staff_e($r['nombre'])
            . '</span><span class="rf-tier-pct">' . (int)$r['peso'] . ' %</span><span class="rf-tier-dato">' . (int)$r['premios'] . ((int)$r['premios'] === 1 ? ' premio, ' : ' premios, ')
            . ($r['ilimitados'] ? 'ilimitados' : (int)$r['unidades'] . ((int)$r['unidades'] === 1 ? ' unidad' : ' unidades')) . '</span></div>';
    }
    $cuerpo .= '<section><h2 class="rf-seccion-titulo">Resumen por tier</h2><div class="rf-tiers">' . $teselas . '</div></section>';

    /* Premios */
    $porTier = array();
    foreach ($estado['premios'] as $p) {
        $porTier[$p['tier']][] = $p;
    }
    $tablaPremios = '';
    foreach ($tiers as $tier => $info) {
        if (empty($porTier[$tier])) {
            continue;
        }
        $tablaPremios .= '<div class="rf-grupo" style="--rf-acento: ' . $acentos[$tier] . ';"><div class="barra-op bbox rf-grupo-barra"><span class="barra-texto-op">'
            . rf_staff_e($info['nombre']) . ' (' . (int)$info['peso'] . ' %)</span></div><div class="barra-espacio-op bbox rf-grupo-cuerpo"><div class="rf-scroll"><table class="rf-tabla"><thead><tr><th>Premio</th><th>Entrega</th><th>Unidades</th><th>Probabilidad</th><th>Objeto</th>'
            . ($bloqueado ? '' : '<th>Acciones</th>') . '</tr></thead><tbody>';
        foreach ($porTier[$tier] as $p) {
            if ($p['tipo'] === 'objeto') {
                $o = isset($estado['objetos'][strtolower($p['objeto_id'])]) ? $estado['objetos'][strtolower($p['objeto_id'])] : null;
                $objetoTxt = $o ? rf_staff_e($o['nombre']) . ' (tier ' . (int)$o['tier'] . ')' : '<span class="rf-mal">NO EXISTE</span>';
            } else {
                $objetoTxt = 'recurso';
            }
            foreach ($p['extras'] as $extra) {
                if ($extra['tipo'] === 'objeto') {
                    $oe = isset($estado['objetos'][strtolower($extra['id'])]) ? $estado['objetos'][strtolower($extra['id'])] : null;
                    $objetoTxt .= '<br>' . rf_staff_e($extra['id']) . ': ' . ($oe ? rf_staff_e($oe['nombre']) : '<span class="rf-mal">NO EXISTE</span>');
                }
            }
            $acciones = '';
            $fijo = $modoCatalogo === 'pausa' && opg_rifa_premio_tiene_canjes($p['id']);
            if ($fijo) {
                $acciones = '<td class="rf-acciones"><span class="opg-chip" title="Ya se entregó: no se puede editar ni borrar, pero sí cambiar las unidades">Fijo</span>'
                    . ($p['ilimitado'] ? '' : '<form method="post" class="rf-inline"><input type="hidden" name="my_post_key" value="' . $postKey . '"><input type="hidden" name="id" value="' . (int)$p['id'] . '">'
                        . '<input type="hidden" name="action" value="cambiar_unidades"><label class="rf-unidades-mini">Unidades <input type="number" name="unidades" min="1" max="100000" value="' . (int)$p['unidades_iniciales'] . '" style="width:5em"></label> '
                        . '<button type="submit" class="opg-chip">Cambiar</button></form>') . '</td>';
            } elseif (!$bloqueado) {
                $f = '<form method="post" class="rf-inline"><input type="hidden" name="my_post_key" value="' . $postKey . '"><input type="hidden" name="id" value="' . (int)$p['id'] . '">';
                $acciones = '<td class="rf-acciones">'
                    . $f . '<input type="hidden" name="action" value="mover_premio"><input type="hidden" name="direccion" value="arriba"><button type="submit" class="opg-chip" title="Subir">&#9650;</button></form>'
                    . $f . '<input type="hidden" name="action" value="mover_premio"><input type="hidden" name="direccion" value="abajo"><button type="submit" class="opg-chip" title="Bajar">&#9660;</button></form>'
                    . '<a class="opg-chip" href="?editar=' . (int)$p['id'] . '#formulario">Editar</a>'
                    . $f . '<input type="hidden" name="action" value="borrar_premio"><button type="submit" class="opg-chip chip-peligro" onclick="return confirm(\'¿Borrar este premio?\');">Borrar</button></form></td>';
            }
            $tablaPremios .= '<tr><td><strong>' . rf_staff_e($p['nombre']) . '</strong></td><td>' . rf_staff_e(rf_staff_entrega_texto($p)) . '</td><td>'
                . ($p['ilimitado'] ? 'ilimitado' : (int)$p['unidades_iniciales']) . '</td><td>'
                . rf_staff_e(rf_staff_pct(isset($estado['probabilidades'][$p['id']]) ? $estado['probabilidades'][$p['id']] : 0)) . '</td><td>' . $objetoTxt . '</td>' . $acciones . '</tr>';
        }
        $tablaPremios .= '</tbody></table></div></div></div>';
    }
    if ($tablaPremios === '') {
        $tablaPremios = '<p class="opg-vacio">Todavía no hay premios. Añade el primero con el formulario de abajo.</p>';
    }
    $cuerpo .= '<section><h2 class="rf-seccion-titulo">Premios y probabilidades</h2><p class="rf-nota">La probabilidad de cada premio es la del tier repartida por unidades. Cambia al agotarse premios. La tabla muestra la probabilidad al inicio.</p>'
        . $tablaPremios . '</section>';

    /* Formulario */
    if (!$bloqueado) {
        if ($modoCatalogo === 'pausa') {
            $cuerpo .= '<p class="aviso alerta">Rifa en pausa: puedes añadir premios nuevos y editar o borrar los que nadie ha obtenido todavía. Los ya entregados quedan fijos (solo se pueden cambiar sus unidades, nunca por debajo de lo entregado). Los premios nuevos entran al sorteo al reanudar.</p>';
        }
        if ($editarId > 0 && !$formulario) {
            $fila = opg_rifa_premio_por_id($editarId);
            if ($fila) {
                $fila['extras'] = opg_rifa_extras($fila);
                $formulario = array(
                    'tier' => $fila['tier'], 'tipo' => $fila['tipo'], 'objeto_id' => $fila['objeto_id'],
                    'cantidad_entrega' => $fila['cantidad_entrega'], 'unidades' => $fila['unidades_iniciales'],
                    'ilimitado' => $fila['ilimitado'], 'nombre' => $fila['nombre'],
                    'extras' => opg_rifa_extras_a_texto($fila['extras']),
                );
            } else {
                $editarId = 0;
            }
        }
        $v = function ($k, $def = '') use ($formulario) { return isset($formulario[$k]) ? (string)$formulario[$k] : $def; };
        $tierActual = $v('tier', 'comun');
        $botonesTier = '';
        foreach ($tiers as $tier => $info) {
            $botonesTier .= '<button type="button" class="rf-seg-boton rf-tier-boton" data-tier="' . rf_staff_e($tier) . '" style="--rf-acento: ' . $acentos[$tier] . ';">'
                . rf_staff_e($info['nombre']) . ' <small>' . (int)$info['peso'] . ' %</small></button>';
        }
        $opcionesRecurso = '';
        foreach (opg_rifa_tipos_recurso() as $k => $etq) {
            $opcionesRecurso .= '<option value="' . rf_staff_e($k) . '">' . rf_staff_e($etq) . '</option>';
        }
        $cuerpo .= '<section id="formulario"><div class="barra-op bbox rf-barra"><span class="barra-texto-op" style="font-size: 15px;">'
            . ($editarId > 0 ? 'Editar premio #' . (int)$editarId : 'Añadir premio') . '</span><br><span class="barra-texto-op" style="font-size: 9px;">(Sigue los tres pasos: tier, qué se entrega y cuántas veces puede tocar)</span></div>'
            . '<form method="post" class="barra-espacio-op bbox rf-form" id="rf-form" data-url="?buscar_objeto=">'
            . '<input type="hidden" name="my_post_key" value="' . $postKey . '"><input type="hidden" name="action" value="guardar_premio"><input type="hidden" name="id" value="' . (int)$editarId . '">'
            . '<input type="hidden" name="tier" value="' . rf_staff_e($tierActual) . '"><input type="hidden" name="tipo" value="' . rf_staff_e($v('tipo', 'objeto')) . '">'
            . '<input type="hidden" name="cantidad_entrega" value="' . rf_staff_e($v('cantidad_entrega', '1')) . '"><input type="hidden" name="ilimitado" value="' . ($v('ilimitado') === '1' ? '1' : '') . '">'
            . '<textarea name="extras" hidden>' . rf_staff_e($v('extras')) . '</textarea>'
            . '<noscript><p class="aviso err">Esta herramienta necesita JavaScript.</p></noscript>'

            . '<fieldset class="rf-paso"><legend><span class="rf-num">1</span> ¿De qué tier es?</legend>'
            . '<div class="rf-seg" id="rf-tiers">' . $botonesTier . '</div>'
            . '<p class="rf-ayuda">Cada tier tiene un porcentaje fijo de salir. Dentro del tier, el premio sale según sus veces disponibles.</p></fieldset>'

            . '<fieldset class="rf-paso"><legend><span class="rf-num">2</span> ¿Qué se entrega?</legend>'
            . '<div class="rf-seg" id="rf-modos"><button type="button" class="rf-seg-boton" data-modo="objeto">Un objeto</button>'
            . '<button type="button" class="rf-seg-boton" data-modo="recurso">Un recurso</button>'
            . '<button type="button" class="rf-seg-boton" data-modo="pack">Pack (varios a la vez)</button></div>'
            . '<div class="rf-panel" data-panel="objeto"><div class="rf-fila-campos">'
            . '<div class="af-field"><label for="rf-objeto">ID del objeto</label><input id="rf-objeto" type="text" name="objeto_id" maxlength="255" value="' . rf_staff_e($v('objeto_id')) . '" placeholder="Ej.: CFR008" autocomplete="off"><small id="rf-objeto-estado" class="rf-estado">Escribe el ID y se comprueba solo.</small></div>'
            . '<div class="af-field"><label for="rf-cant-obj">Cada ganador recibe</label><input id="rf-cant-obj" type="number" min="1" value="1"><small>Unidades del objeto.</small></div>'
            . '</div></div>'
            . '<div class="rf-panel" data-panel="recurso"><div class="rf-fila-campos">'
            . '<div class="af-field"><label for="rf-recurso">Recurso</label><select id="rf-recurso">' . $opcionesRecurso . '</select></div>'
            . '<div class="af-field"><label for="rf-cant-rec">Cada ganador recibe</label><input id="rf-cant-rec" type="number" min="1" value="1"></div>'
            . '</div></div>'
            . '<div class="rf-panel" data-panel="pack"><div id="rf-filas"></div>'
            . '<button type="button" class="opg-chip" id="rf-mas">+ Añadir otro recurso</button>'
            . '<p class="rf-ayuda">Todo el pack se entrega junto: si falla una parte, no se entrega nada.</p></div></fieldset>'

            . '<fieldset class="rf-paso"><legend><span class="rf-num">3</span> ¿Cuántas veces puede tocar?</legend>'
            . '<div class="rf-seg" id="rf-limite"><button type="button" class="rf-seg-boton" data-limite="limitado">Limitado</button>'
            . '<button type="button" class="rf-seg-boton" data-limite="ilimitado">Ilimitado</button></div>'
            . '<div class="rf-fila-campos"><div class="af-field" id="rf-veces"><label for="rf-unidades">Veces que puede salir</label><input id="rf-unidades" type="number" name="unidades" min="1" value="' . rf_staff_e($v('unidades', '1')) . '"><small>Al agotarse, el premio desaparece.</small></div></div>'
            . '<p class="rf-ayuda" id="rf-ayuda-ilimitado">Ilimitado solo está disponible en el tier Común: son los premios de "mala suerte" que nunca se agotan.</p></fieldset>'

            . '<div class="rf-resumen" id="rf-resumen" aria-live="polite"></div>'
            . '<details class="rf-avanzado"><summary>Opciones avanzadas</summary><div class="af-field"><label for="rf-nombre">Nombre mostrado</label><input id="rf-nombre" type="text" name="nombre" maxlength="120" value="' . rf_staff_e($v('nombre')) . '"><small>Opcional: si lo dejas vacío se completa solo con el nombre del objeto o del recurso.</small></div></details>'
            . '<div class="rf-botones"><button type="submit" class="btn-op btn-op--primario">' . ($editarId > 0 ? 'Guardar cambios' : 'Añadir premio') . '</button>'
            . ($editarId > 0 ? '<a class="opg-chip" href="rifa2027.php">Cancelar</a>' : '') . '</div></form></section>';
    } else {
        $cuerpo .= '<p class="aviso alerta">El catálogo está bloqueado porque la rifa está en curso o terminada. Pausa la rifa para añadir premios.</p>';
    }

    /* Buscador de objetos */
    $consultaTexto = trim($mybb->get_input('q'));
    $resultados = rf_staff_buscar_objetos($consultaTexto);
    $filasBusqueda = '';
    foreach ($resultados as $o) {
        $filasBusqueda .= '<tr><td>' . rf_staff_e($o['objeto_id']) . '</td><td>' . rf_staff_e($o['nombre']) . '</td><td>' . (int)$o['tier'] . '</td></tr>';
    }
    $cuerpo .= '<section><h2 class="rf-seccion-titulo">Buscar un objeto</h2><p class="rf-nota">Busca por ID o por nombre para copiar el ID exacto.</p>'
        . '<form method="get" class="rf-buscar"><div class="af-field"><label for="rf-q">Nombre o ID</label><input id="rf-q" type="search" name="q" value="' . rf_staff_e($consultaTexto) . '" maxlength="60"></div>'
        . '<button type="submit" class="btn-op btn-op--secundario">Buscar</button></form>'
        . ($consultaTexto !== '' ? ($filasBusqueda !== ''
            ? '<div class="rf-scroll"><table class="rf-tabla"><thead><tr><th>ID</th><th>Nombre</th><th>Tier</th></tr></thead><tbody>' . $filasBusqueda . '</tbody></table></div>'
            : '<p class="opg-vacio">Sin resultados.</p>') : '') . '</section>';
}

$estilos = '<style>
/* text-align: el body del tema centra todo el texto (style.md §7) */
.rifa-staff .thirdBackground { width: 100%; max-width: 1030px; gap: var(--opg-espacio-5); text-align: left; }
.rifa-staff .barra-espacio-op { height: auto; }
.rifa-staff .thirdBackground { min-width: 0; }
.rifa-staff .thirdBackground > * { min-width: 0; max-width: 100%; }
.rifa-staff .secondBackground, .rifa-staff .mainBackground { max-width: 100%; box-sizing: border-box; }

/* Marco de la página */
.rf-titulo { padding: var(--opg-espacio-2); }
.rf-titulo .barra-texto-op { font-size: 26px; letter-spacing: 2px; text-shadow: 2px 2px 0 black; }
.rf-descripcion { font-family: var(--opg-fuente-cuerpo); font-size: 13px; color: var(--opg-marron); padding: 10px 14px; line-height: 1.5; }
.rf-barra { padding: 3px 8px 4px; line-height: 1.25; }
.rf-chips { display: flex; flex-wrap: wrap; gap: var(--opg-espacio-2); }

/* Componentes compartidos, ajustados para esta página */
.aviso.alerta { background: var(--opg-naranja-accion); }
.rf-lista { margin: 6px 0 0 18px; padding: 0; }
.rifa-staff .opg-chip { font-size: 12px; }
.rifa-staff button.opg-chip { background: #fff; border: 2px solid var(--opg-tinta); border-radius: 999px; padding: 3px 10px; cursor: pointer; }
.rifa-staff button.opg-chip:hover { background: var(--opg-naranja); color: #fff; }
.rifa-staff .af-field label, .rifa-staff .af-field small { text-align: left; }
.rifa-staff button.opg-chip.chip-peligro:hover { background: var(--opg-rojo-error); color: #fff; }

/* Específico de la rifa */
.rf-seccion-titulo {
    display: flex; align-items: center; gap: var(--opg-espacio-2); margin: 0 0 var(--opg-espacio-3);
    font-family: var(--opg-fuente-titular); font-weight: normal; font-size: 18px; letter-spacing: 1px; text-transform: uppercase;
    color: var(--opg-ciruela); padding-bottom: 4px; border-bottom: 5px solid var(--opg-naranja);
}
.rf-nota { font-family: var(--opg-fuente-cuerpo); font-size: 12px; color: var(--opg-gris-texto); margin: 0 0 var(--opg-espacio-3); }
.opg-vacio { font-family: var(--opg-fuente-cuerpo); font-size: 13px; color: var(--opg-gris-texto); margin: 0; }
.rf-tiers { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(170px, 100%), 1fr)); gap: var(--opg-espacio-3); }
.rf-tier {
    display: flex; flex-direction: column; gap: 2px; padding: var(--opg-espacio-3); padding-top: calc(var(--opg-espacio-3) + 5px);
    background: linear-gradient(var(--rf-acento), var(--rf-acento)) top / 100% 5px no-repeat, var(--opg-crema-clara);
    border: 2px solid var(--opg-tinta); border-radius: var(--opg-radio-md); box-shadow: var(--opg-sombra-offset);
}
.rf-tier-nombre { font-family: var(--opg-fuente-titular); font-size: 14px; letter-spacing: .5px; color: var(--opg-ciruela); }
.rf-tier-pct { font-family: var(--opg-fuente-titular); font-size: 26px; color: var(--opg-ciruela); line-height: 1.1; }
.rf-tier-dato { font-family: var(--opg-fuente-cuerpo); font-size: 12px; color: var(--opg-marron); }
.rf-grupo { margin-bottom: var(--opg-espacio-4); }
.rf-grupo-barra { padding: 4px 10px; border-left: 8px solid var(--rf-acento); }
.rf-grupo-cuerpo { padding: 0; }
.rf-scroll { overflow-x: auto; }
.rf-tabla { width: 100%; border-collapse: collapse; font-family: var(--opg-fuente-cuerpo); font-size: 13px; color: var(--opg-marron); }
.rf-tabla th { font-family: var(--opg-fuente-titular); font-weight: normal; font-size: 12px; letter-spacing: .5px; text-align: left; padding: 6px 8px; color: var(--opg-ciruela); border-bottom: 2px solid var(--opg-tinta); }
.rf-tabla td { padding: 6px 8px; vertical-align: top; }
.rf-tabla tbody tr:nth-child(odd) { background: var(--opg-crema-dorada); }
.rf-tabla tbody tr:nth-child(even) { background: var(--opg-crema); }
.rf-mal { color: var(--opg-rojo-error); font-weight: bold; }
.rf-acciones { white-space: nowrap; }
.rf-acciones-control { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.rf-inline { display: inline; margin: 0; }
.rf-form { padding: var(--opg-espacio-3) var(--opg-espacio-4); display: flex; flex-direction: column; gap: var(--opg-espacio-3); }
.rf-fila-campos { display: flex; flex-wrap: wrap; gap: var(--opg-espacio-3); }
.rf-botones { display: flex; gap: var(--opg-espacio-3); align-items: center; }
.rf-buscar { display: flex; flex-wrap: wrap; gap: var(--opg-espacio-3); align-items: flex-end; margin: 0 0 var(--opg-espacio-3); }

/* Formulario por pasos */
.rf-form, .rf-form legend, .rf-resumen, .rf-avanzado { text-align: left; }
.rf-paso { border: 0; margin: 0; padding: 0; min-width: 0; }
.rf-paso legend { display: flex; align-items: center; gap: var(--opg-espacio-2); font-family: var(--opg-fuente-titular); font-size: 15px; letter-spacing: .5px; color: var(--opg-ciruela); padding: 0 0 var(--opg-espacio-2); }
.rf-num { display: inline-flex; align-items: center; justify-content: center; width: 26px; height: 26px; border-radius: 50%; background: var(--opg-naranja); color: #fff; border: 2px solid var(--opg-tinta); text-shadow: var(--opg-sombra-titular); font-size: 14px; }
.rf-seg { display: flex; flex-wrap: wrap; gap: var(--opg-espacio-2); margin-bottom: var(--opg-espacio-3); }
.rf-seg-boton { font-family: InterMedium, var(--opg-fuente-cuerpo); font-size: 13px; color: var(--opg-ciruela); background: #fff; border: 2px solid var(--opg-tinta); border-radius: var(--opg-radio-md); padding: 6px 14px; cursor: pointer; transition: all var(--opg-rapido); }
.rf-seg-boton small { opacity: .7; margin-left: 4px; }
.rf-seg-boton:hover { background: var(--opg-crema-dorada); }
.rf-seg-boton.activo { background: var(--opg-naranja); color: #fff; box-shadow: var(--opg-sombra-offset); transform: translate(-1px, -1px); }
.rf-tier-boton { border-bottom: 6px solid var(--rf-acento); }
.rf-seg-boton[disabled] { background: var(--opg-gris-bloqueado); color: #fff; cursor: not-allowed; opacity: .6; }
.rf-panel { display: none; margin-top: var(--opg-espacio-2); }
.rf-panel.visible { display: block; }
.rf-ayuda { font-family: var(--opg-fuente-cuerpo); font-size: 12px; color: var(--opg-gris-texto); margin: var(--opg-espacio-2) 0 0; }
.rf-estado.ok { color: var(--opg-verde-exito); font-weight: bold; }
.rf-estado.mal { color: var(--opg-rojo-error); font-weight: bold; }
.rf-fila-pack { display: flex; flex-wrap: wrap; gap: var(--opg-espacio-2); align-items: flex-end; margin-bottom: var(--opg-espacio-2); }
.rf-fila-pack .af-field { flex: 1 1 140px; }
.rf-fila-pack .rf-campo-id { flex-basis: 180px; }
.rf-resumen { font-family: var(--opg-fuente-cuerpo); font-size: 14px; color: var(--opg-marron); background: var(--opg-crema-clara); border: 2px dashed var(--opg-naranja-borde); border-radius: var(--opg-radio-md); padding: 10px 14px; }
.rf-resumen strong { color: var(--opg-ciruela); }
.rf-avanzado summary { cursor: pointer; font-family: InterMedium, var(--opg-fuente-cuerpo); font-size: 13px; color: var(--opg-morado-texto); margin-bottom: var(--opg-espacio-2); }

@media (max-width: 700px) {
    .rifa-staff .secondBackground, .rifa-staff .thirdBackground { padding: 10px; }
    .rf-titulo .barra-texto-op { font-size: 20px; }
}
</style>';

$script = <<<'RFJS'
<script>
(function () {
    var form = document.getElementById('rf-form');
    if (!form) { return; }
    var RECURSOS = { nikas: 'Nikas', berries: 'Berries', experiencia: 'Experiencia', puntos_oficio: 'Puntos de Oficio' };
    var TIERS = { comun: 'Común', infrecuente: 'Infrecuente', raro: 'Raro', mitico: 'Mítico', legendario: 'Legendario' };
    var f = form.elements;
    var oculto = { tier: f.tier, tipo: f.tipo, cant: f.cantidad_entrega, extras: f.extras, ilimitado: f.ilimitado };
    var el = function (id) { return document.getElementById(id); };
    var estado = { tier: 'comun', modo: 'objeto', limite: 'limitado', filas: [], nombreObjeto: '', temporizador: null };

    function numero(v) { var n = parseInt(v, 10); return isNaN(n) || n < 1 ? 1 : n; }
    function miles(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
    function filaVacia() { return { tipo: 'nikas', id: '', cant: 1 }; }

    /* Estado inicial a partir de los campos reales (nuevo premio o edición). */
    (function iniciar() {
        estado.tier = TIERS[oculto.tier.value] ? oculto.tier.value : 'comun';
        var tipo = oculto.tipo.value || 'objeto';
        var cant = numero(oculto.cant.value);
        var extras = [];
        oculto.extras.value.split(/\r?\n/).forEach(function (l) {
            var p = l.trim().split(/\s+/);
            if (p[0] === 'objeto' && p.length === 3) { extras.push({ tipo: 'objeto', id: p[1], cant: numero(p[2]) }); }
            else if (RECURSOS[p[0]] && p.length === 2) { extras.push({ tipo: p[0], id: '', cant: numero(p[1]) }); }
        });
        if (extras.length) {
            estado.modo = 'pack';
            estado.filas = [{ tipo: tipo, id: f.objeto_id.value, cant: cant }].concat(extras);
        } else if (tipo === 'objeto') {
            estado.modo = 'objeto';
            el('rf-cant-obj').value = cant;
        } else {
            estado.modo = 'recurso';
            el('rf-recurso').value = RECURSOS[tipo] ? tipo : 'nikas';
            el('rf-cant-rec').value = cant;
        }
        if (estado.modo !== 'pack') { estado.filas = [filaVacia(), filaVacia()]; estado.filas[1].tipo = 'berries'; }
        estado.limite = oculto.ilimitado.value === '1' ? 'ilimitado' : 'limitado';
    })();

    function nombreDe(tipo, id) { return tipo === 'objeto' ? (id || 'objeto') : RECURSOS[tipo]; }

    function dibujarFilas() {
        var cont = el('rf-filas');
        cont.innerHTML = '';
        estado.filas.forEach(function (fila, i) {
            var div = document.createElement('div');
            div.className = 'rf-fila-pack';
            var opciones = '<option value="objeto">Objeto</option>';
            Object.keys(RECURSOS).forEach(function (k) { opciones += '<option value="' + k + '">' + RECURSOS[k] + '</option>'; });
            div.innerHTML =
                '<div class="af-field"><label>' + (i === 0 ? 'Principal' : 'Extra ' + i) + '</label><select data-campo="tipo">' + opciones + '</select></div>' +
                '<div class="af-field rf-campo-id"><label>ID del objeto</label><input type="text" data-campo="id" maxlength="255" autocomplete="off"></div>' +
                '<div class="af-field"><label>Cantidad</label><input type="number" min="1" data-campo="cant"></div>' +
                '<button type="button" class="opg-chip chip-peligro" data-quitar="' + i + '" title="Quitar">Quitar</button>';
            div.querySelector('[data-campo="tipo"]').value = fila.tipo;
            div.querySelector('[data-campo="id"]').value = fila.id;
            div.querySelector('[data-campo="cant"]').value = fila.cant;
            div.querySelector('.rf-campo-id').style.display = fila.tipo === 'objeto' ? '' : 'none';
            cont.appendChild(div);
        });
        var quitar = cont.querySelectorAll('[data-quitar]');
        for (var i = 0; i < quitar.length; i++) { quitar[i].style.display = estado.filas.length > 2 ? '' : 'none'; }
    }

    function sincronizar() {
        var tier = estado.tier;
        var ilimitado = estado.limite === 'ilimitado' && tier === 'comun';
        if (!ilimitado) { estado.limite = 'limitado'; }
        oculto.tier.value = tier;
        oculto.ilimitado.value = ilimitado ? '1' : '';
        el('rf-unidades').disabled = ilimitado;
        el('rf-veces').style.display = ilimitado ? 'none' : '';

        var partes = [];
        var extrasTxt = [];
        if (estado.modo === 'objeto') {
            oculto.tipo.value = 'objeto';
            oculto.cant.value = numero(el('rf-cant-obj').value);
            partes.push({ txt: numero(el('rf-cant-obj').value) + ' x ' + (estado.nombreObjeto || f.objeto_id.value || 'objeto'), cant: numero(el('rf-cant-obj').value) });
        } else if (estado.modo === 'recurso') {
            oculto.tipo.value = el('rf-recurso').value;
            oculto.cant.value = numero(el('rf-cant-rec').value);
            partes.push({ txt: miles(numero(el('rf-cant-rec').value)) + ' ' + RECURSOS[el('rf-recurso').value] });
        } else {
            estado.filas.forEach(function (fila, i) {
                var cant = numero(fila.cant);
                var txt = fila.tipo === 'objeto' ? cant + ' x ' + (fila.id || 'objeto') : miles(cant) + ' ' + RECURSOS[fila.tipo];
                partes.push({ txt: txt });
                if (i === 0) {
                    oculto.tipo.value = fila.tipo;
                    oculto.cant.value = cant;
                    if (fila.tipo === 'objeto') { f.objeto_id.value = fila.id; }
                } else {
                    extrasTxt.push(fila.tipo === 'objeto' ? 'objeto ' + fila.id + ' ' + cant : fila.tipo + ' ' + cant);
                }
            });
        }
        oculto.extras.value = extrasTxt.join('\n');

        var resumen = '<strong>Cada ganador recibe:</strong> ' + partes.map(function (p) { return p.txt; }).join(' + ') + '.<br>';
        if (ilimitado) {
            resumen += '<strong>Disponibilidad:</strong> ilimitado, nunca se agota.';
        } else {
            var veces = numero(el('rf-unidades').value);
            resumen += '<strong>Disponibilidad:</strong> saldrá como máximo ' + veces + (veces === 1 ? ' vez' : ' veces') + ' y después desaparece.';
        }
        resumen += '<br><strong>Tier:</strong> ' + TIERS[tier] + '.';
        el('rf-resumen').innerHTML = resumen;

        [].forEach.call(document.querySelectorAll('.rf-tier-boton'), function (b) { b.classList.toggle('activo', b.getAttribute('data-tier') === tier); });
        [].forEach.call(document.querySelectorAll('[data-modo]'), function (b) { b.classList.toggle('activo', b.getAttribute('data-modo') === estado.modo); });
        [].forEach.call(document.querySelectorAll('[data-limite]'), function (b) {
            b.classList.toggle('activo', b.getAttribute('data-limite') === (ilimitado ? 'ilimitado' : 'limitado'));
            if (b.getAttribute('data-limite') === 'ilimitado') { b.disabled = tier !== 'comun'; }
        });
        [].forEach.call(document.querySelectorAll('.rf-panel'), function (p) { p.classList.toggle('visible', p.getAttribute('data-panel') === estado.modo); });
        el('rf-ayuda-ilimitado').style.display = tier === 'comun' ? 'none' : '';
    }

    function comprobarObjeto(input, destino, guardarNombre) {
        var id = input.value.trim();
        clearTimeout(estado.temporizador);
        if (id === '') { destino.textContent = 'Escribe el ID y se comprueba solo.'; destino.className = 'rf-estado'; if (guardarNombre) { estado.nombreObjeto = ''; sincronizar(); } return; }
        estado.temporizador = setTimeout(function () {
            fetch(form.getAttribute('data-url') + encodeURIComponent(id), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.existe) { destino.textContent = 'Existe: ' + d.nombre + ' (tier ' + d.tier + ')'; destino.className = 'rf-estado ok'; if (guardarNombre) { estado.nombreObjeto = d.nombre; } }
                    else { destino.textContent = 'No existe ningún objeto con ese ID.'; destino.className = 'rf-estado mal'; if (guardarNombre) { estado.nombreObjeto = ''; } }
                    if (guardarNombre) { sincronizar(); }
                })
                .catch(function () { destino.textContent = 'No se pudo comprobar ahora.'; destino.className = 'rf-estado'; });
        }, 350);
    }

    document.getElementById('rf-tiers').addEventListener('click', function (e) {
        var b = e.target.closest('[data-tier]'); if (!b) { return; }
        estado.tier = b.getAttribute('data-tier'); sincronizar();
    });
    document.getElementById('rf-modos').addEventListener('click', function (e) {
        var b = e.target.closest('[data-modo]'); if (!b) { return; }
        estado.modo = b.getAttribute('data-modo'); sincronizar();
    });
    document.getElementById('rf-limite').addEventListener('click', function (e) {
        var b = e.target.closest('[data-limite]'); if (!b || b.disabled) { return; }
        estado.limite = b.getAttribute('data-limite'); sincronizar();
    });
    ['rf-cant-obj', 'rf-recurso', 'rf-cant-rec', 'rf-unidades'].forEach(function (id) { el(id).addEventListener('input', sincronizar); el(id).addEventListener('change', sincronizar); });
    f.objeto_id.addEventListener('input', function () { comprobarObjeto(f.objeto_id, el('rf-objeto-estado'), true); sincronizar(); });
    el('rf-mas').addEventListener('click', function () { estado.filas.push(filaVacia()); dibujarFilas(); sincronizar(); });
    el('rf-filas').addEventListener('click', function (e) {
        var b = e.target.closest('[data-quitar]'); if (!b) { return; }
        estado.filas.splice(parseInt(b.getAttribute('data-quitar'), 10), 1); dibujarFilas(); sincronizar();
    });
    el('rf-filas').addEventListener('input', function (e) {
        var fila = e.target.closest('.rf-fila-pack'); if (!fila) { return; }
        var i = [].indexOf.call(el('rf-filas').children, fila);
        var campo = e.target.getAttribute('data-campo');
        estado.filas[i][campo] = campo === 'cant' ? numero(e.target.value) : e.target.value;
        if (campo === 'tipo') { fila.querySelector('.rf-campo-id').style.display = e.target.value === 'objeto' ? '' : 'none'; }
        sincronizar();
    });
    form.addEventListener('submit', sincronizar);

    dibujarFilas();
    sincronizar();
    if (f.objeto_id.value) { comprobarObjeto(f.objeto_id, el('rf-objeto-estado'), true); }
})();
</script>
RFJS;

$pagina = '<html><head><title>Rifa de Año Nuevo 2027: catálogo de premios</title>' . $headerinclude . $estilos . '</head><body>' . $header
    . '<div class="indice rifa-staff"><div class="mainBackground"><div class="secondBackground"><div class="thirdBackground">'
    . '<div><a class="opg-volver" href="/op/staff/consola_mod.php">&larr; Consola</a></div>'
    . '<div><div class="barra-op bbox rf-titulo"><span class="barra-texto-op">Rifa de Año Nuevo 2027</span></div>'
    . '<div class="barra-espacio-op bbox rf-descripcion">Catálogo de premios de la rifa de papeletas. Los porcentajes por tier son fijos; cada tier los reparte entre sus premios según las unidades que le quedan.</div></div>'
    . $cuerpo
    . '</div></div></div></div>' . $script . $footer . '</body></html>';
output_page($pagina);
