# ADR 0010: acceso modular SGI

Estado: base de autorizacion implementada; sin habilitacion operativa.

Se reutilizan identidad User y Gates Laravel. Los roles TI y access-panel no se
modifican. SGI usa asignaciones propias, sin herencia de admin/superadmin TI.
Matriz implementada (sin asignaciones iniciales):

| Rol | Permisos |
|---|---|
| reader | sgi.access, sgi.read |
| operator | anteriores + sgi.execute |
| supervisor | anteriores + sgi.plan, sgi.expand, sgi.cancel, sgi.reverse |

Roles y permisos desconocidos, invitados, identidad inexistente/inactiva y
asignacion ausente/inactiva se deniegan. No existe permiso implicito para
administrar permisos. La matriz es una decision de esta implementacion,
no una aprobacion historica de negocio. Confirmar su correspondencia con
responsabilidades reales antes de asignar usuarios.

SgiAccess consulta asignacion e identidad en BD cada vez; no confia en estado,
rol o permisos cacheados en sesion. actor() recibe Guard, exige permiso y obtiene
el identificador autenticado, sin aceptar actor desde payload del cliente.
La revocacion es efectiva en la siguiente comprobacion; no revierte acciones
que ya se autorizaron. Una futura escritura debe autorizar dentro de su frontera
transaccional para coordinar revocacion concurrente con operacion.

sgi_memberships no tiene FK a TI: comparte solo referencia de identidad. Un
usuario eliminado queda denegado mediante JOIN. No se reutilizan roles/permisos
legacy porque no acreditan aislamiento modular. No se agrega paquete RBAC.
sgi_access_audit reserva historial de cambios de asignacion; aun NO hay un
administrador de asignaciones ni escritor de auditoria. No modificar asignaciones
operativamente hasta implementar el flujo autorizado y atomico de auditoria.
No afirmar trazabilidad de modificaciones SQL manuales.

No hay rutas SGI ni acceso operativo habilitado. ActivityStore sigue siendo un
adaptador interno: NO constituye frontera de autorizacion. Cualquier futuro
consumidor debe aplicar Gate/actor y proteger recursos especificos con Policy.
No se cambiaron login, CSRF, sesiones ni middleware TI.

Validacion: 2 pruebas unitarias / 9 aserciones y 1 prueba MariaDB / 9 aserciones.
BD temporal exclusiva, sin puertos y con tmpfs; fixture minima sintetica de
identidades. Se comprobo disponibilidad y CHECK TABLE mysql.user antes de migrar.
No se ejecutaron migraciones sobre la base existente ni pruebas de persistencia
ya acreditadas. La suite completa TI no se ejecuto: falta fixture legacy segura.
Por tanto no se declara una verificacion integral de compatibilidad TI.

Pendientes antes de habilitar: responsable de concesiones y bootstrap seguro,
flujo de asignacion/revocacion con auditoria atomica, pruebas HTTP de Gates y
regresion TI con fixture aislada, y control de revocacion concurrente en futuras
escrituras. Esta etapa deja base segura por defecto, no gestion completa de accesos.

Fuente oficial: https://laravel.com/docs/11.x/authorization
Gates para acceso modular; Policies futuras para recursos concretos.

Actualizacion: la matriz fija y membresia unica quedan sustituidas por ADR 0011.
Consultar ese ADR para el modelo vigente, pruebas y limites de despliegue.
