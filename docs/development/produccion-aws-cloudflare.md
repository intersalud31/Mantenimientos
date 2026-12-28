# Preparación de producción: AWS y Cloudflare

**Borrador, no listo para despliegue:** la imagen se construyó una vez, pero
faltan las pruebas de arranque, HTTPS, aislamiento de evidencias y recuperación
en el destino. La topología AWS y la cadena de proxies aún no están definidas.

El archivo `compose.production.yaml` es independiente del entorno local. Prepara una imagen con Apache y PHP, dependencias Composer de producción y recursos compilados en una etapa Node separada. No incluye Node ni el servidor de desarrollo en la imagen final. La aplicación escucha HTTPS y no expone el almacenamiento documental; las evidencias TI y SGI conservan sus rutas. El código de esta configuración no despliega, migra ni importa datos.

## Antes de publicar

1. Identificar servicio AWS, dominio, base de datos, redes y responsable; revisar versiones y permisos. El ejemplo supone Docker Compose en una sola instancia, no configura ECS, balanceadores ni RDS.
2. Definir el DNS bajo Cloudflare y habilitar HTTPS obligatorio y Full (strict). Instalar un certificado de origen vigente y válido para el dominio, de CA pública o Cloudflare Origin CA. Restringir el origen mediante firewall/security group y valorar Authenticated Origin Pulls. Vigilar y renovar certificados. La red, certificados y DNS son externos a este repositorio.
3. Definir cómo se restaura la IP real a través de la cadena exacta de proxies confiables. Esta plantilla no confía en cabeceras enviadas por clientes; mientras no se configure, las limitaciones por IP y registros pueden agrupar a los usuarios detrás de Cloudflare. No confiar en todos los proxies.
4. Crear fuera del repositorio un archivo de entorno protegido, accesible solo al responsable, con `APP_KEY`, `APP_URL=https://dominio`, `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `SESSION_DRIVER=file`, `CACHE_DRIVER=file`, `QUEUE_CONNECTION=sync`, `FILESYSTEM_DRIVER=local` y `LOG_LEVEL=warning`. Conservar la clave existente cuando proceda; no generar otra sobre datos existentes. No incluir los secretos en Git ni en la imagen. Compose expone estas variables al proceso y a administradores Docker: restringir acceso al host y al daemon; usar el gestor de secretos de AWS cuando se conozca el destino.
5. Suministrar `PRODUCTION_ENV_FILE`, `TLS_CERTIFICATE_FILE` y `TLS_PRIVATE_KEY_FILE` como rutas externas. El enlace por defecto es `127.0.0.1:8443`; cambiar `HTTPS_BIND_ADDRESS` y `HTTPS_PORT` solo tras revisar firewall y topología. No compartir certificados por chat.
6. Preparar volúmenes persistentes separados, respaldo consistente de BD y ambos almacenes, copia externa y restauración ensayada. Los volúmenes Compose son nuevos; no apuntan ni importan automáticamente la base o archivos locales. Confirmar destino y respaldo antes de migraciones o restauraciones autorizadas.
7. Revisar el scheduler: el perfil opcional `scheduler` ejecuta `mantenimientos:sincronizar-proximos` cada hora y modifica TI. Activarlo solo después de validar el destino y asegurar una sola instancia. El almacenamiento de caché compartido permite `withoutOverlapping` entre el servidor y el scheduler, no entre instalaciones independientes.
8. Definir supervisión y retención: los logs van a stderr con rotación Docker limitada. Los errores de aplicación no deben contener secretos; alertar ante caídas, capacidad, fallos del scheduler y respaldos. Realizar pruebas de roles, carga y descarga de evidencias y acceso directo denegado, y probar restauración. La suite aislada no sustituye pruebas en el destino.

Comando de validación de configuración, con rutas de prueba en variables de proceso: `docker compose -f compose.production.yaml config --quiet`. La publicación, restauración, migraciones y activación del scheduler requieren autorización y precondiciones separadas. No ejecutar `up` en el servidor operativo durante la preparación.
