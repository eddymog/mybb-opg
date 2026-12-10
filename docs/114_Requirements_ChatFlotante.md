# Requisitos: Den Den Chat flotante y progresion

> Estado: borrador consolidado para Design Plan.
> Base existente: plugin `rt_chat` y sesion autenticada de MyBB.
> Carril: grande. Incluye interfaz global, presencia, sesiones de sala,
> mensajeria, seguridad, accesibilidad, progresion y cambios en el plugin
> actual.

## 1. Proposito

Transformar el chat actual del foro en `Den Den Chat`, una experiencia flotante,
accesible desde las paginas habituales y coherente con el estilo visual de One
Piece Gaiden.

El chat debe dejar de sentirse como un bloque insertado en el indice. Cada
usuario autenticado decidira cuando entrar en la sala, aparecer como presente y
participar. La identidad seguira procediendo de MyBB y nunca se solicitara de
nuevo la contrasena del foro.

## 2. Objetivos

1. Permitir abrir y cerrar el chat sin abandonar la pagina actual.
2. Hacer que la participacion sea voluntaria mediante una sesion propia de la
   sala.
3. Mostrar presencia real y distinguir entre conectado, ausente y fuera del
   chat.
4. Conservar las capacidades utiles de `rt_chat`: permisos, baneos, limite de
   mensajes, antiflood, historial, edicion, eliminacion y susurros.
5. Mejorar la legibilidad, navegacion por teclado y experiencia movil.
6. Reducir consultas innecesarias cuando el chat esta cerrado, minimizado o en
   una pestana que no esta visible.
7. Incorporar respuestas, reacciones y progresion propia del chat, y permitir
   evolucionar posteriormente hacia menciones sin rehacer la base del sistema.

## 3. Identidad y acceso

8. La identidad del chat procede exclusivamente de la sesion autenticada de
   MyBB.
9. El chat nunca solicita usuario, correo ni contrasena dentro del panel.
10. El chat esta disponible exclusivamente para usuarios autenticados en MyBB.
11. A un visitante no autenticado no se le muestra el boton flotante, el panel,
    la presencia, los mensajes ni un acceso promocional al chat. Los endpoints
    rechazan igualmente cualquier intento directo de lectura o escritura.
12. Un usuario autenticado ve una accion del tipo `Entrar al chat como Nombre`.
13. El nombre, avatar, grupo y permisos se obtienen en el servidor. Ninguno de
    estos datos se acepta desde JavaScript como fuente de verdad.
14. Si el foro permite cambiar de cuenta o personaje, el chat utiliza la
    identidad activa en MyBB. Un cambio de identidad termina o renueva la
    sesion de sala anterior.
15. Los permisos actuales de `Core::can_view()`, `Core::can_post()`,
    `Core::can_moderate()` y los baneos siguen aplicandose en el servidor.
16. Un usuario sin permiso para escribir puede recibir un estado de solo
    lectura si la configuracion del foro permite que vea el chat.

## 4. Sesion de sala

17. Entrar al chat crea o renueva una sesion de sala vinculada al UID y a la
    sesion vigente de MyBB.
18. La sesion de sala no sustituye ni prolonga la sesion general del foro.
19. Cada lectura, envio y accion de moderacion comprueba en el servidor que la
    sesion de sala sigue activa.
20. Una sesion conserva como minimo: UID, identificador no predecible, fecha de
    entrada, ultima actividad, ultimo mensaje leido y estado de presencia.
21. El identificador de sesion no se expone en URLs ni se guarda en registros
    de auditoria.
22. Pulsar `Salir del chat` termina la sesion de sala y retira al usuario de la
    lista de presentes.
23. Cerrar o minimizar el panel no equivale a salir de la sala.
24. Cerrar la sesion de MyBB invalida inmediatamente el acceso al chat.
25. La inactividad prolongada marca primero al usuario como ausente y termina
    posteriormente la sesion de sala.
26. Los tiempos exactos de ausencia y expiracion se definen como ajustes del
    sistema. La propuesta inicial es 5 minutos para ausencia y 15 minutos para
    salida automatica.
27. Una reconexion breve de red permite recuperar la misma sesion cuando la
    sesion de MyBB y la sesion de sala siguen siendo validas.
28. La interfaz nunca presenta a un usuario como conectado basandose solo en
    que tenga abierta una pagina del foro.

## 5. Panel flotante

29. Para usuarios autenticados, el acceso principal es un control flotante
    situado en una esquina que no tape la navegacion, avisos, formularios ni
    acciones importantes del foro.
30. El panel tiene cuatro estados: cerrado, antes de entrar, abierto y
    minimizado.
31. El estado cerrado muestra un icono reconocible y, cuando corresponda, un
    contador de actividad pendiente.
32. El estado antes de entrar muestra la identidad activa, las normas breves y
    la accion para entrar en la sala.
