<?php
/** Bitácora pública de cambios del catálogo de técnicas. */
define('IN_MYBB', 1);
define('THIS_SCRIPT', 'cambio_tecnicas.php');
require_once './../global.php';
require_once MYBB_ROOT . 'inc/plugins/lib/tecnicas_cambios.php';

global $templates, $mybb, $db;

define('OPG_CAMBIOS_TECNICAS_POR_PAGINA', 25);

function ct_h($valor)
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function ct_valor($valor)
{
    $valor = trim((string) $valor);
    return $valor === '' ? '<span class="ct-vacio">Sin valor</span>' : nl2br(ct_h($valor));
}

$q = trim($mybb->get_input('q', MyBB::INPUT_STRING));
$pagina = max(1, $mybb->get_input('pagina', MyBB::INPUT_INT));
$patrones = array(
    "`log` LIKE '" . $db->escape_string_like(OPG_TECNICAS_CAMBIO_MARCA) . "%'",
    "`log` LIKE 'Cambio a técnica ID %'",
    "`log` LIKE 'Técnica % (modificada%'",
    "`log` LIKE 'Técnica % (creada%'",
    "`log` LIKE 'Técnicas creadas:%'",
);
$where = '(' . implode(' OR ', $patrones) . ')';
if ($q !== '') {
    $like = $db->escape_string(addcslashes($q, '%_'));
    $where .= " AND (`log` LIKE '%{$like}%')";
}

$total = (int) $db->fetch_field($db->query("SELECT COUNT(*) total FROM `mybb_op_audit_consola_mod` WHERE {$where}"), 'total');
$paginas = max(1, (int) ceil($total / OPG_CAMBIOS_TECNICAS_POR_PAGINA));
$pagina = min($pagina, $paginas);
$offset = ($pagina - 1) * OPG_CAMBIOS_TECNICAS_POR_PAGINA;
$query = $db->query("SELECT `id`, `tiempo`, `username`, `log` FROM `mybb_op_audit_consola_mod` WHERE {$where} ORDER BY `id` DESC LIMIT {$offset}, " . OPG_CAMBIOS_TECNICAS_POR_PAGINA);

$entradas = array();
$tids = array();
while ($fila = $db->fetch_array($query)) {
    $cambio = opg_tecnicas_interpretar_log($fila['log']);
    if (!$cambio) {
        continue;
    }
    $cambio['id'] = (int) $fila['id'];
    $cambio['tiempo'] = $fila['tiempo'];
    $cambio['username'] = $fila['username'];
    $entradas[] = $cambio;
    if ($cambio['tid'] !== '') {
        $tids[$cambio['tid']] = true;
    }
}

$catalogo = array();
if ($tids) {
    $ids = array();
    foreach (array_keys($tids) as $tid) {
        $ids[] = "'" . $db->escape_string($tid) . "'";
    }
    $q_catalogo = $db->query('SELECT `tid`, `nombre`, `estilo`, `rama`, `tier` FROM `mybb_op_tecnicas` WHERE `tid` IN (' . implode(',', $ids) . ')');
    while ($tecnica = $db->fetch_array($q_catalogo)) {
        $catalogo[$tecnica['tid']] = $tecnica;
    }
}

