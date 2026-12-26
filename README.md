# Mantenimientos Laravel: TI y SGI

Aplicación Laravel única con autenticación compartida y permisos independientes para TI y SGI. El entorno habitual de este computador usa **Docker**, aunque el código esté dentro de la carpeta de XAMPP.

**Acceso habitual: http://localhost:8082/login**

## 1. Qué entorno debo iniciar

| Componente | Uso en este proyecto |
|---|---|
| Docker Desktop, contenedores Linux | Necesario: ejecuta Laravel/PHP y MariaDB |
| XAMPP Apache | No es necesario para la aplicación actual |
| XAMPP MySQL/MariaDB | No es la base utilizada por Docker; no iniciarlo para esta aplicación |
| PHP, Composer y Node de Windows | No son necesarios para el arranque habitual con Docker |
| Carpeta del código | `C:\xampp\htdocs\Mantenimientos-Laravel` |

La configuración Compose verificada el **14/12/2026** utiliza:

- Proyecto Docker: `mantenimientos_local_20261211`.
- Servicio `app`: Laravel, publicado solo en `127.0.0.1:8082`.
- Servicio `db`: MariaDB, sin puerto publicado en Windows.
- Base compartida TI + SGI: `mantenimientos_ti_sgi`.
- Host de BD dentro de Docker: `db:3306`. No es `127.0.0.1:3306` de XAMPP.
- Configuración privada de Compose: `.docker.env`; el wrapper `docker.ps1` la utiliza automáticamente.
- Código incluido en la imagen; datos, evidencias y dependencias en volúmenes persistentes.

En la revisión documental ambos servicios de este proyecto estaban detenidos; Docker sí estaba disponible. Otros proyectos, como CAAS en 8080, son independientes: no hay que detenerlos ni usar su dirección para entrar aquí.

## 2. Iniciar la aplicación habitual: pasos exactos

### Paso 1: abrir Docker Desktop

Abre **Docker Desktop** desde Inicio y espera a que el motor esté listo. Debe utilizar contenedores Linux.

Opcionalmente, esta es la ruta de Docker Desktop encontrada en este computador:

```powershell
Start-Process -FilePath "$env:LOCALAPPDATA\Programs\DockerDesktop\Docker Desktop.exe" -WindowStyle Hidden
```

En otro computador puede estar instalado en otra ubicación; en ese caso ábrelo desde Inicio. No ejecutes el comando repetidamente si ya está abierto.

### Paso 2: abrir PowerShell y entrar al proyecto

```powershell
Set-Location -LiteralPath "C:\xampp\htdocs\Mantenimientos-Laravel"
Get-Location
Test-Path .\docker.ps1
Test-Path .\.docker.env
```

Los dos `Test-Path` deben devolver `True`. Si falta `.docker.env`, **no generes otra configuración a ciegas**: contiene claves y selecciona el proyecto y los volúmenes correctos. Consulta la sección de instalación en otro computador.

### Paso 3: comprobar Docker e iniciar

Ejecuta estos comandos en PowerShell:

```powershell
docker info --format '{{.OSType}}'
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 up -d app
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 ps
```

- El primer comando debe indicar `linux`.
- `up -d app` inicia también `db`, porque la aplicación depende de ese servicio.
- `db` debe aparecer como `healthy` y `app` como iniciado.
- No hace falta ejecutar `php artisan serve`: el contenedor ya lo hace.
- Puedes cerrar esa terminal después del arranque; deja Docker Desktop abierto.

Si `docker` no se reconoce en PowerShell, abre una nueva terminal tras abrir Docker Desktop. El wrapper busca además las ubicaciones de instalación por usuario y global; no reemplaces la configuración del proyecto para resolver el PATH.

### Paso 4: esperar al servidor y abrir el navegador

El arranque verifica/instala dependencias desde `composer.lock`, descubre paquetes y arranca Laravel. Puede tardar unos segundos, especialmente después de reconstruir la imagen.

```powershell
Start-Process "http://localhost:8082/login"
```

Comprobación opcional, cuando haya terminado el arranque:

```powershell
(Invoke-WebRequest -Uri "http://localhost:8082/login" -UseBasicParsing -TimeoutSec 10).StatusCode
```

El resultado esperado es `200`. Si se consulta demasiado pronto, espera unos segundos y vuelve a comprobar.

**No uses para esta instalación** `http://localhost/Mantenimientos-Laravel/public`, el puerto 8080 de otro proyecto ni `http://127.0.0.1:8000`: pueden ejecutar otra configuración o conectarse a una base diferente.

### Iniciar si PowerShell bloquea scripts

Los comandos anteriores ya ejecutan el wrapper con `ExecutionPolicy Bypass` únicamente para ese proceso. No es necesario modificar permanentemente la política de ejecución de Windows ni abrir PowerShell como administrador.

## 3. Detener y volver a iniciar sin perder información

Desde la misma carpeta:

```powershell
# Detener solamente esta aplicación y su MariaDB
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 stop app db

# Volver a iniciar conservando la base y los archivos
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 up -d app
```

Los volúmenes permanecen. **No utilices `down -v`, `docker volume prune` ni elimines volúmenes desde Docker Desktop.**

Para reiniciar solo Laravel si fuera necesario:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 restart app
```

Esto no reconstruye el código. Espera de nuevo a que el servidor responda.

## 4. Después de modificar PHP, Blade o configuración del proyecto

La imagen contiene el código: guardar un archivo en Windows no lo actualiza automáticamente en el contenedor. Tras revisar los cambios:

```powershell
Set-Location -LiteralPath "C:\xampp\htdocs\Mantenimientos-Laravel"
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 up -d --build app
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 exec -T app php artisan view:clear
```

La reconstrucción conserva los volúmenes. `view:clear` elimina únicamente vistas compiladas, no evidencias. El arranque **no importa SQL, no ejecuta migraciones, no regenera claves y no carga datos de demostración**.

Si se modifican CSS/JavaScript fuente y se necesita compilar, se utiliza el perfil existente:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 --profile tools run --rm assets
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 up -d --build app
```

Ese comando ejecuta `npm ci` y Laravel Mix y modifica assets generados en `public`: revisar su diff. No es necesario compilar para arrancar cada día. No ejecutar `npm audit fix --force` ni actualizar dependencias incidentalmente.

## 5. Diagnóstico sin reparar ni alterar datos

```powershell
# Servicios de este proyecto
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 ps -a

# Logs recientes (pueden contener información sensible: no publicarlos sin revisar)
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 logs --tail 50 app db

# Rutas y versiones dentro del entorno correcto
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 exec -T app php artisan --version
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 exec -T app php -v
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 exec -T app composer --version
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 exec -T app php artisan route:list
```

Si el puerto 8082 está ocupado, identifica primero al responsable:

```powershell
Get-NetTCPConnection -LocalPort 8082 -State Listen |
    Select-Object LocalAddress, LocalPort, OwningProcess
```

No detengas procesos desconocidos ni cambies el puerto o el nombre de proyecto a ciegas: podrías abrir otra instalación o crear volúmenes vacíos.

## 6. Docker y XAMPP: no son dos formas equivalentes de arrancar

XAMPP puede seguir instalado y atender otros proyectos. **Este proyecto habitual ya no necesita sus botones Start de Apache/MySQL.** No lo desinstales ni detengas servicios de otros proyectos por esta guía.

Ejecutar `php artisan serve` desde Windows, o abrir el proyecto mediante Apache, puede leer el `.env` local y apuntar a la base antigua de XAMPP. No garantiza usar `mantenimientos_ti_sgi` ni las mismas dependencias que Docker. No se documenta como alternativa operativa intercambiable.

Si se necesita específicamente ejecutar la aplicación fuera de Docker, debe prepararse y validarse esa conexión/versiones por separado. No copiar claves ni apuntar XAMPP al directorio de datos de MariaDB Docker.

Para administrar bases con phpMyAdmin, no asumir que el phpMyAdmin de XAMPP muestra MariaDB Docker. El servicio `db` de este proyecto no publica 3306 y Compose no incluye phpMyAdmin. No es necesario instalarlo ni exponer la BD para utilizar TI/SGI.