33. El estado abierto contiene cabecera, mensajes, compositor y acceso a la
    lista de participantes.
34. El estado minimizado conserva la sesion de sala y muestra mensajes no
    leidos sin ocupar el area completa.
35. La cabecera permite minimizar, abrir la pagina completa, acceder a
    `/op/den_den_chat.php` y salir de la sala.
36. El panel conserva su estado visual durante la navegacion dentro del foro,
    salvo cuando el usuario haya salido o la sesion expire.
37. En escritorio el panel usa dimensiones estables y ajustables dentro de
    limites razonables. No cambia de tamano al recibir mensajes.
38. En movil se presenta como una hoja inferior o vista casi completa, con
    controles accesibles y sin producir desplazamiento horizontal.
39. La pagina completa existente se conserva como alternativa para sesiones
    largas, historial y moderacion.
40. El bloque actual del indice se retira o se sustituye por un acceso compacto
    cuando el panel flotante este validado.

## 6. Mensajes y lectura

41. Al entrar se muestran los mensajes recientes permitidos para el usuario.
42. Los mensajes anteriores se cargan bajo demanda al desplazarse hacia el
    inicio, sin perder la posicion visible.
43. Los mensajes consecutivos del mismo autor pueden agruparse visualmente sin
    ocultar su hora ni sus acciones.
44. Cada mensaje muestra como minimo autor, avatar, contenido y hora.
45. Los mensajes propios se distinguen de manera sutil, sin convertir el chat
    en una interfaz dominada por dos colores de burbujas.
46. Los susurros se identifican mediante texto, icono y tratamiento visual. El
    color por si solo no es suficiente.
47. Solo emisor, destinatario y personal autorizado pueden leer un susurro,
    tanto en mensajes recientes como en historial.
48. El usuario puede editar y eliminar sus mensajes dentro de las reglas
    actuales. El personal conserva sus permisos de moderacion.
49. Las acciones secundarias se agrupan en un menu compacto por mensaje.
50. Al volver al panel se muestra un separador de `Mensajes nuevos` a partir
    del ultimo mensaje leido.
51. El desplazamiento automatico solo ocurre cuando el usuario ya esta cerca
    del final. Leer mensajes antiguos no debe ser interrumpido.
52. El sistema conserva el borrador local si el panel se minimiza, se cierra
    accidentalmente o pierde conexion.
53. Los mensajes siguen pasando por el parser seguro del foro, sin HTML libre,
    imagenes o videos salvo que se habiliten expresamente.
54. Cada mensaje permite iniciar una respuesta explicita que conserva una
    referencia al mensaje original y muestra un contexto breve y accesible.
55. Una respuesta a un susurro conserva el mismo nivel de privacidad y nunca
    expone el contenido original a usuarios no autorizados.
56. Los usuarios autenticados pueden reaccionar a mensajes visibles para ellos.
    Las reacciones no conceden experiencia.
57. La interfaz muestra el nivel de chat del personaje junto a su nombre en
    cada mensaje.

## 7. Compositor

58. El compositor utiliza un campo multilínea que permite redactar mensajes
    breves sin aumentar de forma descontrolada la altura del panel.
59. `Enter` envia y `Shift + Enter` inserta una nueva linea. Esta conducta se
    comunica de forma accesible sin ocupar permanentemente espacio visual.
60. Mientras se envia un mensaje, el control evita envios duplicados.
61. Los errores de permisos, flood, sesion expirada o conexion se presentan
    junto al compositor y no mediante alertas nativas del navegador.
62. Ante un error recuperable se conserva el texto redactado.
63. El limite de longitud se indica antes de alcanzarlo y se valida de nuevo en
    el servidor.
64. El destino de un susurro queda visible y puede cancelarse antes de enviar.
65. Cuando se responde a un mensaje, el compositor muestra el autor y un
    extracto del mensaje original, con una accion clara para cancelar la
    respuesta.

## 8. Presencia

66. La cabecera muestra la cantidad de usuarios presentes, no la cantidad de
    usuarios conectados al foro.
67. Una vista desplegable muestra participantes activos y ausentes.
68. La presencia se actualiza con actividad real del panel y latidos limitados,
    no con cada movimiento del raton.
69. Un usuario puede ocultar la lista sin abandonar la sala.
70. El sistema no publica la hora exacta de entrada, IP, navegador ni otros
    datos tecnicos de los participantes.
71. Los cambios de presencia no generan mensajes automaticos en el historial
    general salvo que se habilite expresamente en el futuro.

## 9. Actualizacion y rendimiento

72. La primera version conserva el transporte HTTP del plugin y no exige un
    servidor WebSocket adicional.
73. Con el panel abierto y la pestana visible, la consulta de mensajes puede
    realizarse aproximadamente cada 3 segundos.
74. Con el panel minimizado, la frecuencia baja a un intervalo aproximado de
    15 a 30 segundos.
