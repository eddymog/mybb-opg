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
