# Confirmación de gestión de estados TI

La ruta de previsualización antes aplicaba inmediatamente el cambio. Ahora una
petición JSON obtiene la evaluación sin escribir mantenimientos ni almacenar PDF.
La interfaz pide confirmación con equipo, estado actual/destino y consecuencias
del servicio, conservando los archivos seleccionados hasta el envío final.

El POST final exige aceptación y hash de la revisión; vuelve a evaluar y rechaza
datos desactualizados. La ejecución mantiene la transacción y fingerprint de
GestionEstadoMantenimientoService. La evidencia nueva se compensa ante fallos.
Las reversiones conservan sus reglas: pueden eliminar el pendiente automático
relacionado del siguiente ciclo, no cancelar indiscriminadamente pendientes.

El análisis marca destinos seleccionables usando las precondiciones existentes;
las fechas, persona, PDF y comprobaciones finales se validan en servidor.
No se amplían permisos ni se cambian las transiciones. Los estados visibles usan
Pendiente por programar, Programado y Realizado, conservando los valores internos.

Las pruebas del servicio fijan una fecha a mitad de semestre: sus fixtures suman
hasta veinte días hábiles y fallaban cerca de fin de año por salir del periodo.