75. Con la pestana oculta se pausa o reduce considerablemente la consulta.
76. Fuera de una sesion de sala no se consulta continuamente el historial ni
    la presencia.
77. Volver a una pestana visible provoca una sincronizacion inmediata y despues
    recupera el intervalo normal.
78. Las respuestas transportan solo mensajes posteriores al ultimo identificador
    conocido, presencia modificada y metadatos necesarios.
79. Una perdida temporal de conexion aplica espera progresiva y ofrece una
    accion manual de reconexion.
80. El sistema evita iniciar varios ciclos de consulta para el mismo panel.
81. WebSockets o Server-Sent Events quedan como evolucion posterior y requieren
    una evaluacion separada de infraestructura, limites del hosting y coste de
    mantenimiento.

## 10. Notificaciones

82. Los mensajes no leidos se cuentan desde el ultimo mensaje leido por el
    usuario, no desde la ultima carga del navegador.
83. El contador distingue cuando sea posible entre actividad general, menciones
    y susurros.
84. El sonido esta desactivado por defecto y se puede activar desde las
    preferencias del chat.
85. La preferencia de sonido, posicion y estado minimizado se conserva por
    usuario o navegador.
86. No se solicitan permisos de notificacion del sistema operativo en la
    primera version.
87. Los avisos no revelan el contenido de susurros fuera de la sesion de sala.

## 11. Moderacion y auditoria

88. Se conservan las acciones actuales para banear, desbanear, comprobar un
    usuario y limpiar mensajes.
89. Las acciones administrativas visibles se sustituyen progresivamente por
    controles explicitos. Los comandos escritos pueden mantenerse durante la
    transicion por compatibilidad.
90. Cada accion de moderacion verifica CSRF, sesion de sala y permisos en el
    servidor.
91. Banear a un usuario invalida su sesion de sala y bloquea nuevos envios.
92. El personal puede eliminar un mensaje sin borrar mensajes ajenos por una
    seleccion incorrecta o una condicion concurrente.
93. Las acciones de moderacion generan un registro de auditoria con responsable,
    objetivo, accion y fecha, sin almacenar credenciales ni tokens.
94. Limpiar el chat requiere confirmacion explicita y no se activa mediante un
    mensaje parecido escrito por un usuario sin permisos.

## 12. Seguridad e integridad

95. Todas las mutaciones usan `POST` y validan la clave CSRF de MyBB.
96. El UID procede siempre de `$mybb->user['uid']`.
97. El servidor valida la sesion de sala, permisos, baneo, longitud, antiflood
    y destinatario en cada envio.
98. Los identificadores de mensajes y destinatarios se validan como enteros y
    se comprueba que los registros afectados correspondan a la accion.
99. La interfaz no puede conceder permisos mediante campos ocultos o datos
    enviados por el navegador.
100. La consulta de historial aplica las mismas reglas de privacidad de susurros
    que la consulta de mensajes recientes.
101. Las respuestas JSON usan un contrato estable y no incluyen errores de PHP,
    consultas SQL ni trazas en produccion.
102. La sesion de sala utiliza un identificador aleatorio suficiente y una
    comparacion segura.
103. La tabla o almacenamiento de presencia no sustituye las comprobaciones de
    sesion de MyBB.

## 13. Direccion visual

104. El chat utiliza la paleta, tipografias, bordes y sombras del foro, con una
    composicion mas ligera que las paginas principales.
105. El panel no se presenta como una tarjeta decorativa dentro de otra tarjeta.
106. La cabecera es compacta y reserva el espacio principal a la conversacion.
107. Los iconos proceden de la biblioteca disponible en el foro y cada control
     no evidente tiene nombre accesible y tooltip.
108. Los avatares tienen dimensiones estables para impedir saltos de contenido.
109. Los estados de conexion, susurro, error y moderacion no dependen solo del
     color.
110. El panel evita fondos crema extensos y mantiene contraste suficiente con
     la pagina situada detras.
111. No se usan animaciones ambientales ni adornos que compitan con los
     mensajes.

## 14. Accesibilidad

112. El control flotante, panel, mensajes y compositor se pueden manejar con
     teclado.
113. Al abrir el panel, el foco se dirige a un encabezado o control adecuado.
     Al cerrarlo, vuelve al boton flotante.
114. `Escape` minimiza o cierra la capa visual sin abandonar automaticamente la
     sesion de sala.
115. Los mensajes nuevos se anuncian de forma moderada mediante una region viva,
     sin releer todo el historial.
116. El panel mantiene foco visible, orden logico y etiquetas para lectores de
     pantalla.
117. El texto cumple WCAG AA y funciona con zoom de 200 por ciento.
118. `prefers-reduced-motion` elimina transiciones de apertura o llegada de
     mensajes que no sean esenciales.

## 15. Compatibilidad y migracion

