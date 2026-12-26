# AGENTS.md

## Contexto

Proyecto Laravel 13 con integracion a un esquema legacy TI y backend SGI separado. La autenticacion usa `usuarios_sistema` y el panel TI esta protegido por `legacy.auth` y `can:access-panel`; SGI tiene permisos propios.

La arquitectura detallada, la compatibilidad legacy, la seguridad y las decisiones tecnicas estan documentadas en `docs/`.

Entorno actual declarado por el responsable: desarrollo local, sin produccion ni usuarios operativos. Esto no convierte los datos, historicos o archivos existentes en descartables; verifica de nuevo el contexto si cambia el despliegue.

El responsable autorizo el 23/12/2026 actualizar la aplicacion habitual Docker en 8082 y aplicar sus migraciones pendientes cuando se incorporen cambios. Para `mantenimientos_local_20261211` y su base `mantenimientos_ti_sgi`, esa autorizacion persiste sin nueva confirmacion, siempre que se verifiquen el destino, las precondiciones, la validacion pertinente, un respaldo adecuado de base y evidencias y el plan de recuperacion antes de intervenir. No autoriza seeders, rollbacks destructivos, restauraciones, eliminaciones, ni intervenciones en otros entornos. Ante una precondicion incumplida o riesgo nuevo no resuelto, detenerse y explicarlo.

## Flujo obligatorio y criterio tecnico

- Confirma la ruta del repositorio y lee este archivo completo antes de cada tarea. Revisa instrucciones de ancestros y `AGENTS.override.md`/`AGENTS.md` aplicables al directorio intervenido; respeta su alcance y la prioridad de instrucciones del entorno.
- Revisa `git status --short`; entiende el objetivo, los consumidores, las reglas de negocio y las pruebas del codigo afectado antes de editar. Explora progresivamente rutas, controlador, servicios, repositorios, vistas y pruebas segun el impacto, sin leer todo el proyecto por defecto.
- Optimiza calidad-costo-beneficio: reutiliza contexto comprobado mientras siga vigente y amplia la lectura solo ante dependencias, cambios o dudas relevantes. Evita repetir analisis o comandos sin nueva evidencia ni progreso; si hay bloqueo, informa la causa y el siguiente paso. Nunca reduzcas seguridad, calidad o validacion necesaria para ahorrar tokens.
- Usa criterio de ingenieria senior: diferencia el objetivo funcional de la estrategia sugerida. Si una propuesta es insegura, innecesaria o incompatible, explica el motivo y propone una alternativa antes de ejecutarla.
- Compara alternativas proporcionales, impactos, riesgos y recuperacion. Explica el plan antes de editar y divide el trabajo en etapas cuando facilite su ejecucion; no pidas autorizacion adicional para etapas comprendidas en una tarea ya autorizada.
- Una implementacion autorizada comprende analisis, desarrollo, integracion y resolucion de conflictos, correccion de errores, pruebas y validacion final dentro de su alcance. Continua autonomamente ante fallos de pruebas o dificultades tecnicas y trabaja en resolverlos. Detente solo ante un impedimento real que no puedas resolver de forma segura, falta de permisos o una decision funcional no autorizada; informa la causa y lo intentado. Esta autorizacion no sustituye las autorizaciones especificas necesarias para datos reales, migraciones, dependencias, efectos externos o publicacion.
- Implementa incrementalmente, revisa el diff, valida el comportamiento afectado y actualiza solo la documentacion necesaria. En una auditoria no implementes correcciones sin autorizacion.

## Proteccion y alcance

- Haz cambios minimos y localizados; no refactorices fuera del alcance.
- Conserva los cambios existentes del usuario.
- No borres ni sobrescribas codigo, datos, dumps, backups o carpetas de rescate sin autorizacion.
- No abras ni reproduzcas secretos de `.env`, `.env.testing` o copias de respaldo.
- No modifiques datos reales, migraciones, seeders o rollbacks sin autorizacion expresa. La autorizacion permanente para migraciones de la base habitual esta delimitada en Contexto; no autoriza seeders ni rollbacks.
- No hagas `git add`, commit ni push sin autorizacion.
- Conserva los cambios pendientes y resuelve las incompatibilidades dentro del alcance autorizado. Si no puedes conciliarlos sin descartar trabajo ajeno o tomar una decision no autorizada, deten solo la parte afectada y consulta; continua el trabajo independiente que sea seguro.
- Aplica los cambios autorizados en la aplicacion local habitual al terminarlos y verifica que esten disponibles. Esta autorizacion permanente cubre actualizar el codigo y las vistas locales; las migraciones, los cambios de datos, las restauraciones y las publicaciones externas mantienen sus requisitos de autorizacion y proteccion. No ejecutes comandos Git destructivos ni descartes trabajo ajeno.
- No elimines funcionalidades ni cambies reglas de negocio por suposicion. No hagas refactors masivos ni agregues dependencias sin justificar necesidad, compatibilidad y seguridad, y obtener autorizacion.
- No ocultes errores ni debilites controles para hacer funcionar una caracteristica. No alteres pruebas solo para obtener resultados exitosos.

