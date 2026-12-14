# ADR 0019: programación operativa SGI

Implementado tras autorización expresa del responsable para la base habitual.

El usuario solicita el botón Programar, modal y calendario existentes en TI.
Se reutilizarán sus componentes y PeriodicidadMantenimientoService::esDiaHabil:
fecha estricta, exclusión de sábados, domingos y festivos. No se añade una
restricción genérica de fecha futura que el controlador TI no exige.

La tabla aditiva sgi_schedules conserva fecha prevista y programada por separado,
identidad única de ocurrencia, cantidad, snapshot, versión de plan y actor.
No cambia tablas TI ni reescribe actividades históricas. UNIQUE occurrence_key
es la defensa final frente a dobles envíos concurrentes.

El guardado deberá exigir sgi.plan, revalidar identidad activa y permisos dentro
de la transacción usando SgiAccess, regenerar y comprobar la ocurrencia y versión
del plan en servidor, registrar auditoría atómica y evitar programar saldos
agotados. No se confiará en fecha prevista, cantidad o snapshot del navegador.
Las consultas excluirán de Próximos las claves programadas y las presentarán
en Programados, con fecha prevista y fecha elegida claramente diferenciadas.

La implementación del botón solo se habilitará cuando backend, persistencia y
pruebas de integridad estén terminados. La carga de evidencia y ejecución se
mantienen para la etapa siguiente.
