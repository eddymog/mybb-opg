<?php

function opg_periodico_puede_editar($uid)
{
    $uid = (int) $uid;
    return is_staff($uid) || is_narra($uid);
}

function opg_periodico_esc($valor)
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function opg_periodico_url_imagen_valida($url)
{
    $url = trim((string) $url);
    if ($url === '') { return true; }
    if (strpos($url, '/images/op/uploads/') === 0) { return true; }
    return filter_var($url, FILTER_VALIDATE_URL) && stripos($url, 'https://') === 0;
}

function opg_periodico_enlace_valido($enlace)
{
    $enlace = trim((string) $enlace);
    if ($enlace === '') { return true; }
    if (ctype_digit($enlace) && (int) $enlace > 0) { return true; }
    return strpos($enlace, '/') === 0 && strpos($enlace, '//') !== 0;
}

function opg_periodico_slug($texto)
{
    $texto = strtolower(trim((string) $texto));
    $texto = strtr($texto, array('á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n'));
    $texto = preg_replace('/[^a-z0-9]+/', '-', $texto);
    return trim(substr($texto, 0, 100), '-') ?: 'edicion';
}

/**
 * Registro único de publicaciones. Para añadir una nueva basta con una entrada aquí
 * y su página pública (ver op/alaslibertad.php). clave => nombre, firma por defecto y ruta.
 */
function opg_periodico_publicaciones()
{
    return array(
        'periodico'     => array('nombre' => 'El Gaviotazo',        'firma' => 'Big News Morgans',         'ruta' => 'periodico.php'),
        'prensa_rosa'   => array('nombre' => 'Prensa Rosa',         'firma' => 'Queen of Hearts Reporter', 'ruta' => 'prensarosa.php'),
        'alas_libertad' => array('nombre' => 'Alas de la Libertad', 'firma' => 'Redacción Alas de la Libertad', 'ruta' => 'alaslibertad.php'),
    );
}

function opg_periodico_publicacion_valida($publicacion)
{
    $lista = opg_periodico_publicaciones();
    return is_string($publicacion) && isset($lista[$publicacion]);
}

function opg_periodico_publicacion($publicacion)
{
    return opg_periodico_publicacion_valida($publicacion) ? $publicacion : 'periodico';
}

function opg_periodico_publicacion_nombre($publicacion)
{
    $lista = opg_periodico_publicaciones();
    return $lista[opg_periodico_publicacion($publicacion)]['nombre'];
}

function opg_periodico_publicacion_firma($publicacion)
{
    $lista = opg_periodico_publicaciones();
    return $lista[opg_periodico_publicacion($publicacion)]['firma'];
}

function opg_periodico_publicacion_ruta($publicacion)
{
    $lista = opg_periodico_publicaciones();
    return $lista[opg_periodico_publicacion($publicacion)]['ruta'];
}

/**
 * Esquema que necesitan las publicaciones nuevas y el buzón. Se llama desde las páginas del
 * staff y del buzón (no en cada visita al periódico):
 *  - mybb_op_periodicos.publicacion debe admitir cualquier clave del registro (si fuera un
 *    ENUM('periodico','prensa_rosa'), guardar 'alas_libertad' fallaría).
 *  - mybb_op_periodico_buzon: noticias enviadas por los usuarios, pendientes de revisión.
 */