119. La implementacion reutiliza la tabla y los mensajes existentes de
     `rt_chat` siempre que su contrato permita hacerlo con seguridad.
120. Los mensajes anteriores siguen disponibles hasta completar la nueva
     retencion de siete dias desde su fecha de creacion.
121. La pagina completa del chat continua funcionando durante la transicion.
122. El cambio al panel flotante puede activarse o revertirse sin perder
     mensajes.
123. Las plantillas activas de MyBB y sus copias en
     `templates/One_Piece_Gaiden_Templates/` permanecen sincronizadas.
124. El nuevo codigo se integra mediante hooks y no modifica `global.php`.

## 16. Fuera de alcance inicial

- Solicitar una segunda contrasena o crear cuentas exclusivas para el chat.
- Chat para visitantes sin cuenta.
- Salas privadas permanentes o canales por faccion.
- Conversaciones privadas sociales entre usuarios.
- Salas administrativas, tickets, peticiones o canales de soporte.
- Salas independientes que no sean la global, el chat contextual de un tema o
  el Muro Den Den publico de un personaje.
- Llamadas de voz o video.
- Archivos adjuntos, imagenes pegadas y previsualizaciones multimedia.
- Cifrado de extremo a extremo.
- Aplicacion movil independiente.
- Servidor WebSocket dedicado.
- Notificaciones push del sistema operativo.
- Indicador de escritura y menciones en el MVP. La arquitectura debe permitir
  agregarlos despues.
- Cosmeticos, moneda cosmetica y logros. Se contemplan como evolucion futura,
  pero no se entregan ni se muestran en la primera version.
- Clasificacion semanal. Solo existe la clasificacion historica.
- Concesion o retirada manual de experiencia.
- Registro permanente de experiencia por mensaje.

## 17. Criterios de aceptacion del MVP

125. Un visitante no ve ningun control o contenido del chat y no puede entrar,
     consultar presencia, leer ni enviar mensajes mediante los endpoints.
126. Un usuario autenticado puede entrar voluntariamente y aparece en la lista
     de presentes.
127. Sin una sesion de sala valida, los endpoints de lectura y escritura
     rechazan la operacion.
128. El usuario puede minimizar y restaurar el panel sin abandonar la sala.
129. El usuario puede salir de la sala y desaparece de presencia dentro del
     tiempo previsto.
130. Un mensaje enviado aparece una sola vez y conserva la proteccion antiflood.
131. Los susurros recientes e historicos solo son visibles para las partes
     autorizadas.
132. El contador de no leidos se actualiza y se limpia cuando los mensajes se
     leen.
133. El chat reduce o pausa consultas cuando esta minimizado, oculto o fuera de
     sesion.
134. El panel funciona sin solapamientos a 360, 768, 1024 y 1440 px.
135. Se puede completar el flujo de entrar, leer, enviar, minimizar y salir
     usando solamente teclado.
136. Los fallos de red y la expiracion de sesion muestran un estado recuperable
     y no pierden el borrador.
137. La pagina completa y el historial siguen disponibles.
138. Las pruebas cubren permisos, CSRF, expiracion, concurrencia de presencia,
     privacidad de susurros y control de consultas periodicas.

## 18. Identidad visual y superficies de Den Den Chat

139. El nombre publico del sistema es `Den Den Chat` tanto en el panel flotante
     como en su pagina dedicada.
140. El panel flotante se limita a la conversacion, presencia, compositor y
     acciones directas sobre mensajes.
141. La clasificacion, los perfiles y el progreso no se abren dentro del panel
     flotante.
142. La pagina publica de progresion se encuentra en
     `/op/den_den_chat.php` y requiere una sesion autenticada de MyBB.
143. La pagina dedicada integra en una sola vista `Mi progreso`, el Top 20
     historico y la consulta de perfiles de otros personajes.
144. La direccion visual sigue el estilo general del foro y usa detalles de
     Den Den Mushi como acentos, iconos y decoracion contenida.
145. La interfaz no simula la forma completa de un dispositivo ni sacrifica
     legibilidad por decoracion tematica.
146. El nivel del personaje se muestra junto a su nombre en mensajes, lista de
     participantes, clasificacion y perfil de chat.

## 19. Progresion y niveles

147. La progresion pertenece al personaje activo, identificado por su UID, y
     no se comparte entre cuentas o personajes vinculados.
148. Todos los personajes comienzan con cero experiencia de chat al lanzar el
     sistema.
149. Los mensajes anteriores al lanzamiento pueden conservarse durante su
     periodo de retencion, pero no conceden experiencia retroactiva.
150. Los niveles no tienen un limite maximo y pueden continuar
     indefinidamente.
151. La curva de nivel es suave al principio y se vuelve moderadamente mas
     exigente a medida que aumenta el nivel.
152. Cada nivel requiere progresivamente mas experiencia que el anterior.
153. La curva de nivel es fija y no se puede modificar desde el panel de
     configuracion, para mantener consistencia historica entre personajes.
