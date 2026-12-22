# Núcleo de ciclo individual SGI

## Alcance de la etapa 1

`CycleEventHistory` es un cálculo puro, sin Laravel, SQL, archivos ni efectos
externos. El contrato descrito aquí sustituye al prototipo `IndividualCycle`.
Esta etapa cierra el cálculo y sus pruebas; no conecta el núcleo a controladores,
persistencia, formularios ni datos reales. La aplicación conserva su cálculo
operativo anterior hasta una integración autorizada y probada.

## Fechas y datos iniciales

- `anchor` admite `null`. En intervalos sin ejecuciones ni fecha conocida, el
  anclaje es necesario. Sin `start_is_first` se conserva el contrato histórico:
  enero + trimestral empieza en abril. Con el indicador booleano `true`, enero
  es la primera intervención. Véanse ADR 0018 y 0030.
- Después de ejecutar, un intervalo propone solo la siguiente ocurrencia desde
  la fecha real más reciente no revertida. Una ejecución registrada después pero
  con fecha anterior no retrocede el ciclo. Los empates se resuelven por orden
  de registro, usando la última ejecución empatada como origen.
- `lastKnownExecutionDate` es una fecha inicial conocida opcional, no un evento
  ficticio. Puede dar base a un intervalo sin anclaje. Las ejecuciones reales
  posteriores o de la misma fecha prevalecen. No se inventa un identificador de
  ejecución para esa fecha; el futuro adaptador deberá conservar su procedencia.
- `calendar` y `dates` conservan el calendario y las identidades del generador,
  aunque una ejecución sea anticipada o tardía. No se reanclan al cumplimiento.
- La compra sigue siendo opcional en este contrato. Si se informa, no puede ser
  futura ni posterior al anclaje, a la fecha conocida o a una ejecución histórica.
  La obligación de exigir compra para un alta nueva pertenece al futuro flujo
  de alta y no queda implementada por esta etapa.
- Fechas ausentes se expresan con `null`; cadenas vacías o fechas mal formadas
  son inválidas. La falta de anclaje o de parámetros de frecuencia devuelve
  `status=incomplete`, `missing_fields` y ninguna propuesta, preservando registros.
  Una frecuencia desconocida o mal formada se rechaza; no se adopta otra por defecto.

Se reutiliza `ActivityGenerator` para meses cortos, años bisiestos, claves y
periodos. Para intervalos se acota la generación al anclaje y al siguiente salto,
sin generar todo el horizonte antes de seleccionar la primera fecha. Se mantienen
los límites técnicos del generador; no se devuelven resultados parciales por un
desbordamiento. Un horizonte anterior al inicio devuelve cero propuestas.

`validUntil` incluye la fecha límite para el inicio de una ocurrencia nueva;
no recorta un periodo que empieza dentro de vigencia, conservando el contrato
de `ActivityGenerator`. No borra ni invalida por sí sola compromisos guardados.
La vigencia anterior al anclaje
es inválida. Un cumplimiento tardío posterior a la vigencia conserva su historial,
sin generar otra intervención fuera de ella.

## Historial, compromisos y reversión

Las ocurrencias y eventos deben pertenecer al elemento y plan solicitados.
Sus identificadores son cadenas no vacías, incluso cuando representan números.
No se permiten claves de ocurrencia ni identificadores de evento duplicados.
El adaptador futuro debe entregar eventos en orden de registro, nunca ordenarlos
por fecha real, y reconstruir la procedencia desde persistencia confiable.

La entrada de una ocurrencia admite `commitment=proposed|confirmed|scheduled`.
Cuando falta, se trata conservadoramente como `confirmed`. Una salida calculada
nueva es `proposed`; volver a pasar `windows` no confirma ni programa nada.
El campo de salida `executed` se reconstruye siempre desde eventos.

El replay rechaza `depends_on` y `reversed` recibidos en eventos. Deriva las
dependencias de `origin_execution_id` de la ocurrencia. El origen debe existir
en el historial, no ser la misma ocurrencia ni tener fecha posterior a su ventana.
Al ejecutar una dependiente, el origen debe estar activo y su ejecución no puede
ser posterior al cumplimiento dependiente. Los eventos futuros, las reversiones
duplicadas y las anteriores a su ejecución se rechazan.

