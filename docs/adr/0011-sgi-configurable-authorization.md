# ADR 0011: roles configurables y administracion SGI

Sustituye la matriz cerrada de ADR 0010. Implementado en feature/modulo-sgi;
sin migraciones ni asignaciones en la base existente.

## Modelo y decision

Claves de permisos definidas exclusivamente en SgiAccess::PERMISSIONS:
sgi.access, sgi.read, sgi.execute, sgi.plan, sgi.expand, sgi.cancel,
sgi.reverse, sgi.security.manage. Los roles se crean, renombran, modifican y
eliminan en BD desde la aplicacion. Un usuario admite multiples roles y recibe
la union de sus permisos. sgi.access es obligatorio ademas de la accion.
No existe herencia de rol TI ni permiso comodin/superadmin global.

Se elige Query Builder y Gates existentes frente a agregar un paquete RBAC:
esquema pequeno, requisitos acotados y ninguna nueva dependencia. Nuevas claves
requieren codigo; cambiar roles/asignaciones no requiere codigo. TI conserva
su Gate access-panel y su modelo legacy; esta etapa no redefine sus roles.

## Contrato HTTP (administracion, sin UI ni operaciones SGI)

GET /sgi/security: catalogo, roles, permisos por rol y asignaciones.
POST /sgi/security: action=role (crear/editar con id opcional, name, permissions),
action=assign (reemplazar roles de user_id, array vacio revoca), action=delete
(eliminar rol por id y sus relaciones). Todas exigen identidad autenticada y
sgi.security.manage; POST conserva CSRF. reason es obligatorio. El actor no se
acepta del cliente. Permisos desconocidos se rechazan. Un administrador no puede
delegar permisos que no posee. Roles vacios permiten retirar facultades sin borrar.

Cada cambio y su auditoria before/after comparten transaccion. Si falla la auditoria,
se revierte el cambio. El registro incluye accion, referencia del sujeto, actor
usuario_sistema:ID y motivo. No expone hashes ni credenciales. subject_id representa
rol o usuario segun action. Consultar auditoria directamente requiere autorizacion
de infraestructura; no se habilita una ruta publica de auditoria.

## Bootstrap y ultimo administrador

Migracion adicional 000003, sin reescribir migraciones anteriores. Conserva grants
SGI conocidos de memberships, pero NO copia privilegios TI ni crea administradores.
La tabla legacy queda como historico, ya no es fuente de autorizacion. Rollback
automatico de 000003 se rechaza porque reactivaria grants antiguos: restauracion
revisada y respaldada obligatoria. DDL no es atomico en MariaDB; aplicar en staging
antes de despliegue autorizado.

Bootstrap de un solo uso desde consola confiable:
php artisan sgi:bootstrap-admin ID --database=NOMBRE_EXACTO --reason="MOTIVO"
Requiere confirmacion interactiva, identidad existente activa y BD exacta. No hay
--force ni endpoint web de bootstrap. El host/consola constituye la frontera de
confianza; proteger su acceso. Se registra console:bootstrap y motivo. La bandera
bootstrapped impide repetirlo aun si posteriormente se pierden las asignaciones.
No ejecutar sin autorizacion para asignaciones reales.

Todas las modificaciones toman el mutex sgi_security_state antes de autorizar.
Se rechazan cambios que dejen cero identidades activas con sgi.access y
sgi.security.manage; tanto eliminacion de rol como cambios y asignaciones.
Esto protege las mutaciones realizadas por esta administracion. SQL manual,
eliminacion/desactivacion de identidad por otro sistema o restauraciones pueden
romper esa condicion: deben adoptar el mismo contrato y un procedimiento de
recuperacion autorizado. No se modifica administracion TI ajena a esta etapa.

## Revocacion concurrente y futuras operaciones

