# Docker en Windows: entorno local reproducible

## Que queda preparado

PHP 8.4.28, Laravel 13.46.0, MariaDB 11.4.14 LTS y Composer 2.11.3.
Node 22.24.0 fue validado en el otro computador; la imagen de assets esta fijada
por digest, pero no se ejecuto su compilacion en este computador el 11/12/2026.
Imagenes fijadas por digest y dependencias instaladas desde los lockfiles.
XAMPP puede permanecer instalado y en funcionamiento. Docker Desktop debe usar
contenedores Linux/WSL2. No necesitas PHP, Composer, npm ni MariaDB de XAMPP para
este flujo. Docker tampoco repara un disco defectuoso o cierres forzados.

La base de codigo revisada es el commit 018a867 de feature/modulo-sgi, ya publicado
en intersalud31/Mantenimientos. No asumir que ambos PC tienen ese commit o los
mismos datos; verificar Git y entorno antes de actuar. No copiar vendor,
node_modules ni carpetas de datos del motor entre computadores.

## Primer inicio (cada computador)

Abre Docker Desktop y espera que el motor este disponible. Trabaja en la carpeta
que contiene compose.yaml y artisan; puede ser C:\dev\Mantenimientos, fuera de XAMPP.
Con la rama revisada disponible:

```powershell
cd C:\dev\Mantenimientos
powershell -NoProfile -ExecutionPolicy Bypass -File scripts\Initialize-Docker.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File docker.ps1 up -d --build app
powershell -NoProfile -ExecutionPolicy Bypass -File docker.ps1 ps
```

Abre http://localhost:8080. La BD comienza vacia: no se importa ni migra nada al
arrancar. Para recuperar informacion, usa el procedimiento siguiente. El nombre
de proyecto predeterminado es mantenimientos_dev_v2. La base dentro del contenedor
se llama mantenimientos segun Initialize-Docker.ps1; el aislamiento lo proporcionan
el proyecto, red y volumen nuevos, no un nombre de base diferente.
No apuntar DB_HOST a XAMPP ni reutilizar su directorio de datos. En cada PC se
crean volumenes locales distintos, aunque el nombre de proyecto sea igual.

Initialize-Docker.ps1 genera .docker.env con claves aleatorias. No lo sobrescribe
si ya existe. Ese archivo es privado, queda fuera de Git y de la imagen. No lo
compartas por chat ni lo mezcles con .env de XAMPP. Si usas informacion cifrada,
conserva tambien APP_KEY en almacenamiento seguro; no regenerar claves a ciegas.

El codigo se incluye en la imagen, sin montar secretos/backups del equipo dentro
de la aplicacion. Tras editar PHP/Blade/configuracion, repite up -d --build app.
La BD y evidencias persisten en volumenes propios. El codigo no requiere mover
ni eliminar la carpeta del proyecto original.

## Respaldo y traslado (una fuente de datos a la vez)

Git sincroniza codigo, NO bases ni documentos. Define que PC tiene la informacion
mas reciente antes de trasladarla. No editar simultaneamente dos copias esperando
que git pull fusione datos. Cierra sesiones de edicion/escritura durante el respaldo
para obtener correspondencia BD/documentos; single-transaction protege el snapshot
InnoDB, pero no hace atomicos los cambios de archivos concurrentes.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts\Backup-Docker.ps1 -Destination D:\Respaldos\Mantenimientos-2026-12-10
```

La carpeta destino debe ser nueva. Contiene database.sql, evidence.tar.gz, sgi-evidence.tar.gz,
inventory.json, missing-evidence.json y hashes.json. Guardar cifrada y fuera del
repositorio; contiene datos personales y hashes de autenticacion. Copiar el bundle
completo mediante un canal seguro al otro computador. Los hashes detectan cambios
accidentales; no certifican la procedencia de un paquete ajeno. Solo importar
respaldos propios y confiables.

En el computador receptor, iniciar un proyecto NUEVO con BD vacia y luego:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts\Restore-Docker.ps1 -Bundle D:\Respaldos\Mantenimientos-2026-12-10
```

