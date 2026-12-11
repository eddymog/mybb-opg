# Requisitos: Catálogo unificado de objetos

> Estado: **revisión 4 (2026-12-10): rediseño compacto tras ver la página publicada** (sección 15); revisión 3: decisiones del usuario del mismo día (sección 12). D-4 aplica la recomendación del PM (48 por página) salvo que el usuario diga otra cosa; D-8 es una comprobación técnica del Developer.
> Documentos relacionados: [112_Requirements_HistorialObjetos.md](112_Requirements_HistorialObjetos.md) (historial público de objetos, ya publicado), [112_Reglas_HistorialObjetos.md](112_Reglas_HistorialObjetos.md) (vías de obtención, sección 2.2), [314_ImplementationPlan_HistorialObjetos.md](314_ImplementationPlan_HistorialObjetos.md) (decisiones de transparencia, sección 0), [style.md](style.md), issue #34 (filtrar en el servidor).

## 1. Propósito

Hoy hay dos páginas con el mismo código y el mismo problema:

- `/op/objetos.php` pinta los 523 objetos visibles del catálogo (`invisible=0`).
- `/op/objetos_unicos.php` pinta los objetos invisibles (`invisible=1`), **pero solo al staff**: un jugador que entra no ve nada.

Las dos cargan **todos** los objetos del catálogo (1.198 filas, unos 600 KB) y los descartan en el navegador. No tienen buscador ni filtros, y los datos de cada objeto solo aparecen al pasar el ratón por encima, así que en el móvil o con el teclado no se pueden consultar.

Esta funcionalidad sustituye ambas por **un único catálogo** en `/op/objetos.php` que:

1. Muestra **todos** los objetos del catálogo a cualquier visitante, incluidos los invisibles (decisión del usuario del 2026-12-10, coherente con la transparencia total del historial de objetos).
2. Tiene **buscador y filtros**, y filtra **en el servidor**: el navegador solo recibe lo que se muestra.
3. Enseña en cada objeto **cómo conseguirlo** y un enlace a **su historial de cambios**.
4. Funciona igual en el móvil, con el teclado y con un lector de pantalla.

### Datos de partida (medidos en producción, 2026-12-10)

| Dato | Valor |
|---|---|
| Objetos de catálogo (`custom='0'`, sin `CFF010%`) | 1.198 |
| Visibles (`invisible=0`) que pinta hoy `objetos.php` | 523 |
| Invisibles (`invisible=1`) | 675 |
| Invisibles que se pueden conseguir (tienda, receta abierta o mercado negro) | 344 |
| Creaciones únicas (id que empieza por número) | 223 aprox. |
| Visibles por categoría | Utensilios 141, Armas 126, Consumibles 105, Especiales 97, Materiales 45, Estructuras 9, Transportes 0 |
| Visibles sin imagen | 0 |
| Peso aproximado de los datos que se envían hoy | 600 KB |

## 2. Principios

- **Un solo catálogo.** Una página, una plantilla y una librería. `objetos_unicos.php` deja de existir como página propia y redirige al catálogo (D-1).
- **Transparencia.** Todo lo que está en el catálogo se ve, salvo los campos reservados del staff (`fusion_tipo`, `engastes`), igual que en el historial.
- **El servidor decide.** Filtrar, buscar, ordenar y paginar ocurre en PHP. El navegador recibe HTML ya pintado, nunca el catálogo completo en JSON.
- **Funciona sin JavaScript.** El buscador y los filtros son un formulario `GET`; el JavaScript solo mejora (abrir fichas, recordar el scroll).
- **Mismo lenguaje visual que el historial de objetos.** Reutiliza los componentes y tokens de `style.md` y de `op_historial_objetos.html`.
- **Enlaces estables.** `objetos.php#ID` sigue funcionando, y los filtros viven en la URL para poder compartirlos.

## 3. Alcance

### 3.1 Incluido

- Página única `/op/objetos.php` con todos los objetos del catálogo.
- Buscador, filtros, orden y paginación en el servidor.
- Ficha de cada objeto que se abre al pulsar o tocar, con todos sus datos públicos.
- Bloque "Cómo conseguirlo" con las vías de obtención del objeto.
- Marca "Lo tienes" para el visitante con sesión.
- Enlace "Ver historial" de cada objeto al historial de objetos filtrado por ese objeto.
- Marca visible para los objetos que no están listados en el catálogo clásico (invisibles).
- Redirección de la URL antigua `/op/objetos_unicos.php` al catálogo (D-1).
- Enlace de edición para el staff, como hoy.

