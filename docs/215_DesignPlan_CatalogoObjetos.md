# Plan de diseño: Catálogo unificado de objetos

> Requisitos: [115_Requirements_CatalogoObjetos.md](115_Requirements_CatalogoObjetos.md) (revisión 3, decisiones D-1 a D-13). Mandan sobre este documento.
> Autores: PM (redacción), Developer en rol de arquitecto (diseño técnico, secciones 1 a 8) y UI Designer (especificación visual, sección 9). 2026-12-10.
> Modelo: [214_DesignPlan_HistorialObjetos.md](214_DesignPlan_HistorialObjetos.md). Reutiliza las librerías del historial de objetos, ya en producción.

## 0. Resumen

- **Arquitectura:** dos librerías nuevas con prefijo `opg_oc_`: lógica (`inc/plugins/lib/objetos_catalogo.php`) y HTML (`inc/plugins/lib/objetos_catalogo_vista.php`). Usan las del historial **sin modificarlas**. `op/objetos.php` queda tan fina como `op/historial_objetos.php`. La plantilla `op_objetos` (ya existe en la base de datos) se reescribe.
- **Consultas:** como máximo 5 por visita. Una consulta trae el catálogo completo en versión ligera (unas 1.200 filas, sin textos largos) con la búsqueda resuelta en MySQL como columna calculada. Filtros, recuentos, orden y paginación se hacen en PHP. Los textos largos solo se leen para los 48 objetos de la página. Sin JSON en la página.
- **D-8 resuelto: no existe relación de materiales por objeto.** Fabricar solo cuesta berries; los materiales son **kits opcionales** que abaratan la fabricación según el oficio. El requisito 24 queda fuera de esta fase; mostrar los kits es una decisión nueva (D-14).
- **Hallazgos que generan trabajo fuera del catálogo:** el historial publicado pinta mal `tiempo_creacion` (son horas, no segundos); el historial dirá que los invisibles "ya no están en el catálogo público"; la #34 también incluye `op/armas_todas.php` y `op/objetos_armas_todas.php`.

## 1. D-8: materiales de fabricación (evidencia)

No hay tabla de recetas ni columna con lista de materiales.

| Dónde | Qué demuestra |
|---|---|
| `op/crafteo.php:575-588` | Fabricar lee una fila de `mybb_op_objetos` y cobra `berriesCrafteo`. El material es opcional (`materialTier`, `materialId`): `1 - tier/10` reduce coste y tiempo. |
| `op/crafteo.php:622-623` | `$duracion = floatval($tiempoCreacion) * 3600.0 * ...`: confirma que `tiempo_creacion` está en **horas**. |
| `op/crafteo.php:635-637` | Si se eligió kit, se gasta una unidad. No hay otra consumición. |
| `templates/One_Piece_Gaiden_Templates/op_crafteo.html:566-616` | Un kit vale para una receta si su subcategoría coincide con el oficio (o su familia, `oficioFamilia()` en `op/functions/op_functions.php:35-49`). Descuento `tier × 10` %. |
| `op/punkrecords/guias/04_oficios.md:67` | "Dichas creaciones nos consumirán únicamente Berris ... eliminamos la idea de usar distintos materiales". |
| `op/fusion.php:38-160` | Las "Partes" solo sirven para subir de tier juntando 3 o 5 unidades. |

**Propuesta D-14 (decisión del usuario):** mostrar los kits. En un objeto fabricable: "Puedes abaratar su fabricación con un kit de [familia]: −10 % por tier del kit, en coste y tiempo", con enlace al filtro de esos kits. En un kit: "Abarata la fabricación de los objetos de [oficio] un [tier × 10] %", con enlace al filtro por oficio. Requiere una copia pura del mapa de `oficioFamilia()` con una prueba que la compare con el original.

## 2. Calibración en producción (2026-12-10, solo lectura)

| Medida | Resultado | Consecuencia |
|---|---|---|
| Categorías `custom=0` | Armas 312, MATERIALES 263, Utensilios 219, Consumibles 213, Especiales 188, Estructuras 20, Transportes 2 | Lista blanca de 6 categorías; Transportes (2) fuera por D-9. |
| Barcos "de prueba" (D-10) | Son de la categoría **Estructuras** (`BARC101` a `barc502`) | No chocan con D-9: se muestran. |
| `tiempo_creacion` con oficio (829 filas) | 0: 175; 1-24: 318; 25-168: 256; 169-1000: 74; >1000: 6 (999.999 y 12.000.000 en creaciones únicas) | Son **horas**. Los valores ≥ 999.999 se tratan como marcador: la ficha dice "Tiempo de fabricación no fijado". |
| Visibles sin imagen | 0 | Sin riesgo de imágenes rotas. |

Calibraciones pendientes para el QA de la página (I-5): peso real de 48 fichas (objetivo < 150 KB), duplicados de `objeto_id`, ids con caracteres especiales, `crafteo_usuarios` no numéricos, `EXPLAIN` y tiempo de Q1 y Q3, y comparación de `opg_oc_origen()` con la tabla 12.1 de los requisitos (223, 221, 108, 118).

## 3. Arquitectura

### 3.1 Archivos

