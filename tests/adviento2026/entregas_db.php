<?php
/**
 * Persistencia idempotente del Adviento 2026 (issue #35).
 *
 * Requiere el MySQL 5.7 desechable descrito en tests/aventuras/bootstrap_db.php.
 */

define('IN_MYBB', 1);
define('MYBB_ROOT', realpath(__DIR__ . '/../../') . '/');

class OpgAdviento2026TestDb
{
    public $link;
    public $table_prefix = 'mybb_';
    public $consultas = 0;

    public function __construct($base = '')
    {
        mysqli_report(MYSQLI_REPORT_OFF);
        $this->link = @mysqli_connect(
            getenv('OPG_TEST_DB_HOST') ?: '127.0.0.1',
            getenv('OPG_TEST_DB_USER') ?: 'root',
            getenv('OPG_TEST_DB_PASS') ?: 'opgtest',
            $base,
            (int)(getenv('OPG_TEST_DB_PORT') ?: 33307)
        );
        if (!$this->link) {
            fwrite(STDERR, 'Sin MySQL de pruebas: ' . mysqli_connect_error() . "\n");
            exit(2);
        }
        mysqli_set_charset($this->link, 'utf8mb4');
    }

    public function write_query($sql, $hideErrors = 0)
    {
        $this->consultas++;
        $resultado = mysqli_query($this->link, $sql);
        if ($resultado === false && !$hideErrors) {
            fwrite(STDERR, 'ERROR SQL: ' . mysqli_error($this->link) . "\n{$sql}\n");
            exit(3);
        }
        return $resultado;
    }

    public function fetch_array($query)
    {
        return $query instanceof mysqli_result ? mysqli_fetch_assoc($query) : null;
    }

    public function escape_string($value)
    {
        return mysqli_real_escape_string($this->link, (string)$value);
    }

    public function affected_rows()
    {
        return mysqli_affected_rows($this->link);
    }

    public function insert_id()
    {
        return mysqli_insert_id($this->link);
    }
}

$fallos = 0;
$pruebas = 0;

function ad_prueba($nombre, $obtenido, $esperado)
{
    global $fallos, $pruebas;
    $pruebas++;
    if ($obtenido !== $esperado) {
        $fallos++;
        echo "FALLA: {$nombre}\n  esperado: " . var_export($esperado, true)
            . "\n  obtenido: " . var_export($obtenido, true) . "\n";
    }
}

function ad_ejecutar_script($link, $sql)
{
    if (!mysqli_multi_query($link, $sql)) {
        return mysqli_error($link);
    }
    do {
        if ($resultado = mysqli_store_result($link)) {
            mysqli_free_result($resultado);
        }
        if (!mysqli_more_results($link)) {
            break;
        }
    } while (mysqli_next_result($link));
    return mysqli_error($link) ?: null;
}

