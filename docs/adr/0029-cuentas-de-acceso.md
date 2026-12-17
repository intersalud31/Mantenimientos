# Cuentas de acceso

## Estado

Implementado en el código sin cambios de esquema.

## Decisión

La primera administración de cuentas se ofrece en Configuración / Cuentas de acceso y usa `usuarios_sistema`, el modelo `User`, `password_hash`, el login existente y la bitácora `sgi_access_audit`. Una cuenta de acceso no crea ni modifica personas del inventario TI.

El administrador TI puede crear cuentas de Administrador TI, pero no conceder `superadmin` ni acceso SGI salvo que también tenga permisos SGI explícitos. Un administrador SGI puede crear otra cuenta de Administrador SGI solo si puede delegar un rol SGI existente con acceso, lectura y administración de seguridad. El superadministrador puede crear cualquiera de los tres roles funcionales y tiene acceso a TI y SGI. Los roles SGI preexistentes se conservan.

Una cuenta que incluya SGI debe recibir al menos un rol con `sgi.access`; cada permiso de los roles elegidos se valida en servidor. Las asignaciones y la creación de la identidad se guardan en una transacción con el bloqueo de seguridad SGI antes de volver a verificar la identidad y los permisos del actor. La acción de creación queda auditada sin contraseñas. El correo se normaliza a minúsculas y el hash se genera con Laravel `Hash`.

## Consecuencias

- No hay migración ni relación con registros de personas, computadores o asignaciones TI.
- Configuración es un módulo principal del menú; sus apartados TI siguen sujetos a los permisos TI y Cuentas de acceso a su autorización propia.
- El formulario ofrece un único rol funcional y solo los que el actor puede otorgar; el servidor vuelve a validar todos los límites. La vista lista las cuentas con nombres de rol comprensibles, incluso cuando una cuenta existente combina accesos TI y SGI. Esta etapa no incorpora edición, desactivación ni restablecimiento de contraseña.
- El operador debe entregar la contraseña inicial por un canal seguro. El sistema no ofrece todavía un flujo de recuperación o cambio obligatorio al primer inicio.
- La cuenta se crea activa; el inicio de sesión sigue usando las comprobaciones existentes de estado y hash.

## Validación

`SgiSecurityTest` comprueba creación TI, SGI y mixta, hash, auditoría, separación del inventario, autorización del POST y rechazo de intentos de conceder privilegios fuera del alcance. Los cambios no ejecutan migraciones ni escriben en la base habitual.
