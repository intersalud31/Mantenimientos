# Disponibilidad TI como condición de asignación

Fecha: 2026-12-15. Autorizado por el responsable.

Disponible significa sin asignar; no certifica condición técnica ni elimina fallas.
Se reutiliza ti_equipo_custodias: fila con persona_id NULL = disponible. Persona
identificada o asignación legacy todavía no formalizada = asignado. Una consulta
no clasifica equipos por su nombre ni escribe datos. No se crea una persona Disponible.

El inventario muestra Asignación y permite Todos / Asignados / Disponibles usando
el buscador existente, conservando búsqueda por código, serial, área y responsable.
Los disponibles se presentan como Sin asignar; el área conserva la custodia física.
Los totales reflejan el resultado del filtro. Se conservan orden y numeración.

La regularización explícita admite únicamente códigos revisados. Autor activo y
autorizado, transacción, bloqueo por computador, observación con nombre anterior
literal y custodia nula se guardan juntos. Si hay responsable formal o el nombre
ya cambió se rechaza el lote; repetir un lote regularizado no duplica observaciones.
No se crea una devolución retroactiva ni se inventa su fecha. El historial de un
equipo regularizado sin eventos previos muestra Sin asignar con inicio desconocido.

Aplicación habitual: respaldo SQL/evidencias en .tools/availability-pre-20261215.
Cuatro códigos autorizados 479, 585, 844 y 577, registrados en Observaciones con
autor y fecha actuales, sin asumir fecha original de falla. Valores restantes de
usuarios, mantenimientos, eventos y asignaciones se compararon mediante huellas
antes/después dentro de la transacción. Se conserva updated_at explícitamente.
No se modificó el esquema ni se ejecutaron fixtures en la base habitual.

Validación: 16 pruebas / 149 aserciones aprobadas en MariaDB aislada: filtros,
observación de antecedente, idempotencia, rollback del lote y regresión de asignación.
El respaldo no equivale a una restauración independiente ya comprobada.
