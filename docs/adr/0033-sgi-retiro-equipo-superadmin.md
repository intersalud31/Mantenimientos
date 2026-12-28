# Retiro de equipos SGI por superadministrador

El superadministrador activo puede retirar desde Cronograma un equipo individual sin planes, observaciones ni traslados. La acción exige confirmación y versión vigente, revalida el rol y estado en la transacción y registra actor y estado anterior en `sgi_planning_audit`. El equipo se desactiva y se excluye del catálogo y del inventario operativo; no se elimina físicamente ni se modifican evidencias o historiales. Los registros anteriores, incluidos los de individualización, se conservan.

Los equipos con planes o historial y los conjuntos históricos no se pueden retirar mediante esta acción. Deben gestionarse mediante edición/desactivación, conservando su trazabilidad. No se agrega una capacidad delegable SGI ni se modifica el acceso TI. La operación no requiere migración; se usan las tablas y el bloqueo de seguridad SGI existentes.