SgiAccess no cachea permisos. Consultas con lectura actual/bloqueo verifican estado
de identidad y asignaciones. Gates protegen entrada; no bastan como unica
proteccion de una escritura posterior. authorized(Guard, permiso, callback) toma
mutex, revalida y entrega actor desde identidad autenticada dentro de transaccion.
Futuras escrituras deben usar MISMA conexion, tomar primero mutex de seguridad y
luego bloqueo de actividad, registrar actor entregado y no ejecutar efectos
externos en callbacks reintentables. Una operacion ya autorizada termina antes
de la revocacion; la siguiente se deniega. Mutex global proporcional al volumen
actual; medir antes de optimizar a locks por sujeto.

## Evidencia de pruebas

PHP 8.4.28, MariaDB 10.4.34 temporal con tmpfs, sin puertos ni montajes de datos
operativos. Disponibilidad y CHECK TABLE mysql.user OK antes de migrar.
- Seguridad enfocada final: 8 pruebas / 61 aserciones correctas: HTTP real,
  CSRF (middleware habilitado en prueba), multiples roles, union, catalogo fijo,
  invitado, inactivo, independencia TI/SGI, delegacion, ultimo administrador,
  auditoria con trigger de fallo, bootstrap dirigido/confirmacion y un solo uso.
- Concurrencia: proceso y conexion independientes, observado en INNODB_TRX LOCK
  WAIT mientras authorized retiene mutex; revocacion finaliza despues y siguiente
  comprobacion se deniega. No repite pruebas del saldo ya acreditadas.
- Conversion de membresias previas comprobada sin privilegios TI adicionales.
- Regresion TI enfocada: PanelAuthorizationTest y AuthSecurityTest,
  8 pruebas / 62 aserciones correctas en BD temporal con solo DDL del SQL aportado.
- Suite completa antes de las dos ultimas ampliaciones: 233 pruebas / 1376
  aserciones, 8 fallos y 1 error TI. Baseline dfff65d en worktree separado:
  227 pruebas / 1328 aserciones, los mismos 8 fallos y 1 error.
  Se reprodujeron los 9 casos baseline en la rama actual: mismos fallos/error.
  Afectan materializacion, notificaciones, menus y reversion/eventos TI; no se
  corrigen ni se alteran expectativas fuera del alcance. No se declara suite verde.
- Primeros intentos de regresion requirieron definir host/BD y APP_KEY sintetica
  en el proceso temporal; no se cambiaron secretos ni configuracion permanente.

## Condiciones y siguiente etapa

Backend de administracion terminado en este alcance, sin asignaciones reales.
No incluye pantalla de administracion ni funcionalidades operativas SGI. Antes de
usar: aprobar roles/asignaciones concretas, revisar y ejecutar migraciones en
staging, establecer primer administrador por consola autorizada. Los bloqueos
TI de suite general deben tratarse en una etapa propia.
Laravel 11 fuera de soporte de seguridad (12-03-2026) y MariaDB 10.4 fuera de
soporte son riesgos de despliegue; planificar actualizacion por separado sin
cambiar dependencias en esta etapa. No equivale a vulnerabilidad explotable probada.

Fuentes oficiales:
https://laravel.com/docs/11.x/authorization
https://laravel.com/docs/11.x/database#database-transactions

Siguiente etapa propuesta: interfaz de administracion sobre estos contratos,
o un primer flujo SGI autorizado con politicas por recurso; elegir alcance antes
de implementar. Ningun acceso TI implica permiso SGI.

Revision de dependencias disponible: composer audit --locked --format=summary
reporto 78 avisos que afectan a 11 paquetes del lockfile. No se actualizaron
paquetes; este conteo requiere triaje y no prueba explotabilidad de SGI. Debe
resolverse en una etapa autorizada de dependencias antes de un despliegue.
Sintaxis PHP verificada individualmente en los siete archivos de backend/rutas/
migracion afectados, sin errores. git diff --check correcto (aviso CRLF de Git).
