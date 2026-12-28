# Acceso protegido a evidencias TI

Las evidencias TI conservan las rutas de BD y el almacenamiento físico histórico `storage/app/public`. El nombre del disco `public` es legado: sus archivos no deben exponerse mediante el servidor web. La lectura y descarga usan exclusivamente `panel.evidencia.pdf`, con `legacy.auth` y `can:access-panel`, sin ampliar la matriz de permisos. Se rechazan rutas inseguras y archivos resueltos fuera de la raíz; las respuestas no se almacenan en cachés compartidas. Las evidencias SGI mantienen su almacenamiento y autorización independientes.

Docker monta el volumen de evidencias solo fuera de `public` y rechaza iniciar si existe `public/storage`. Se deshabilita la creación de enlaces mediante `storage:link`. La configuración Apache bloquea además `/storage`; el servidor PHP del contenedor no depende de `.htaccess`. No se mueven archivos ni se modifica la base.

En otros entornos hay que comprobar antes de publicar que ninguna ruta, alias, enlace o volumen exponga `storage/app/public`; `.htaccess` no protege Nginx ni servidores que ignoren Apache. Un enlace ya existente requiere una intervención explícita y autorizada: no se elimina automáticamente. Deben probarse los accesos HTTP directo y autenticado en el servidor de destino. Las copias de seguridad siguen incluyendo el volumen histórico.
