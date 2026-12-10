<?php
/**
 * Bandas — librería compartida (op/banda.php, op/banda_miembros.php y el BBCode [banda=ID]).
 *
 * Identidades: cada cuenta puede pertenecer a DOS bandas como máximo, una con su
 * personaje principal (identidad 0) y otra con su ficha secreta (identidad 1,
 * mybb_op_fichas_secret con secret_number=1). La identidad cuenta igual si se
 * lidera la banda (op_bandas.owner_identidad) o si se es miembro
 * (op_banda_miembros.identidad).
 *
 * Privacidad: un miembro con identidad secreta se muestra con el nombre/avatar de
 * su ficha secreta y sin enlace al perfil; la cuenta real solo la ven el propio
 * usuario y el staff.
 *
 * Tipo de banda = facción del líder (la de su ficha principal o la secreta,
 * según con qué identidad la lidere).
 */

if (!defined('IN_MYBB')) {
    die('Direct access not allowed.');
}

define('BANDA_ID_PRINCIPAL', 0);
define('BANDA_ID_SECRETA', 1);

function banda_h($s)
{
    return htmlspecialchars_uni((string)$s);
}

/** Crea/actualiza las tablas. Idempotente: se llama al activar el plugin y como red de seguridad desde las páginas. */
function banda_schema()
{
    global $db;
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;

    $p = TABLE_PREFIX;
    if (!$db->table_exists('op_bandas')) {
        $db->write_query("CREATE TABLE `{$p}op_bandas` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `nombre` varchar(100) NOT NULL DEFAULT '',
            `owner_uid` int(11) NOT NULL DEFAULT '0',
            `descripcion` text,
            `bandera` varchar(500) NOT NULL DEFAULT '',
            `fecha` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id`),
            UNIQUE KEY `nombre` (`nombre`),
            KEY `owner_uid` (`owner_uid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!$db->table_exists('op_banda_miembros')) {
        $db->write_query("CREATE TABLE `{$p}op_banda_miembros` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `banda_id` int(11) NOT NULL,
            `owner_uid` int(11) NOT NULL DEFAULT '0',
            `miembro_uid` int(11) NOT NULL DEFAULT '0',
            `fecha` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_member` (`banda_id`,`miembro_uid`),
            KEY `miembro_uid` (`miembro_uid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!$db->table_exists('op_banda_invitaciones')) {
        $db->write_query("CREATE TABLE `{$p}op_banda_invitaciones` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `banda_id` int(11) NOT NULL,
            `owner_uid` int(11) NOT NULL DEFAULT '0',
            `miembro_uid` int(11) NOT NULL DEFAULT '0',
            `fecha` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_invite` (`banda_id`,`miembro_uid`),
            KEY `miembro_uid` (`miembro_uid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    if (!$db->table_exists('op_banda_chat')) {
        $db->write_query("CREATE TABLE `{$p}op_banda_chat` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `banda_id` int(11) NOT NULL,
            `uid` int(11) NOT NULL DEFAULT '0',
            `identidad` tinyint(1) NOT NULL DEFAULT '0',
            `mensaje` text NOT NULL,
            `fecha` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id`),
            KEY `banda_id` (`banda_id`, `id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!$db->table_exists('op_banda_temas')) {
        $db->write_query("CREATE TABLE `{$p}op_banda_temas` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `banda_id` int(11) NOT NULL,
            `tid` int(11) NOT NULL,
            `nota` varchar(255) NOT NULL DEFAULT '',
            `uid` int(11) NOT NULL DEFAULT '0',
            `identidad` tinyint(1) NOT NULL DEFAULT '0',
            `fecha` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id`),
            UNIQUE KEY `banda_tid` (`banda_id`, `tid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    if (!$db->table_exists('op_banda_comunicados')) {
        $db->write_query("CREATE TABLE `{$p}op_banda_comunicados` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `banda_id` int(11) NOT NULL,
            `titulo` varchar(150) NOT NULL DEFAULT '',
            `contenido` mediumtext NOT NULL,
            `uid` int(11) NOT NULL DEFAULT '0',
            `identidad` tinyint(1) NOT NULL DEFAULT '0',
            `publico` tinyint(1) NOT NULL DEFAULT '0',
            `fijado` tinyint(1) NOT NULL DEFAULT '0',
            `fecha` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id`),
            KEY `banda_id` (`banda_id`, `fijado`, `fecha`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!$db->table_exists('op_banda_votaciones')) {
        $db->write_query("CREATE TABLE `{$p}op_banda_votaciones` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `banda_id` int(11) NOT NULL,
            `pregunta` varchar(255) NOT NULL DEFAULT '',
            `opciones` text NOT NULL,
            `uid` int(11) NOT NULL DEFAULT '0',
            `identidad` tinyint(1) NOT NULL DEFAULT '0',
            `cierre` int(11) NOT NULL DEFAULT '0',
            `cerrada` tinyint(1) NOT NULL DEFAULT '0',
            `fecha` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id`),
            KEY `banda_id` (`banda_id`, `fecha`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!$db->table_exists('op_banda_votos')) {
        $db->write_query("CREATE TABLE `{$p}op_banda_votos` (
            `votacion_id` int(11) NOT NULL,
            `uid` int(11) NOT NULL,
            `opcion` tinyint(3) NOT NULL DEFAULT '0',
            `fecha` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`votacion_id`, `uid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    // Flota: cualquier número de barcos de los miembros (antes, un único barco del líder en op_bandas.barco_id)
    if (!$db->table_exists('op_banda_barcos')) {
        $db->write_query("CREATE TABLE " . TABLE_PREFIX . "op_banda_barcos (
            banda_id INT UNSIGNED NOT NULL,
            barco_id VARCHAR(80) NOT NULL,
            owner_uid INT UNSIGNED NOT NULL,
            anadido_por INT UNSIGNED NOT NULL DEFAULT 0,
            fecha INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (banda_id, barco_id, owner_uid),
            KEY owner_uid (owner_uid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if ($db->field_exists('barco_id', 'op_bandas')) {
            $db->write_query("INSERT IGNORE INTO " . TABLE_PREFIX . "op_banda_barcos (banda_id, barco_id, owner_uid, anadido_por, fecha)
                SELECT id, barco_id, owner_uid, owner_uid, fecha FROM " . TABLE_PREFIX . "op_bandas
                WHERE barco_id <> ''" . ($db->field_exists('owner_identidad', 'op_bandas') ? " AND owner_identidad = 0" : ''));
        }
    }

    $cols = array(
        'op_bandas' => array(
            'banda_sonora'    => "VARCHAR(255) NOT NULL DEFAULT ''",
            'owner_identidad' => "TINYINT(1) NOT NULL DEFAULT '0'",
            'owner_rango'     => "VARCHAR(50) NOT NULL DEFAULT 'Capitán'",
            'barco_id'        => "VARCHAR(80) NOT NULL DEFAULT ''",
            'reclutando'      => "TINYINT(1) NOT NULL DEFAULT '0'",
            'etiqueta'        => "VARCHAR(40) NOT NULL DEFAULT ''",
        ),
        'op_banda_miembros' => array(
            'identidad' => "TINYINT(1) NOT NULL DEFAULT '0'",
            'rango'     => "VARCHAR(50) NOT NULL DEFAULT 'Miembro'",
            'orden'     => "INT UNSIGNED NOT NULL DEFAULT '0'",   // posición elegida por el líder (0 = sin colocar: al final)
        ),
        'op_banda_votos' => array(
            'identidad' => "TINYINT(1) NOT NULL DEFAULT '0'",
        ),
        'op_banda_invitaciones' => array(
            'identidad' => "TINYINT(1) NOT NULL DEFAULT '0'",
            'tipo'      => "VARCHAR(12) NOT NULL DEFAULT 'invitacion'",
        ),
    );
    foreach ($cols as $tabla => $defs) {
        foreach ($defs as $col => $def) {
            if (!$db->field_exists($col, $tabla)) {
                $db->write_query("ALTER TABLE `{$p}{$tabla}` ADD `{$col}` {$def}");
            }
        }
    }
}

/** ¿Está ya la estructura nueva? (para el _is_installed / comprobaciones baratas) */
/**
 * Etiqueta con la que el grupo se llama a sí mismo (Tripulación, Escuadrón, Familia, Banda...),
 * elegida por el líder igual que los rangos. Por defecto, «Tripulación».
 */
function banda_etiqueta($banda)
{
    $e = isset($banda['etiqueta']) ? trim((string)$banda['etiqueta']) : '';
    return $e !== '' ? $e : 'Tripulación';
}

function banda_schema_ok()
{
    global $db;
    return $db->table_exists('op_bandas')
        && $db->table_exists('op_banda_chat')
        && $db->table_exists('op_banda_temas')
        && $db->table_exists('op_banda_comunicados')
        && $db->table_exists('op_banda_votos')
        && $db->table_exists('op_banda_barcos')
        && $db->field_exists('banda_sonora', 'op_bandas')
        && $db->field_exists('identidad', 'op_banda_votos')
        && $db->field_exists('owner_identidad', 'op_bandas')
        && $db->field_exists('identidad', 'op_banda_miembros')
        && $db->field_exists('orden', 'op_banda_miembros')
        && $db->field_exists('tipo', 'op_banda_invitaciones');
}

function banda_es_staff($uid)
{
    $uid = (int)$uid;
    if (!$uid) return false;
    return (function_exists('is_staff') && is_staff($uid)) || (function_exists('is_mod') && is_mod($uid));
}

/** Ficha secreta (secret_number=1) de una cuenta, o null. */
function banda_ficha_secreta($uid)
{
    global $db;
    static $cache = array();
    $uid = (int)$uid;
    if (!array_key_exists($uid, $cache)) {
        $cache[$uid] = null;
        if ($uid && $db->table_exists('op_fichas_secret')) {
            $r = $db->fetch_array($db->simple_select('op_fichas_secret', 'nombre, apodo, faccion, rango, avatar1',
                "fid='$uid' AND secret_number='1'", array('limit' => 1)));
            if ($r) $cache[$uid] = $r;
        }
    }
    return $cache[$uid];
}

/** Ficha principal (aprobada o no) de una cuenta, o null. */
function banda_ficha_principal($uid)
{
    global $db;
    static $cache = array();
    $uid = (int)$uid;
    if (!array_key_exists($uid, $cache)) {
        $r = $uid ? $db->fetch_array($db->simple_select('op_fichas', 'nombre, apodo, faccion, rango, avatar1', "fid='$uid'", array('limit' => 1))) : null;
        $cache[$uid] = $r ? $r : null;
    }
    return $cache[$uid];
}

function banda_faccion_norm($f)
{
    $f = trim((string)$f);
    if ($f === '') $f = 'Civil';
    return function_exists('op_faccion_normalizar') ? op_faccion_normalizar($f) : $f;
}

/**
 * Paleta de las páginas de bandas: [acento (legible sobre oscuro), profundo (texto sobre
 * pergamino / degradados), imagen de fondo de la facción]. Propia en vez de
 * op_faccion_colors() porque algunas de esas son ilegibles aquí (CipherPol es casi negro).
 */
function banda_paleta($f)
{
    $f = banda_faccion_norm($f);
    $p = array(
        'Pirata'         => array('#ef5350', '#7f0000', 'Pirata'),
        'Marina'         => array('#4fc3f7', '#01579b', 'Marina'),
        'CipherPol'      => array('#b388ff', '#311b92', 'CipherPol'),
        'Revolucionario' => array('#d7b98a', '#5d4037', 'Revolucionario'),
        'Cazadores'      => array('#66d066', '#1b5e20', 'Cazadores'),
        'Civil'          => array('#f48fb1', '#880e4f', 'Civil'),
    );
    $r = isset($p[$f]) ? $p[$f] : array('#ffb74d', '#5d3a00', 'Civil');
    $r[2] = '/images/op/ficha/FondoMultipleFicha' . $r[2] . '_One_Piece_Gaiden_Foro_Rol.png';
    return $r;
}

function banda_faccion_label($f)
{
    $f = banda_faccion_norm($f);
    return function_exists('op_faccion_nombre_visible') ? op_faccion_nombre_visible($f) : $f;
}

/**
 * Datos visibles de una identidad: nombre, avatar, facción, enlace (vacío si secreta)
 * y la cuenta real solo cuando $viewer puede verla.
 */
function banda_persona($uid, $identidad, $viewer = 0)
{
    global $db;
    $uid = (int)$uid;
    $identidad = (int)$identidad;
    $avatar_def = '/images/op/uploads/AvatarBiografia_One_Piece_Gaiden_Foro_Rol.png';

    if ($identidad === BANDA_ID_SECRETA) {
        $s = banda_ficha_secreta($uid);
        $p = array(
            'nombre'  => $s && $s['nombre'] !== '' ? $s['nombre'] : 'Personaje secreto',
            'avatar'  => $s && $s['avatar1'] !== '' ? $s['avatar1'] : $avatar_def,
            'faccion' => banda_faccion_norm($s ? $s['faccion'] : 'Civil'),
            'link'    => '',
            'secreta' => true,
        );
    } else {
        $f = banda_ficha_principal($uid);
        if (!$f) {
            $u = $db->fetch_array($db->simple_select('users', 'username', "uid='$uid'"));
        }
        $p = array(
            'nombre'  => $f && $f['nombre'] !== '' ? $f['nombre'] : (!empty($u['username']) ? $u['username'] : 'UID ' . $uid),
            'avatar'  => $f && $f['avatar1'] !== '' ? $f['avatar1'] : $avatar_def,
            'faccion' => banda_faccion_norm($f ? $f['faccion'] : 'Civil'),
            'link'    => '/member.php?action=profile&uid=' . $uid,
            'secreta' => false,
        );
    }

    $p['cuenta'] = '';
    if ($p['secreta'] && $viewer && ((int)$viewer === $uid || banda_es_staff($viewer))) {
        $u = $db->fetch_array($db->simple_select('users', 'username', "uid='$uid'"));
        $p['cuenta'] = $u ? $u['username'] : ('UID ' . $uid);
    }
    return $p;
}

/** Nombre con enlace (o sin él si es secreta) + cuenta real si procede. */
function banda_persona_html($p, $estilo = 'color:#fff;font-weight:bold;')
{
    $nombre = banda_h($p['nombre']);
    $html = $p['link'] !== ''
        ? "<a href='" . banda_h($p['link']) . "' style='$estilo text-decoration:none;'>$nombre</a>"
        : "<span style='$estilo'>$nombre</span>";
    if ($p['cuenta'] !== '') {
        $html .= " <span class='bnd-cuenta' style='font-size:11px;font-weight:normal;font-family:Arial,sans-serif;background:#2c1810;color:#ffd54f;padding:1px 7px;border-radius:8px;white-space:nowrap;' title='Solo lo ves tú (o el staff)'>🕶️ " . banda_h($p['cuenta']) . "</span>";
    }
    return $html;
}

function banda_get($id)
{
    global $db;
    $id = (int)$id;
    if (!$id) return null;
    $b = $db->fetch_array($db->simple_select('op_bandas', '*', "id='$id'"));
    return $b ? $b : null;
}

function banda_faccion($banda)
{
    $p = banda_persona((int)$banda['owner_uid'], (int)$banda['owner_identidad']);
    return $p['faccion'];
}

/** id de la banda en la que está (lidera o pertenece) una identidad, o 0. */
function banda_de($uid, $identidad)
{
    global $db;
    $uid = (int)$uid;
    $identidad = (int)$identidad;
    $r = $db->fetch_array($db->simple_select('op_bandas', 'id', "owner_uid='$uid' AND owner_identidad='$identidad'", array('limit' => 1)));
    if ($r) return (int)$r['id'];
    $r = $db->fetch_array($db->simple_select('op_banda_miembros', 'banda_id', "miembro_uid='$uid' AND identidad='$identidad'", array('limit' => 1)));
    return $r ? (int)$r['banda_id'] : 0;
}

/** Relación de una cuenta con una banda: 'lider', 'miembro' o ''. */
function banda_relacion($banda, $uid)
{
    global $db;
    $uid = (int)$uid;
    if (!$uid) return '';
    if ((int)$banda['owner_uid'] === $uid) return 'lider';
    $r = $db->fetch_array($db->simple_select('op_banda_miembros', 'id', "banda_id='" . (int)$banda['id'] . "' AND miembro_uid='$uid'"));
    return $r ? 'miembro' : '';
}

/** Identidad con la que una cuenta está en la banda (líder o miembro), o null si no pertenece. */
function banda_identidad_en($banda, $uid)
{
    global $db;
    $uid = (int)$uid;
    if (!$uid) return null;
    if ((int)$banda['owner_uid'] === $uid) return (int)$banda['owner_identidad'];
    $r = $db->fetch_array($db->simple_select('op_banda_miembros', 'identidad', "banda_id='" . (int)$banda['id'] . "' AND miembro_uid='$uid'"));
    return $r ? (int)$r['identidad'] : null;
}

// ─── Chat ────────────────────────────────────────────────────────────────────

/** Texto de un mensaje: escapado, con enlaces clicables y saltos de línea. */
function banda_chat_texto($s)
{
    $h = banda_h($s);
    $h = preg_replace('#(https?://[^\s<]+)#i', '<a href="$1" target="_blank" rel="noopener nofollow">$1</a>', $h);
    return nl2br($h);
}

/**
 * Mensajes del chat ya listos para JSON. $desde_id > 0: solo posteriores (sondeo);
 * $antes_id > 0: los 50 anteriores (historial); ninguno: los 50 últimos.
 */
function banda_chat_mensajes($banda, $viewer, $desde_id = 0, $antes_id = 0)
{
    global $db, $mybb;
    $bid = (int)$banda['id'];
    $where = "banda_id='$bid'";
    if ($desde_id > 0) $where .= " AND id > '" . (int)$desde_id . "'";
    if ($antes_id > 0) $where .= " AND id < '" . (int)$antes_id . "'";
    $q = $db->simple_select('op_banda_chat', '*', $where, array('order_by' => 'id', 'order_dir' => 'DESC', 'limit' => 50));
    $filas = array();
    while ($r = $db->fetch_array($q)) $filas[] = $r;
    $filas = array_reverse($filas);

    $puede_moderar = ((int)$viewer === (int)$banda['owner_uid']) || banda_es_staff($viewer);
    $personas = array();
    $res = array();
    foreach ($filas as $r) {
        $k = (int)$r['uid'] . '-' . (int)$r['identidad'];
        if (!isset($personas[$k])) $personas[$k] = banda_persona((int)$r['uid'], (int)$r['identidad'], $viewer);
        $p = $personas[$k];
        $res[] = array(
            'id'     => (int)$r['id'],
            'nombre' => banda_h($p['nombre']),
            'cuenta' => banda_h($p['cuenta']),
            'avatar' => banda_h($p['avatar']),
            'link'   => banda_h($p['link']),
            'texto'  => banda_chat_texto($r['mensaje']),
            'fecha'  => my_date('relative', (int)$r['fecha']),
            'propio' => (int)$r['uid'] === (int)$viewer,
            'borrar' => $puede_moderar || (int)$r['uid'] === (int)$viewer,
        );
    }
    return $res;
}

// ─── Comunicados del capitán ─────────────────────────────────────────────────

/** BBCode de MyBB (sin HTML) para los comunicados. */
function banda_bbcode($texto)
{
    global $parser;
    if (!is_object($parser) || !method_exists($parser, 'parse_message')) {
        require_once MYBB_ROOT . 'inc/class_parser.php';
        $parser = new postParser;
    }
    return $parser->parse_message((string)$texto, array(
        'allow_html'      => 0,
        'allow_mycode'    => 1,
        'allow_smilies'   => 1,
        'allow_imgcode'   => 1,
        'allow_videocode' => 1,
        'filter_badwords' => 1,
        'nl2br'           => 1,
    ));
}

/** Comunicados (fijados primero, luego los más recientes). $todos=false: solo los públicos. */
function banda_comunicados($banda, $todos, $limite = 0)
{
    global $db;
    $where = "banda_id='" . (int)$banda['id'] . "'" . ($todos ? '' : " AND publico='1'");
    $opts = array('order_by' => 'fijado DESC, fecha', 'order_dir' => 'DESC');
    if ($limite > 0) $opts['limit'] = (int)$limite;
    $q = $db->simple_select('op_banda_comunicados', '*', $where, $opts);
    $res = array();
    while ($r = $db->fetch_array($q)) $res[] = $r;
    return $res;
}

// ─── Votaciones ──────────────────────────────────────────────────────────────

/** ¿Sigue abierta? (cerrada a mano o con fecha de cierre ya pasada). */
function banda_votacion_abierta($v)
{
    return empty($v['cerrada']) && (!(int)$v['cierre'] || (int)$v['cierre'] > TIME_NOW);
}

/** Votaciones con opciones, recuento y voto propio. Abiertas primero. */
function banda_votaciones($banda, $uid)
{
    global $db;
    $uid = (int)$uid;
    $vots = array();
    $q = $db->simple_select('op_banda_votaciones', '*', "banda_id='" . (int)$banda['id'] . "'", array('order_by' => 'fecha', 'order_dir' => 'DESC', 'limit' => 40));
    while ($v = $db->fetch_array($q)) {
        $ops = json_decode($v['opciones'], true);
        $v['opciones'] = is_array($ops) ? $ops : array();
        $v['recuento'] = array_fill(0, count($v['opciones']), 0);
        $v['total'] = 0;
        $v['mi_voto'] = -1;
        $v['votantes'] = array_fill(0, count($v['opciones']), array());
        $v['abierta'] = banda_votacion_abierta($v);
        $vots[(int)$v['id']] = $v;
    }
    if ($vots) {
        $ids = implode(',', array_keys($vots));
        $q = $db->query("SELECT votacion_id, uid, opcion, identidad FROM " . TABLE_PREFIX . "op_banda_votos WHERE votacion_id IN ($ids) ORDER BY fecha ASC");
        while ($r = $db->fetch_array($q)) {
            $vid = (int)$r['votacion_id'];
            $o = (int)$r['opcion'];
            if (!isset($vots[$vid]['recuento'][$o])) continue;
            $vots[$vid]['recuento'][$o]++;
            $vots[$vid]['total']++;
            $vots[$vid]['votantes'][$o][] = array('uid' => (int)$r['uid'], 'identidad' => (int)$r['identidad']);
            if ((int)$r['uid'] === $uid) $vots[$vid]['mi_voto'] = $o;
        }
    }
    usort($vots, function ($a, $b) {
        if ($a['abierta'] !== $b['abierta']) return $a['abierta'] ? -1 : 1;
        return (int)$b['fecha'] <=> (int)$a['fecha'];
    });
    return $vots;
}

// ─── Crónica de temas ────────────────────────────────────────────────────────

function banda_tipo_tema($prefix)
{
    $t = array(3 => 'Aventura', 10 => 'MT', 1 => 'Común', 6 => 'Evento', 9 => 'Autonarrada', 14 => 'Requerimiento');
    return isset($t[(int)$prefix]) ? $t[(int)$prefix] : '';
}

/** [año, índice estación 0-3, día] o null si el tema no tiene fecha de juego válida (mismo criterio que op/cronologia.php). */
function banda_fecha_tema($year, $estacion, $day)
{
    $year = trim((string)$year);
    $day  = trim((string)$day);
    $est  = strtr(mb_strtolower(trim((string)$estacion), 'UTF-8'), array('ñ' => 'n', 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u'));
    $idx  = array_search($est, array('primavera', 'verano', 'otono', 'invierno'), true);
    if (!ctype_digit($year) || !ctype_digit($day) || $idx === false) return null;
    if ((int)$day < 1 || (int)$day > 90) return null;
    return array((int)$year, (int)$idx, (int)$day);
}

/** SQL para excluir foros que el visitante no puede ver. */
function banda_sql_foros_ocultos($col = 't.fid')
{
    $inaccesibles = get_unviewable_forums(true);
    return ($inaccesibles !== '' && preg_match('/^[0-9,]+$/', $inaccesibles)) ? " AND $col NOT IN ($inaccesibles)" : '';
}

/** Temas de la crónica, ordenados por fecha de juego (los sin fecha al final, por fecha real). */
function banda_temas($banda, $viewer)
{
    global $db;
    $bid = (int)$banda['id'];
    $q = $db->query("
        SELECT bt.id AS bt_id, bt.nota, bt.uid AS add_uid, bt.identidad AS add_identidad,
               t.tid, t.subject, t.year, t.estacion, t.day, t.prefix, t.closed, t.dateline, t.replies
        FROM " . TABLE_PREFIX . "op_banda_temas bt
        INNER JOIN " . TABLE_PREFIX . "threads t ON t.tid = bt.tid
        WHERE bt.banda_id = '$bid' AND t.visible = 1" . banda_sql_foros_ocultos() . "
    ");
    $res = array();
    while ($r = $db->fetch_array($q)) {
        $r['fecha_juego'] = banda_fecha_tema($r['year'], $r['estacion'], $r['day']);
        $r['quien'] = banda_persona((int)$r['add_uid'], (int)$r['add_identidad'], $viewer);
        $res[] = $r;
    }
    usort($res, function ($a, $b) {
        $fa = $a['fecha_juego']; $fb = $b['fecha_juego'];
        if ($fa && $fb) return $fa <=> $fb ?: ((int)$a['dateline'] <=> (int)$b['dateline']);
        if ($fa) return -1;
        if ($fb) return 1;
        return (int)$a['dateline'] <=> (int)$b['dateline'];
    });
    return $res;
}

/**
 * Sugerencias para la crónica: temas de rol donde han coincidido miembros con su
 * personaje PRINCIPAL y sin máscara. Las identidades secretas no cuentan nunca: si
 * contaran, la lista delataría qué cuenta está detrás de la ficha secreta.
 */
function banda_temas_sugeridos($banda, $miembros)
{
    global $db;
    $uids = array();
    foreach ($miembros as $m) {
        if ((int)$m['identidad'] === BANDA_ID_PRINCIPAL) $uids[] = (int)$m['uid'];
    }
    if (!$uids) return array();
    $minimo = count($uids) >= 2 ? 2 : 1;
    $in = implode(',', $uids);
    $bid = (int)$banda['id'];
    $q = $db->query("
        SELECT t.tid, t.subject, t.year, t.estacion, t.day, t.prefix, COUNT(DISTINCT p.uid) AS n
        FROM " . TABLE_PREFIX . "posts p
        INNER JOIN " . TABLE_PREFIX . "threads t ON t.tid = p.tid
        INNER JOIN " . TABLE_PREFIX . "forums f ON f.fid = t.fid
        WHERE p.uid IN ($in) AND p.visible = 1 AND t.visible = 1
          AND f.parentlist LIKE '10,%'
          AND p.message NOT LIKE '%[personajesecreto%' AND p.message NOT LIKE '%[personajenpc%'
          AND t.tid NOT IN (SELECT tid FROM " . TABLE_PREFIX . "op_banda_temas WHERE banda_id = '$bid')
          " . banda_sql_foros_ocultos() . "
        GROUP BY t.tid, t.subject, t.year, t.estacion, t.day, t.prefix
        HAVING n >= $minimo
        ORDER BY t.lastpost DESC
        LIMIT 12
    ");
    $res = array();
    while ($r = $db->fetch_array($q)) $res[] = $r;
    return $res;
}

/** Identidades que la cuenta tiene libres (sin banda). [0 => 'Nombre (principal)', 1 => 'Nombre (secreta)'] */
function banda_identidades_libres($uid)
{
    $uid = (int)$uid;
    $libres = array();
    if (!$uid) return $libres;
    if (function_exists('does_ficha_exist') ? does_ficha_exist($uid) : banda_ficha_principal($uid)) {
        if (!banda_de($uid, BANDA_ID_PRINCIPAL)) {
            $f = banda_ficha_principal($uid);
            $libres[BANDA_ID_PRINCIPAL] = ($f ? $f['nombre'] : 'Personaje') . ' (personaje principal)';
        }
    }
    $s = banda_ficha_secreta($uid);
    if ($s && !banda_de($uid, BANDA_ID_SECRETA)) {
        $libres[BANDA_ID_SECRETA] = ($s['nombre'] !== '' ? $s['nombre'] : 'Personaje secreto') . ' (ficha secreta)';
    }
    return $libres;
}

/** Valida que la identidad exista para la cuenta y esté libre. Devuelve '' o el mensaje de error. */
function banda_validar_identidad($uid, $identidad)
{
    $identidad = (int)$identidad;
    if ($identidad !== BANDA_ID_PRINCIPAL && $identidad !== BANDA_ID_SECRETA) return 'Identidad no válida';
    if ($identidad === BANDA_ID_SECRETA && !banda_ficha_secreta($uid)) return 'No tienes ficha secreta';
    if ($identidad === BANDA_ID_PRINCIPAL && function_exists('does_ficha_exist') && !does_ficha_exist($uid)) return 'Necesitas una ficha aprobada';
    if (banda_de($uid, $identidad)) {
        return $identidad === BANDA_ID_SECRETA
            ? 'Tu ficha secreta ya pertenece a una tripulación'
            : 'Tu personaje principal ya pertenece a una tripulación';
    }
    return '';
}

/** Miembros (líder primero) ya resueltos a persona visible para $viewer. */
function banda_miembros($banda, $viewer = 0)
{
    global $db;
    $lista = array();
    $lista[] = array(
        'miembro_id' => 0,
        'uid'        => (int)$banda['owner_uid'],
        'identidad'  => (int)$banda['owner_identidad'],
        'rango'      => $banda['owner_rango'] !== '' ? $banda['owner_rango'] : 'Capitán',
        'lider'      => true,
        'fecha'      => (int)$banda['fecha'],
        'persona'    => banda_persona((int)$banda['owner_uid'], (int)$banda['owner_identidad'], $viewer),
    );
    $q = $db->simple_select('op_banda_miembros', 'id, miembro_uid, identidad, rango, fecha',
        "banda_id='" . (int)$banda['id'] . "'", array('order_by' => '(orden = 0), orden, fecha', 'order_dir' => 'ASC'));
    while ($m = $db->fetch_array($q)) {
        $lista[] = array(
            'miembro_id' => (int)$m['id'],
            'uid'        => (int)$m['miembro_uid'],
            'identidad'  => (int)$m['identidad'],
            'rango'      => $m['rango'] !== '' ? $m['rango'] : 'Miembro',
            'lider'      => false,
            'fecha'      => (int)$m['fecha'],
            'persona'    => banda_persona((int)$m['miembro_uid'], (int)$m['identidad'], $viewer),
        );
    }
    return $lista;
}

/** Barcos que posee una cuenta: [barco_id => nombre visible]. */
function banda_barcos_de($uid)
{
    global $db;
    $uid = (int)$uid;
    $res = array();
    $q = $db->query("
        SELECT i.objeto_id, i.apodo, o.nombre, b.nombre_barco
        FROM " . TABLE_PREFIX . "op_inventario i
        INNER JOIN " . TABLE_PREFIX . "op_objetos o ON o.objeto_id = i.objeto_id
        LEFT JOIN " . TABLE_PREFIX . "op_barcos b ON b.barco_id COLLATE utf8_unicode_ci = o.objeto_id
        WHERE i.uid = '$uid' AND i.cantidad > 0 AND LOWER(o.subcategoria) = 'barcos'
        ORDER BY o.nombre ASC
    ");
    while ($r = $db->fetch_array($q)) {
        $n = $r['nombre_barco'] ? $r['nombre_barco'] : ($r['apodo'] ? $r['apodo'] : $r['nombre']);
        $res[$r['objeto_id']] = $n;
    }
    return $res;
}

/**
 * Miembros que pueden aportar barcos a la flota: solo los que están con su personaje
 * principal (la página del barco muestra la cuenta del dueño, así que un barco de una
 * ficha secreta la descubriría). uid => fila de banda_miembros().
 */
function banda_flota_duenos($banda, $viewer = 0)
{
    $out = array();
    foreach (banda_miembros($banda, $viewer) as $m) {
        if ((int)$m['identidad'] === BANDA_ID_PRINCIPAL) $out[(int)$m['uid']] = $m;
    }
    return $out;
}

/**
 * Flota: barcos vinculados cuyo dueño sigue en la tripulación (con su personaje principal)
 * y sigue teniendo el barco.
 */
function banda_flota($banda, $viewer = 0)
{
    global $db;
    $duenos = banda_flota_duenos($banda, $viewer);
    $out = array();
    $q = $db->simple_select('op_banda_barcos', '*', "banda_id='" . (int)$banda['id'] . "'", array('order_by' => 'fecha', 'order_dir' => 'ASC'));
    while ($v = $db->fetch_array($q)) {
        $owner = (int)$v['owner_uid'];
        if (!isset($duenos[$owner])) continue;
        $b = banda_barco_de($owner, $v['barco_id']);
        if (!$b) continue;
        $b['dueno'] = $duenos[$owner]['persona'];
        $out[] = $b;
    }
    return $out;
}

/** Barcos que $uid puede añadir a la flota: los suyos o, si es líder/staff, los de cualquier miembro. */
function banda_barcos_vinculables($banda, $uid, $es_lider)
{
    global $db;
    $ya = array();
    $q = $db->simple_select('op_banda_barcos', 'barco_id, owner_uid', "banda_id='" . (int)$banda['id'] . "'");
    while ($r = $db->fetch_array($q)) $ya[(int)$r['owner_uid'] . '|' . $r['barco_id']] = true;
    $out = array();
    foreach (banda_flota_duenos($banda, $uid) as $o => $m) {
        if (!$es_lider && $o !== (int)$uid) continue;
        foreach (banda_barcos_de($o) as $bid => $bn) {
            if (isset($ya[$o . '|' . $bid])) continue;
            $out[] = array('owner_uid' => $o, 'barco_id' => $bid, 'nombre' => $bn, 'dueno' => $m['persona']['nombre']);
        }
    }
    return $out;
}

/** Primer barco de la flota (compatibilidad). */
function banda_barco($banda)
{
    $f = banda_flota($banda);
    return $f ? $f[0] : null;
}

/** Datos de un barco concreto de una cuenta, o null si ya no lo tiene. */
function banda_barco_de($owner, $bid)
{
    global $db;
    $owner = (int)$owner;
    $bid = (string)$bid;
    if ($bid === '') return null;
    $bid_sql = $db->escape_string($bid);
    $r = $db->fetch_array($db->query("
        SELECT o.objeto_id, o.nombre, o.tier, o.imagen AS obj_imagen, i.imagen AS inv_imagen,
               b.nombre_barco, b.vitalidad, b.resistencia, b.velocidad, b.espacios
        FROM " . TABLE_PREFIX . "op_inventario i
        INNER JOIN " . TABLE_PREFIX . "op_objetos o ON o.objeto_id = i.objeto_id
        LEFT JOIN " . TABLE_PREFIX . "op_barcos b ON b.barco_id COLLATE utf8_unicode_ci = o.objeto_id
        WHERE i.uid = '$owner' AND i.objeto_id = '$bid_sql' AND i.cantidad > 0
        LIMIT 1
    "));
    if (!$r) return null;
    $r['nombre_visible'] = $r['nombre_barco'] ? $r['nombre_barco'] : $r['nombre'];
    $r['imagen'] = !empty($r['inv_imagen']) ? $r['inv_imagen'] : $r['obj_imagen'];
    $r['url'] = '/op/barco.php?barco_id=' . rawurlencode($r['objeto_id']) . '&owner=' . $owner;
    $r['owner_uid'] = $owner;
    return $r;
}

function banda_url_imagen($url)
{
    $url = trim((string)$url);
    if ($url === '') return '';
    if (preg_match('#^(https?:)?//#i', $url) || $url[0] === '/') return $url;
    return '';
}

/** Ficha compacta para el BBCode [banda=ID]. */
function banda_render_bbcode($id)
{
    global $mybb;
    if (!banda_schema_ok()) return '';
    $banda = banda_get($id);
    if (!$banda) {
        return '<div style="background:#f44336;color:white;padding:10px;border-radius:5px;">Tripulación no encontrada: ' . (int)$id . '</div>';
    }
    $viewer  = (int)$mybb->user['uid'];
    $faccion = banda_faccion($banda);
    $col     = function_exists('op_faccion_colors') ? op_faccion_colors($faccion) : array('#ff7e00');
    $color   = $col[0];
    $miembros = banda_miembros($banda, $viewer);
    $flota   = banda_flota($banda, $viewer);
    $bandera = banda_url_imagen($banda['bandera']);

    $filas = '';
    foreach ($miembros as $m) {
        $filas .= "<div style='display:flex;align-items:center;gap:8px;background:rgba(255,255,255,0.06);border-radius:8px;padding:5px 8px;'>"
            . "<img src='" . banda_h($m['persona']['avatar']) . "' style='width:32px;height:32px;object-fit:cover;object-position:top;border-radius:50%;border:2px solid $color;' />"
            . "<div style='line-height:1.2;'>" . banda_persona_html($m['persona'])
            . "<div style='font-size:11px;color:rgba(255,255,255,0.7);'>" . ($m['lider'] ? '👑 ' : '') . banda_h($m['rango']) . "</div></div></div>";
    }

    $chip = "background:rgba(255,255,255,0.1);padding:4px 10px;border-radius:12px;border:1px solid $color;font-size:12px;";
    $chips = "<span style='$chip'>" . banda_h(banda_etiqueta($banda)) . "</span>"
        . "<span style='$chip'>" . banda_h(banda_faccion_label($faccion)) . "</span>"
        . "<span style='$chip'>👥 " . count($miembros) . " miembros</span>";
    foreach ($flota as $fb) {
        $chips .= "<span style='$chip'>⛵ " . banda_h($fb['nombre_visible']) . "</span>";
    }
    if (!empty($banda['reclutando'])) {
        $chips .= "<span style='background:#4caf50;color:#000;padding:4px 10px;border-radius:12px;font-size:12px;font-weight:bold;'>Reclutando</span>";
    }

    $html = "<div style='background:#1e1e1e;border:2px solid $color;border-radius:14px;padding:14px;color:#fff;font-family:inherit;max-width:720px;'>"
        . "<div style='display:flex;gap:14px;align-items:center;'>"
        . ($bandera ? "<img src='" . banda_h($bandera) . "' style='max-width:110px;max-height:110px;border-radius:8px;border:2px solid $color;' />" : '')
        . "<div><a href='/op/banda.php?id=" . (int)$banda['id'] . "' style='font-family:moonGetHeavy;letter-spacing:1px;font-size:22px;color:$color;text-decoration:none;text-shadow:1px 1px 0 #000;'>"
        . banda_h($banda['nombre']) . "</a>"
        . "<div style='display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;'>$chips</div></div></div>"
        . ($banda['descripcion'] !== '' && $banda['descripcion'] !== null
            ? "<div style='margin-top:10px;font-size:13px;color:rgba(255,255,255,0.85);white-space:pre-line;'>" . banda_h($banda['descripcion']) . "</div>" : '')
        . "<div style='display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:6px;margin-top:10px;'>$filas</div>"
        . "</div>";

    if (function_exists('create_info_spoiler')) {
        return create_info_spoiler(banda_h(banda_etiqueta($banda)) . ': ' . banda_h($banda['nombre']), $html);
    }
    return $html;
}

/**
 * Garantiza que las plantillas existen para $templates->get(): si alguna no está en
 * la BD (template_sync solo actualiza, no crea), se carga desde el .html del repo.
 */
function banda_plantillas($nombres)
{
    global $db, $templates, $theme;
    $faltan = array_flip($nombres);
    $in = "'" . implode("','", array_map(array($db, 'escape_string'), $nombres)) . "'";
    $sids = "'-2','-1'" . (!empty($theme['templateset']) ? ",'" . (int)$theme['templateset'] . "'" : '');
    $q = $db->simple_select('templates', 'title', "title IN ($in) AND sid IN ($sids)");
    while ($r = $db->fetch_array($q)) {
        unset($faltan[$r['title']]);
    }
    foreach (array_keys($faltan) as $n) {
        $f = MYBB_ROOT . 'templates/One_Piece_Gaiden_Templates/' . $n . '.html';
        $templates->cache[$n] = is_file($f) ? file_get_contents($f) : '';
    }
}
