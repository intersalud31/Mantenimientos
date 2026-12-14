# ADR 0025: observaciones permanentes de activos SGI

Fecha: 2026-12-14. Propuesta funcional aprobada por el responsable.

## Decision

Cada activo tiene una pagina de observaciones e historial accesible desde
Cronograma y Ejecutados. Conserva las observaciones originales de ejecucion
en `sgi_executions.observations`; se consultan por el identificador del activo
en el snapshot inmutable de la programacion, sin copiarlas ni depender del
nombre actual o de una reasignacion posterior del plan.

Los comentarios generales se almacenan en la nueva tabla aditiva
`sgi_element_notes`, con FK restrictiva al activo, texto, categoria, identidad
y nombre del autor, fecha del servidor y UUID unico de solicitud. El servicio
no ofrece edicion ni eliminacion: las aclaraciones se agregan como entradas
nuevas. No modifica estados, cantidades, planes ni cumplimiento.

Se reutilizan `sgi.read` para consulta y `sgi.read` + `sgi.execute` para
registrar comentarios. No se heredan permisos TI. SgiAccess verifica permisos
vigentes y serializa escrituras bajo el mutex SGI existente. Comentario y
evento de auditoria se guardan en la misma transaccion; reintentos identicos
son idempotentes y reutilizar un UUID con otro texto, activo o actor se rechaza.
La auditoria referencia la nota sin duplicar el comentario completo.

## Presentacion y conservacion

Ejecutados muestra como maximo 100 caracteres; su columna final Acciones
reutiliza el menu de tres puntos TI para Ver detalle e Historial del activo.
Cronograma usa el mismo menu para Ver detalle y Editar, segun permisos.
Los nombres de equipos son texto normal, no enlaces.
El historial pagina 15 entradas, ordena por registro reciente
y permite desplegar textos extensos completos. Se preservan saltos de linea,
se escapa HTML y se ajustan palabras largas al contenedor. Limite de escritura:
16000 caracteres, validado en servidor; nunca truncamiento al persistir.

La fecha de registro es distinta de la fecha real de ejecucion y ambas son
visibles cuando corresponde. El autor autenticado es distinto del nombre
manual de quien realizo la intervencion. Las notas generales conservan una
copia del nombre del autor; las ejecuciones historicas conservan su referencia
original y muestran el nombre actual de la cuenta cuando existe.

Los activos inactivos conservan su historial. Una FK evita eliminar activos
con comentarios generales; no se alteran ni migran observaciones anteriores.
Sin la tabla nueva, las observaciones de ejecucion siguen consultables y el
formulario de comentarios generales permanece deshabilitado, con aviso.

## Activacion y limites

La migracion se valida exclusivamente en Docker de pruebas. Su aplicacion
en la base habitual requiere autorizacion especifica y respaldo adecuado.
No ejecutar `migrate:fresh`, rollbacks automaticos ni fixtures en datos reales.
No se trasladan comentarios TI ni se modifica el almacenamiento de PDF.

La conservacion en aplicacion no sustituye los respaldos: borrados manuales
en SQL, perdida del volumen o administradores de BD quedan fuera de estos
controles. No se implementan edicion versionada, borrado, adjuntos generales
ni cambios automaticos de estado.

## Resultado de esta etapa

El responsable autorizo expresamente crear la tabla sobre la base habitual
sin generar respaldo. Se aplico exclusivamente la migracion nueva en
`mantenimientos_ti_sgi`, host Docker `db`. Comparacion SHA-256 en memoria de
los registros de las 34 tablas preexistentes, excluyendo el registro de
migraciones: ninguna alterada. La tabla de notas quedo vacia; se conservo
la ejecucion SGI existente y su observacion. No se escribieron notas de prueba
ni se crearon respaldos en la base habitual.

Validaciones ejecutadas:

- SgiPlanningTest: 30 pruebas, 329 assertions, satisfactorias en Docker aislado.
- Suite completa: 312 pruebas, 2083 assertions; 310 satisfactorias y dos
  fallos previos en GestionEstadoMantenimientoServiceTest (lineas 291 y 318),
  ajenos a observaciones SGI. No se modificaron sus expectativas.
- Sintaxis PHP y `git diff --check` sin errores (avisos Git LF/CRLF previos).
- Cronograma, Ejecutados, historial y detalle de ejecucion: HTTP 200 en la
  aplicacion habitual mediante consultas sin escrituras.
- Render en Edge a 1440 y 390 px, texto largo sintetico solo en memoria:
  formulario visible, lectura desplegable y sin desbordamiento horizontal.

La excepcion de respaldo anterior corresponde solo a la autorizacion de esta
etapa, no modifica la politica de proteccion para futuras intervenciones.

Referencias: [Laravel 13 Query Builder](https://laravel.com/docs/13.x/queries)
y [validacion](https://laravel.com/docs/13.x/validation).
