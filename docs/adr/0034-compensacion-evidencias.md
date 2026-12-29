# ADR 0034: compensación de evidencias nuevas

## Decisión

En la edición de ejecuciones TI y la ejecución SGI se reserva una ruta aleatoria
que no exista antes de escribir. Si falla la operación, solo se intenta retirar
el archivo nuevo; los PDF históricos y los anteriores a un reemplazo se conservan.
La ruta candidata se registra antes de la escritura para poder limpiar también
archivos parciales cuando el almacenamiento falla.

Si la limpieza devuelve error o lanza una excepción, se registra un evento técnico
con el disco, el hash de la ruta y el tipo de fallo, sin contenido ni nombres de
archivos. La excepción original de la operación se conserva. SGI detiene un
reintento transaccional si no pudo limpiar el archivo del intento anterior.

## Límites

La comprobación de existencia no sustituye una operación exclusiva atómica de
almacenamiento. Los nombres aleatorios reducen la probabilidad de colisión, pero
no eliminan el riesgo bajo concurrencia. Una limpieza fallida puede dejar un
archivo huérfano y requiere supervisión. Esta medida no sustituye copias de
seguridad externas, consistentes y con restauración comprobada.
