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

La individualización de agrupaciones existentes requiere inspección del esquema
y datos reales, conciliación verificable de cantidades, planes, fechas,
observaciones y evidencias, respaldo adecuado y autorización expresa antes de
escribir. No se debe atribuir una ejecución o evidencia histórica a una unidad
concreta por suposición. Hasta resolverlo, los registros existentes se conservan
y se identifican para revisión.

La migración de ciclo individual no se ha aplicado a la base habitual. Las
pruebas deben ejecutarse en un entorno aislado; la aplicación definitiva a la
base compartida requiere una autorización posterior específica.

## Fecha de referencia al registrar desde Cronograma

El alta permite declarar fecha de compra, último mantenimiento o primera fecha prevista. La fecha se guarda como anclaje del plan y su significado en `reference_kind` dentro de la regla; no se crea una ejecución histórica. Para intervalos, compra y último mantenimiento generan la próxima fecha después de un intervalo; la primera fecha prevista se conserva como primera ocurrencia. Los calendarios mantienen sus periodos existentes. Las fechas históricas declaradas no pueden estar en el futuro. Esta información se registra por plan y no constituye todavía un catálogo independiente de fechas de compra del activo. Los planes anteriores conservan su comportamiento.