154. El personaje puede consultar su experiencia total exacta, la experiencia
     necesaria para el siguiente nivel y su progreso actual.
155. Alcanzar un nivel produce una celebracion visible para el personaje y un
     aviso discreto para el resto de participantes.
156. El nivel mas alto alcanzado nunca disminuye.
157. Si una correccion resta experiencia, el total nunca puede quedar por
     debajo de la experiencia minima requerida para el nivel mas alto ya
     alcanzado.
158. Una correccion si puede reducir o eliminar el progreso acumulado hacia el
     siguiente nivel.
159. En la primera version los niveles no entregan cosmeticos ni logros. Estas
     recompensas quedan reservadas para una fase posterior.

## 20. Obtencion de experiencia

160. La experiencia se obtiene al participar, no simplemente al entrar o
     mantener abierto el chat.
161. La primera interaccion valida del dia concede una bonificacion diaria.
162. El dia de progresion empieza y termina a las 06:00 en la zona horaria
     `Europe/Madrid`, incluyendo los cambios de horario estacional.
163. Un mensaje valido puede conceder experiencia segun su longitud hasta un
     maximo computable de 200 caracteres.
164. Los caracteres posteriores al limite computable pueden publicarse dentro
     del limite general del chat, pero no aumentan la experiencia.
165. Una respuesta explicita valida concede ligeramente mas experiencia que un
     mensaje normal equivalente.
166. Las reacciones no conceden experiencia ni activan la bonificacion diaria.
167. Los mensajes demasiado breves, repetidos o enviados en rafagas conceden
     poca experiencia o ninguna.
168. Los mensajes consecutivos del mismo personaje sin intervencion de otro
     participante reciben una reduccion adicional.
169. La cantidad o variedad de personas con las que se conversa no forma parte
     del calculo de experiencia.
170. Los mensajes de bots, avisos automaticos y acciones de moderacion no
     conceden experiencia y no participan en la clasificacion.
171. La experiencia aplica rendimientos decrecientes a lo largo de cada dia,
     pero no tiene un limite diario absoluto.
172. Incluso tras alcanzar el tramo mas bajo de rendimiento diario, una
     interaccion valida puede seguir concediendo una cantidad reducida de
     experiencia.
173. El detalle de la formula y la experiencia concedida por cada mensaje no se
     muestran publicamente.
174. Tras una interaccion, el usuario ve actualizado su total y su progreso,
     pero no un aviso con la cantidad exacta obtenida por ese mensaje.
175. El algoritmo se ejecuta en el servidor y no confia en longitudes,
     multiplicadores o resultados calculados por JavaScript.

## 21. Retencion del chat global y correcciones

176. Los mensajes publicos y los susurros de la sala global se conservan
     durante exactamente siete dias desde su creacion.
177. Una tarea de limpieza elimina automaticamente los mensajes de la sala
     global al vencer su retencion y elimina tambien sus reacciones y metadatos
     temporales. Las respuestas conservan solo una referencia indisponible al
     mensaje original hasta que cumplan su propia retencion.
178. La expiracion automatica de un mensaje no retira la experiencia ni reduce
     las estadisticas acumuladas que produjo mientras era valido.
179. No se crea una tabla de historial permanente con una fila de experiencia
     por cada mensaje.
180. Mientras un mensaje exista, su propia fila puede conservar un campo
     pequeno con la experiencia otorgada y los datos minimos necesarios para
     recalcularla.
181. En la sala global, el metadato temporal de experiencia desaparece junto al
     mensaje al finalizar los siete dias.
182. Editar un mensaje mientras siga disponible y sea editable recalcula su
     experiencia usando el contenido nuevo.
183. El recalculo por edicion puede aumentar o reducir la experiencia, sujeto a
     las reglas vigentes y al suelo del nivel mas alto alcanzado.
184. El sistema impide obtener experiencia con un mensaje largo y conservarla
     despues de vaciar o reducir artificialmente su contenido.
185. Eliminar manualmente un mensaje propio dentro de la retencion retira su
     experiencia y ajusta los acumulados de mensajes o respuestas.
186. Eliminar un mensaje mediante moderacion aplica la misma correccion de
     experiencia y estadisticas.
187. Al eliminar manualmente un mensaje tambien se eliminan sus reacciones y se
     ajustan los acumulados de reacciones dadas y recibidas.
188. La correccion se realiza de forma atomica para que mensaje, experiencia,
     nivel y estadisticas no queden en estados incompatibles.
189. Las respuestas cuyo mensaje original haya expirado pueden conservar su
     texto hasta su propia fecha de expiracion, pero muestran que la referencia
     original ya no esta disponible.

## 22. Estadisticas, perfiles y clasificacion

