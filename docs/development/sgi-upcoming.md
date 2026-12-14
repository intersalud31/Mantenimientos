# Próximos SGI: primera etapa

## Presentacion operativa vigente (2026-12-14)

Proximos y Programados muestran una sola fecha prevista: el final de la
ventana de cada ocurrencia. Programar sugiere esa misma fecha. Se conservan
internamente inicio, fin y clave independiente; ejecutar una ocurrencia no
cumple la siguiente. No se modifican reglas de recurrencia ni datos existentes.

La regla quincenal importada con referencia 14/12/2026 comienza actualmente
con la ventana 16-31/12/2026. Este ajuste visual no crea una inspeccion para
el 15/12/2026; incorporarla requiere una decision funcional independiente.

Validacion: SgiPlanningTest, 23 pruebas y 246 assertions satisfactorias en
Docker aislado, incluyendo cumplimiento independiente de dos inspecciones
mensuales y fecha limite de febrero. El texto historico siguiente describe
etapas anteriores; consultar ADR 0019 para la programacion operativa vigente.

Actualización vigente: ADR 0018 sustituye el requisito de confirmación de propuesta
para aparecer aquí. Los planes activos con inicio se proyectan sin escrituras;
las ocurrencias registradas prevalecen por su clave y saldo. La descripción
original de confirmación previa que sigue documenta la primera implementación.

La consulta `/sgi/proximos` reemplaza el acceso Elementos del menú. Cronograma
conserva el catálogo. Usa `sgi.read` y la autorización SGI existente, sin heredar
permisos TI. Reutiliza el buscador, tarjetas y tabla del panel TI.

Muestra ocurrencias confirmadas de inspección y mantenimiento preventivo,
con elemento y plan actualmente activos y saldo pendiente mayor que cero.
Incluye todas las vencidas y aquellas cuyo inicio previsto no supera hoy +30
días inicialmente; para la prueba solicitada se amplió a tres meses calendario,
sin desbordar el último día del mes, inclusivo, usando America/Bogota. Un periodo se muestra
completo y se considera vencido únicamente cuando termina antes de hoy.
La búsqueda utiliza el snapshot confirmado, por nombre, código, área o ubicación.
No genera ni confirma actividades en GET ni cambia fechas históricas.

Programación operativa sigue pendiente: `scheduled_start/end` del contexto
existente son fechas previstas ajustadas al confirmar la propuesta; no permiten
distinguir por sí solas una actividad agendada de una pendiente. No se simula
esa distinción ni se habilita un botón Programar sin su persistencia y controles.
La siguiente etapa debe guardar programación separada y excluirla de Próximos.
La confirmación previa sigue en los endpoints de propuestas existentes; aún
debe resolverse su acceso visible sin reintroducir bloques retirados de Cronograma.

Validación: prueba transaccional temporal con reversión verificada por hashes,
confirmación, límites vencida/hoy/+30/+31, consulta sin escrituras, ejecución
completa/parcial, plan inactivo y denegación a cuenta solo TI. Render HTTP real
200. Se añade cobertura equivalente a SgiPlanningTest; su suite SQL completa
requiere la base aislada y no se ejecuta sobre la aplicación habitual.

Límite actual: la selección reconstruye saldos antes de paginar, proporcional al
catálogo local; medir antes de ampliar a volúmenes grandes. Sin migraciones.
