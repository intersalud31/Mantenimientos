# ADR 0020: cumplimiento SGI con constancia opcional

El responsable autoriza la tabla aditiva sgi_executions en la base habitual.
Se conserva la programación y snapshot, con una ejecución completa por schedule,
protegida por índice único. Se reutilizan el modal, calendario y dropzone TI.
Realizado por se registra como nombre SGI; no exige pertenecer al catálogo de
técnicos TI ni concede permisos TI. La identidad del actor viene del guard.

Backend exige sgi.execute bajo SgiAccess en la misma transacción. Fecha real
estricta no posterior a hoy en America/Bogota; admite días no hábiles como TI.
Observaciones opcionales hasta 16000 caracteres. PDF opcional expresamente por
decisión del responsable, incluso para políticas documentales guardadas para
etapas posteriores. No se modifica la política histórica ni la validación TI.

Se registra execute en ActivityStore y su control de saldo, materializando la
ocurrencia original solo si no existe, y se guarda ejecución y auditoría atómicas.
Un doble envío o saldo insuficiente se rechaza. El snapshot de la programación
permite ejecutar sin recalcular a partir de cambios posteriores en el catálogo.

PDF máximo 5 MiB, MIME PDF y cabecera PDF. Nombre UUID generado, almacenamiento
local privado, descarga solo por ruta numérica autorizada sgi.read. No se confía
en rutas o nombres del cliente. Fallo SQL elimina solo el archivo nuevo; reintentos
de transacción limpian su archivo anterior. Un corte abrupto del proceso podría
dejar un archivo huérfano: la conciliación de archivos no es una garantía de la
transacción SQL. No se ejecuta limpieza automática sobre evidencias históricas.

Programados omite ejecuciones; Ejecutados muestra fecha real, responsable,
observaciones y descarga de constancia. Actualización parcial conserva filtros y
scroll reutilizando el handler SGI y los controles TI. No habilita reversiones.

Pruebas transaccionales revertidas: guardado con/sin PDF, archivo inválido, fecha
futura, denegación TI, duplicado, evento de cantidad, auditoría, listas y hashes de
recuperación. Storage fake aísla archivos. HTTP GET 200 y navegador Edge comprueban
modal, calendario, PDF opcional, tipografía y layout a 1440/390 px. No equivale a
una suite completa ni prueba de concurrencia independiente o corte de proceso.

Fuentes: https://laravel.com/docs/13.x/validation
https://laravel.com/docs/13.x/filesystem
