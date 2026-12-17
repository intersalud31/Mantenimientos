# Administración de activación TI

Fecha: 2026-12-15. Decisión original, sustituida en la sección de actualización del 2026-12-16.

El inventario conserva Ver ficha del equipo y Editar equipo. Activar/desactivar
se traslada a Configuración / Activación de equipos, usando el buscador, filtros,
tabla, tarjetas, navegación y botones existentes. Se conserva la ruta POST legacy
panel.usuarios.estado para no duplicar escritores; deja de ofrecerse en inventario.

Originalmente, Gate manage-equipment-state aceptaba identidades activas con roles TI admin,
administrador o superadmin. La ruta GET y POST usan el Gate; el repositorio relee
la identidad desde la BD y revalida autorización, con bloqueo dentro de la
transacción de escritura. Un permiso SGI no concede esta operación.

Se requiere confirmar expresamente el equipo y enviar el estado esperado. Un
reintento cuyo estado ya coincide no duplica observaciones. Actualización y entrada
en ti_equipo_observaciones son atómicas; actor desde autenticación, nunca cliente.
Si falta bitácora se rechaza el cambio. No se requiere esquema nuevo.

Se preserva estado_usuario como activación en inventario: no representa devolución,
disponibilidad, baja definitiva ni eliminación. No se modifican custodia, responsable,
observaciones anteriores, asignaciones o mantenimientos al activar o desactivar.
El registro administrativo usa categoría general de la bitácora existente.

Referencia: https://laravel.com/docs/13.x/authorization y transacciones Laravel.
Pruebas aisladas cubren administradores/alias/superadmin, rol no autorizado,
revocación tras autenticar, confirmación obligatoria, reintento, activación,
desactivación, conservación de información y rollback si falla la auditoría.

Resultado: 40 pruebas / 318 aserciones aprobadas (administración, autorización,
autenticación, asignación, observaciones, disponibilidad y CRUD de inventario).
Comprobación de presentación a 1440/390 px sin desbordamiento de página. Publicado
en localhost:8080 sin cambios de estado reales ni migraciones. Comparación de
huellas antes/después sin cambios en datos de computadores, mantenimientos y eventos.

## Actualización de interfaz y autorización (2026-12-16)

La pantalla independiente de Configuración se retira; su URL anterior redirige al
inventario para que los marcadores existentes sigan funcionando. Las acciones Activar equipo y
Desactivar equipo se ofrecen en el menú de cada computador del inventario, según
su estado. El inventario permite al superadministrador consultar también equipos
inactivos. El cambio requiere confirmación y sigue usando el mismo POST, Gate,
transacción y bitácora. La interfaz y el servidor limitan la acción al
superadministrador activo. Al guardar, el listado muestra el nuevo estado.

No se cambia el significado de `estado_usuario`: activar o desactivar no mueve
la custodia, no altera responsables ni mantenimientos y no borra historial.
