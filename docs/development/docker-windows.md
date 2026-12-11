# Docker en Windows: entorno local reproducible

## Que queda preparado

PHP 8.4.28, Laravel 13.46.0, MariaDB 11.4.14 LTS, Composer y Node 22.24.0.
Imagenes fijadas por digest y dependencias instaladas desde los lockfiles.
XAMPP puede permanecer instalado y en funcionamiento. Docker Desktop debe usar
contenedores Linux/WSL2. No necesitas PHP, Composer, npm ni MariaDB de XAMPP para
este flujo. Docker tampoco repara un disco defectuoso o cierres forzados.

El codigo de esta rama tiene cambios pendientes de revision/commit/push: el
segundo computador NO puede obtener esta version exacta mediante git pull hasta
que se autorice consolidarlos y publicarlos. No copiar vendor/node_modules ni
carpetas de datos del motor. Los comandos siguientes son para esa version.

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
predeterminado es mantenimientos_dev_v2, diferente de mantenimientos (original).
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

La carpeta destino debe ser nueva. Contiene database.sql, evidence.tar.gz,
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
incluirlos. No ejecutar npm audit fix --force: la revision actual encontro 41
avisos npm (5 criticos); requieren una etapa propia de triaje/actualizacion.
La auditoria Composer de la etapa anterior quedo en cero; son ecosistemas distintos.

## Uso diario y actualizaciones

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

## Estado comprobado en este computador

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