## 7. Estado funcional actual

### TI

- Autenticación sobre `usuarios_sistema`, no sobre `users`.
- Inventario, reportes semestrales, próximos, programados, realizados y notificaciones.
- Programación y ejecución con evidencia PDF, eventos e historial compatible con legacy.
- Gestión de personas, asignaciones y devoluciones de equipos, con historial y controles documentados en ADR 0021 y 0022.
- Compatibilidad de navegación legacy por `apartado`.

### SGI

- **Decisión funcional:** cada equipo o activo físico debe tener identidad, observaciones y fechas independientes para cada plan. Las altas múltiples crean unidades individuales; los conjuntos con un plan compartido dejan de ser la modalidad objetivo. La sustitución es progresiva y no autoriza alterar historiales existentes. Véase [ADR 0031](docs/adr/0031-sgi-fechas-individuales.md).
- **Estado del cambio:** la creación por conjuntos está bloqueada en el alta de Cronograma; aún existen datos y componentes históricos por cantidad que requieren conciliación y adaptación antes de retirarlos. La migración del ciclo individual se aplicó a la base habitual el 23/12/2026; la integración no está completamente validada ni concluida.
- Cronograma con campos del formato SGI-FOR-015, elementos y planes independientes de TI.
- Frecuencias predefinidas/personalizadas, anclajes y múltiples ocurrencias mensuales.
- Próximos calculados sin escribir al consultar; programación con snapshot y validación en servidor.
- Programados, ejecuciones completas y consulta de ejecutados; constancia PDF opcional según ADR 0020.
- Propuestas revisables y confirmaciones, conservadas para sus consumidores.
- Permisos SGI explícitos, revocación y protección del último administrador.
- Selector de módulos y shell visual compartidos con TI, sin mezclar permisos o notificaciones.

La programación/ejecución operativa actual se amplía en ADR 0018–0020; no interpretar las exclusiones históricas del primer piloto como ausencia actual de esas funciones. No se afirma que estén implementados todos los requisitos futuros (indicadores, costos, cierre anual, etc.).

### Rutas de entrada

| Apartado | Ruta |
|---|---|
| Login compartido | `/login` |
| TI | `/panel` |
| Inventario TI | `/panel/usuarios` |
| Próximos TI | `/panel/proximos` |
| Programados TI | `/panel/programados` |
| Realizados TI | `/panel/hechos` |
| Cronograma SGI | `/sgi` |
| Próximos SGI | `/sgi/proximos` |
| Programados SGI | `/sgi/programados` |
| Ejecutados SGI | `/sgi/ejecutados` |
| Revisión de propuesta | `/sgi/proposals/{uuid}` |
| Administración SGI backend | `/sgi/security` |

Usa tu cuenta habitual y contraseña existente. No se publican contraseñas reales ni se utilizan cuentas de demo en la aplicación integrada. El acceso TI admite los roles legacy autorizados; SGI requiere `sgi.access` y el permiso específico. Ser administrador TI no concede SGI automáticamente.

## 8. Datos, evidencias y recuperación

La integración autorizada recuperó TI desde el SQL del responsable, verificó conteos y hashes e incorporó las estructuras SGI vacías al inicio. **Eso no significa que la base siga vacía ni que los conteos de integración sean conteos actuales.**

- La BD y las evidencias viven en volúmenes Docker; Git no las transporta.
- El `storage/app/public` de Windows no se sincroniza automáticamente con el volumen de evidencias.
- La configuración privada `.docker.env` no está en Git. Conservar sus claves; no regenerarlas ni sobrescribirla.
- Se conservaron las rutas de dos evidencias ausentes al integrar: mantenimientos 65 y 73. Su recuperación sigue documentada; no reasignar PDFs por nombre solamente.
- Un SQL anterior no respalda nuevos registros posteriores ni los archivos PDF. Para recuperación integral se necesitan ambos.
- No ejecutar inicializadores de demo, importaciones SQL, bootstrap de administrador ni migraciones como parte del arranque normal.
- Las migraciones raíz asumen un esquema legacy existente; no son una reconstrucción automática completa.

