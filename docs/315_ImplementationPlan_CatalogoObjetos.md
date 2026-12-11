# Catálogo unificado de objetos: plan de implementación

> Depende de: [115_Requirements_CatalogoObjetos.md](115_Requirements_CatalogoObjetos.md) (requisitos, revisión 3) y [215_DesignPlan_CatalogoObjetos.md](215_DesignPlan_CatalogoObjetos.md) (diseño técnico y visual). Modelo: [314_ImplementationPlan_HistorialObjetos.md](314_ImplementationPlan_HistorialObjetos.md).
> Estado: **completado y publicado el 2026-12-10** (#54 a #61 cerradas, además de la #34 y la #60). Pendiente del usuario: revisión visual en navegador con capturas a 1280, 768, 375 y 320 px.

## 0. Decisiones del usuario que cierran el diseño (2026-12-10)

| ID | Decisión |
|---|---|
| D-1, D-2 | Todos los objetos mezclados en sus categorías con etiqueta de origen y filtro "Origen"; `objetos_unicos.php` redirige (301) sin filtro. |
| D-3 | Creaciones únicas con la etiqueta "Creación única" (sin indicar el creador en esta fase). |
| D-4 | 48 objetos por página (recomendación aplicada). |
| D-5, D-9 | Exclusiones (`LLST001`, `NEKA`, `CFF010...`) y Transportes fuera, como hoy. |
| D-6 | Ficha desplegable dentro del listado (`details`/`summary`). |
| D-7 | Mercado negro público en la ficha. |
| D-8 | No existe relación de materiales por objeto (evidencia en 215 sección 1): el requisito 24 queda fuera. |
| D-10 | Se muestran también los objetos que parecen de prueba. |
| D-11 | Tienda = `exclusivo=0` y `tier <= 3` (confirmada). |
| D-12 | Creación única: "Solo la puede fabricar su creador" (+ "Se puede conseguir por intercambio" si es intercambiable). |
| D-13, D-14 | Se muestran los **kits** de fabricación (sustituyen a "Materiales necesarios"). |
| D-15 | `op/armas_todas.php` y `op/objetos_armas_todas.php` se quedan como están (públicos), decisión expresa del usuario. La #34 se cierra con el catálogo nuevo (su parte de `op/objetos.php`) y se anota que esas dos páginas quedan fuera de alcance. |

## 1. Orden de entrega

| Fase | Issues | Qué consigue |
|---|---|---|
| 0. Corrección independiente | #60 | El historial publicado muestra bien el tiempo de fabricación (horas). |
| A. Contrato | #54 | Reglas puras y parámetros congelados. |
| B. Lógica y vista (en paralelo) | #55, #56 | Catálogo en memoria con consultas; HTML puro de tarjeta y ficha. |
| C. Página | #57, #59 | Catálogo publicado y el historial coherente con él (se publican juntos). |
| D. Cierre | #58, #61 | Redirección de la página antigua y kits en la ficha. |

Paralelismo y archivos compartidos:
- #60 y #54 en paralelo desde el principio (archivos distintos).
- #55 (`objetos_catalogo.php`) y #56 (`objetos_catalogo_vista.php`) en paralelo tras #54.
- #59 y #60 comparten `objetos_historial_vista.php`: #59 va después de #60.
- #61 toca las dos librerías del catálogo: va después de #57.
- #58 se puede desarrollar en cualquier momento, pero se publica después de #57.

Migración de índices: no se crea issue salvo que el QA de #57 mida Q1 o Q3 por encima de unos 50 ms (215 sección 4).

## 2. Índice de issues

| Issue | Título | Carril | Interfaz | Fase | Depende de |
|---|---|---|---|---|---|
| #60 | [Historial de objetos] Mostrar el tiempo de fabricación en horas | normal | no | 0 | ninguna |
| #54 | [Catálogo de objetos] Crear el contrato y las reglas puras | normal | no | A | ninguna |
| #55 | [Catálogo de objetos] Catálogo en memoria, filtros, recuentos y consultas | normal | no | B | #54 |
| #56 | [Catálogo de objetos] HTML de la tarjeta, la ficha y los filtros | normal | sí | B | #54 |
| #57 | [Catálogo de objetos] Página y plantilla del catálogo unificado | grande | sí | C | #55, #56 |
| #59 | [Historial de objetos] Enlazar el catálogo unificado desde el historial | normal | no | C | #54, #60 (se publica con #57) |
| #58 | [Catálogo de objetos] Redirigir objetos_unicos.php y quitar su entrada del menú | trivial | sí | D | se publica después de #57 |
| #61 | [Catálogo de objetos] Mostrar los kits de fabricación en la ficha | normal | sí | D | #57 |

## 3. Texto de las issues

Cada issue lleva sus propios criterios, porque los worktrees de los agentes sí tienen `docs/` versionado, pero GitHub es la fuente de verdad.

### #60 [Historial de objetos] Mostrar el tiempo de fabricación en horas

**Carril:** normal (fallo en producción). **Interfaz:** no.

**Contexto.** En el juego, `tiempo_creacion` está en **horas** (`op/crafteo.php:622`, `* 3600.0`; `op_crafteo.html:624`). El historial de objetos publicado lo trata como segundos (`inc/plugins/lib/objetos_historial_vista.php:172-174`; `tests/objetos/vista.php:127` "10.000 s = 2 h 47 min"; `docs/112_Reglas_HistorialObjetos.md:227`), así que muestra mal ese campo. Calibración en producción (829 objetos con oficio): 0 h (175), 1 a 24 h (318), 25 a 168 h (256), 169 a 1.000 h (74) y 6 valores enormes (999.999 y 12.000.000) que son marcadores de "no fijado".

**Alcance.** `inc/plugins/lib/objetos_historial_vista.php` (formato de `tiempo_creacion`), `tests/objetos/vista.php`, y la línea de `docs/112_Reglas_HistorialObjetos.md`.

**Criterios de aceptación.**
- [ ] `tiempo_creacion` se pinta como horas: 10 → "10 h"; 30 → "1 d 6 h" o "30 h" (el formato elegido se documenta en la prueba); 0 → "Sin tiempo de fabricación" (o el texto que ya use la ficha para cero).
- [ ] Valores ≥ 999.999 se pintan "Tiempo de fabricación no fijado".
- [ ] La diferencia (`ho-delta`) de un cambio de `tiempo_creacion` usa la misma unidad.
- [ ] Las pruebas del área siguen en verde (`sh tests/run_all.sh --db --area objetos`).

**Depende de.** Ninguna. **Para el usuario.** Nada (se despliega una librería). **Reversión.** Revertir el commit y desplegar la versión anterior.

### #54 [Catálogo de objetos] Crear el contrato y las reglas puras

**Carril:** normal. **Interfaz:** no.

**Contexto.** Primera pieza del catálogo unificado (`/op/objetos.php`). Define las reglas y la forma de los datos que usan las demás issues. Requisitos 4, 5, 9, 10 a 13, 23 y sección 12 de 115; diseño 215 secciones 3.3 y 5.

**Alcance.** Crea `inc/plugins/lib/objetos_catalogo.php` (prefijo `opg_oc_`, partes A y B de 215 sección 3.1) y `tests/objetos_catalogo/reglas.php` y `parametros.php`. Puede usar `objetos_cambios.php` y `objetos_historial_vista.php` **sin modificarlas**.

**Criterios de aceptación.**
- [ ] `opg_oc_excluidos()`, `opg_oc_categorias()` (lista blanca y orden: Consumibles, Armas, Utensilios, Estructuras, Materiales, Especiales; Transportes fuera) y `opg_oc_en_catalogo($fila)` según 215 sección 5.
- [ ] `opg_oc_vias($fila)`: creación única sustituye a las demás (con `intercambio`); tienda (`exclusivo=0` y `tier<=3`); fabricación (`oficio` no vacío, con oficio, nivel, coste, horas, desbloquear y uids); mercado negro (`negro=1` y tier 1 a 5, precio `null` si 9.999.999).
- [ ] `opg_oc_origen($fila, $vias)` con la prioridad `unica`, `material` (Materiales / Partes), `negro` (única vía), `recompensa` (sin vías), `''`.
- [ ] `opg_oc_es_intercambiable($fila)`: `comerciable == 0` y (`tier <= 5` o Akuma no Mi), como `op/intercambio.php:203`.
- [ ] `opg_oc_rareza`, `opg_oc_plegar` (sin tildes ni mayúsculas), `opg_oc_preparar_item` con la estructura de 215 sección 3.3 (la lista de UID nunca se pinta).
- [ ] `opg_oc_leer_parametros($entrada, $con_sesion)` y `opg_oc_url($f, $sobre)` según 215 sección 5: valores no válidos vuelven al neutro y se marca `invalido`; `alcance=mios` sin sesión marca `pide_sesion`; `q` sin controles ni caracteres de 4 bytes; ningún parámetro de texto llega a SQL salvo `q`.
- [ ] Pruebas puras con ejemplos reales de cada origen y cada vía (incluidos `261INV305`, unas "Partes de..." de tienda y de fabricación, un objeto de mercado negro, un Wazamono sin vía, un objeto de tienda y fabricación a la vez).
- [ ] `sh tests/run_all.sh` en verde.

**Depende de.** Ninguna. **Para el usuario.** Nada. **Reversión.** Revertir el commit.

### #55 [Catálogo de objetos] Catálogo en memoria, filtros, recuentos y consultas

**Carril:** normal. **Interfaz:** no.

**Contexto.** Filtrar, contar, ordenar y paginar en el servidor (requisitos 10 a 19, 31, 32, 36). Diseño 215 secciones 4, 4.1 y 6.

**Alcance.** Amplía `inc/plugins/lib/objetos_catalogo.php` (partes C y D) y crea `tests/objetos_catalogo/filtros.php`, `localizar.php` y `consulta_db.php` (MySQL desechable, base propia).

**Criterios de aceptación.**
- [ ] Consultas Q1 a Q5 de 215 sección 4 con `$db` inyectado; como máximo 5 por visita (contadas en la prueba); Q4 solo selecciona `fusion_tipo` y `engastes` si el visor es staff; ninguna lee la razón ni el staff de la auditoría.
- [ ] La búsqueda (Q3 `oc_coincide` + alias de ids anteriores) encuentra por nombre, id actual o anterior, descripción y efecto, sin distinguir mayúsculas ni tildes; `q` con `%`, `_` o comillas no rompe ni amplía la consulta.
- [ ] `opg_oc_filtrar`, `opg_oc_recuentos` (cada dimensión contada sin su propio filtro), `opg_oc_ordenar` (estable; precio con los no vendidos al final) y `opg_oc_grupos_pagina` (continuación entre páginas), con pruebas.
- [ ] `opg_oc_localizar($resultado, $todos, $objeto, $mapa)`: página del objeto, por id actual o anterior; aviso si los filtros lo ocultan o no existe.
- [ ] Duplicados de `objeto_id`: gana el `id` menor.
- [ ] `sh tests/run_all.sh` y `sh tests/run_all.sh --db --area objetos_catalogo` en verde.

**Depende de.** #54. **Para el usuario.** Nada. **Reversión.** Revertir el commit.

### #56 [Catálogo de objetos] HTML de la tarjeta, la ficha y los filtros

**Carril:** normal. **Interfaz:** sí (criterios visuales en 215 sección 9; el UI Designer revisa antes del QA).

**Contexto.** Librería pura de HTML (requisitos 3 a 7, 14, 18 a 23, 25 a 27, 37, 39 a 42). Diseño 215 sección 9.

**Alcance.** Crea `inc/plugins/lib/objetos_catalogo_vista.php` (`opg_oc_html_*`) y `tests/objetos_catalogo/vista.php`. Reutiliza los helpers de `objetos_historial_vista.php` sin modificarlos.

**Criterios de aceptación.**
- [ ] Tarjeta (`details.oc-objeto` con `id="ID"` y `summary`) con imagen, nombre, "Tier N", rareza en texto, subcategoría, precio solo si se vende, etiqueta de origen y marcas personales, según 215 sección 9.2.
- [ ] Ficha según 215 sección 9.4: descripción, "Cómo conseguirlo" con una banda por vía y los textos exactos, "Datos del objeto" con los grupos y etiquetas de 112-GD, reservados solo con `es_staff`, pie con "Ver historial" (`/op/historial_objetos.php?q=ID&periodo=todo`) y "Editar" solo staff.
- [ ] Tiempo de fabricación en horas (≥ 999.999: "Tiempo de fabricación no fijado"); `crafteo_usuarios` como nombres ("Personaje desconocido" si falta); mercado negro 9.999.999 como "Sin precio fijado".
- [ ] Etiquetas de origen (215 sección 9.5), chips de origen, filtros activos, resumen, paginación y estados con sus textos exactos.
- [ ] Todo escapado; imagen peligrosa → icono de la categoría; sin `style=""` en línea; sin rayas largas.
- [ ] Criterios visuales 215 sección 9.7 aplicables al marcado.
- [ ] `sh tests/run_all.sh` en verde.

**Depende de.** #54. **Para el usuario.** Nada. **Reversión.** Revertir el commit.

### #57 [Catálogo de objetos] Página y plantilla del catálogo unificado

**Carril:** grande. **Interfaz:** sí (UI Designer revisa; capturas del usuario).

**Contexto.** Sustituye `op/objetos.php` y su plantilla por el catálogo unificado (todos los requisitos de 115 no cubiertos por #54 a #56). Diseño 215 secciones 3, 6, 7, 8 y 9.

**Alcance.** `opg_oc_construir` al final de `objetos_catalogo_vista.php`, `op/objetos.php` (reescrito), `templates/One_Piece_Gaiden_Templates/op_objetos.html` (reescrita, con CSS y JavaScript de `#ID`), `tests/objetos_catalogo/no_fuga.php`.

**Criterios de aceptación.**
- [ ] Solo GET y HEAD (405 en otro caso); no escribe; sin JSON en la página.
- [ ] Un visitante ve todos los objetos de catálogo (menos exclusiones y Transportes), incluidos los invisibles con su etiqueta.
- [ ] Buscador, filtros, orden y paginación de 48 en la URL; valores manipulados se restablecen con aviso.
- [ ] `objetos.php#ID` y `objetos.php?objeto=ID#ID` llevan al objeto (en su página) y lo resaltan; sin JavaScript funciona con `objeto=`.
- [ ] No fuga: el HTML de un visitante no contiene `fusion_tipo`, `engastes`, razón ni UID del staff, ni UID de `crafteo_usuarios`, ni filas excluidas (prueba con centinelas sobre la salida completa).
- [ ] Peso del HTML de una página de 48 objetos: como máximo 300 KB sin comprimir y 40 KB comprimido, medido con datos de producción (criterio revisado el 2026-12-10; el original, 150 KB, era una estimación; medido: 225 a 262 KB y 19 a 22 KB); como máximo 5 consultas.
- [ ] Criterios visuales de 215 sección 9.7; capturas del usuario a 1280, 768, 375 y 320 px.
- [ ] `sh tests/run_all.sh` y `--db --area objetos_catalogo` en verde.

**Depende de.** #55 y #56. **Para el usuario.** Paso acoplado: PHP y plantilla se suben juntos (la plantilla ya existe: `template_sync` la actualiza en unos 10 segundos). Capturas. **Reversión.** Subir las versiones anteriores de `op/objetos.php` y `op_objetos.html` (en git, descargadas de producción antes de empezar).

### #59 [Historial de objetos] Enlazar el catálogo unificado desde el historial

**Carril:** normal. **Interfaz:** no (cambia un enlace y una nota).

**Contexto.** Con el catálogo unificado, todos los objetos de catálogo están en `/op/objetos.php`. El historial hoy dice "Este objeto ya no está en el catálogo público." para los invisibles y no les pone "Ver en el catálogo" (`opg_objetos_vh_ficha_ctx`, `objetos_historial_vista.php` ~1586).

**Alcance.** `inc/plugins/lib/objetos_historial_vista.php` y sus pruebas (`tests/objetos/`).

**Criterios de aceptación.**
- [ ] "Ver en el catálogo" aparece para todo objeto que cumpla `opg_oc_en_catalogo()` (también invisibles) y enlaza a `/op/objetos.php?objeto=ID#ID`.
- [ ] La nota "ya no está en el catálogo público" solo aparece si el objeto no está en el catálogo (retirado, excluido o Transportes).
- [ ] Pruebas del historial en verde.

**Depende de.** #54 y #60 (mismo archivo). **Se publica junto con #57.** **Para el usuario.** Nada. **Reversión.** Revertir el commit.

### #58 [Catálogo de objetos] Redirigir objetos_unicos.php y quitar su entrada del menú

**Carril:** trivial. **Interfaz:** sí (una entrada del header).

**Alcance.** `op/objetos_unicos.php` (solo `header('Location: /op/objetos.php', true, 301); exit;`, sin cargar `global.php`) y `templates/One_Piece_Gaiden_Templates/header.html` (quitar el bloque de staff "Objetos Únicos", líneas ~618-622).

**Criterios de aceptación.**
- [ ] `/op/objetos_unicos.php` responde 301 a `/op/objetos.php`.
- [ ] El header ya no tiene la entrada "Objetos Únicos"; nada más del header cambia.
- [ ] `sh tests/run_all.sh` en verde.

**Depende de.** Ninguna para desarrollar; **se publica después de #57**. **Para el usuario.** El header se activa al subirlo. **Reversión.** Subir las versiones anteriores.

### #61 [Catálogo de objetos] Mostrar los kits de fabricación en la ficha

**Carril:** normal. **Interfaz:** sí.

**Contexto.** D-14: los materiales son kits opcionales que abaratan la fabricación (−10 % por tier del kit, en coste y tiempo) si su subcategoría coincide con el oficio o su familia (`oficioFamilia()` en `op/functions/op_functions.php:35-49`; `op_crafteo.html:566-616`).

**Alcance.** `objetos_catalogo.php` (copia pura del mapa de familias de oficio y regla de kits), `objetos_catalogo_vista.php` (bloque en la ficha), pruebas.

**Criterios de aceptación.**
- [ ] En un objeto fabricable: "Puedes abaratar su fabricación con un kit de [familia]: −10 % por tier del kit (de T1 a T5), en coste y en tiempo", con enlace al filtro de esos kits.
- [ ] En un kit: "Abarata la fabricación de los objetos de [oficio] un [tier × 10] %", con enlace al filtro por oficio.
- [ ] Una prueba compara la copia del mapa de familias con `oficioFamilia()` (para que no se desincronicen).
- [ ] El Game Designer valida los textos antes del QA.
- [ ] `sh tests/run_all.sh` en verde.

**Depende de.** #57. **Para el usuario.** Nada (librerías). **Reversión.** Revertir el commit.

## 4. Rediseño compacto (revisión 4, 2026-12-10)

El usuario vio la página publicada y pidió un aspecto más minimalista, todos los objetos en una página, datos al pasar el ratón y sin mercado negro (115 sección 15; 215 sección 12). Issues creadas el mismo día:

| Issue | Título | Carril | Interfaz | Depende de |
|---|---|---|---|---|
| #62 | [Catálogo de objetos] Quitar el mercado negro del catálogo | normal | no | ninguna |
| #63 | [Catálogo de objetos] Endpoint de ficha bajo demanda (?ficha=ID) | normal | no | #62 |
| #64 | [Catálogo de objetos] Listado de iconos en una sola página y filtro de origen como menú | normal | sí | #63 |
| #65 | [Catálogo de objetos] Plantilla compacta, hoja de estilo y JavaScript del panel | grande | sí | #63 y #64 |
| #66 | [Catálogo de objetos] Limpieza tras el rediseño compacto | trivial | no | #65 publicada |

Todas comparten `objetos_catalogo.php`, `objetos_catalogo_vista.php` y (la #65) la plantilla, así que van en serie. Publicación sin repetir la transición con listado vacío: #62 y #63 (solo PHP); estáticos de la #65 (sin efecto); #64 con compatibilidad hacia atrás con la plantilla vigente; #65 (primero el PHP, después la plantilla); #66.

### Estado de la #66 (limpieza, 2026-12-11)

Hecha en la rama de trabajo (pendiente de QA, merge y despliegue). Se retiraron `OPG_OC_POR_PAGINA`, `opg_oc_html_chips_origen`, `opg_oc_html_paginacion`, `opg_oc_marcar_objeto` y las variables `oc_chips_origen`, `oc_origen_oculto` y `oc_paginacion` (la plantilla publicada `op_objetos.html` ya no las lee). `opg_oc_grupos_pagina` y `opg_oc_localizar` siguen (las usan `opg_oc_grupos_todos` y la página) y ahora tienen `$por_pagina = null` (todo en una sola página). Se borraron `tests/objetos_catalogo/compat_plantilla.php` y la plantilla congelada anterior a la #65. `docs/style.md` documenta el patrón y el prefijo `oc-`.

**Medición final** (datos sintéticos, 893 objetos que pasan la regla del catálogo de 1.191 filas generadas, sin acceso a producción): HTML de las variables `oc_*` de 362.633 bytes sin comprimir (unos 406 bytes por objeto, proyectable a unos 484 KB con 1.191 objetos) y 14.933 bytes con gzip (la muestra es repetitiva, así que el gzip real será mayor; la medida con datos reales fue 34 KB tras la #64); 1 consulta para un visitante (Q3). La comprobación de `cf-cache-status` de `?ficha=ID` la hace el Orchestrator.

