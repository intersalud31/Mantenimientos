# SGI: fechas independientes para cada equipo o activo

## Decisión del responsable

Cada equipo o activo debe tener identidad propia y un ciclo de fechas
independiente para cada uno de sus planes de intervención. Esta decisión
sustituye las referencias anteriores que autorizaban conjuntos o planes por
cantidad como modalidad funcional futura. Los registros agrupados existentes
siguen siendo históricos que deben conservarse; esta decisión no autoriza
modificarlos ni dividirlos automáticamente.

## Por qué se realiza el cambio

Un plan compartido por una cantidad de unidades no permite saber con precisión
cuándo se programó o ejecutó la intervención de cada equipo. Tampoco permite
calcular su próxima fecha desde su propio cumplimiento, ni asociar sin
ambigüedad observaciones, evidencias y reversiones a cada unidad. El objetivo
es que la historia y las fechas de un equipo no cambien las de otro equipo,
ni las de otro plan del mismo equipo.

## Requisitos solicitados

1. Cada equipo o activo físico tiene un registro individual estable. El alta
   conjunta en una misma solicitud crea una identidad por unidad; no crea un
   elemento agrupado con un ciclo compartido. Los códigos físicos son opcionales.
2. Cada plan de un equipo tiene su propia recurrencia, programación, ejecuciones
   y próximas fechas. Inspecciones, mantenimientos preventivos y demás
   intervenciones admitidas siguen las reglas funcionales aprobadas para su plan.
3. Los intervalos calculan la siguiente ocurrencia desde la última ejecución
   real vigente. Las modalidades de calendario y fechas exactas conservan sus
   ventanas aprobadas. Las demás reglas y límites están en el ADR 0029.
4. Cada ejecución conserva fecha real, responsable, observaciones, evidencia
   cuando exista y trazabilidad. La reversión es autorizada y transaccional;
   conserva la ejecución y la evidencia, respeta dependencias y señala los
   compromisos posteriores que requieran revisión.
5. Las programaciones existentes se concilian explícitamente. Las consultas,
   indicadores e interfaces deben representar los ciclos individuales y señalar
   los casos ambiguos sin inventar datos ni presentar cálculos parciales como
   completos.
6. Las actividades propias de una ubicación conservan su identidad y su plan;
   esta decisión no autoriza convertirlas en equipos ni alterar su historial.
7. TI permanece fuera del alcance. Se conservan los permisos SGI, la validación
   del servidor, la protección de archivos y la separación funcional existente.

## Estado comprobado y trabajo pendiente

El núcleo, la persistencia preparada y parte de la integración individual se
describen en el ADR 0029. La implementación no está terminada: el código actual
todavía admite registros históricos con `mode=quantity`. Se retiró la opción de
crear conjuntos desde Cronograma y el servicio de alta rechaza `entry_kind=group`;
esto no elimina los componentes históricos por cantidad. Las consultas,
indicadores, formularios y pruebas restantes deben adaptarse progresivamente.

Los conjuntos históricos siguen siendo consultables, pero ya no se permite
ajustar su cantidad ni ampliar sus planes mediante la ficha o la ruta anterior.
Los equipos nuevos se registran individualmente desde Cronograma; esta medida
no convierte ni modifica los registros agrupados existentes.

La individualización de agrupaciones existentes requiere inspección del esquema
y datos reales, conciliación verificable de cantidades, planes, fechas,
observaciones y evidencias, respaldo adecuado y autorización expresa antes de
escribir. No se debe atribuir una ejecución o evidencia histórica a una unidad
concreta por suposición. Hasta resolverlo, los registros existentes se conservan
y se identifican para revisión.

La migración de ciclo individual se aplicó a la base habitual el 23/12/2026,
con autorización del responsable; véase el ADR 0029. Las pruebas deben seguir
ejecutándose en un entorno aislado y no se declara concluida la conciliación.

## Fecha inicial de referencia

Para una nueva alta física desde Cronograma se selecciona si la fecha corresponde
a la compra o al último mantenimiento conocido. La fecha no puede ser futura.
Se conserva su tipo en el plan y se calcula la próxima intervención según la
frecuencia; un último mantenimiento conocido no crea una ejecución ficticia.
Los planes anteriores conservan su fecha, regla y procedencia desconocida. Las
actividades de ubicación mantienen su primera fecha prevista anterior. La nueva
migración agrega únicamente la procedencia nullable, sin modificar registros
históricos. La integración se probó en la base sintética; el 23/12/2026 se
aplicó la migración a `mantenimientos_ti_sgi` con respaldo previo. Se verificó
que los 35 planes existentes conservaron la procedencia nula y que el login
respondió HTTP 200. El respaldo no se ha restaurado ni acredita recuperación.

Al conciliar ciclos, `initial_reference_type` tiene prioridad. Si está vacío,
se reconocen las procedencias históricas `purchase` y `last_maintenance` de
`rule.reference_kind`; `first_due` conserva su comportamiento anterior. Esta
lectura no modifica registros ni crea ejecuciones.

En la asignación múltiple de planes a equipos existentes, el responsable permite
fechas de referencia futuras, comunes o individuales. Se usan como anclaje para
calcular el ciclo y no se presentan como una compra o ejecución ya ocurrida
mientras sean posteriores a la fecha consultada. Esta excepción no cambia la
validación de fecha de las demás altas ni crea ejecuciones históricas.

Si una instalación anterior aún no dispone de la columna
`initial_reference_type`, el alta conserva temporalmente la procedencia en
`rule.reference_kind` (`purchase` o `last_maintenance`). Cuando la columna
existe se utiliza como mecanismo principal; los valores anteriores en la regla
siguen siendo interpretados si la columna es nula. Esta compatibilidad no aplica
migraciones ni modifica planes preexistentes.

## Indicadores por mes

El resumen SGI atribuye cada intervención al mes de su fecha límite prevista.
La programación incluye las intervenciones con programación, aunque ya se
ejecutaron; el cumplimiento a tiempo exige una ejecución vigente con fecha real
no posterior a esa fecha límite. Las ejecuciones realizadas se cuentan por fecha
real, y se identifican las posteriores a su plazo. Una ejecución tardía no
incrementa el cumplimiento a tiempo de su mes de origen ni el del mes en que se
realizó. Los porcentajes anuales se calculan sobre las sumas mensuales, no sobre
el promedio de porcentajes. Sin intervenciones previstas no hay porcentaje.

El informe refleja el estado vigente, no un cierre histórico congelado. Los
eventos históricos de ejecución sin fecha verificable se advierten y no se
atribuyen a una fecha supuesta. Las reversiones se excluyen; los planes cuyo
ciclo requiere revisión mantienen el aviso de proyecciones incompletas. En ciclos
por intervalo solo se proyecta la siguiente fecha, sin inventar ejecuciones
futuras. Esta decisión no modifica los indicadores TI ni los registros.
