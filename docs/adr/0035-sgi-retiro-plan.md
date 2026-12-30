# ADR 0035: retiro auditado de planes SGI

## Decisión

Desde la ficha del activo o actividad de ubicación, un usuario con permisos
`sgi.plan` y `sgi.cancel` puede retirar un plan indicando motivo y confirmación.
La operación valida la pertenencia y versión bajo la transacción y el bloqueo de
seguridad SGI. El plan queda inactivo y no puede reactivarse ni modificarse;
para una nueva necesidad se crea otro plan.

Las programaciones sin ejecución vigente se conservan y reciben un registro
`schedule.cancelled` en `sgi_planning_audit`. Las actividades pendientes del
plan reciben eventos de cantidad `cancel`; si aún no existe actividad para una
programación, se materializa con su identidad y fechas originales. El retiro se
registra como `plan.retired`, con el estado previo, motivo, actor y cantidad de
programaciones canceladas. Todo se confirma o revierte en la misma transacción.

Las consultas de programadas excluyen las cancelaciones y la ejecución las
rechaza en servidor. El historial de la ficha muestra el retiro y las fechas de
programación canceladas. Las ejecuciones y evidencias anteriores se conservan.
Si después se revierte una ejecución de un plan retirado, el saldo que se reabre
se cancela y audita en la misma transacción para impedir su reprogramación.

## Límites

El historial de auditoría es el registro de cancelación de la programación; no
se modifica el esquema ni se eliminan datos. Los planes con inconsistencias que
impidan reproducir sus actividades se rechazan íntegramente y requieren
conciliación. No se generan cancelaciones para ocurrencias futuras proyectadas
que nunca fueron confirmadas ni programadas. Los filtros existentes de informes
siguen contando los eventos de cancelación y las ejecuciones históricas.
