# ADR 0023: bitacora de observaciones por equipo TI

## Decision

Agregar observaciones humanas inmutables al equipo (`usuarios.id`), separadas de
las observaciones de cada mantenimiento, de los eventos automaticos y de las
asignaciones. La ficha ofrece navegacion entre Observaciones y Asignaciones;
no se reemplaza el esquema legacy ni se modifica SGI.

La tabla aditiva `ti_equipo_observaciones` conserva comentario (hasta 3000
caracteres), categoria, autor autenticado, nombre del autor al registrar y fecha
del servidor. La interfaz muestra la hora de Colombia. Las FK restrictivas
impiden borrar equipo o autor referenciados; la eliminacion TI informa al usuario
que debe desactivar el equipo cuando conserva observaciones.

Categorias: general (predeterminada), falla detectada y revision. No equivalen
a un estado tecnico vigente ni cambian actividad del inventario, programacion,
mantenimientos, evidencias o fechas. Se permite registrar novedades en equipos
inactivos sin reactivarlos. Las aclaraciones son entradas nuevas: no hay rutas
de edicion ni eliminacion. Esto no impide modificaciones directas por un DBA;
no se declara inmutabilidad criptografica ni auditoria externa.

## Seguridad e integridad

Se reutiliza `legacy.auth` y el Gate TI `access-panel`, actualmente administrativo.
El servicio reconsulta estado y permiso del actor, incluso si el objeto autenticado
esta desactualizado; vuelve a comprobarlos con bloqueo dentro de la transaccion.
No se concede acceso por permisos SGI. Autor, fecha y equipo no se toman del
cuerpo enviado por el navegador. Blade escapa comentarios y nombres.

Se bloquean actor y equipo siguiendo el orden del servicio de asignaciones.
Un UUID unico permite reintentar el mismo contenido sin duplicarlo; reutilizarlo
con otro equipo, autor o contenido se rechaza. La escritura no actualiza el equipo.
No se concatenan comentarios ni se truncan silenciosamente.

## Interfaz

Usuarios > menu de acciones > Ficha del equipo / Observaciones.
Historial paginado de 15 entradas, nuevas primero; enlaces con filtros del listado
preservados. Guardado y paginacion asincronos sin recarga, con formulario POST
convencional disponible si JavaScript no funciona. Un error conserva el texto y
el identificador para reintentar; no reenvia automaticamente una escritura cuyo
resultado se desconoce. CSRF y errores 422 siguen los contratos Laravel.

Sin adjuntos, estados tecnicos persistentes, tickets o notificaciones adicionales.

## Activacion y validacion

Aplicar exclusivamente `2026_12_14_000010_create_ti_equipo_observaciones.php`
sobre la conexion verificada y autorizada; no ejecutar migraciones de reinicio.
El rollback no elimina la bitacora. Antes de activarse, la ficha informa que falta
la migracion en lugar de consultar una tabla inexistente.

Pruebas SQL unicamente en Docker `test-db`: entradas validas/invalidas, limites,
autor y fecha del servidor, permisos revocados, XSS, idempotencia, aislamiento
entre equipos, paginacion, preservacion del equipo y proteccion de eliminacion.
La comprobacion funcional real debe ser de lectura; no crear notas sinteticas
en la base habitual. No implica corregir los fallos TI historicos de otras areas.

Validacion del 14/12/2026:

- Pruebas enfocadas de observaciones y asignaciones: 24 aprobadas, 200 aserciones.
- Suite general: 291 pruebas, 1902 aserciones, 289 aprobadas y dos fallos de
  `GestionEstadoMantenimientoServiceTest` (lineas 291 y 318). Ambos se reprodujeron
  ejecutando la imagen anterior a esta intervencion sobre la misma BD aislada.
- Navegador real con datos sinteticos en `test-db`: guardado sin navegacion,
  persistencia tras recargar, autor, conservacion de filtros, escritorio/movil y
  ausencia de excepciones JavaScript. Los fixtures se retiraron al finalizar.
- Migracion aplicada unicamente en Docker `mantenimientos_ti_sgi`: comparacion
  logica en memoria de las 33 tablas existentes, excluyendo `migrations`, sin
  cambios en sus datos; nueva bitacora inicialmente vacia. Sin respaldo adicional
  conforme a la indicacion del responsable; esto no acredita recuperacion reciente.
- Lecturas autenticadas de Usuarios, Observaciones, Asignaciones, SGI y
  Programados SGI: HTTP 200. Sin crear notas de demostracion en la BD habitual.

Referencias: [validacion](https://laravel.com/docs/13.x/validation),
[autorizacion](https://laravel.com/docs/13.x/authorization) y
[transacciones](https://laravel.com/docs/13.x/database#database-transactions).