$etiquetas = opg_tecnicas_cambio_campos();
$cambios_tecnicas_filas = '';
foreach ($entradas as $entrada) {
    $actual = $entrada['tid'] !== '' && isset($catalogo[$entrada['tid']]) ? $catalogo[$entrada['tid']] : null;
    $nombre = $entrada['nombre'] !== '' ? $entrada['nombre'] : ($actual ? $actual['nombre'] : 'Técnica ' . $entrada['tid']);
    $fecha = my_date('d/m/Y', strtotime($entrada['tiempo']));
    $hora = my_date('H:i', strtotime($entrada['tiempo']));
    $accion = $entrada['accion'] === 'creada' ? 'Nueva técnica' : 'Técnica actualizada';
    $clase_accion = $entrada['accion'] === 'creada' ? 'ct-accion--nueva' : 'ct-accion--cambio';

    $meta = '';
    if ($entrada['tid'] !== '') {
        $meta .= '<span class="ct-chip ct-chip--id">' . ct_h($entrada['tid']) . '</span>';
    }
    if ($actual) {
        if ($actual['estilo'] !== '') { $meta .= '<span class="ct-chip">' . ct_h($actual['estilo']) . '</span>'; }
        if ($actual['rama'] !== '' && $actual['rama'] !== $actual['estilo']) { $meta .= '<span class="ct-chip">' . ct_h($actual['rama']) . '</span>'; }
        if ($actual['tier'] !== '') { $meta .= '<span class="ct-chip">Tier ' . ct_h($actual['tier']) . '</span>'; }
    }

    $detalle = '';
    if ($entrada['formato'] === 'estructurado') {
        foreach ($entrada['cambios'] as $cambio) {
            if (!is_array($cambio) || empty($cambio['campo'])) { continue; }
            $campo = (string) $cambio['campo'];
            $etiqueta = isset($etiquetas[$campo]) ? $etiquetas[$campo] : ucfirst(str_replace('_', ' ', $campo));
            $antes = isset($cambio['antes']) ? $cambio['antes'] : '';
            $despues = isset($cambio['despues']) ? $cambio['despues'] : '';
            $detalle .= '<div class="ct-diferencia"><strong>' . ct_h($etiqueta) . '</strong>';
            if ($entrada['accion'] === 'creada') {
                $detalle .= '<div class="ct-valor ct-valor--nuevo">' . ct_valor($despues) . '</div>';
            } else {
                $detalle .= '<div class="ct-comparacion"><div><span>Antes</span><div class="ct-valor ct-valor--antes">' . ct_valor($antes) . '</div></div>'
                    . '<i class="fa-solid fa-arrow-right" aria-hidden="true"></i><div><span>Ahora</span><div class="ct-valor ct-valor--nuevo">' . ct_valor($despues) . '</div></div></div>';
            }
            $detalle .= '</div>';
        }
    } else {
        $detalle = '<div class="ct-legacy">' . nl2br(ct_h(preg_replace('/^Los cambios son:\s*/iu', '', $entrada['detalle']))) . '</div>';
    }
    if ($detalle === '') {
        $detalle = '<p class="ct-legacy">No hay más detalles disponibles para este registro histórico.</p>';
    }

    $cambios_tecnicas_filas .= '<article class="ct-entrada">'
        . '<header class="ct-entrada__cabecera"><div><span class="ct-accion ' . $clase_accion . '">' . $accion . '</span>'
        . '<h2>' . ct_h($nombre) . '</h2><div class="ct-meta">' . $meta . '</div></div>'
        . '<div class="ct-fecha"><strong>' . ct_h($fecha) . '</strong><span>' . ct_h($hora) . '</span></div></header>'
        . '<details class="ct-detalles"><summary><span><i class="fa-solid fa-code-compare" aria-hidden="true"></i> Ver cambios específicos</span><i class="fa-solid fa-chevron-down ct-chevron" aria-hidden="true"></i></summary>'
        . '<div class="ct-detalles__cuerpo">' . $detalle . '<p class="ct-autor">Actualizado por ' . ct_h($entrada['username']) . '</p></div></details>'
        . '</article>';
}
if ($cambios_tecnicas_filas === '') {
    $cambios_tecnicas_filas = '<div class="ct-sin-resultados"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><strong>Sin cambios encontrados</strong><span>'
        . ($q !== '' ? 'Prueba con otro nombre o identificador.' : 'Todavía no hay cambios de técnicas registrados.') . '</span></div>';
}

$cambios_tecnicas_q = ct_h($q);
$cambios_tecnicas_total = $total;
$cambios_tecnicas_limpiar = $q !== '' ? '<a class="ct-btn ct-btn--secundario" href="/op/cambio_tecnicas.php"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Limpiar</a>' : '';
$cambios_tecnicas_paginacion = '';
if ($paginas > 1) {
    $qs = $q !== '' ? '&amp;q=' . rawurlencode($q) : '';
    $anterior = $pagina > 1 ? '<a class="ct-btn ct-btn--secundario" href="?pagina=' . ($pagina - 1) . $qs . '"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Más recientes</a>' : '<span></span>';
    $siguiente = $pagina < $paginas ? '<a class="ct-btn ct-btn--secundario" href="?pagina=' . ($pagina + 1) . $qs . '">Más antiguos <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>' : '<span></span>';
    $cambios_tecnicas_paginacion = '<nav class="ct-paginacion" aria-label="Páginas del historial">' . $anterior . '<span>Página ' . $pagina . ' de ' . $paginas . '</span>' . $siguiente . '</nav>';
}

eval("\$page = \"" . $templates->get('op_cambio_tecnicas') . "\";");
output_page($page);
