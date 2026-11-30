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

$migracion = file_get_contents(MYBB_ROOT . 'docs/adviento2026_migration.sql');
ad_prueba('la migracion se ejecuta', ad_ejecutar_script($db->link, $migracion), null);
ad_prueba('la migracion es idempotente', ad_ejecutar_script($db->link, $migracion), null);

require MYBB_ROOT . 'inc/plugins/lib/adviento2026.php';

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

$db->write_query("DROP DATABASE IF EXISTS `{$base}`");
echo ($fallos === 0 ? 'OK' : 'CON FALLOS') . " Adviento 2026 entregas: {$pruebas} pruebas, {$fallos} fallos\n";
exit($fallos === 0 ? 0 : 1);
