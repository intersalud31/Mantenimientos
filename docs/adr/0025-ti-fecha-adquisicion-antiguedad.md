# Fecha de adquisición y antigüedad TI

Fecha: 2026-12-15. Implementación aditiva autorizada por el responsable.

La interfaz anterior guardaba «Fecha de compra» y «Fecha de último mantenimiento»
en fecha_ultimo_mantenimiento_base. No hay evidencia suficiente para convertir
masivamente esa información en compras verificadas.

Se añade usuarios.fecha_adquisicion nullable, sin backfill ni modificación de
fechas, categorías, mantenimientos o eventos existentes. La compra confirmada se
registra explícitamente. La edición conserva la fecha cuando el campo no se envía.
La validación HTTP rechaza fechas futuras y formatos inválidos.

La antigüedad se deriva en lectura, con fecha local America/Bogota: menos de un
año hasta el aniversario y un año o más desde ese día. Para 29 de febrero se usa
28 de febrero en años no bisiestos. Fecha desconocida: antigüedad no registrada.
No se actualiza tipo_equipo al aniversario; continúa como regla legacy del ciclo.

En nuevas altas de adquisición posterior se exige compra y el primer pendiente
se calcula con el plazo inicial configurado. La compra no constituye una ejecución.
Después de una ejecución sigue el ciclo ordinario. Una corrección de compra no
reescribe mantenimientos ni reprograma pendientes existentes. Las fechas base
legacy se conservan y mantienen su precedencia por compatibilidad.

El campo legacy deja de presentarse como compra; en adquisición posterior no se
edita desde el formulario ni se acepta como corrección ordinaria del historial.
Inventario base conserva su mecanismo existente de fecha de mantenimiento.

Recuperación: conservar la columna y volver al código anterior si es necesario;
no usar rollback destructivo después de registrar compras. Respaldo SQL y evidencias
previos en .tools/acquisition-pre-schema-20261215, fuera de Git. No se ha acreditado
la recuperación de ese respaldo mediante una restauración independiente.

Pendiente: confirmar individualmente las 14 fechas base candidatas a compra;
seis adquisiciones posteriores no tenían fecha base. No inferir compra de created_at.

Actualización autorizada por el responsable: confirma que los registros nuevo
corresponden a menos de un año y los normal a un año o más, y autoriza aprovechar
las compras históricas. Se incorpora antiguedad_declarada nullable como dato
independiente de tipo_equipo; solo se usa cuando falta adquisición. Las compras
con fecha tienen prioridad y cambian automáticamente al aniversario. No se
infiere una fecha para los seis nuevos sin compra: requieren completarla para
conocer su aniversario. La declaración de inventario base sigue siendo válida
con el paso del tiempo. No copiar esa declaración a nuevas altas automáticamente.

Respaldo previo: .tools/age-confirmation-pre-20261215. Aplicación transaccional
con bloqueo y huellas de datos históricos: 70 declaraciones, 13 compras copiadas
y una adquisición preexistente preservada. Se preserva updated_at explícitamente
porque MariaDB lo modifica automáticamente al actualizar filas. Primer intento
revertido por la comprobación de huellas; segundo intento aprobado. Valores
anteriores, fechas base, mantenimientos y eventos conservados. Pruebas aisladas:
13 pruebas, 53 aserciones aprobadas, incluida precedencia de fecha sobre declaración.

Validación: 13 pruebas enfocadas, 50 aserciones, en MariaDB aislada: aniversario,
29 de febrero, fecha desconocida/inválida/futura, validación HTTP, alta sin ejecución
ficticia, corrección de compra sin modificar mantenimiento ni programación y
regresión de periodicidad. PanelActionFlowTest: 48 de 49 pruebas aprobadas;
permanece la expectativa previa «Dashboard» en el test de reportes (línea 324).
Se adaptaron los contratos de prueba del formulario a la nueva fecha requerida
en altas de adquisición posterior y a los textos actuales del inventario.

Migración activa aplicada tras respaldo. Huellas SHA-256 y conteos antes/después
idénticos para usuarios (excluyendo la columna nueva), mantenimientos y eventos.
Render real de inventario y modal comprobado con Chromium a 1440/390 px, sin
envíos sobre datos reales: campo de adquisición separado, fecha base deshabilitada
en adquisición posterior y modal dentro de la ventana. No se ejecutó suite general.