Restore valida hashes, revisa directivas SQL peligrosas y rutas/enlaces del archivo,
usa el usuario limitado a esa BD, rechaza tablas existentes y no reemplaza archivos.
Compara conteos y hashes logicos de todas las tablas. Un respaldo con documentos
ya ausentes sigue teniendolos ausentes: missing-evidence.json conserva id y ruta
para su busqueda. No cambiar las referencias ni generar PDFs sustitutivos.
El inventario incluye referencias SGI vigentes y revertidas, su disponibilidad y
una huella de los archivos. La copia SGI se contrasta con ese inventario antes de
declarar creado el respaldo y despues de restaurar. Los respaldos anteriores sin
sgi-evidence.tar.gz no incluyen constancias privadas SGI; restaurarlos muestra un
aviso y no acredita su recuperacion. Mantener detenidas las escrituras durante
todo el proceso: el volcado SQL y los archivos no forman una captura atomica.

Si el receptor ya tiene datos, NO borrar ni sobrescribir: primero respaldar su
estado y crear otro proyecto/puerto para recuperar y comparar. Se puede seleccionar
otro proyecto con docker.ps1 -p NOMBRE ... y Restore-Docker.ps1 -Project NOMBRE.
Para publicar una segunda instancia, definir APP_PORT en el proceso (p.ej. 8081)
al ejecutar up; no modificar el proyecto original. Si una importacion falla a
mitad de DDL, conservarla para diagnostico y usar otra instancia vacia; no reintentar
sobre tablas parciales ni aplicar down -v.

No migrar SGI ni crear su administrador automaticamente al recuperar. Las nuevas
migraciones y el bootstrap requieren revision y autorizacion explicitas; las
pruebas SGI siguientes usan exclusivamente identidades y datos sinteticos.

## Pruebas y frontend

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File docker.ps1 --profile test up -d --wait test-db
powershell -NoProfile -ExecutionPolicy Bypass -File docker.ps1 --profile test run --build --rm tests
powershell -NoProfile -ExecutionPolicy Bypass -File docker.ps1 --profile test stop test-db
```

test-db usa tmpfs, sin datos reales ni puertos. Incluye solo el esquema legacy y
bases de pruebas, y usa credenciales sinteticas distintas. Al detenerlo se pierde
la fixture temporal, no la BD de desarrollo. Las pruebas no comparten storage ni
vendor con la aplicacion. Para una corrida limpia detener/iniciar test-db; no
apuntar pruebas al servicio db ni a XAMPP.

Compilar recursos sin instalar Node en Windows:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File docker.ps1 --profile tools run --rm assets
powershell -NoProfile -ExecutionPolicy Bypass -File docker.ps1 up -d --build app
```

La compilacion modifica los assets generados de public; revisar su diff antes de
incluirlos. La auditoria del 28/12/2026 reporta 21 paquetes con avisos (7 altos,
9 moderados y 5 bajos; ninguno critico), asociados al arbol de herramientas de
Laravel Mix. Webpack se fija en 5.105.4 porque versiones posteriores eliminan una
API usada por Mix; websocket-driver se ajusta a 0.8.3 para corregir sus avisos.
Los puntos de entrada publicados no importan Axios ni Lodash. Las dependencias de
compilacion no deben exponerse como servidor de desarrollo en produccion. No
ejecutar npm audit fix --force: se debe reevaluar Mix y sus dependencias antes de
actualizar versiones principales. `npm audit --omit=dev` no sustituye inspeccionar
los paquetes realmente incluidos en los recursos publicados.

## Uso diario y actualizaciones

