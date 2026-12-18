# Alta de equipos desde Cronograma

El Cronograma reutiliza SpaceService::addUnits y el modal/campos de planificación
para altas individuales, conjuntos e intervenciones del lugar. Los códigos por
unidad son opcionales. La solicitud mantiene la transacción e idempotencia del
servicio; cada unidad individual recibe elemento y plan independientes.

Los planes nuevos creados por este acceso conservan en rule el indicador booleano
start_is_first. El generador incluye la fecha anchor como primera intervención;
sin indicador se conserva el comportamiento histórico afterAnchor. No se cambian
planes existentes ni claves de ocurrencias persistidas y no se requiere migración.
En reglas de calendario se añade la primera fecha exacta y luego los periodos cuyo
inicio es posterior. El indicador se conserva al editar un plan nuevo.

La ubicación se selecciona del catálogo existente o queda sin asignar; no se crean
ubicaciones por coincidencias textuales. Los formularios de ubicaciones anteriores
conservan su comportamiento. La política de correctivos permanece fuera de esta etapa.
