<?php
/**
 * BBCustom Barco Plugin
 * Procesa BBCode [barco=ID]: ficha de barco con stats, mejoras aplicadas y salas construidas.
 */

if (!defined("IN_MYBB")) {
	die("Direct initialization of this file is not allowed.");
}

require_once MYBB_ROOT . "inc/plugins/lib/spoiler.php";

$plugins->add_hook("postbit", "BBCustom_barco_run");
$plugins->add_hook("postbit_prev", "BBCustom_barco_run");

function BBCustom_barco_info()
{
	return array(
		"name"			=> "Barco BBCode",
		"description"	=> "BBCode [barco=ID] para mostrar la ficha de un barco con sus stats, mejoras y salas",
		"website"		=> "",
		"author"		=> "Cascabelles",
		"authorsite"	=> "",
		"version"		=> "1.0",
		"codename"		=> "BBCustom_barco",
		"compatibility"	=> "*"
	);
}

function BBCustom_barco_activate() {}
function BBCustom_barco_deactivate() {}

function BBCustom_barco_run(&$post)
{
	if (stripos($post['message'], '[barco=') === false) {
		return;
	}

	static $cache = array();

	$post['message'] = preg_replace_callback('#\[barco=([A-Za-z0-9_\-]{1,80})\]#i', function ($m) use (&$cache) {
		$id = $m[1];
		if (!isset($cache[$id])) {
			$cache[$id] = BBCustom_barco_render($id);
		}
		return $cache[$id];
	}, $post['message']);
}

