# Nucleo SGI sin persistencia

## Alcance

ActivityGenerator y ActivityQuantities son clases PHP sin framework, SQL,
reloj global ni archivos. Las pruebas heredan directamente de PHPUnit y se
ejecutan con php vendor/phpunit/phpunit/phpunit tests/Unit/Sgi --do-not-cache-result.
No arrancan la aplicacion ni requieren MariaDB.

## Decisiones

Fechas estrictas YYYY-MM-DD en UTC como fechas civiles, no instantes locales.
Intervalos siempre desde anclaje original: meses/anos ajustan al ultimo dia
sin desplazar la secuencia. Ventanas mensuales explicitas para dos actividades
mensuales; no equivalen a quince dias. Periodos solapados, incluso por ajuste
de febrero, se rechazan. Una ventana se incluye por interseccion con el rango
consultado, conservando sus limites originales. Inicio y fin de vigencia se
aplican al comienzo de la ocurrencia; no se recortan ventanas silenciosamente.

Identidad determinista: plan y ventana original con precision. No incluir
version de plan permite detectar la misma ocurrencia al regenerar. Cambiar
fechas de origen requiere conciliacion en la futura confirmacion, no basta
deduplicar claves. La generacion solo deduplica su resultado en memoria.

Limites: horizonte de 100 anos desde anclaje, intervalo 1..1200, hasta 10000
resultados y 31 periodos por mes. Exceder resultados arroja excepcion, sin
entregar una propuesta parcial. Presets usan las mismas reglas: mensual=meses/1,
trimestral=meses/3, semestral=meses/6, anual=anos/1; no se replica logica.

Cantidades enteras de unidades. Historial en memoria con IDs unicos y motivo.
Cancelacion de saldo y cierre anticipado comparten aritmetica. Reversion
completa conserva la operacion original y reproduce el historial vigente;
rechaza dependencias activas y saldos invalidos, sin modificar estado al fallar.
No es event sourcing de la aplicacion: es un calculador con registro local.

## Limites de esta etapa

No valida permisos, concurrencia SQL, unidades fisicas, inventario, documentos,
reprogramaciones persistentes ni cierre anual. Dependencias de esos futuros
casos deben suministrarse explicitamente. Las cantidades no equivalen a
cobertura de unidades distintas. Sin catalogos, UI, fechas de festivos ni datos
reales. No se modifican TI ni configuracion.

Antes de integrar: validar esquema, restricciones unicas, aislamiento y pruebas
SQL; las pruebas puras no acreditan atomicidad ni exclusion concurrente.
