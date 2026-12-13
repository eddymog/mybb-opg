<?php
/**
 * Tarea programada (registrada por inc/plugins/op_tasks.php): resuelve en
 * segundo plano rango, fama y nivel de los personajes, y la felicidad semanal
 * de las ciudades (inc/plugins/lib/ciudades.php, ciudad_tick_semanal).
 *
 * NO resuelve entrenamientos (experiencia, oficios ni tecnicas): esos los
 * reclama el jugador a mano en entrenamiento.php, oficios.php y
 * entrenamiento_tecnicas.php. Antes esta tarea los cerraba sola al vencer el
 * tiempo; se quito a proposito.
 */

function task_op_worldtick($task)
{
    global $db;

    require_once MYBB_ROOT . 'op/functions/op_functions.php';
    require_once MYBB_ROOT . 'inc/plugins/op_facciones.php';
    require_once MYBB_ROOT . 'inc/plugins/op_ficha.php';
    require_once MYBB_ROOT . 'inc/plugins/op_fama.php';
    require_once MYBB_ROOT . 'inc/plugins/op_niveles.php';

    $now = time();
    $total = 0;

    $total += op_worldtick_resolver_rango($db, $now);
    $total += op_worldtick_resolver_fama($db, $now);
    $total += op_worldtick_resolver_nivel($db, $now);
    $total += op_worldtick_resolver_nivel_bajada($db, $now);

    // Ciudades: actualización semanal de la felicidad (lunes 00:00, hora de España).
    $ciudades = 0;
    try {
        require_once MYBB_ROOT . 'inc/plugins/lib/ciudades.php';
        $ciudades = ciudad_tick_semanal($now);
    } catch (Throwable $e) {
        error_log('[op_worldtick] ciudades: ' . $e->getMessage());
    }

    add_task_log($task, "op_worldtick: $total cola(s) resuelta(s), $ciudades ciudad(es) con cambios de felicidad.");
}

/**
 * Reputación de un personaje con los mismos modificadores de virtud/defecto
 * que op/personaje.php: V017 (virtud) la sube un 10%, D013 (defecto) la baja
 * un 10% (mutuamente excluyentes, V017 gana si un personaje tuviera los dos).
 * Devuelve [reputacion, reputacion_positiva, reputacion_negativa] ya con el
 * modificador aplicado a los 3 valores, igual que hace la página.
 */
function op_worldtick_reputacion_modificada($db, $uid, $reputacion_raw, $reputacion_positiva_raw = 0, $reputacion_negativa_raw = 0)
{
    $factor = 1;
    $tiene_v017 = $db->fetch_field($db->simple_select('op_virtudes_usuarios', 'virtud_id', "uid='".(int)$uid."' AND virtud_id='V017'", array('limit' => 1)), 'virtud_id');
    if ($tiene_v017) {
        $factor = 1.10;
    } else {
        $tiene_d013 = $db->fetch_field($db->simple_select('op_virtudes_usuarios', 'virtud_id', "uid='".(int)$uid."' AND virtud_id='D013'", array('limit' => 1)), 'virtud_id');
        if ($tiene_d013) {
            $factor = 0.9;
        }
    }

    return array(
        intval($reputacion_raw) * $factor,
        intval($reputacion_positiva_raw) * $factor,
        intval($reputacion_negativa_raw) * $factor,
    );
}

/**
 * Ascenso automático de rango — genérico para CUALQUIER facción/rango dado
 * de alta desde Admin CP → Configuración del foro → OPG Facciones, no solo
 * las 3 que tenían la escala hardcodeada antes (Marina/CipherPol/
 * Revolucionario). La lógica real vive en op_facciones_resolver_ascenso()
 * (inc/plugins/op_facciones.php), compartida con op/personaje.php, para que
 * ambos caminos apliquen siempre el mismo umbral configurado en el panel.
 * Solo sube un escalón por pasada (si la reputación diera para varios
 * saltos, se resuelve uno cada 5 minutos, no todos de golpe).
 */
