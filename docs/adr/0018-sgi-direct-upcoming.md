# ADR 0018: Próximos desde planes con fecha de inicio

El responsable aprueba que guardar un plan activo con fecha de inicio confirma
su inclusión en Próximos. Sustituye para esta consulta el requisito de confirmar
una propuesta del ADR 0016. Se conserva el flujo anterior para sus consumidores.

Próximos calcula ocurrencias con ActivityGenerator, sin escribir al consultar.
Incluye vencidas y hasta tres meses calendario, inspección/preventivo, elemento
y plan activos. Cada ocurrencia conserva la identidad estable del generador.
Si esa clave ya existe en actividades, prevalecen el contexto histórico ajustado
y los saldos de eventos; no se proyecta otra vez aunque esté cumplida, cancelada
o ajustada fuera del horizonte. No se convierten frecuencias históricas.

Corrección aprobada: el inicio es la base de cálculo y no una actividad exigible.
Las recurrencias de intervalo empiezan tras completar el primer intervalo, desde
el anclaje original sin deriva de fin de mes. Los periodos de calendario empiezan
en el siguiente periodo cuyo inicio sea posterior al anclaje; fechas exactas
mantienen las fechas explícitas. Próximos y nuevas propuestas usan el mismo
modo `afterAnchor` del generador. Su contrato anterior sigue disponible para
consumidores históricos; no se reescriben actividades persistidas.
Ejemplo: 2026-12-01 + trimestral = 2027-03-01, luego 2027-06-01.

La programación posterior debe materializar una ocurrencia bajo autorización y
transacción, verificar versión del plan, identidad, duplicados y concurrencia,
y registrar la fecha programada separada de la prevista. No se crea un estado
programado ni operaciones de ejecución en esta intervención. Sin migraciones.