| Archivo | Tipo | Contenido |
|---|---|---|
| `inc/plugins/lib/objetos_catalogo.php` | Nuevo | Prefijo `opg_oc_`. (A) Reglas puras: exclusiones, categorías, vías, origen, intercambiable, rareza, plegado de texto. (B) Parámetros y URL. (C) Catálogo en memoria: preparar, filtrar, recuentos, ordenar, localizar `#ID`, grupos de página. (D) Consultas con `$db` inyectado, al final. |
| `inc/plugins/lib/objetos_catalogo_vista.php` | Nuevo | HTML puro (`opg_oc_html_*`): tarjeta, ficha, "Cómo conseguirlo", etiqueta de origen, filtros activos, paginación, resumen, estados. Al final, `opg_oc_construir($db, $entrada, $sesion)`, que devuelve las variables `oc_*` de la plantilla. |
| `op/objetos.php` | Reescrito | Esqueleto de `op/historial_objetos.php`: solo GET y HEAD (405 en otro caso), `opg_oc_construir`, `eval` de `op_objetos`. |
| `templates/One_Piece_Gaiden_Templates/op_objetos.html` | Reescrita | Estructura de `op_historial_objetos.html` y CSS `oc-*` más la copia de las reglas `ct-*` y `ho-*` que use. Sin JSON. |
| `op/objetos_unicos.php` | Reescrito | Solo redirección 301 a `/op/objetos.php`, sin cargar `global.php`. |
| `templates/One_Piece_Gaiden_Templates/header.html` | Modificada | Se quita la entrada de staff "Objetos Únicos" (líneas 618-622). |
| `tests/objetos_catalogo/` | Nuevo | `reglas.php`, `parametros.php`, `filtros.php`, `localizar.php`, `vista.php`, `no_fuga.php`, `consulta_db.php` (MySQL desechable). |

Dos librerías en lugar de una (requisito 2 habla de "una librería"): la lógica y el HTML se prueban por separado y se desarrollan en paralelo, como en el historial.

### 3.2 Qué se reutiliza sin modificar

- De `objetos_historial_vista.php`: escape (`opg_objetos_vh_h`), `_miles`, `_tiempo` (con `horas * 3600`), `_color_rareza`, `_valor_html` (salvo `tiempo_creacion`), `_etiqueta`, `_imagen_segura`, `_icono_categoria`, `_miniatura`, `_chip_marca`, `_chip_negro`, `_chip_staff`, `_nombres`, `_html_opciones`, `_html_subcategorias`, `_paginar`, `_leer_filas`, `_consultar_nombres`.
- De `objetos_cambios.php`: `opg_objetos_cambio_campos()` (etiquetas del requisito 21), `opg_objetos_clave_id`, `opg_objetos_alias_construir`, `opg_objetos_alias_resolver` (búsqueda por id anterior), `opg_objetos_visor` ("Lo tienes" y "Tienes una copia"), `opg_objetos_hist_uids`, `opg_objetos_copia_prefijo`.
- Se crean equivalentes propios (llevan URL o claves del historial): lectura de parámetros, URL, filtros activos, paginación, estados, resumen, ficha y la consulta de alias.

### 3.3 Contrato (se congela en la primera issue)

Elemento del catálogo en memoria (`opg_oc_preparar_item($fila)`):

```
id (int), objeto_id, nombre, categoria (canónica), subcategoria, tier (int), rareza (clave), imagen (url segura o ''),
berries (int), invisible (bool), fecha, pos_sql (int), oficio, intercambiable (bool),
vias: array(clave => datos)   claves: tienda | fabricacion | negro | unica  (vacío = sin vía)
origen: unica | material | negro | recompensa | ''
uids_receta: lista (solo para consultar nombres; nunca se pinta)
coincide (bool), tuyo (bool), cantidad (int), copias (int)
```

Parámetros neutros: `q=''`, `categoria=''`, `subcategoria=''`, `tier_min=''`, `tier_max=''`, `rareza=''`, `via=''`, `origen=''`, `oficio=''`, `comerciable=''`, `alcance='todos'`, `orden='categoria'`, `pagina=1`, `objeto=''`.

## 4. Consultas (máximo 5 por visita)

Todas con `opg_objetos_vh_leer_filas($db, $sql)`. Si alguna falla, estado de error sin datos en el HTML.

- **Q1. Inventario del visor** (solo con sesión): `mybb_op_inventario` del `uid` de la sesión, con `LEFT JOIN mybb_op_objetos` para `id_objeto`, `custom` y `fecha_creacion`.
- **Q2. Cabeceras de renombres** (solo con búsqueda, con `objeto=` o si el visor tiene copias con prefijo no resuelto): mismo SQL que la consulta de renombres del historial (`LEFT(log, 2000)`, marca escapada, usa `idx_hobj_log_tiempo`). No lee razón ni staff.
- **Q3. Catálogo ligero completo** (siempre):

