# ADR 0012: estabilizacion TI y reversion con historial conservado

Estado: implementado, pendiente de despliegue autorizado. Rama feature/modulo-sgi.

## Diagnostico

Los 8 fallos y 1 error reproducidos en dfff65d no tenian una unica causa:
- ExampleTest esperaba escrituras desde GET Proximos, contrario a ADR 0006.
- Dos pruebas de materializacion esperaban marcas en observaciones, contrario a
  ADR 0007: la creacion guarda comentario nulo y evento; reutilizar preserva el
  comentario previo.
- La prueba de ejecucion localizaba el pendiente mediante una marca textual
  nueva que ya no debe escribirse; ahora exige comentario nulo y evento.
- Notificaciones esperaba plural para conteos unitarios; el servicio distingue
  singular y plural. Se mantiene comprobacion de conteos y enlaces.
- El menu de usuarios esperaba eliminacion, retirada del listado en el estado
  vigente; se conserva editar y activar/desactivar, sin retirar la ruta legacy.
- La prueba de programacion por codigo usaba una fecha fija que envejecio;
  ahora usa un dia habil futuro y mantiene la verificacion del usuario correcto.
- La reversion de ejecucion borraba el pendiente automatico con eventos. La FK
  mantenimiento_eventos -> mantenimientos del esquema SQL impedia borrarlo.
  El catch ocultaba la excepcion y la prueba de fallo de auditoria no alcanzaba
  registrarEvento (origen del InvalidCountException de Mockery).

## Decision funcional autorizada

El responsable autorizo explicitamente cancelar el pendiente automatico y
conservar historial en lugar de eliminarlo. Se sustituye ese punto del contrato
historico de reversion: no se eliminan mantenimientos/eventos ni se altera la FK.
Cancelacion, evento de cancelacion, restauracion de la ejecucion a programado,
evento revertido y sincronizacion de resumen se conservan en la transaccion.
Snapshots antes/despues reflejan pendiente/cancelado. Las observaciones humanas
y evidencias existentes se conservan.

Se bloquean usuario y candidatos dentro de la transaccion. El pendiente debe
corresponder a fecha/usuario, no tener ejecucion/tecnico/evidencia y acreditar
origen automatico mediante evento de creacion de siguiente mantenimiento o la
marca historica. No se cancela cualquier pendiente manual de la misma fecha.
Si no se logra actualizar el ejecutado, se lanza excepcion para revertir toda
la transaccion. Los errores se reportan manteniendo mensaje general al usuario.
No se modifican otros flujos de reversion ni se migran historicos.

## Validacion aislada

MariaDB 10.4.34 en ti-stabilization-db, red exclusiva sin puertos y tmpfs.
Se verificaron disponibilidad, CHECK TABLE mysql.user y FK real en el esquema
restaurado. Solo se extrajeron CREATE/ALTER del SQL aportado; no se importaron
registros reales. Bases mantenimientos_normalizacion_pruebas y sgi_persistence_test.
Credenciales y APP_KEY son sinteticas en el proceso de pruebas, sin leer secretos.

Los nueve casos originales pasaron tras correcciones: 9 pruebas / 151 aserciones.
La prueba de excepcion deja ejecutar el evento cancelado y falla exactamente en
revertido, comprobando rollback de ambos estados y ausencia de eventos parciales.
Se amplia cobertura con pendiente manual de otro semestre, comentario UTF-8 de 500
caracteres, sincronizacion repetida y snapshots de cancelacion.
Suite general inicial: 234 pruebas / 1465 aserciones correctas.
El resultado final con todas las aserciones ampliadas se registra al cierre.
No se repiten las pruebas de persistencia SGI ajenas a esta interaccion.

## Limites

Las pruebas del esquema aportado no acreditan integridad de la base original ni
restauracion actual de sus evidencias. No se ejecutaron migraciones/escrituras
sobre ella. El scheduling de Proximos requiere que el despliegue ejecute el
scheduler (en local, php artisan schedule:work); abrir el panel no lo sustituye.
No se prueba exclusion con escritores externos que omiten estos bloqueos.

La linea base verde permite iniciar la etapa separada de dependencias/Laravel.
Permanecen los avisos Composer, versiones fuera de soporte, validacion de respaldos
y proteccion transversal del ultimo administrador descritos en ADR 0011.
No se actualizan paquetes ni motores en esta etapa.

Referencia oficial: https://laravel.com/docs/11.x/database#database-transactions

Una fixture adicional intento crear dos pendientes del mismo usuario/semestre:
la restriccion uq_mantenimientos_pendiente_semestre de la suite lo rechazo.
Se corrigio la fixture para usar otro semestre; no se desactivo el indice.

Cierre final: suite general 234 pruebas / 1471 aserciones correctas, sin fallos,
errores ni omisiones (43.143 s). Sintaxis de los cinco archivos PHP afectados
y git diff --check correctos. Los avances SGI permanecen intactos. Contenedor
y red temporales eliminados tras recoger resultados. Sin commit, push,
actualizaciones de dependencias/motores ni migraciones sobre la base existente.
