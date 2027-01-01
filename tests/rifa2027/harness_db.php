<?php
/**
 * Entorno de pruebas con MySQL real para la Rifa 2027.
 * Requiere el MySQL 5.7 desechable descrito en tests/aventuras/bootstrap_db.php (puerto 33307).
 * Crea una base propia, las tablas mínimas del juego y carga docs/rifa2027_migration.sql.
 */
if (!defined('IN_MYBB')) {
    define('IN_MYBB', 1);
}
define('MYBB_ROOT', realpath(__DIR__ . '/../../') . '/');

class RfTestDb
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

    public function fetch_array($query) { return $query instanceof mysqli_result ? mysqli_fetch_assoc($query) : null; }
    public function escape_string($value) { return mysqli_real_escape_string($this->link, (string)$value); }
    public function escape_string_like($value) { return $this->escape_string(addcslashes((string)$value, '%_')); }
    public function fetch_field($query, $field, $row = false) { $f = $query instanceof mysqli_result ? mysqli_fetch_assoc($query) : null; return $f && isset($f[$field]) ? $f[$field] : null; }
    public function affected_rows() { return mysqli_affected_rows($this->link); }
    public function insert_id() { return mysqli_insert_id($this->link); }
    public function error_number() { return mysqli_errno($this->link); }
    public function error_string() { return mysqli_error($this->link); }
}

$fallos = 0;
$pruebas = 0;
function rf_prueba($nombre, $obtenido, $esperado)
{
    global $fallos, $pruebas;
    $pruebas++;
    if ($obtenido !== $esperado) {
        $fallos++;
        echo "FALLA: {$nombre}\n  esperado: " . var_export($esperado, true) . "\n  obtenido: " . var_export($obtenido, true) . "\n";
    }
}
function rf_cierto($nombre, $cond) { rf_prueba($nombre, (bool)$cond, true); }

function rf_ejecutar_script($link, $sql)
{
    if (!mysqli_multi_query($link, $sql)) {
        return mysqli_error($link);
    }
    do {
        if ($r = mysqli_store_result($link)) {
            mysqli_free_result($r);
        }
        if (!mysqli_more_results($link)) {
            break;
        }
    } while (mysqli_next_result($link));
    return mysqli_error($link) ?: null;
}

/** Crea una base limpia con las tablas mínimas del juego y devuelve la conexión. */
function rf_preparar_base($nombreBase, $conMigracion = true)
{
    $servidor = new RfTestDb();
    $servidor->write_query("DROP DATABASE IF EXISTS `{$nombreBase}`");
    $servidor->write_query("CREATE DATABASE `{$nombreBase}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    mysqli_select_db($servidor->link, $nombreBase);
    $esquema = "
CREATE TABLE mybb_op_objetos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    objeto_id VARCHAR(255) NOT NULL,
    nombre TEXT,
    imagen TEXT, descripcion TEXT,
    tier INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE mybb_op_inventario (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    objeto_id VARCHAR(255) NOT NULL,
    uid INT UNSIGNED NOT NULL,
    cantidad INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_inv (objeto_id, uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE mybb_op_fichas (
    fid INT UNSIGNED NOT NULL PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL DEFAULT '',
    avatar1 TEXT,
    berries BIGINT NOT NULL DEFAULT 0,
    nika INT NOT NULL DEFAULT 0,
    puntos_oficio INT NOT NULL DEFAULT 0,
    aprobada_por VARCHAR(50) NOT NULL DEFAULT 'staff',
    muerto VARCHAR(5) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE mybb_op_tirada_cofre (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uid INT UNSIGNED NOT NULL,
    objeto_id VARCHAR(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE mybb_forums (
    fid INT UNSIGNED NOT NULL PRIMARY KEY,
    parentlist VARCHAR(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE mybb_threads (
    tid INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    fid INT UNSIGNED NOT NULL,
    visible TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE mybb_posts (
    pid INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tid INT UNSIGNED NOT NULL,
    uid INT UNSIGNED NOT NULL,
    dateline INT UNSIGNED NOT NULL,
    visible TINYINT NOT NULL DEFAULT 1,
    KEY idx_uid (uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO mybb_forums (fid,parentlist) VALUES (10,'10'),(11,'10,11'),(20,'20');
CREATE TABLE mybb_users (
    uid INT UNSIGNED NOT NULL PRIMARY KEY,
    username VARCHAR(120) NOT NULL DEFAULT '',
    newpoints DECIMAL(12,2) NOT NULL DEFAULT 0
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4; -- como en producción: no transaccional, un ROLLBACK no la deshace
";
    $error = rf_ejecutar_script($servidor->link, $esquema);
    if ($error !== null) {
        fwrite(STDERR, "Esquema base: {$error}\n");
        exit(3);
    }
    if ($conMigracion) {
        $error = rf_ejecutar_script($servidor->link, file_get_contents(MYBB_ROOT . 'docs/rifa2027_migration.sql'));
        if ($error !== null) {
            fwrite(STDERR, "Migración: {$error}\n");
            exit(3);
        }
    }
    return $servidor;
}

/** Da actividad a una persona: un post en el foro $fid (10 = zona de rol, 11 = subforo de rol, 20 = fuera de rol). */
function rf_dar_actividad($link, $uid, $fecha, $fid = 10, $postVisible = 1, $temaVisible = 1)
{
    mysqli_query($link, "INSERT INTO mybb_threads (fid,visible) VALUES ({$fid},{$temaVisible})");
    $tid = mysqli_insert_id($link);
    mysqli_query($link, "INSERT INTO mybb_posts (tid,uid,dateline,visible) VALUES ({$tid},{$uid}," . (int)$fecha . ",{$postVisible})");
}

function rf_terminar($etiqueta)
{
    global $fallos, $pruebas;
    if ($fallos > 0) {
        echo "{$fallos} de {$pruebas} pruebas fallaron.\n";
        exit(1);
    }
    echo "OK {$etiqueta}: {$pruebas} pruebas.\n";
}