```sql
SELECT `id`, `objeto_id`, `nombre`, `categoria`, `subcategoria`, `tier`, `imagen_id`, `imagen_avatar`, `imagen`,
       `berries`, `exclusivo`, `invisible`, `negro`, `negro_berries`, `oficio`, `nivel`, `comerciable`,
       `crafteo_usuarios`, `berriesCrafteo`, `tiempo_creacion`, `desbloquear`, `fecha_creacion`,
       ({cond_q}) AS `oc_coincide`
FROM `mybb_op_objetos`
WHERE `custom` = 0
  AND `categoria` IN ('Armas','Consumibles','Utensilios','Estructuras','Materiales','Especiales')
  AND `objeto_id` NOT IN ('LLST001','NEKA')
  AND `objeto_id` NOT LIKE 'CFF010%'
ORDER BY `categoria`, `subcategoria`, `tier`, `nombre`, `id`
```

  `{cond_q}` es `1` sin búsqueda, o `(nombre LIKE '%L%' OR objeto_id LIKE '%L%' OR descripcion LIKE '%L%' OR efecto LIKE '%L%')` con `L = escape_string_like($q)`. Con `utf8_general_ci`, `LIKE` no distingue mayúsculas ni tildes. Los textos largos se evalúan pero no se transfieren. Antes se quitan de `q` los caracteres de 4 bytes (si no, MySQL da "Illegal mix of collations").
- **Q4. Detalle de la página** (solo los ≤ 48 `id` de la página): descripción, efecto, daño, bloqueo, alcance, escalado, requisitos, espacios, `cantidadMaxima`, `editable`, y `fusion_tipo`/`engastes` **solo si el visor es staff** (no fuga estructural).
- **Q5. Nombres de `crafteo_usuarios`** de las recetas exclusivas de la página (`opg_objetos_vh_consultar_nombres`).

**Índices:** Q3 recorre unas 16.700 filas MyISAM (milisegundos); Q1 usa `idx_objeto_id` (ya existe); Q2 usa `idx_hobj_log_tiempo`. Migración opcional `docs/215_catalogo_objetos_indices.sql` (`idx_oc_custom`, `idx_oc_inv_uid`) solo si la medición supera unos 50 ms.

### 4.1 Cálculo en PHP (unas 1.200 filas)

1. `opg_oc_preparar`: vías, origen, intercambiable, rareza; `coincide` = `oc_coincide` o algún alias del id contiene `q`; `tuyo` y `copias` con `opg_objetos_visor`; duplicados de `objeto_id`: se queda el de `id` menor.
2. `opg_oc_filtrar`: todo en Y, un valor por dimensión.
3. `opg_oc_recuentos`: para cada dimensión, recuento sobre lo filtrado por todo menos esa dimensión (requisito 15).
4. `opg_oc_ordenar` (estable, desempate por `id`): categoría (orden de hoy: Consumibles, Armas, Utensilios, Estructuras, Materiales, Especiales), nombre, tier, precio de tienda (los que no se venden en tienda van al final en ambos sentidos), más recientes (`fecha_creacion` y luego `id`).
5. Paginación de 48 y `opg_oc_grupos_pagina` con "(continuación)" y "continúa en la página siguiente".

## 5. Reglas puras

| Función | Regla |
|---|---|
| `opg_oc_excluidos()` | `LLST001`, `NEKA` y prefijo `CFF010` (D-5). |
| `opg_oc_categorias()` | Lista blanca y orden de las 6 categorías; Transportes fuera (D-9). |
| `opg_oc_en_catalogo($fila)` | `custom=0`, categoría de la lista blanca (sin distinguir mayúsculas) y no excluida. Misma regla que Q3; la usa también el historial (I-7). |
| `opg_oc_es_creacion_unica($id)` | El id empieza por número. |
| `opg_oc_es_intercambiable($fila)` | `comerciable == 0` y (`tier <= 5` o subcategoría Akuma no Mi): regla de `op/intercambio.php:203` (`comerciable` está invertido). |
| `opg_oc_vias($fila)` | Creación única: solo `unica` con `intercambio` (D-12, sustituye a las demás). Si no: `tienda` si `exclusivo==0 && tier<=3` (D-11, como `op/tienda.php:57`); `fabricacion` si `oficio` no vacío (oficio, nivel, coste, horas, desbloquear, uids); `negro` si `negro==1 && 1<=tier<=5` (como `op/mercado_negro.php:83`), precio `null` si es 9.999.999. |
| `opg_oc_origen($fila, $vias)` | Prioridad: `unica` (id numérico), `material` (Materiales / Partes), `negro` (su única vía es el mercado negro), `recompensa` (sin vías), `''`. |
| `opg_oc_rareza($imagen_id)` | `gris` 1, `verde` 2, `azul` 3, `morado` 4, `dorado` 5, `arcoiris` ≥ 6, `naranja` resto. |
| `opg_oc_plegar($t)` | Minúsculas, sin tildes, espacios colapsados (comparar alias, subcategoría, oficio y ordenar por nombre). |
| `opg_oc_leer_parametros($entrada, $con_sesion)` | `q` ≤ 120 sin controles ni 4 bytes; listas fijas para `categoria`, `rareza`, `via` (`tienda`, `fabricacion`, `negro`, `ninguna`), `origen` (`unica`, `material`, `negro`, `recompensa`, `sin`), `comerciable` (`si`, `no`), `orden`, `alcance` (`mios` sin sesión activa `pide_sesion`); `subcategoria` y `oficio` por forma (nunca llegan a SQL); `tier_min`/`tier_max`/`pagina` enteros; `objeto` ≤ 255. |
| `opg_oc_url($f, $sobre)` | Omite neutros y `objeto`; página solo si > 1. |

## 6. `objetos.php#ID`, "Ver historial" y la página antigua

