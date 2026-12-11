# Aplicacion habitual TI + SGI integrada (11/12/2026)

## Acceso vigente

http://localhost:8082/login, mismo proyecto y aplicacion Laravel; un servidor
MariaDB Docker 11.4.14 y base compartida mantenimientos_ti_sgi. TI y SGI mantienen
tablas/reglas y autorizaciones independientes. No se creo otro servidor, puerto
o aplicacion. La antigua BD sintetica se conserva desconectada, sin sobrescribirla.
No usar cuentas demo ni la URL XAMPP para continuar registrando informacion.

Cuenta habitual: aprendiz.sistemas@intersaludocupacional.com (ID 2).
Se conservan correo, nombre, hash de contraseña y rol TI admin existentes.
Bootstrap SGI explicito y auditado mediante RoleAdministration concede las ocho
claves SGI a esta identidad. La otra cuenta TI no hereda permisos SGI. No se
agregaron accesos especiales ni se restablecio ninguna contraseña.

## Fuente y recuperacion autorizadas

Archivo del responsable: Downloads/mantenimientos 2.sql, 84987 bytes.
SHA256: 65B5F8B4EE7B242646E6610BED1385327A77F278E4ED34F11205DA992EEA0E40.
Contiene 15 tablas, sin USE, CREATE/DROP DATABASE, DROP TABLE, rutinas,
DEFINER ni operaciones externas detectadas. Se inspecciono antes de importar.

Comparacion sin importacion previa: todas las filas exportadas coincidian con
XAMPP, salvo ultimo_acceso/updated_at de la cuenta 2 posteriores al dump. Se
preservaron esos dos valores actuales en el destino, sin tocar la fuente.
Se restauro una sola vez, directamente en la nueva base vacia del MariaDB
existente, con usuario temporal limitado al destino y el helper restore.sh que
rechaza tablas existentes. El usuario temporal se retiro tras la importacion.

Antes de agregar SGI, conteos y SHA256 logicos de las 15 tablas restauradas
coincidieron con la base original, incluidas credenciales, observaciones, fechas
y eventos. Las 15 tablas pasaron mariadb-check. El SQL original se conservo
intacto y su restaurabilidad quedo comprobada: no se genero otro dump redundante.
Esto acredita el snapshot local comparado, no igualdad con otro PC no disponible.

## Datos conservados y SGI vacio

- TI: 70 usuarios de inventario, 165 mantenimientos, 29 eventos, dos cuentas
  autenticables originales. Mantenimientos: 93 pendientes, 3 programados,
  63 realizados y 6 cancelados al integrar.
- Se copiaron 20 PDF locales con estructura/rutas y SHA256 verificados, sin
  reemplazar archivos originales. Hay 17/19 referencias disponibles; faltan los
  documentos 65 y 73 desde el origen. Se mantienen sus rutas, sin inventar PDF
  ni reasignar archivos. Los archivos sin referencia tambien se conservaron.
- Las cuatro migraciones SGI se aplicaron solo al destino (batch 6). Las tablas
  operativas SGI estan vacias; solo hay estado, rol/asignacion inicial y auditoria
  de seguridad necesarios. No se importo Excel ni informacion de demostracion.
- Se cambio unicamente DB_DATABASE en .docker.env; .env de XAMPP y claves/
  contraseñas originales no se modificaron. Cookie nueva mantenimientos_ti_sgi_session
  impide reutilizar sesiones de la demo con IDs coincidentes. Iniciar sesion de nuevo.

## Validaciones y uso

Login HTTP 200. Validate-TiSgi.php comprueba permisos reales en BD y renderiza
GET protegidos con identidad autenticada y sesion transitoria: reportes, usuarios,
proximos, programados, hechos y /sgi (todos 200). No crea login persistente ni
omite middleware. La contraseña real no fue solicitada ni probada en el navegador;
su hash se comprobo identico al origen. La verificacion final del ingreso la hace
el responsable con su contraseña habitual.

Comandos desde C:\xampp\htdocs\Mantenimientos-Laravel, con Docker Desktop abierto:

```powershell
.\docker.ps1 up -d app
.\docker.ps1 ps
# Detener sin borrar volumenes ni informacion:
.\docker.ps1 stop app db
```

No ejecutar Initialize-LocalDemo, restaurar encima, migrate:fresh, down -v ni
repetir bootstrap. Scripts Restore-TiSql.sh y Activate-TiSgi.php documentan los
pasos de esta intervencion, no tareas automaticas. El primero rechaza destino
existente y el bootstrap rechaza segunda inicializacion.

El scheduler no se inicio. Las pruebas automatizadas deben seguir en el perfil
test, nunca en esta base recuperada. No se repitio la suite contra originales:
la etapa funcional ya valido 248/1597 y 3/54 en aislamiento.

Pendientes: recuperar dos PDF, confirmar ingreso habitual y comenzar a diligenciar
SGI. A partir de nuevos registros SGI/TI este SQL ya no representara el estado
posterior; los futuros respaldos integrales deben incluir BD + evidencias.
No editar simultaneamente la copia antigua XAMPP esperando fusion automatica.