Una ejecución con dependientes ejecutadas activas no se puede revertir hasta
revertir primero esas dependientes. Tras la reversión, una propuesta derivada
sin compromiso queda sustituida. Una ocurrencia confirmada o programada derivada
queda en conflicto y exige revisión: el núcleo conserva la fecha y no la mueve,
elimina ni convierte automáticamente en otra obligación. Las claves o procedencias
incompatibles para una misma ventana también exigen revisión para evitar duplicados.

## Salida para el futuro adaptador

- `status`: `ready`, `incomplete` o `requires_review`. `ready` puede no tener
  propuestas, por ejemplo fuera de vigencia; no es una autorización para escribir.
- `history`: replay completo, con ejecuciones activas y revertidas.
- `preserved`: todas las ocurrencias recibidas, con su cumplimiento reconstruido.
- `pending`: compromisos guardados no ejecutados y sin conflicto. Conserva también
  los que estén fuera del horizonte o vigencia; no es un listado filtrado por fecha.
- `superseded`: propuestas recibidas que ya no corresponden a este cálculo,
  incluyendo las que quedan fuera del horizonte o vigencia. Se conservan para
  inspección; esta salida no ordena eliminar registros.
- `conflicts`: registros que requieren decisión explícita. Si hay conflictos,
  `requires_review=true` y `proposed` queda vacío para impedir una escritura parcial.
- `proposed`: propuestas utilizables sin conflictos, tanto nuevas como recibidas
  que siguen siendo válidas, sin duplicar compromisos ya guardados.
- `candidate_proposals`: alternativas calculadas para inspección, incluso si
  están bloqueadas. No se deben persistir directamente.
- `windows`: unión diagnóstica de registros conservados y nuevas ventanas.
  Incluye cumplidas y propuestas sustituidas: no es una lista de pendientes.

Las pruebas cubren compatibilidad de anclajes, las tres recurrencias, ejecución
anticipada/tardía, reversiones encadenadas, propuestas frente a compromisos,
datos incompletos, compra, vigencia, identidades, metadatos y horizontes largos.
La autorización, concurrencia SQL, idempotencia persistida, compensación de PDF,
conciliación operativa e indicadores siguen pendientes de las etapas siguientes.

## Adaptador de lectura de la etapa 2

`CycleReconciliation::inspect` requiere una identidad con `sgi.read`, revalidada
mediante `SgiAccess` en la misma transacción. Lee el plan, sus actividades,
eventos, programaciones y ejecuciones; entrega el cálculo junto con incidencias,
sin cambiar datos ni archivos. La fecha prevista original, fechas ajustadas y
fecha programada se conservan separadas. No expone rutas de evidencias.

El esquema anterior no guarda el origen entre ciclos. El adaptador no lo infiere:
si hay varias ejecuciones o hay ejecuciones y compromisos adicionales, exige
revisión. También bloquea propuestas ante cantidades no individuales, eventos
de ejecución sin correspondencia, reversiones no reconstruibles o diferencias
entre actividad y programación. Los eventos de cantidad se comprueban en orden
por actividad; los cumplimientos verificables se ordenan por ID de ejecución.
Los errores de historial y datos inválidos se propagan, sin presentar resultados
parciales como válidos. Las propuestas candidatas son diagnóstico, no autorización.

Este adaptador aún no está conectado a pantallas ni a programación o ejecución.
El 22/12/2026 se consultaron solo nombre de base, host y columnas de las diez
tablas usadas: `mantenimientos_ti_sgi` en `db` contiene las columnas requeridas.
No se verificaron índices, restricciones ni datos. Antes de activar el
flujo deberá verificarse concurrencia y aislamiento, y definir
una representación persistente para procedencia y reversiones. No se ha creado
ni aplicado una migración. El archivo `tests/Isolated/CycleReconciliationTest.php`
solo puede ejecutarse con su base sintética dedicada y vacía, en una red aislada;
rechaza ejecuciones sin la marca específica y comprueba el nombre y tablas.