- El fragmento `#ID` no llega al servidor: (1) parámetro `objeto=ID` que localiza el objeto (también por id anterior con los alias), calcula su página, lo abre y lo destaca; si los filtros lo ocultan o no existe, lo avisa; (2) JavaScript mínimo que, si el `#ID` no está en la página, hace `location.replace` con `objeto=<id>` (sin bucles). Cada objeto conserva `id="{objeto_id}"`. Los enlaces nuevos usan `objetos.php?objeto=ID#ID`.
- **"Ver historial":** `/op/historial_objetos.php?q=<ID>&periodo=todo`. Limitación: la búsqueda del historial es por subcadena; un filtro exacto `objeto=` en el historial queda como mejora futura.
- **`objetos_unicos.php`:** redirección 301 sin filtro (D-1). Se publica **después** del catálogo nuevo (si no, el staff pierde la vista de los invisibles). Las guías de PunkRecords no enlazan esa página; solo el header de staff.

## 7. Seguridad, no fuga y la #34

- Solo GET y HEAD; no escribe. A SQL solo llegan `q` (con `escape_string_like`), el `uid` de la sesión y `id` enteros; el resto se valida y se compara en PHP.
- Salida escapada; imágenes por `opg_objetos_vh_imagen_segura`; `fusion_tipo` y `engastes` ni se seleccionan para quien no es staff; `crafteo_usuarios` solo como nombres; sin JSON; "Editar" solo staff.
- Pruebas de no fuga sobre la salida completa de `opg_oc_construir` con centinelas en los campos reservados, un UID raro en `crafteo_usuarios` y filas excluidas (`LLST001`, `CFF010X`, Transportes, `custom=1`).
- **La #34** incluye además `op/armas_todas.php` (envía `fusion_tipo` y `engastes`, y copias con `?incluir_custom=1`) y `op/objetos_armas_todas.php` (`SELECT *`: copias, campos reservados y UID de `crafteo_usuarios`), ambos sin sesión y sin enlaces en el código. Se tratan en su propia issue (I-11, decisión D-15). La #34 se cierra al publicar el catálogo (la parte de `op/objetos.php`).

## 8. Plantillas, publicación y riesgos

- `op_objetos` ya existe: se reescribe y `template_sync` la actualiza. Hay que subir PHP y plantilla juntos, en un momento de poco tráfico (unos 10 segundos de transición). Para deshacer: las versiones actuales están en git (descargar antes la de producción).
- `header` ya existe y se actualiza igual.
- **Riesgos:** peso cercano a 150 KB (se mide en QA); colación `_bin` (se comprueba); ids de objeto como `id` de HTML (riesgo ya existente, se mantiene por compatibilidad); mapa de familias de oficio duplicado (solo con D-14).
- **Decisiones técnicas tomadas por el PM:** DT-1 orden por precio con los no vendidos al final; DT-2 el filtro de vía no incluye "creación única" (lo cubre el de origen); DT-3 "comerciable" = regla de juego `opg_oc_es_intercambiable`; DT-4 rango de tier como `tier_min`/`tier_max`; DT-5 dos librerías; DT-7 con `objeto_id` duplicado gana el `id` menor.

## 9. Especificación visual (UI Designer)

Hereda el lenguaje del historial de objetos: misma cabecera, mismo formulario GET, mismos chips y estados. Lo nuevo es el listado en cuadrícula, la ficha desplegable y las etiquetas de origen. Prefijo de clases nuevo: `oc-` (añadir a la tabla de prefijos de `style.md`).

### 9.1 Estructura

1. **Cabecera `header.ct-cabecera`:** eyebrow "Objetos", `h1` "Catálogo de Objetos", subtítulo "Todos los objetos del juego, con su rareza, su origen y cómo conseguirlos. Pulsa un objeto para ver su ficha completa." y `nav` con "Historial de objetos" e "Historial de técnicas" (`ct-btn ct-btn--secundario`, `fa-clock-rotate-left`). La tarjeta `.ht-cta` actual desaparece (la cabecera ya enlaza al historial).
2. **`form.ct-filtros`** (GET a `/op/objetos.php`):
   - Fila principal: "Buscar objeto" (`q`, placeholder "Nombre, ID (actual o anterior) o efecto"), "Categoría" con recuentos ("Armas (126)"), "Orden" (Categoría por defecto, Nombre, Tier asc/desc, Precio de tienda asc/desc, Más recientes) y "Aplicar".
   - **Chips de origen** (`nav.ho-chips`, "Origen"): Todos, Creación única, Material de fabricación, Mercado negro, Recompensa o evento, Sin etiqueta, con recuento; activo con `aria-current`, vacío sin enlace con `aria-disabled`.
   - `details.ct-filtros-avanzados` (abierto si hay alguno activo): Subcategoría (`optgroup`), Tier desde, Tier hasta, Rareza, Vía de obtención, Oficio, "Se puede intercambiar", "Relación con mi personaje" (solo con sesión). Opciones sin resultados con `disabled`.
   - Nota de filtro (`p.ho-nota`): no válido, "Inicia sesión para ver tus objetos." o página inexistente. Chips de filtros activos con "Limpiar todos".
