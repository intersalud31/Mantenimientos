# ADR 0016: primer flujo funcional de planificacion SGI

> Antecedente histórico: la decisión sobre conjuntos y planes por cantidad fue
> sustituida por [ADR 0031](0031-sgi-fechas-individuales.md). Este documento
> describe el diseño de la etapa original, no la modalidad funcional solicitada.

## Alcance y decisiones

Se reutilizan ActivityGenerator, ActivityQuantities, ActivityStore y SgiAccess.
No se redefine recurrencia ni se crean permisos nuevos. Consulta requiere
sgi.access + sgi.read; escritura/revision requiere sgi.access + sgi.plan.
Las transacciones vuelven a validar identidad/permisos tras bloquear la fila
de seguridad existente; no basta el Gate de entrada. TI no hereda SGI.

La migracion 000004 agrega cinco tablas solo SGI: elements, plans, proposals,
activity_context y planning_audit (prefijo sgi_). Mantiene intactas las tablas
de actividades/cantidades y todo TI. No se ejecuta en datos originales ni en
la BD de desarrollo durante esta primera implementacion. DDL requiere revision y
autorizacion de despliegue. Habilitacion sintetica posterior: ver local-demo.md.

Elementos individuales, por cantidad y espacios admiten nombre, codigo opcional,
cantidad, estado y version. Individuales/espacios tienen cantidad uno. No se
eliminan: se desactivan. La modalidad se conserva en snapshots historicos.
Agrupaciones con unidades identificadas requieren registro de unidades: no se
simulan como agrupaciones simples en esta etapa.

Un elemento tiene varios planes: intervencion descriptiva, responsable interno
de seguimiento, cantidad, anclaje, fin opcional, frecuencia y politica documental.
Responsable no requiere login; no se inventa que sea area o usuario TI. Catalogos
normalizados, proveedores y ejecutores se incorporaran cuando su flujo lo exija.
La politica documental se guarda como condicion historica, no implementa cargas.

Frecuencias UI: mensual/trimestral/semestral/anual, dos periodos mensuales,
intervalos personalizados, fechas exactas, meses y periodos. Todos se normalizan
al contrato del generador. Horizonte anual tecnico 1900..2199; limites del nucleo
y maximo 10000 ocurrencias nuevas / 8 MiB por propuesta, con rechazo sin truncamiento.
No se genera durante GET. Consulta paginada por año, mes y plan, en tarjetas
adaptables; la matriz anual P/E completa se difiere, no se declara implementada.

## Revision, consistencia e historial

POST crea una propuesta persistida UUID con filas originales, snapshots de
elemento/plan y hash de catalogos ordenados. Se omiten claves ya confirmadas.
La regla completa se conserva en auditoria del plan; los snapshots llevan su
hash y version, evitando repetir listas grandes de fechas por cada ocurrencia.
Toda modificacion catalogal invalida las propuestas pendientes, incluso una
modificacion ajena al plan: politica conservadora inicial que evita snapshots
inconsistentes. Version optimista impide sobrescribir catalogos o revisiones viejas.

Se revisan 20 filas por pagina; cada ajuste permite fechas y exclusion motivada,
sin alterar ventana, identidad ni cantidad originales. Excluir una propuesta
no cancela una actividad existente y puede volver a proponerse. La confirmacion
afecta todas las paginas; solo guarda ajustes previamente enviados.

Confirmacion, actividades, contexto historico, estado/version y auditoria se
guardan en una transaccion. El mutex SGI serializa catalogos, ajustes y
confirmaciones; UNIQUE occurrence_key es defensa adicional. Una propuesta
confirmada no se vuelve a aplicar. Si otra propuesta confirma primero, la segunda
se rechaza completa, sin omitir filas silenciosamente. Fallar auditoria revierte
todo. No hay efectos de filesystem.

Planes con actividades confirmadas conservan elemento/anclaje/frecuencia en este
primer flujo; cambiar esos campos exige un flujo posterior de revision/conciliacion,
no regeneracion silenciosa. Se puede desactivar y crear otro plan explicitamente.
Cambiar cantidad/responsable/politica no altera las actividades confirmadas.
El calendario programado ajustado vive en activity_context; ActivityStore conserva
la ventana original para identidad. Las cantidades consultadas se reproducen
desde el historial existente, sin duplicar saldos.

