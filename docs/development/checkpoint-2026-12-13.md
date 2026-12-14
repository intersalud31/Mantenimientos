# Consolidación de cambios pendientes: 13 de diciembre de 2026

Rama: `feature/modulo-sgi`. Base anterior: `177f0c6`.
El responsable autorizó commits separados y un push posterior antes de continuar
con el rediseño de personas y asignaciones. Ese rediseño todavía no se implementa.

Se separan configuración Docker, tipografía, flujo SGI con navegación compartida
e historial inicial de asignaciones TI. No se incluyen credenciales, respaldos,
archivos de trabajo locales, PDFs ni el Excel de origen.

## Validación del cierre

- Reglas unitarias SGI sin conexión SQL: 35 pruebas, 233 aserciones exitosas.
- Suite general en el perfil Docker de pruebas aislado: 267 pruebas,
  1685 aserciones, 261 exitosas y 6 fallos, sin errores.
- Integración SGI en ese mismo entorno: 3 pruebas, 54 aserciones exitosas.
- Se actualizaron expectativas de pruebas SGI que todavía buscaban enlaces y
  bloques retirados, y ocurrencias en la fecha de inicio. La regla aprobada
  comienza tras el primer intervalo; los snapshots históricos siguen comprobados.
- La comprobación final no repite el smoke de navegador completo. Las
  comprobaciones visuales previas y sus limitaciones se conservan en los ADR
  y documentos respectivos; no equivalen a una certificación general.

Los seis fallos pertenecen a `GestionEstadoMantenimientoServiceTest`, líneas
223, 318, 354, 390, 429 y 466. Se reprodujeron los mismos seis fallos ejecutando
sus 14 pruebas con **todo el directorio `app/` de `177f0c6`**, montado en modo
lectura sobre el contenedor de pruebas. Es evidencia de que también ocurren sin
los cambios pendientes; no se declara que la suite esté completamente aprobada.
Las pruebas combinan fechas fijas de 2026 con fechas calculadas desde `now()`;
su causa definitiva y corrección se deben revisar en una intervención específica,
sin alterar expectativas para ocultarlas.

La base habitual y sus datos no se migraron ni modificaron durante este cierre.
Los logs de comparación permanecen en `.tools/`, ignorado por Git. Se mantienen
pendientes las limitaciones documentales previas (19 PDFs no localizados) y las
validaciones específicas no realizadas indicadas en cada ADR.
