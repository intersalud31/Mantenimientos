# ADR 0022: personas, custodia vigente y devolución de equipos TI

Estado: implementado y probado en el entorno aislado; aplicación del esquema
habitual pendiente de autorización expresa. Continúa ADR 0021.

## Decisión

Reutilizar el historial, sus rutas y su autorización TI. Separar el catálogo de
personas de los computadores sin reemplazar `usuarios` ni mover mantenimientos.
Las personas son destinatarios físicos, no cuentas de `usuarios_sistema`: no
reciben contraseñas, roles, permisos TI ni SGI al registrarse.

La migración `2026_12_13_000009_create_ti_personas_custodias.php` crea únicamente:

- `ti_personas`: nombre, clave normalizada única, correo único y timestamps.
- `ti_equipo_custodias`: una fila por computador; persona nula significa una
  devolución explícita. Una persona puede figurar en varios computadores.
- `ti_asignacion_detalles`: extensión inmutable del evento original, con tipo
  asignar/devolver, referencias de personas y áreas, correo del destinatario al
  entregar y hash del contenido para controlar reintentos.

Todas son InnoDB con FK restrictivas de tipos compatibles con el esquema
inspeccionado en `mantenimientos`, MariaDB 11.4.14. No altera las tablas existentes,
no importa datos ni rellena relaciones, fechas o correos por suposición. La base
habitual tenía 70 equipos, 10 áreas y cero eventos de asignación al inspeccionarla.

Se prefieren tablas aditivas a reescribir el modelo legacy o alterar eventos ya
registrados. El estado vigente evita inferir disponibilidad desde un nombre.
`usuarios.nombre` conserva una proyección compatible: destinatario actual o
`Disponible (sin responsable)` tras una devolución explícita. Este texto no crea
una persona. El código, serial, origen y campos de mantenimiento no cambian.

## Flujo y controles

La pantalla reutiliza topbar, tarjetas, tabla, formulario en cuadrícula, campos y
botones TI. Permite buscar y seleccionar un destinatario, registrar uno nuevo,
elegir área activa y fecha de entrega, consultar equipos asociados y ver el
resumen antes de guardar. La devolución tiene fecha y confirmación explícita.

El correo válido y único es obligatorio al registrar una persona o utilizar una
persona sin correo. No se impone un dominio corporativo específico no aprobado,
ni se comprueba existencia del buzón mediante servicios externos.
El nombre se normaliza en minúsculas y espacios para prevenir duplicidades;
los nombres y correos anteriores no se corrigen masivamente.

El catálogo incluye sugerencias de nombres actuales legacy sin persistirlas.
Al elegir una se valida que la referencia no haya cambiado y se solicita correo.
No se vinculan automáticamente los otros computadores con el mismo nombre.
Los códigos mostrados para una sugerencia son referencias legacy, no prueba de
una asignación histórica formal. La creación/edición legacy de equipos conserva
su contrato; este cambio no reconstruye esa pantalla ni convierte sus filas en
identidades nuevas automáticamente.

El servicio revalida actor activo y Gate TI desde la BD y bloquea actor, equipo
y persona durante la transacción. La fecha no puede ser futura ni anterior al
último evento. Se comprueban último evento, nombre y área esperados para rechazar
formularios desactualizados. Los índices únicos de nombre y correo son la última
barrera ante registros concurrentes, además de la validación de aplicación.

Registro/completado de persona, evento, detalle, custodia y proyección legacy se
guardan juntos. El UUID identifica el reintento; solo se acepta como idempotente
con el mismo equipo, actor y contenido. Dos entregas el mismo día siguen siendo
posibles y se ordenan por ID; un cambio repetido al mismo responsable se rechaza.
La devolución no elimina eventos ni genera personas ficticias. Los periodos
previos sin fecha continúan mostrando inicio no registrado.

## Activación y recuperación

No ejecutar la migración en la base habitual sin aprobación específica. Preparar
respaldo nuevo de SQL y evidencias, incluyendo almacenamiento privado SGI;
conservar hashes y no sobrescribir respaldos anteriores. Aplicar solo la migración
indicada, no migraciones pendientes ajenas. Reconstruir `app` para publicar el
código y verificar lectura y acceso sin crear asignaciones reales de demostración.

Si falla el DDL, MariaDB puede haber creado solo parte de las tablas: inspeccionar
el estado y conservar el respaldo antes de cualquier recuperación. No hay rollback
destructivo automático. Si ya hay movimientos registrados, conservar el código
que los interpreta; no volver al formulario antiguo que desconocía devoluciones.
Un respaldo creado no equivale a recuperación comprobada de ese archivo concreto.

## Validación

Pruebas HTTP/SQL en el perfil Docker `test`, nunca en la BD habitual. Comprueban
personas nuevas/existentes/legacy, correo pendiente, duplicados, entrega a varios
equipos, devolución/reasignación, fechas, área activa, estados obsoletos,
revocación, idempotencia y rollback de todas las escrituras ante fallo intermedio.
Dos procesos con conexiones independientes y administradores distintos prueban
la carrera por un mismo computador y el registro simultáneo del mismo correo.

Resultado del cierre: 12 pruebas nuevas aprobadas dentro de la suite general
de 279 pruebas y 1800 aserciones; 273 aprobadas, los mismos seis fallos previos
de TI y ningún error. Sintaxis de los cinco archivos PHP nuevos/modificados
comprobada y `git diff --check` sin errores.

Comprobación de navegador sobre HTML renderizado con fixtures sintéticos y assets
habituales: 1440 y 390 px, sin desbordamiento de página, campos condicionales,
resumen, selección de persona previa y recorrido Tab por campos visibles. No
sustituye la comprobación posterior a la activación en la base habitual.

Los seis fallos generales previos de `GestionEstadoMantenimientoServiceTest`
permanecen documentados en `docs/development/checkpoint-2026-12-13.md`.
Respaldo SQL y evidencias públicas con hashes creado en una carpeta nueva
ignorada de `.tools/ti-personas-pre-schema-*`. La instancia activa no tiene
`storage/app/private`; se dejó constancia sin generar evidencias sustitutas.
La recuperación de este respaldo concreto no se ensayó durante esta etapa;
persisten también las 19 referencias documentales faltantes previamente conocidas.

Referencias oficiales:
- https://laravel.com/docs/13.x/queries#pessimistic-locking
- https://laravel.com/docs/13.x/database#database-transactions
- https://laravel.com/docs/13.x/validation#rule-unique