## Convenciones de implementacion

- Aplica KISS, YAGNI, DRY y SOLID con proporcionalidad: cohesion, responsabilidades claras, nombres comprensibles y reutilizacion antes de nuevas capas. Usa inyeccion de dependencias cuando aporte valor; no impongas patrones ni migracion completa a Eloquent.
- Conserva PSR-4, estilo local y convenciones Laravel; usa PSR-12/PER como referencia compatible, sin reformatear archivos ajenos al cambio. Agrega tipos donde sean compatibles con contratos y datos legacy; no impongas `strict_types` globalmente.
- Verifica versiones con manifests, lockfiles y runtime: Composer requiere Laravel `^13.0`, PHP `^8.4.1` y PHPUnit `^12.5`. Docker fija PHP, Composer, MariaDB y Node por digest; consulta `docs/development/docker-windows.md`. No confundas el CLI Windows con el contenedor ni actualices dependencias fuera del alcance.
- Frontend: Blade y Laravel Mix/Webpack, no asumir Vite. Revisa parciales y pruebas de renderizado al modificar vistas. Preserva UTF-8, tildes y nombres; nunca repares historicos mediante conversiones o sustituciones masivas no autorizadas.

- Controllers coordinan solicitudes; la logica de negocio pertenece a Services.
- SGI: el alta y la edicion de activos, actividades de ubicacion y planes se realizan desde Cronograma; Inventario por ubicacion conserva consultas, historiales y traslados.
- SGI: cada equipo o activo debe tener identidad, observaciones y ciclo de fechas independientes por plan. Retirar progresivamente los flujos de conjuntos y planes por cantidad, sin eliminar ni alterar historicos. El alta de varias unidades debe crear unidades independientes; no individualizar datos existentes automaticamente. La decision y sus pendientes estan en `docs/adr/0031-sgi-fechas-individuales.md`.
- Las consultas y escrituras sobre el esquema legacy pertenecen a `app/Services/Legacy`.
- Blade no debe contener consultas ni calculos de negocio.
- Compatibilidad actual de autenticacion: `usuarios_sistema`, `password_hash`, `estado`, `rol`, sesion `usuario_autenticado`, `legacy.auth` y `can:access-panel`. Preserva sus contratos salvo cambio expresamente autorizado; la obligacion permanente es proteger identidad, sesiones y autorizacion, no perpetuar mecanismos vulnerables. Conserva CSRF.
- Usa transacciones cuando una operacion cambie varias tablas o requiera auditoria atomica.
- Conserva comentarios humanos en `mantenimientos.observaciones`; registra trazabilidad tecnica mediante `mantenimiento_eventos`.
- Compatibilidad actual de PDF: `Storage::disk('public')` y `storage:link`. No cambies almacenamiento ni accesos incidentalmente; esta convencion no impide una correccion de seguridad autorizada, con preservacion de historicos, consumidores y pruebas.
- Mantiene colores, tipografia, componentes y patrones visuales existentes en cambios de UI.

## Seguridad y manejo de errores

