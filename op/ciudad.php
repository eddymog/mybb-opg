<?php
/**
 * Ciudades de las islas (city builder).
 *   ciudad.php                  → registro de islas con ciudad
 *   ciudad.php?isla_id=X        → mapa de la ciudad (lo pinta jscripts/ciudad.js a partir del estado JSON)
 *   POST ciudad.php (action=…)  → acciones AJAX, responden JSON con el estado nuevo
 * Modelo y reglas en inc/plugins/lib/ciudades.php.
 */
define("IN_MYBB", 1);
define('THIS_SCRIPT', 'ciudad.php');
$templatelist = 'op_ciudad';
require_once "./../global.php";
require_once "./functions/op_functions.php";
require_once MYBB_ROOT . "inc/plugins/lib/ciudades.php";

$ciudad_t0 = microtime(true); $ciudad_q0 = $db->query_count;
ciudad_schema();
$ciudad_t_schema = microtime(true); $ciudad_q_schema = $db->query_count;

$uid      = (int)$mybb->user['uid'];
$es_staff = banda_es_staff($uid);
$isla_id  = (int)$mybb->get_input('isla_id', MyBB::INPUT_INT);

// ─── Acciones AJAX ────────────────────────────────────────────────────────────
if ($mybb->request_method === 'post') {
    header('Content-Type: application/json; charset=utf-8');
    $responder = function ($d) { echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
    $error = function ($m) use ($responder) { $responder(array('error' => $m)); };

    if (!verify_post_check($mybb->get_input('post_code'), true)) $error('Token CSRF inválido');
    if (!$uid && $mybb->get_input('action') !== 'estado') $error('No autenticado');
    if (strpos((string)$mybb->get_input('action'), 'consola_') === 0) {
        require_once MYBB_ROOT . 'inc/plugins/lib/ciudades_consola.php';
        ciudad_consola_accion($mybb->get_input('action'), $uid, $responder, $error);
    }
    $isla = ciudad_isla($isla_id);
    if (!$isla) $error('Esa isla no existe');

    $action = $mybb->get_input('action');
    $slot   = (int)$mybb->get_input('slot', MyBB::INPUT_INT);
    $cat    = ciudad_catalogo();
    $p      = TABLE_PREFIX;
    ciudad_actualizar($isla_id);
    $c      = ciudad_get($isla_id);
    $owner  = (int)$c['owner_uid'];
    $nombre_isla = $isla['name'];

    $edificio_en = function ($slot) use ($db, $isla_id) {
        return $db->fetch_array($db->simple_select('op_ciudad_edificios', '*', "isla_id='$isla_id' AND slot='" . (int)$slot . "'", array('limit' => 1)));
    };
    $obras_en_curso = function () use ($db, $isla_id) {
        return (int)$db->fetch_field($db->simple_select('op_ciudad_edificios', 'COUNT(*) AS n', "isla_id='$isla_id' AND obra_grado > 0"), 'n');
    };
    $slots_validos = function () use ($c, $isla_id) {
        return ciudad_parcelas_por_tamano(ciudad_tamano($c));
    };

    // Locales comerciales: los de los jugadores no exigen ser gobernador
    $local_de = function ($id) use ($db, $isla_id) {
        return $db->fetch_array($db->simple_select('op_ciudad_locales', '*', "id='" . (int)$id . "' AND isla_id='$isla_id'", array('limit' => 1)));
    };
    $texto = function ($campo, $max) use ($mybb, $error) {
        $v = trim($mybb->get_input($campo));
        if (mb_strlen($v) > $max) $error("Texto demasiado largo (máx. $max caracteres)");
        return $v;
    };

    if ($action === 'estado') {
        // solo lectura
    } elseif ($action === 'local_precio') {
        if ($uid !== $owner && !$es_staff) $error('Solo el gobernador puede fijar el precio de las parcelas comerciales');
        $precio = max(0, (int)$mybb->get_input('precio', MyBB::INPUT_INT));
        if ($precio > 2000000000) $error('Precio demasiado alto');
        $antes = (int)$c['precio_local'];
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('precio_local' => $precio), "isla_id='$isla_id'");
        if ($precio !== $antes) {
            ciudad_log($isla_id, $uid, $precio ? 'Las parcelas comerciales se venden a ' . ciudad_berries($precio) . ' berries (+3,5% de impuesto).' : 'Se cierra la venta de parcelas comerciales.');
            isla_registro($isla_id, 'ciudad', 'Precio de las parcelas comerciales', array(array('Precio', ciudad_berries($antes), ciudad_berries($precio))));
        }
    } elseif ($action === 'local_comprar') {
        $precio = (int)$c['precio_local'];
        if ($precio < 1) $error('Ahora mismo no se venden parcelas comerciales en esta isla');
        if (!banda_ficha_principal($uid)) $error('Necesitas una ficha aprobada');
        if (ciudad_gremio_huecos($isla_id) - ciudad_negocios_usados($isla_id) < 1) $error('No quedan huecos libres en el Gremio de Mercaderes');
        $nombre_l = $texto('nombre', 80);
        $itp = (int)round($precio * CIUDAD_LOCAL_ITP);
        if (!ciudad_cobrar($uid, $precio + $itp)) $error('No tienes suficientes berries (' . ciudad_berries($precio + $itp) . ' necesarios)');
        $db->write_query("UPDATE {$p}op_ciudades SET tesoro = tesoro + " . ($precio + $itp) . " WHERE isla_id = '$isla_id'");
        $db->insert_query('op_ciudad_locales', array('isla_id' => $isla_id, 'owner_uid' => $uid, 'nombre' => $db->escape_string($nombre_l),
            'precio' => $precio, 'impuesto' => $itp, 'comprado' => TIME_NOW, 'huecos_pagados' => 1));   // la parcela incluye su primer negocio
        $fq = banda_ficha_principal($uid);
        ciudad_log($isla_id, $uid, ($fq && $fq['nombre'] !== '' ? $fq['nombre'] : '#' . $uid) . ' compra una parcela comercial por ' . ciudad_berries($precio) . ' berries + ' . ciudad_berries($itp) . ' de impuesto de transmisión.');
        ciudad_audit($uid, "$nombre_isla ($isla_id): compra parcela comercial, -" . ($precio + $itp) . " berries (precio $precio + ITP $itp)");
    } elseif ($action === 'negocio_abrir' || $action === 'negocio_cerrar' || $action === 'local_abandonar') {
        if ($action === 'negocio_cerrar') {
            $neg = $db->fetch_array($db->simple_select('op_ciudad_negocios', '*', "id='" . (int)$mybb->get_input('negocio', MyBB::INPUT_INT) . "' AND isla_id='$isla_id'", array('limit' => 1)));
            if (!$neg) $error('Ese negocio no existe');
            $loc = $local_de($neg['local_id']);
        } else {
            $loc = $local_de($mybb->get_input('local', MyBB::INPUT_INT));
        }
        if (!$loc) $error('Esa parcela no existe');
        if ((int)$loc['owner_uid'] !== $uid && !$es_staff) $error('Esa parcela no es tuya');
        $cat_n = ciudad_negocios_catalogo();
        if ($action === 'negocio_abrir') {
            $tipo = $mybb->get_input('tipo');
            if (!isset($cat_n[$tipo])) $error('Tipo de negocio desconocido');
            $nom = $texto('nombre', 80);
            if ($nom === '') $error('Ponle un nombre al negocio');
            $desc = $texto('descripcion', 400);
            if (ciudad_gremio_huecos($isla_id) - ciudad_negocios_usados($isla_id) < 1) $error('No quedan huecos libres en el Gremio de Mercaderes');
            // Cada negocio cuesta lo mismo que una parcela: la parcela incluye el primero; los demás se pagan (precio + 3,5%)
            $abiertos_l = (int)$db->fetch_field($db->simple_select('op_ciudad_negocios', 'COUNT(*) AS n', "local_id='" . (int)$loc['id'] . "'"), 'n');
            if ($abiertos_l >= (int)$loc['huecos_pagados']) {
                if ((int)$loc['owner_uid'] === $uid) {
                    $precio = (int)$c['precio_local'];
                    if ($precio < 1) $error('El gobernador no tiene a la venta parcelas comerciales: no se pueden abrir negocios nuevos ahora');
                    $itp = (int)round($precio * CIUDAD_LOCAL_ITP);
                    if (!ciudad_cobrar($uid, $precio + $itp)) $error('Abrir otro negocio cuesta lo mismo que una parcela: ' . ciudad_berries($precio + $itp) . ' berries');
                    $db->write_query("UPDATE {$p}op_ciudades SET tesoro = tesoro + " . ($precio + $itp) . " WHERE isla_id = '$isla_id'");
                    ciudad_audit($uid, "$nombre_isla ($isla_id): paga un hueco más para su parcela comercial, -" . ($precio + $itp) . " berries (precio $precio + ITP $itp)");
                    ciudad_log($isla_id, $uid, 'Paga ' . ciudad_berries($precio) . ' berries + ' . ciudad_berries($itp) . ' de impuesto de transmisión por un hueco más en su parcela comercial.');
                } else {
                    isla_registro($isla_id, 'ciudad', 'Negocio abierto por el staff sin coste', array(), 'Parcela ' . (int)$loc['id'] . ' de uid ' . (int)$loc['owner_uid']);
                }
                $db->write_query("UPDATE {$p}op_ciudad_locales SET huecos_pagados = huecos_pagados + 1 WHERE id = '" . (int)$loc['id'] . "'");
            }
            $db->insert_query('op_ciudad_negocios', array('local_id' => (int)$loc['id'], 'isla_id' => $isla_id, 'tipo' => $db->escape_string($tipo),
                'nombre' => $db->escape_string($nom), 'descripcion' => $db->escape_string($desc), 'abierto' => TIME_NOW));
            ciudad_log($isla_id, $uid, "Abre sus puertas «{$nom}» ({$cat_n[$tipo][0]}).");
        } elseif ($action === 'negocio_cerrar') {
            ciudad_neg_liquidar((int)$neg['id'], (int)$loc['owner_uid']);   // objetos y berries reservados vuelven al dueño
            ciudad_ofl_cancelar(0, (int)$neg['id']);                         // las ofertas por ese hueco se devuelven
            $db->delete_query('op_ciudad_negocios', "id='" . (int)$neg['id'] . "'");
            ciudad_log($isla_id, $uid, "Cierra «{$neg['nombre']}»" . ((int)$loc['owner_uid'] !== $uid ? ' (por el staff)' : '') . '.');
        } else {
            $qn = $db->simple_select('op_ciudad_negocios', 'id', "local_id='" . (int)$loc['id'] . "'");
            while ($nn = $db->fetch_array($qn)) ciudad_neg_liquidar((int)$nn['id'], (int)$loc['owner_uid']);
            ciudad_ofl_cancelar((int)$loc['id']);   // y las ofertas por la parcela o sus huecos
            $db->delete_query('op_ciudad_negocios', "local_id='" . (int)$loc['id'] . "'");
            $db->delete_query('op_ciudad_locales', "id='" . (int)$loc['id'] . "'");
            ciudad_log($isla_id, $uid, 'Se abandona una parcela comercial' . ((int)$loc['owner_uid'] !== $uid ? ' (por el staff)' : '') . '.');
            if ((int)$loc['owner_uid'] !== $uid) isla_registro($isla_id, 'ciudad', 'Parcela comercial retirada', array(), 'Dueño: uid ' . (int)$loc['owner_uid']);
        }
    } elseif (in_array($action, array('ofl_crear', 'ofl_retirar', 'ofl_rechazar', 'ofl_aceptar'), true)) {
        // ─── Ofertas de compra de parcelas y huecos entre jugadores ───
        if ($action === 'ofl_crear') {
            if (!banda_ficha_principal($uid)) $error('Necesitas una ficha aprobada');
            $tipo_o = $mybb->get_input('tipo') === 'hueco' ? 'hueco' : 'parcela';
            $loc = $local_de($mybb->get_input('local', MyBB::INPUT_INT));
            if (!$loc) $error('Esa parcela no existe');
            if ((int)$loc['owner_uid'] === $uid) $error('Esa parcela ya es tuya');
            $neg_id = 0;
            if ($tipo_o === 'hueco') {
                $neg_o = $db->fetch_array($db->simple_select('op_ciudad_negocios', 'id', "id='" . (int)$mybb->get_input('negocio', MyBB::INPUT_INT) . "' AND local_id='" . (int)$loc['id'] . "'", array('limit' => 1)));
                if (!$neg_o) $error('Ese negocio no existe');
                $neg_id = (int)$neg_o['id'];
            }
            $precio = (int)$mybb->get_input('precio', MyBB::INPUT_INT);
            if ($precio < 1 || $precio > 1900000000) $error('Precio no válido');
            $ya = $db->fetch_field($db->simple_select('op_ciudad_ofertas_locales', 'id', "comprador_uid='$uid' AND local_id='" . (int)$loc['id'] . "' AND negocio_id='$neg_id'", array('limit' => 1)), 'id');
            if ($ya) $error('Ya tienes una oferta pendiente por eso: retírala antes de hacer otra');
            $itp = (int)round($precio * CIUDAD_LOCAL_ITP);
            if (!ciudad_cobrar($uid, $precio + $itp)) $error('No tienes suficientes berries para reservar la oferta (' . ciudad_berries($precio + $itp) . ' con el impuesto de transmisión)');
            $db->insert_query('op_ciudad_ofertas_locales', array('isla_id' => $isla_id, 'tipo' => $tipo_o, 'local_id' => (int)$loc['id'], 'negocio_id' => $neg_id,
                'comprador_uid' => $uid, 'precio' => $precio, 'itp' => $itp, 'mensaje' => $db->escape_string($texto('mensaje', 250)), 'creado' => TIME_NOW));
            ciudad_audit($uid, "$nombre_isla ($isla_id): reserva " . ($precio + $itp) . " berries para una oferta por " . ($tipo_o === 'parcela' ? 'la parcela' : 'el hueco del negocio') . " {$loc['id']}/$neg_id");
        } else {
            $of = $db->fetch_array($db->simple_select('op_ciudad_ofertas_locales', '*', "id='" . (int)$mybb->get_input('oferta', MyBB::INPUT_INT) . "' AND isla_id='$isla_id'", array('limit' => 1)));
            if (!$of) $error('Esa oferta ya no existe');
            $loc = $local_de($of['local_id']);
            $vendedor = $loc ? (int)$loc['owner_uid'] : 0;
            if ($action === 'ofl_retirar') {
                if ((int)$of['comprador_uid'] !== $uid && !$es_staff) $error('Esa oferta no es tuya');
                ciudad_ofl_devolver($of);
            } elseif ($action === 'ofl_rechazar') {
                if ($vendedor !== $uid && !$es_staff) $error('Solo el dueño puede rechazar la oferta');
                ciudad_ofl_devolver($of);
                ciudad_log($isla_id, $uid, 'Se rechaza una oferta de compra por ' . ($of['tipo'] === 'parcela' ? 'una parcela comercial' : 'un hueco comercial') . '.');
            } else {
                if (!$loc) { ciudad_ofl_devolver($of); $error('La parcela ya no existe: se ha devuelto la oferta al comprador'); }
                if ($vendedor !== $uid) $error('Solo el dueño puede aceptar la oferta');
                $comprador = (int)$of['comprador_uid'];
                if ($of['tipo'] === 'hueco') {
                    $neg_o = $db->fetch_array($db->simple_select('op_ciudad_negocios', '*', "id='" . (int)$of['negocio_id'] . "' AND local_id='" . (int)$loc['id'] . "'", array('limit' => 1)));
                    if (!$neg_o) { ciudad_ofl_devolver($of); $error('Ese negocio ya no existe: se ha devuelto la oferta al comprador'); }
                }
                // Cobrar la oferta: se borra una sola vez (si otra petición ya la resolvió, no sigue)
                $db->delete_query('op_ciudad_ofertas_locales', "id='" . (int)$of['id'] . "'");
                if ($db->affected_rows() < 1) $error('Esa oferta ya se ha resuelto');
                ciudad_devolver($vendedor, (int)$of['precio']);
                if ((int)$of['itp'] > 0) $db->write_query("UPDATE {$p}op_ciudades SET tesoro = tesoro + " . (int)$of['itp'] . " WHERE isla_id = '$isla_id'");
                $nom_c = banda_ficha_principal($comprador); $nom_c = $nom_c && $nom_c['nombre'] !== '' ? $nom_c['nombre'] : '#' . $comprador;
                if ($of['tipo'] === 'parcela') {
                    // Se cierran todos los negocios de la parcela (lo de sus escaparates vuelve al vendedor) y la parcela cambia de dueño con sus huecos pagados
                    $qn = $db->simple_select('op_ciudad_negocios', 'id', "local_id='" . (int)$loc['id'] . "'");
                    while ($nn = $db->fetch_array($qn)) ciudad_neg_liquidar((int)$nn['id'], $vendedor);
                    $db->delete_query('op_ciudad_negocios', "local_id='" . (int)$loc['id'] . "'");
                    ciudad_ofl_cancelar((int)$loc['id']);
                    $db->update_query('op_ciudad_locales', array('owner_uid' => $comprador, 'precio' => (int)$of['precio'], 'impuesto' => (int)$of['itp'], 'comprado' => TIME_NOW), "id='" . (int)$loc['id'] . "'");
                    ciudad_log($isla_id, $uid, "$nom_c compra la parcela comercial «" . ($loc['nombre'] ?: 'sin nombre') . '» por ' . ciudad_berries($of['precio']) . ' berries (+ ' . ciudad_berries($of['itp']) . ' de impuesto de transmisión). Sus negocios cierran.');
                } else {
                    // Se cierra ese negocio y su hueco pagado pasa al comprador
                    ciudad_neg_liquidar((int)$neg_o['id'], $vendedor);
                    $db->delete_query('op_ciudad_negocios', "id='" . (int)$neg_o['id'] . "'");
                    ciudad_ofl_cancelar(0, (int)$neg_o['id']);
                    $db->write_query("UPDATE {$p}op_ciudad_locales SET huecos_pagados = GREATEST(0, CAST(huecos_pagados AS SIGNED) - 1) WHERE id = '" . (int)$loc['id'] . "'");
                    $rest = $db->fetch_array($db->simple_select('op_ciudad_locales', 'huecos_pagados', "id='" . (int)$loc['id'] . "'"));
                    $quedan = (int)$db->fetch_field($db->simple_select('op_ciudad_negocios', 'COUNT(*) AS n', "local_id='" . (int)$loc['id'] . "'"), 'n');
                    if ($rest && (int)$rest['huecos_pagados'] < 1 && $quedan < 1) {   // parcela vacía: desaparece
                        ciudad_ofl_cancelar((int)$loc['id']);
                        $db->delete_query('op_ciudad_locales', "id='" . (int)$loc['id'] . "'");
                    }
                    $suya = $db->fetch_array($db->simple_select('op_ciudad_locales', 'id', "isla_id='$isla_id' AND owner_uid='$comprador'", array('order_by' => 'comprado', 'limit' => 1)));
                    if ($suya) {
                        $db->write_query("UPDATE {$p}op_ciudad_locales SET huecos_pagados = huecos_pagados + 1 WHERE id = '" . (int)$suya['id'] . "'");
                    } else {
                        $db->insert_query('op_ciudad_locales', array('isla_id' => $isla_id, 'owner_uid' => $comprador, 'nombre' => '', 'precio' => (int)$of['precio'],
                            'impuesto' => (int)$of['itp'], 'comprado' => TIME_NOW, 'huecos_pagados' => 1));
                    }
                    ciudad_log($isla_id, $uid, "$nom_c compra el hueco de «{$neg_o['nombre']}» por " . ciudad_berries($of['precio']) . ' berries (+ ' . ciudad_berries($of['itp']) . ' de impuesto de transmisión). El negocio cierra.');
                }
                ciudad_audit($uid, "$nombre_isla ($isla_id): acepta la oferta {$of['id']} ({$of['tipo']}) de $comprador: +{$of['precio']} berries; tesoro +{$of['itp']}");
            }
        }
    } elseif (in_array($action, array('oferta_venta', 'oferta_compra', 'oferta_retirar', 'comprar_oferta', 'vender_oferta', 'negocio_impuesto', 'buscar_objeto'), true)) {
        // ─── Escaparates de los negocios ───
        $negocio_de = function ($id) use ($db, $isla_id) {
            return $db->fetch_array($db->simple_select('op_ciudad_negocios', '*', "id='" . (int)$id . "' AND isla_id='$isla_id'", array('limit' => 1)));
        };
        $dueno_de = function ($neg) use ($local_de) { $l = $local_de($neg['local_id']); return $l ? (int)$l['owner_uid'] : 0; };
        $abierto = function ($neg) use ($isla_id) {
            // abierto si cabe en los huecos actuales del Gremio (los primeros por antigüedad)
            global $db;
            $antes = (int)$db->fetch_field($db->simple_select('op_ciudad_negocios', 'COUNT(*) AS n', "isla_id='$isla_id' AND (abierto < '" . (int)$neg['abierto'] . "' OR (abierto = '" . (int)$neg['abierto'] . "' AND id < '" . (int)$neg['id'] . "'))"), 'n');
            return $antes < ciudad_gremio_huecos($isla_id);
        };
        $quien = function ($u) { $f = banda_ficha_principal($u); return $f && $f['nombre'] !== '' ? $f['nombre'] : '#' . $u; };

        if ($action === 'buscar_objeto') {
            $qq = trim($mybb->get_input('q'));
            if (mb_strlen($qq) < 2) $responder(array('ok' => 1, 'objetos' => array()));
            $like = $db->escape_string_like($qq);
            $res = array();
            $r = $db->query("SELECT objeto_id, nombre, imagen, tier, comerciable, subcategoria, custom FROM {$p}op_objetos
                WHERE (nombre LIKE '%$like%' OR objeto_id LIKE '%$like%') AND (custom = 0 OR custom IS NULL) ORDER BY nombre LIMIT 40");
            while ($o = $db->fetch_array($r)) {
                if (!ciudad_neg_comerciable($o)) continue;
                $res[] = array('objeto_id' => $o['objeto_id'], 'nombre' => $o['nombre'], 'tier' => (int)$o['tier']);
                if (count($res) >= 15) break;
            }
            $responder(array('ok' => 1, 'objetos' => $res));
        }

        if ($action === 'negocio_impuesto') {
            if ($uid !== $owner && !$es_staff) $error('Solo el gobernador puede subvencionar el impuesto de un negocio');
            $neg = $negocio_de($mybb->get_input('negocio', MyBB::INPUT_INT));
            if (!$neg) $error('Ese negocio no existe');
            $v = trim($mybb->get_input('impuesto'));
            $nuevo = $v === '' ? null : round((float)str_replace(',', '.', $v), 1);
            if ($nuevo !== null && ($nuevo < 0 || $nuevo > CIUDAD_NEG_IMPUESTO)) $error('El impuesto subvencionado va de 0 a ' . CIUDAD_NEG_IMPUESTO . '%');
            if ($nuevo !== null && $nuevo == CIUDAD_NEG_IMPUESTO) $nuevo = null;
            $antes = ciudad_neg_impuesto($neg);
            $db->write_query("UPDATE {$p}op_ciudad_negocios SET impuesto = " . ($nuevo === null ? 'NULL' : "'$nuevo'") . " WHERE id = '" . (int)$neg['id'] . "'");
            $ahora = $nuevo === null ? (float)CIUDAD_NEG_IMPUESTO : $nuevo;
            if ($ahora != $antes) {
                ciudad_log($isla_id, $uid, "Impuesto de «{$neg['nombre']}»: $antes% → $ahora%" . ($ahora < CIUDAD_NEG_IMPUESTO ? ' (subvención)' : '') . '.');
                isla_registro($isla_id, 'ciudad', 'Impuesto de un negocio', array(array($neg['nombre'], "$antes%", "$ahora%")));
            }
        } elseif ($action === 'oferta_venta' || $action === 'oferta_compra') {
            $neg = $negocio_de($mybb->get_input('negocio', MyBB::INPUT_INT));
            if (!$neg) $error('Ese negocio no existe');
            if ($dueno_de($neg) !== $uid) $error('Solo el dueño del negocio puede publicar ofertas');
            if (!$abierto($neg)) $error('El negocio está cerrado: no hay hueco para él en el Gremio de Mercaderes');
            $oid = trim($mybb->get_input('objeto'));
            $obj = ciudad_neg_objeto($oid);
            if (!ciudad_neg_comerciable($obj)) $error('Ese objeto no se puede comerciar');
            $n = (int)$mybb->get_input('cantidad', MyBB::INPUT_INT);
            $precio = (int)$mybb->get_input('precio', MyBB::INPUT_INT);
            if ($n < 1 || $n > 9999) $error('Cantidad no válida');
            if ($precio < 1 || $precio > 2000000000) $error('Precio no válido');
            if ($action === 'oferta_venta') {
                $fila = ciudad_inv_quitar($uid, $oid, $n);
                if (!$fila) $error('No tienes tantas unidades de ese objeto');
                $datos = array();
                foreach (array('imagen', 'apodo', 'autor', 'autor_uid', 'especial', 'editado', 'oficios', 'bautizado') as $k) if (isset($fila[$k])) $datos[$k] = $fila[$k];
                $db->insert_query('op_ciudad_ofertas', array('negocio_id' => (int)$neg['id'], 'isla_id' => $isla_id, 'tipo' => 'venta', 'objeto_id' => $db->escape_string($oid),
                    'cantidad' => $n, 'precio' => $precio, 'impuesto' => ciudad_neg_impuesto($neg), 'datos' => $db->escape_string(json_encode($datos, JSON_UNESCAPED_UNICODE)), 'creado' => TIME_NOW));
                ciudad_log($isla_id, $uid, "«{$neg['nombre']}» pone a la venta $n × {$obj['nombre']} a " . ciudad_berries($precio) . ' berries.');
            } else {
                $tasa = ciudad_neg_impuesto($neg);
                $reserva = (int)ceil($n * $precio * (1 + $tasa / 100));
                if ($reserva > 2000000000) $error('Pedido demasiado grande');
                if (!ciudad_cobrar($uid, $reserva)) $error('No tienes berries para reservar el pedido (' . ciudad_berries($reserva) . ' con el impuesto)');
                $db->insert_query('op_ciudad_ofertas', array('negocio_id' => (int)$neg['id'], 'isla_id' => $isla_id, 'tipo' => 'compra', 'objeto_id' => $db->escape_string($oid),
                    'cantidad' => $n, 'precio' => $precio, 'impuesto' => $tasa, 'reserva' => $reserva, 'creado' => TIME_NOW));
                ciudad_log($isla_id, $uid, "«{$neg['nombre']}» compra $n × {$obj['nombre']} a " . ciudad_berries($precio) . ' berries.');
                ciudad_audit($uid, "$nombre_isla ($isla_id): reserva $reserva berries para el pedido de compra de «{$neg['nombre']}»");
            }
        } else {
            $of = $db->fetch_array($db->simple_select('op_ciudad_ofertas', '*', "id='" . (int)$mybb->get_input('oferta', MyBB::INPUT_INT) . "' AND isla_id='$isla_id'", array('limit' => 1)));
            if (!$of) $error('Esa oferta ya no existe');
            $neg = $negocio_de($of['negocio_id']);
            if (!$neg) $error('Ese negocio ya no existe');
            $dueno = $dueno_de($neg);
            $obj = ciudad_neg_objeto($of['objeto_id']);
            $nom_obj = $obj ? $obj['nombre'] : $of['objeto_id'];
            $datos = $of['datos'] ? (json_decode($of['datos'], true) ?: array()) : array();
            if (!empty($datos['apodo'])) $nom_obj = $datos['apodo'] . " ($nom_obj)";

            if ($action === 'oferta_retirar') {
                if ($dueno !== $uid && !$es_staff) $error('Solo el dueño puede retirar sus ofertas');
                $db->delete_query('op_ciudad_ofertas', "id='" . (int)$of['id'] . "'");
                if ($db->affected_rows() < 1) $error('Esa oferta ya no existe');
                if ($of['tipo'] === 'venta') {
                    ciudad_inv_dar($dueno, $of['objeto_id'], (int)$of['cantidad'], $datos);   // vuelven al dueño
                } else {
                    ciudad_devolver($dueno, (int)$of['reserva']);
                    ciudad_audit($uid, "$nombre_isla ($isla_id): devuelve {$of['reserva']} berries reservados del pedido de «{$neg['nombre']}» a $dueno");
                }
            } else {
                if ($dueno === $uid) $error('No puedes comerciar con tu propio negocio');
                if (!banda_ficha_principal($uid)) $error('Necesitas una ficha aprobada');
                if (!$abierto($neg)) $error('El negocio está cerrado: no hay hueco para él en el Gremio de Mercaderes');
                $n = (int)$mybb->get_input('cantidad', MyBB::INPUT_INT);
                if ($n < 1) $error('Cantidad no válida');
                if ($n > (int)$of['cantidad']) $error('El negocio solo ' . ($of['tipo'] === 'venta' ? 'tiene' : 'quiere') . ' ' . (int)$of['cantidad']);
                $total = $n * (int)$of['precio'];
                if ($action === 'comprar_oferta') {
                    if ($of['tipo'] !== 'venta') $error('Esa oferta no es de venta');
                    if (!ciudad_cobrar($uid, $total)) $error('No tienes suficientes berries (' . ciudad_berries($total) . ')');
                    $db->write_query("UPDATE {$p}op_ciudad_ofertas SET cantidad = cantidad - $n WHERE id = '" . (int)$of['id'] . "' AND cantidad >= $n");
                    if ($db->affected_rows() < 1) { ciudad_devolver($uid, $total); $error('Alguien se ha adelantado: ya no quedan tantas unidades. No se te ha cobrado nada.'); }
                    $imp = (int)round($total * ciudad_neg_impuesto($neg) / 100);   // impuesto actual del negocio
                    ciudad_inv_dar($uid, $of['objeto_id'], $n, $datos);
                    ciudad_devolver($dueno, $total - $imp);
                    if ($imp > 0) $db->write_query("UPDATE {$p}op_ciudades SET tesoro = tesoro + $imp WHERE isla_id = '$isla_id'");
                    ciudad_neg_registrar($neg, 'venta', $of['objeto_id'], $nom_obj, $n, $total, $imp, $uid);
                    ciudad_log($isla_id, $uid, $quien($uid) . " compra $n × $nom_obj en «{$neg['nombre']}» por " . ciudad_berries($total) . ' berries (impuesto: ' . ciudad_berries($imp) . ').');
                    ciudad_audit($uid, "$nombre_isla ($isla_id): compra $n × {$of['objeto_id']} en «{$neg['nombre']}», -$total berries; dueño $dueno +" . ($total - $imp) . ", tesoro +$imp");
                } else {
                    if ($of['tipo'] !== 'compra') $error('Esa oferta no es de compra');
                    $fila = ciudad_inv_quitar($uid, $of['objeto_id'], $n);
                    if (!$fila) $error('No tienes tantas unidades de ese objeto');
                    $imp = (int)round($total * (float)$of['impuesto'] / 100);   // el impuesto con el que se reservó el pedido
                    $db->write_query("UPDATE {$p}op_ciudad_ofertas SET cantidad = cantidad - $n, reserva = reserva - " . ($total + $imp) . "
                        WHERE id = '" . (int)$of['id'] . "' AND cantidad >= $n AND reserva >= " . ($total + $imp));
                    if ($db->affected_rows() < 1) {
                        ciudad_inv_dar($uid, $of['objeto_id'], $n, $fila);
                        $error('Alguien se ha adelantado: el negocio ya no quiere tantas unidades. No se te ha quitado nada.');
                    }
                    $dat = array();
                    foreach (array('imagen', 'apodo', 'autor', 'autor_uid', 'especial', 'editado', 'oficios', 'bautizado') as $k) if (isset($fila[$k])) $dat[$k] = $fila[$k];
                    ciudad_inv_dar($dueno, $of['objeto_id'], $n, $dat);
                    ciudad_devolver($uid, $total);
                    if ($imp > 0) $db->write_query("UPDATE {$p}op_ciudades SET tesoro = tesoro + $imp WHERE isla_id = '$isla_id'");
                    ciudad_neg_registrar($neg, 'compra', $of['objeto_id'], $nom_obj, $n, $total, $imp, $uid);
                    ciudad_log($isla_id, $uid, $quien($uid) . " vende $n × $nom_obj a «{$neg['nombre']}» por " . ciudad_berries($total) . ' berries.');
                    ciudad_audit($uid, "$nombre_isla ($isla_id): vende $n × {$of['objeto_id']} a «{$neg['nombre']}», +$total berries; tesoro +$imp (de la reserva del dueño $dueno)");
                }
                // Oferta agotada: se borra (y si era un pedido, el sobrante de la reserva vuelve al dueño)
                $resto = $db->fetch_array($db->simple_select('op_ciudad_ofertas', 'cantidad, reserva', "id='" . (int)$of['id'] . "'"));
                if ($resto && (int)$resto['cantidad'] <= 0) {
                    $db->delete_query('op_ciudad_ofertas', "id='" . (int)$of['id'] . "' AND cantidad <= 0");
                    if ($db->affected_rows() > 0 && (int)$resto['reserva'] > 0) ciudad_devolver($dueno, (int)$resto['reserva']);
                }
            }
        }
    } elseif ($action === 'construir' || $action === 'mejorar') {
        if ($uid !== $owner) $error('Solo el gobernador de la isla puede construir');
        if ($obras_en_curso() >= CIUDAD_MAX_OBRAS) $error('Ya hay una obra en curso en la isla. Espera a que termine.');
        $e = $edificio_en($slot);

        if ($action === 'construir') {
            $tipo = $mybb->get_input('tipo');
            if (!isset($cat[$tipo])) $error('Edificio desconocido');
            if ($slot < 0 || $slot >= $slots_validos()) $error('Esa parcela no existe');
            if ($e) $error('La parcela ya está ocupada');
            if ($db->fetch_field($db->simple_select('op_ciudad_edificios', 'id', "isla_id='$isla_id' AND tipo='" . $db->escape_string($tipo) . "'", array('limit' => 1)), 'id')) {
                $error('Ya hay un ' . $cat[$tipo][0] . ' en la isla');
            }
            $grado = 1;
        } else {
            if (!$e) $error('No hay edificio en esa parcela');
            if ((int)$e['obra_grado'] > 0) $error('Ese edificio ya está en obras');
            $tipo  = $e['tipo'];
            $grado = (int)$e['grado'] + 1;
            if (!isset($cat[$tipo]) || $grado > 5) $error('Ese edificio ya está al grado máximo');
        }

        $coste = (int)round(ciudad_precio($c, (int)$cat[$tipo][4][$grado - 1][0]) * ciudad_factor_obras($c));   // con la inflación de la isla (y el banco)
        $fin   = TIME_NOW + ciudad_dias_grado($grado) * 86400;
        $fuente = $mybb->get_input('fuente') === 'tesoro' ? 'tesoro' : 'ficha';
        if ($err = ciudad_pagar($isla_id, $uid, $fuente, $coste)) $error($err);
        $pagador = $fuente === 'tesoro' ? 0 : $uid;   // obra_uid = 0 → pagado por el tesoro

        if ($action === 'construir') {
            $db->write_query("INSERT IGNORE INTO {$p}op_ciudad_edificios
                (isla_id, slot, tipo, grado, obra_grado, obra_inicio, obra_fin, obra_coste, obra_uid, creado)
                VALUES ('$isla_id', '$slot', '" . $db->escape_string($tipo) . "', 0, 1, " . TIME_NOW . ", $fin, $coste, '$pagador', " . TIME_NOW . ")");
        } else {
            $db->write_query("UPDATE {$p}op_ciudad_edificios
                SET obra_grado = $grado, obra_inicio = " . TIME_NOW . ", obra_fin = $fin, obra_coste = $coste, obra_uid = '$pagador'
                WHERE id = '" . (int)$e['id'] . "' AND obra_grado = 0 AND grado = '" . ($grado - 1) . "'");
        }
        if ($db->affected_rows() < 1) {
            ciudad_reembolsar($isla_id, $pagador, $coste);
            $error('Otra acción se adelantó en esa parcela. No se ha cobrado nada.');
        }
        $verbo = $action === 'construir' ? 'Iniciada la construcción' : 'Iniciada la mejora';
        $con = $fuente === 'tesoro' ? 'con el tesoro de la isla' : 'con berries del gobernador';
        ciudad_log($isla_id, $uid, "$verbo: {$cat[$tipo][0]} (Grado $grado). Coste: " . ciudad_berries($coste) . " berries, $con.");
        ciudad_audit($uid, "$nombre_isla ($isla_id): $verbo {$cat[$tipo][0]} G$grado, -$coste berries ($fuente)");
    } elseif ($action === 'importar') {
        if ($uid !== $owner) $error('Solo el gobernador puede importar recursos');
        $rk = $mybb->get_input('recurso');
        $uds = (int)$mybb->get_input('unidades', MyBB::INPUT_INT);
        $recs = ciudad_recursos();
        if (!isset($recs[$rk])) $error('Recurso desconocido');
        if ($uds < 1) $error('Indica cuántas unidades');
        $pob = ciudad_poblacion($c, ciudad_tamano($c));
        if (!$pob['total']) $error('La isla no tiene población');
        list($st, $est) = ciudad_rec_stock_actual($isla_id, $c, $pob);
        $hueco = $est['recursos'][$rk]['max'] - $st[$rk];
        if ($uds > $hueco) $error('No cabe tanto en el almacén: hay sitio para ' . max(0, $hueco) . ' unidades');
        $coste = $uds * (int)$est['recursos'][$rk]['precio'];   // con inflación, política comercial y socio
        if ($coste > 2000000000) $error('Pedido demasiado grande');
        $fuente = $mybb->get_input('fuente') === 'tesoro' ? 'tesoro' : 'ficha';
        if ($err = ciudad_pagar($isla_id, $uid, $fuente, $coste)) $error($err);
        // Releer el almacén justo antes de escribir para no pisar otro cambio.
        $c2 = ciudad_get($isla_id);
        list($st2) = ciudad_rec_stock_actual($isla_id, $c2, $pob);
        $st2[$rk] += $uds;
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('rec_stock' => $db->escape_string(json_encode($st2))), "isla_id='$isla_id'");
        ciudad_log($isla_id, $uid, "El gobernador importa $uds de {$recs[$rk][0]} por " . ciudad_berries($coste) . ' berries' . ($fuente === 'tesoro' ? ' del tesoro.' : ' propios.'));
        ciudad_audit($uid, "$nombre_isla ($isla_id): importa $uds {$recs[$rk][0]}, -$coste berries ($fuente)");
    } elseif ($action === 'reparar') {
        if ($uid !== $owner) $error('Solo el gobernador puede reparar edificios');
        $e = $edificio_en($slot);
        if (!$e || (int)$e['grado'] < 1) $error('No hay ningún edificio terminado en esa parcela');
        $coste = (int)round(ciudad_precio($c, ciudad_coste_reparacion($e)) * ciudad_factor_obras($c));
        if ($coste < 1) $error('Ese edificio no necesita reparación');
        $fuente = $mybb->get_input('fuente') === 'tesoro' ? 'tesoro' : 'ficha';
        if ($err = ciudad_pagar($isla_id, $uid, $fuente, $coste)) $error($err);
        $db->write_query("UPDATE {$p}op_ciudad_edificios SET durabilidad = 100 WHERE id = '" . (int)$e['id'] . "' AND durabilidad = '" . $db->escape_string($e['durabilidad']) . "'");
        if ($db->affected_rows() < 1) {
            ciudad_reembolsar($isla_id, $fuente === 'tesoro' ? 0 : $uid, $coste);
            $error('La durabilidad cambió mientras tanto. No se ha cobrado nada; vuelve a intentarlo.');
        }
        $n = isset($cat[$e['tipo']]) ? $cat[$e['tipo']][0] : $e['tipo'];
        ciudad_log($isla_id, $uid, "El gobernador repara $n (" . ciudad_durabilidad($e) . '% → 100%) por ' . ciudad_berries($coste) . ' berries' . ($fuente === 'tesoro' ? ' del tesoro.' : ' propios.'));
        ciudad_audit($uid, "$nombre_isla ($isla_id): repara $n, -$coste berries ($fuente)");
    } elseif ($action === 'depositar') {
        if ($uid !== $owner) $error('Solo el gobernador puede ingresar dinero en el tesoro');
        $cant = (int)$mybb->get_input('cantidad', MyBB::INPUT_INT);
        if ($cant < 1 || $cant > 2000000000) $error('Cantidad no válida');
        $ap = ciudad_aporte_calculo($isla_id, $c, $cant);   // cuanto más y más seguido se ingresa, más se pierde por el camino
        if (!ciudad_cobrar($uid, $cant)) $error('No tienes suficientes berries');
        ciudad_asegurar($isla_id);
        $db->write_query("UPDATE {$p}op_ciudades SET tesoro = tesoro + " . (int)$ap['llega'] . " WHERE isla_id = '$isla_id'");
        ciudad_aporte_registrar($isla_id, $cant, $ap['ref']);
        ciudad_log($isla_id, $uid, 'El gobernador ingresa ' . ciudad_berries($cant) . ' berries; llegan al tesoro ' . ciudad_berries($ap['llega']) . ' (' . round($ap['eficiencia']) . '%, el resto se pierde por el camino).');
        ciudad_audit($uid, "$nombre_isla ($isla_id): ingresa $cant berries en el tesoro (llegan {$ap['llega']})");
    } elseif ($action === 'simular' && ($uid === $owner || $es_staff)) {
        // Vista previa: mismo estado con otro presupuesto, sin guardar nada
        $c2 = $c;
        if ($mybb->get_input('con_presupuesto') === '1') {
            $nuevo = array();
            foreach (ciudad_pres_partidas() as $k => $pt) $nuevo[$k] = max(0, min(100, (int)$mybb->get_input('p_' . $k, MyBB::INPUT_INT)));
            if (array_sum($nuevo) > 100) $error('Más del 100%');
            $c2['presupuesto'] = json_encode($nuevo);
        }
        if ($mybb->get_input('con_vivienda') === '1') {
            $c2['viv_nivel'] = max(0, min(3, (int)$mybb->get_input('vivienda', MyBB::INPUT_INT)));
            $vm = array();
            foreach (ciudad_urbanismo_medidas() as $k => $x) $vm[$k] = $mybb->get_input('urb_' . $k) === '1' ? 1 : 0;
            $c2['viv_pol'] = json_encode($vm);
        }
        if ($mybb->get_input('con_ambiente') === '1') {
            $c2['amb_postura'] = max(0, min(3, (int)$mybb->get_input('postura', MyBB::INPUT_INT)));
            $am = array();
            foreach (ciudad_ambiente_medidas() as $k => $x) $am[$k] = $mybb->get_input('amb_' . $k) === '1' ? 1 : 0;
            $c2['amb_pol'] = json_encode($am);
        }
        if ($mybb->get_input('con_economia') === '1') {
            $c2['eco_modelo'] = max(0, min(3, (int)$mybb->get_input('modelo', MyBB::INPUT_INT)));
            $em = array();
            foreach (ciudad_eco_medidas() as $k => $x) $em[$k] = $mybb->get_input('eco_' . $k) === '1' ? 1 : 0;
            $c2['eco_pol'] = json_encode($em);
        }
        if ($mybb->get_input('con_defensa') === '1') {
            $c2['defensa_nivel'] = max(0, min(3, (int)$mybb->get_input('defensa', MyBB::INPUT_INT)));
            $dm = array();
            foreach (ciudad_defensa_medidas() as $k => $x) $dm[$k] = $mybb->get_input('def_' . $k) === '1' ? 1 : 0;
            $c2['defensa_pol'] = json_encode($dm);
        }
        if ($mybb->get_input('con_sanidad') === '1') {
            $c2['sanidad_nivel'] = max(0, min(3, (int)$mybb->get_input('sanidad', MyBB::INPUT_INT)));
            $sm = array();
            foreach (ciudad_sanidad_medidas() as $k => $x) $sm[$k] = $mybb->get_input('san_' . $k) === '1' ? 1 : 0;
            $c2['sanidad_pol'] = json_encode($sm);
        }
        if ($mybb->get_input('con_cultura') === '1') {
            $c2['educacion_nivel'] = max(0, min(3, (int)$mybb->get_input('educacion', MyBB::INPUT_INT)));
            $cu = array();
            foreach (ciudad_cultura_opciones() as $k => $x) $cu[$k] = $mybb->get_input('cul_' . $k) === '1' ? 1 : 0;
            $c2['cultura'] = json_encode($cu);
        }
        if ($mybb->get_input('con_gobierno') === '1') {
            $int = array();
            foreach (ciudad_politicas_interior() as $k => $x) $int[$k] = $mybb->get_input('int_' . $k) === '1' ? 1 : 0;
            $c2['pol_interior'] = json_encode($int);
            $c2['comercio'] = max(0, min(2, (int)$mybb->get_input('comercio', MyBB::INPUT_INT)));
            $c2['fronteras'] = 0;
            $c2['arancel'] = max(0, min(CIUDAD_ARANCEL_MAX, (int)$mybb->get_input('arancel', MyBB::INPUT_INT)));
            $c2['socio'] = max(0, min(3, (int)$mybb->get_input('socio', MyBB::INPUT_INT)));
            $c2['exporta'] = json_encode(array_values(array_intersect(explode(',', $mybb->get_input('exporta')), array_keys(ciudad_recursos()))));
            $c2['pol_inmigracion'] = max(0, min(3, (int)$mybb->get_input('inmigracion', MyBB::INPUT_INT)));
            $c2['pol_emigracion'] = max(0, min(2, (int)$mybb->get_input('emigracion', MyBB::INPUT_INT)));
            $c2['pol_migracion'] = json_encode(array('repatriacion' => $mybb->get_input('repatriacion') === '1' ? 1 : 0, 'incentivos' => $mybb->get_input('incentivos') === '1' ? 1 : 0));
            $c2['codigo_penal'] = max(0, min(3, (int)$mybb->get_input('codigo', MyBB::INPUT_INT)));
            $c2['condiciones'] = max(0, min(4, (int)$mybb->get_input('condiciones', MyBB::INPUT_INT)));
        }
        if ($mybb->get_input('con_trabajo') === '1') {
            $c2['edad_jubilacion'] = max(CIUDAD_JUB_MIN, min(CIUDAD_JUB_MAX, (int)$mybb->get_input('edad', MyBB::INPUT_INT)));
            $c2['pension'] = max(0, (int)$mybb->get_input('pension', MyBB::INPUT_INT));
            $pol = array();
            foreach (ciudad_politicas() as $k => $x) $pol[$k] = $mybb->get_input('pol_' . $k) === '1' ? 1 : 0;
            $c2['politicas'] = json_encode($pol);
        }
        $c2 = ciudad_huella($c2);   // huella nueva: la copia modificada no debe reutilizar los cálculos de la real
        $responder(array('ok' => 1, 'antes' => ciudad_simulacion_resumen($isla_id, $c, $es_staff), 'despues' => ciudad_simulacion_resumen($isla_id, $c2, $es_staff)));
    } elseif ($action === 'presupuesto' && ($uid === $owner || $es_staff)) {
        $partidas = ciudad_pres_partidas();
        $nuevo = array();
        foreach ($partidas as $k => $pt) {
            $v = (int)$mybb->get_input('p_' . $k, MyBB::INPUT_INT);
            if ($v < 0 || $v > 100) $error('Porcentaje no válido en ' . $pt[0]);
            $nuevo[$k] = $v;
        }
        if (array_sum($nuevo) > 100) $error('El presupuesto no puede pasar del 100% de los ingresos');
        $antes = ciudad_pres_reparto($c);
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('presupuesto' => $db->escape_string(json_encode($nuevo))), "isla_id='$isla_id'");
        $dif = array();
        foreach ($partidas as $k => $pt) if ($antes[$k] !== $nuevo[$k]) $dif[] = array($pt[0], $antes[$k] . '%', $nuevo[$k] . '%');
        if ($dif) {
            $txt = array_map(function ($k) use ($partidas, $nuevo) { return $partidas[$k][0] . ' ' . $nuevo[$k] . '%'; }, array_keys(array_filter($nuevo)));
            if (array_sum($nuevo) < 100) $txt[] = 'ahorro ' . (100 - array_sum($nuevo)) . '%';
            ciudad_log($isla_id, $uid, ($uid === $owner ? 'El gobernador' : 'El staff') . ' ajusta el presupuesto: ' . implode(', ', $txt) . '.');
            isla_registro($isla_id, 'ciudad', 'Presupuesto', $dif);
        }
    } elseif ($action === 'vivienda' && ($uid === $owner || $es_staff)) {
        $niv = max(0, min(3, (int)$mybb->get_input('vivienda', MyBB::INPUT_INT)));
        $vm = array();
        foreach (ciudad_urbanismo_medidas() as $k => $x) $vm[$k] = $mybb->get_input('urb_' . $k) === '1' ? 1 : 0;
        $antes = ciudad_vivienda($c);
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('viv_nivel' => $niv, 'viv_pol' => $db->escape_string(json_encode($vm))), "isla_id='$isla_id'");
        $dif = array(); $vo = ciudad_vivienda_opciones();
        if ($antes['nivel'] !== $niv) $dif[] = array('Política de vivienda', $vo[$antes['nivel']][0], $vo[$niv][0]);
        foreach (ciudad_urbanismo_medidas() as $k => $x) if ($antes['medidas'][$k] !== $vm[$k]) $dif[] = array($x[0], $antes['medidas'][$k] ? 'Sí' : 'No', $vm[$k] ? 'Sí' : 'No');
        if ($dif) {
            ciudad_log($isla_id, $uid, ($uid === $owner ? 'El gobernador' : 'El staff') . ' cambia la política de vivienda y urbanismo: ' . implode(', ', array_map(function ($d) { return $d[0] . ' → ' . $d[2]; }, $dif)) . '.');
            isla_registro($isla_id, 'ciudad', 'Vivienda y urbanismo', $dif);
        }
    } elseif ($action === 'ambiente' && ($uid === $owner || $es_staff)) {
        $niv = max(0, min(3, (int)$mybb->get_input('postura', MyBB::INPUT_INT)));
        $am = array();
        foreach (ciudad_ambiente_medidas() as $k => $x) $am[$k] = $mybb->get_input('amb_' . $k) === '1' ? 1 : 0;
        $antes = ciudad_ambiente($c);
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('amb_postura' => $niv, 'amb_pol' => $db->escape_string(json_encode($am))), "isla_id='$isla_id'");
        $dif = array(); $ao = ciudad_ambiente_opciones();
        if ($antes['nivel'] !== $niv) $dif[] = array('Postura medioambiental', $ao[$antes['nivel']][0], $ao[$niv][0]);
        foreach (ciudad_ambiente_medidas() as $k => $x) if ($antes['medidas'][$k] !== $am[$k]) $dif[] = array($x[0], $antes['medidas'][$k] ? 'Sí' : 'No', $am[$k] ? 'Sí' : 'No');
        if ($dif) {
            ciudad_log($isla_id, $uid, ($uid === $owner ? 'El gobernador' : 'El staff') . ' cambia la política medioambiental: ' . implode(', ', array_map(function ($d) { return $d[0] . ' → ' . $d[2]; }, $dif)) . '.');
            isla_registro($isla_id, 'ciudad', 'Medioambiente', $dif);
        }
    } elseif ($action === 'terreno_staff') {
        if (!$es_staff) $error('Solo staff');
        $bi = $mybb->get_input('bioma');
        if ($bi !== '' && !isset(ciudad_biomas()[$bi])) $error('Bioma desconocido');
        $ras = array_values(array_intersect(explode(',', $mybb->get_input('rasgos')), array_keys(ciudad_rasgos_terreno())));
        $t0 = ciudad_terreno($c);
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('terreno' => $bi === '' ? '' : $db->escape_string(json_encode(array('bioma' => $bi, 'rasgos' => $ras)))), "isla_id='$isla_id'");
        $nb = function ($b) { return $b === '' ? 'Sin definir' : ciudad_biomas()[$b][0]; };
        $nr = function ($r) { return $r ? implode(', ', array_map(function ($x) { return ciudad_rasgos_terreno()[$x][0]; }, $r)) : '—'; };
        $dif = array();
        if ($t0['bioma'] !== $bi) $dif[] = array('Bioma', $nb($t0['bioma']), $nb($bi));
        if ($t0['rasgos'] != $ras) $dif[] = array('Rasgos del terreno', $nr($t0['rasgos']), $nr($ras));
        if ($dif) { isla_registro($isla_id, 'ciudad', 'Terreno (staff)', $dif); ciudad_log($isla_id, $uid, 'El staff fija el terreno de la isla: ' . $nb($bi) . ($ras ? ' (' . $nr($ras) . ')' : '') . '.'); }
    } elseif ($action === 'ambiente_staff') {
        if (!$es_staff) $error('Solo staff');
        $co = max(0, min(100, round((float)str_replace(',', '.', $mybb->get_input('contaminacion')), 1)));
        $ec = max(0, min(100, round((float)str_replace(',', '.', $mybb->get_input('ecosistema')), 1)));
        $a0 = ciudad_ambiente($c);
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('contaminacion' => $co, 'ecosistema' => $ec), "isla_id='$isla_id'");
        $dif = array();
        if (round($a0['contaminacion'], 1) != $co) $dif[] = array('Contaminación', (string)round($a0['contaminacion'], 1), (string)$co);
        if (round($a0['ecosistema'], 1) != $ec) $dif[] = array('Ecosistema', (string)round($a0['ecosistema'], 1), (string)$ec);
        if ($dif) isla_registro($isla_id, 'ciudad', 'Medioambiente (staff)', $dif);
    } elseif ($action === 'economia_pol' && ($uid === $owner || $es_staff)) {
        $niv = max(0, min(3, (int)$mybb->get_input('modelo', MyBB::INPUT_INT)));
        $em = array();
        foreach (ciudad_eco_medidas() as $k => $x) $em[$k] = $mybb->get_input('eco_' . $k) === '1' ? 1 : 0;
        $antes = ciudad_eco_pol($c);
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('eco_modelo' => $niv, 'eco_pol' => $db->escape_string(json_encode($em))), "isla_id='$isla_id'");
        $dif = array(); $mo = ciudad_eco_modelos();
        if ($antes['nivel'] !== $niv) $dif[] = array('Modelo económico', $mo[$antes['nivel']][0], $mo[$niv][0]);
        foreach (ciudad_eco_medidas() as $k => $x) if ($antes['medidas'][$k] !== $em[$k]) $dif[] = array($x[0], $antes['medidas'][$k] ? 'Sí' : 'No', $em[$k] ? 'Sí' : 'No');
        if ($dif) {
            ciudad_log($isla_id, $uid, ($uid === $owner ? 'El gobernador' : 'El staff') . ' cambia la política económica y laboral: ' . implode(', ', array_map(function ($d) { return $d[0] . ' → ' . $d[2]; }, $dif)) . '.');
            isla_registro($isla_id, 'ciudad', 'Economía y trabajo', $dif);
        }
    } elseif ($action === 'defensa' && ($uid === $owner || $es_staff)) {
        $niv = max(0, min(3, (int)$mybb->get_input('defensa', MyBB::INPUT_INT)));
        $dm = array();
        foreach (ciudad_defensa_medidas() as $k => $x) $dm[$k] = $mybb->get_input('def_' . $k) === '1' ? 1 : 0;
        $antes = ciudad_defensa($c);
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('defensa_nivel' => $niv, 'defensa_pol' => $db->escape_string(json_encode($dm))), "isla_id='$isla_id'");
        $dif = array(); $do = ciudad_defensa_opciones();
        if ($antes['nivel'] !== $niv) $dif[] = array('Postura defensiva', $do[$antes['nivel']][0], $do[$niv][0]);
        foreach (ciudad_defensa_medidas() as $k => $x) if ($antes['medidas'][$k] !== $dm[$k]) $dif[] = array($x[0], $antes['medidas'][$k] ? 'Sí' : 'No', $dm[$k] ? 'Sí' : 'No');
        if ($dif) {
            ciudad_log($isla_id, $uid, ($uid === $owner ? 'El gobernador' : 'El staff') . ' cambia la política de defensa: ' . implode(', ', array_map(function ($d) { return $d[0] . ' → ' . $d[2]; }, $dif)) . '.');
            isla_registro($isla_id, 'ciudad', 'Seguridad y defensa', $dif);
        }
    } elseif (in_array($action, array('mundo', 'consejero_contratar', 'consejero_despedir'), true) && ($uid === $owner || $es_staff)) {
        if (!ciudad_rec_activos($c)) $error('La isla no tiene gobernador');
        $err_m = ciudad_mundo_accion($isla_id, $c, $uid, $uid === $owner ? 'El gobernador' : 'El staff', $action, array(
            'conservacion' => $mybb->get_input('conservacion', MyBB::INPUT_INT), 'contrabando' => $mybb->get_input('contrabando', MyBB::INPUT_INT),
            'turismo' => $mybb->get_input('turismo', MyBB::INPUT_INT), 'bandera' => $mybb->get_input('bandera', MyBB::INPUT_INT),
            'puesto' => $mybb->get_input('puesto'), 'candidato' => $mybb->get_input('candidato', MyBB::INPUT_INT)));
        if ($err_m !== '') $error($err_m);
    } elseif ($action === 'sanidad' && ($uid === $owner || $es_staff)) {
        $niv = max(0, min(3, (int)$mybb->get_input('sanidad', MyBB::INPUT_INT)));
        $sm = array();
        foreach (ciudad_sanidad_medidas() as $k => $x) $sm[$k] = $mybb->get_input('san_' . $k) === '1' ? 1 : 0;
        $antes = ciudad_sanidad($c);
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('sanidad_nivel' => $niv, 'sanidad_pol' => $db->escape_string(json_encode($sm))), "isla_id='$isla_id'");
        $dif = array(); $so = ciudad_sanidad_opciones();
        if ($antes['nivel'] !== $niv) $dif[] = array('Sistema sanitario', $so[$antes['nivel']][0], $so[$niv][0]);
        foreach (ciudad_sanidad_medidas() as $k => $x) if ($antes['medidas'][$k] !== $sm[$k]) $dif[] = array($x[0], $antes['medidas'][$k] ? 'Sí' : 'No', $sm[$k] ? 'Sí' : 'No');
        if ($dif) {
            ciudad_log($isla_id, $uid, ($uid === $owner ? 'El gobernador' : 'El staff') . ' cambia la política sanitaria: ' . implode(', ', array_map(function ($d) { return $d[0] . ' → ' . $d[2]; }, $dif)) . '.');
            isla_registro($isla_id, 'ciudad', 'Sanidad', $dif);
        }
    } elseif ($action === 'cultura' && ($uid === $owner || $es_staff)) {
        $niv = max(0, min(3, (int)$mybb->get_input('educacion', MyBB::INPUT_INT)));
        $cu = array();
        foreach (ciudad_cultura_opciones() as $k => $x) $cu[$k] = $mybb->get_input('cul_' . $k) === '1' ? 1 : 0;
        $antes_e = ciudad_educacion($c); $antes_c = ciudad_cultura($c);
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('educacion_nivel' => $niv, 'cultura' => $db->escape_string(json_encode($cu))), "isla_id='$isla_id'");
        $dif = array(); $eo = ciudad_educacion_opciones();
        if ($antes_e['nivel'] !== $niv) $dif[] = array('Sistema educativo', $eo[$antes_e['nivel']][0], $eo[$niv][0]);
        foreach (ciudad_cultura_opciones() as $k => $x) if ($antes_c[$k] !== $cu[$k]) $dif[] = array($x[0], $antes_c[$k] ? 'Sí' : 'No', $cu[$k] ? 'Sí' : 'No');
        if ($dif) {
            ciudad_log($isla_id, $uid, ($uid === $owner ? 'El gobernador' : 'El staff') . ' cambia la política educativa y cultural: ' . implode(', ', array_map(function ($d) { return $d[0] . ' → ' . $d[2]; }, $dif)) . '.');
            isla_registro($isla_id, 'ciudad', 'Educación y cultura', $dif);
        }
    } elseif ($action === 'formacion_staff') {
        if (!$es_staff) $error('Solo staff');
        $v = max(0, min(100, round((float)str_replace(',', '.', $mybb->get_input('formacion')), 1)));
        $antes = ciudad_educacion($c)['formacion'];
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('formacion' => $v), "isla_id='$isla_id'");
        if ($v != $antes) isla_registro($isla_id, 'ciudad', 'Formación', array(array('Formación', (string)$antes, (string)$v)));
    } elseif ($action === 'gobierno' && ($uid === $owner || $es_staff)) {
        $antes = ciudad_politica($c);
        $int = array();
        foreach (ciudad_politicas_interior() as $k => $x) $int[$k] = $mybb->get_input('int_' . $k) === '1' ? 1 : 0;
        $upd = array(
            'pol_interior' => $db->escape_string(json_encode($int)),
            'comercio' => max(0, min(2, (int)$mybb->get_input('comercio', MyBB::INPUT_INT))),
            'fronteras' => 0,
            'arancel' => max(0, min(CIUDAD_ARANCEL_MAX, (int)$mybb->get_input('arancel', MyBB::INPUT_INT))),
            'socio' => max(0, min(3, (int)$mybb->get_input('socio', MyBB::INPUT_INT))),
            'exporta' => $db->escape_string(json_encode(array_values(array_intersect(explode(',', $mybb->get_input('exporta')), array_keys(ciudad_recursos()))))),
            'pol_inmigracion' => max(0, min(3, (int)$mybb->get_input('inmigracion', MyBB::INPUT_INT))),
            'pol_emigracion' => max(0, min(2, (int)$mybb->get_input('emigracion', MyBB::INPUT_INT))),
            'pol_migracion' => $db->escape_string(json_encode(array('repatriacion' => $mybb->get_input('repatriacion') === '1' ? 1 : 0, 'incentivos' => $mybb->get_input('incentivos') === '1' ? 1 : 0))),
            'codigo_penal' => max(0, min(3, (int)$mybb->get_input('codigo', MyBB::INPUT_INT))),
            'condiciones' => max(0, min(4, (int)$mybb->get_input('condiciones', MyBB::INPUT_INT))),
        );
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', $upd, "isla_id='$isla_id'");
        $dif = array();
        foreach (ciudad_politicas_interior() as $k => $x) if ($antes['interior'][$k] !== $int[$k]) $dif[] = array($x[0], $antes['interior'][$k] ? 'Sí' : 'No', $int[$k] ? 'Sí' : 'No');
        $co = ciudad_comercio_opciones(); $cp = ciudad_codigos_penales(); $cn = ciudad_condiciones();
        if ($antes['comercio'] !== $upd['comercio']) $dif[] = array('Comercio', $co[$antes['comercio']][0], $co[$upd['comercio']][0]);
        $cx0 = ciudad_comercio_exterior($isla_id, $c); $socs = ciudad_socios_comerciales();
        if ((int)round($cx0['arancel'] * 100) !== $upd['arancel']) $dif[] = array('Arancel', round($cx0['arancel'] * 100) . '%', $upd['arancel'] . '%');
        if ($cx0['socio'] !== $upd['socio']) $dif[] = array('Socio comercial', $socs[$cx0['socio']][0], $socs[$upd['socio']][0]);
        $exp_n = json_decode(stripslashes($upd['exporta']), true);
        if ($cx0['exporta'] != $exp_n) $dif[] = array('Exportaciones', implode(', ', $cx0['exporta']) ?: '—', implode(', ', $exp_n) ?: '—');
        $oi = ciudad_inmigracion_opciones(); $oe = ciudad_emigracion_opciones();
        if ($antes['inmigracion'] !== $upd['pol_inmigracion']) $dif[] = array('Inmigración', $oi[$antes['inmigracion']][0], $oi[$upd['pol_inmigracion']][0]);
        if ($antes['emigracion'] !== $upd['pol_emigracion']) $dif[] = array('Emigración', $oe[$antes['emigracion']][0], $oe[$upd['pol_emigracion']][0]);
        $mn = json_decode($upd['pol_migracion'] === '' ? '{}' : stripslashes($upd['pol_migracion']), true);
        foreach (array('repatriacion' => 'Programa de repatriación', 'incentivos' => 'Incentivos de asentamiento') as $mk => $ml) {
            if ($antes['migracion'][$mk] !== (int)$mn[$mk]) $dif[] = array($ml, $antes['migracion'][$mk] ? 'Sí' : 'No', $mn[$mk] ? 'Sí' : 'No');
        }
        if ($antes['codigo'] !== $upd['codigo_penal']) $dif[] = array('Código penal', $cp[$antes['codigo']][0], $cp[$upd['codigo_penal']][0]);
        if ($antes['condiciones'] !== $upd['condiciones']) $dif[] = array('Condiciones penitenciarias', $cn[$antes['condiciones']][0], $cn[$upd['condiciones']][0]);
        if ($dif) {
            ciudad_log($isla_id, $uid, ($uid === $owner ? 'El gobernador' : 'El staff') . ' cambia la política: ' . implode(', ', array_map(function ($d) { return $d[0] . ' → ' . $d[2]; }, $dif)) . '.');
            isla_registro($isla_id, 'ciudad', 'Política interior, exterior y justicia', $dif);
        }
    } elseif ($action === 'presos_staff') {
        if (!$es_staff) $error('Solo staff');
        $v = max(0, (int)$mybb->get_input('presos', MyBB::INPUT_INT));
        $antes = (int)round(ciudad_penal_presos($c));
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('presos' => $v), "isla_id='$isla_id'");
        if ($v !== $antes) isla_registro($isla_id, 'ciudad', 'Presos', array(array('Presos', (string)$antes, (string)$v)));
    } elseif ($action === 'tributo_faccion' && ($uid === $owner || $es_staff)) {
        $quiere = $mybb->get_input('suspender') === '1' ? 1 : 0;
        $tf = ciudad_tributo_faccion($c, ciudad_poblacion($c, ciudad_tamano($c)));
        if ($quiere && !$tf['puede_suspender']) {
            $error($tf['suspendible'] ? 'Solo se puede suspender con la felicidad de la isla por debajo del ' . CIUDAD_TRIB_SUSPENSION . '%' : 'Este tributo no se puede suspender');
        }
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('tributo_suspendido' => $quiere), "isla_id='$isla_id'");
        if ($quiere !== (int)$c['tributo_suspendido']) {
            ciudad_log($isla_id, $uid, ($uid === $owner ? 'El gobernador' : 'El staff') . ($quiere ? ' suspende' : ' reanuda') . " el tributo a {$tf['nombre']}.");
            isla_registro($isla_id, 'ciudad', 'Tributo a la facción', array(array('Suspendido', $quiere ? 'No' : 'Sí', $quiere ? 'Sí' : 'No')));
        }
    } elseif ($action === 'regularizar' && ($uid === $owner || $es_staff)) {
        if (!ciudad_rec_activos($c)) $error('Solo en islas con gobernador');
        $n = ciudad_ilegales_regularizar($isla_id);
        if ($n < 1) $error('No hay población no censada que regularizar');
        // El gobernador no sabe la cifra exacta hasta que los censa: ahora sí aparece en el censo
        ciudad_log($isla_id, $uid, ($uid === $owner ? 'El gobernador' : 'El staff') . " regulariza a la población no censada: $n personas entran en el censo.");
        isla_registro($isla_id, 'ciudad', 'Regularización', array(array('No censados', (string)$n, '0')));
    } elseif ($action === 'ilegales_staff') {
        if (!$es_staff) $error('Solo staff');
        $v = max(0, (int)$mybb->get_input('ilegales', MyBB::INPUT_INT));
        $antes = (int)round((float)$c['ilegales']);
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('ilegales' => $v), "isla_id='$isla_id'");
        if ($v !== $antes) isla_registro($isla_id, 'ciudad', 'No censados', array(array('No censados', (string)$antes, (string)$v)));
    } elseif ($action === 'trabajo' && ($uid === $owner || $es_staff)) {
        $edad = (int)$mybb->get_input('edad', MyBB::INPUT_INT);
        $pension = (int)$mybb->get_input('pension', MyBB::INPUT_INT);
        if ($edad < CIUDAD_JUB_MIN || $edad > CIUDAD_JUB_MAX) $error('La edad de jubilación va de ' . CIUDAD_JUB_MIN . ' a ' . CIUDAD_JUB_MAX . ' años');
        if ($pension < 0 || $pension > 100000) $error('Pensión no válida');
        $pol = array();
        foreach (ciudad_politicas() as $k => $x) $pol[$k] = $mybb->get_input('pol_' . $k) === '1' ? 1 : 0;
        $antes = ciudad_trabajo_oferta($c, array('clases' => array()));
        ciudad_asegurar($isla_id);
        $db->update_query('op_ciudades', array('edad_jubilacion' => $edad, 'pension' => $pension, 'politicas' => $db->escape_string(json_encode($pol))), "isla_id='$isla_id'");
        $dif = array();
        if ($antes['edad_jubilacion'] !== $edad) $dif[] = array('Edad de jubilación', $antes['edad_jubilacion'] . ' años', "$edad años");
        if ($antes['pension'] !== $pension) $dif[] = array('Pensión por jubilado', ciudad_berries($antes['pension']), ciudad_berries($pension));
        foreach (ciudad_politicas() as $k => $x) {
            $a = !empty($antes['politicas'][$k]) ? 1 : 0;
            if ($a !== $pol[$k]) $dif[] = array($x[0], $a ? 'Sí' : 'No', $pol[$k] ? 'Sí' : 'No');
        }
        if ($dif) {
            ciudad_log($isla_id, $uid, ($uid === $owner ? 'El gobernador' : 'El staff') . ' cambia las leyes laborales: '
                . implode(', ', array_map(function ($d) { return $d[0] . ' ' . $d[2]; }, $dif)) . '.');
            isla_registro($isla_id, 'ciudad', 'Leyes laborales', $dif);
        }
    } elseif ($action === 'tributo' && ($uid === $owner || $es_staff)) {
        $niv = (int)$mybb->get_input('nivel', MyBB::INPUT_INT);
        $tr = ciudad_fel_tributos();
        if (!isset($tr[$niv])) $error('Nivel de tributo no válido');
        $antes = (int)$c['tributo'];
        if ($niv !== $antes) {
            ciudad_asegurar($isla_id);
            $db->update_query('op_ciudades', array('tributo' => $niv), "isla_id='$isla_id'");
            $quien = $uid === $owner ? 'El gobernador' : 'El staff';
            ciudad_log($isla_id, $uid, "$quien fija el tributo: {$tr[$niv][0]}.");
            isla_registro($isla_id, 'ciudad', 'Tributo', array(array('Tributo', $tr[$antes][0], $tr[$niv][0])));
            ciudad_audit($uid, "$nombre_isla ($isla_id): tributo {$tr[$antes][0]} -> {$tr[$niv][0]}");
        }
    } elseif ($es_staff) {
        // ─── Herramientas de staff ───
        if ($action === 'gobernador') {
            if ($err = ciudad_asignar_gobernador($isla, trim($mybb->get_input('quien')), $uid)) $error($err);
        } elseif ($action === 'tamano') {
            $t = (int)$mybb->get_input('tamano', MyBB::INPUT_INT);
            if ($t < 0 || $t > 5) $error('Tamaño no válido');
            $t_antes = (int)$c['tamano'];
            ciudad_asegurar($isla_id);
            $db->update_query('op_ciudades', array('tamano' => $t), "isla_id='$isla_id'");
            if ($t !== $t_antes) {
                $txt = function ($v) { return $v ? "$v/5" : 'según la ficha de la isla'; };
                ciudad_log($isla_id, $uid, 'El staff fija el tamaño de la ciudad: ' . $txt($t) . '.');
                isla_registro($isla_id, 'ciudad', 'Tamaño de la ciudad', array(array('Tamaño forzado', $txt($t_antes), $txt($t))));
            }
        } elseif ($action === 'poblacion') {
            $num = function ($campo) use ($mybb) {
                $v = str_replace(',', '.', trim($mybb->get_input($campo)));
                return $v === '' ? null : round((float)$v, 1);
            };
            $total = (int)$mybb->get_input('total', MyBB::INPUT_INT);
            if ($total < 0 || $total > 100000000) $error('Población no válida');

            $clases = array();
            foreach (ciudad_clases() as $k => $x) {
                $v = $num('pct_' . $k);
                if ($v === null || $v < 0 || $v > 100) $error('Porcentaje de ' . $x[0] . ' no válido');
                $clases[$k] = $v;
            }
            if (abs(array_sum($clases) - 100) > 0.3) $error('Las clases deben sumar 100% (ahora suman ' . array_sum($clases) . '%)');

            $af = array(); $vacios = 0;
            foreach (ciudad_afiliaciones() as $k => $x) {
                $v = $num('af_' . $k);
                if ($v === null) { $vacios++; $v = 0; }
                if ($v < 0 || $v > 100) $error('Porcentaje de ' . $x[0] . ' no válido');
                $af[$k] = $v;
            }
            $af_def = $vacios < count($af);
            if ($af_def && abs(array_sum($af) - 100) > 0.05) $error('Las afiliaciones deben sumar 100% (ahora suman ' . array_sum($af) . '%), o dejarlas todas vacías');

            $por_defecto = true;
            foreach (ciudad_clases() as $k => $x) if (abs($clases[$k] - $x[1]) > 0.001) $por_defecto = false;
            $af_json = '';
            if ($af_def) {
                $m = array();
                foreach (array_keys(ciudad_clases()) as $k) $m[$k] = $af;
                $af_json = json_encode($m);
            }

            $antes = ciudad_poblacion($c, ciudad_tamano($c));
            ciudad_asegurar($isla_id);
            $upd_pob = array(
                'pob_total'  => $total,
                'pob_clases' => $por_defecto ? '' : $db->escape_string(json_encode($clases)),
                'afiliacion' => $db->escape_string($af_json),
                'afiliacion_base' => $db->escape_string($af_json),   // nueva afiliación de partida (arraigo)
            );
            // Con pirámide dinámica, habitantes y clases solo se aplican si se pide reiniciarla
            // (si no, el total solo fija la base de la capacidad).
            $reinicia = $mybb->get_input('reiniciar') === '1';
            if ($reinicia) { $upd_pob['piramide'] = ''; $upd_pob['pob_bajas'] = 0; }
            $db->update_query('op_ciudades', $upd_pob, "isla_id='$isla_id'");
            if ($reinicia) isla_registro($isla_id, 'ciudad', 'Pirámide reiniciada', array(), 'Población rehecha con ' . ($total ?: 'la cifra estándar') . ' habitantes y el reparto de clases indicado.');
            $despues = ciudad_poblacion(ciudad_get($isla_id), ciudad_tamano($c));

            $txt_total = function ($p) { return number_format($p['total'], 0, ',', '.') . ($p['forzado'] ? ' (fijada por staff)' : ' (estándar)'); };
            $txt_clases = function ($p) { return implode(' · ', array_map(function ($k) { return $k['nombre'] . ' ' . $k['pct'] . '%'; }, $p['clases'])); };
            $txt_af = function ($p) {
                if (!$p['afiliacion']) return 'sin definir';
                $o = array();
                foreach (ciudad_afiliaciones() as $k => $x) $o[] = $x[0] . ' ' . $p['afiliacion'][$k] . '%';
                return implode(' · ', $o);
            };
            $dif = array();
            foreach (array(array('Población', $txt_total), array('Clases', $txt_clases), array('Afiliación', $txt_af)) as $d) {
                $a = $d[1]($antes); $b = $d[1]($despues);
                if ($a !== $b) $dif[] = array($d[0], $a, $b);
            }
            if ($dif) {
                ciudad_log($isla_id, $uid, 'El staff ajusta la población de la isla.');
                isla_registro($isla_id, 'ciudad', 'Población', $dif);
                ciudad_audit($uid, "$nombre_isla ($isla_id): staff ajusta población");
            }
        } elseif ($action === 'recursos_staff') {
            $pob = ciudad_poblacion($c, ciudad_tamano($c));
            if (!$pob['total']) $error('La isla no tiene población');
            if (!ciudad_rec_activos($c)) $error('Los recursos solo funcionan en islas con gobernador');
            list($st, $est) = ciudad_rec_stock_actual($isla_id, $c, $pob);
            $prod = array(); $nuevo_st = array(); $dif = array();
            foreach (ciudad_recursos() as $k => $r) {
                $pv = trim($mybb->get_input('prod_' . $k));
                $sv = trim($mybb->get_input('stock_' . $k));
                $p_val = $pv === '' ? ciudad_rec_pct_defecto($k) : round((float)str_replace(',', '.', $pv), 1);
                if ($p_val < 0 || $p_val > 500) $error("Producción de {$r[0]}: entre 0 y 500%");
                $s_val = $sv === '' ? $st[$k] : (int)$sv;
                if ($s_val < 0 || $s_val > 10000000) $error("Almacén de {$r[0]} no válido");
                $prod[$k] = $p_val;
                $nuevo_st[$k] = $s_val;
                if (abs($p_val - $est['recursos'][$k]['prod_pct']) > 0.001) $dif[] = array("Producción de {$r[0]}", $est['recursos'][$k]['prod_pct'] . '%', "$p_val%");
                if ($s_val !== $st[$k]) $dif[] = array("Almacén de {$r[0]}", (string)$st[$k], (string)$s_val);
            }
            ciudad_asegurar($isla_id);
            $db->update_query('op_ciudades', array('rec_prod' => $db->escape_string(json_encode($prod)), 'rec_stock' => $db->escape_string(json_encode($nuevo_st))), "isla_id='$isla_id'");
            if ($dif) {
                ciudad_log($isla_id, $uid, 'El staff ajusta los recursos de la isla.');
                isla_registro($isla_id, 'ciudad', 'Recursos', $dif);
            }
        } elseif ($action === 'tesoro_staff') {
            $nuevo = trim($mybb->get_input('tesoro'));
            if ($nuevo === '' || !preg_match('/^-?\d+$/', $nuevo)) $error('Indica el nuevo saldo en berries');
            $nuevo = (int)$nuevo;
            if (abs($nuevo) > 100000000000) $error('Saldo fuera de rango');
            $motivo = trim($mybb->get_input('motivo'));
            if ($motivo === '') $error('Indica un motivo');
            $antes = (int)$c['tesoro'];
            ciudad_asegurar($isla_id);
            $db->update_query('op_ciudades', array('tesoro' => $nuevo), "isla_id='$isla_id'");
            ciudad_log($isla_id, $uid, 'El staff ajusta el tesoro: ' . ciudad_berries($nuevo) . ' berries (' . mb_substr($motivo, 0, 120) . ').');
            isla_registro($isla_id, 'ciudad', 'Tesoro', array(array('Saldo', ciudad_berries($antes), ciudad_berries($nuevo))), $motivo);
            ciudad_audit($uid, "$nombre_isla ($isla_id): tesoro $antes -> $nuevo ($motivo)");
        } elseif ($action === 'rebelion_staff') {
            $v = round((float)str_replace(',', '.', $mybb->get_input('rebelion')), 1);
            if ($v < 0 || $v > 100) $error('La rebelión va de 0 a 100');
            $antes = round((float)$c['rebelion'], 1);
            ciudad_asegurar($isla_id);
            $db->update_query('op_ciudades', array('rebelion' => $v), "isla_id='$isla_id'");
            if ($v != $antes) {
                ciudad_log($isla_id, $uid, "El staff fija la rebelión en $v%.");
                isla_registro($isla_id, 'ciudad', 'Rebelión', array(array('Rebelión', "$antes%", "$v%")));
            }
        } elseif ($action === 'durabilidad_staff') {
            $e = $edificio_en($slot);
            if (!$e) $error('No hay edificio en esa parcela');
            $v = round((float)str_replace(',', '.', $mybb->get_input('durabilidad')), 1);
            if ($v < 0 || $v > 100) $error('La durabilidad va de 0 a 100');
            $db->update_query('op_ciudad_edificios', array('durabilidad' => $v), "id='" . (int)$e['id'] . "'");
            $n = isset($cat[$e['tipo']]) ? $cat[$e['tipo']][0] : $e['tipo'];
            isla_registro($isla_id, 'ciudad', 'Durabilidad', array(array($n, ciudad_durabilidad($e) . '%', "$v%")));
        } elseif ($action === 'economia_staff') {
            $cr = max(0, min(100, round((float)str_replace(',', '.', $mybb->get_input('crimen')), 1)));
            $co = max(0, min(100, round((float)str_replace(',', '.', $mybb->get_input('corrupcion')), 1)));
            $ix = max(10, min(100000, round((float)str_replace(',', '.', $mybb->get_input('indice')), 2)));
            $eco = ciudad_economia($c);
            ciudad_asegurar($isla_id);
            $db->update_query('op_ciudades', array('crimen' => $cr, 'corrupcion' => $co, 'indice_precios' => $ix), "isla_id='$isla_id'");
            $dif = array();
            if (round($eco['crimen'], 1) != $cr) $dif[] = array('Crimen organizado', round($eco['crimen'], 1) . '%', "$cr%");
            if (round($eco['corrupcion'], 1) != $co) $dif[] = array('Corrupción', round($eco['corrupcion'], 1) . '%', "$co%");
            if (round($eco['indice'], 2) != $ix) $dif[] = array('Índice de precios', (string)round($eco['indice'], 2), (string)$ix);
            if ($dif) isla_registro($isla_id, 'ciudad', 'Crimen, corrupción e inflación', $dif);
        } elseif ($action === 'brote_iniciar') {
            $clave = $mybb->get_input('clave');
            $cat_b = ciudad_brotes_catalogo();
            if (!isset($cat_b[$clave])) $error('Brote desconocido');
            if (!ciudad_rec_activos($c)) $error('Los brotes solo funcionan en islas con gobernador');
            $sev = round((float)str_replace(',', '.', $mybb->get_input('severidad')), 1);
            if ($sev < 2 || $sev > 100) $error('La intensidad va de 2 a 100');
            foreach (ciudad_brotes($isla_id) as $b) {
                if (isset($cat_b[$b['clave']]) && $cat_b[$b['clave']][1] === $cat_b[$clave][1]) $error('Ya hay un brote de ese tipo activo; ajústalo o córtalo primero');
            }
            ciudad_brote_iniciar($isla_id, $clave, $sev, 'staff');
            isla_registro($isla_id, 'ciudad', 'Brote provocado', array(array($cat_b[$clave][0], '—', "$sev%")));
        } elseif ($action === 'brote_ajustar') {
            $id = (int)$mybb->get_input('brote', MyBB::INPUT_INT);
            $b = $db->fetch_array($db->simple_select('op_ciudad_brotes', '*', "id='$id' AND isla_id='$isla_id' AND fin = 0", array('limit' => 1)));
            if (!$b) $error('Ese brote no está activo');
            $cat_b = ciudad_brotes_catalogo();
            $n = isset($cat_b[$b['clave']]) ? $cat_b[$b['clave']][0] : $b['clave'];
            $sev = round((float)str_replace(',', '.', $mybb->get_input('severidad')), 1);
            if ($sev < 0 || $sev > 100) $error('La intensidad va de 0 a 100');
            if ($sev < 2) {
                $db->update_query('op_ciudad_brotes', array('severidad' => 0, 'fin' => TIME_NOW), "id='$id'");
                ciudad_log($isla_id, $uid, "El staff da por terminado el brote de $n.");
            } else {
                $db->update_query('op_ciudad_brotes', array('severidad' => $sev), "id='$id'");
            }
            isla_registro($isla_id, 'ciudad', 'Brote ajustado', array(array($n, round((float)$b['severidad'], 1) . '%', $sev < 2 ? 'terminado' : "$sev%")));
        } elseif ($action === 'bajas_staff') {
            $v = (int)$mybb->get_input('bajas', MyBB::INPUT_INT);
            if ($v < 0) $error('Número no válido');
            $antes = (int)$c['pob_bajas'];
            ciudad_asegurar($isla_id);
            $db->update_query('op_ciudades', array('pob_bajas' => $v), "isla_id='$isla_id'");
            if ($v !== $antes) isla_registro($isla_id, 'ciudad', 'Muertos por epidemias', array(array('Muertos', (string)$antes, (string)$v)));
        } elseif ($action === 'evento_af') {
            $motivo = trim($mybb->get_input('motivo'));
            $clase  = $mybb->get_input('clase');
            $hacia  = $mybb->get_input('hacia');
            $puntos = round((float)str_replace(',', '.', $mybb->get_input('puntos')), 2);
            $sem    = (int)$mybb->get_input('semanas', MyBB::INPUT_INT);
            $afs    = ciudad_afiliaciones();
            if ($motivo === '' || mb_strlen($motivo) > 120) $error('Escribe un motivo (máx. 120 caracteres)');
            if ($clase !== 'todas' && !array_key_exists($clase, ciudad_clases())) $error('Clase no válida');
            if (!isset($afs[$hacia])) $error('Ideología no válida');
            if ($puntos == 0 || abs($puntos) > 20) $error('Los puntos por semana deben estar entre -20 y 20 (sin ser 0)');
            if ($sem < 1 || $sem > 52) $error('Las semanas deben estar entre 1 y 52');
            $db->insert_query('op_ciudad_eventos_af', array('isla_id' => $isla_id, 'motivo' => $db->escape_string($motivo), 'clase' => $db->escape_string($clase),
                'hacia' => $db->escape_string($hacia), 'puntos' => $puntos, 'semanas' => $sem, 'semanas_total' => $sem, 'uid' => $uid, 'creado' => TIME_NOW));
            $cl = $clase === 'todas' ? 'todas las clases' : ciudad_clases()[$clase][0];
            $txt = "$motivo: " . ($puntos > 0 ? '+' : '') . "$puntos/semana hacia {$afs[$hacia][0]} en $cl durante $sem semana(s)";
            ciudad_log($isla_id, $uid, "Evento de afiliación: $txt.");
            isla_registro($isla_id, 'ciudad', 'Evento de afiliación', array(), $txt);
        } elseif ($action === 'evento_af_quitar') {
            $id = (int)$mybb->get_input('evento', MyBB::INPUT_INT);
            $ev = $db->fetch_array($db->simple_select('op_ciudad_eventos_af', '*', "id='$id' AND isla_id='$isla_id'", array('limit' => 1)));
            if (!$ev) $error('Ese evento no existe');
            $db->delete_query('op_ciudad_eventos_af', "id='$id'");
            isla_registro($isla_id, 'ciudad', 'Evento de afiliación retirado', array(), $ev['motivo']);
        } elseif ($action === 'evento_fel') {
            $motivo = trim($mybb->get_input('motivo'));
            $clase  = $mybb->get_input('clase');
            $puntos = round((float)str_replace(',', '.', $mybb->get_input('puntos')), 2);
            $sem    = (int)$mybb->get_input('semanas', MyBB::INPUT_INT);
            if ($motivo === '' || mb_strlen($motivo) > 120) $error('Escribe un motivo (máx. 120 caracteres)');
            if ($clase !== 'todas' && !array_key_exists($clase, ciudad_clases())) $error('Clase no válida');
            if ($puntos == 0 || abs($puntos) > 20) $error('Los puntos por semana deben estar entre -20 y 20 (sin ser 0)');
            if ($sem < 1 || $sem > 52) $error('Las semanas deben estar entre 1 y 52');
            $db->insert_query('op_ciudad_eventos_fel', array('isla_id' => $isla_id, 'motivo' => $db->escape_string($motivo), 'clase' => $db->escape_string($clase),
                'puntos' => $puntos, 'semanas' => $sem, 'semanas_total' => $sem, 'uid' => $uid, 'creado' => TIME_NOW));
            $cl = $clase === 'todas' ? 'todas las clases' : ciudad_clases()[$clase][0];
            $txt = "$motivo: " . ($puntos > 0 ? '+' : '') . "$puntos/semana a $cl durante $sem semana(s)";
            ciudad_log($isla_id, $uid, "Evento: $txt.");
            isla_registro($isla_id, 'ciudad', 'Evento de felicidad', array(), $txt);
        } elseif ($action === 'evento_fel_quitar') {
            $id = (int)$mybb->get_input('evento', MyBB::INPUT_INT);
            $ev = $db->fetch_array($db->simple_select('op_ciudad_eventos_fel', '*', "id='$id' AND isla_id='$isla_id'", array('limit' => 1)));
            if (!$ev) $error('Ese evento no existe');
            $db->delete_query('op_ciudad_eventos_fel', "id='$id'");
            isla_registro($isla_id, 'ciudad', 'Evento de felicidad retirado', array(), $ev['motivo'] . ' (' . (float)$ev['puntos'] . '/semana, quedaban ' . (int)$ev['semanas'] . ' semanas)');
        } elseif ($action === 'mapa') {
            $m = $mybb->get_input('mapa');
            if ($m !== '' && !in_array($m, ciudad_mapas($isla_id), true)) $error('Ese mapa no existe');
            ciudad_asegurar($isla_id);
            $db->update_query('op_ciudades', array('mapa' => $db->escape_string($m)), "isla_id='$isla_id'");
            if ($m !== (string)$c['mapa']) {
                ciudad_log($isla_id, $uid, 'El staff cambia el mapa de la ciudad.');
                isla_registro($isla_id, 'ciudad', 'Mapa de la ciudad', array(array('Mapa', $c['mapa'] === '' ? '(por defecto)' : $c['mapa'], $m === '' ? '(por defecto)' : $m)));
            }
        } elseif ($action === 'staff_colocar' || $action === 'staff_grado') {
            $g = (int)$mybb->get_input('grado', MyBB::INPUT_INT);
            if ($g < 1 || $g > 5) $error('Grado no válido');
            $e = $edificio_en($slot);
            if ($action === 'staff_colocar') {
                $tipo = $mybb->get_input('tipo');
                if (!isset($cat[$tipo])) $error('Edificio desconocido');
                $max = max($slots_validos(), 0);
                if ($slot < 0 || $slot >= $max) $error('Esa parcela no existe');
                if ($e) $error('La parcela ya está ocupada');
                $db->write_query("INSERT IGNORE INTO {$p}op_ciudad_edificios (isla_id, slot, tipo, grado, creado)
                    VALUES ('$isla_id', '$slot', '" . $db->escape_string($tipo) . "', '$g', " . TIME_NOW . ")");
                if ($db->affected_rows() < 1) $error('Ya hay un ' . $cat[$tipo][0] . ' en la isla');
                ciudad_log($isla_id, $uid, "El staff coloca {$cat[$tipo][0]} (Grado $g) en la parcela " . ($slot + 1) . '.');
                isla_registro($isla_id, 'ciudad', 'Staff coloca edificio', array(array('Parcela ' . ($slot + 1), '(libre)', "{$cat[$tipo][0]} · Grado $g")));
                ciudad_audit($uid, "$nombre_isla ($isla_id): staff coloca {$cat[$tipo][0]} G$g en parcela $slot");
            } else {
                if (!$e) $error('No hay edificio en esa parcela');
                if ((int)$e['obra_grado'] > 0) $error('Ese edificio está en obras: termínala o cancélala primero');
                $n = isset($cat[$e['tipo']]) ? $cat[$e['tipo']][0] : $e['tipo'];
                $db->update_query('op_ciudad_edificios', array('grado' => $g), "id='" . (int)$e['id'] . "' AND obra_grado = 0");
                ciudad_log($isla_id, $uid, "El staff fija $n en Grado $g (antes Grado {$e['grado']}).");
                isla_registro($isla_id, 'ciudad', 'Staff fija grado', array(array($n, 'Grado ' . $e['grado'], "Grado $g")));
                ciudad_audit($uid, "$nombre_isla ($isla_id): staff fija $n G{$e['grado']} -> G$g");
            }
        } elseif ($action === 'parcela') {
            $x = round(max(2, min(98, (float)$mybb->get_input('x'))), 2);
            $y = round(max(2, min(98, (float)$mybb->get_input('y'))), 2);
            if ($slot < 0 || $slot > 20) $error('Parcela no válida');
            $ant = $db->fetch_array($db->simple_select('op_ciudad_parcelas', 'x, y', "isla_id='$isla_id' AND slot='$slot'", array('limit' => 1)));
            $db->write_query("REPLACE INTO {$p}op_ciudad_parcelas (isla_id, slot, x, y) VALUES ('$isla_id', '$slot', '$x', '$y')");
            isla_registro($isla_id, 'ciudad', 'Parcela ' . ($slot + 1) . ' movida', array(array('Posición (x, y %)',
                $ant ? ((float)$ant['x'] . ', ' . (float)$ant['y']) : '(automática)', "$x, $y")));
        } elseif ($action === 'terminar' || $action === 'cancelar' || $action === 'demoler') {
            $e = $edificio_en($slot);
            if (!$e) $error('No hay edificio en esa parcela');
            $n = isset($cat[$e['tipo']]) ? $cat[$e['tipo']][0] : $e['tipo'];
            if ($action === 'terminar') {
                if ((int)$e['obra_grado'] < 1) $error('No hay obra en curso');
                $db->write_query("UPDATE {$p}op_ciudad_edificios SET obra_fin = " . TIME_NOW . " WHERE id = '" . (int)$e['id'] . "' AND obra_grado > 0");
                ciudad_actualizar($isla_id);
                ciudad_log($isla_id, $uid, "El staff termina antes de tiempo la obra de $n (Grado {$e['obra_grado']}).");
                ciudad_audit($uid, "$nombre_isla ($isla_id): staff termina obra de $n");
                isla_registro($isla_id, 'ciudad', 'Staff termina obra', array(array($n, 'En obras → Grado ' . $e['obra_grado'] . ' (fin ' . my_date('normal', $e['obra_fin']) . ')', 'Grado ' . $e['obra_grado'])));
            } elseif ($action === 'cancelar') {
                if ((int)$e['obra_grado'] < 1) $error('No hay obra en curso');
                if ((int)$e['grado'] === 0) {
                    $db->delete_query('op_ciudad_edificios', "id='" . (int)$e['id'] . "' AND obra_grado > 0");
                } else {
                    $db->write_query("UPDATE {$p}op_ciudad_edificios SET obra_grado = 0, obra_inicio = 0, obra_fin = 0, obra_coste = 0, obra_uid = 0 WHERE id = '" . (int)$e['id'] . "' AND obra_grado > 0");
                }
                if ($db->affected_rows() > 0) {
                    ciudad_reembolsar($isla_id, $e['obra_uid'], $e['obra_coste']);
                    ciudad_log($isla_id, $uid, "Obra cancelada por el staff: $n. Se devuelven " . ciudad_berries($e['obra_coste']) . ' berries' . ((int)$e['obra_uid'] ? '.' : ' al tesoro.'));
                    ciudad_audit($uid, "$nombre_isla ($isla_id): staff cancela obra de $n, +{$e['obra_coste']} berries a {$e['obra_uid']}");
                    isla_registro($isla_id, 'ciudad', 'Staff cancela obra', array(array($n, 'En obras → Grado ' . $e['obra_grado'], (int)$e['grado'] ? 'Grado ' . $e['grado'] : '(parcela libre)')),
                        'Devueltos ' . ciudad_berries($e['obra_coste']) . ' berries ' . ((int)$e['obra_uid'] ? 'al uid ' . (int)$e['obra_uid'] : 'al tesoro de la isla') . '.');
                }
            } else {
                $db->delete_query('op_ciudad_edificios', "id='" . (int)$e['id'] . "'");
                ciudad_log($isla_id, $uid, "Edificio demolido por el staff: $n (Grado {$e['grado']}).");
                ciudad_audit($uid, "$nombre_isla ($isla_id): staff demuele $n G{$e['grado']} (sin reembolso)");
                isla_registro($isla_id, 'ciudad', 'Staff demuele edificio', array(array('Parcela ' . ($slot + 1), "$n · Grado {$e['grado']}" . ((int)$e['obra_grado'] ? ' (con obra en curso, sin reembolso)' : ''), '(libre)')));
            }
        } else {
            $error('Acción desconocida');
        }
    } else {
        $error('Acción desconocida');
    }
    // Última decisión de gobierno del propio gobernador (dato informativo)
    if ($uid && $uid === $owner && in_array($action, array('ambiente', 'cancelar', 'construir', 'cultura', 'defensa', 'demoler', 'depositar', 'economia_pol',
            'gobierno', 'importar', 'local_precio', 'mejorar', 'negocio_impuesto', 'presupuesto', 'regularizar', 'reparar', 'sanidad', 'trabajo',
            'tributo', 'tributo_faccion', 'vivienda'), true)) {
        $db->update_query('op_ciudades', array('ultima_gestion' => TIME_NOW), "isla_id='$isla_id'");
    }
    ciudad_cache_limpiar();           // la acción ha podido cambiar edificios, brotes o la ciudad
    ciudad_brotes($isla_id, true);
    $responder(array('ok' => 1, 'estado' => ciudad_estado($isla, $uid)));
}

