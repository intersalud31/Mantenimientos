# ADR 0017: campos del cronograma SGI-FOR-015

Actualizacion 14/12/2026: ADR 0024 autoriza la primera carga del Excel y retira
el responsable interno de la captura, conservando valores historicos. Las
descripciones de `Sin asignar` y de no importar filas corresponden al estado
anterior, no a la decision vigente.

## Decision

Se adapta el cronograma a los ocho campos solicitados del formato
SGI-FOR-015, hoja CRONOGRAMA MANTE-INSPE, encabezados B8:L9.
El archivo se consulta como referencia; no se modifica ni se importan sus filas.
No se incorporan precio, indicadores, ejecuciones ni evidencias de ese formato.

Se mantienen activos y planes separados, como establece ADR 0016. La tabla
combina sus datos: una fila por plan, o una fila sin plan para activos nuevos.
La cantidad muestra el alcance del plan; si difiere del inventario se muestran
ambas cantidades. No se duplican activos para representar varias intervenciones.

La migracion aditiva 000005 agrega campos nullable:

- sgi_elements: area_process (160), location (200).
- sgi_plans: responsible_process (160), provider_personnel (200).

Son textos descriptivos, sin nuevas dependencias de TI ni catalogos de proveedores.
Proceso responsable es distinto del responsable interno de seguimiento existente;
no se reclasifican nombres anteriores como procesos. Ubicacion/modalidad es
distinta del tipo de inventario individual/agrupacion/espacio.
Se conservan los campos sin registrar como tales, sin valores inventados.

Intervencion pasa de texto libre a selector: Inspeccion, M Preventivo o
M Correctivo (etiquetas UTF-8 en codigo). El backend valida las tres opciones.
Un texto anterior puede conservarse exclusivamente al editar ese mismo plan,
sin habilitar nuevos planes con categorias arbitrarias ni reescribir historicos.

PlanningOptions centraliza las opciones y su correspondencia con ActivityGenerator.
Incluye diaria, semanal, cada dos semanas, mensual, bimestral, trimestral,
semestral, anual, dos veces al mes y las reglas personalizadas existentes.
Se diferencia bimestral (cada dos meses) de bimensual (dos veces al mes).
La edicion reconoce los presets desde la regla persistida, sin convertirlos
visualmente en intervalos personalizados ni modificar sus ocurrencias.

Se reutilizan permisos SGI, CSRF, mutex transaccional, versiones y auditoria.
Los nuevos campos se incorporan a auditoria y snapshots de nuevas propuestas;
los historicos confirmados no se reescriben. Como toda alteracion de catalogos,
cambiar estos campos invalida las propuestas pendientes (ADR 0016).
La migracion no borra campos: down exige recuperacion revisada. Permite reanudar
una aplicacion parcial porque MariaDB confirma DDL por sentencia, no por toda
la migracion.

## Despliegue y validacion local

El responsable autorizo aplicar el cambio en la base actual mantenimientos,
localhost:8080, y solicito no crear otra base aislada. Se verificaron destino,
tablas y motores InnoDB; se genero respaldo SQL/documental e inventario previo.
Solo se aplico la migracion 000005 y se reconstruyo el servicio app.

Se ejecutaron 30 pruebas puras / 217 aserciones (PlanningOptionsTest y
BusinessRulesTest), sin conexion a BD. Sobre la aplicacion actual se validaron
los campos, tres opciones, entradas invalidas, auditoria, 18 ocurrencias
bimestrales, snapshots, borrado explicito de un campo opcional, recuperacion ante
fallo intermedio y GET autenticado. Los registros sinteticos vivieron dentro de
una transaccion externa revertida al terminar; no se crearon cuentas ni permisos.
Los autoincrementos pueden dejar saltos normales por estas transacciones.

La comparacion de inventarios conserva hashes/conteos de todas las tablas,
excepto migrations, que registra la nueva migracion. Los 19 PDFs ausentes
siguen referenciados, sin alteraciones. No se acredita aqui recuperacion del
nuevo respaldo. Se revisaron capturas del HTML autenticado en escritorio y
movil, con selectores y scroll horizontal contenido en la tabla.

Las nuevas pruebas Feature quedan disponibles para un entorno autorizado de
pruebas. No se ejecuto la suite SQL ni el smoke que crean/eliminan tablas:
no son seguros sobre la base actual y el responsable descarto otra base en
esta intervencion. Esto limita la regresion automatizada comprobada; no se
presenta la suite historica de 248 pruebas como una ejecucion nueva.

Referencias oficiales consultadas:
https://laravel.com/docs/13.x/migrations#updating-tables
https://laravel.com/docs/13.x/validation#rule-in

## Correccion de captura en la misma seccion

La primera presentacion dejaba los datos de intervencion en un formulario
separado. Se corrige incorporando intervencion, proceso responsable,
proveedor/personal y frecuencia en el formulario de alta/edicion de la propia
tabla de activos. Editar fila selecciona el plan correspondiente; Completar fila
permite incorporar el primer plan de un activo ya creado. Una URL anterior de
edicion del activo recupera su plan cuando existe exactamente uno.

POST /sgi/schedule exige sgi.plan y guarda activo, plan y auditorias en una sola
transaccion bajo el mutex existente. Reutiliza saveElement/savePlan, comprueba
pertenencia y ambas versiones, y permite reducir inventario y alcance de forma
coordinada. Fallar la validacion del plan revierte tambien los cambios del activo.
No se crean automaticamente planes adicionales para un activo que ya tiene uno.
El formulario independiente de planes se conserva para agregar otros planes.
Guardar solo activo es una accion explicita que no cambia sus planes. FormData
incluye el boton pulsado para distinguir ambas acciones tambien mediante fetch.
El flujo no genera ni confirma actividades y no requiere otra migracion.

Validacion posterior: POST HTTP con CSRF y sesion transitoria sobre el destino
autorizado, con filas temporales y rollback externo. Pasaron alta/edicion completa,
campos del formulario, cantidad por defecto, entradas invalidas sin cambios
parciales, reduccion coordinada, version obsoleta, guardado solo del activo,
pertenencia y denegacion a identidad sin SGI. Se conserva la limitacion de no
ejecutar la suite SQL destructiva sobre esta base.

Limpieza visual solicitada: el cronograma omite aviso de exito, subtitulos,
insignia anual, textos de consulta vacia y bloque de preparacion anual. Solo
muestra paginacion cuando hay varias paginas. Se retira el enlace lateral al
bloque de propuestas eliminado; los datos y endpoints autorizados permanecen.
Los errores de validacion siguen visibles. Verificacion mediante GET autenticado
y render de escritorio/movil, sin escrituras ni migraciones.

Segunda simplificacion visual: se retiran el texto explicativo de la tabla y
los controles visibles de responsable interno, cantidad por ocurrencia,
finalizacion y politica documental. Sus valores existentes se conservan en
campos ocultos y siguen sujetos a las validaciones del backend. En una fila
nueva, cantidad toma el inventario, politica mantiene optional, finalizacion
queda abierta y el responsable interno consta como Sin asignar (no representa
una persona ni sustituye al actor autenticado de auditoria).
El responsable aprobo conservar la fecha de anclaje visible con el nombre
Fecha de inicio y una explicacion de su efecto en la frecuencia. No se
introducen fechas por defecto ni se reinterpretan las de planes anteriores.
