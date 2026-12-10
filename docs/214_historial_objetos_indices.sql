-- =====================================================================
-- Migracion: indices del historial publico de objetos (One Piece Gaiden)
-- Ver docs/214_DesignPlan_HistorialObjetos.md (apartados 6.2 y 10) y la
-- issue #48.
--
-- Crea dos indices, solo si no existen ya:
--   1. idx_hobj_log_tiempo en mybb_op_audit_consola_mod (log(16), tiempo).
--      Los 16 caracteres son exactamente la marca '[CAMBIO_OBJETO] ', asi que la
--      consulta de la pagina (LIKE de la marca y periodo) pasa a ser un rango
--      en vez de recorrer unas 23.000 filas en cada visita.
--   2. idx_objeto_id en mybb_op_objetos (objeto_id), no unico.
--
-- EJECUTAR FUERA DE LA HORA PUNTA: ALTER TABLE sobre mybb_op_objetos (MyISAM)
-- bloquea la tabla unos segundos.
-- El indice 2 se puede OMITIR sin consecuencias para el funcionamiento (la
-- pagina funciona sin el, solo mas lenta): borrar o dejar comentado su bloque
-- si no se quiere tocar esa tabla.
--
-- Es idempotente: se puede ejecutar varias veces sin error. Solo crea indices,
-- no cambia datos. Si la instalacion usa otro prefijo, sustituir `mybb_`.
-- Para deshacerla, ver las dos sentencias DROP INDEX comentadas al final.
-- =====================================================================

-- 1. Auditoria: prefijo de 16 caracteres del log (la marca) + tiempo.
SET @op_hobj_idx_log_sql = (
  SELECT IF(
    COUNT(*) = 0,
    'ALTER TABLE `mybb_op_audit_consola_mod` ADD INDEX `idx_hobj_log_tiempo` (`log`(16), `tiempo`)',
    'SELECT 1'
  )
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'mybb_op_audit_consola_mod'
    AND INDEX_NAME = 'idx_hobj_log_tiempo'
);
PREPARE op_hobj_idx_log_stmt FROM @op_hobj_idx_log_sql;
EXECUTE op_hobj_idx_log_stmt;
DEALLOCATE PREPARE op_hobj_idx_log_stmt;

-- 2. Catalogo: indice no unico por objeto_id (OPCIONAL, ver la cabecera).
--    No se crea si ya hay algun indice cuya primera columna sea objeto_id.
SET @op_hobj_idx_obj_sql = (
  SELECT IF(
    COUNT(*) = 0,
    'ALTER TABLE `mybb_op_objetos` ADD INDEX `idx_objeto_id` (`objeto_id`)',
    'SELECT 1'
  )
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'mybb_op_objetos'
    AND COLUMN_NAME = 'objeto_id'
    AND SEQ_IN_INDEX = 1
);
PREPARE op_hobj_idx_obj_stmt FROM @op_hobj_idx_obj_sql;
EXECUTE op_hobj_idx_obj_stmt;
DEALLOCATE PREPARE op_hobj_idx_obj_stmt;

-- Para deshacer (solo indices, no afecta a los datos):
-- DROP INDEX `idx_hobj_log_tiempo` ON `mybb_op_audit_consola_mod`;
-- DROP INDEX `idx_objeto_id` ON `mybb_op_objetos`;
