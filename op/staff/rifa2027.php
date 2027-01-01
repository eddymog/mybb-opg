<?php
/** Consola de staff de la Rifa de Año Nuevo 2027: catálogo de premios. */

define('IN_MYBB', 1);
define('THIS_SCRIPT', 'rifa2027.php');
require_once './../../global.php';
require_once './../functions/op_functions.php';
require_once MYBB_ROOT . 'inc/plugins/lib/rifa2027_catalogo.php';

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
    return '<div class="rf-aviso rf-aviso--' . rf_staff_e($tipo) . '">' . rf_staff_e($texto) . '</div>';
}

function rf_staff_lista_errores($tipo, $titulo, $errores)
{
    if (!$errores) {
        return '';
    }
    $items = '';
    foreach ($errores as $e) {
        $items .= '<li>' . rf_staff_e($e) . '</li>';
    }
    return '<div class="rf-aviso rf-aviso--' . rf_staff_e($tipo) . '"><strong>' . rf_staff_e($titulo) . '</strong><ul>' . $items . '</ul></div>';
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
        } elseif ($accion === 'mover_premio') {
            $resultado = opg_rifa_mover_premio($id, $mybb->get_input('direccion'));
            if ($resultado['ok']) {
                rf_staff_auditar('Reordena premio #' . $id . ' (' . $mybb->get_input('direccion') . ').');
            } else {
                $mensajes .= rf_staff_lista_errores('error', 'No se movió el premio:', $resultado['errores']);
            }
        } else {
            $mensajes .= rf_staff_mensaje('error', 'Acción no reconocida.');
        }
    }
}