190. Cada perfil de Den Den Chat muestra como minimo: nivel, experiencia total,
     progreso al siguiente nivel, mensajes validos, respuestas, dias de
     participacion, fecha de incorporacion al sistema, reacciones dadas,
     reacciones recibidas y ultima actividad de chat.
191. La ultima actividad de chat es visible para otros usuarios autenticados.
192. Las estadisticas se conservan como acumulados aunque los mensajes que las
     originaron expiren automaticamente.
193. La clasificacion es historica y publica para todos los usuarios
     autenticados con acceso a Den Den Chat.
194. La clasificacion muestra los 20 personajes con mayor progresion, ordenados
     por experiencia total y con un criterio estable para resolver empates.
195. Cada fila del Top 20 muestra posicion, personaje, nivel, experiencia total
     y progreso al siguiente nivel.
196. Si el personaje consultante no esta en el Top 20, se muestra ademas su
     posicion personal debajo de la clasificacion.
197. No existe una clasificacion semanal en la primera version.
198. El buscador de perfiles permite localizar personajes por nombre sin
     exponer datos privados de cuenta.
199. La clasificacion y los perfiles excluyen bots y cuentas tecnicas definidas
     por el sistema.

## 23. Configuracion privada del algoritmo

200. La configuracion del algoritmo de experiencia solo es accesible para el
     UID 10 y se valida en el servidor en cada solicitud.
201. La herramienta permite configurar unicamente los parametros de obtencion
     de experiencia: bonificacion diaria, peso por caracteres, ventaja de
     respuesta, rendimientos decrecientes y penalizaciones por mensajes breves,
     repetidos, en rafaga o consecutivos.
202. El maximo de 200 caracteres computables y la curva de niveles permanecen
     fijos en la primera version.
203. La herramienta no permite conceder, retirar ni editar manualmente la
     experiencia de un personaje.
204. Los cambios del algoritmo solo afectan a interacciones futuras y nunca
     recalculan mensajes o acumulados anteriores.
205. Los parametros privados no se incluyen en HTML, JavaScript, respuestas
     JSON publicas ni mensajes de error.
206. No se crea en la primera version una pagina de auditoria o historial
     detallado de experiencia para el personal.

## 24. Criterios de aceptacion de progresion

207. Un personaje nuevo comienza con cero experiencia y puede progresar con su
     primera interaccion valida.
208. Entrar al chat sin participar no modifica experiencia, nivel, dias de
     participacion ni clasificacion.
209. La bonificacion diaria se concede una sola vez entre dos cortes
     consecutivos de las 06:00 de Madrid.
210. Los rendimientos decrecientes reducen la ganancia durante el dia sin
     bloquear completamente nuevas ganancias validas.
211. Una respuesta explicita valida concede ligeramente mas experiencia que un
     mensaje normal equivalente.
212. Reaccionar, recibir una reaccion o conversar con mas personas no aumenta
     la experiencia.
213. Editar o eliminar manualmente un mensaje disponible corrige experiencia y
     estadisticas sin reducir el nivel mas alto alcanzado.
214. La limpieza automatica de la sala global al cumplir siete dias no cambia
     la experiencia ni las estadisticas acumuladas.
215. Un usuario puede consultar su total exacto y su progreso, pero no la
     formula ni la experiencia individual de cada mensaje.
216. El Top 20 y la posicion personal concuerdan con los totales persistidos y
     excluyen bots y actividad de moderacion.
217. El panel flotante no contiene el ranking, los perfiles ni el detalle de
     progresion; sus enlaces abren `/op/den_den_chat.php`.
218. Solo UID 10 puede abrir o modificar la configuracion del algoritmo, y sus
     cambios no alteran actividad historica.

## 25. Compatibilidad del lanzamiento

219. Antes de activar progresion se crea un estado inicial de cero experiencia
     para todos los personajes elegibles, sin interpretar mensajes antiguos.
220. Los mensajes existentes de la sala global permanecen visibles solo hasta
     completar su retencion de siete dias y nunca reciben experiencia
     retroactiva.
221. El despliegue puede activar por separado el panel flotante, la retencion,
     las respuestas y reacciones, y la progresion, evitando estados parciales
     visibles para el usuario.
222. La migracion define indices para retencion, respuestas, reacciones,
     clasificacion y busqueda de perfiles sin degradar el ciclo de consulta del
     chat.
223. Las tareas programadas usan la hora absoluta almacenada en la base de
     datos y calculan el corte diario con `Europe/Madrid` para manejar horario
     de verano e invierno.

## 26. Chats vinculados a temas

224. Cada tema del foro puede disponer de una sala contextual vinculada de
     forma unica a su `tid`.
225. La sala de un tema conserva sus mensajes de forma permanente y no
     participa en la limpieza de siete dias de la sala global.
226. La sala contextual se crea de forma diferida al publicar su primer mensaje
     o realizar la primera accion que necesite persistencia; visitar un tema no
     crea registros vacios.
