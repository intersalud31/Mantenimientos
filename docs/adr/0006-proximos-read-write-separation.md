# Separacion de consultas y sincronizacion de Proximos

Contar y listar Proximos ya no sincronizan pendientes. Las consultas siguen
usando los resumenes y el left join existentes; una fila sin pendiente puede
aparecer sin mantenimiento_id y necesita sincronizacion antes de programarse.

La escritura se conserva en mantenimientos:sincronizar-proximos, programado
cada hora sin solapamiento. En local requiere schedule:work; no se activa
automaticamente al abrir el panel. No ejecutar hasta validar MariaDB. La
frecuencia es operativa, no cambia ciclos ni fechas de mantenimiento.

Se conserva la transaccion y se bloquea/revalida cada usuario antes de
sincronizar. Esto serializa sincronizadores concurrentes; no garantiza
exclusion con todos los escritores legacy que no comparten ese bloqueo.
No se agrega indice unico ni se cambian reglas de cancelacion/historicos.

Altas y ejecuciones conservan sus mecanismos propios de generacion. No se
realiza sincronizacion retroactiva desde GET. No se altera observaciones
en esta etapa; las marcas legacy de sincronizacion siguen pendientes.

Validacion sin BD: separacion estatica de metodos y comando con doble.
Pendiente: GET sin escrituras en SQL real, idempotencia, duplicados,
concurrencia con programacion, cambio de semestre y rollback. La prueba
existente de periodicidad cubre dos sincronizaciones sucesivas, no paralelas.

Referencias: https://laravel.com/docs/11.x/scheduling y
https://laravel.com/docs/11.x/queries#pessimistic-locking