function opg_periodico_asegurar_esquema($db)
{
    static $hecho = false;
    if ($hecho) { return; }
    $hecho = true;
    if ($db->table_exists('op_periodicos') && $db->field_exists('publicacion', 'op_periodicos')) {
        $col = $db->fetch_array($db->query("SHOW COLUMNS FROM " . TABLE_PREFIX . "op_periodicos LIKE 'publicacion'"));
        if ($col && stripos((string) $col['Type'], 'enum') === 0) {
            $db->write_query("ALTER TABLE " . TABLE_PREFIX . "op_periodicos MODIFY `publicacion` VARCHAR(30) NOT NULL DEFAULT 'periodico'");
        }
    }
    if (!$db->table_exists('op_periodico_buzon')) {
        $db->write_query("CREATE TABLE " . TABLE_PREFIX . "op_periodico_buzon (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            publicacion VARCHAR(30) NOT NULL DEFAULT 'periodico',
            uid INT UNSIGNED NOT NULL DEFAULT 0,
            firma VARCHAR(120) NOT NULL DEFAULT '',
            encabezado VARCHAR(255) NOT NULL DEFAULT '',
            subencabezado VARCHAR(500) NOT NULL DEFAULT '',
            contenido MEDIUMTEXT NOT NULL,
            estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
            nota_revision VARCHAR(1000) NOT NULL DEFAULT '',
            revisor_uid INT UNSIGNED NOT NULL DEFAULT 0,
            periodico_id INT UNSIGNED NOT NULL DEFAULT 0,
            fecha_envio DATETIME NOT NULL,
            fecha_revision DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (id),
            KEY estado_publicacion (estado, publicacion),
            KEY uid (uid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

function opg_periodico_bloque_vacio_portada()
{
    return array('tipo' => 'portada', 'contenido' => array('titular' => '', 'bajada' => '', 'cuerpo' => '', 'imagen' => '', 'pie' => '', 'autor' => '', 'etiqueta' => '', 'canon' => false));
}

function opg_periodico_edicion_vacia($publicacion = 'periodico')
{
    $publicacion = opg_periodico_publicacion($publicacion);
    $firma = opg_periodico_publicacion_firma($publicacion);
    return array('publicacion' => $publicacion, 'titulo' => '', 'subtitulo' => '', 'numero' => '', 'slug' => '', 'portada' => '', 'tema' => 'clasico', 'firma_visible' => $firma, 'paginas' => array(array('titulo' => '', 'tema' => '', 'bloques' => array(opg_periodico_bloque_vacio_portada()))));
}

function opg_periodico_validar_bloque($bloque, &$errores)
{
    $tipos = array('portada', 'noticia', 'dos_columnas', 'recuadro', 'wanted', 'galeria', 'separador');
    $tipo = isset($bloque['tipo']) ? trim($bloque['tipo']) : '';
    $contenido = isset($bloque['contenido']) && is_array($bloque['contenido']) ? $bloque['contenido'] : array();
    if (!in_array($tipo, $tipos, true)) { $errores[] = 'Tipo de bloque no válido.'; return null; }
    $limites = array('titular' => 255, 'bajada' => 500, 'pie' => 500, 'autor' => 255, 'etiqueta' => 80, 'entradilla' => 500, 'titulo' => 255, 'cuerpo' => 30000, 'nombre' => 120, 'recompensa' => 120, 'enlace' => 500, 'imagen' => 500, 'enlace_relacionado' => 500);
    $normalizado = array();
    foreach ($limites as $clave => $limite) {
        $valor = isset($contenido[$clave]) ? trim((string) $contenido[$clave]) : '';
        if (my_strlen($valor) > $limite) { $errores[] = 'Un campo del bloque ' . $tipo . ' supera su longitud máxima.'; }
        $normalizado[$clave] = $valor;
    }
    $normalizado['canon'] = !empty($contenido['canon']);
    if (!opg_periodico_url_imagen_valida($normalizado['imagen'])) { $errores[] = 'La imagen de un bloque no es válida.'; }
    if (!opg_periodico_enlace_valido($normalizado['enlace']) || !opg_periodico_enlace_valido($normalizado['enlace_relacionado'])) { $errores[] = 'Un enlace de bloque no es válido.'; }
    if ($tipo === 'wanted') {
        $normalizado['tipo'] = isset($contenido['tipo']) && $contenido['tipo'] === 'npc' ? 'npc' : 'jugador';
        $normalizado['estado'] = isset($contenido['estado']) && $contenido['estado'] === 'muerto' ? 'muerto' : 'vivo';
        if ($normalizado['nombre'] === '' || $normalizado['recompensa'] === '' || $normalizado['imagen'] === '') { $errores[] = 'Un wanted necesita nombre, recompensa e imagen.'; }
    }
    if ($tipo === 'galeria') {
        $normalizado['imagenes'] = isset($contenido['imagenes']) && is_array($contenido['imagenes']) ? array_values($contenido['imagenes']) : array();
        foreach ($normalizado['imagenes'] as $indice => $imagen) {
            $normalizado['imagenes'][$indice] = trim((string) $imagen);
            if (!opg_periodico_url_imagen_valida($normalizado['imagenes'][$indice])) { $errores[] = 'Una imagen de galería no es válida.'; }
        }
        $normalizado['imagenes'] = array_values(array_filter($normalizado['imagenes'], function ($imagen) { return $imagen !== ''; }));
        if (empty($normalizado['imagenes'])) { $errores[] = 'Una galería necesita al menos una imagen.'; }
    }
    if ($tipo === 'dos_columnas') {
        $normalizado['izquierda'] = isset($contenido['izquierda']) ? trim((string) $contenido['izquierda']) : '';
        $normalizado['derecha'] = isset($contenido['derecha']) ? trim((string) $contenido['derecha']) : '';
        if (my_strlen($normalizado['izquierda']) > 20000 || my_strlen($normalizado['derecha']) > 20000) { $errores[] = 'Una columna supera su longitud máxima.'; }
    }
    return array('tipo' => $tipo, 'contenido' => $normalizado);
}

function opg_periodico_validar_payload($payload, &$errores)
{
    $errores = array();
    if (!is_array($payload)) { $errores[] = 'Datos de edición inválidos.'; return null; }
    $datos = array();
    $publicacion = isset($payload['publicacion']) ? trim((string) $payload['publicacion']) : '';
    if (!opg_periodico_publicacion_valida($publicacion)) {
        $errores[] = 'Selecciona una publicación válida.';
    }
    $datos['publicacion'] = opg_periodico_publicacion($publicacion);
    $datos['numero'] = isset($payload['numero']) ? (int) $payload['numero'] : 0;
    $datos['titulo'] = isset($payload['titulo']) ? trim((string) $payload['titulo']) : '';
    $datos['subtitulo'] = isset($payload['subtitulo']) ? trim((string) $payload['subtitulo']) : '';
    $datos['slug'] = opg_periodico_slug(isset($payload['slug']) && $payload['slug'] !== '' ? $payload['slug'] : $datos['titulo']);
    $datos['portada'] = isset($payload['portada']) ? trim((string) $payload['portada']) : '';
    $temas_permitidos = array('clasico', 'pirata', 'marine', 'revolucionario', 'cipher-pol', 'civil');
    $datos['tema'] = isset($payload['tema']) && in_array($payload['tema'], $temas_permitidos, true) ? $payload['tema'] : 'clasico';
    $firma_defecto = opg_periodico_publicacion_firma($datos['publicacion']);
    $datos['firma_visible'] = isset($payload['firma_visible']) ? trim((string) $payload['firma_visible']) : $firma_defecto;
    if ($datos['numero'] < 1) { $errores[] = 'El número de edición es obligatorio.'; }
    if ($datos['titulo'] === '' || my_strlen($datos['titulo']) > 255) { $errores[] = 'El título es obligatorio y debe tener menos de 256 caracteres.'; }
    if (my_strlen($datos['subtitulo']) > 500 || my_strlen($datos['firma_visible']) > 120) { $errores[] = 'Un metadato supera su longitud máxima.'; }
    if (!opg_periodico_url_imagen_valida($datos['portada'])) { $errores[] = 'La portada no es una URL válida.'; }
    $paginas = isset($payload['paginas']) && is_array($payload['paginas']) ? $payload['paginas'] : array();
    if (empty($paginas)) { $errores[] = 'La edición necesita al menos una página.'; }
    $datos['paginas'] = array(); $portadas = 0;
    foreach ($paginas as $pagina) {
        $pagina_normalizada = array('titulo' => isset($pagina['titulo']) ? trim((string) $pagina['titulo']) : '', 'tema' => isset($pagina['tema']) ? trim((string) $pagina['tema']) : '', 'bloques' => array());
        $bloques = isset($pagina['bloques']) && is_array($pagina['bloques']) ? $pagina['bloques'] : array();
        foreach ($bloques as $bloque) {
            $normalizado = opg_periodico_validar_bloque($bloque, $errores);
            if ($normalizado) { if ($normalizado['tipo'] === 'portada') { $portadas++; } $pagina_normalizada['bloques'][] = $normalizado; }
        }
        $datos['paginas'][] = $pagina_normalizada;
    }
    if ($portadas !== 1 || empty($datos['paginas'][0]['bloques']) || $datos['paginas'][0]['bloques'][0]['tipo'] !== 'portada') { $errores[] = 'La primera página debe empezar con una única portada.'; }
    return empty($errores) ? $datos : null;
}

function opg_periodico_cargar($db, $id)
{
    $id = (int) $id;
    $q = $db->simple_select('op_periodicos', '*', "id='{$id}'");
    $edicion = $db->fetch_array($q);
    if (!$edicion) { return null; }
    $edicion['paginas'] = array();
    $paginas = $db->simple_select('op_periodico_paginas', '*', "periodico_id='{$id}'", array('order_by' => 'orden'));
    while ($pagina = $db->fetch_array($paginas)) {
        $pagina['bloques'] = array();
        $bloques = $db->simple_select('op_periodico_bloques', '*', "pagina_id='{$pagina['id']}'", array('order_by' => 'orden'));
        while ($bloque = $db->fetch_array($bloques)) { $pagina['bloques'][] = array('tipo' => $bloque['tipo'], 'contenido' => json_decode($bloque['contenido_json'], true) ?: array()); }
        $edicion['paginas'][] = $pagina;
    }
    return $edicion;
}

function opg_periodico_conflicto($db, $datos, $id = 0)
{
    $id = (int) $id;
    $excluir = $id ? " AND id!='{$id}'" : '';
    $numero = (int) $datos['numero'];
    $slug = $db->escape_string($datos['slug']);
    $publicacion = $db->escape_string(opg_periodico_publicacion($datos['publicacion'] ?? 'periodico'));
    $q = $db->simple_select('op_periodicos', 'id', "publicacion='{$publicacion}' AND (numero='{$numero}' OR slug='{$slug}'){$excluir}", array('limit' => 1));
    return (bool) $db->fetch_array($q);
}

function opg_periodico_auditar($db, $id, $uid, $accion, $antes, $despues)
{
    $datos = $db->escape_string(json_encode(array('antes' => $antes, 'despues' => $despues), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $db->insert_query('op_periodico_auditoria', array('periodico_id' => (int) $id, 'uid' => (int) $uid, 'accion' => $db->escape_string($accion), 'detalle_json' => $datos, 'fecha' => date('Y-m-d H:i:s')));
}

function opg_periodico_borrar_contenido($db, $id)
{
    $id = (int) $id;
    $paginas = $db->simple_select('op_periodico_paginas', 'id', "periodico_id='{$id}'");
    while ($pagina = $db->fetch_array($paginas)) {
        $db->delete_query('op_periodico_bloques', "pagina_id='" . (int) $pagina['id'] . "'");
    }
    $db->delete_query('op_periodico_paginas', "periodico_id='{$id}'");
}

function opg_periodico_guardar($db, $id, $datos, $uid)
{
    $ahora = date('Y-m-d H:i:s'); $id = (int) $id;
    $antes = $id ? opg_periodico_cargar($db, $id) : null;
    if ($antes) {
        // El destino se decide al crear la edición y no puede cambiarse al editarla.
        $datos['publicacion'] = opg_periodico_publicacion($antes['publicacion'] ?? 'periodico');
    }
    $fila = array('publicacion' => $db->escape_string(opg_periodico_publicacion($datos['publicacion'] ?? 'periodico')), 'slug' => $db->escape_string($datos['slug']), 'numero' => $datos['numero'], 'titulo' => $db->escape_string($datos['titulo']), 'subtitulo' => $db->escape_string($datos['subtitulo']), 'portada' => $db->escape_string($datos['portada']), 'tema' => $db->escape_string($datos['tema']), 'firma_visible' => $db->escape_string($datos['firma_visible']), 'fecha_actualizacion' => $ahora);
    $db->write_query('START TRANSACTION');
    if ($id) { $db->update_query('op_periodicos', $fila, "id='{$id}'"); opg_periodico_borrar_contenido($db, $id); }
    else { $fila['estado'] = 'borrador'; $fila['autor_uid'] = (int) $uid; $fila['fecha_creacion'] = $ahora; $id = (int) $db->insert_query('op_periodicos', $fila); }
    foreach ($datos['paginas'] as $orden_pagina => $pagina) {
        $pagina_id = (int) $db->insert_query('op_periodico_paginas', array('periodico_id' => $id, 'orden' => $orden_pagina + 1, 'titulo' => $db->escape_string($pagina['titulo']), 'tema' => $db->escape_string($pagina['tema'])));
        foreach ($pagina['bloques'] as $orden_bloque => $bloque) { $db->insert_query('op_periodico_bloques', array('pagina_id' => $pagina_id, 'orden' => $orden_bloque + 1, 'tipo' => $db->escape_string($bloque['tipo']), 'contenido_json' => $db->escape_string(json_encode($bloque['contenido'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))); }
    }
    opg_periodico_auditar($db, $id, $uid, $id && $antes ? 'edicion_actualizada' : 'edicion_creada', $antes, $datos);
    $db->write_query('COMMIT');
    return $id;
}

function opg_periodico_buscar_publico($db, $numero = 0, $slug = '', $publicacion = 'periodico')
{
    $publicacion = $db->escape_string(opg_periodico_publicacion($publicacion));
    $where = "publicacion='{$publicacion}' AND " . (($numero > 0 || $slug !== '') ? "estado IN ('publicado','archivado')" : "estado='publicado'");
    if ($numero > 0) { $where .= " AND numero='" . (int) $numero . "'"; }
    elseif ($slug !== '') { $where .= " AND slug='" . $db->escape_string($slug) . "'"; }
    $q = $db->simple_select('op_periodicos', 'id', $where, array('order_by' => 'fecha_publicacion', 'order_dir' => 'DESC', 'limit' => 1));
    $fila = $db->fetch_array($q);
    return $fila ? opg_periodico_cargar($db, $fila['id']) : null;
}

function opg_periodico_cambiar_estado($db, $id, $estado, $uid)
{
    $estados = array('borrador', 'publicado', 'archivado');
    $id = (int) $id;
    if (!in_array($estado, $estados, true) || !$id) { return false; }
    $edicion = opg_periodico_cargar($db, $id);
    if (!$edicion) { return false; }
    $ahora = date('Y-m-d H:i:s');
    $fila = array('estado' => $db->escape_string($estado), 'fecha_actualizacion' => $ahora);
    $db->write_query('START TRANSACTION');
    if ($estado === 'publicado') {
        $publicacion = $db->escape_string(opg_periodico_publicacion($edicion['publicacion'] ?? 'periodico'));
        $anteriores = $db->simple_select('op_periodicos', 'id,estado', "publicacion='{$publicacion}' AND estado='publicado' AND id!='{$id}'");
        while ($anterior = $db->fetch_array($anteriores)) {
            $anterior_id = (int) $anterior['id'];
            $db->update_query('op_periodicos', array('estado' => 'archivado', 'fecha_actualizacion' => $ahora), "id='{$anterior_id}'");
            opg_periodico_auditar($db, $anterior_id, $uid, 'estado_archivado', array('estado' => 'publicado'), array('estado' => 'archivado'));
        }
    }
    if ($estado === 'publicado' && empty($edicion['fecha_publicacion'])) { $fila['fecha_publicacion'] = date('Y-m-d H:i:s'); }
    $db->update_query('op_periodicos', $fila, "id='{$id}'");
    opg_periodico_auditar($db, $id, $uid, 'estado_' . $estado, array('estado' => $edicion['estado']), array('estado' => $estado));
    $db->write_query('COMMIT');
    return true;
}

function opg_periodico_listar($db, $filtro = '', $publicacion = '')
{
    $condiciones = array();
    if (in_array($filtro, array('borrador', 'publicado', 'archivado'), true)) { $condiciones[] = "estado='" . $db->escape_string($filtro) . "'"; }
    if (opg_periodico_publicacion_valida($publicacion)) { $condiciones[] = "publicacion='" . $db->escape_string($publicacion) . "'"; }
    $where = implode(' AND ', $condiciones);
    $resultado = $db->simple_select('op_periodicos', '*', $where, array('order_by' => 'numero', 'order_dir' => 'DESC'));
    $ediciones = array();
    while ($fila = $db->fetch_array($resultado)) { $ediciones[] = $fila; }
    return $ediciones;
}

function opg_periodico_archivo_publico($db, $anio = 0, $publicacion = 'periodico')
{
    $publicacion = $db->escape_string(opg_periodico_publicacion($publicacion));
    $where = "publicacion='{$publicacion}' AND estado IN ('publicado','archivado')";
    if ($anio >= 2000 && $anio <= 9999) { $where .= " AND YEAR(fecha_publicacion)='" . (int) $anio . "'"; }
    $resultado = $db->simple_select('op_periodicos', 'numero,slug,titulo,portada,fecha_publicacion', $where, array('order_by' => 'fecha_publicacion', 'order_dir' => 'DESC'));
    $ediciones = array();
    while ($fila = $db->fetch_array($resultado)) { $ediciones[] = $fila; }
    return $ediciones;
}

function opg_periodico_render_bbcode($texto)
{
    global $parser;
    if (!isset($parser) || !is_object($parser)) {
        require_once MYBB_ROOT . 'inc/class_parser.php';
        $parser = new postParser;
    }
    return $parser->parse_message($texto, array('allow_html' => 0, 'allow_mycode' => 1, 'allow_smilies' => 1, 'allow_imgcode' => 1, 'filter_badwords' => 1, 'nl2br' => 1));
}

function opg_periodico_render_bloque($bloque)
{
    $tipo = $bloque['tipo']; $c = $bloque['contenido'];
    if ($tipo === 'separador') { return '<hr class="periodico-separador">'; }
    if ($tipo === 'wanted') { return '<aside class="periodico-wanted"><img src="' . opg_periodico_esc($c['imagen']) . '" alt="' . opg_periodico_esc($c['nombre']) . '"><div><strong>WANTED</strong><h3>' . opg_periodico_esc($c['nombre']) . '</h3><p>' . opg_periodico_esc($c['recompensa']) . '</p></div></aside>'; }
    $canon = !empty($c['canon']);
    $estado_canon = '<span class="periodico-canon periodico-canon--' . ($canon ? 'si' : 'no') . '">' . ($canon ? 'Canon' : 'No canon') . '</span>';
    if ($tipo === 'galeria') {
        $imagenes = '';
        foreach ((array) $c['imagenes'] as $imagen) { if ($imagen !== '') { $imagenes .= '<img src="' . opg_periodico_esc($imagen) . '" alt="' . opg_periodico_esc($c['titulo']) . '">'; } }
        return '<section class="periodico-bloque periodico-bloque--galeria">' . $estado_canon . '<h2>' . opg_periodico_esc($c['titulo']) . '</h2><div class="periodico-galeria">' . $imagenes . '</div><div class="periodico-cuerpo">' . opg_periodico_render_bbcode($c['cuerpo']) . '</div></section>';
    }
    if ($tipo === 'dos_columnas') {
        return '<section class="periodico-bloque periodico-bloque--dos-columnas">' . $estado_canon . '<h2>' . opg_periodico_esc($c['titulo']) . '</h2><div class="periodico-columnas"><div>' . opg_periodico_render_bbcode($c['izquierda']) . '</div><div>' . opg_periodico_render_bbcode($c['derecha']) . '</div></div></section>';
    }
    $titulo = !empty($c['titular']) ? $c['titular'] : $c['titulo'];
    $imagen = !empty($c['imagen']) ? '<figure><img src="' . opg_periodico_esc($c['imagen']) . '" alt="' . opg_periodico_esc($titulo) . '"><figcaption>' . opg_periodico_esc($c['pie']) . '</figcaption></figure>' : '';
    $enlace = !empty($c['enlace_relacionado']) ? '<a class="periodico-enlace" href="' . (ctype_digit($c['enlace_relacionado']) ? '/showthread.php?tid=' . (int) $c['enlace_relacionado'] : opg_periodico_esc($c['enlace_relacionado'])) . '">Ver tema relacionado</a>' : '';
    return '<article class="periodico-bloque periodico-bloque--' . opg_periodico_esc($tipo) . '">' . $estado_canon . '<h2>' . opg_periodico_esc($titulo) . '</h2>' . (!empty($c['bajada']) || !empty($c['entradilla']) ? '<p class="periodico-entradilla">' . opg_periodico_esc(!empty($c['bajada']) ? $c['bajada'] : $c['entradilla']) . '</p>' : '') . $imagen . '<div class="periodico-cuerpo">' . opg_periodico_render_bbcode($c['cuerpo']) . '</div>' . $enlace . '</article>';
}

function opg_periodico_render_edicion($edicion)
{
    $publicacion = opg_periodico_publicacion($edicion['publicacion'] ?? 'periodico');
    $nombre_publicacion = opg_periodico_publicacion_nombre($publicacion);
    $html = '<section class="periodico-edicion publicacion-' . str_replace('_', '-', $publicacion) . ' tema-' . opg_periodico_esc($edicion['tema']) . '"><header class="periodico-masthead"><span>' . opg_periodico_esc(mb_strtoupper($nombre_publicacion)) . '</span><h1>' . opg_periodico_esc($edicion['titulo']) . '</h1><p>' . opg_periodico_esc($edicion['subtitulo']) . '</p><small>Edición ' . (int) $edicion['numero'] . ' · ' . opg_periodico_esc($edicion['firma_visible']) . '</small></header>';
    foreach ($edicion['paginas'] as $indice => $pagina) { $html .= '<section class="periodico-pagina" id="pagina-' . ($indice + 1) . '">'; foreach ($pagina['bloques'] as $bloque) { $html .= opg_periodico_render_bloque($bloque); } $html .= '</section>'; }
    return $html . '</section>';
}

// ─── Buzón de prensa ──────────────────────────────────────────────────────────
// Cualquier usuario envía noticias firmadas (encabezado, subencabezado y contenido en BBCode,
// con [img]) a una publicación. Staff y narradores las revisan: aceptar, rechazar, editar,
// copiar su BBCode o añadirlas como noticia a un borrador de esa publicación.

function opg_buzon_estados()
{
    return array(
        'pendiente' => 'Pendiente de revisión',
        'aceptada'  => 'Aceptada',
        'incluida'  => 'Incluida en una edición',
        'rechazada' => 'Rechazada',
    );
}

/** Máximo de envíos pendientes por usuario, para que el buzón no se llene de golpe. */
function opg_buzon_max_pendientes()
{
    return 5;
}

/** Valida y normaliza un envío. Devuelve el array limpio o null (con $errores rellenos). */
function opg_buzon_validar($entrada, &$errores)
{
    $errores = array();
    $datos = array(
        'publicacion'   => isset($entrada['publicacion']) ? trim((string) $entrada['publicacion']) : '',
        'firma'         => isset($entrada['firma']) ? trim((string) $entrada['firma']) : '',
        'encabezado'    => isset($entrada['encabezado']) ? trim((string) $entrada['encabezado']) : '',
        'subencabezado' => isset($entrada['subencabezado']) ? trim((string) $entrada['subencabezado']) : '',
        'contenido'     => isset($entrada['contenido']) ? trim((string) $entrada['contenido']) : '',
    );
    if (!opg_periodico_publicacion_valida($datos['publicacion'])) { $errores[] = 'Elige a qué periódico va la noticia.'; }
    if ($datos['firma'] === '' || my_strlen($datos['firma']) > 120) { $errores[] = 'La noticia debe ir firmada (máximo 120 caracteres).'; }
    if ($datos['encabezado'] === '' || my_strlen($datos['encabezado']) > 255) { $errores[] = 'El encabezado es obligatorio (máximo 255 caracteres).'; }
    if ($datos['subencabezado'] === '' || my_strlen($datos['subencabezado']) > 500) { $errores[] = 'El subencabezado es obligatorio (máximo 500 caracteres).'; }
    if ($datos['contenido'] === '' || my_strlen($datos['contenido']) > 30000) { $errores[] = 'El contenido es obligatorio (máximo 30.000 caracteres).'; }
    // Imágenes sólo con [img] y por https o desde /images/op/uploads/ (mismo criterio que el periódico).
    if (preg_match_all('#\[img(?:=[^\]]*)?\](.*?)\[/img\]#is', $datos['contenido'], $m)) {
        foreach ($m[1] as $url) {
            if (!opg_periodico_url_imagen_valida(trim($url))) {
                $errores[] = 'Las imágenes deben ser enlaces https o de /images/op/uploads/: ' . trim($url);
                break;
            }
        }
    }
    return empty($errores) ? $datos : null;
}

function opg_buzon_cargar($db, $id)
{
    $q = $db->simple_select('op_periodico_buzon', '*', "id='" . (int) $id . "'");
    return $db->fetch_array($q) ?: null;
}

/** BBCode listo para copiar en el editor del periódico o en un mensaje. */
function opg_buzon_bbcode($noticia)
{
    return '[size=x-large][b]' . $noticia['encabezado'] . "[/b][/size]\n"
        . '[i]' . $noticia['subencabezado'] . "[/i]\n\n"
        . $noticia['contenido'] . "\n\n"
        . '[align=right][i]— ' . $noticia['firma'] . '[/i][/align]';
}

/** Vista previa en HTML (BBCode sin HTML, con [img]). */
function opg_buzon_render($noticia)
{
    return '<article class="buzon-noticia">'
        . '<h2>' . opg_periodico_esc($noticia['encabezado']) . '</h2>'
        . '<p class="buzon-noticia__sub">' . opg_periodico_esc($noticia['subencabezado']) . '</p>'
        . '<div class="buzon-noticia__cuerpo">' . opg_periodico_render_bbcode($noticia['contenido']) . '</div>'
        . '<p class="buzon-noticia__firma">— ' . opg_periodico_esc($noticia['firma']) . '</p>'
        . '</article>';
}

/** Borradores de una publicación a los que se puede añadir una noticia. */
function opg_buzon_borradores($db, $publicacion)
{
    $publicacion = $db->escape_string(opg_periodico_publicacion($publicacion));
    $q = $db->simple_select('op_periodicos', 'id,numero,titulo', "publicacion='{$publicacion}' AND estado='borrador'", array('order_by' => 'numero', 'order_dir' => 'DESC'));
    $lista = array();
    while ($fila = $db->fetch_array($q)) { $lista[] = $fila; }
    return $lista;
}

/**
 * Añade la noticia como bloque "noticia" al final de la última página de un borrador de la
 * misma publicación, y la marca como incluida. Devuelve '' si todo fue bien o el error.
 */
function opg_buzon_incluir_en_edicion($db, $noticia, $periodico_id, $uid)
{
    $edicion = opg_periodico_cargar($db, $periodico_id);
    if (!$edicion) { return 'No existe esa edición.'; }
    if (($edicion['estado'] ?? '') !== 'borrador') { return 'Sólo se puede añadir a ediciones en borrador.'; }
    if (opg_periodico_publicacion($edicion['publicacion'] ?? 'periodico') !== opg_periodico_publicacion($noticia['publicacion'])) {
        return 'La edición es de otra publicación.';
    }
    $payload = array(
        'publicacion' => opg_periodico_publicacion($edicion['publicacion'] ?? 'periodico'),
        'numero' => (int) $edicion['numero'], 'titulo' => $edicion['titulo'], 'subtitulo' => $edicion['subtitulo'],
        'slug' => $edicion['slug'], 'portada' => $edicion['portada'], 'tema' => $edicion['tema'],
        'firma_visible' => $edicion['firma_visible'], 'paginas' => array(),
    );
    foreach ($edicion['paginas'] as $pagina) {
        $payload['paginas'][] = array('titulo' => $pagina['titulo'], 'tema' => $pagina['tema'], 'bloques' => $pagina['bloques']);
    }
    if (empty($payload['paginas'])) { return 'La edición no tiene páginas.'; }
    $ultima = count($payload['paginas']) - 1;
    $payload['paginas'][$ultima]['bloques'][] = array('tipo' => 'noticia', 'contenido' => array(
        'titular' => $noticia['encabezado'], 'bajada' => $noticia['subencabezado'],
        'cuerpo' => $noticia['contenido'], 'autor' => $noticia['firma'], 'canon' => false,
    ));
    $errores = array();
    $datos = opg_periodico_validar_payload($payload, $errores);
    if (!$datos) { return 'No se pudo añadir: ' . implode(' ', $errores); }
    opg_periodico_guardar($db, (int) $edicion['id'], $datos, $uid);
    $db->update_query('op_periodico_buzon', array(
        'estado' => 'incluida', 'periodico_id' => (int) $edicion['id'],
        'revisor_uid' => (int) $uid, 'fecha_revision' => date('Y-m-d H:i:s'),
    ), "id='" . (int) $noticia['id'] . "'");
    return '';
}

/** Estilos comunes de las páginas del buzón (no dependen de periodico.css). */
function opg_buzon_css()
{
    return '<style>
.buzon{max-width:1000px;margin:0 auto;padding:10px 16px;font-family:InterRegular,sans-serif;color:#2b1a10}
.buzon h1{font-family:moonGetHeavy,sans-serif;letter-spacing:1px;margin:6px 0}
.buzon-card{background:#fff7e8;border:2px solid #3a2414;border-radius:10px;padding:14px 16px;margin:12px 0;box-shadow:0 3px 0 #3a2414}
.buzon-form label{display:block;margin:10px 0 4px;font-weight:bold}
.buzon-form input[type=text],.buzon-form select,.buzon-form textarea{width:100%;box-sizing:border-box;padding:7px;border:1px solid #8a6a4a;border-radius:6px;font:inherit}
.buzon-form textarea{min-height:260px;font-family:monospace}
.buzon-ayuda{font-size:12px;color:#6b5240}
.buzon-alerta{background:#ffe1e1;border:2px solid #b30000;border-radius:8px;padding:10px;margin:10px 0}
.buzon-ok{background:#e3ffe1;border:2px solid #217a1d;border-radius:8px;padding:10px;margin:10px 0}
.buzon-estado{display:inline-block;padding:2px 10px;border-radius:999px;font-size:11px;font-weight:bold;color:#fff;background:#777}
.buzon-estado--pendiente{background:#c27a00}.buzon-estado--aceptada{background:#217a1d}.buzon-estado--incluida{background:#1d4f9a}.buzon-estado--rechazada{background:#9a1d1d}
.buzon-noticia{background:#fffdf7;border:1px solid #d8c4a4;border-radius:8px;padding:12px 16px}
.buzon-noticia h2{font-family:moonGetHeavy,sans-serif;margin:0 0 4px}
.buzon-noticia__sub{font-style:italic;margin:0 0 10px}
.buzon-noticia__cuerpo img{max-width:100%}
.buzon-noticia__firma{text-align:right;font-style:italic}
.buzon-filtros a{display:inline-block;margin:3px;padding:4px 10px;border:1px solid #3a2414;border-radius:999px;text-decoration:none;color:#3a2414;background:#fff}
.buzon-filtros a.activo{background:#3a2414;color:#fff}
.buzon-acciones{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px;align-items:center}
.buzon-tabla{width:100%;border-collapse:collapse}.buzon-tabla td,.buzon-tabla th{border-bottom:1px solid #d8c4a4;padding:6px;text-align:left;vertical-align:top}
</style>';
}
