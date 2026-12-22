# Espacios físicos en SGI

> Antecedente histórico: la modalidad por conjuntos queda sustituida por
> [ADR 0031](0031-sgi-fechas-individuales.md). Los datos agrupados existentes
> siguen protegidos y su individualización requiere un procedimiento autorizado.

## Decisión

Espacios es una vista adicional del inventario SGI. Cada activo conserva su identidad, plan, programación, ejecución y evidencia. `sgi_elements.space_id` vincula el registro a un espacio; el valor nulo significa «Sin espacio asignado». El Cronograma sigue usando los mismos registros y servicios de planificación.

El alta de varias unidades crea un registro individual por unidad, cada uno con identificador SGI estable. Las agrupaciones existentes conservan su cantidad y no se dividen. Una intervención propia del lugar se registra como elemento de modo `space`. El identificador SGI no sustituye al código físico opcional.

Los traslados de equipos individuales y agrupaciones completas actualizan solo la ubicación actual y añaden un movimiento con fecha, motivo y actor. Las instantáneas de actividades anteriores, los planes, las fechas y las ejecuciones permanecen intactos. Las intervenciones de modo `space` no se trasladan. La ficha muestra las actividades pendientes para revisar el efecto de un traslado, sin reprogramarlas automáticamente.

Las escrituras usan el permiso `sgi.plan`, la autorización vigente bajo el bloqueo SGI, transacciones y versiones. Un UUID de solicitud impide duplicar altas o traslados cuando se repite una petición; se rechaza reutilizarlo con otros datos. La lectura usa `sgi.read`.

## Conciliación inicial

Se vinculó el inventario existente a espacios según su área registrada. El responsable confirmó únicamente estas equivalencias: «Oficina Conabilidad» con «Oficina Contabilidad» y «Comedor (al lado del baño) .» con «Comedor». «Ingreso de recepción», «Recepción» e «Ingreso de cocina» permanecen distintos. La conciliación conserva el texto original en el registro y las instantáneas históricas; no individualiza agrupaciones ni cambia versiones, cantidades o planes. En la base local se vincularon 48 registros a 21 espacios.

Antes de aplicar el esquema y la conciliación a la base local se creó un respaldo de base de datos y archivos, guardado fuera de Git. El manifiesto de conciliación y las comprobaciones de huellas también quedan fuera de Git. La migración es aditiva y no contiene una reversión destructiva. El respaldo no equivale a una restauración ensayada.

## Límites de esta etapa

Los conjuntos activos (`mode=quantity`) pueden ajustar su cantidad física desde su ficha en Espacios. El ajuste exige permiso `sgi.plan`, motivo, versión vigente e identificador idempotente; se registra en la auditoría y no modifica planes, actividades, ejecuciones ni instantáneas históricas. Una reducción se rechaza si queda por debajo de la cantidad de cualquier plan asociado. Los registros individuales y las intervenciones del espacio conservan cantidad uno; para añadir un equipo individual se crea otra identidad, no se aumenta su cantidad.

La ficha permite revisar las actividades pendientes de un traslado; no modifica sus fechas ni recalcula cantidades. La vista del espacio muestra registros, no los duplica al existir varios planes. Las referencias históricas a ubicaciones originales siguen disponibles. La interfaz comparte el formulario y los campos de plan del Cronograma; la creación de varias unidades se comprueba en la base de pruebas aislada antes de utilizarla con datos reales.
