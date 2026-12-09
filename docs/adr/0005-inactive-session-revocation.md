# Revocacion de acceso para cuentas inactivas

## Decision

El login ya validaba estado, pero las sesiones existentes y el puente legacy
no lo hacian. EnsureLegacyAuth exige ahora estado igual a 1 antes de continuar.
El proveedor Eloquent recupera el usuario por ID en cada solicitud normal;
no se agrega otra consulta ni se cambia el contrato legacy.

Una cuenta inactiva provoca logout, invalidacion de sesion y regeneracion
CSRF. Esto sigue el procedimiento de cierre de sesion de Laravel 11:
https://laravel.com/docs/11.x/authentication#logging-out

Se descartan borrado masivo de sesiones y cambio de proveedor por ser
innecesarios para este alcance. Las pruebas usan proveedor doble y prohiben BD.

## Limites

El bloqueo ocurre en la siguiente solicitud protegida. No cancela operaciones
ya iniciadas ni retira informacion descargada. No protege URLs publicas de
archivos que no pasan por middleware, ni introduce revocacion de tokens API.
