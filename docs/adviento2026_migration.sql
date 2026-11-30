-- Calendario de Adviento 2026.
-- Registro idempotente y auditable de entregas. Compatible con MySQL 5.7.

CREATE TABLE IF NOT EXISTS `mybb_op_adviento2026_entregas` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `uid` INT UNSIGNED NOT NULL,
    `dia` TINYINT UNSIGNED NOT NULL,
    `tipo` VARCHAR(24) NOT NULL,
    `recompensa_id` VARCHAR(32) NOT NULL DEFAULT '',
    `cantidad` INT UNSIGNED NOT NULL,
    `nombre` VARCHAR(120) NOT NULL,
    `estado` VARCHAR(16) NOT NULL DEFAULT 'reservada',
    `fecha_inicio` INT UNSIGNED NOT NULL,
    `fecha_fin` INT UNSIGNED NOT NULL DEFAULT 0,
    `error` VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_adviento2026_uid_dia` (`uid`, `dia`),
    KEY `idx_adviento2026_estado` (`estado`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Reversion completa, solo despues de exportar la tabla y con autorizacion:
-- DROP TABLE IF EXISTS `mybb_op_adviento2026_entregas`;