if (opg_rifa_tablas_listas()) {
    $config = opg_rifa_config();
    $bloqueado = opg_rifa_catalogo_bloqueado($config);
    $estado = opg_rifa_estado_catalogo();
    $tiers = opg_rifa_tiers();
    $postKey = rf_staff_e($mybb->post_code);

    $estadoTexto = array('sin_iniciar' => 'Sin iniciar', 'en_curso' => 'En curso', 'pausada' => 'Pausada', 'terminada' => 'Terminada');
    $cuerpo .= '<section class="rf-panel"><h2>Estado</h2><p>Rifa: <strong>'
        . rf_staff_e($config ? ($estadoTexto[$config['estado']] ?? $config['estado']) : 'sin configuración')
        . '</strong>. Catálogo: <strong>' . ($bloqueado ? 'bloqueado (solo lectura)' : 'editable') . '</strong>.</p></section>';

    $cuerpo .= $mensajes;
    $cuerpo .= rf_staff_lista_errores('error', 'El catálogo todavía no se puede usar para iniciar la rifa:', $estado['errores']);
    if ($estado['faltantes']) {
        $cuerpo .= rf_staff_lista_errores('aviso', 'Objetos que faltan por crear o revisar:', $estado['faltantes']);
    }
    if (!$estado['errores']) {
        $cuerpo .= rf_staff_mensaje('ok', 'El catálogo pasa todas las validaciones.');
    }

    /* Resumen por tier */
    $filasResumen = '';
    foreach ($estado['resumen'] as $tier => $r) {
        $filasResumen .= '<tr><td>' . rf_staff_e($r['nombre']) . '</td><td>' . (int)$r['peso'] . ' %</td><td>' . (int)$r['premios']
            . '</td><td>' . ($r['ilimitados'] ? 'ilimitadas' : (int)$r['unidades']) . '</td></tr>';
    }
    $cuerpo .= '<section class="rf-panel"><h2>Resumen por tier</h2><table class="rf-tabla"><thead><tr><th>Tier</th><th>Probabilidad del tier</th><th>Premios</th><th>Unidades</th></tr></thead><tbody>'
        . $filasResumen . '</tbody></table></section>';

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
        $tablaPremios .= '<h3>' . rf_staff_e($info['nombre']) . ' (' . (int)$info['peso'] . ' %)</h3><table class="rf-tabla"><thead><tr><th>Premio</th><th>Entrega</th><th>Unidades</th><th>Probabilidad por canje</th><th>Objeto</th>'
            . ($bloqueado ? '' : '<th>Acciones</th>') . '</tr></thead><tbody>';
        foreach ($porTier[$tier] as $p) {
            $objetoTxt = '';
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
            if (!$bloqueado) {
                $f = '<form method="post" class="rf-en-linea"><input type="hidden" name="my_post_key" value="' . $postKey . '"><input type="hidden" name="id" value="' . (int)$p['id'] . '">';
                $acciones = '<td class="rf-acciones">'
                    . $f . '<input type="hidden" name="action" value="mover_premio"><input type="hidden" name="direccion" value="arriba"><button type="submit" title="Subir">&#9650;</button></form>'
                    . $f . '<input type="hidden" name="action" value="mover_premio"><input type="hidden" name="direccion" value="abajo"><button type="submit" title="Bajar">&#9660;</button></form>'
                    . '<a class="rf-boton" href="?editar=' . (int)$p['id'] . '#formulario">Editar</a>'
                    . $f . '<input type="hidden" name="action" value="borrar_premio"><button type="submit" class="rf-peligro" onclick="return confirm(\'¿Borrar este premio?\');">Borrar</button></form></td>';
            }
            $tablaPremios .= '<tr><td>' . rf_staff_e($p['nombre']) . '</td><td>' . rf_staff_e(rf_staff_entrega_texto($p)) . '</td><td>'
                . ($p['ilimitado'] ? 'ilimitado' : (int)$p['unidades_iniciales']) . '</td><td>'
                . rf_staff_e(rf_staff_pct(isset($estado['probabilidades'][$p['id']]) ? $estado['probabilidades'][$p['id']] : 0)) . '</td><td>' . $objetoTxt . '</td>' . $acciones . '</tr>';
        }
        $tablaPremios .= '</tbody></table>';
    }
    if ($tablaPremios === '') {
        $tablaPremios = '<p>Todavía no hay premios. Añade el primero con el formulario de abajo.</p>';
    }
    $cuerpo .= '<section class="rf-panel"><h2>Premios y probabilidades</h2><p class="rf-nota">La probabilidad de cada premio es la del tier repartida por unidades. Cambia al agotarse premios. La tabla muestra la probabilidad al inicio.</p>'
        . $tablaPremios . '</section>';

    /* Formulario */
    if (!$bloqueado) {
        $editar = null;
        if ($editarId > 0 && !$formulario) {
            $fila = opg_rifa_premio_por_id($editarId);
            if ($fila) {
                $formulario = array(
                    'tier' => $fila['tier'], 'tipo' => $fila['tipo'], 'objeto_id' => $fila['objeto_id'],
                    'cantidad_entrega' => $fila['cantidad_entrega'], 'unidades' => $fila['unidades_iniciales'],
                    'ilimitado' => $fila['ilimitado'], 'nombre' => $fila['nombre'],
                    'extras' => opg_rifa_extras_a_texto(opg_rifa_extras($fila)),
                );
            } else {
                $editarId = 0;
            }
        }
        $v = function ($k, $def = '') use ($formulario) { return isset($formulario[$k]) ? (string)$formulario[$k] : $def; };
        $opcionesTier = '';
        foreach ($tiers as $tier => $info) {
            $opcionesTier .= '<option value="' . rf_staff_e($tier) . '"' . ($v('tier') === $tier ? ' selected' : '') . '>' . rf_staff_e($info['nombre']) . '</option>';
        }
        $opcionesTipo = '<option value="objeto"' . ($v('tipo', 'objeto') === 'objeto' ? ' selected' : '') . '>Objeto (por ID)</option>';
        foreach (opg_rifa_tipos_recurso() as $k => $etq) {
            $opcionesTipo .= '<option value="' . rf_staff_e($k) . '"' . ($v('tipo') === $k ? ' selected' : '') . '>' . rf_staff_e($etq) . ' (recurso directo)</option>';
        }
        $cuerpo .= '<section class="rf-panel" id="formulario"><h2>' . ($editarId > 0 ? 'Editar premio #' . (int)$editarId : 'Añadir premio') . '</h2>'
            . '<form method="post" class="rf-form"><input type="hidden" name="my_post_key" value="' . $postKey . '"><input type="hidden" name="action" value="guardar_premio"><input type="hidden" name="id" value="' . (int)$editarId . '">'
            . '<label>Tier<select name="tier">' . $opcionesTier . '</select></label>'
            . '<label>Tipo de premio<select name="tipo">' . $opcionesTipo . '</select></label>'
            . '<label>ID de objeto (solo si el tipo es Objeto)<input type="text" name="objeto_id" maxlength="255" value="' . rf_staff_e($v('objeto_id')) . '" placeholder="Ej.: CFR008"></label>'
            . '<label>Cantidad por canje<input type="number" name="cantidad_entrega" min="1" value="' . rf_staff_e($v('cantidad_entrega', '1')) . '"></label>'
            . '<label>Unidades en juego<input type="number" name="unidades" min="1" value="' . rf_staff_e($v('unidades')) . '"></label>'
            . '<label class="rf-check"><input type="checkbox" name="ilimitado" value="1"' . ($v('ilimitado') === '1' ? ' checked' : '') . '> Ilimitado (solo tier Común)</label>'
            . '<label>Nombre mostrado (opcional: se completa solo)<input type="text" name="nombre" maxlength="120" value="' . rf_staff_e($v('nombre')) . '"></label>'
            . '<label>Pack: recursos extra entregados juntos (una línea cada uno)<textarea name="extras" rows="3" placeholder="nikas 70&#10;berries 70000000&#10;puntos_oficio 2027&#10;experiencia 227&#10;objeto CFR001 2">' . rf_staff_e($v('extras')) . '</textarea></label>'
            . '<div class="rf-botones"><button type="submit" class="rf-primario">' . ($editarId > 0 ? 'Guardar cambios' : 'Añadir premio') . '</button>'
            . ($editarId > 0 ? '<a class="rf-boton" href="rifa2027.php">Cancelar</a>' : '') . '</div></form></section>';
    } else {
        $cuerpo .= '<section class="rf-panel"><p>El catálogo está bloqueado porque la rifa ya se inició. Solo se puede consultar.</p></section>';
    }

    /* Buscador de objetos */
    $consultaTexto = trim($mybb->get_input('q'));
    $resultados = rf_staff_buscar_objetos($consultaTexto);
    $filasBusqueda = '';
    foreach ($resultados as $o) {
        $filasBusqueda .= '<tr><td>' . rf_staff_e($o['objeto_id']) . '</td><td>' . rf_staff_e($o['nombre']) . '</td><td>' . (int)$o['tier'] . '</td></tr>';
    }
    $cuerpo .= '<section class="rf-panel"><h2>Buscar un objeto</h2><p class="rf-nota">Busca por ID o por nombre para copiar el ID exacto.</p>'
        . '<form method="get" class="rf-en-linea"><input type="search" name="q" value="' . rf_staff_e($consultaTexto) . '" maxlength="60" placeholder="Nombre o ID"> <button type="submit">Buscar</button></form>'
        . ($consultaTexto !== '' ? ($filasBusqueda !== ''
            ? '<table class="rf-tabla"><thead><tr><th>ID</th><th>Nombre</th><th>Tier</th></tr></thead><tbody>' . $filasBusqueda . '</tbody></table>'
            : '<p>Sin resultados.</p>') : '') . '</section>';
}

