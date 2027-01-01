-- Lotería de Año Nuevo 2027: tablas propias.
-- Idempotente: se puede ejecutar varias veces. No toca ninguna tabla existente.
-- Las papeletas son el objeto PPLT2027 del inventario, sin columnas nuevas en mybb_op_fichas.

CREATE TABLE IF NOT EXISTS `mybb_op_loteria2027_config` (
  `id` TINYINT UNSIGNED NOT NULL,
  `estado` VARCHAR(16) NOT NULL DEFAULT 'sin_iniciar',
  `fecha_inicio` INT UNSIGNED NOT NULL DEFAULT 0,
  `fecha_fin` INT UNSIGNED NOT NULL DEFAULT 0,
  `tope_diario` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `precio_nikas` SMALLINT UNSIGNED NOT NULL DEFAULT 5,
  `catalogo_bloqueado` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `mybb_op_loteria2027_config`
  (`id`, `estado`, `fecha_inicio`, `fecha_fin`, `tope_diario`, `precio_nikas`, `catalogo_bloqueado`)
VALUES (1, 'sin_iniciar', 0, 0, 5, 5, 0);

CREATE TABLE IF NOT EXISTS `mybb_op_loteria2027_premios` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tier` VARCHAR(16) NOT NULL,
  `orden` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `nombre` VARCHAR(120) NOT NULL,
  `tipo` VARCHAR(16) NOT NULL,
  `objeto_id` VARCHAR(255) NOT NULL DEFAULT '',
  `cantidad_entrega` INT UNSIGNED NOT NULL,
  `extras_json` TEXT NULL,
  `ilimitado` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `unidades_iniciales` INT UNSIGNED NOT NULL DEFAULT 0,
  `unidades_restantes` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_lot_tier` (`tier`, `unidades_restantes`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `mybb_op_loteria2027_canjes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uid` INT UNSIGNED NOT NULL,
  `premio_id` INT UNSIGNED NOT NULL,
  `tier` VARCHAR(16) NOT NULL,
  `nombre` VARCHAR(120) NOT NULL,
  `dia_evento` CHAR(10) NOT NULL,
  `clave` VARCHAR(64) NOT NULL,
  `fecha` INT UNSIGNED NOT NULL,
  `revertido` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_lot_canje_clave` (`uid`, `clave`),
  KEY `idx_lot_cupo` (`uid`, `dia_evento`),
  KEY `idx_lot_fecha` (`fecha`),
  KEY `idx_lot_premio` (`premio_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `mybb_op_loteria2027_cambios` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uid` INT UNSIGNED NOT NULL,
  `sentido` VARCHAR(10) NOT NULL,
  `papeletas` INT UNSIGNED NOT NULL,
  `nikas` INT UNSIGNED NOT NULL,
  `clave` VARCHAR(64) NOT NULL,
  `fecha` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_lot_cambio_clave` (`uid`, `clave`),
  KEY `idx_lot_cambio_uid` (`uid`, `sentido`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `mybb_op_loteria2027_concesiones` (
  `uid` INT UNSIGNED NOT NULL,
  `calabazas` INT UNSIGNED NOT NULL,
  `papeletas` INT UNSIGNED NOT NULL,
  `fecha` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- REVERSIÓN (solo antes de iniciar la lotería; ejecutar a mano y con cuidado):
-- DROP TABLE IF EXISTS `mybb_op_loteria2027_concesiones`;
-- DROP TABLE IF EXISTS `mybb_op_loteria2027_cambios`;
-- DROP TABLE IF EXISTS `mybb_op_loteria2027_canjes`;
-- DROP TABLE IF EXISTS `mybb_op_loteria2027_premios`;
-- DROP TABLE IF EXISTS `mybb_op_loteria2027_config`;