3. **Resumen:** "Mostrando 1 a 48 de 1.198 objetos" (con filtros, "· 1.198 en el catálogo").
4. **Listado `section.oc-listado`:** con orden por categoría, `h2.oc-categoria` ("Armas · 126", `moonGetHeavy` 20px, `border-bottom: 4px solid var(--opg-naranja)`) y `h3.oc-subcategoria` (como `.ct-grupo-fecha`), cada uno con su `ul.oc-grid`; "(continuación)" y "Esta subcategoría continúa en la página siguiente." Con otros órdenes, una sola cuadrícula plana.
5. **Paginación** (`nav.ct-paginacion`) que conserva búsqueda, filtros y orden.
6. **Script final** (sin `$` en variables): abre el `details` del `#ID` y lo resalta, `scrollIntoView({block:'nearest'})` al abrir, bloqueo del doble envío.

**Estados** (`div.ct-sin-resultados`): "Ningún objeto coincide con estos filtros." (botón "Limpiar filtros"); "No tienes ningún objeto que coincida con estos filtros."; "Todavía no tienes objetos del catálogo."; "Inicia sesión para ver tus objetos." (botón "Iniciar sesión"); error "No se pudo cargar el catálogo." con `role="alert"`; ancla sin objeto como nota "El objeto «ID» no está en el catálogo."

### 9.2 Tarjeta del listado

- `ul.oc-grid`: `grid-template-columns: repeat(auto-fill, minmax(168px,1fr)); gap:14px`; unas 6 columnas en escritorio, 4 a 768 px y **2 a ≤ 420 px**. Cada `li` contiene `details.oc-objeto` con `id="ID"`.
- El `summary` es la tarjeta (objetivo táctil amplio): franja de rareza de 6 px arriba (`::before`), miniatura 64×64 (48 a ≤ 420 px, `loading="lazy"`, `decoding="async"`, `alt=""`, icono de categoría si no hay imagen segura), nombre (`moonGetHeavy` 13px, `--opg-ciruela`, `overflow-wrap:anywhere`), subcategoría (Inter 11px), chips "Tier N" y rareza (punto de 10 px con borde de tinta y su nombre en texto), precio de tienda solo si se vende ("1.500 B", `fa-store`), etiqueta de origen si aplica, "Lo tienes" / "Tienes una copia" con sesión, chevron.
- Caja: fondo `--opg-crema-clara`, borde 2px de tinta, `--opg-radio-md`, `--opg-sombra-offset`; hover `translate(-2px,-3px)`; `:target` con `outline: 4px solid var(--opg-naranja)` y `scroll-margin-top:96px`; `prefers-reduced-motion` anula el movimiento. Desaparece el fondo marrón de los invisibles (lo sustituye la etiqueta).

### 9.3 Colores de rareza (excepción documentada)

Son colores del juego, no de interfaz: no se tokenizan en `opg-tokens.css`. Se declaran una vez en `.oc-pagina` (`--oc-rareza-1` `#808080`, `-2` `#4dfe45`, `-3` `#457bfe`, `-4` `var(--opg-morado-neon)`, `-5` `#febb46`, `-6` degradado arcoíris), con comentario en el CSS, y solo se usan en la franja de 6 px y el punto de 10 px, siempre con el nombre en texto (requisito 42). Si otra página los adopta, se pasan a tokens `--opg-rareza-*`.

### 9.4 Ficha desplegable (D-6 A)

- Abierta, `details.oc-objeto` ocupa toda la fila (`grid-column: 1 / -1`); el `summary` pasa a cabecera (miniatura 72×72, nombre 20px, chips, franja lateral de 6 px). Cuerpo `div.oc-ficha` (fondo `#fff`, `display:grid; gap:14px`).
- Orden: descripción (`.ct-valor`); dos columnas (una a ≤ 900 px): izquierda "Cómo conseguirlo" (y kits si D-14), derecha "Datos del objeto"; pie.
- **"Datos del objeto"** (`dl.oc-datos`), grupos de 112-GD con filas no vacías: Identidad (ID, categoría, subcategoría, tier, color de rareza), Combate y uso (requisitos de uso, escalado, daño, efecto, bloqueo, alcance), Precio y comercio (valor en berries, se puede intercambiar, se vende en la tienda), Inventario (espacios), Presentación (se puede personalizar) y Reservado (solo staff, `ho-chip--staff`).
- **"Cómo conseguirlo"** (`section.oc-vias`), una banda por vía (`border-left: 4px solid var(--oc-via)`, fondo `color-mix(... 8%, white)`, icono y título):

| Vía | Acento | Icono | Texto |
|---|---|---|---|
| Tienda | `--opg-verde-exito` | `fa-store` | "Se vende en la tienda por 1.500 berries." |
| Fabricación | `--opg-naranja` | `fa-hammer` | Oficio, nivel, coste ("500 berries"), tiempo ("2 h 30 min"; ≥ 999.999 h: "Tiempo de fabricación no fijado"), receta ("Se desbloquea con 40 puntos", se omite si 0). "Quién puede fabricarlo": nombres (`ul.ho-nombres`) o "Cualquier personaje con el oficio y nivel indicados." |
| Mercado negro | `--opg-marron` | `fa-mask` | "Precio en el mercado negro: 2.000.000 berries." o "Sin precio fijado". |
| Creación única | `--opg-naranja` | `fa-wand-magic-sparkles` | "Solo la puede fabricar su creador." y, si es intercambiable, "Se puede conseguir por intercambio." |
| Sin vía | `--opg-gris-bloqueado` | `fa-circle-question` | "No se puede conseguir por las vías habituales (recompensa o evento)." |