// ─── Páginas ─────────────────────────────────────────────────────────────────
banda_plantillas(array('op_ciudad'));
$post_code = generate_post_check();

function ciudad_css($acento, $profundo, $fondo)
{
    return "<style>
.cdd { --acento: $acento; --profundo: $profundo; color: #f3e9d8; font-family: InterRegular, sans-serif; }
.cdd a { color: var(--acento); }
.cdd-hero { position: relative; display: flex; gap: 18px; align-items: center; padding: 22px 26px; border-radius: 10px 10px 0 0;
  background: linear-gradient(90deg, rgba(10,14,22,.94), rgba(10,14,22,.72)), url('$fondo') center/cover; border-bottom: 3px solid var(--acento); }
.cdd-hero-icono { font-size: 54px; filter: drop-shadow(0 3px 6px #000); }
.cdd-hero-sub { font-size: 12px; letter-spacing: 3px; color: var(--acento); font-weight: bold; }
.cdd-hero-nombre { font-family: moonGetHeavy, sans-serif; font-size: 34px; color: #fff; text-shadow: 2px 2px 4px #000; line-height: 1.1; }
.cdd-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.cdd-chip { background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.18); border-radius: 12px; padding: 3px 10px; font-size: 12px; }
.cdd-chip b { color: var(--acento); }
.cdd-cuerpo { background: #141a24; padding: 18px; border-radius: 0 0 10px 10px; }
.cdd-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; }   /* mapa a todo el ancho; el panel, debajo */
@media (max-width: 1000px) { .cdd-grid { grid-template-columns: 1fr; } }
.cdd-mapa { position: relative; border-radius: 10px; overflow: hidden; border: 2px solid #2c3646; background: #0d3b66; user-select: none; }
.cdd-mapa img.cdd-fondo { display: block; width: 100%; height: auto; }
.cdd-mapa .cdd-isla-svg { display: block; width: 100%; height: auto; }
.cdd-mapa.editando { outline: 3px dashed var(--acento); outline-offset: -3px; cursor: crosshair; }
.cdd-parcela { position: absolute; transform: translate(-50%, -50%); width: 76px; height: 76px; border-radius: 50%; cursor: pointer;
  display: flex; align-items: center; justify-content: center; font-size: 30px; transition: transform .15s, box-shadow .15s; }
.cdd-parcela:hover, .cdd-parcela.sel { transform: translate(-50%, -50%) scale(1.12); z-index: 5; }
.cdd-parcela.vacia { border: 2px dashed rgba(255,255,255,.75); background: rgba(10,14,22,.45); color: rgba(255,255,255,.85); font-size: 26px; }
.cdd-parcela.vacia.libre:hover { background: rgba(10,14,22,.7); border-color: var(--acento); color: var(--acento); }
.cdd-parcela.hecho { background: radial-gradient(circle at 35% 30%, #fff7e6, #e6cfa3 60%, #b08d57); border: 3px solid var(--profundo); box-shadow: 0 4px 10px rgba(0,0,0,.6); }
.cdd-parcela.obra { background: repeating-linear-gradient(45deg, #f5c542 0 8px, #2b2b2b 8px 16px); border: 3px solid #f5c542; box-shadow: 0 0 0 3px rgba(0,0,0,.4), 0 4px 10px rgba(0,0,0,.6); }
.cdd-parcela.obra .cdd-ico { background: rgba(255,255,255,.92); border-radius: 50%; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center; font-size: 24px; }
.cdd-parcela.sel { box-shadow: 0 0 0 4px var(--acento), 0 4px 12px rgba(0,0,0,.7); }
.cdd-pips { position: absolute; bottom: -9px; left: 50%; transform: translateX(-50%); display: flex; gap: 2px; background: #141a24; padding: 2px 4px; border-radius: 8px; border: 1px solid var(--profundo); }
.cdd-pips i { width: 7px; height: 7px; border-radius: 50%; background: #3a4352; display: block; }
.cdd-pips i.on { background: var(--acento); }
.cdd-reloj { position: absolute; top: -12px; left: 50%; transform: translateX(-50%); background: #f5c542; color: #1b1b1b; font: bold 11px InterRegular, sans-serif;
  padding: 1px 6px; border-radius: 8px; white-space: nowrap; box-shadow: 0 2px 4px rgba(0,0,0,.5); }
.cdd-num { position: absolute; top: -6px; left: -6px; width: 20px; height: 20px; border-radius: 50%; background: #141a24; border: 1px solid rgba(255,255,255,.4);
  font: bold 11px InterRegular, sans-serif; color: #fff; display: flex; align-items: center; justify-content: center; }
.cdd-durbar { position: absolute; bottom: -18px; left: 10px; right: 10px; height: 4px; background: #2c3646; border-radius: 2px; overflow: hidden; }
.cdd-durbar i { display: block; height: 100%; }
.cdd-parcela.ruinas { filter: grayscale(1) brightness(.75); }
.cdd-rebmeter { position: relative; height: 16px; border-radius: 8px; background: linear-gradient(90deg, #2e7d32 0%, #c0ca33 25%, #ffa726 37%, #e53935 50%, #4a0d0d 100%); }
.cdd-rebmeter .marca { position: absolute; top: -4px; bottom: -4px; width: 2px; background: #fff; opacity: .7; }
.cdd-rebmeter .aguja { position: absolute; top: -6px; width: 4px; height: 28px; margin-left: -2px; background: #fff; border-radius: 2px; box-shadow: 0 0 0 2px #000; }
.cdd-rebmeter .prev { position: absolute; top: -6px; width: 4px; height: 28px; margin-left: -2px; background: rgba(255,255,255,.35); border-radius: 2px; }
.cdd-parcela.hecho { font-size: 36px; }
/* ─── Tiendas ─── */
.tnd-hero { display: flex; gap: 18px; align-items: center; flex-wrap: wrap; padding: 18px 20px; border-radius: 14px; border: 1px solid #6d4c41;
  background: radial-gradient(circle at 15% 20%, rgba(255,213,79,.18), transparent 55%), linear-gradient(135deg, #3e2723 0%, #1b2230 70%); box-shadow: 0 8px 24px rgba(0,0,0,.4); }
.tnd-hero h3 { margin: 0; font-family: moonGetHeavy, sans-serif; font-size: 28px; color: #ffd54f; letter-spacing: 1px; text-shadow: 2px 2px 0 #000; }
.tnd-hero .sub { font-size: 12px; color: #d7ccc8; letter-spacing: 2px; }
.tnd-stat { background: rgba(0,0,0,.35); border: 1px solid rgba(255,213,79,.35); border-radius: 12px; padding: 8px 14px; text-align: center; font-size: 11px; color: #d7ccc8; }
.tnd-stat b { display: block; font-size: 22px; color: #ffd54f; font-family: moonGetHeavy, sans-serif; }
.tnd-huecos { display: flex; flex-wrap: wrap; gap: 3px; margin-top: 6px; max-width: 220px; }
.tnd-huecos i { width: 14px; height: 14px; border-radius: 3px; background: #2c3646; box-shadow: inset 0 -2px 0 rgba(0,0,0,.4); }
.tnd-huecos i.on { background: #ffd54f; }
.tnd-sevende { margin-top: 14px; display: flex; gap: 16px; align-items: center; flex-wrap: wrap; padding: 14px 16px; border-radius: 12px; background: #f4e9d4; color: #3e2723;
  border: 3px dashed #8d6e63; box-shadow: 0 6px 16px rgba(0,0,0,.35); }
.tnd-sevende .cartel { font-family: moonGetHeavy, sans-serif; font-size: 26px; color: #b71c1c; transform: rotate(-4deg); border: 3px solid #b71c1c; padding: 2px 12px; border-radius: 6px; background: #fff8ec; }
.tnd-aviso { margin-top: 14px; padding: 10px 14px; border-radius: 10px; background: rgba(255,213,79,.08); border: 1px solid rgba(255,213,79,.35); color: #ffe082; font-size: 13px; }
.tnd-calle { margin-top: 18px; border-radius: 14px; overflow: hidden; border: 1px solid #3a4352;
  background: linear-gradient(180deg, #1b2230 0%, #141a24 100%); box-shadow: 0 6px 18px rgba(0,0,0,.35); }
.tnd-calle-cab { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; padding: 10px 16px;
  background: linear-gradient(90deg, rgba(255,213,79,.14), transparent); border-bottom: 2px dashed #3a4352; }
.tnd-calle-cab .nombre { font-family: moonGetHeavy, sans-serif; font-size: 19px; color: #fff; letter-spacing: .5px; }
.tnd-dueno { display: inline-flex; gap: 8px; align-items: center; font-size: 12px; color: #aeb7c4; }
.tnd-dueno img { width: 30px; height: 30px; border-radius: 50%; object-fit: cover; border: 2px solid #ffd54f; }
.tnd-escaparates { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 16px; padding: 16px; }
.tnd-tienda { position: relative; background: #f4e9d4; color: #2a1d10; border-radius: 10px; overflow: hidden; box-shadow: 0 8px 18px rgba(0,0,0,.5); transition: transform .15s, box-shadow .15s; display: flex; flex-direction: column; }
.tnd-tienda:hover { transform: translateY(-4px); box-shadow: 0 12px 24px rgba(0,0,0,.6); }
.tnd-tienda.abierta { outline: 3px solid #ffd54f; }
.tnd-toldo { height: 30px; background: repeating-linear-gradient(90deg, var(--c) 0 20px, #fff8ec 20px 40px); position: relative; box-shadow: inset 0 -3px 0 rgba(0,0,0,.15); }
.tnd-toldo:after { content: ''; position: absolute; left: 0; right: 0; bottom: -9px; height: 9px;
  background: radial-gradient(circle at 10px 0, var(--c) 9px, transparent 10px) 0 0 / 40px 9px repeat-x, radial-gradient(circle at 30px 0, #fff8ec 9px, transparent 10px) 0 0 / 40px 9px repeat-x; }
.tnd-cartel { margin: 18px 12px 0; padding: 6px 8px; text-align: center; font-family: moonGetHeavy, sans-serif; font-size: 17px; line-height: 1.15; color: #3e2723;
  background: #fff8ec; border: 2px solid #8d6e63; border-radius: 6px; box-shadow: 0 3px 0 #6d4c41; }
.tnd-icono { width: 62px; height: 62px; margin: 10px auto 0; border-radius: 50%; background: var(--c); display: flex; align-items: center; justify-content: center; font-size: 32px;
  box-shadow: inset 0 -5px 0 rgba(0,0,0,.2), 0 3px 8px rgba(0,0,0,.25); border: 3px solid #fff8ec; }
.tnd-tipo { text-align: center; font-size: 10px; letter-spacing: 2px; color: #7a6248; margin-top: 6px; text-transform: uppercase; font-weight: bold; }
.tnd-desc { font-size: 12px; padding: 6px 12px 0; color: #4e3b26; white-space: pre-line; max-height: 62px; overflow: hidden; text-align: center; flex: 1; }
.tnd-pie { display: flex; justify-content: space-between; align-items: center; gap: 6px; padding: 8px 10px; margin-top: 8px; border-top: 1px dashed rgba(90,60,20,.35); font-size: 11px; color: #7a6248; }
.tnd-cerrado { filter: grayscale(.8); }
.tnd-cerrado:before { content: 'CERRADO'; position: absolute; top: 60px; left: -34px; transform: rotate(-30deg); background: #8e2a2a; color: #fff; padding: 3px 44px; font-weight: bold; z-index: 2; font-size: 12px; letter-spacing: 2px; }
.tnd-btn { border: 0; border-radius: 16px; padding: 5px 12px; background: #3e2723; color: #ffd54f; font-weight: bold; cursor: pointer; font-size: 12px; }
.tnd-btn:hover { filter: brightness(1.25); }
.tnd-btn.peligro { background: #8e2a2a; color: #fff; }
.tnd-btn.claro { background: #ffd54f; color: #3e2723; }
.tnd-vitrina { margin: 0 16px 16px; border-radius: 12px; padding: 14px; background: linear-gradient(180deg, #0f141c, #141a24); border: 2px solid #ffd54f; box-shadow: inset 0 0 30px rgba(0,0,0,.6); }
.tnd-vitrina h5 { margin: 4px 0 8px; font-family: moonGetHeavy, sans-serif; font-size: 16px; color: #ffd54f; letter-spacing: 1px; }
.tnd-vitrina h5.compra { color: #4fc3f7; }
.tnd-productos { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; }
.tnd-producto { position: relative; background: #1b2230; border: 1px solid #2c3646; border-radius: 12px; padding: 10px 8px; text-align: center; transition: border-color .15s; }
.tnd-producto:hover { border-color: #ffd54f; }
.tnd-producto .img { width: 70px; height: 70px; margin: 0 auto; display: flex; align-items: center; justify-content: center; border-radius: 10px;
  background: radial-gradient(circle, #2c3646 0%, #0f141c 75%); font-size: 34px; }
.tnd-producto .img img { max-width: 64px; max-height: 64px; object-fit: contain; }
.tnd-producto .nom { font-size: 12px; font-weight: bold; color: #fff; margin-top: 6px; min-height: 30px; }
.tnd-cant { position: absolute; top: 6px; right: 6px; background: rgba(0,0,0,.7); color: #fff; border-radius: 10px; padding: 0 7px; font-size: 11px; }
.tnd-precio { display: inline-block; background: #ffd54f; color: #3e2723; font-weight: bold; border-radius: 12px; padding: 2px 10px; margin-top: 4px; font-size: 13px; }
.tnd-precio.compra { background: #4fc3f7; color: #01223a; }
.tnd-accion { display: flex; gap: 4px; justify-content: center; align-items: center; margin-top: 6px; }
.tnd-accion input { width: 48px; padding: 3px 4px; border-radius: 6px; border: 1px solid #39465a; background: #0f141c; color: #fff; }
.tnd-form { margin-top: 12px; padding: 10px 12px; border-radius: 10px; background: rgba(255,255,255,.04); border: 1px dashed #3a4352; font-size: 12px; }
.tnd-form b { color: #ffd54f; }
.tnd-nuevo { border: 2px dashed #8d6e63; background: rgba(244,233,212,.06); border-radius: 10px; padding: 12px; display: flex; flex-direction: column; gap: 6px; font-size: 12px; }
.tnd-nuevo .t { font-family: moonGetHeavy, sans-serif; color: #ffd54f; font-size: 15px; }
.cdd-leyenda { display: flex; flex-wrap: wrap; gap: 14px; font-size: 12px; color: #aeb7c4; margin-top: 8px; }
.cdd-panel { background: #f4e9d4; color: #2a1d10; border-radius: 10px; padding: 16px; box-shadow: inset 0 0 30px rgba(120,80,30,.25); align-self: start; }
.cdd-panel h3 { margin: 0 0 6px; font-family: moonGetHeavy, sans-serif; color: var(--profundo); font-size: 20px; }
.cdd-panel .cdd-desc { font-size: 13px; line-height: 1.45; margin-bottom: 10px; }
.cdd-panel .cdd-dato { font-size: 13px; margin: 4px 0; }
.cdd-gobernador { display: flex; gap: 10px; align-items: center; margin-bottom: 12px; padding-bottom: 12px; border-bottom: 1px solid rgba(90,60,20,.25); }
.cdd-gobernador img { width: 52px; height: 52px; border-radius: 50%; object-fit: cover; border: 2px solid var(--profundo); }
.cdd-grados { width: 100%; border-collapse: collapse; font-size: 12px; margin: 8px 0; }
.cdd-grados td { padding: 5px 4px; border-top: 1px solid rgba(90,60,20,.2); vertical-align: top; }
.cdd-grados tr.actual td { background: rgba(0,0,0,.07); font-weight: bold; }
.cdd-grados tr.hecho td { color: #6d5a43; }
.cdd-grados .g { white-space: nowrap; color: var(--profundo); font-weight: bold; }
.cdd-grados .c { white-space: nowrap; text-align: right; }
.cdd-btn { display: inline-block; border: 0; border-radius: 6px; padding: 8px 14px; font: bold 13px InterRegular, sans-serif; color: #fff; background: var(--profundo); cursor: pointer; margin: 3px 3px 3px 0; }
.cdd-btn:hover { filter: brightness(1.15); }
.cdd-btn[disabled] { opacity: .45; cursor: not-allowed; filter: none; }
.cdd-btn.sec { background: #5d4f3c; }
.cdd-btn.peligro { background: #8e2a2a; }
.cdd-lista-edif { display: flex; flex-direction: column; gap: 6px; max-height: 520px; overflow: auto; }
.cdd-opcion { display: flex; gap: 10px; align-items: center; padding: 8px; border-radius: 8px; background: rgba(255,255,255,.55); border: 1px solid rgba(90,60,20,.2); cursor: pointer; }
.cdd-opcion:hover { border-color: var(--profundo); background: #fff; }
.cdd-opcion.no { opacity: .5; cursor: not-allowed; }
.cdd-opcion .i { font-size: 26px; }
.cdd-opcion .t { font-weight: bold; color: var(--profundo); font-size: 13px; }
.cdd-opcion .s { font-size: 11px; color: #5d4f3c; }
.cdd-grupo { font-size: 11px; letter-spacing: 2px; font-weight: bold; color: #7a6248; margin: 8px 0 2px; }
.cdd-barra { height: 10px; border-radius: 5px; background: rgba(0,0,0,.15); overflow: hidden; margin: 6px 0; }
.cdd-barra i { display: block; height: 100%; background: linear-gradient(90deg, #f5c542, #e09a1a); }
.cdd-bloque { margin-top: 16px; background: #1b2230; border: 1px solid #2c3646; border-radius: 10px; padding: 14px 16px; }
.cdd-bloque h4 { margin: 0 0 10px; color: var(--acento); font-size: 14px; letter-spacing: 2px; }
.cdd-log { list-style: none; margin: 0; padding: 0; font-size: 13px; }
.cdd-log li { padding: 5px 0; border-bottom: 1px solid #262f3d; }
.cdd-log li span { color: #8592a3; font-size: 11px; margin-right: 6px; }
.cdd-staff label { font-size: 12px; color: #aeb7c4; display: block; margin: 8px 0 3px; }
.cdd-input { background: #0f141c; color: #fff; border: 1px solid #39465a; border-radius: 5px; padding: 6px 8px; font-size: 13px; }
.cdd-aviso { background: rgba(245,197,66,.12); border: 1px solid rgba(245,197,66,.4); color: #f5d98a; padding: 10px 12px; border-radius: 8px; font-size: 13px; margin-bottom: 12px; }
.cdd-tabla { width: 100%; border-collapse: collapse; font-size: 14px; }
.cdd-tabla th { text-align: left; color: var(--acento); font-size: 12px; letter-spacing: 1px; padding: 8px; border-bottom: 2px solid #2c3646; }
.cdd-tabla td { padding: 10px 8px; border-bottom: 1px solid #262f3d; }
.cdd-tabla tr:hover td { background: #1b2230; }
.cdd-mini { display: inline-block; font-size: 18px; margin-right: 2px; }
.cdd-modal-fondo { position: fixed; inset: 0; background: rgba(0,0,0,.7); z-index: 9999; display: flex; align-items: flex-start; justify-content: center; overflow: auto; padding: 40px 10px; }
.cdd-modal { --profundo: #5d3a00; --acento: #ffb74d; width: 640px; max-width: 100%; background: #f4e9d4; color: #2a1d10; border-radius: 10px; padding: 20px; box-shadow: 0 10px 40px rgba(0,0,0,.6); font-family: InterRegular, sans-serif; }
.cdd-modal h3 { margin: 0 0 4px; font-family: moonGetHeavy, sans-serif; color: var(--profundo, #5d3a00); font-size: 24px; }
.cdd-modal label { display: block; font-size: 12px; font-weight: bold; color: #5d4f3c; margin: 10px 0 3px; }
.cdd-modal textarea, .cdd-modal input, .cdd-modal select { width: 100%; box-sizing: border-box; background: #fffaf0; color: #2a1d10; border: 1px solid #c9b08a; border-radius: 5px; padding: 7px 8px; font: 13px InterRegular, sans-serif; }
.cdd-modal textarea { min-height: 60px; resize: vertical; }
.cdd-modal .sep { margin-top: 16px; padding-top: 10px; border-top: 1px solid rgba(90,60,20,.25); font-size: 11px; letter-spacing: 2px; color: #7a6248; font-weight: bold; }
.cdd-alta-item { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 6px 8px; border-bottom: 1px solid #262f3d; font-size: 13px; }
</style>";
}

// ─── Registro ────────────────────────────────────────────────────────────────
if ($isla_id <= 0) {
    $pal = banda_paleta('Civil');
    $ciudad_css = ciudad_css('#ffb74d', '#5d3a00', $pal[2]);
    require_once MYBB_ROOT . 'inc/plugins/lib/ciudades_consola.php';
    $consola = ciudad_consola_puede($uid);

    $filas = array();
    $q = $db->query("SELECT f.fid, f.name, c.owner_uid, c.tamano AS t_forzado, c.pob_total,
            (SELECT COUNT(*) FROM " . TABLE_PREFIX . "op_ciudad_edificios e WHERE e.isla_id = f.fid) AS n_edif,
            (SELECT COUNT(*) FROM " . TABLE_PREFIX . "op_ciudad_edificios e WHERE e.isla_id = f.fid AND e.obra_grado > 0) AS n_obras
        FROM " . TABLE_PREFIX . "forums f
        LEFT JOIN " . TABLE_PREFIX . "op_ciudades c ON c.isla_id = f.fid
        WHERE f.isla_rol = 1 AND f.active = 1
        ORDER BY (c.owner_uid > 0) DESC, f.name ASC");
    $cat = ciudad_catalogo();
    $iconos = array();
    $qe = $db->simple_select('op_ciudad_edificios', 'isla_id, tipo, GREATEST(grado, obra_grado) AS g');
    while ($r = $db->fetch_array($qe)) {
        if (isset($cat[$r['tipo']])) $iconos[(int)$r['isla_id']][] = "<span class='cdd-mini' title='" . banda_h($cat[$r['tipo']][0] . ' · G' . $r['g']) . "'>" . $cat[$r['tipo']][2] . "</span>";
    }
    $total = 0;
    $tabla = '';
    while ($r = $db->fetch_array($q)) {
        $gob = (int)$r['owner_uid'];
        if (!$gob && !$consola) continue;
        $total++;
        $t = (int)$r['t_forzado'] >= 1 ? (int)$r['t_forzado'] : ciudad_tamano_ficha($r['fid']);
        $gob_html = '<span style="color:#7d8796;">Sin gobernador</span>';
        if ($gob) {
            $f = banda_ficha_principal($gob);
            $gob_html = "<a href='/op/personaje.php?uid=$gob'>" . banda_h($f && $f['nombre'] !== '' ? $f['nombre'] : ('#' . $gob)) . "</a> <span style='color:#8592a3;font-size:12px;'>" . banda_h(banda_faccion_label($f ? $f['faccion'] : '')) . "</span>";
        }
        $parc = ciudad_parcelas_por_tamano($t);
        $tabla .= "<tr><td><a href='/op/ciudad.php?isla_id=" . (int)$r['fid'] . "'><b>" . banda_h($r['name']) . "</b></a></td>"
            . "<td>$gob_html</td>"
            . "<td>" . ($t ? "$t/5" : '<span style="color:#7d8796;">?</span>') . "</td>"
            . "<td>" . ((int)$r['pob_total'] > 0 || $t ? ciudad_berries((int)$r['pob_total'] > 0 ? (int)$r['pob_total'] : ciudad_poblacion_estandar($t)) : '<span style="color:#7d8796;">?</span>') . "</td>"
            . "<td>" . (int)$r['n_edif'] . " / $parc" . ((int)$r['n_obras'] ? " <span style='color:#f5c542;'>· en obras</span>" : '') . "</td>"
            . "<td>" . (isset($iconos[(int)$r['fid']]) ? implode('', $iconos[(int)$r['fid']]) : '') . "</td>"
            . ($consola ? "<td style='text-align:right;'><button type='button' class='cdd-btn sec' data-editar-isla='" . (int)$r['fid'] . "'>&#9998; Editar</button></td>" : '')
            . "</tr>";
    }
    if ($tabla === '') $tabla = "<tr><td colspan='7' style='color:#8592a3;padding:20px;text-align:center;'>Todavía no hay ninguna isla gobernada.</td></tr>";

    $ciudad_html = "<div class='cdd'>
      <div class='cdd-hero'><div class='cdd-hero-icono'>🏝️</div><div>
        <div class='cdd-hero-sub'>TERRITORIOS CONQUISTADOS</div>
        <div class='cdd-hero-nombre'>CIUDADES DE LAS ISLAS</div>
        <div class='cdd-chips'><span class='cdd-chip'><b>$total</b> " . ($es_staff ? 'islas' : 'ciudades') . "</span>
          <span class='cdd-chip'><a href='/showthread.php?tid=3752'>Guía de Conquistas y Edificios</a></span>"
          . ($uid === 850 ? "<span class='cdd-chip'><a href='/op/staff/ciudad_simulador.php'>🧪 Simulador de islas</a></span>" : '')   // solo para la uid 850
          . "</div>
      </div></div>
      <div class='cdd-cuerpo'>"
        . ($consola ? "<div class='cdd-aviso'>Ves todas las islas de rol, también las que no tienen gobernador. Pulsa <b>Editar</b> para cambiar los datos de su ficha"
            . ($es_staff ? ', su gobernador y el tamaño de su ciudad' : '') . ".</div>" : '')
        . ($es_staff ? "<div class='cdd-bloque' style='margin:0 0 14px;'><h4>AÑADIR UNA ISLA</h4>"
            . "<div style='font-size:13px;color:#aeb7c4;margin-bottom:8px;'>Busca un subforo que todavía no esté marcado como isla de rol (por nombre o número de foro) y dalo de alta.</div>"
            . "<input class='cdd-input' id='cdd-alta-q' placeholder='Nombre o fid del foro...' style='width:280px;' autocomplete='off' />"
            . "<div id='cdd-alta-res' style='margin-top:8px;'></div></div>" : '')
        . "<table class='cdd-tabla'><tr><th>ISLA</th><th>GOBERNADOR</th><th>TAMAÑO</th><th>HABITANTES</th><th>PARCELAS</th><th>EDIFICIOS</th>" . ($consola ? '<th></th>' : '') . "</tr>$tabla</table>
      </div></div>";
    if ($consola) {
        $consola_json = json_encode(array(
            'post_code' => $post_code, 'es_staff' => $es_staff,
            'campos' => array_map(function ($c) { return $c[0]; }, ciudad_consola_campos()),
            'islas' => ciudad_consola_datos(),
        ), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
        $ciudad_html .= "<script type='application/json' id='cdd-consola-datos'>$consola_json</script>";
    }
    $ciudad_titulo = 'Ciudades de las islas';
    $ciudad_js = '';
    if ($consola) {
        $v = @filemtime(MYBB_ROOT . 'jscripts/ciudad_consola.js');
        $ciudad_js = "<script src='/jscripts/ciudad_consola.js?v=" . (int)$v . "'></script>";
    }
    eval("\$page = \"" . $templates->get("op_ciudad") . "\";");
    output_page($page);
    exit;
}

// ─── Ciudad ──────────────────────────────────────────────────────────────────
$isla = ciudad_isla($isla_id);
if (!$isla) error('Esa isla no existe o no es una isla de rol.');

$ciudad_t1 = microtime(true); $ciudad_q1 = $db->query_count;
$estado = ciudad_estado($isla, $uid);
// Medición (comentario HTML invisible): esquema y cálculo del estado
$ciudad_perf = sprintf('<!-- ciudad: esquema %.0f ms / %d consultas · estado %.0f ms / %d consultas -->',
    ($ciudad_t_schema - $ciudad_t0) * 1000, $ciudad_q_schema - $ciudad_q0, (microtime(true) - $ciudad_t1) * 1000, $db->query_count - $ciudad_q1);
$faccion_gob = '';
if ($estado['gobernador']) {
    $fg = banda_ficha_principal($estado['gobernador']['uid']);
    $faccion_gob = $fg ? $fg['faccion'] : '';
}
$pal = banda_paleta($faccion_gob);
$ciudad_css = ciudad_css($pal[0], $pal[1], $pal[2]);
$ciudad_titulo = 'Ciudad de ' . banda_h($isla['name']);

$json = json_encode(array('estado' => $estado, 'post_code' => $post_code), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$ciudad_html = "<div class='cdd' id='cdd'><div class='cdd-hero'><div class='cdd-hero-icono'>🏝️</div><div style='flex:1;'>
    <div class='cdd-hero-sub'>CIUDAD</div><div class='cdd-hero-nombre'>" . banda_h($isla['name']) . "</div>
    <div class='cdd-chips' id='cdd-chips'></div></div>
    <div><a class='cdd-btn sec' href='/op/isla.php?isla_id=$isla_id'>Ficha de la isla</a> <a class='cdd-btn sec' href='/op/ciudad.php'>Todas las ciudades</a></div></div>
  <div class='cdd-cuerpo'><div id='cdd-app'>Cargando la ciudad...</div></div></div>
  <script type='application/json' id='cdd-datos'>$json</script>";
$v = @filemtime(MYBB_ROOT . 'jscripts/ciudad.js');
$ciudad_js = "<script src='/jscripts/ciudad.js?v=" . (int)$v . "'></script>" . ($es_staff ? $ciudad_perf : '');   // medición solo para el staff

eval("\$page = \"" . $templates->get("op_ciudad") . "\";");
output_page($page);