Detalle de la integración: [TI + SGI](docs/development/ti-sgi-integration.md).
Backups y restauración: [guía Docker](docs/development/docker-windows.md). Cualquier restauración requiere destino verificado, autorización y controles de integridad; no se ejecuta por seguir las instrucciones de inicio.

## 9. Instalar en otro computador

**No es lo mismo que iniciar esta instalación ya preparada.** Clonar el código no recupera la BD, los PDF ni las claves locales.

1. Instalar/abrir Docker Desktop con contenedores Linux.
2. Obtener la rama y commit correctos sin sobrescribir cambios.
3. Revisar la guía Docker y preparar un proyecto/puerto sin colisiones.
4. Solo si no existe configuración, inicializarla según la guía y el destino elegido.
5. Recuperar un bundle autorizado y verificado en un destino vacío; conservar la clave adecuada si hay información cifrada.
6. Revisar y autorizar migraciones pendientes, sin cargar demos.
7. Validar TI, SGI, permisos y evidencias antes de adoptarlo como entorno habitual.

No ejecutar `Initialize-Docker.ps1` sobre la configuración actual ni `Initialize-LocalDemo.php` sobre la base habitual.

## 10. Pruebas automatizadas aisladas

No ejecutar `php artisan test` en el servicio `app` ni sobre XAMPP: contienen o pueden apuntar a información que debe conservarse.

Para una ejecución autorizada, usando el perfil existente:

```powershell
Set-Location -LiteralPath "C:\xampp\htdocs\Mantenimientos-Laravel"
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 --profile test up -d --wait test-db
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 --profile test run --build --rm tests
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 --profile test stop test-db
```

Revisar el resultado de `run` antes de considerar la validación exitosa; `stop` no acredita que las pruebas hayan pasado. `docker/test.sh` ejecuta la suite Feature/Unit y luego integración SGI. `test-db` usa tmpfs, credenciales sintéticas, sin puerto público y volúmenes de archivos separados. No mantener una preview sintética usando esa misma BD mientras corre la suite.

Para revisar solo documentación basta contenido, referencias y `git diff --check`; no se requiere arrancar la aplicación ni ejecutar pruebas.

## 11. Sincronización horaria TI (no es parte del arranque web)

El código agenda `mantenimientos:sincronizar-proximos` cada hora con `withoutOverlapping`, pero Compose no inicia un scheduler para esta aplicación.

Solo tras autorizar su activación, en otra terminal:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\docker.ps1 exec -T app php artisan schedule:work
```

**Este proceso escribe cuando se ejecuta la tarea.** No iniciarlo simultáneamente en ambos computadores sobre copias que se pretenden mantener como una única fuente vigente. Para detener el proceso interactivo, usar Ctrl+C en esa terminal.

## 12. Tecnologías y documentación

| Componente | Declaración / referencia validada |
|---|---|
| Laravel | `^13.0`; entorno documentado 13.46.0 |
| PHP | `^8.4.1`; imagen fijada 8.4.28 |
| Composer | Imagen fijada por digest; entorno documentado 2.11.3 |
| MariaDB | Imagen 11.4 fijada por digest; entorno documentado 11.4.14 |
| Frontend | Blade, Laravel Mix 6 y Webpack; no Vite |
| Node para assets | Imagen fijada por digest; referencia documentada 22.24.0 |
| Pruebas | PHPUnit `^12.5`, Feature/Unit e integración SGI |

Las versiones del PHP/Node instalados en Windows no determinan las que ejecuta el contenedor. Revisar manifests, lockfiles e imágenes antes de actualizar dependencias.

- [Instrucciones de trabajo](AGENTS.md)
- [Arquitectura](docs/architecture/overview.md)
- [Operación Docker y recuperación](docs/development/docker-windows.md)
- [Integración de datos TI + SGI](docs/development/ti-sgi-integration.md)
- [Compatibilidad legacy](docs/legacy/legacy-compatibility.md)
- [Estrategia de pruebas](docs/testing/testing-strategy.md)
- [Decisiones arquitectónicas](docs/adr/)

## Licencia

MIT.
