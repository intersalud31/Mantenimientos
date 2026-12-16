# Administración de activación TI

Fecha: 2026-12-15. Cambio autorizado por el responsable.

El inventario conserva Ver ficha del equipo y Editar equipo. Activar/desactivar
se traslada a Configuración / Activación de equipos, usando el buscador, filtros,
tabla, tarjetas, navegación y botones existentes. Se conserva la ruta POST legacy
panel.usuarios.estado para no duplicar escritores; deja de ofrecerse en inventario.

Gate manage-equipment-state acepta identidades activas con roles TI admin,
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