- **Pie:** "Ver historial" (todos) y "Editar" (solo staff). Avisos personales (`ho-nota--copia`): "Lo tienes en tu inventario (N copias)." o "Tienes una copia de este objeto."

### 9.5 Etiquetas de origen

| Etiqueta | Clase | Icono | Borde | Fondo |
|---|---|---|---|---|
| Creación única | `oc-origen--unica` | `fa-wand-magic-sparkles` | `--opg-naranja` | `color-mix(in srgb, var(--opg-naranja) 15%, white)` |
| Material de fabricación | `oc-origen--material` | `fa-cubes` | `--opg-azul` | `color-mix(in srgb, var(--opg-azul) 10%, white)` |
| Mercado negro | `ho-chip--negro` | `fa-mask` | `--opg-marron` | `--opg-crema-dorada` |
| Recompensa o evento | `oc-origen--recompensa` | `fa-gift` | `--opg-gris-bloqueado` | `#fff` |

Texto siempre en `--opg-ciruela`; distintas del verde de "Lo tienes" y del morado de "Tienes una copia".

### 9.6 CSS

Orden en el `<style>`: marco; copia de `ct-*`/`ho-*` usadas (V-1 B); lo nuevo `oc-*`; un `@media` por breakpoint al final (≤ 900, ≤ 700, ≤ 420). 44 px de objetivo táctil en lo interactivo; `:focus-visible` con `var(--opg-foco)`; `a.clase:link, a.clase:visited`; Font Awesome `solid` 6.4.0 de cdnjs (nunca `all.min.css`).

### 9.7 Criterios visuales comprobables

- [ ] Marco `.indice.ct-pagina.oc-pagina` y reutilización de `ct-*`/`ho-*` copiados; lo nuevo con prefijo `oc-`.
- [ ] Un `h1`, un `h2` por categoría y un `h3` por subcategoría (sin encabezados en órdenes distintos de "Categoría").
- [ ] Colores solo de tokens, `color-mix()` o `--oc-rareza-*`; literales solo `#fff`, `rgba(0,0,0,.x)` y la excepción de rareza comentada.
- [ ] Cada tarjeta muestra imagen, nombre, "Tier N", rareza en texto, subcategoría, precio solo si se vende, etiqueta de origen solo si aplica y marcas personales solo con sesión.
- [ ] El color de rareza solo aparece en la franja y el punto con borde, siempre junto a su nombre.
- [ ] Las cuatro etiquetas de origen tienen icono, texto y color propio, distintos de las marcas personales.
- [ ] Imágenes con `loading="lazy"`, `decoding="async"`, `width`, `height`, `alt=""`; URL peligrosa o ausente: icono de categoría.
- [ ] La ficha se abre con `details/summary` sin JavaScript y ocupa toda la fila; `objetos.php#ID` resalta el objeto aunque falle el script.
- [ ] Orden del cuerpo: descripción, "Cómo conseguirlo", datos, pie; filas vacías ocultas; etiquetas de 112-GD.
- [ ] "Cómo conseguirlo" con una banda por vía y los textos exactos de la sección 9.4.
- [ ] `fusion_tipo` y `engastes` solo para el staff con "Solo staff"; "Editar" solo staff; "Ver historial" para todos.
- [ ] Filtros avanzados en `details`, opciones sin resultados desactivadas, chips de filtros activos con `aria-label`, nota de filtro con el texto del requisito 13.
- [ ] Todo lo interactivo ≥ 44 px, foco visible y manejable con teclado.
- [ ] A 320 px sin desbordamiento: 2 columnas y nombres partidos con `overflow-wrap:anywhere`.

**Capturas para el usuario** (1280, 768, 375 y 320 px): listado sin sesión; con sesión y marcas; filtros avanzados abiertos con dos activos; fichas de fabricación con receta exclusiva, de tienda y fabricación, de creación única, de mercado negro y sin vía; estados sin resultados y "Mis objetos" sin sesión; vista de staff; foco de teclado; `#ID` resaltado.

**No verificado sin navegador:** recolocación de la cuadrícula al abrir una ficha (puede quedar un hueco; mitigación `scrollIntoView`); densidad a 768 px y legibilidad a 320 px; `details` en Safari de iOS; arcoíris en 6 px; `scroll-margin-top` frente a la cabecera real; contraste de los `color-mix`; lector de pantalla con chips dentro de `summary`.

## 10. Trabajo fuera del catálogo que surge del diseño

- **I-7. Coherencia del historial:** "Ver en el catálogo" con `objetos.php?objeto=ID#ID` también para los invisibles, y quitar la nota "ya no está en el catálogo público". Se publica con el catálogo.
- **I-8. Fallo del historial (ya publicado):** `tiempo_creacion` son horas; el historial lo pinta como segundos (`objetos_historial_vista.php:172-174`, `tests/objetos/vista.php:127`, `docs/112_Reglas_HistorialObjetos.md:227`). Corrección inmediata, independiente del catálogo.
- **I-11 (descartada):** restringir `op/armas_todas.php` y `op/objetos_armas_todas.php`. El usuario decidió dejarlos como están (D-15).

## 11. Decisiones nuevas para el usuario