### 3.2 Fuera de alcance (primera fase)

- Las copias de los jugadores (`custom='1'`, unas 15.000 filas): no son objetos del catálogo.
- Cambiar los datos de los objetos o la marca `invisible` (es tarea del staff, no de la página).
- Comprar desde el catálogo: la página informa, no vende.
- El historial de objetos (ya publicado) y la tienda.
- Comparar dos objetos lado a lado.

## 4. Conceptos

- **Objeto de catálogo:** fila de `mybb_op_objetos` con `custom='0'` que no está excluida (sección 6, requisito 9).
- **Objeto listado / no listado:** hoy `invisible=0` significa "aparece en el listado del catálogo". Tras esta funcionalidad todos aparecen; `invisible=1` se muestra como **"No listado"** (o el nombre que decida el usuario en D-2), para que el jugador sepa que no es un objeto habitual de la tienda o del catálogo clásico.
- **Vía de obtención:** forma de conseguir el objeto, deducida de sus columnas (sección 7).
- **Creación única:** objeto cuyo id empieza por número; suele ser un objeto hecho para un personaje concreto.
- **Visor:** quien mira la página (visitante, usuario con sesión, staff).

## 5. Requisitos funcionales: página y listado

1. La página `/op/objetos.php` muestra todos los objetos de catálogo a cualquier visitante, con o sin sesión, incluidos los `invisible=1` (decisión del usuario).
2. El listado se agrupa por categoría y subcategoría en el orden de hoy (categoría, subcategoría, tier, nombre), salvo que el visor elija otro orden (requisito 16).
3. Cada objeto del listado muestra, sin necesidad de abrirlo: imagen, nombre, tier con su color de rareza, subcategoría y precio de tienda si lo tiene.
4. Cada objeto lleva, si aplica, una **etiqueta de origen** con icono y texto (nunca solo color), calculada con sus datos y no con `invisible` (D-1 y D-2, sección 12.1): "Creación única" (id que empieza por número), "Material de fabricación" (categoría Materiales, subcategoría Partes), "Mercado negro" (su única vía es el mercado negro) y "Recompensa o evento" (sin vía conocida). Un objeto sin ninguna de estas condiciones no lleva etiqueta.
5. Las creaciones únicas se muestran como cualquier objeto, con la etiqueta "Creación única" del requisito 4 (D-3 A). No se indica el creador en esta fase.
6. Para el visor con sesión, cada objeto que tiene su personaje lleva la marca "Lo tienes", y una copia propia de ese objeto lleva "Tienes una copia" (misma regla que el historial de objetos, D-7 A).
7. El staff ve en cada objeto un enlace "Editar" a `op/staff/objetos_modificar.php?objeto_id=ID`, como hoy. Nadie más lo ve.
8. `objetos.php#ID` desplaza la página al objeto y lo resalta (comportamiento actual de la #51). Si el objeto no está en la página actual por los filtros o la paginación, la página lo localiza: sin filtros activos, abre la página que lo contiene.
9. Los objetos excluidos hoy a mano en el código (`LLST001`, `NEKA` y los que empiezan por `CFF010`) siguen excluidos (D-5), pero la lista vive en una constante documentada, no repartida por el código. La categoría Transportes sigue sin pintarse, como hoy (D-9).

## 6. Requisitos funcionales: buscador, filtros, orden y paginación

10. Un buscador por texto encuentra objetos por nombre, por id (actual o anterior, usando los renombres del historial) y por descripción o efecto. No distingue mayúsculas ni tildes.
11. Filtros, combinables entre sí:
    - Categoría y subcategoría.
    - Tier (uno o un rango).
    - Rareza (color, `imagen_id`).
    - Vía de obtención: Tienda, Fabricación, Mercado negro, Sin vía conocida.
    - Origen: las cuatro etiquetas del requisito 4 y "Sin etiqueta".
    - Oficio que lo fabrica (Herrero, etc.).
    - "Mis objetos" (solo con sesión).
    - Comerciable (se puede intercambiar).
12. Todos los filtros y la búsqueda viven en la URL (`GET`), se pueden compartir y sobreviven a recargar la página.
13. Cada parámetro se valida contra una lista fija o un tipo; un valor no válido vuelve a su valor neutro y la página lo avisa ("Algún filtro de la dirección no era válido y se ha restablecido."), como en el historial de objetos.
14. Los filtros activos se muestran como chips que se quitan uno a uno, más "Limpiar todos".
15. Junto a cada opción de filtro se indica cuántos objetos quedarían (por ejemplo "Armas (126)"), calculado sobre la búsqueda y los demás filtros activos.
16. Orden: por categoría (por defecto), por nombre, por tier, por precio de tienda (ascendente y descendente), por más recientes (fecha de alta).
17. Paginación de 48 objetos por página (D-4, recomendación aplicada), que conserva búsqueda, filtros y orden. Con la agrupación por categoría, un grupo puede continuar en la página siguiente y lo indica.
18. Estados con texto claro: catálogo vacío para los filtros ("Ningún objeto coincide con estos filtros." y botón "Limpiar filtros"), "Mis objetos" sin coincidencias, "Mis objetos" sin sesión (invita a iniciar sesión) y error de lectura.
19. Un resumen encima del listado indica cuántos objetos hay ("Mostrando 1 a 48 de 1.198 objetos").

## 7. Requisitos funcionales: ficha del objeto

20. Pulsar, tocar o activar con el teclado un objeto despliega su ficha completa dentro del listado, sin cambiar de página (D-6 A). Funciona sin JavaScript (por ejemplo con `details`/`summary`) y mantiene `objetos.php#ID`.
21. La ficha muestra todos los campos públicos con las etiquetas que entiende el jugador (las de 112-GD, ya usadas en el historial): nombre, id, categoría, subcategoría, tier, rareza, descripción, requisitos de uso, escalado, daño, efecto, bloqueo, alcance, espacios, valor en berries, si se puede intercambiar y si se puede personalizar.
22. Los campos reservados (`fusion_tipo`, `engastes`) solo aparecen para el staff, con la marca "Solo staff".
23. **Cómo conseguirlo.** La ficha lista cada vía de obtención que aplica, con sus datos:
    - **Tienda:** si `exclusivo=0` y `tier <= 3`. Precio en berries.
    - **Fabricación:** si `oficio` no está vacío. Oficio, nivel de oficio, coste de fabricación (`berriesCrafteo`), tiempo (en horas y minutos), puntos para desbloquear la receta (`desbloquear`). Si la receta es exclusiva (`crafteo_usuarios` no vacío), indica quién puede fabricarlo con **nombres de personaje** (coherente con D-9 B del historial); si no, "Cualquier personaje con el oficio y nivel indicados".
    - **Mercado negro:** si `negro=1` y tier entre 1 y 5. Precio en el mercado negro (`negro_berries`; 9.999.999 se muestra "Sin precio fijado"). Público para todos, coherente con U-2 C del historial (D-7 A).
    - **Creación única** (id que empieza por número): "Creación única: solo la puede fabricar su creador." Si el objeto es comerciable, añade "Se puede conseguir por intercambio." (D-12). Esta vía sustituye a las anteriores para las creaciones únicas.
    - **Sin vía conocida:** si no aplica ninguna, el texto "No se puede conseguir por las vías habituales (recompensa o evento)."
    La regla de la tienda (`exclusivo=0` y `tier <= 3`) está confirmada por el usuario (D-11).
24. **(Sustituido por D-14.)** La relación entre materiales y objetos no existe como dato (comprobado en el diseño, 215 sección 1). En su lugar, la ficha muestra los kits de fabricación: en un objeto fabricable, "Puedes abaratar su fabricación con un kit de [familia]: −10 % por tier del kit, en coste y tiempo" y en un kit, "Abarata la fabricación de los objetos de [oficio] un [tier × 10] %", con enlaces a los filtros correspondientes. (Texto original del requisito: si la relación existe se muestra en los dos sentidos: en la ficha de un objeto fabricable, "Materiales necesarios"; en la ficha de un material, "Se usa para fabricar: ..." con enlaces a esos objetos (D-13). Si el dato no existe, la ficha no lo inventa y el requisito queda para otra fase.)
25. La ficha incluye "Ver historial", que enlaza a `/op/historial_objetos.php` filtrado por ese objeto. Si el objeto no tiene ningún cambio registrado, el enlace sigue funcionando y el historial muestra su estado vacío.
26. Para el visor con sesión, la ficha indica si lo tiene y cuántas copias propias tiene.
27. Todo texto del objeto se escapa; las imágenes con URL peligrosa (`javascript:`, `//`) no se pintan y se usa el icono de la categoría, igual que en el historial.

## 8. Página antigua de objetos únicos

28. `/op/objetos_unicos.php` deja de pintar su propio listado y responde con una redirección 301 a `/op/objetos.php` (D-1).
29. La plantilla `op_objetos_unicos` queda sin uso; no se borra de la base de datos en esta fase.
30. Los enlaces conocidos a `objetos_unicos.php` (header, guías del asistente PunkRecords) se actualizan o quedan cubiertos por la redirección.

## 9. Rendimiento

31. La página nunca envía el catálogo completo en JSON. El HTML de una página de resultados (48 objetos) debe pesar mucho menos que lo que se envía hoy (unos 600 KB de JSON). **Objetivo revisado el 2026-12-10 con datos reales de producción:** como máximo 300 KB sin comprimir y 40 KB comprimido (medido: 225 a 262 KB sin comprimir y 19 a 22 KB con gzip; el servidor va detrás de Cloudflare, que comprime). El objetivo original de 150 KB sin comprimir era una estimación del PM sin medida y se sustituye por este.
32. Como máximo 6 consultas por visita (catálogo filtrado, recuentos de filtros, inventario del visor si tiene sesión, nombres de `crafteo_usuarios` de la página, renombres para la búsqueda por id anterior).
33. Las imágenes del listado se cargan de forma diferida (`loading="lazy"`) y con tamaño fijo para no mover el diseño.
34. Si hace falta un índice nuevo para los filtros, va en una migración idempotente con su SQL inverso, como la de la #48.

## 10. Seguridad y privacidad

35. La página solo atiende `GET` y no escribe en la base de datos.
36. Ningún valor de la URL llega a SQL sin pasar por una lista fija, un entero o `escape_string`; los `LIKE` usan `escape_string_like`.
37. El HTML de un visitante no contiene `fusion_tipo`, `engastes`, la razón de un cambio ni el UID del staff. `crafteo_usuarios` se muestra como nombres, nunca como UID.
38. Cierra la issue #34: lo que antes se filtraba en el navegador ahora se filtra en el servidor.

## 11. Accesibilidad y diseño

39. Sigue `docs/style.md`: tokens `--opg-*`, sin colores sueltos salvo `#fff` y `rgba(0,0,0,.x)`, sin modo oscuro, prefijo propio de clases (propuesta: `oc-`, "objetos catálogo") y reutilización de `ct-*` y `ho-*`.
40. Objetivo táctil de 44 px y foco visible (`var(--opg-foco)`) en todo lo interactivo.
41. Funciona a 320 px de ancho sin desbordamiento horizontal.
42. El color de rareza nunca es el único indicador: el tier y la rareza también van en texto.
43. El UI Designer define los criterios visuales antes de empezar el desarrollo de la parte visible, y el usuario los valida con capturas a 1280, 768, 375 y 320 px.

## 12. Decisiones del usuario

### 12.1 Qué son los invisibles (calibración en producción, 2026-12-10)

El usuario no sabe con qué intención se marcó cada objeto como invisible. Los datos muestran que la marca mezcla cinco grupos distintos:

| Grupo | Objetos | Qué son | En algún inventario |
|---|---|---|---|
| Creación única | 223 | Inventos de jugadores: el id empieza por el UID del creador y el código de su oficio (`261INV305`, `74MED201`, `310ING301`) | 16 |
| Material de fabricación | 221 | "Partes de..." T1 a T5: 131 se venden en la tienda y 90 se fabrican | 5 |
| Mercado negro | 108 | Solo los vende el mercado negro | 58 |
| Sin vía conocida | 118 | Wazamono (55), armas "BAD" defensivas, tickets de evento, Akuma no Mi, equipo MT | 48 |
| Receta exclusiva | 5 | Objetos personalizados (Den Den Mushi, barcos de prueba) | 2 |

Conclusión: `invisible` no significa "secreto"; se usaba para no saturar el catálogo (materiales y creaciones de jugadores) y para apartar lo del mercado negro y las recompensas especiales.

**Decisión del usuario para D-1 y D-2 (2026-12-10, sustituye a las opciones de la tabla):** todos los objetos se muestran mezclados en sus categorías y cada uno lleva una **etiqueta de origen** calculada con sus datos, no con `invisible`: "Creación única" (id numérico), "Material de fabricación" (categoría Materiales, subcategoría Partes), "Mercado negro" (solo vía mercado negro), "Recompensa o evento" (sin vía conocida). Un filtro "Origen" permite ver cada grupo. `objetos_unicos.php` redirige (301) al catálogo.

Hallazgo para una fase futura: como el id de una creación única empieza por el UID del creador, se podría mostrar "Creado por X" (D-3 B), si el usuario lo quiere más adelante.

### 12.2 Tabla de decisiones


| ID | Decisión | Opciones | Recomendación del PM |
|---|---|---|---|
| D-1 | Qué pasa con `/op/objetos_unicos.php` | A: redirección 301 al catálogo con el filtro "No listados". B: redirección al catálogo sin filtro. C: borrarla. | **Decidido: B**, redirección 301 sin filtro (sección 12.1; ya no existe el concepto "No listados"). |
| D-2 | Cómo se presentan los invisibles | (sustituida por la sección 12.1) | **Decidido:** mezclados en sus categorías con etiqueta de origen y filtro "Origen". |
| D-3 | Creaciones únicas de personaje (id numérico) | A: se muestran como cualquier objeto, con la marca "Creación única". B: además, se indica de qué personaje es si se sabe. C: no se muestran. | **Decidido: A** (2026-12-10). B queda para una fase futura. |
| D-4 | Tamaño de página | 24, 48 o 96 objetos. | **48**. |
| D-5 | Objetos excluidos a mano (`LLST001`, `NEKA`, `CFF010...`) | A: siguen excluidos (lista en una constante). B: se muestran también. | **Decidido: siguen excluidos, como hoy** (2026-12-10). |
| D-6 | Cómo se abre la ficha | A: se despliega dentro del listado (sin cambiar de página). B: ventana superpuesta (modal). C: página propia por objeto. | **Decidido: A** (2026-12-10). |
| D-7 | Mercado negro en la ficha | A: público, como en el historial (U-2 C). B: solo para quien tiene acceso al mercado negro. | **Decidido: A** (2026-12-10). |
| D-8 | Materiales de fabricación | Pregunta técnica: si existen como datos (por ejemplo en `op/crafteo.php`), se muestran; si no, quedan fuera. | Lo comprueba el Developer en el diseño. |
| D-9 | Transportes (barcos del catálogo, hoy 0 visibles) | A: se muestran como una categoría más. B: fuera del catálogo. | **Decidido: como hoy, Transportes no se pinta** (2026-12-10). |
| D-10 | Objetos que parecen de prueba o internos (armas "BAD ... defensiva", "Steam Raft testing", barcos con códigos) | A: ocultarlos. B: mostrarlos. | **Decidido: B, se muestran todos** (2026-12-10), con su etiqueta de origen. |
| D-11 | Regla de la tienda | `exclusivo=0` y `tier <= 3` | **Confirmada por el usuario** (2026-12-10). |
| D-12 | "Cómo conseguirlo" de una creación única | A: "solo la puede fabricar su creador" (más "se puede conseguir por intercambio" si es comerciable). B: "por intercambio". | **Decidido: A** (2026-12-10). |
| D-13 | Materiales: "Se usa para fabricar" | A: mostrarlo si el dato existe. B: no hace falta. | **Decidido: A** (2026-12-10), sujeto a D-8. Resultado de D-8: la relación no existe; ver D-14. |
| D-14 | Kits de fabricación (los "materiales" reales: abaratan la fabricación un 10 % por tier del kit, por oficio) | A: mostrarlos en la ficha. B: no. | **Decidido: A** (2026-12-10). Sustituye al requisito 24. |
| D-15 | `op/armas_todas.php` y `op/objetos_armas_todas.php` (JSON públicos con campos reservados, copias y UID) | Restringir, recortar, borrar o dejar. | **Decidido: dejarlos como están** (2026-12-10); fuera de alcance. La #34 se cierra con este catálogo. |

## 13. Criterios de aceptación

- [ ] Un visitante sin sesión ve en `/op/objetos.php` todos los objetos de catálogo (menos los excluidos por D-5 y Transportes), incluidos los invisibles, cada uno con su etiqueta de origen si aplica.
- [ ] La página no contiene el catálogo en JSON: el HTML de una página de resultados (48 objetos) pesa como máximo 300 KB sin comprimir y 40 KB comprimido, medido con datos reales (resultado: 225 a 262 KB y 19 a 22 KB).
- [ ] Buscar por nombre, por id actual o anterior y por texto del efecto encuentra el objeto.
- [ ] Cada filtro funciona solo y combinado, vive en la URL y un valor manipulado se restablece con aviso.
- [ ] Cada objeto abre su ficha con ratón, teclado y toque, y la ficha muestra "Cómo conseguirlo" con las vías correctas para objetos de tienda, de fabricación abierta, de receta exclusiva, de mercado negro y sin vía.
- [ ] "Ver historial" lleva al historial de objetos filtrado por ese objeto.
- [ ] "Lo tienes" aparece solo con sesión y solo en los objetos del personaje.
- [ ] `objetos.php#ID` lleva al objeto y lo resalta.
- [ ] `/op/objetos_unicos.php` redirige (301) a `/op/objetos.php`.
- [ ] El HTML de un visitante no contiene `fusion_tipo`, `engastes`, razón ni UID del staff, ni UID de `crafteo_usuarios`.
- [ ] Como máximo 6 consultas por visita.
- [ ] Funciona a 320 px sin desbordamiento, con foco visible y objetivos de 44 px.
- [ ] La issue #34 queda cerrada.

## 14. Pasos acoplados previstos para el usuario

- Probablemente, una plantilla nueva o muy cambiada (`op_objetos`): como ya existe en la base de datos, `template_sync` la actualiza al subirla. Si hace falta una plantilla nueva, se crea antes con su fila en `mybb_templates` (ver AGENTS.md).
- Posible migración de índices para los filtros.
- Capturas para la revisión visual.

## 15. Revisión 4: rediseño compacto (feedback del usuario sobre la página publicada)

Con la página ya publicada, el usuario escribió (2026-12-10): "La página se ve bonita, pero me gusta más como era antes en cuanto al diseño, que era más minimalista. Siento que ahora todo es muy grande y ocupa mucho espacio, me gustaba más que al pasar el mouse se vieran un hover. Además, me gustaba cómo antes salían todos los objetos directamente, y siento que varios se mezclaron con el mercado negro, así que ignora la etiqueta de mercado negro y lo incluyas como objetos normales."

### 15.1 Decisiones (sustituyen a lo que contradigan en las secciones anteriores)

| ID | Decisión | Sustituye a |
|---|---|---|
| D-16 | **Todos los objetos en una sola página, sin paginación**, agrupados por categoría y subcategoría como la página antigua. El buscador y los filtros siguen funcionando en el servidor y reducen la lista. | D-4 y requisito 17 (paginación de 48) |
| D-17 | **Aspecto minimalista**: cuadrícula compacta de iconos pequeños con su nombre, como la página antigua; cabecera, buscador y filtros ocupan poco espacio (los chips grandes de origen se sustituyen por algo compacto). | Requisitos 3, 14 y la especificación visual 215 sección 9 en lo que se refiere a tarjetas grandes y chips |
| D-18 | **Los datos de cada objeto aparecen al pasar el ratón (hover) en escritorio y al tocar en móvil**, cargados bajo demanda desde el servidor (la página no vuelve a llevar el catálogo completo en JSON). Sin JavaScript, cada icono es un enlace a `/op/objetos.php?objeto=ID#ID`, que muestra la ficha completa. | D-6 (ficha desplegable en el listado) y requisito 20 |
| D-19 | **El mercado negro desaparece por completo del catálogo**: sin etiqueta de origen, sin filtro, sin chip y sin mención en "Cómo conseguirlo". Esos objetos se ven como cualquier otro (no como "Recompensa o evento"). | D-7, el origen "Mercado negro" (requisito 4 y sección 12.1) y la vía de mercado negro del requisito 23 |

### 15.2 Qué no cambia
Buscador y filtros en el servidor (parámetros validados), todos los objetos de catálogo incluidos los invisibles, las demás etiquetas de origen (Creación única, Material de fabricación, Recompensa o evento), la ficha con "Cómo conseguirlo" (tienda, fabricación, creación única, sin vía conocida) y los kits, "Ver historial", "Lo tienes", la no fuga de campos reservados, el escape, el límite de consultas, `objetos.php#ID`, accesibilidad (teclado, 44 px táctil, 320 px) y la redirección de `objetos_unicos.php`.

### 15.3 Efecto sobre otras páginas
- El historial de objetos no cambia: allí "Mercado negro" es el nombre de un grupo de campos (`negro` y `negro_berries`) de un registro de cambios, no una etiqueta del catálogo.
- El peso de la página cambia de naturaleza: sin paginación, la lista lleva los ~1.190 objetos como iconos ligeros, y los datos completos se piden al servidor solo cuando se necesitan. El objetivo de peso (requisito 31) pasa a medirse sobre el listado: como máximo 600 KB sin comprimir y 40 KB comprimido (medido: 523 KB y 34 KB).