$estilos = '<style>
.rf-pagina{max-width:1100px;margin:16px auto;padding:0 12px;color:#e8e4d8}
.rf-pagina h1{font-size:1.6rem;margin:0 0 12px}
.rf-panel{background:rgba(20,16,10,.78);border:1px solid #6b5a3a;border-radius:8px;padding:14px 16px;margin:0 0 14px}
.rf-panel h2{margin:0 0 8px;font-size:1.2rem}.rf-panel h3{margin:14px 0 6px}
.rf-nota{color:#b9b19c;font-size:.9rem}
.rf-tabla{width:100%;border-collapse:collapse;font-size:.9rem}
.rf-tabla th,.rf-tabla td{border-bottom:1px solid #4a3f2b;padding:6px 8px;text-align:left;vertical-align:top}
.rf-aviso{border-radius:6px;padding:10px 12px;margin:0 0 12px}
.rf-aviso ul{margin:6px 0 0 18px;padding:0}
.rf-aviso--error{background:#4a1d1d;border:1px solid #a33}
.rf-aviso--aviso{background:#4a3a14;border:1px solid #b8892e}
.rf-aviso--ok{background:#1d3a22;border:1px solid #3a8a48}
.rf-mal{color:#ff8a8a;font-weight:bold}
.rf-form{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px}
.rf-form label{display:flex;flex-direction:column;gap:4px;font-size:.9rem}
.rf-form input[type=text],.rf-form input[type=number],.rf-form select,.rf-form textarea,.rf-panel input[type=search]{padding:6px;border-radius:4px;border:1px solid #6b5a3a;background:#120e08;color:#e8e4d8}
.rf-form .rf-check{flex-direction:row;align-items:center}
.rf-botones{grid-column:1/-1;display:flex;gap:8px}
.rf-en-linea{display:inline-block;margin:0}
.rf-acciones{white-space:nowrap}
.rf-boton,.rf-panel button{display:inline-block;padding:4px 10px;border:1px solid #8a7444;border-radius:4px;background:#2a2114;color:#e8e4d8;cursor:pointer;text-decoration:none;font-size:.85rem}
.rf-primario{background:#7a5a1c!important;border-color:#c79a3a!important}
.rf-peligro{background:#5a1c1c!important;border-color:#a33!important}
@media (max-width:640px){.rf-tabla{display:block;overflow-x:auto}}
</style>';

$pagina = '<html><head><title>Rifa de Año Nuevo 2027: catálogo de premios</title>' . $headerinclude . $estilos . '</head><body>' . $header
    . '<div class="rf-pagina"><h1>Rifa de Año Nuevo 2027: catálogo de premios</h1>' . $cuerpo . '</div>' . $footer . '</body></html>';
output_page($pagina);