| ID | Decisión | Opciones | Recomendación |
|---|---|---|---|
| D-14 | Mostrar los kits de fabricación en la ficha (sustituye a "Materiales necesarios", que no existe como dato) | A: sí (texto y enlace al filtro). B: no. | **Decidido: A** (2026-12-10), con visto bueno del Game Designer sobre el texto. |
| D-15 | Qué hacer con `op/armas_todas.php` y `op/objetos_armas_todas.php` (JSON públicos con campos reservados, copias y UID) | A: solo para el staff. B: quitarles los campos reservados, las copias y los UID. C: borrarlos si no se usan. | **Decidido por el usuario: dejarlos tal cual, públicos** (2026-12-10). Quedan fuera de alcance; la issue I-11 no se crea. |

## 12. Revisión 4: rediseño compacto (2026-12-10)

Tras ver la página publicada, el usuario pidió un aspecto más minimalista, todos los objetos en una página, datos al pasar el ratón y sin mercado negro (requisitos 115, sección 15: D-16 a D-19). Esta sección **sustituye** a lo que contradiga en las secciones 3 a 9 (tarjetas grandes, ficha desplegable, chips de origen, paginación de 48 y mercado negro).

### 12.1 Mercado negro fuera (D-19)
- Datos reales: 497 objetos tienen la vía `negro`; **145** tienen solo esa vía (pasan de la etiqueta "Mercado negro" a "Sin etiqueta"); 352 tienen además tienda o fabricación (solo pierden la banda). "Recompensa o evento" se queda en 219 y "Sin etiqueta" pasa de 391 a 536.
- `opg_oc_vias` conserva la vía `negro` **solo como marcador interno** (`$vias['negro'] = array()`, sin precio): así los 145 no caen en "Recompensa o evento" ni en "Sin vía conocida". La clave nunca se pinta ni es filtrable. `opg_oc_origen` devuelve `''` cuando la única vía es `negro`.
- Se eliminan: la entrada `negro` de `opg_oc_origenes()` y de `opg_oc_vias_filtro()`, el chip y la banda de la ficha, `ho-chip--negro` y `oc-via--negro` en el CSS del catálogo (el historial conserva el suyo). Una URL antigua con `origen=negro` o `via=negro` se restablece con la nota de filtro no válido.

### 12.2 Todos en una página (D-16)
- Sin paginación: `opg_oc_grupos_pagina` se sustituye por un envoltorio `opg_oc_grupos_todos`. El parámetro `pagina` se acepta y se ignora; `objeto=ID` abre el panel del objeto.
- La tarjeta es ligera (id, objeto_id, nombre, imagen, categoría, subcategoría, rareza, marcas): ya no hacen falta Q4 ni Q5 para el listado. Una visita normal pasa de 2 a 5 consultas a 1 a 3.
- Peso medido con los 1.191 objetos reales: **453 KB sin comprimir y 31 KB con gzip** (unos 380 bytes por objeto), frente a 236 KB y 21,6 KB de la página de 48. **Objetivo revisado** (requisito 31), medido sobre el listado: como máximo 600 KB sin comprimir y 40 KB comprimido (Cloudflare comprime). Medido tras la #64: 523 KB y 34 KB (la medida del arquitecto, 453 KB, no incluía todas las insignias, el `id`, el `data-id` ni los atributos de accesibilidad). Solo hay 269 URLs de imagen distintas.
- Marcado de la tarjeta: `li.oc-item > a.oc-icono.oc-icono--RAREZA#ID[data-id=N]` (miniatura de 56 px y `span.oc-nombre`); `href="/op/objetos.php?objeto=ID#ID"`. El `data-id` es el id numérico interno.
- Sin JavaScript, `objeto=ID` pinta un `li.oc-ficha-fila` (`grid-column: 1 / -1`) justo después del icono, con el panel completo. La cuadrícula usa `grid-auto-flow: row dense`.

### 12.3 Ficha bajo demanda (D-18)
- **Endpoint** `GET /op/objetos.php?ficha=<id numérico interno>` (solo GET; 405 con `Allow: GET` en otros métodos; 400 si el id no es un entero positivo de 1 a 9 cifras; 404 con cuerpo idéntico para inexistente, excluido, `custom` o categoría no permitida). Cabeceras: `Content-Type: text/html; charset=utf-8`, `Cache-Control: private, no-store, max-age=0`, `Pragma: no-cache`, `X-Content-Type-Options: nosniff`, `X-Robots-Tag: noindex`. Sin plantilla nueva: `echo` y `exit` desde `op/objetos.php` (carga `global.php` por la sesión).
- Funciones nuevas: `opg_oc_sql_condicion_catalogo($db)` (el `WHERE` de Q3, compartido con la ficha, con una prueba de que son idénticos), `opg_oc_sql_ficha($db, $id, $es_staff)` (columnas explícitas, `fusion_tipo` y `engastes` solo si staff, nunca `SELECT *`), `opg_oc_consultar_ficha($db, $id, $uid, $es_staff)`, `opg_oc_html_panel($item, $ctx)` (cabecera con miniatura, nombre y chips más la ficha existente sin cambios), `opg_oc_construir_ficha($db, $param, $sesion)` (devuelve estado, html y consultas; testable sin `header()`) y `opg_oc_cabeceras_ficha($estado)`.
- El panel del tooltip y el de la página sin JavaScript son **el mismo HTML**: la ficha pesa unos 4 KB y el CSS limita su altura.
- **JavaScript** en `jscripts/objetos_catalogo.js` (y CSS en `jscripts/objetos_catalogo.css`), cargados con `?v=`: evita el problema de `$` y `{$` de las plantillas MyBB. Comportamiento: salida temprana si no hay `fetch` o `AbortController`; delegación de eventos en `document`; panel `div.oc-panel` creado perezosamente después del enlace; ratón con 250 ms de apertura y 200 ms de cierre (el panel se mantiene abierto con el ratón encima); el clic principal sin modificadores **fija** el panel (`preventDefault`, `history.replaceState` a `?objeto=ID#ID`) y un segundo clic, Escape o un clic fuera lo cierra; táctil (`hover: none`) con panel inferior y botón "Cerrar" de 44 px; teclado (foco abre, Escape cierra y devuelve el foco, `aria-expanded`, `aria-controls`, `aria-busy`); caché de fragmentos en memoria por id (nunca en `localStorage`; se vacía en `pageshow` con `persisted`); `AbortController` al cambiar de icono; esqueleto de carga, 404 ("Este objeto ya no está en el catálogo") y error con "Reintentar".
- **Hallazgo:** `templates/One_Piece_Gaiden_Templates/headerinclude.html` (~líneas 24 a 110) tiene un manejador global para `.item-outer` y `.tooltiptext.item-tooltip`. La página nueva **no debe usar esas clases** (solo `oc-*`); una prueba falla si aparecen.