227. Solo puede descubrir, abrir o consultar la sala quien tenga permiso actual
     para ver el tema asociado.
228. Los permisos se comprueban en el servidor en cada lectura, envio,
     respuesta, reaccion y accion de moderacion.
229. Perder acceso al tema implica perder inmediatamente acceso a su chat, sin
     revelar titulo, participantes, contador ni mensajes conservados.
230. `showthread.php` ofrece un acceso discreto al chat del tema y puede mostrar
     participantes presentes o mensajes pendientes cuando el usuario tenga
     permiso. La presencia cuenta exclusivamente sesiones activas en la sala
     contextual y no usuarios que solo esten leyendo el tema.
231. El panel flotante permite alternar entre el chat global, el chat del tema
     actual y una lista breve de salas recientes.
232. Solo se muestra una sala a la vez; cambiar de sala no abre varios paneles
     ni mezcla conversaciones.
233. La cabecera identifica claramente la sala contextual, muestra el titulo
     del tema y ofrece un enlace para volver al hilo.
234. Los mensajes y la lista de presentes pueden identificar los roles
     contextuales de autor del tema, narrador, participante y moderador.
235. Los roles contextuales son etiquetas informativas derivadas de datos del
     servidor y nunca conceden permisos adicionales por si mismos.
236. Los mensajes no leidos y la ultima posicion leida se calculan de forma
     independiente para cada sala.
237. Los mensajes del chat de un tema nunca aparecen en el historial de la sala
     global ni se copian entre salas.
238. El historial permanente se carga mediante paginacion o cursores y nunca se
     entrega completo en una sola respuesta.
239. Cerrar un tema deja su chat en modo de solo lectura, salvo para el personal
     con permisos de moderacion apropiados.
240. Reabrir el tema permite volver a escribir sin perder el historial de su
     chat.
241. Mover un tema conserva la misma sala y vuelve a evaluar los permisos de su
     nuevo foro.
242. Fusionar, eliminar o restaurar temas requiere una politica explicita para
     conservar, reasignar o archivar sus salas sin mezclar mensajes por error.
243. Las salas de temas restringidos no aparecen en buscadores, listados de
     salas recientes ni notificaciones para personas sin acceso.
244. Las respuestas dentro del chat pueden enlazar un post concreto del mismo
     tema para discutir una accion, regla o detalle sin alterar la narracion.
245. La referencia a un post muestra autor, numero de post y un extracto breve,
     y respeta los permisos y la existencia actual del contenido original.
     Esta referencia forma parte del mensaje en la sala unica del tema y nunca
     crea un chat o una sala independiente para el post.
246. La moderacion puede eliminar mensajes individuales de una sala contextual
     sin eliminar el tema ni afectar otras salas.
247. El crecimiento de las salas permanentes se controla mediante indices,
     paginacion y consultas incrementales separadas de la sala global.

## 27. Criterios de aceptacion de chats de temas

248. Un usuario con acceso a un tema puede abrir su chat desde
     `showthread.php`, escribir y regresar al chat global sin recargar la pagina.
249. Un usuario sin permiso para el tema no puede descubrir ni consultar su
     sala mediante la interfaz o los endpoints.
250. Un mensaje de la sala global desaparece al vencer siete dias, mientras que
     un mensaje del chat de un tema permanece disponible.
251. Cerrar un tema impide nuevos mensajes de usuarios normales y conserva el
     historial en modo de solo lectura.
252. Mover un tema a un foro restringido bloquea inmediatamente el chat para
     quienes pierdan permiso.
253. Abrir una sala con un historial extenso no descarga todos sus mensajes ni
     degrada el ciclo de actualizacion del chat global.
254. Los contadores, no leidos, respuestas y reacciones permanecen separados
     por sala.
255. La lista de presentes de un chat contextual no incluye usuarios que solo
     tengan abierto `showthread.php` sin haber entrado en la sala.
256. Los roles contextuales se muestran de forma consistente sin alterar los
     permisos efectivos del tema o del chat.

## 28. Muro Den Den del personaje

257. `personaje.php` incluye una seccion publica llamada `Muro Den Den` para
     que otros usuarios dejen mensajes o comentarios sobre el personaje
     mostrado.
258. El muro pertenece al personaje de la pagina y no constituye una
     conversacion privada, una peticion administrativa ni una sala social
     independiente entre usuarios.
259. Solo los usuarios autenticados que puedan consultar el personaje pueden
     leer y publicar comentarios en su muro.
260. Los comentarios del muro se conservan de forma permanente y no participan
     en la limpieza de siete dias del chat global.
261. La seccion muestra inicialmente entre cinco y diez mensajes recientes y
     carga el historial restante bajo demanda mediante paginacion o cursores.
262. Cada mensaje muestra autor, avatar, nivel de Den Den Chat, contenido y
     fecha, con dimensiones estables y sin alargar innecesariamente la pagina.
