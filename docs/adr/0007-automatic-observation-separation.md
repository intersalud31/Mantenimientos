# Separacion incremental de marcas automaticas

Se retiran las concatenaciones SQL de observaciones en MantenimientoRepository.
Cancelaciones por sincronizacion/duplicidad y programacion legacy registran
eventos en la transaccion existente. Si falla el evento se revierte la escritura.
No se limpia ni trunca ningun texto historico ni se cambia el esquema.

Continuacion: altas y materializacion guardan observacion nula y evento de
creacion automatica. Reutilizar pendientes conserva el comentario existente.
La ejecucion legacy delega al flujo con eventos. Gestion de estados conserva
comentarios y registra motivos administrativos como eventos; sus candidatos
aceptan eventos ademas del fallback textual historico. No se migran textos viejos.

La seleccion de pendientes automaticos ahora admite eventos de creacion, por
lo que debe validarse la equivalencia de candidatos con fixtures reales antes
de usar Gestion de estados. La seleccion del ejecutado materializado para su
evento administrativo requiere especialmente prueba SQL de identidad/rollback.
No se declara validacion funcional completa por pasar pruebas sin base.

Validacion sin MariaDB: sintaxis y prueba estatica de ausencia de CONCAT y
presencia de eventos. No prueba rollback real ni comportamiento SQL.
Pendientes: preservacion byte a byte con observaciones de 500 caracteres,
rollback al fallar eventos, sincronizacion repetida, compatibilidad historica
y verificacion de tablas/indices en la base destino. No ejecutar escrituras
hasta completar esas validaciones con MariaDB disponible.

Referencia: https://laravel.com/docs/11.x/database#database-transactions
