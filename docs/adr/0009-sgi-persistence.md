# ADR 0009: persistencia inicial SGI

Estado: implementacion interna, sin habilitacion operativa.

## Diagnostico y alcance

Base dfff65d: 20 pruebas puras / 187 aserciones verificadas. Trabajo en
feature/modulo-sgi, worktree separado de main con cambios locales ajenos.
No existen decisiones aprobadas sobre catalogos, costos o permisos SGI.
No se crean esos conceptos ni relaciones con tablas TI.

## Decision

Dos tablas InnoDB: sgi_activities identifica ventanas originales; sgi_quantity_events
conserva operaciones y reversiones como filas nuevas. La referencia al plan es
externa y opaca: no constituye un catalogo ni una FK a TI. La identidad se
recalcula con el mismo contrato SHA256 del generador. UNIQUE evita duplicados.
Una regeneracion con otro origen requiere futura conciliacion explicita.

Se compararon un documento JSON mutable (menor integridad y auditabilidad),
modelos Eloquent con saldos duplicados (riesgo de divergencia), y eventos
relacionales con reproduccion del calculador puro. Se elige la ultima alternativa:
dos tablas y un adaptador Query Builder, sin bus de eventos ni proyecciones.
El calculador sigue independiente de infraestructura y no se modifica.

ActivityStore recibe una conexion explicitamente. Cada escritura de cantidades
bloquea la actividad con SELECT FOR UPDATE, exige version esperada, reconstruye
el historial y valida con ActivityQuantities. Evento y version se escriben en
una transaccion con hasta tres intentos ante deadlock. Las claves unicas
(activity_id, sequence) y (activity_id, request_id) son una segunda defensa.
Duplicados se rechazan; no se promete idempotencia con respuesta repetida.
Las reversiones preservan el evento original y exigen motivo y actor.
El actor es referencia de auditoria, NO prueba de autorizacion.

## Despliegue y controles

Migracion en database/migrations/sgi, fuera del descubrimiento automatico:
solo debe ejecutarse con --path=database/migrations/sgi sobre destino confirmado.
No se ejecuta en la base existente. No hay rutas, comandos operativos ni bindings
que habiliten SGI. Antes de exponerlo se exige autorizacion propia de SGI y actor
obtenido del contexto autenticado. No reutilizar implicitamente permisos TI.

## Validacion

MariaDB temporal sgi-persistence-test-db, red Docker exclusiva sin puertos,
almacenamiento tmpfs y base vacia sgi_persistence_test. Prueba independiente de
bootstrap Laravel y .env, con nombre de base obligatorio y comprobacion del
destino y de ausencia de tablas antes de migrar. Se verifican up/down, integridad
CHECK TABLE, duplicados, version obsoleta, saldo invalido y reversion.
Resultado: 1 prueba / 13 aserciones. No acredita exclusion concurrente real.
No se ejecuta suite TI: exige una fixture legacy aislada no preparada en esta etapa.

## Pendientes y limites

- Prueba con dos conexiones y rollback ante fallo entre INSERT y UPDATE.
- Restricciones CHECK adicionales para escrituras SQL externas; la validacion
  semantica actual pertenece al adaptador/nucleo. Aplicar privilegios minimos
  y prohibir escrituras directas al historial al desplegar.
- No hay auditoria de alta de plan: solo fecha de creacion de ocurrencia;
  el futuro flujo autorizado debera definir actor y procedencia de generacion.
- Validar esquema y restauracion en staging antes de desplegar; DDL MariaDB
  no se considera atomico. No aplicar rollback en una base con historial real.
- Reproduccion completa proporcional a esta etapa; medir antes de introducir snapshots.

## Fuentes oficiales

- https://laravel.com/docs/11.x/database#database-transactions
- https://laravel.com/docs/11.x/queries#pessimistic-locking
- https://laravel.com/docs/11.x/migrations

Siguiente etapa: completar pruebas concurrentes y autorizacion SGI antes de
cualquier entrada operativa. UI, indicadores y costos quedan fuera.

## Cierre de validaciones de persistencia (2026-12-10)

Pruebas enfocadas finales: tests/Integration/Sgi, 2 pruebas / 48 aserciones,
PHP 8.4.28 y MariaDB 10.4.34. Se conserva la evidencia anterior del nucleo puro;
no se repite suite TI porque no hay cambios compartidos.

ConcurrencyTest usa procesos PHP y conexiones independientes (IDs comprobados).
La conexion coordinadora retiene el bloqueo de la actividad hasta observar ambas
transacciones de trabajadores en INNODB_TRX con estado LOCK WAIT. Despues libera
el bloqueo y exige exactamente una aceptacion y un rechazo por version obsoleta.
Se prueba con IDs diferentes y con un mismo request_id. Reintentar el consumo
con version actual tampoco permite exceder el saldo. UNIQUE de ocurrencia ya
se verifica en PersistenceTest; no se agregan mecanismos de deduplicacion paralelos.

Un trigger temporal provoca una excepcion en UPDATE despues del INSERT del evento:
se verifica que historial y version no avanzan y que una escritura posterior funciona.
Se valida rechazo de reversion con dependencias activas, reversion ordenada de esas
dependencias, cantidades finales y secuencias/versiones contiguas.

El primer intento de ejecucion encontro MariaDB aun inicializando; se comprobo
su disponibilidad y CHECK TABLE mysql.user OK antes de la ejecucion final.
La primera barrera de concurrencia contaba relaciones de espera; se sustituyo
por estados de las dos transacciones identificadas, evitando depender de la
forma de la cadena de bloqueos. No se encontraron defectos del adaptador bajo
estos escenarios; solo se agregaron pruebas. El contenedor tmpfs y la red temporal
se eliminaron al terminar, sin montar la BD ni los archivos operativos.

Etapa de persistencia interna cerrada en este alcance. No habilita operaciones.
No acredita recuperacion frente a caida del servidor, privilegios de despliegue
ni carga sostenida. Las limitaciones de esquema y auditoria del alta de plan
indicadas arriba siguen como condiciones previas a exponer el flujo correspondiente.

Siguiente intervencion concreta: definir matriz de permisos SGI aprobada por el
responsable y aplicar denegacion por defecto en Gates/Policies propios de SGI,
identidad activa y actor desde contexto autenticado. Probar invitados, usuarios
sin permiso, revocacion y accesos cruzados TI/SGI. No asumir que admin TI autoriza
SGI. No desarrollar UI ni endpoints operativos antes de esos controles.
