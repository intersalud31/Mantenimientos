# ADR 0024: carga controlada SGI-FOR-015 y retiro del responsable interno

> Las referencias a agrupaciones documentan una importación histórica. La
> modalidad funcional solicitada ahora es individual, conforme al
> [ADR 0031](0031-sgi-fechas-individuales.md); este cambio no autoriza alterar
> los datos o evidencias importados.

## Decisiones aprobadas el 14/12/2026

- Importar la hoja CRONOGRAMA MANTE-INSPE del Excel suministrado.
- Usar 2026-12-14 como fecha de referencia comun para los 31 planes; no representa
  una ejecucion ni un mantenimiento realizado. Se conserva `afterAnchor` del ADR 0018.
- Mantener las 17 filas de Pintura Oficinas sin plan: sus intervenciones estan
  vacias en el origen. No se infiere preventivo/correctivo desde el nombre.
- El responsable interno no forma parte de la captura. Se retira incluso su
  campo oculto que inventaba `Sin asignar`. La columna legacy `sgi_plans.responsible`
  permanece por compatibilidad: planes nuevos sin ese dato guardan texto vacio;
  editar sin enviarlo conserva valores historicos. No hay migracion ni borrado.
  Proceso responsable y Proveedor / Personal son campos diferentes y se conservan.

## Correspondencia

48 filas son 48 elementos/agrupaciones, no 48 unidades fisicas. Se conservan las
cantidades por area: suman 88, incluyendo espacios de pintura. Las cantidades
mayores que uno usan `quantity`; los objetos de cantidad uno usan `individual`;
las filas de pintura de espacios usan `space`, cantidad uno.

No se fabrican codigos ni seriales. Se recortan espacios externos, manteniendo
acentos, saltos de linea y textos originales, incluso errores ortograficos no
autorizados para corregir. `Trimestal` se interpreta como trimestral;
`Bimensual` mantiene la decision de dos ocurrencias mensuales, no bimestral.

Planes: 10 trimestrales preventivos, 2 inspecciones dos veces al mes,
11 inspecciones semestrales y 8 preventivos anuales. Las 17 pinturas quedan
sin plan. Su proceso, proveedor y frecuencia fuente se conservan en la razon
auditada de importacion y el manifiesto, no en un plan ficticio ni como columnas
nuevas del elemento. La tabla visual muestra Sin plan y no genera ocurrencias
para ellas hasta que se defina su intervencion y se complete el plan.

## Ejecucion segura

`scripts/Import-SgiWorkbook.php` es una herramienta CLI acotada a este archivo y
estas decisiones, no un importador web general. Verifica SHA-256 del manifiesto
y del origen declarado, totales, secuencia de filas, conexion, actor y permiso
SGI explicito. Reutiliza `PlanningService` y `SgiAccess`: mutex, validacion,
versiones, transaccion y auditoria existentes. No inserta directamente el catalogo.

Solo admite la base habitual `mantenimientos_ti_sgi` en `db` o la base aislada
`sgi_persistence_test` en `test-db`. `--check` no escribe. `--validate-isolated`
ejercita los servicios y revierte la carga exclusivamente en pruebas. `--apply`
verifica cada campo y los totales antes de confirmar la transaccion.

El catalogo debe estar vacio; de lo contrario se exige conciliacion. Repetir la
misma importacion completa se detecta por sus 79 auditorias (48 elementos y
31 planes) y no duplica ni sobrescribe datos. Una carga incompleta se rechaza.
Los datos de las otras tablas se comparan logicamente dentro de la transaccion.
Un fallo aborta con codigo de salida no cero y rollback; no se ejecuta DDL.

No se crean propuestas, actividades materializadas, programaciones, ejecuciones,
evidencias, cuentas o permisos. Proximos proyecta los planes activos por su regla
normal. No se modifica TI, el archivo Excel, respaldos ni almacenamiento PDF.

## Limitaciones

No constituye una nueva funcionalidad de importacion recurrente ni un mecanismo
de reconciliacion para futuras versiones del Excel. Un archivo distinto requiere
nueva revision. No se consideran datos ejecutados las marcas X de intervencion.
No se utiliza el anio del encabezado para inventar ejecuciones o fechas antiguas.

Validacion y resultado: `docs/development/sgi-workbook-import-2026-12-14.md`.
