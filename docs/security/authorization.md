# Autorizacion actual

## Activación de equipos TI (2026-12-15)

Esta operación incorpora Gate específico `manage-equipment-state`, para identidades
activas con roles TI admin, administrador o superadmin. Consulta en Configuración /
Activación de equipos y POST legacy están protegidos. El repositorio relee y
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