Para administrar la base Docker local con phpMyAdmin, inicia el perfil opcional:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 -p mantenimientos_local_20261211 --profile admin up -d --no-deps phpmyadmin
```

Abre `http://localhost:8083` e inicia sesión con el usuario y la contraseña de
MariaDB definidos para este equipo en `.docker.env` (`DB_USERNAME` y
`DB_PASSWORD`). Son credenciales distintas de las de acceso a la aplicación;
no compartirlas ni publicar ese archivo. El servidor predefinido es `db` y la
base habitual es `mantenimientos_ti_sgi`. El puerto escucha solo en el equipo
local. No ejecutar importaciones, cambios de esquema ni borrados sin verificar
destino y contar con respaldo y autorización correspondientes. Para detener solo
la herramienta: `powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 -p mantenimientos_local_20261211 --profile admin stop phpmyadmin`.
Este perfil es de desarrollo local; no se incluye en la configuración de producción.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File docker.ps1 up -d --build app
powershell -NoProfile -ExecutionPolicy Bypass -File docker.ps1 logs --tail 50 app db
powershell -NoProfile -ExecutionPolicy Bypass -File docker.ps1 stop app db
```

Antes de git pull, revisar git status y conservar cambios locales. Tras obtener
cambios aprobados: reconstruir app, ejecutar pruebas aisladas y revisar por separado
si existen migraciones; el arranque no las ejecuta. Los digests se actualizan de
forma deliberada y probada, no con saltos de imagen/volumen sobre datos viejos.
Nunca copiar /var/lib/mysql ni C:\xampp\mysql\data entre versiones/equipos.

## Estado local comprobado el 11/12/2026

Actualizacion posterior autorizada: 8082 utiliza ahora TI recuperado desde el SQL
vigente del responsable y SGI vacio, con la cuenta habitual. Guia activa:
[ti-sgi-integration.md](ti-sgi-integration.md). El estado de demo/base vacia descrito
a continuacion es antecedente, no la conexion activa. Original XAMPP preservado.

- Proyecto mantenimientos_local_20261211, login HTTP 200 en http://localhost:8082.
- App y db activos; MariaDB saludable sin puerto publicado. Versiones del inicio
  de esta guia verificadas, requisitos Composer correctos.
- Inicialmente se verifico BD vacia. Posteriormente se autorizo y habilito una
  [demo persistente TI + SGI](local-demo.md) en 8082: 28 tablas, cuentas y datos
  exclusivamente sinteticos, sin PDF originales. No restaurar encima ni reinicializar.
- Perfil test: 234 pruebas / 1478 aserciones y 3 de integracion SGI / 54 aserciones,
  sin fallos. test-db se detuvo al finalizar; volumenes previos preservados.
- .docker.env privada generada localmente; no volver a ejecutar Initialize sobre
  ella ni cambiar claves. No se iniciaron migraciones reales ni scheduler.
- XAMPP no fue iniciado/reparado. Su log registra errores InnoDB de secuencia de
  logs y corrupcion o fallo de lectura en sgsst_db/cargo_areas. No acredita por si
  solo corrupcion de mantenimientos ni causa fisica concreta.
- Recuperacion de datos originales PENDIENTE. SQL locales de julio son historicos,
  no fuente vigente acreditada. Preferir obtener y comparar el bundle reciente
  del otro PC; extraccion desde XAMPP danado requiere estrategia/autorizacion.
- 20 PDF locales protegidos (18 contenidos SHA256 distintos) sin alterar originales.
  Respaldo fuera del repositorio en Documents/Mantenimientos-evidence-backups,
  carpeta evidence-20261211-081940-bcdc83c5 con archivos, manifiesto y hashes.
  Sigue en el mismo disco: falta copia externa segura. No sustituye bundle BD+PDF.
- Manifiesto de las 19 referencias del otro PC no disponible aqui: conciliacion
  pendiente, sin bloquear otras etapas. No reasignar por nombre o ID solamente.

## Seguimiento Git: recomendacion pendiente de autorizacion

origin apunta a jaramillog7/LaravelMantenimientos e intersalud31 a
intersalud31/Mantenimientos. feature/modulo-sgi sigue origin/feature/modulo-sgi,
7 commits atras respecto del HEAD local 018a867 en la revision. Se recomienda,
tras verificar de nuevo ramas/remotos, autorizar:

```powershell
git branch --set-upstream-to=intersalud31/feature/modulo-sgi feature/modulo-sgi
```

No se ejecuto este ajuste. No renombrar/eliminar remotos ni integrar main por
consecuencia de esta recomendacion. Git sincroniza codigo, nunca BD/evidencias.

## Antecedente: validacion documentada en el otro computador

Los siguientes resultados corresponden al ADR 0014 y no describen los servicios
actuales de este PC. No trasladar conteos ni diagnosticos entre equipos:

- Original: localhost:8000, Laravel 11.55.0, MariaDB Docker 10.4.34 (vigente para
  esa aplicacion). XAMPP 10.4.32 tambien funciona en 3306; tiene conteos coincidentes
  de 70 usuarios y 165 mantenimientos, sin acreditar igualdad completa de ambas BD.
- Copia nueva: proyecto mantenimientos_recovery_v2, http://localhost:8080,
  Laravel 13.46.0 y MariaDB 11.4.14, independiente de la original.
- Snapshot recuperado: 15 tablas, 70 usuarios, 165 mantenimientos, 29 eventos;
  hashes logicos/conteos iguales en todas las tablas; relaciones revisadas sin
  huerfanos y sin codigos de activo duplicados en esa copia.
- 19 evidencias referenciadas, 19 ausentes en origen y recuperacion. Manifiesto
  privado local: .tools/recovery/missing-evidence.json y final-bundle/missing-evidence.json.
  Pendiente buscarlas en el otro computador, validar PDF/hash y copiar solo los
  archivos correctos a su ruta relativa, sin reemplazar documentos existentes.
- La restauracion del bundle final paso en otro proyecto vacio; repetirla sobre
  una BD poblada fue rechazado. El archivo documental disponible no contiene PDFs;
  no se declara recuperacion de las 19 evidencias.
- Logs XAMPP: cinco mensajes 'Starting crash recovery' en las ultimas 100 lineas,
  no cinco errores de corrupcion. Indican recuperacion tras cierres no limpios;
  no prueban la causa del otro computador, que no se inspecciono.

Para el PC con fallos: conservar error log con fechas, eventos Windows, espacio y
salud de disco, comprobar servicios duplicados/puertos, permisos, antivirus y
cierres abruptos. No eliminar ibdata1, redo logs ni tablas Aria para forzar arranque.
Si falla el disco o WSL2, Docker tambien puede perder datos: respaldos externos
verificados siguen siendo necesarios.

La adopcion de 8080 como entorno principal requiere decision expresa; 8000 y
XAMPP no se sustituyeron ni desinstalaron.

Para mantener la sincronizacion horaria de Proximos en el entorno que decidas
usar, abre otra terminal y ejecuta (despues de validar la copia):

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File docker.ps1 exec -T app php artisan schedule:work
```

