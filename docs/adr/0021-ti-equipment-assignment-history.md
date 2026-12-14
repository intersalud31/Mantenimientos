# ADR 0021: historial de responsables por computador TI

Implementación habilitada tras autorización expresa del responsable para aplicar
la migración aditiva en la base habitual. Respaldo previo conservado localmente.

El registro legacy usuarios representa actualmente equipo y responsable juntos.
Se mantiene su ID como vínculo estable, código, serial y mantenimientos. La nueva
tabla aditiva ti_equipo_asignaciones registra transiciones inmutables, sin copiar
ni mover mantenimientos. No se infieren asignaciones antiguas desde nombres o
fechas de mantenimiento. El primer responsable tiene inicio desconocido.

La nueva acción Historial / Reasignar equipo en Usuarios muestra los periodos y
un formulario de entrega. La fecha de fin es la entrega a la siguiente persona,
no el último día inclusivo de posesión. Dos entregas el mismo día son posibles;
se conserva orden por ID. No se admiten fechas futuras ni anteriores a la última
entrega conocida. No hay importación ni reconstrucción histórica automática.

Reasignación bloquea actor y equipo, revalida estado activo y access-panel,
comprueba último evento y nombre esperado, y registra el evento junto con el
cambio del responsable en una transacción. El UUID único de solicitud evita
doble aplicación; un reintento idéntico devuelve el mismo resultado lógico.
El actor se obtiene del guard; no se acepta del cliente. No concede acceso TI
por tener permisos SGI. Cambios de responsable se canalizan por Reasignar para
evitar sobrescribir historial desde Editar usuario. El nombre es readonly ahí;
los demás campos conservan su edición. Corrección nominal sin reasignación y
periodos históricos manuales se difieren: no se inventa una regla para ellos.

La FK restrict impide borrar equipos con historial; el repositorio ofrece
Desactivar. El código/serial guardados en cada evento conservan su referencia
original si se corrigen después. No se borran ni modifican eventos anteriores.

Se reutilizan panel, tabla, botones y componentes TI, con rutas protegidas y
CSRF. Consultar el historial no escribe ni inicializa registros. No hay nuevas
dependencias, permisos, credenciales ni cambios en SGI.

Validación local transaccional: dos reasignaciones, periodos e inicio desconocido,
identidad del equipo y mantenimientos conservados, reintento idempotente, formulario
desactualizado y fecha futura rechazados. Se comprueba protección contra cambio de
nombre desde edición ordinaria y borrado de equipo con historial, identidad activa,
y fallo provocado entre insertar evento y actualizar equipo. Reversión verificada
por hashes de usuarios, identidades, mantenimientos, eventos y asignaciones.
Render HTTP 200 y comprobación de layout en escritorio/móvil. No se crean
asignaciones operativas de demostración. La suite SQL completa y concurrencia
mediante conexiones independientes no forman parte de estas comprobaciones.

Fuentes: https://laravel.com/docs/13.x/database#database-transactions
https://laravel.com/docs/13.x/authorization
