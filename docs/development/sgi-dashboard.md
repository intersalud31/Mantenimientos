# Dashboard operativo SGI

## Version vigente: resumen semestral con presentacion TI

El dashboard reutiliza exactamente los estilos de reportes TI mediante
`panel.partials.reportes-styles`, extraidos sin cambiar sus reglas. Conserva
periodo de consulta, tarjeta de cumplimiento, seis indicadores, grafico de
distribucion y actividad reciente con la misma estructura y componentes.
TI no cambia sus calculos. SGI conserva autenticacion y permisos independientes.

Parametros `anio` y `semestre` seleccionan el periodo. El servicio
`SemesterDashboardService` proyecta las reglas aprobadas sin persistirlas y
reconcilia por occurrence_key las actividades, snapshots, ventanas ajustadas,
programaciones y eventos existentes. La fecha final prevista asigna cada
ocurrencia a un solo semestre; una ejecucion anticipada o tardia no la mueve
de su periodo de exigencia. Los movimientos recientes se filtran, en cambio,
por su fecha real de registro, convertida a America/Bogota.

Indicadores:

- Equipos / activos: registros activos del catalogo; una agrupacion es un registro.
- Actividades a gestionar: cantidades autorizadas menos canceladas del periodo.
- No exigibles: activos con plan activo sin cantidad exigible en ese semestre.
  Los activos sin plan se informan aparte: no se presume que estan exentos.
- Ejecutados: cantidades ejecutadas segun el motor de eventos.
- Programados: cantidad pendiente cubierta por una programacion sin ejecucion.
- Pendientes: cantidad pendiente todavia sin programar.

Cumplimiento = ejecutado / exigible, redondeado al entero; con denominador cero
se muestra 0 %, nunca 100 % artificial. Ampliaciones, cancelaciones, ejecuciones
parciales y reversiones se reconstruyen con ActivityQuantities. No se suman
estados superpuestos: ejecutado + programado + pendiente = exigible.

El grafico usa las mismas cantidades, incluyendo canceladas como segmento
separado. A diferencia de TI no mezcla activos no exigibles con intervenciones:
un activo SGI puede requerir multiples ocurrencias y cantidades. Misma
presentacion no significa equiparar un plan a una ejecucion ni mezclar unidades.

Los enlaces de indicadores abren detalle paginado del mismo semestre en el
dashboard (`detalle`, `detalle_page`), sin enviar filtros ignorados a listados
operativos. Se conserva el seguimiento global anterior bajo Detalle de planes,
plegado inicialmente y explicitamente independiente del semestre. Sus filtros
de busqueda y estado no alteran el resumen superior.

El historial persistido sigue contando si el activo/plan se desactiva despues;
las proyecciones nuevas solo usan planes y activos actualmente activos. No se
reconstruye retroactivamente la fecha de alta/baja del catalogo porque no existe
ese historial completo. Los limites del generador se respetan; periodos fuera
del alcance se rechazan con validacion, sin truncar silenciosamente resultados.
Se conservan consultas en memoria: no se afirma rendimiento para gran escala.

Sin migraciones, nuevas dependencias ni escrituras sobre datos operativos.

Validacion de esta actualizacion (14/12/2026):

- Planificacion SGI y presentacion: 41 pruebas, 428 assertions, satisfactorias.
- Suite completa aislada: 317 pruebas, 2168 assertions; 315 satisfactorias y
  los mismos dos fallos previos de GestionEstadoMantenimientoServiceTest,
  lineas 291 y 318. No se alteraron sus expectativas.
- Sintaxis PHP y `git diff --check` sin errores; avisos LF/CRLF preexistentes.
- HTTP 200 para TI, SGI, primer semestre 2027 y detalle de ejecutados.
- Comparacion en memoria de las 36 tablas operativas antes/despues de las
  consultas: ninguna modificada. No se ejecutaron migraciones ni fixtures.
- Edge 1440/390 px: seis indicadores, grafico, tipografia, rellenos y rejilla
  iguales a TI, sin desbordamiento horizontal. En escritorio tambien coinciden
  altura del filtro y posicion de la tarjeta de cumplimiento. En movil el
  encabezado TI ocupa mas alto porque tiene notificaciones propias; no se
  trasladan notificaciones TI a SGI para forzar una igualdad artificial.
- Datos comprobados para segundo semestre 2026: 48 activos, 2 intervenciones
  exigibles, 1 ejecutada, 0 programadas pendientes, 1 sin programar, 29 activos
  con plan no exigibles y 17 sin plan activo. Cumplimiento: 50 %. Son conteos
  de esta validacion, no valores fijos ni una correccion de datos.

## Antecedente historico

Las secciones siguientes describen el dashboard global anterior y sus pruebas,
no la definicion vigente de los indicadores semestrales anteriores.

