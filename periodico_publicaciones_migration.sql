-- Ejecutar una sola vez sobre instalaciones que ya tienen las tablas del periódico.
-- Los registros existentes se conservan como ediciones de El Gaviotazo.

ALTER TABLE `mybb_op_periodicos`
  ADD COLUMN `publicacion` ENUM('periodico','prensa_rosa') NOT NULL DEFAULT 'periodico' AFTER `id`,
  DROP INDEX `slug`,
  DROP INDEX `numero`,
  DROP INDEX `estado_fecha`,
  ADD UNIQUE KEY `publicacion_slug` (`publicacion`, `slug`),
  ADD UNIQUE KEY `publicacion_numero` (`publicacion`, `numero`),
  ADD KEY `publicacion_estado_fecha` (`publicacion`, `estado`, `fecha_publicacion`);
