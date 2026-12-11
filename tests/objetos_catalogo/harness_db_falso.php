<?php
/**
 * Doble de $db para las pruebas de la página del catálogo (#57) que no necesitan MySQL. Responde a las cinco
 * consultas de objetos_catalogo.php con filas preparadas por la prueba y apunta el SQL de cada una. A propósito
 * devuelve los campos reservados (fusion_tipo, engastes) y los UID aunque la consulta real no los pida para un
 * visitante: así se comprueba que el HTML tampoco los pinta aunque llegaran.
 */
class DbFalso
{
    public $catalogo = array();
    public $detalle = array();
    public $inventario = array();
    public $fichas = array();
    public $sqls = array();
    public $fallar = null;

    private function conjunto($filas)
    {
        $r = new stdClass();
        $r->filas = array_values($filas);
        return $r;
    }
    public function query($sql, $hide = 0)
    {
        $this->sqls[] = $sql;
        if ($this->fallar !== null && preg_match($this->fallar, $sql)) {
            return false;
        }
        if (strpos($sql, 'FROM `mybb_op_objetos` WHERE `custom`') !== false) {
            return $this->conjunto($this->catalogo);
        }
        if (strpos($sql, 'FROM `mybb_op_inventario`') !== false) {
            return $this->conjunto($this->inventario);
        }
        if (strpos($sql, 'mybb_op_audit_consola_mod') !== false) {
            return $this->conjunto(array());
        }
        if (strpos($sql, 'FROM `mybb_op_objetos` WHERE `id` IN (') !== false) {
            preg_match('/IN \(([0-9,]*)\)/', $sql, $m);
            $ids = array_flip(array_filter(explode(',', $m[1]), 'strlen'));
            $out = array();
            foreach ($this->detalle as $id => $fila) {
                if (isset($ids[(string) $id])) {
                    $out[] = $fila;
                }
            }
            return $this->conjunto($out);
        }
        if (strpos($sql, 'FROM `mybb_op_fichas`') !== false) {
            preg_match('/IN \(([0-9,]*)\)/', $sql, $m);
            $ids = array_flip(array_filter(explode(',', $m[1]), 'strlen'));
            $out = array();
            foreach ($this->fichas as $fid => $nombre) {
                if (isset($ids[(string) $fid])) {
                    $out[] = array('fid' => $fid, 'nombre' => $nombre);
                }
            }
            return $this->conjunto($out);
        }
        fwrite(STDERR, "Consulta no esperada: $sql\n");
        exit(3);
    }
    public function fetch_array($q)
    {
        return array_shift($q->filas);
    }
    public function escape_string($s)
    {
        return addslashes((string) $s);
    }
    public function escape_string_like($s)
    {
        return addslashes(str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string) $s));
    }
}

/** Fila de Q3 con valores por defecto. */
function fila_cat($extra = array())
{
    static $n = 0;
    $n++;
    return array_merge(array('id' => (string) $n, 'objeto_id' => 'X' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'nombre' => 'Objeto ' . $n,
        'categoria' => 'Armas', 'subcategoria' => 'Espadas', 'tier' => '1', 'imagen_id' => '2', 'imagen_avatar' => '', 'imagen' => '',
        'berries' => '1500', 'exclusivo' => '0', 'invisible' => '0', 'negro' => '0', 'negro_berries' => '9999999', 'oficio' => '', 'nivel' => '0',
        'comerciable' => '0', 'crafteo_usuarios' => '', 'berriesCrafteo' => '0', 'tiempo_creacion' => '0', 'desbloquear' => '0',
        'fecha_creacion' => '2024-01-01 00:00:00', 'oc_coincide' => '1'), $extra);
}

/** Fila de Q4 (detalle) para el id interno dado, con los campos reservados rellenos. */
function fila_det($id, $extra = array())
{
    return array_merge(array('id' => (string) $id, 'descripcion' => 'Descripción del objeto ' . $id, 'efecto' => 'Efecto de prueba', 'dano' => '10',
        'bloqueo' => '', 'alcance' => '', 'escalado' => '', 'requisitos' => '', 'espacios' => '1', 'cantidadMaxima' => '1', 'editable' => '0',
        'fusion_tipo' => 'FUSIONCENTINELA', 'engastes' => '7'), $extra);
}

/** La plantilla como la entrega $templates->get() de MyBB (addslashes y las comillas simples sin escapar). */
function plantilla_como_mybb($ruta)
{
    return str_replace("\\'", "'", addslashes(file_get_contents($ruta)));
}

/** Evalúa la plantilla como lo hace op/objetos.php con las variables dadas. Devuelve la página. */
function evaluar_plantilla($ruta, $vars)
{
    foreach ($vars as $nombre_variable => $valor_variable) {
        $$nombre_variable = $valor_variable;
    }
    $mybb = (object) array('asset_url' => 'https://foro.example');
    $headerinclude = '';
    $header = '';
    $footer = '';
    $page = '';
    eval("\$page = \"" . plantilla_como_mybb($ruta) . "\";");
    return $page;
}

/** Lo que debe salir: la plantilla en bruto con cada {$variable} sustituida por su valor, sin interpretar nada. */
function pagina_esperada($ruta, $vars)
{
    $pares = array('{$headerinclude}' => '', '{$header}' => '', '{$footer}' => '', '{$mybb->asset_url}' => 'https://foro.example');
    foreach ($vars as $nombre => $valor) {
        $pares['{$' . $nombre . '}'] = $valor;
    }
    return strtr(file_get_contents($ruta), $pares);
}