La UI comparte assets, estilos y topbar-saas (barra lateral, cabecera, usuario y
menu movil) con TI. El selector Modulos separa TI/SGI del menu interno y muestra
solo accesos autorizados, con modulo activo destacado. SGI incluye enlaces a
cronograma, elementos, planes y propuestas segun permisos. El composer y la
vista omiten consultas/notificaciones TI en contexto SGI, sin inventar avisos SGI.
No cambia autorizacion, planificacion ni datos. Formas
con CSRF y HTML funcional sin JS; con fetch reemplazan el contenido y mantienen
scroll. Ante fallo ambiguo se pide verificar antes de reintentar. No se reenvia
automaticamente una escritura. Un login solo SGI con lectura llega a /sgi; usuarios
TI conservan su destino. Gate deniega SGI si sus tablas de roles no existen.

Revision visual del shell compartido: 248 pruebas / 1604 aserciones y 3 de
integracion / 54 aserciones sin fallos. Recorrido Edge con fixtures aisladas,
selector TI/SGI activo, capturas escritorio/movil y apertura/cierre del lateral
movil comprobados. Tras reconstruir app se limpian solo las vistas compiladas
para evitar conservar un layout anterior en el volumen de cache.

## Acceso y puesta en marcha autorizada

Estado posterior: flujo habilitado en la aplicacion habitual 8082 con TI recuperado
y SGI inicialmente vacio; `../development/ti-sgi-integration.md` sustituye la guia
de demo como referencia operativa. No se alteran las decisiones de este ADR.

- /sgi: consulta, filtros, elementos, planes y propuestas recientes segun permisos.
- /sgi/proposals/{uuid}: revision y confirmacion con sgi.plan.
- Enlace Cronograma SGI en TI solo si el usuario tiene sgi.read.
- No se han asignado usuarios reales, importado Excel ni ejecutado migraciones
  sobre originales. Tras autorizacion posterior, localhost:8082 ya tiene una
  demo persistente exclusivamente sintetica: `../development/local-demo.md`.
- Para habilitar un destino: verificar fuente/copia, respaldos, autorizar y ensayar
  migraciones SGI, bootstrap/asignaciones explicitas, reconstruir imagen y validar.
  No ejecutar esos pasos implicitamente por leer este ADR.

## Pruebas y limites

SgiPlanningTest usa exclusivamente sgi_persistence_test, confirma vacio y crea
fixtures. Cubre HTTP completo, ajustado/original, stale proposal/version, permisos,
CSRF, revocacion, snapshots, reglas personalizadas, inactivos, rollback de auditoria,
exclusiones y confirmaciones concurrentes con LOCK WAIT de conexion independiente.
Regresion TI/SGI e integracion mediante docker/test.sh. No se modifican expectativas
anteriores ni dependencias. Resultado final Docker PHP 8.4.28 / MariaDB 11.4.14:
248 pruebas / 1597 aserciones y 3 de integracion / 54 aserciones, sin fallos.
Smoke Edge headless: login, elemento, plan, propuesta y confirmacion; sin recarga
del documento en escrituras, sin excepciones JS ni overflow de pagina a 390 px.
Capturas 1366x900 y 390x844 revisadas; se corrigio la herencia del grid lateral TI
solo en el shell SGI. Sin una auditoria exhaustiva de accesibilidad/navegadores.

Smoke opcional Windows: tests/Support/sgi-preview.php prepara solo la BD sintetica
vacia con DB_HOST=test-db; nunca es un seeder operativo. Cuenta demo@example.test,
clave synthetic-preview-only. Publicar temporalmente el servicio de tests en
127.0.0.1:8083 con APP_ENV=local, DB_DATABASE=sgi_persistence_test y ejecutar
node tests/Browser/sgi-planning.cjs. Usa Edge/Chrome instalado, perfil temporal
independiente y CDP sin dependencias nuevas. Comprueba recorrido, ausencia de
recargas por escritura, excepciones JS, captura escritorio/movil y overflow.
Detener preview y test-db al finalizar, conservando volumenes y originales.

Limites: catalogos se cargan completos (actividades/propuestas si se paginan),
mutex global puede limitar volumen; medir antes de optimizar. Se mantienen fuera
ejecucion, evidencia, unidades identificadas, indicadores/costos y cierre anual.
Recuperacion original y conciliacion documental entre PC siguen pendientes y
no impiden este desarrollo con fixtures.

Fuentes: https://laravel.com/docs/13.x/validation
https://laravel.com/docs/13.x/database#database-transactions
