# Edición de usuarios de acceso

Configuración / Usuarios reutiliza AccountAdministration y el modal de alta para
editar nombre, correo, rol, estado y contraseña opcional. La consulta no carga
hashes en la vista. Contraseñas vacías conservan el hash; las nuevas se confirman
y se procesan con Hash. La auditoría no incluye contraseñas ni hashes.

El servidor autoriza la cuenta objetivo con los mismos límites de delegación:
superadministración puede administrar todos los usuarios; los demás actores no
pueden editar superadministradores ni cuentas con acceso fuera de su ámbito.
La opción inicial de rol conserva las asignaciones existentes, incluidas las
combinadas. Un cambio explícito aplica el rol funcional elegido.

La operación bloquea sgi_security_state y la identidad objetivo en una transacción,
mantiene IdentityProtection y agrega la prohibición de desactivar o degradar al
último superadministrador activo. También comprueba que permanezca un administrador
SGI efectivo. Actualización, asignaciones y auditoría se revierten conjuntamente.

Los permisos SGI y administrativos se consultan en BD; las siguientes solicitudes
web autenticadas recuperan la identidad desde el proveedor de usuarios. No se
introducen roles en la sesión ni se altera la política de contraseñas aprobada.
No hay migraciones ni cambios en los registros del inventario.