- Verifica autenticacion, estado activo, revocacion de sesiones y autorizacion en servidor para cada accion/recurso afectado. No supongas que acceso al panel implica permiso funcional nuevo; valida la matriz de roles antes de ampliarla.
- Valida tipos, longitud, formato e identificadores contra el esquema real. Usa bindings SQL; no interpoles entradas en SQL raw. Escapa salida segun contexto para evitar XSS; conserva CSRF y comprueba pertenencia/acceso para evitar IDOR.
- Para PDF valida tipo, tamano y ruta; no confies en nombre o MIME del cliente como unica defensa. Protege contra traversal y sobrescritura. Conserva almacenamiento y URLs legacy hasta aprobar su cambio; el disco publico no garantiza autorizacion.
- Coordina archivos y BD con compensacion: elimina solo archivos nuevos de la operacion fallida, nunca historicos; contempla excepciones, reemplazos y fallos de limpieza. Una transaccion SQL no revierte un archivo.
- Usa minimo privilegio, secretos fuera de Git y errores generales al usuario; registra contexto tecnico util sin credenciales, tokens ni datos personales innecesarios. No silencies excepciones sin trazabilidad ni confundas fallo con exito.
- Antes de cambios de seguridad o dependencias consulta documentacion oficial de la version aplicable y revisa vulnerabilidades con herramientas disponibles; no declares cumplimiento OWASP ni seguridad completa por una inspeccion parcial. No cambies debug, logs o configuracion permanente para ocultar fallos locales.
- Identifica tecnologias fuera de soporte y compatibilidades no garantizadas en el entorno realmente utilizado; distingue fin de soporte de vulnerabilidades concretas. Las auditorias de Laravel 11/MariaDB 10.4 describen entornos anteriores, no el Docker actualizado. No actualices dependencias fuera de una etapa autorizada.

## Datos, historicos y recuperacion

- Confirma conexion y esquema reales mediante lectura autorizada antes de cambios de datos/esquema; no asumas tablas, indices o foreign keys por migraciones o documentacion. No expongas secretos para verificar la conexion.
- Preserva fechas, evidencias, observaciones y estados historicos salvo autorizacion especifica. Conserva aliases y fallback textual de reversiones mientras existan consumidores historicos; no agregues nuevas marcas automaticas a observaciones en flujos migrados.
- Mantiene atomicos cambio de estado y evento. Evalua concurrencia, bloqueos y precondiciones dentro de la misma transaccion; aplica idempotencia cuando reintentos puedan duplicar efectos. No agregues foreign keys sin revisar tipos y registros huerfanos.
- Separa consultas de escrituras en cambios nuevos; identifica efectos secundarios de consultas legacy antes de invocarlas, incluso en auditorias. Revisa equivalencia de conteos/listados y rendimiento sin optimizar a ciegas.
- Cambios reales, migraciones, seeders, rollback y eliminaciones requieren autorizacion expresa, alcance verificable, respaldo y plan de recuperacion adecuados. Para migraciones de la base habitual aplica la autorizacion permanente de Contexto. No ejecutes `migrate:fresh`, `refresh` o `reset` sobre datos reales.
- Antes de una restauracion autorizada, inspecciona el SQL (incluidos `USE`, DDL, triggers y rutinas) y usa aislamiento y credenciales que no puedan escribir en la BD activa. No alteres originales; un dump existente no acredita recuperacion probada. Verifica tambien respaldo y correspondencia de evidencias.

## Validacion

- En desarrollo se permite ejecutar pruebas locales dentro del alcance autorizado. Reutiliza el perfil Docker `test` existente para pruebas SQL: tiene BD temporal y volumenes separados. `phpunit.xml` fija `mantenimientos_normalizacion_pruebas` y `CreatesApplication` verifica nombre y ausencia de URL, pero no el servidor: revisa tambien host, credenciales, fixtures y archivos. `APP_ENV=testing` o transacciones no bastan para proteger datos. Las pruebas puras no requieren Docker ni SQL.
- Si una prueba puede eliminar, sobrescribir o alterar informacion que deba conservarse, usa protecciones proporcionales: datos temporales identificables, transacciones verificadas, `Storage::fake`, dobles, respaldo recuperable o aislamiento cuando sea necesario. No ejecutesla si no puedes proteger esa informacion; informa el bloqueo y solicita la decision necesaria. Las pruebas no autorizan cambios persistentes a datos existentes ni migraciones fuera del alcance.
- En futuros entornos de produccion no ejecutes pruebas que escriban, migren, limpien o alteren archivos sobre recursos operativos: usa aislamiento respecto de ellos. Manten las autorizaciones expresas para intervenciones reales y no expongas secretos al verificar entornos.