### 12.4 Especificación visual (UI Designer)
- **Cabecera mínima** (`header.ct-cabecera`, unos 64 px): `h1` "Catálogo de Objetos" a 22 px y, a la derecha, "Historial de objetos" e "Historial de técnicas" (a ≤ 520 px, solo icono con `aria-label`). Sin eyebrow ni subtítulo.
- **Barra de una fila** (`form.ct-filtros`, `flex` con `gap: 8px`, `padding: 8px 10px`): buscador (placeholder "Buscar por nombre, ID o efecto"), `select` Categoría con recuentos, `select` **Origen** (Todos, Creación única, Material de fabricación, Recompensa o evento, Sin etiqueta, con recuentos), `select` Orden, `summary` "Filtros" (con contador si hay activos) y "Aplicar". Etiquetas ocultas visualmente (`oc-sr`) con `placeholder`. El `details` abierto baja a su propia línea (`flex: 1 1 100%; order: 9`) con subcategoría, tier desde y hasta, rareza, vía (sin mercado negro), oficio, intercambiable y "Mis objetos" (solo con sesión). Sin chips de origen ni paginación. Debajo, una línea discreta: "1.191 objetos" (o "312 de 1.191 objetos") con los chips de filtros activos y el aviso "Pasa el cursor o toca un objeto para ver su ficha".
- **Cuadrícula:** `repeat(auto-fill, 84px)`; icono de **56×56 px** (48 px a ≤ 420 px) con marco de 2 px, nombre en Inter 11 px a dos líneas (alto reservado de 26 px), celda de 84×88 px (76 px en móvil). Unas 11 columnas a 1280 px, 7 a 768 px, 3 o 4 a 375 px y 3 a 320 px. `content-visibility: auto` en cada subgrupo.
- **Rareza** sin depender del color: franja de 4 px bajo el marco (`--oc-rareza`) más el nombre de la rareza en texto en el panel y un `span.oc-sr` en el enlace. **Origen** y **marcas personales**: insignias de 16 px con icono, `title` y `aria-label` (origen arriba a la derecha, "Lo tienes" y "Tienes una copia" arriba a la izquierda, ojo tachado para el staff con un invisible).
- **Panel flotante** (`position: fixed`): 320 px, cabecera con el color de rareza y el nombre, chips, descripción (máximo 6 líneas), datos, "Cómo conseguirlo" y acciones ("Ver ficha completa", "Ver historial", "Editar" solo staff). En táctil, panel inferior de hasta 70 vh. Criterios y capturas de la sección 9.7 se adaptan a este diseño.
- Se eliminan `.oc-objeto`, `.oc-resumen`, `.ho-chips`, `.ho-chip-accion`, `.oc-insignia--*` como píldoras, `.ct-paginacion` y todo lo del mercado negro.

### 12.5 Reparto en issues y publicación
Issues (en serie, porque comparten `objetos_catalogo.php`, `objetos_catalogo_vista.php`, `op/objetos.php` y `op_objetos.html`): A quitar el mercado negro; B endpoint de ficha; C listado de iconos en una página y filtro de origen como `select`; E plantilla compacta con CSS y JavaScript externos; F limpieza. Publicación sin repetir la transición con listado vacío:
1. A y B (solo PHP): la plantilla antigua sigue funcionando.
2. Subir `jscripts/objetos_catalogo.css` y `.js` con `?v=`: sin efecto mientras la plantilla antigua no los cargue.
3. C con **compatibilidad hacia atrás**: el PHP nuevo sigue definiendo todas las variables que usa la plantilla vigente (las retiradas, vacías), para que la plantilla antigua se pinte sin errores.
4. E: primero el PHP, después la plantilla, en un momento de poco tráfico.
5. F: retirar las variables de compatibilidad y el código de paginación.
Riesgos: la caché de Cloudflare sobre los fragmentos (comprobar `cf-cache-status` en `?ficha=`, con y sin sesión); 1.191 imágenes (`loading="lazy"`, `decoding="async"`, tamaño fijo, solo 269 URLs distintas); el manejador global de `headerinclude`.