function BBCustom_barco_render($barco_id)
{
	global $db;

	$id_sql = $db->escape_string($barco_id);
	$q = $db->query("
		SELECT o.objeto_id, o.nombre, o.tier, o.imagen_id, o.imagen, o.descripcion, o.subcategoria,
		       b.nombre_barco, b.vitalidad, b.espacios, b.velocidad, b.tiempo_viaje, b.resistencia,
		       b.espacios_mejora, b.ruputura,
		       b.mejora_tripulacion, b.mejora_vitalidad, b.mejora_resistencia, b.mejora_ruptura
		FROM mybb_op_objetos o
		LEFT JOIN mybb_op_barcos b ON b.barco_id COLLATE utf8_unicode_ci = o.objeto_id
		WHERE o.objeto_id = '$id_sql'
		LIMIT 1
	");
	$b = $db->fetch_array($q);

	$h = function ($s) { return htmlspecialchars_uni((string)$s); };

	if (!$b || strtolower((string)$b['subcategoria']) !== 'barcos') {
		return '<div style="background:#f44336;color:white;padding:10px;border-radius:5px;">Barco no encontrado: ' . $h($barco_id) . '</div>';
	}

	// Dueño (barco bautizado = una sola fila en inventario)
	$owner_uid  = 0;
	$owner_name = '';
	$imagen     = $b['imagen'];
	$q = $db->query("
		SELECT i.uid, i.imagen, u.username
		FROM mybb_op_inventario i
		LEFT JOIN mybb_users u ON u.uid = i.uid
		WHERE i.objeto_id = '$id_sql' AND i.bautizado = 1 AND i.cantidad > 0
		LIMIT 1
	");
	if ($o = $db->fetch_array($q)) {
		$owner_uid  = (int)$o['uid'];
		$owner_name = $o['username'] ? $o['username'] : ('UID ' . $owner_uid);
		if (!empty($o['imagen'])) {
			$imagen = $o['imagen'];
		}
	}

	// Salas construidas
	$coste_sala = array('mapa' => 1, 'cocina' => 1, 'taller' => 2, 'enfermeria' => 1, 'quirofano' => 1,
	                    'archivos' => 2, 'invernadero' => 1, 'forja' => 1, 'corral' => 1);
	$salas = array();
	$mejora_usada = 0;
	if ($owner_uid && $db->table_exists('op_barco_salas')) {
		$q = $db->query("SELECT tipo, nombre, descripcion FROM mybb_op_barco_salas
		                 WHERE barco_id = '$id_sql' AND owner_uid = '$owner_uid' ORDER BY slot ASC");
		while ($s = $db->fetch_array($q)) {
			$salas[] = $s;
			$mejora_usada += isset($coste_sala[$s['tipo']]) ? $coste_sala[$s['tipo']] : 0;
		}
	}

	// Tripulación: dueño (rangos/ausencia en op_barco_estado), miembros y NPCs/mascotas
	$rango_label = array('Capitan' => 'Capitán', 'Vicecapitan' => 'Vicecapitán', 'Tesorero' => 'Tesorero',
	                     'Navegante' => 'Navegante', 'Carpintero' => 'Carpintero');
	$tripulantes = array();
	if ($owner_uid) {
		$est = $db->fetch_array($db->simple_select('op_barco_estado', 'owner_rangos, owner_ausente',
			"barco_id='$id_sql' AND owner_uid='$owner_uid'"));
		$tripulantes[] = array('uid' => $owner_uid, 'nombre' => $owner_name, 'rangos' => $est ? (string)$est['owner_rangos'] : '',
		                       'ausente' => $est && !empty($est['owner_ausente']), 'extra' => 'Dueño');
		$q = $db->query("
			SELECT t.miembro_uid, COALESCE(t.rango, '') AS rango, COALESCE(t.ausente, 0) AS ausente,
			       COALESCE(u.username, CONCAT('UID ', t.miembro_uid)) AS username
			FROM mybb_op_barco_tripulacion t
			LEFT JOIN mybb_users u ON u.uid = t.miembro_uid
			WHERE t.barco_id = '$id_sql' AND t.owner_uid = '$owner_uid'
			ORDER BY t.id ASC
		");
		while ($t = $db->fetch_array($q)) {
			$tripulantes[] = array('uid' => (int)$t['miembro_uid'], 'nombre' => $t['username'], 'rangos' => $t['rango'],
			                       'ausente' => (int)$t['ausente'] === 1, 'extra' => '');
		}
		if ($db->table_exists('op_barco_npcs')) {
			$q = $db->query("
				SELECT n.tipo, n.rol, COALESCE(np.nombre, n.ref_id) AS nombre, COALESCE(n.ausente, 0) AS ausente
				FROM mybb_op_barco_npcs n
				LEFT JOIN mybb_op_npcs np ON np.npc_id = n.ref_id
				WHERE n.barco_id = '$id_sql' AND n.owner_uid = '$owner_uid'
				ORDER BY n.tipo ASC, np.nombre ASC
			");
			while ($n = $db->fetch_array($q)) {
				$tipo_txt = (strtolower((string)$n['tipo']) === 'pet') ? 'Mascota' : 'NPC';
				$tripulantes[] = array('uid' => 0, 'nombre' => $n['nombre'], 'rangos' => '',
				                       'ausente' => (int)$n['ausente'] === 1,
				                       'extra' => $tipo_txt . ($n['rol'] ? ' · ' . $n['rol'] : ''));
			}
		}
	}

	// Ruptura efectiva: BD o descripción ("Ruptura: N") + mejora
	$ruptura_desc = preg_match('/Ruptura\s*:\s*(\d+)/i', (string)$b['descripcion'], $mr) ? (int)$mr[1] : 0;
	$ruptura_bonus = array(1, 1, 2, 2, 3);
	$ruptura_ef = max((int)$b['ruputura'],
		$ruptura_desc + (!empty($b['mejora_ruptura']) ? $ruptura_bonus[max(1, min(5, (int)$b['tier'])) - 1] : 0));

	$max_salas = (int)$b['espacios_mejora'];
	if (!$max_salas && $b['descripcion'] && preg_match('/Espacios\s+de\s+Mejoras\s*:\s*(\d+)/i', $b['descripcion'], $mm)) {
		$max_salas = (int)$mm[1];
	}

	// Colores por tier (mismo criterio que [objeto])
	$color = '#faa500';
	switch ((string)$b['imagen_id']) {
		case '1': $color = '#808080'; break;
		case '2': $color = '#4dfe45'; break;
		case '3': $color = '#457bfe'; break;
		case '4': $color = '#cf44ff'; break;
		case '5': $color = '#febb46'; break;
	}

	$nombre_barco = $b['nombre_barco'] ? $b['nombre_barco'] : $b['nombre'];
	$titulo = $h($nombre_barco);
	$subtitulo = ($b['nombre_barco'] && $b['nombre_barco'] !== $b['nombre'])
		? "<div style='font-size:13px;color:rgba(255,255,255,0.7);margin-top:2px;'>(" . $h($b['nombre']) . ")</div>" : '';

	$chip = "background:rgba(255,255,255,0.1);padding:5px 12px;border-radius:15px;border:1px solid $color;";
	$chips = "<span style='$chip'>ID: " . $h($b['objeto_id']) . "</span>";
	if ((int)$b['tier']) {
		$chips .= "<span style='background:$color;color:black;padding:5px 12px;border-radius:15px;font-weight:bold;'>Tier " . (int)$b['tier'] . "</span>";
	}
	if ($owner_uid) {
		$chips .= "<span style='$chip'>⚓ Dueño: <a href='/member.php?action=profile&amp;uid=$owner_uid' style='color:#fff;font-weight:bold;'>" . $h($owner_name) . "</a></span>";
	}

	// Stats
	$stats = array(
		array('❤️', 'Vitalidad', (int)$b['vitalidad']),
		array('🛡️', 'Resistencia', (int)$b['resistencia']),
		array('💥', 'Ruptura', $ruptura_ef),
		array('💨', 'Velocidad', (int)$b['velocidad']),
		array('⏱️', 'Tiempo de viaje', (int)$b['tiempo_viaje']),
		array('👥', 'Espacios', (int)$b['espacios']),
		array('🔧', 'Espacios de mejora', $max_salas ? ($mejora_usada . ' / ' . $max_salas) : '0'),
	);
	$stats_html = '';
	foreach ($stats as $st) {
		$stats_html .= "<div style='background:rgba(255,255,255,0.06);border-radius:10px;padding:10px;text-align:center;'>"
			. "<div style='font-size:12px;color:rgba(255,255,255,0.7);'>{$st[0]} {$st[1]}</div>"
			. "<div style='font-size:20px;font-weight:bold;color:$color;'>{$st[2]}</div></div>";
	}

	// Mejoras del barco
	$mejoras = array(
		'tripulacion' => array('👥', 'Tripulación', 'Más espacios de tripulación'),
		'vitalidad'   => array('❤️', 'Vitalidad', '+40% de vitalidad'),
		'resistencia' => array('🛡️', 'Resistencia', '+10% y +50 de resistencia'),
		'ruptura'     => array('⚓', 'Puntos de Ruptura', 'Más puntos de ruptura'),
	);
	$mejoras_html = '';
	foreach ($mejoras as $k => $mj) {
		$on = !empty($b['mejora_' . $k]);
		$mejoras_html .= "<div style='border-radius:10px;padding:8px 10px;"
			. ($on ? "background:rgba(76,175,80,0.2);border-left:4px solid #4caf50;" : "background:rgba(255,255,255,0.04);border-left:4px solid #555;color:rgba(255,255,255,0.5);")
			. "'><b>{$mj[0]} {$mj[1]}</b> " . ($on ? '✅' : '—')
			. "<div style='font-size:11px;'>{$mj[2]}</div></div>";
	}

	// Salas
	if ($salas) {
		$salas_html = '';
		foreach ($salas as $s) {
			$salas_html .= "<div style='background:rgba(33,150,243,0.15);border-left:4px solid #2196f3;border-radius:8px;padding:8px 10px;margin-bottom:6px;'>"
				. "<b>" . $h($s['nombre']) . "</b>"
				. ($s['descripcion'] ? "<div style='font-size:12px;color:rgba(255,255,255,0.8);'>" . $h($s['descripcion']) . "</div>" : '')
				. "</div>";
		}
	} else {
		$salas_html = "<div style='color:rgba(255,255,255,0.5);font-size:13px;'>Sin salas construidas.</div>";
	}

	// Sección tripulación
	if ($tripulantes) {
		$trip_html = '';
		$activos = 0;
		foreach ($tripulantes as $t) {
			if (!$t['ausente']) { $activos++; }
			$badges = '';
			foreach (array_filter(array_map('trim', explode(',', (string)$t['rangos']))) as $r) {
				$badges .= "<span style='background:rgba(255,255,255,0.12);border-radius:10px;padding:2px 8px;font-size:11px;margin-left:4px;'>"
					. $h(isset($rango_label[$r]) ? $rango_label[$r] : $r) . "</span>";
			}
			$nombre_t = $t['uid']
				? "<a href='/member.php?action=profile&amp;uid=" . (int)$t['uid'] . "' style='color:#fff;font-weight:bold;'>" . $h($t['nombre']) . "</a>"
				: "<b>" . $h($t['nombre']) . "</b>";
			$estado = $t['ausente']
				? "<span style='background:rgba(244,67,54,0.25);color:#ff8a80;border-radius:10px;padding:2px 8px;font-size:11px;font-weight:bold;'>Ausente</span>"
				: "<span style='background:rgba(76,175,80,0.25);color:#b9f6ca;border-radius:10px;padding:2px 8px;font-size:11px;font-weight:bold;'>A bordo</span>";
			$trip_html .= "<div style='display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;padding:7px 10px;border-radius:8px;margin-bottom:5px;"
				. ($t['ausente'] ? "background:rgba(255,255,255,0.03);opacity:0.7;" : "background:rgba(255,255,255,0.07);") . "'>"
				. "<div>$nombre_t" . ($t['extra'] ? " <span style='font-size:11px;color:rgba(255,255,255,0.6);'>(" . $h($t['extra']) . ")</span>" : '') . $badges . "</div>"
				. $estado . "</div>";
		}
		$trip_titulo = 'Tripulación (' . $activos . ' a bordo de ' . count($tripulantes) . ')';
	} else {
		$trip_html = "<div style='color:rgba(255,255,255,0.5);font-size:13px;'>Barco sin bautizar: no tiene tripulación.</div>";
		$trip_titulo = 'Tripulación';
	}

	$img_html = $imagen
		? "<img src='" . $h($imagen) . "' alt='' style='width:110px;height:110px;object-fit:cover;border-radius:12px;border:2px solid $color;' />"
		: '';

	$section = "background:rgba(0,0,0,0.3);padding:15px;border-radius:10px;margin-bottom:12px;";
	$h4 = "margin:0 0 10px 0;color:$color;font-size:16px;";

	$html = "
		<div style='border-radius:15px;padding:20px;margin:10px 0;box-shadow:0 8px 32px rgba(0,0,0,0.3);color:white;background:linear-gradient(135deg,#1f2a36,#121820);border:3px solid $color;'>
			<div style='display:flex;gap:16px;align-items:center;justify-content:center;flex-wrap:wrap;margin-bottom:18px;text-align:center;'>
				$img_html
				<div>
					<h3 style='margin:0;font-size:22px;font-weight:bold;color:$color;text-shadow:2px 2px 4px black;'>🚢 $titulo</h3>
					$subtitulo
					<div style='margin-top:8px;font-size:13px;display:flex;justify-content:center;gap:10px;flex-wrap:wrap;'>$chips</div>
				</div>
			</div>
			<div style='$section'>
				<h4 style='$h4'>📊 Estadísticas</h4>
				<div style='display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:8px;'>$stats_html</div>
			</div>
			<div style='$section'>
				<h4 style='$h4'>🔧 Mejoras del barco</h4>
				<div style='display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:8px;'>$mejoras_html</div>
			</div>
			<div style='$section'>
				<h4 style='$h4'>🏠 Salas</h4>
				$salas_html
			</div>
			<div style='$section'>
				<h4 style='$h4'>👥 $trip_titulo</h4>
				$trip_html
			</div>
		</div>";

	return create_info_spoiler($nombre_barco, $html);
}
