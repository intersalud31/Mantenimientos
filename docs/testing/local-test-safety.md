# Ejecucion segura local

PHPUnit fija DB_DATABASE=mantenimientos_normalizacion_pruebas. La base ya
existia: no se crea, migra ni restaura automaticamente. CreatesApplication
aborta antes de ejecutar tests si la configuracion selecciona otra base o
incluye una URL de conexion que pueda sustituir ese destino. Una cache de
configuracion incompatible debe revisarse, no ignorarse.

TestCase simula discos public y local para no operar sobre evidencias reales.
AuditarEvidenciasCommandTest usa DatabaseTransactions: tanto usuarios como
mantenimientos de fixture se revierten incluso ante una excepcion. Las tablas
de esa base se verificaron como InnoDB antes de ejecutar.

Ejecutar php artisan test --do-not-cache-result. No ejecutar en paralelo sobre
esta base compartida ni convertirla en base operativa. Las transacciones no
restablecen contadores AUTO_INCREMENT; no usar IDs consecutivos como contrato.

La ejecucion integral iniciada en esta etapa supero pruebas unitarias,
autenticacion y auditoria, pero luego fallo snapshot y configuracion. Una
consulta independiente confirmo conexion rechazada por MySQL/MariaDB. Se
interrumpio la suite; no existe resultado completo ni atribucion funcional
confiable para esos fallos. No se reinicio ni reparo el servidor. Debe
recuperarse el servicio y repetir la suite antes de cerrar la etapa.

No se han eliminado residuos anteriores. No se acredita integridad posterior
completa mientras el servidor no vuelva a estar disponible.
