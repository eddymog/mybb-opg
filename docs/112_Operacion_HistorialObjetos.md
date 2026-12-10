# Historial de objetos: guía de operación para el staff

Guía breve de la funcionalidad "Historial de objetos" (requisitos 112-R, diseño 214-DP, plan 314-IP). La página pública es `op/historial_objetos.php`.

## 1. Qué registra y desde cuándo

- Cada cambio hecho desde el editor de objetos (`op/staff/objetos_modificar.php`) y desde los barcos únicos (`op/barco_unico.php`) deja un registro en `mybb_op_audit_consola_mod`. Los de objetos llevan la marca `[CAMBIO_OBJETO] ` al principio de la columna `log`.
- El registro estructurado empieza el **2026-12-10 a las 16:26:55 (hora de Madrid)**, que es cuando se desplegaron #43 y #44. Antes de esa hora solo existen los registros antiguos, que la página interpreta como "Estado tras el cambio" o "Valores conservados" (sin "Antes" ni "Ahora").
- Cada entrada guarda el estado completo del objeto tras el cambio y los valores anteriores de los campos que cambiaron.

## 2. Qué es público

Transparencia total (decisión del usuario, 2026-12-10): todo el historial lo ve cualquier visitante, incluidos objetos invisibles, copias de jugadores (también los cambios del staff en ellas), mercado negro (`negro`, `negro_berries`), precios, tier y quién puede fabricar (`crafteo_usuarios`, con nombres de personaje).

Quedan reservados para el staff solo `fusion_tipo` y `engastes`. Nunca se muestran la razón ni el UID del staff.

## 3. Preparar objetos con `invisible=1` y publicar una sola vez

Cada vez que se guarda un objeto se crea una entrada que **no se borra**. Para no llenar el historial de pasos intermedios:

1. Crear y retocar el objeto con `invisible=1`.
2. Cuando esté definitivo, quitar `invisible` y guardar una sola vez.

Las entradas hechas con el objeto invisible también son públicas (ver sección 2), así que "invisible" evita ruido en el catálogo, no en el historial.

## 4. Mensajes nuevos del editor

| Mensaje | Qué significa |
|---|---|
| "No había cambios que guardar." | El formulario no cambia nada respecto al objeto actual. No se escribe nada. |
| "Ya existe otro objeto con el ID X." | Se intentó renombrar o crear con un ID ya usado. Elegir otro. |
| "Hay inventarios con el ID X; revísalos antes de renombrar." | Algún jugador tiene ese ID en su inventario. Revisar antes de renombrar. |
| "No se pudo registrar el cambio; no se ha guardado nada." | Falló el registro del historial y, por seguridad, no se tocó el catálogo. Reintentar; si persiste, avisar a desarrollo. |

## 5. Botón "Retirar objeto"

Está en el editor de objetos. Pide confirmación en un segundo paso del servidor: el primer envío solo muestra el aviso y no escribe nada; "Sí, retirar" confirma y "Cancelar" vuelve al objeto. Al retirar, el objeto se renombra a `BORR{objeto_id}` y su categoría pasa a "borrada". No se deshace sola. Si el ID ya empieza por `BORR`, el botón no aparece. La retirada no actualiza `mybb_op_inventario`: los jugadores conservan el objeto (queda como pendiente de decisión de reglas).

## 6. "Cambio sin confirmar" en el log del staff

El editor registra el cambio en dos fases: primero abre una entrada "pendiente" y, tras guardar el objeto, la cierra con el estado real. Si algo falla entre las dos, el log del staff muestra "Cambio sin confirmar" (estado `pendiente` o `fallido`).

Qué hacer:

1. Abrir el objeto en el editor y comprobar si el cambio quedó aplicado.
2. Si quedó aplicado, volver a guardar el objeto: genera una entrada nueva y confirmada con el estado actual.
3. Si no quedó aplicado, repetir el cambio.
4. No editar el registro a mano en la base de datos. Si se repite, avisar a desarrollo con el ID del objeto y la hora.

## 7. Plantillas nuevas y `template_sync`

`template_sync` solo **actualiza** plantillas que ya existen en la base de datos; una plantilla nueva no la crea al subir el archivo. `op_historial_objetos` se creó con un INSERT único en `mybb_templates` (tid 2457). Cualquier plantilla nueva futura necesita lo mismo (lo hace desarrollo con permiso del usuario).

## 8. Consultas de seguimiento (solo lectura)

Todas son `SELECT`. Ejecutarlas en phpMyAdmin o por el procedimiento de acceso de solo lectura.

```sql
-- Cuántos registros estructurados hay
SELECT COUNT(*) FROM mybb_op_audit_consola_mod WHERE log LIKE '[CAMBIO_OBJETO] %';

-- Pendientes o fallidos (cambios sin confirmar)
SELECT id, tiempo, username, LEFT(log, 200) AS inicio
FROM mybb_op_audit_consola_mod
WHERE log LIKE '[CAMBIO_OBJETO] %'
  AND (log LIKE '%"estado":"pendiente"%' OR log LIKE '%"estado":"fallido"%')
ORDER BY id DESC;

-- Último día de actividad
SELECT DATE(tiempo) AS dia, COUNT(*) AS n
FROM mybb_op_audit_consola_mod
WHERE log LIKE '[CAMBIO_OBJETO] %'
GROUP BY DATE(tiempo) ORDER BY dia DESC LIMIT 14;

-- Comprobar los índices
SHOW INDEX FROM mybb_op_audit_consola_mod WHERE Key_name = 'idx_hobj_log_tiempo';
SHOW INDEX FROM mybb_op_objetos WHERE Key_name = 'idx_objeto_id';
```

## 9. Estado de la verificación

Los criterios globales de 112-R sección 14 se comprobaron en cada issue (QA aprobada en #33, #42 a #50). Su evidencia está en los comentarios de cierre de esas issues y en las pruebas de `tests/` del área. Pendientes al escribir esta guía: #51 (enlaces desde el catálogo y técnicas) y #53 (zona horaria en el historial de técnicas), y la comprobación visual en el navegador de #45 y #49 por el usuario o el staff.

## 10. Aviso conocido

La ayuda del formulario del editor está invertida en `comerciable` y `exclusivo` mientras no se corrija (trabajo derivado, plantilla). Fiarse del valor guardado, no de la ayuda.
