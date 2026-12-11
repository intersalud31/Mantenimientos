# ADR 0013: actualizacion incremental Laravel 11 -> 12 -> 13

Estado: implementado y validado en aislamiento; sin despliegue ni commit.

## Linea base y consolidacion

Rama feature/modulo-sgi. La estabilizacion TI de ADR 0012 seguia sin commit:
cinco archivos y ADR 0012, 234 pruebas / 1471 aserciones. Se conservaron intactos
los cambios y una instantanea local ignorada en .tools/modernization (patch,
manifests/lock iniciales y ADR), sin interpretar esta tarea como permiso para
commit/push. No hay cambios ajenos que colisionen con Composer.

## Estrategia

Guias oficiales de upgrade 12 y 13; transiciones secuenciales para localizar
incompatibilidades. No se reemplaza esqueleto Laravel, Blade, Mix ni autenticacion.
Se mantiene PHP 8.4.28 y MariaDB 10.4.34, usando la imagen PHP existente y MariaDB
con tmpfs, sin puertos. La base temporal solo recibe DDL CREATE/ALTER del SQL
aportado, sin registros reales; disponibilidad y CHECK TABLE mysql.user OK.

La resolucion de Composer fue dirigida al framework, herramientas de prueba y
paquetes afectados por avisos, con --with-all-dependencies --minimal-changes.
No se desactivaron restricciones de plataforma, bloqueo de seguridad ni auditoria;
no se agregaron excepciones. Se evitaron scripts de publicacion forzada de assets:
update/install --no-scripts, seguido de dump-autoload/package:discover controlado.
No hubo cambios en interfaces ni en archivos publicos.

## Versiones

| Paquete | Base | Intermedio | Final |
|---|---|---|---|
| laravel/framework | 11.x-dev | 12.77.0 | 13.46.0 |
| phpunit/phpunit | 10.5.64 | 11.5.58 | 12.5.37 |
| laravel/tinker | 2.11.1 | 2.11.1 | 3.2.0 |
| laravel/sanctum | 4.3.2 | 4.5.0 | 4.5.0 |
| spatie/laravel-ignition | 2.9.1 | 2.12.1 | 2.13.0 |

Seguridad: Guzzle 7.18.0, CommonMark 2.10.12, Flysystem 3.36.0,
Carbon 3.15.2; componentes Symfony HTTP/Kernel/Mailer/Mime/Routing 7.4.26,
YAML 8.1.14. Las dependencias transitivas cambiaron cuando lo exigieron seguridad
y compatibilidad. No se fuerza Symfony a una major uniforme sin necesidad.
PHP manifest ^8.4.1 refleja el minimo efectivo de paquetes fijados; no cambia PHP.
Framework ^13.0 y PHPUnit ^12.5, versiones estables en lock y contenido coherente.

## Incompatibilidades resueltas

- composer.json/lock desalineados y framework dev: resolucion estable y hash nuevo.
- PHPUnit: esquema XML 12.5, anotacion @dataProvider sustituida por atributo.
- Cuatro clases de pruebas SGI ahora cumplen PSR-4 Tests\\; no cambia su logica.
- PHPUnit 12 aviso de mocks usados como stubs: sustituidos por createStub, sin
  usar atributos de exclusion ni silenciar notices/deprecations.
- Tinker y laravel-ignition actualizados a versiones compatibles con Laravel 13.

## Evidencia

- Laravel 12: 234 pruebas / 1476 aserciones; una deprecacion por metadata antigua.
  Tras corregirla: 24 casos de ese proveedor pasan sin advertencias.
- Laravel 13 primera ejecucion: 234 pruebas / 1478 aserciones, dos pruebas con
  notices de mocks. Se corrigio el tipo de doble de prueba, no expectativas.
- Integracion SGI adicional en Laravel 13: 3 pruebas / 54 aserciones correctas,
  incluyendo transacciones, concurrencia y conversion de asignaciones.
- Instalacion desde cero en volumen de vendor nuevo: 115 paquetes instalados
  exclusivamente desde lock, sin resolver actualizaciones. dump-autoload
  --strict-psr, composer validate --strict --no-check-publish y
  composer check-platform-reqs correctos.
- Auditoria inicial 78 avisos / 11 paquetes; Composer reporto cero tras cada
  transicion. Confirmacion final y suite sobre instalacion nueva al cierre.
Los conteos de aserciones pueden variar entre PHPUnit 10/11/12; se conservan
los 234 casos funcionales y no se eliminaron validaciones para lograr el upgrade.

## Reproduccion y limites

La instalacion nueva usa sgi_modernization_repro_vendor, separada del volumen
mantenimientos_vendor del proyecto activo. No desplegar implicitamente el branch
ni reutilizar caches PHP/autoload de Laravel 11; instalar desde lock y reconstruir
package discovery en el destino autorizado. Los volumenes aislados de dependencias
se conservan localmente como entorno de revision. La BD/red temporales se eliminan.

No se modifica MariaDB ni el contenedor operativo existente. MariaDB 10.4 sigue
fuera de soporte: pasar pruebas no equivale a mantener soporte del motor. Siguen
pendientes respaldo/restauracion actual, ensayo de migraciones SGI sobre copia
verificada y proteccion transversal de identidad/ultimo administrador.
La auditoria Composer solo cubre paquetes PHP conocidos en ese momento; no acredita
seguridad completa del proyecto ni sustituye revision del despliegue.

Siguiente etapa: respaldo recuperable y migracion aislada de MariaDB a LTS mantenida,
validando esquema, datos/evidencias y regresion antes de cualquier cambio operativo.

Fuentes oficiales:
https://laravel.com/docs/12.x/upgrade
https://laravel.com/docs/13.x/upgrade
https://laravel.com/php/docs/12.x/releases

Cierre final: instalacion nueva Laravel 13.46.0 / PHPUnit 12.5.37, 234 pruebas /
1478 aserciones correctas (36.475 s), con --fail-on-phpunit-notice y
--fail-on-phpunit-deprecation. Sin notices, deprecaciones, errores ni fallos.
Auditoria final: cero avisos; lock sin versiones dev. git diff --check correcto.
No hubo commit, push, integracion, despliegue ni escrituras sobre datos originales.