## Acceso y alcance

`GET /sgi/dashboard`, enlace Dashboard dentro de SGI. El cronograma conserva
`/sgi` y no se cambia el destino de autenticacion. El enlace de marca de SGI
lleva al dashboard. Se reutilizan layout, sidebar, iconos, colores, tarjetas,
tabla, buscador y paginacion de la aplicacion. TI conserva su dashboard separado.

Requiere autenticacion y `sgi.read` explicito; un rol administrador TI no basta.
`DashboardService` usa el mutex y la autorizacion de `SgiAccess` y reutiliza las
consultas operativas de `PlanningService`. No genera ni guarda programaciones,
eventos, propuestas o actividades al consultar; no requiere migracion.

## Significado de los indicadores

Las tarjetas principales cuentan planes activos sobre elementos activos:

- Sin programacion: no existe ninguna fila historica en `sgi_schedules` para
  ese plan, aunque su primera recurrencia todavia no entre en Proximos.
- Programados: existe al menos una programacion sin ejecucion asociada.
- Ejecutados: existe al menos una ejecucion de programacion registrada.

Un plan recurrente puede tener pendientes y ejecuciones anteriores a la vez.
Las tarjetas no son particiones exclusivas y no deben sumarse como un porcentaje
de cumplimiento. Ejecutado significa con historial, no plan terminado para siempre.
La pantalla explica esta distincion y separa planes de cantidades/ocurrencias.

Actividad operativa reproduce exactamente los listados existentes:

- Por programar: Proximos, incluyendo vencidas y el horizonte de tres meses
  calendario desde hoy en Colombia. Respeta snapshots, cantidades, cancelaciones,
  reversiones y las claves ya programadas mediante el servicio existente.
- Programadas pendientes: todas las programaciones sin ejecucion, sin filtro anual.
- Ejecuciones registradas: todo el historial de `sgi_executions`, sin filtro anual.

Estos ultimos dos conteos conservan tambien historial de planes/elementos que
posteriormente se desactiven, como sus listados. Las tarjetas de planes activos
no lo incluyen; por eso ambos niveles pueden diferir. Las ejecuciones parciales
del motor historico de cantidades no se presentan como filas nuevas del historial
de ejecucion de programaciones: cada consulta conserva su contrato actual.

El indicador separado de elementos sin plan activo no inventa planes ni suma
pinturas sin intervencion al denominador de actividades. No se agregan indicadores
anuales, semestrales ni porcentajes sin una definicion funcional adicional.

## Detalle

Tabla paginada de 20 planes, con equipo/area, intervencion/frecuencia y cantidades
de ocurrencias por programar, programadas y ejecutadas por plan. Los filtros
`estado=todos|sin_programar|programados|ejecutados` son de consulta; no estados
persistidos. El buscador `q` filtra equipo, codigo, area o ubicacion conservando
el filtro seleccionado y utiliza el componente live-search existente.

Los totales superiores son globales; busqueda y filtro afectan solo el detalle.
Los enlaces a Proximos, Programados y Ejecutados conservan el alcance de esos
modulos, no aplican filtros que sus endpoints no implementan.

## Validacion y limites

Pruebas en Docker aislado: sin escrituras al consultar, plan con varias
ocurrencias, programacion, ejecucion y nueva programacion del mismo plan,
plan futuro, elemento sin plan, inactivacion, busqueda, paginacion, entradas
invalidas, invitado, cuenta desactivada y administrador TI sin permisos SGI.

No hay consultas por cada fila: se agrupan los resultados operativos por ID
de plan. Se conserva la estrategia actual de cargar esos listados en memoria;
si el volumen crece, optimizar conjuntamente dashboard y consultas operativas
sin duplicar reglas de negocio. No se afirma rendimiento probado a gran escala.

Cierre 14/12/2026: 21 pruebas de planificacion/dashboard aprobadas, 222 aserciones.
Suite general aislada: 297 pruebas, 1962 aserciones; 295 aprobadas y los dos
fallos TI preexistentes de GestionEstadoMantenimientoServiceTest (291 y 318).
Render de navegador en 1440 y 390 px: indicadores, 20 filas por pagina,
navegacion activa y ausencia de desbordamiento de pagina comprobados.

Aplicacion habitual verificada mediante lecturas autenticadas: dashboard,
filtros, segunda pagina, cronograma y dashboard TI responden HTTP 200. Conteos
actuales: 31 planes sin programacion, cero con pendientes programados, cero
con ejecuciones, 22 ocurrencias en Proximos y 17 elementos sin plan activo.
La comparacion de las 35 tablas antes/despues de las consultas no detecto cambios
de datos. No se ejecutaron migraciones ni se crearon registros de demostracion.