- Ajusta la validacion al riesgo: empieza por la prueba mas cercana; usa Feature para auth, rutas, panel, servicios compartidos o migraciones, y Unit para reglas reutilizables. Ejecuta la suite completa cuando el cambio atraviese varias capas o el riesgo de regresion lo justifique. Para cambios solo documentales revisa contenido, referencias y diff, sin ejecutar tests de aplicacion innecesarios.
- No cierres una tarea con fallos provocados por la intervencion.
- Cubre exito, limites, entradas invalidas, permisos/sesion, excepciones y rollback; agrega concurrencia/idempotencia y consistencia archivo-BD cuando el cambio lo requiera. Usa `Storage::fake('public')` y dobles donde corresponda, sin confundir simulacion con validacion real.
- Comandos del repositorio, tras verificar precondiciones:
  - Prueba enfocada: `php artisan test tests/Feature/PanelActionFlowTest.php --do-not-cache-result` o `php artisan test --filter=NombreDelTest`.
  - Suite completa: `php artisan test --do-not-cache-result`.
  - Sintaxis PHP: `php -l ruta/al/archivo.php`; diff: `git diff --check`, `git diff` y `git status --short`.
  - Frontend cuando aplique: `npm run dev` o `npm run prod` (generan assets; revisar su diff).
- No hay PHPStan ni Pint declarados en Composer; no afirmes haber ejecutado analisis estatico o formateadores ausentes ni los instales sin autorizacion. Sintaxis no equivale a pruebas funcionales.
- Informa comandos, resultados, fallos previos y limitaciones. Nunca declares pruebas exitosas sin ejecutarlas ni ocultes fallos con cambios de expectativas o desactivacion permanente del logging.

## Documentacion

Consulta segun el alcance:

- Arquitectura: `docs/architecture/overview.md`
- Compatibilidad legacy: `docs/legacy/legacy-compatibility.md`
- Reversiones: `docs/legacy/reversions.md`
- Autenticacion: `docs/security/authentication.md`
- Autorizacion: `docs/security/authorization.md`
- Datos sensibles: `docs/security/sensitive-data.md`
- Esquema e integridad: `docs/database/`
- Pruebas: `docs/testing/`
- Entorno y Git: `docs/development/docker-windows.md`. Aplicacion habitual integrada en 8082: `docs/development/ti-sgi-integration.md`, base Docker mantenimientos_ti_sgi con TI recuperado y SGI inicialmente vacio. Ya NO es la demo: no ejecutar fixtures, inicializadores ni pruebas sobre esa informacion. La demo previa quedo desconectada; no reactivarla ni escribir en XAMPP/scheduler sin autorizacion.
- Decisiones: `docs/adr/`

Actualiza o crea un ADR cuando una tarea cambie autenticacion, estados, bitacora, esquema, compatibilidad legacy o una transaccion critica.

La documentacion debe distinguir implementacion comprobada, riesgos, supuestos y mejoras futuras. Contrasta auditorias historicas con codigo actual; evita documentos redundantes y no presentes recomendaciones como implementadas.

## Definition of Done

- Objetivo y causa (si aplica) comprendidos; solucion justificada con evidencia y riesgos evaluados.
- Solo cambios intencionales del alcance, compatibles con contratos legacy y controles de seguridad.
- Pruebas pertinentes y regresion ejecutadas con las protecciones de entorno y datos indicadas arriba, o limitaciones expresamente informadas sin declarar validacion completa.
- Diff, sintaxis y estado Git revisados; documentacion necesaria actualizada sin secretos.
- Entrega con archivos afectados, cambio realizado, validaciones, riesgos residuales y pendientes; respeta las autorizaciones de etapa y publicacion definidas arriba.

## Referencias tecnicas

Consulta segun el cambio, sin tratar estas referencias como certificacion del proyecto:
- [Instrucciones AGENTS.md](https://developers.openai.com/codex/guides/agents-md).
- [Laravel 11: pruebas](https://laravel.com/docs/11.x/testing) y [transacciones y consultas](https://laravel.com/docs/11.x/database).
- [PHP: declaraciones de tipos](https://www.php.net/manual/en/language.types.declarations.php) y [PHP-FIG PER Coding Style](https://www.php-fig.org/per/coding-style/).
- [OWASP: carga de archivos](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html) y [ASVS](https://owasp.org/www-project-application-security-verification-standard/).
- [Git: revision de diferencias](https://git-scm.com/docs/git-diff).
- [OpenAI: instrucciones y exploracion proporcional](https://developers.openai.com/blog/rethinking-skills-and-prompts-for-gpt-6-astra).
- [Laravel 11: almacenamiento](https://laravel.com/docs/11.x/filesystem) y [politica de soporte](https://laravel.com/docs/11.x/releases).