function op_worldtick_resolver_rango($db, $now)
{
    $resueltos = 0;
    $query = $db->query("
        SELECT f.fid, f.faccion, f.rango, f.nivel, f.reputacion
        FROM mybb_op_fichas f
        INNER JOIN mybb_op_facciones_rangos r ON r.faccion = f.faccion AND r.valor = f.rango
    ");
    while ($ficha = $db->fetch_array($query)) {
        $uid = intval($ficha['fid']);
        $faccion = $ficha['faccion'];
        $rango_actual = $ficha['rango'];
        $nivel = intval($ficha['nivel']);

        list($reputacion) = op_worldtick_reputacion_modificada($db, $uid, $ficha['reputacion']);

        $rango_nuevo = op_facciones_resolver_ascenso($faccion, $rango_actual, $nivel, $reputacion);

        if ($rango_nuevo !== $rango_actual) {
            $db->query("UPDATE mybb_op_fichas SET rango='".$db->escape_string($rango_nuevo)."' WHERE fid='$uid'");
            $resueltos++;
        }
    }
    return $resueltos;
}

/**
 * Recálculo de fama por reputación — misma tabla que op/personaje.php,
 * compartida vía op_fama_tabla() (inc/plugins/op_fama.php), gestionable
 * desde Configuración del foro → OPG Fama.
 */
function op_worldtick_resolver_fama($db, $now)
{
    $resueltos = 0;
    $query = $db->query("SELECT fid, fama, reputacion, reputacion_positiva, reputacion_negativa FROM mybb_op_fichas");
    while ($ficha = $db->fetch_array($query)) {
        $uid = intval($ficha['fid']);

        list($reputacion, $reputacionPositiva, $reputacionNegativa) = op_worldtick_reputacion_modificada(
            $db, $uid, $ficha['reputacion'], $ficha['reputacion_positiva'], $ficha['reputacion_negativa']
        );

        $reputacionPerc = 50;
        if ($reputacion != 0) {
            $reputacionPerc = round(($reputacionPositiva / $reputacion) * 100);
        }

        $fama = 'Desconocido';
        foreach (op_fama_tabla() as $fila) {
            list($rep_min, $perc_malo, $perc_bueno, $nombre_b, $nombre_n, $nombre_m) = $fila;
            if ($reputacion >= $rep_min) {
                if      ($reputacionPerc >= $perc_bueno) $fama = $nombre_b;
                else if ($reputacionPerc <= $perc_malo)  $fama = $nombre_m;
                else                                     $fama = $nombre_n;
                break;
            }
        }

        if ($fama != $ficha['fama']) {
            $db->query("UPDATE mybb_op_fichas SET fama='".$db->escape_string($fama)."' WHERE fid='$uid'");
            $resueltos++;
        }
    }
    return $resueltos;
}

/**
 * Subida de nivel — misma tabla que op/personaje.php, compartida vía
 * op_niveles_tabla()/op_niveles_bono_puntos() (inc/plugins/op_niveles.php),
 * gestionable desde Configuración del foro → OPG Niveles. Solo sube un
 * nivel por pasada, igual que la página (si la experiencia diera para
 * varios, se resuelve uno cada 5 minutos, no todos de golpe).
 */
function op_worldtick_resolver_nivel($db, $now)
{
    $resueltos = 0;
    $exp_tabla = op_niveles_tabla();
    $puntos_bonus_nivel = op_niveles_bono_puntos();
    $limite_temporal_activo = op_niveles_limite_temporal() ?? PHP_INT_MAX;

    $query = $db->query("
        SELECT f.fid, f.nivel, f.limite_nivel, f.raza, f.puntos_estadistica, u.newpoints
        FROM mybb_op_fichas f
        INNER JOIN mybb_users u ON u.uid = f.fid
    ");
    while ($ficha = $db->fetch_array($query)) {
        $uid = intval($ficha['fid']);
        $experiencia = intval(floor($ficha['newpoints']));
        $nivel = $ficha['nivel'];
        $limite_nivel = min(intval($ficha['limite_nivel']), $limite_temporal_activo);
        $raza = $ficha['raza'];
        $puntos_estadistica = intval($ficha['puntos_estadistica']);

        foreach ($exp_tabla as $nv => $rango_vals) {
            $exp_min_nv = $rango_vals[0];
            $nivel_anterior = $nv - 1;
            $requiere_limite = $nv > 20;
            if ($experiencia >= $exp_min_nv && $nivel == (string)$nivel_anterior &&
                (!$requiere_limite || $limite_nivel > $nivel_anterior)) {
                $nivel_nuevo = $nv;
                $puntos_estadistica += isset($puntos_bonus_nivel[$nv]) ? $puntos_bonus_nivel[$nv] : 10;
                $db->query("UPDATE mybb_op_fichas SET nivel='".$db->escape_string($nivel_nuevo)."', puntos_estadistica='$puntos_estadistica' WHERE fid='$uid'");
                if ($raza == 'Skypian') {
                    $db->query("UPDATE mybb_op_fichas SET energia_pasiva=energia_pasiva + 5 WHERE fid='$uid'");
                }
                $resueltos++;
                break;
            }
        }
    }
    return $resueltos;
}

/**
 * Bajada de nivel (reversa) — mismo criterio que op/personaje.php: si al
 * retocar la tabla de experiencia el mínimo del nivel actual del personaje
 * queda por encima de su experiencia real, se baja de nivel automáticamente
 * y se retiran los puntos de estadística otorgados por cada nivel perdido
 * (puede quedar negativo a propósito, señal de que hay más stats asignadas
 * de las que el nuevo nivel permite). A diferencia de la subida, resuelve
 * TODOS los niveles perdidos en una sola pasada (es una corrección, no un
 * momento a saborear), igual que la página.
 */
function op_worldtick_resolver_nivel_bajada($db, $now)
{
    $resueltos = 0;
    $exp_tabla = op_niveles_tabla();
    $puntos_bonus_nivel = op_niveles_bono_puntos();

    $query = $db->query("
        SELECT f.fid, f.nivel, f.raza, f.puntos_estadistica, u.newpoints, u.username
        FROM mybb_op_fichas f
        INNER JOIN mybb_users u ON u.uid = f.fid
        WHERE f.nivel > 1
    ");
    while ($ficha = $db->fetch_array($query)) {
        $uid = intval($ficha['fid']);
        $experiencia = intval(floor($ficha['newpoints']));
        $nivel = $ficha['nivel'];
        $raza = $ficha['raza'];
        $puntos_estadistica = intval($ficha['puntos_estadistica']);
        $username = $ficha['username'];

        $niveles_bajados = 0;
        while (intval($nivel) > 1) {
            $exp_min_actual = isset($exp_tabla[intval($nivel)]) ? $exp_tabla[intval($nivel)][0] : 0;
            if ($experiencia >= $exp_min_actual) break;
            $nivel_perdido = intval($nivel);
            $nivel = $nivel_perdido - 1;
            $puntos_estadistica -= isset($puntos_bonus_nivel[$nivel_perdido]) ? $puntos_bonus_nivel[$nivel_perdido] : 10;
            $niveles_bajados++;
        }

        if ($niveles_bajados > 0) {
            $db->query("UPDATE mybb_op_fichas SET nivel='".$db->escape_string($nivel)."', puntos_estadistica='$puntos_estadistica', nivel_ajustado='1' WHERE fid='$uid'");
            if ($raza == 'Skypian') {
                $energia_pasiva_resta = $niveles_bajados * 5;
                $db->query("UPDATE mybb_op_fichas SET energia_pasiva=energia_pasiva - $energia_pasiva_resta WHERE fid='$uid'");
            }
            log_audit($uid, $username ?: ('UID '.$uid), '[Sistema][Ajuste de Nivel]',
                "Nivel bajado automáticamente $niveles_bajados nivel(es) (reajuste de tabla de experiencia) a $nivel. Puntos de estadística resultantes: $puntos_estadistica.");
            $resueltos++;
        }
    }
    return $resueltos;
}