263. El propietario del personaje se identifica mediante una etiqueta
     contextual informativa que no modifica sus permisos de moderacion.
264. Los comentarios permiten respuestas y reacciones usando las mismas reglas
     de privacidad, seguridad y accesibilidad del resto de Den Den Chat.
265. Los mensajes y respuestas validos del Muro Den Den conceden experiencia,
     pueden activar la bonificacion diaria y afectan la clasificacion.
266. Publicar en el muro aplica antiflood, limites de longitud y reduccion de
     mensajes consecutivos conforme al algoritmo general de experiencia.
267. El Muro Den Den comparte con el chat global y los chats de temas el mismo
     acumulado diario y los mismos rendimientos decrecientes; visitar varios
     muros no reinicia ni multiplica la progresion.
268. Cada usuario puede editar o eliminar sus propios comentarios conforme a
     las reglas generales de edicion.
269. Editar o eliminar un mensaje del muro recalcula o retira la experiencia y
     ajusta las estadisticas mediante las reglas generales de correccion.
270. El propietario del personaje no puede editar ni eliminar comentarios
     ajenos por el mero hecho de ser propietario.
271. El personal con permisos puede moderar comentarios y la accion queda
     sujeta a las mismas comprobaciones y auditoria del chat.
272. El propietario puede cerrar temporalmente el muro a nuevos comentarios y
     volver a abrirlo sin perder su historial.
273. El propietario puede silenciar las notificaciones del muro sin ocultarlo
     ni impedir que otros usuarios comenten.
274. El propietario recibe una notificacion agrupada por comentarios nuevos,
     salvo que haya silenciado el muro.
275. Las respuestas y menciones generan notificaciones para sus destinatarios
     independientemente de la notificacion general del propietario, respetando
     las preferencias de cada usuario.
276. Los usuarios ignorados o bloqueados conforme a las reglas del foro no
     pueden publicar en el muro del personaje que los haya bloqueado.
277. Los comentarios no forman parte de los datos canonicos de la ficha y se
     presentan visualmente como conversacion de la comunidad.
278. Ocultar o restringir un personaje hace inaccesible su muro para quien ya
     no tenga permiso, sin revelar comentarios, autores ni contadores.

## 29. Criterios de aceptacion del Muro Den Den

279. Un usuario autenticado con acceso a un personaje puede publicar un
     comentario desde `personaje.php` y verlo sin recargar toda la pagina.
280. Un visitante o usuario sin permiso no puede leer, publicar ni descubrir el
     contenido del muro mediante los endpoints.
281. Publicar o responder con contenido valido en un muro puede conceder
     experiencia y modificar la clasificacion; reaccionar no concede
     experiencia.
282. La progresion obtenida en muros comparte el mismo ciclo diario y los
     rendimientos decrecientes de las demas superficies de Den Den Chat.
283. El propietario recibe notificaciones agrupadas y puede silenciarlas sin
     cerrar el muro.
284. Cerrar el muro impide nuevos comentarios y conserva visible el historial
     para quienes tengan permiso.
285. Un historial extenso se pagina y no degrada la carga inicial de
     `personaje.php`.
286. El propietario no puede modificar comentarios ajenos, mientras que el
     personal conserva las herramientas de moderacion correspondientes.

## 30. Decisiones pendientes para el Design Plan

1. Duracion definitiva para estado ausente y expiracion de la sesion.
2. Si un usuario en modo solo lectura debe aparecer como presente.
3. Posicion inicial del panel y posibilidad de moverlo.
4. Persistencia del ultimo mensaje leido: base de datos o almacenamiento
   asociado al usuario.
5. Limpieza de sesiones de sala expiradas.
6. Tratamiento exacto del cambio de cuenta mediante Account Switcher.
7. Contrato JSON y endpoints que ampliaran o sustituiran los actuales.
8. Estrategia para desplegar el panel de forma gradual sin duplicar ciclos de
   consulta.
9. Catalogo inicial de reacciones y reglas para cambiar o retirar una reaccion.
10. Ecuacion fija de la curva de niveles y criterio de desempate del Top 20.
11. Valores iniciales del algoritmo privado de experiencia y de cada tramo de
    rendimiento decreciente.
12. Si los mensajes de chats de temas conceden la misma experiencia, una
    cantidad reducida o ninguna experiencia.
13. Politica definitiva para salas de temas fusionados, eliminados o enviados
    a la papelera.
14. Si los susurros estan disponibles dentro de chats de temas o permanecen
    exclusivamente en la sala global.
15. Cantidad maxima de salas recientes visibles y criterio para ordenarlas.
16. Fuente de verdad para identificar narradores y participantes de un tema.
17. Cantidad inicial exacta de comentarios visibles en cada Muro Den Den.
18. Tratamiento del muro cuando un personaje se elimina, cambia de propietario
    o se fusiona con otro registro.
