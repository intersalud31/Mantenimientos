# ADR 0014: desarrollo Windows independiente de XAMPP y recuperacion MariaDB

Estado: entorno alternativo preparado y probado; original conservado.

## Decision

Docker es conveniente para los dos Windows: fija PHP/Composer/Node y MariaDB,
separa datos por proyecto y evita usar XAMPP como dependencia del desarrollo.
No se desinstala XAMPP, no se cambia la aplicacion vigente ni se elimina ningun
volumen. Se selecciona MariaDB 11.4.14 LTS (mantenimiento comunitario hasta mayo
2029), con digest fijo; Laravel 13 admite MariaDB 10.3+ y las pruebas acreditan
compatibilidad de esta aplicacion con 11.4.14. PHP permanece en 8.4.28.

Se reutiliza el enfoque Compose anterior, corrigiendo credenciales fijas,
importacion automatica desde Downloads y healthcheck que intentaba root sin
password. La nueva configuracion esta en esta rama, no en el worktree original.

## Aislamiento y reproducibilidad

- compose.yaml sin rutas personales ni importacion/migracion automatica.
- .docker.env generado una vez con claves aleatorias, excluido de Git/imagen.
- Nombre de proyecto nuevo, db/vendor/storage/evidence/cache propios.
- BD sin puerto publicado; app solo en loopback, puerto 8080 por defecto.
- Imagen incluye codigo excluyendo secretos, dumps y respaldos; reconstruir
  tras editar. Evita ademas la penalizacion de bind mounts Windows en PHP.
- Imagenes PHP, Composer, MariaDB y Node por digest; lockfiles preservados.
  apt instala paquetes del sistema durante build: no se promete bit-reproducibilidad
  de todos los paquetes OS en compilaciones futuras.
- Perfil test: MariaDB propia con tmpfs y esquema sin registros reales, credenciales
  sinteticas, storage/vendor distintos. Pruebas no comparten permisos de la BD real.
- Perfil tools: compilacion frontend con montajes limitados a recursos/config/assets.
- Scripts PowerShell para inicializar, respaldar y restaurar; el wrapper encuentra
  instalaciones Docker por usuario o global y bloquea down -v.

El disco public conserva su contrato legacy; no se corrige incidentalmente el
riesgo de acceso directo a PDFs. El nuevo servicio se limita a localhost.

## Infraestructura comprobada

Original localhost:8000 usa MariaDB Docker 10.4.34 y Laravel 11.55.0, desde el
worktree Mantenimientos. XAMPP 10.4.32 tambien esta activo; coinciden conteos de
70 usuarios y 165 mantenimientos, pero no se afirma igualdad de datos entre motores.
No se modifica su conexion/configuracion. En la muestra de log XAMPP hay cinco
notas de crash recovery, no cinco errores: no acreditan corrupcion ni causa unica.
El segundo PC no esta accesible para diagnostico. Revisar logs fechados, servicios,
puertos, permisos, cierres Windows/WSL2, almacenamiento y antivirus antes de atribuir
fallos a una version. Docker no elimina problemas de disco/energia/recursos.

## Recuperacion comprobada

Backup nuevo single-transaction de las 15 tablas InnoDB de Docker vigente,
con rutinas/eventos/triggers y codificacion UTF-8. Se inspeccionaron directivas
sin mostrar registros; no contiene USE/CREATE/DROP DATABASE ni rutinas/triggers.
No se utilizaron comandos de reparacion ni se copio un datadir entre motores.

Restauracion independiente mantenimientos_recovery_v2, MariaDB 11.4.14:
15 tablas verificadas con mariadb-check, 70 usuarios, 165 mantenimientos, 29 eventos.
Conteos y hashes logicos de filas iguales para todas las tablas. Checks adicionales:
cero eventos huerfanos, mantenimientos sin usuario, usuarios con area inexistente
y codigos de activo duplicados en esa copia. No prueba todas las invariantes
funcionales ni actualiza implicitamente la instancia original.

19 referencias de evidencia y cero PDFs disponibles en el origen. Usuario autorizo
continuar manteniendo registros/rutas intactos, sin PDFs ficticios. Se capturo el
archivo documental disponible y manifiesto privado id/ruta para buscar en el otro
PC: .tools/recovery/missing-evidence.json. Tambien va en el bundle final. Se limita
la validacion documental: no se declara recuperacion de esos 19 PDFs.