$base = 'opg_adviento2026_35';
$servidor = new OpgAdviento2026TestDb();
$servidor->write_query("DROP DATABASE IF EXISTS `{$base}`");
$servidor->write_query("CREATE DATABASE `{$base}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
mysqli_select_db($servidor->link, $base);
$db = $servidor;

$esquemaPremios = "
CREATE TABLE mybb_op_objetos (
    objeto_id VARCHAR(32) NOT NULL PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE mybb_op_inventario (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    objeto_id VARCHAR(32) NOT NULL,
    uid INT UNSIGNED NOT NULL,
    cantidad INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_inventario_objeto_uid (objeto_id, uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE mybb_op_fichas (
    fid INT UNSIGNED NOT NULL PRIMARY KEY,
    berries INT NOT NULL DEFAULT 0,
    nika INT NOT NULL DEFAULT 0,
    puntos_oficio INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE mybb_users (
    uid INT UNSIGNED NOT NULL PRIMARY KEY,
    username VARCHAR(120) NOT NULL DEFAULT '',
    newpoints DECIMAL(12,2) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE mybb_op_virtudes_usuarios (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uid INT UNSIGNED NOT NULL,
    virtud_id VARCHAR(10) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";
ad_prueba('crea esquema de premios', ad_ejecutar_script($db->link, $esquemaPremios), null);

$migracion = file_get_contents(MYBB_ROOT . 'docs/adviento2026_migration.sql');
ad_prueba('la migracion se ejecuta', ad_ejecutar_script($db->link, $migracion), null);
ad_prueba('la migracion es idempotente', ad_ejecutar_script($db->link, $migracion), null);

require MYBB_ROOT . 'inc/plugins/lib/adviento2026.php';

$auditoriasAdviento = array();
function log_audit($uid, $username, $categoria, $texto)
{
    global $auditoriasAdviento;
    $auditoriasAdviento[] = array($uid, $username, $categoria, $texto);
}

$db->write_query("INSERT INTO mybb_users (uid, username) VALUES
    (200, 'Ana'), (201, 'Berto'), (202, 'Cora'), (203, 'Reserva')");
$db->write_query("INSERT INTO mybb_op_adviento2026_entregas
    (uid, dia, tipo, recompensa_id, cantidad, nombre, estado, fecha_inicio) VALUES
    (200, 1, 'objeto', 'CFD002', 1, 'Premio', 'completada', 1000),
    (200, 2, 'objeto', 'CFD002', 1, 'Premio', 'completada', 1000),
    (200, 3, 'objeto', 'CFD002', 1, 'Premio', 'completada', 1000),
    (200, 4, 'objeto', 'CFD002', 1, 'Premio', 'completada', 1000),
    (201, 1, 'objeto', 'CFD002', 1, 'Premio', 'completada', 1000),
    (201, 2, 'objeto', 'CFD002', 1, 'Premio', 'completada', 1000),
    (201, 5, 'objeto', 'CFD002', 1, 'Premio', 'completada', 1000),
    (202, 5, 'objeto', 'CFD002', 1, 'Premio', 'completada', 1000),
    (203, 5, 'objeto', 'CFD002', 1, 'Premio', 'reservada', 1000)");
$antesEstadisticas = $db->consultas;
$estadisticasDb = opg_adviento2026_cargar_estadisticas(201, array('estado_evento' => 'activo', 'dia_actual' => 5));
ad_prueba('carga estadisticas en una consulta', $db->consultas - $antesEstadisticas, 1);
ad_prueba('la consulta solo agrupa entregas completadas', $estadisticasDb['resumen'], array(
    'regalos' => 8, 'participantes' => 3, 'hoy' => 2, 'perfectos' => 1,
));
ad_prueba('la consulta usa el nombre publico actual y el resumen personal', array(
    $estadisticasDb['clasificacion'][0]['nombre'], $estadisticasDb['personal'],
), array('Ana', array(
    'abiertas' => 3, 'perdidas' => 2, 'asistencia' => 0, 'racha_actual' => 1,
    'mejor_racha' => 2, 'posicion' => 2,
)));

$objeto = array(
    'tipo' => 'objeto',
    'id' => 'CFD002',
    'cantidad' => 1,
    'nombre' => "Cofre Dial T2 'especial'",
);

ad_prueba('rechaza uid invalido', opg_adviento2026_reservar_entrega(0, 1, $objeto, 1000)['code'], 'invalid_claim');
ad_prueba('rechaza uid no entero', opg_adviento2026_reservar_entrega('10foo', 1, $objeto, 1000)['code'], 'invalid_claim');
ad_prueba('rechaza dia cero', opg_adviento2026_reservar_entrega(10, 0, $objeto, 1000)['code'], 'invalid_claim');
ad_prueba('rechaza dia 32', opg_adviento2026_reservar_entrega(10, 32, $objeto, 1000)['code'], 'invalid_claim');
ad_prueba('rechaza dia con sufijo no numerico', opg_adviento2026_reservar_entrega(10, '1foo', $objeto, 1000)['code'], 'invalid_claim');
ad_prueba('rechaza dia decimal', opg_adviento2026_reservar_entrega(10, 1.5, $objeto, 1000)['code'], 'invalid_claim');
ad_prueba('acepta dia numerico canonico', opg_adviento2026_dia_valido('31'), true);
ad_prueba('rechaza cantidad con sufijo', opg_adviento2026_reservar_entrega(10, 1, array(
    'tipo' => 'nikas', 'id' => '', 'cantidad' => '1foo', 'nombre' => 'Cantidad invalida',
), 1000)['code'], 'invalid_claim');
ad_prueba('rechaza cantidad decimal', opg_adviento2026_reservar_entrega(10, 1, array(
    'tipo' => 'nikas', 'id' => '', 'cantidad' => 1.5, 'nombre' => 'Cantidad invalida',
), 1000)['code'], 'invalid_claim');
ad_prueba('rechaza cantidad booleana', opg_adviento2026_reservar_entrega(10, 1, array(
    'tipo' => 'nikas', 'id' => '', 'cantidad' => true, 'nombre' => 'Cantidad invalida',
), 1000)['code'], 'invalid_claim');
ad_prueba('rechaza fecha no entera', opg_adviento2026_reservar_entrega(10, 1, $objeto, '1000foo')['code'], 'invalid_claim');
ad_prueba('rechaza uid fuera de INT UNSIGNED', opg_adviento2026_reservar_entrega('4294967296', 1, $objeto, 1000)['code'], 'invalid_claim');
ad_prueba('rechaza cantidad fuera de INT UNSIGNED', opg_adviento2026_reservar_entrega(10, 1, array(
    'tipo' => 'nikas', 'id' => '', 'cantidad' => '4294967296', 'nombre' => 'Cantidad invalida',
), 1000)['code'], 'invalid_claim');
ad_prueba('rechaza fecha fuera de INT UNSIGNED', opg_adviento2026_reservar_entrega(10, 1, $objeto, '4294967296')['code'], 'invalid_claim');
ad_prueba('rechaza id que excede la columna', opg_adviento2026_reservar_entrega(10, 1, array(
    'tipo' => 'objeto', 'id' => str_repeat('I', 33), 'cantidad' => 1, 'nombre' => 'Id invalido',
), 1000)['code'], 'invalid_claim');
ad_prueba('rechaza nombre que excede la columna', opg_adviento2026_reservar_entrega(10, 1, array(
    'tipo' => 'nikas', 'id' => '', 'cantidad' => 1, 'nombre' => str_repeat('N', 121),
), 1000)['code'], 'invalid_claim');
ad_prueba('acepta limites exactos de la instantanea', opg_adviento2026_normalizar_recompensa(array(
    'tipo' => 'objeto', 'id' => str_repeat('I', 32), 'cantidad' => '4294967295', 'nombre' => str_repeat('N', 120),
)) !== null, true);
ad_prueba('rechaza tipo desconocido', opg_adviento2026_reservar_entrega(10, 1, array(
    'tipo' => 'secreto', 'id' => '', 'cantidad' => 1, 'nombre' => 'No valido',
), 1000)['code'], 'invalid_claim');
ad_prueba('solo reconoce los tres estados', array(
    opg_adviento2026_estado_valido('reservada'),
    opg_adviento2026_estado_valido('completada'),
    opg_adviento2026_estado_valido('error'),
    opg_adviento2026_estado_valido('otro'),
), array(true, true, true, false));

$primera = opg_adviento2026_reservar_entrega(10, 1, $objeto, 1000);
ad_prueba('crea la primera reserva', array($primera['ok'], $primera['created'], $primera['duplicate']), array(true, true, false));
ad_prueba('persiste la instantanea escapada', array(
    $primera['entrega']['tipo'],
    $primera['entrega']['recompensa_id'],
    (int)$primera['entrega']['cantidad'],
    $primera['entrega']['nombre'],
    $primera['entrega']['estado'],
), array('objeto', 'CFD002', 1, "Cofre Dial T2 'especial'", 'reservada'));

$segunda = opg_adviento2026_reservar_entrega(10, 1, array(
    'tipo' => 'berries', 'id' => '', 'cantidad' => 999999, 'nombre' => 'Premio manipulado',
), 1001);
ad_prueba('la segunda reserva es duplicada', array($segunda['ok'], $segunda['created'], $segunda['duplicate']), array(true, false, true));
ad_prueba('el duplicado conserva la instantanea original', array(
    $segunda['entrega']['tipo'], $segunda['entrega']['recompensa_id'], (int)$segunda['entrega']['cantidad'], $segunda['entrega']['nombre'],
), array('objeto', 'CFD002', 1, "Cofre Dial T2 'especial'"));

$fila = $db->write_query('SELECT COUNT(*) AS total FROM mybb_op_adviento2026_entregas WHERE uid=10 AND dia=1');
ad_prueba('dos reservas dejan una fila', (int)$db->fetch_array($fila)['total'], 1);

ad_prueba('marca completada una sola vez', opg_adviento2026_marcar_completada($primera['id'], 1100), true);
ad_prueba('no repite la transicion completada', opg_adviento2026_marcar_completada($primera['id'], 1200), false);
ad_prueba('rechaza id no entero en transicion', opg_adviento2026_marcar_completada('1foo', 1200), false);
ad_prueba('rechaza fecha no entera en transicion', opg_adviento2026_marcar_completada($primera['id'], '1200foo'), false);

$error = opg_adviento2026_reservar_entrega(10, 2, array(
    'tipo' => 'nikas', 'id' => '', 'cantidad' => 10, 'nombre' => '10 Nikas',
), 1002);
ad_prueba('marca una reserva como error', opg_adviento2026_marcar_error($error['id'], str_repeat('x', 300), 1102), true);
$errorGuardado = opg_adviento2026_entrega_por_uid_dia(10, 2);
ad_prueba('el error queda acotado y fechado', array(
    $errorGuardado['estado'], strlen($errorGuardado['error']), (int)$errorGuardado['fecha_fin'],
), array('error', 255, 1102));

opg_adviento2026_reservar_entrega(11, 1, $objeto, 1003);
$antes = $db->consultas;
$completadas = opg_adviento2026_entregas_completadas(10);
ad_prueba('consulta completadas en una sola sentencia', $db->consultas - $antes, 1);
ad_prueba('solo devuelve completadas del uid e indexadas por dia', array_keys($completadas), array(1));
ad_prueba('uid invalido no consulta', opg_adviento2026_entregas_completadas(0), array());

$estructura = $db->write_query("SHOW TABLE STATUS LIKE 'mybb_op_adviento2026_entregas'");
ad_prueba('la tabla usa InnoDB', $db->fetch_array($estructura)['Engine'], 'InnoDB');
$indice = $db->write_query("SHOW INDEX FROM mybb_op_adviento2026_entregas WHERE Key_name='uq_adviento2026_uid_dia'");
ad_prueba('existe el indice unico uid dia', mysqli_num_rows($indice), 2);

$idsObjetos = array('CFD002', 'CFR003', 'INV001', 'CFR001', 'INV002', 'NTC101', 'RTO101', 'TTUN101',
    'CFR004', 'CFR002', 'TMJT101', 'CFR005', 'CFD003', 'CFR006');
foreach ($idsObjetos as $idObjeto) {
    $idSql = $db->escape_string($idObjeto);
    $db->write_query("INSERT INTO mybb_op_objetos (objeto_id, nombre) VALUES ('{$idSql}', '{$idSql}')");
}
for ($uidPremio = 100; $uidPremio <= 107; $uidPremio++) {
    $db->write_query("INSERT INTO mybb_op_fichas (fid, berries, nika, puntos_oficio) VALUES ('{$uidPremio}', 10, 2, 3)");
    $db->write_query("INSERT INTO mybb_users (uid, newpoints) VALUES ('{$uidPremio}', 5)");
}
$db->write_query("INSERT INTO mybb_op_inventario (objeto_id, uid, cantidad) VALUES ('CFR003', 101, 2)");

$objetoNuevo = opg_adviento2026_entregar(100, 1, 'Calendario', 2001);
ad_prueba('entrega objeto nuevo', array($objetoNuevo['success'], $objetoNuevo['code']), array(true, 'claimed'));
$filaObjeto = $db->fetch_array($db->write_query("SELECT cantidad FROM mybb_op_inventario WHERE uid=100 AND objeto_id='CFD002'"));
ad_prueba('objeto nuevo queda en inventario', (int)$filaObjeto['cantidad'], 1);

$objetoExistente = opg_adviento2026_entregar(101, 4, 'Calendario', 2002);
$filaObjeto = $db->fetch_array($db->write_query("SELECT cantidad FROM mybb_op_inventario WHERE uid=101 AND objeto_id='CFR003'"));
ad_prueba('objeto existente suma atomicamente', array($objetoExistente['success'], (int)$filaObjeto['cantidad']), array(true, 3));

$berries = opg_adviento2026_entregar(102, 2, 'Calendario', 2003);
$ficha = $db->fetch_array($db->write_query('SELECT berries FROM mybb_op_fichas WHERE fid=102'));
ad_prueba('suma berries', array($berries['success'], (int)$ficha['berries']), array(true, 1000010));

$nikas = opg_adviento2026_entregar(103, 7, 'Calendario', 2004);
$ficha = $db->fetch_array($db->write_query('SELECT nika FROM mybb_op_fichas WHERE fid=103'));
ad_prueba('suma nikas', array($nikas['success'], (int)$ficha['nika']), array(true, 12));

$oficio = opg_adviento2026_entregar(104, 3, 'Calendario', 2005);
$ficha = $db->fetch_array($db->write_query('SELECT puntos_oficio FROM mybb_op_fichas WHERE fid=104'));
ad_prueba('suma puntos de oficio', array($oficio['success'], (int)$ficha['puntos_oficio']), array(true, 503));

$experiencia = opg_adviento2026_entregar(105, 9, 'Calendario', 2006);
$usuario = $db->fetch_array($db->write_query('SELECT newpoints FROM mybb_users WHERE uid=105'));
ad_prueba('suma experiencia', array($experiencia['success'], (float)$usuario['newpoints']), array(true, 55.0));

// Sin Oficio (D024): el dia 3 (500 puntos de oficio) se convierte en 50 Exp, nunca en puntos_oficio.
$db->write_query("INSERT INTO mybb_op_fichas (fid, berries, nika, puntos_oficio) VALUES (108, 10, 2, 3)");
$db->write_query("INSERT INTO mybb_users (uid, newpoints) VALUES (108, 5)");
$db->write_query("INSERT INTO mybb_op_virtudes_usuarios (uid, virtud_id) VALUES (108, 'D024')");
$sinOficio = opg_adviento2026_entregar(108, 3, 'Calendario', 2011);
$fichaSinOficio = $db->fetch_array($db->write_query('SELECT puntos_oficio FROM mybb_op_fichas WHERE fid=108'));
$usuarioSinOficio = $db->fetch_array($db->write_query('SELECT newpoints FROM mybb_users WHERE uid=108'));
$entregaSinOficio = opg_adviento2026_entrega_por_uid_dia(108, 3);
ad_prueba('Sin Oficio convierte puntos_oficio en experiencia / 10', array(
    $sinOficio['success'], $sinOficio['data']['tipo'], $sinOficio['data']['cantidad'],
    (int)$fichaSinOficio['puntos_oficio'], (float)$usuarioSinOficio['newpoints'],
    $entregaSinOficio['tipo'], $entregaSinOficio['recompensa_id'], (int)$entregaSinOficio['cantidad'], $entregaSinOficio['nombre'],
), array(true, 'experiencia', 50, 3, 55.0, 'experiencia', '', 50, '50 Exp (Sin Oficio)'));

$berriesDuplicadas = opg_adviento2026_entregar(102, 2, 'Calendario', 2007);
$ficha = $db->fetch_array($db->write_query('SELECT berries FROM mybb_op_fichas WHERE fid=102'));
ad_prueba('duplicado no vuelve a entregar y devuelve el premio persistido', array(
    $berriesDuplicadas['success'], $berriesDuplicadas['code'], (int)$ficha['berries'], $berriesDuplicadas['data'],
), array(false, 'already_claimed', 1000010, array(
    'dia' => 2, 'nombre' => '1 M de Berries', 'cantidad' => 1000000,
    'tipo' => 'berries', 'id' => '',
)));

$fallida = opg_adviento2026_entregar(106, 31, 'Calendario', 2008);
$entregaFallida = opg_adviento2026_entrega_por_uid_dia(106, 31);
ad_prueba('objeto ausente deja error controlado', array($fallida['success'], $fallida['code'], $entregaFallida['estado']),
    array(false, 'delivery_failed', 'error'));
$db->write_query("INSERT INTO mybb_op_objetos (objeto_id, nombre) VALUES ('THR001', 'Tirada de Haki del Rey')");
$reintentoFallido = opg_adviento2026_entregar(106, 31, 'Calendario', 2009);
ad_prueba('una reserva con error no reejecuta motor', $reintentoFallido['code'], 'claim_pending');

$sinFicha = opg_adviento2026_entregar(999, 2, 'Calendario', 2010);
$entregaSinFicha = opg_adviento2026_entrega_por_uid_dia(999, 2);
ad_prueba('ficha ausente deja error', array($sinFicha['code'], $entregaSinFicha['estado']), array('delivery_failed', 'error'));

ad_prueba('entregas correctas quedan completadas', array(
    opg_adviento2026_entrega_por_uid_dia(100, 1)['estado'],
    opg_adviento2026_entrega_por_uid_dia(102, 2)['estado'],
    opg_adviento2026_entrega_por_uid_dia(105, 9)['estado'],
), array('completada', 'completada', 'completada'));
ad_prueba('auditoria incluye dia tipo id y cantidad', array(
    count($auditoriasAdviento),
    $auditoriasAdviento[0][2],
    $auditoriasAdviento[0][3],
), array(7, '[Adviento 2026]', 'Dia 1: Cofre Dial T2 (CFD002), tipo objeto, cantidad +1.'));

// Dia 31: dos objetos en la misma transaccion (THR001 y la Papeleta del Deseo, PPLT2027).
$antesAuditorias = count($auditoriasAdviento);
$parcial = opg_adviento2026_entregar(107, 31, 'Calendario', 3001);
$filaParcial = $db->fetch_array($db->write_query("SELECT cantidad FROM mybb_op_inventario WHERE uid=107 AND objeto_id='THR001'"));
ad_prueba('si falta el objeto extra se revierte el principal', array(
    $parcial['success'], $parcial['code'], $filaParcial,
    opg_adviento2026_entrega_por_uid_dia(107, 31)['estado'], count($auditoriasAdviento),
), array(false, 'delivery_failed', null, 'error', $antesAuditorias));

$db->write_query("INSERT INTO mybb_op_objetos (objeto_id, nombre) VALUES ('PPLT2027', 'Papeleta del Deseo')");
$dos = opg_adviento2026_entregar(108, 31, 'Calendario', 3002);
$haki = $db->fetch_array($db->write_query("SELECT cantidad FROM mybb_op_inventario WHERE uid=108 AND objeto_id='THR001'"));
$papeleta = $db->fetch_array($db->write_query("SELECT cantidad FROM mybb_op_inventario WHERE uid=108 AND objeto_id='PPLT2027'"));
ad_prueba('el dia 31 entrega los dos objetos', array(
    $dos['success'], $dos['code'], (int)$haki['cantidad'], (int)$papeleta['cantidad'],
    opg_adviento2026_entrega_por_uid_dia(108, 31)['estado'],
), array(true, 'claimed', 1, 1, 'completada'));
ad_prueba('el mensaje y la auditoria del dia 31 nombran ambos', array(
    $dos['message'], $dos['audit'],
), array('Has recibido: Tirada de Haki del Rey y Papeleta del Deseo',
    'Dia 31: Tirada de Haki del Rey y Papeleta del Deseo (THR001), tipo objeto, cantidad +1. Extra: Papeleta del Deseo (PPLT2027), tipo objeto, cantidad +1.'));
$otraVez = opg_adviento2026_entregar(108, 31, 'Calendario', 3003);
$papeletaDos = $db->fetch_array($db->write_query("SELECT cantidad FROM mybb_op_inventario WHERE uid=108 AND objeto_id='PPLT2027'"));
ad_prueba('reclamar otra vez el dia 31 no duplica la papeleta', array($otraVez['code'], (int)$papeletaDos['cantidad']), array('already_claimed', 1));

$db->write_query("DROP DATABASE IF EXISTS `{$base}`");
echo ($fallos === 0 ? 'OK' : 'CON FALLOS') . " Adviento 2026 entregas: {$pruebas} pruebas, {$fallos} fallos\n";
exit($fallos === 0 ? 0 : 1);
