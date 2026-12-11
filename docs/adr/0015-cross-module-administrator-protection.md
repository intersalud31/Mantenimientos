# ADR 0015: proteccion transversal de identidades SGI

## Decision y alcance

TI administra inventario en usuarios, no cuentas de acceso en usuarios_sistema.
No se encontro un CRUD HTTP de cuentas. Las escrituras actuales de autenticacion
solo actualizan ultimo_acceso. Los roles SGI ya protegian al ultimo administrador,
pero User::save/update/delete no compartian esa proteccion.

Se conserva el esquema y se reutiliza la fila sgi_security_state (id 1) como mutex
para roles, asignaciones, bootstrap y cambios sensibles de identidad. SgiAccess
centraliza la existencia de administrador efectivo: identidad activa con la union
de sgi.access y sgi.security.manage, aunque provengan de roles diferentes.
El rol TI no concede permisos SGI y cambiarlo no equivale a perder SGI.

User delega actualizaciones de id/estado/correo/password_hash/rol y eliminaciones
a IdentityProtection en la conexion de la propia identidad. La transaccion bloquea
primero el estado SGI, despues la identidad y valida el invariante antes/despues.
No reintenta callbacks Eloquent con modelos ya mutados en memoria. Un fallo revierte
SQL y auditoria; el consumidor debe recargar o descartar el modelo tras excepcion.
La eliminacion autorizada limpia sus asignaciones para no heredar permisos si se
reutiliza el ID. No permite cambiar el ID de una identidad con asignaciones.

Una cuenta autenticada necesita sgi.security.manage para modificar una identidad
con asignaciones SGI: ser administrador TI no permite tomar su correo/password.
No se agrega CRUD ni permiso TI. Se conserva el uso por consola como frontera
privilegiada local, con actor console:identity; no es un endpoint anonimo.
Sin esquema SGI se conserva comportamiento TI. Con estado SGI incompleto se
rechaza el cambio. Una instalacion sin administrador previo sigue requiriendo
bootstrap explicito: esta proteccion no inventa ni recupera administradores.

La auditoria de cambios asignados usa sgi_access_audit en la misma transaccion,
incluye accion, campos cambiados, estado y roles anteriores; nunca hashes de
password, tokens ni correo. La revocacion SGI sigue consultando permisos/estado
en BD sin cache. TI conserva su middleware de invalidacion de sesiones inactivas.
Operaciones SGI autorizadas previamente terminan bajo el mismo mutex antes de
una revocacion concurrente; no se cancela retroactivamente trabajo ya confirmado.

## Limites y obligaciones de consumidores

SQL manual, Query Builder y actualizaciones/eliminaciones masivas Eloquent no
pasan por los metodos de instancia. No hay actualmente operaciones de cuentas
de ese tipo salvo ultimo_acceso, que no afecta autorizacion. Cualquier futuro
CRUD/comando de cuentas debe utilizar estas instancias protegidas, exigir su
autorizacion/reason de negocio y no crear bypass masivos. No se promete proteccion
frente a administradores SQL/console ni procesos externos con acceso directo.
Fuente: https://laravel.com/docs/13.x/eloquent (mass updates/deletes sin eventos).
Bloqueos: https://laravel.com/docs/13.x/queries#pessimistic-locking

No se crean tablas, migraciones, endpoints ni dependencias. Datos originales,
Docker de desarrollo vacio y conciliacion documental siguen sin intervenirse.

## Validacion

Pruebas sinteticas en el perfil Docker test: ultimo administrador, manage sin
access, rechazo de takeover TI, revocacion con sesion previa, eliminacion de
asignaciones, fallo de auditoria con rollback y desactivaciones concurrentes
con dos conexiones y comprobacion de LOCK WAIT. Se ejecutan junto a regresion
TI/SGI e integracion. Resultado local Docker PHP 8.4.28 / MariaDB 11.4.14:
239 pruebas / 1509 aserciones, mas 3 de integracion / 54 aserciones, sin fallos.
No se reconstruyo la aplicacion de desarrollo: el codigo se valido en la imagen
de tests. Los seis documentos pendientes anteriores se conservaron sin cambios
en esta intervencion; seguimiento Git sigue origin, sin ajuste autorizado.
