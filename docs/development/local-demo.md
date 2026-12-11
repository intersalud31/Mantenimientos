# Demostracion persistente TI + SGI

ESTADO HISTORICO: esta demo fue reemplazada como conexion activa, sin borrarla,
por TI recuperado + SGI vacio. No usar sus cuentas ni reinicializar 8082.
Guia vigente: `ti-sgi-integration.md`. Los comandos/cuentas siguientes documentan
la etapa sintetica anterior, no el acceso actual.

## Estado habilitado el 11/12/2026

Acceso: http://localhost:8082/login. Proyecto Docker mantenimientos_local_20261211,
una aplicacion Laravel 13.46.0 / PHP 8.4.28 y un MariaDB 11.4.14. TI y SGI usan
la misma base mantenimientos dentro de ese servidor; tablas y permisos separados.
No usa la base homonima de XAMPP. Volumen exclusivo: mantenimientos_local_20261211_db_data.
Pruebas automatizadas siguen usando test-db temporal y storage independiente.

Esta base ya NO esta vacia: contiene exclusivamente demostracion sintetica.
No es una recuperacion de datos originales. No importar encima un bundle ni
reinicializarla para volver a un estado anterior sin autorizacion y respaldo.

## Cuentas locales sinteticas

La clave de demostracion no se publica. Para una futura inicializacion expresamente
autorizada en destino vacio, proporcionar `DEMO_SETUP_PASSWORD` mediante el entorno
privado del proceso. La prueba de navegador de esta demo requiere la misma variable.
Esto no cambia claves de cuentas existentes ni autoriza reinicializar esta base.

| Correo | Acceso |
|---|---|
| admin.demo@example.test | TI administrador + todos los permisos SGI |
| planificador.demo@example.test | SGI: access, read, plan; sin TI ni administracion de permisos |
| lector.demo@example.test | SGI: access, read; sin escritura ni TI |
| ti.demo@example.test | TI administrador; sin SGI |

Son cuentas de prueba conocidas, no credenciales originales. No publicar este
entorno ni reutilizar estas claves para datos reales. No se agregan bypass de
autenticacion, CSRF o autorizacion. Bootstrap y roles se crearon mediante
RoleAdministration, con auditoria. El ultimo administrador sigue protegido.

## Datos disponibles y recorrido

- TI: area DEMO TI, un tecnico y tres equipos (900001..900003), seriales DEMO.
  Dos mantenimientos pendientes y uno programado, con eventos normales del sistema.
- SGI: seis elementos y planes: botiquines dos veces al mes, aires trimestrales,
  camilla semestral, extintores anuales, sala por fechas y sillas por meses.
- 35 actividades confirmadas para 2026, con snapshots y auditoria.
- Propuesta 2027 pendiente de revision (33 ocurrencias), accesible desde
  Preparar programacion anual > Propuestas recientes. Se puede ajustar y confirmar.
- No hay ejecuciones SGI, adjuntos ni datos del Excel importados.

Entrar con admin permite navegar entre Dashboard TI y Cronograma SGI. Las cuentas
solo SGI llegan directamente al cronograma. Revisar filtros de año/mes/plan,
catalogos, edicion versionada y propuestas. Cambiar un catalogo invalida propuestas
previas de manera intencional: generar otra para continuar. Confirmaciones duplicadas
se rechazan. No hay interfaz de ejecucion SGI ni de gestion documental en esta etapa.

## Preparacion realizada (no repetir)

Se verificaron cero tablas mediante inventario y volumenes exclusivos antes de
escribir. Se reconstruyo app desde el codigo local, preservando cambios pendientes.
scripts/Initialize-LocalDemo.php exige entorno local, host db, URL 8082, base esperada,
marca explicita de proyecto y destino completamente vacio. No arranca automaticamente.
No elimina ni repara informacion; una instalacion parcial debe conservarse para
diagnostico, no reiniciarse por fuerza.

El esquema TI se provisiono desde docker/test-schema.sql, fixture estructural
validada, sin INSERT historicos. Las migraciones raiz asumen esquema legacy previo
y no son un instalador completo desde cero: NO ejecutar migrate sin --path a ciegas.
Se ejecutaron exclusivamente las cuatro migraciones de database/migrations/sgi,
registradas en migrations (batch 1). Las cuentas y datos sinteticos se crearon en
una transaccion, mediante servicios/repositorios existentes y hashing normal.
DDL no es atomico con la carga; no se promete rollback de creacion de tablas.

## Iniciar y detener

Con Docker Desktop abierto, desde C:\xampp\htdocs\Mantenimientos-Laravel:

```powershell
# Iniciar lo ya preparado, sin reinstalar ni recargar datos
powershell -NoProfile -ExecutionPolicy Bypass -File docker.ps1 up -d app
# Estado
powershell -NoProfile -ExecutionPolicy Bypass -File docker.ps1 ps
# Detener, conservando informacion y volumenes
powershell -NoProfile -ExecutionPolicy Bypass -File docker.ps1 stop app db
```

Esperar HTTP 200 en /login: app instala/verifica dependencias al arrancar y puede
tardar unos segundos. No borrar volumenes ni volver a ejecutar Initialize-Docker.
Tras cambios de codigo autorizados se reconstruye app con up -d --build app;
esto conserva la base, no ejecuta migraciones ni vuelve a sembrar datos.
El scheduler no se inicia automaticamente; su activacion escribe y requiere
decision explicita (no es necesario para revisar la planificacion SGI).

## Validaciones y limites

- 28 tablas con mariadb-check OK y migraciones SGI registradas como Ran.
- Login y rutas reales: completo 200 en TI/SGI; solo TI 403 en SGI;
  planner/reader 403 en TI y seguridad SGI; reader POST propuestas 403.
- Edge headless en 8082: login, Dashboard TI, navegacion SGI, actividades de demo,
  escritorio/movil sin overflow de pagina ni excepciones JavaScript.
- Conteos y SHA256 logicos de todas las tablas identicos antes/despues de reiniciar
  app. Se verifico disponibilidad HTTP tras esperar el arranque.
- No se repitio la suite que ya validaba este codigo (248/1597 y 3/54): esta etapa
  agrega provisioning y comprueba la demo, no modifica funcionalidades de negocio.
- La evidencia de funcionamiento no acredita seguridad de produccion ni continuidad
  ante perdida del disco. Las cuentas de demo y SQL no se deben mezclar con originales.
- Recuperacion original y conciliacion de las 19 referencias PDF siguen pendientes.
  Los PDF originales y su respaldo independiente no se copiaron a este entorno.

Proxima intervencion: revision funcional del responsable con estas cuentas y
registro de ajustes concretos antes de ampliar el alcance SGI. No continuar
automaticamente con ejecuciones, documentos, cierres o importacion del Excel.
