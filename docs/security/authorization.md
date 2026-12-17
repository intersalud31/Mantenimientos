# Autorizacion actual

## Cuentas de acceso (2026-12-16)

`manage-access-accounts` habilita la entrada a Configuración / Cuentas de acceso
para administradores TI, superadministradores y quienes tengan `sgi.security.manage`.
La ruta usa autenticación; el controlador y el servicio vuelven a autorizar la
operación. El servicio relee el estado y rol del actor, serializa la creación con
el estado de seguridad SGI y limita los roles concedidos al alcance efectivo del
actor. El formulario solo ofrece Superadministrador, Administrador TI y
Administrador SGI, según los permisos del actor. Solo superadministración puede
conceder `superadmin`; Administrador SGI requiere un rol delegable con
`sgi.access`, `sgi.read` y `sgi.security.manage`. El superadministrador activo
tiene todos los permisos SGI sin asignaciones adicionales. Véase ADR 0029.

## Activación de equipos TI (2026-12-15)

Esta operación usa el Gate específico `manage-equipment-state` exclusivamente para
identidades activas con rol superadmin. El menú del inventario y el POST están protegidos. El repositorio relee y
revalida la identidad en BD; la escritura bloquea actor y equipo y registra
observación atómica. Revocación o inactividad impiden la operación aunque exista
una identidad anterior en el contexto. Se exige confirmación explícita y estado
esperado. No concede acceso por permisos SGI. Véase ADR 0027.

Las limitaciones generales descritas más abajo no incluyen esta nueva operación
con Gate propio; el resto del panel mantiene su autorización existente.

## Mecanismo

El acceso al panel se controla con el Gate `access-panel`, definido en `AuthServiceProvider`. El Gate recibe `App\Models\User` y acepta los roles normalizados:

- `admin`
- `administrador`
- `superadmin`

Las rutas del panel aplican simultaneamente `legacy.auth` y `can:access-panel`.

## Alcance por modulo

El codigo actual protege con el mismo Gate las rutas de:

- Dashboard o reportes.
- Usuarios.
- Proximos.
- Programados.
- Hechos.
- Configuracion.
- Notificaciones.
- Evidencias y acciones de mantenimiento.

No se identificaron Gates separados por modulo ni una estructura activa de Policies para estas operaciones.

## Validacion

Primero se valida la autenticacion mediante `EnsureLegacyAuth`. Despues Laravel ejecuta `can:access-panel`. Las acciones POST permanecen dentro del grupo protegido y usan la proteccion CSRF de Laravel.

## Limitaciones conocidas

- La autorizacion es de nivel panel; no existe evidencia de permisos granulares por accion o modulo.
- El rol se lee desde la tabla legacy y se normaliza a minusculas.
- El documento no asume permisos adicionales que no esten representados por Gates, middleware o controladores.
- Cualquier cambio de roles debe cubrir `AuthSecurityTest` y `PanelAuthorizationTest`.
- Cuentas de acceso es la única operación nueva con matriz de alcance TI/SGI; esta
  regla no cambia la autorización de las acciones operativas ni administra personas
  del inventario.