Backup-Docker y Restore-Docker fueron ejecutados: bundle con SQL, tar, inventario,
manifiesto de faltantes y SHA256. Restore rechaza destino no vacio, hash incorrecto,
directivas adicionales y rutas/enlaces inseguros; usa usuario limitado a esa BD y
tar no reemplaza archivos. La restauracion del bundle final se verifico en otro
proyecto vacio; repetir sobre tablas existentes fue rechazado. Conservar exportacion
externa cifrada: los volumenes y respaldos en el mismo disco no son proteccion
frente a perdida fisica. La toma BD/archivos requiere una ventana sin escrituras
para consistencia conjunta, segun guia operativa.

## Pruebas y errores de preparacion resueltos

- En MariaDB 11.4.14: 234 pruebas / 1478 aserciones, mas integracion SGI:
  3 pruebas / 54 aserciones. Sin fallos, errores ni avisos PHPUnit.
- Login HTTP 200 en copia Laravel 13.46.0 (8080), sin probar credenciales reales.
- Frontend con Node 22.24.0: webpack compilado correctamente en volumen de
  validacion separado; no se reescribieron assets del worktree.
- npm ci reporta 41 avisos (5 bajos, 15 moderados, 16 altos, 5 criticos): backlog
  separado de seguridad frontend, sin audit fix ni actualizacion incidental.
- Primer montaje readonly encontro public/storage inexistente: inicializacion
  prepara punto de montaje; despues el codigo se incluyo en imagen para evitar
  montar secretos y respaldos del host. Pruebas repetidas con imagen final pasan.
- YAML interpretaba APP_KEY sintetica numerica como numero: ahora es string
  explicita. No se altero el cifrado para ocultar errores.
- Dos workers SGI tenian ruta /work fija; ahora resuelven vendor desde su ubicacion.
- Sintaxis PowerShell y compose config comprobados. .sh en LF mediante gitattributes.

## Uso en ambos PC y pendientes

Guia: docs/development/docker-windows.md. Codigo por Git tras consolidacion
expresamente autorizada; datos por bundle propio verificado, nunca por git pull.
Elegir una fuente vigente y no editar dos copias con expectativa de fusion SQL.
Cada PC conserva sus claves locales; preservar APP_KEY separadamente si hay datos
cifrados (no se detectaron consumidores de cifrado de BD en app actual).

No se ejecutaron nuevas migraciones SGI ni bootstrap de usuarios en datos reales:
solo fixtures aisladas. Faltan decision de adopcion del entorno nuevo, recuperacion
documental desde el segundo PC, ensayo de migraciones sobre copia autorizada y
control transversal del ultimo administrador. No se autoriza habilitacion por
el solo resultado de las pruebas.

Proyectos de verificacion y test se detienen al finalizar conservando volumenes.
El entorno original continua en 8000; copia revisable en 8080. No hubo commit/push.

Fuentes oficiales:
https://mariadb.org/about/#maintenance-policy
https://laravel.com/docs/13.x/database
https://docs.docker.com/compose/how-tos/project-name/
https://docs.docker.com/engine/storage/volumes/
https://mariadb.com/docs/server/clients-and-utilities/backup-restore-and-import-clients/mariadb-dump

Notas de esta copia local, anteriores al despliegue del flujo SGI:

Correccion posterior de acceso local: la nueva app y su BD estaban detenidas
(salidas 143 y 0, respectivamente). Se iniciaron conservando volumenes. Para
coexistir con localhost:8000, compose fija SESSION_COOKIE al nombre del proyecto;
ambos entornos usaban mantenimientos_session, y las cookies no se aislan por puerto.
Validacion HTTP con cuenta sintetica inexistente: GET 200, POST con CSRF y sesion
valida vuelve con credenciales invalidas, sin error SQL. Cookie nueva comprobada:
mantenimientos_recovery_v2_session. No se verifico password real ni se cambio
ninguna contrasena. No hubo commit/push por esta correccion.

Limpieza autorizada posterior: se retiraron ocho contenedores de mantenimientos
(version anterior), recovery_verify, recovery_finalcheck y test-db detenido.
Se conservaron todos los volumenes y archivos de los worktrees. Permanece un
solo proyecto mantenimientos_recovery_v2, con app y db separados; solo 8080 sirve
la aplicacion. No se uso prune ni down -v ni se eliminaron imagenes/respaldos.
Verificacion: 15 tablas conservadas, hashes iguales en 14. usuarios_sistema sigue
con dos registros; su hash cambio durante la ventana y se comprobo un inicio de
sesion cuatro segundos despues del inventario inicial. No se ejecutaron SQL de
escritura durante la limpieza. HTTP login 200 y MariaDB saludable.
Los volumenes antiguos quedan disponibles para recuperacion; arrancar Compose
desde el worktree viejo recrearia el grupo anterior. Usar esta rama y 8080.