Ese comando ESCRIBE cuando corresponde ejecutar la tarea. No se inicio durante
la recuperacion para no modificar el snapshot restaurado. No hace falta ejecutarlo
en ambos PC si solo uno se usa como fuente vigente de informacion.

Notas de esta copia local, anteriores al despliegue del flujo SGI:

Actualizacion posterior a la limpieza autorizada: solo permanece el grupo
mantenimientos_recovery_v2 (app y db). Los contenedores de 8000 y de verificacion
fueron retirados conservando sus volumenes. Para el trabajo diario usar esta rama
y localhost:8080; no iniciar Compose desde el worktree viejo, pues recrearia el
entorno anterior. Un grupo con dos servicios mantiene separados PHP y MariaDB.


Despliegue local de SGI actualizado desde origin/feature/modulo-sgi (177f0c6):
esta instalacion usa localhost:8080 y BD mantenimientos, no la instalacion 8082
mantenimientos_ti_sgi documentada para el otro equipo. Se preservaron ajustes
locales de cookie por proyecto y limpieza; patch/stash previo conservados.
Con autorizacion explicita del responsable se aplicaron las cuatro migraciones
SGI y bootstrap auditado solo para identidad 2. Huella de nombre/correo/password/
rol TI/estado de las dos identidades igual antes/despues. Cuenta 1 sin herencia SGI.
No se ejecutaron inicializadores demo ni se importo SQL de otra instalacion.
Respaldo previo y posterior privados en .tools/sgi-update. Dos eventos programado
se registraron a las 20:42:14/25 mientras la app seguia disponible, antes del
nuevo contenedor iniciado a las 20:43:04 (Bogota): se conservaron sin rollback.
TI mantiene 70 usuarios y 165 mantenimientos, ahora 31 eventos. Tablas operativas
SGI inicialmente vacias. GET autenticados TI y /sgi 200 con sesion transitoria;
login publico 200. No se solicito ni cambio password real. Pruebas aisladas:
248/1604 y 3/54 correctas; tablas fuente no utilizadas para pruebas automaticas.
La imagen ejecuta rutas/vistas/servicio SGI con hashes iguales al codigo actualizado.
Se retiro el contenedor temporal test-db al cerrar; queda un grupo con app y db.
