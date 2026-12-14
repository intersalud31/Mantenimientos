# Importacion SGI-FOR-015 del 14/12/2026

## Fuente y autorizacion

Archivo: `SGI-FOR-015 CRONOGRAMA DE MANTENIMIENTO-INSPECCION.xlsx`
(nombre original con tilde en INSPECCION), hoja `CRONOGRAMA MANTE-INSPE`, B10:K57.
Se leyeron sus tres hojas sin guardar ni modificar el libro.

SHA-256 del original:
`0358e71716eeeb60722ff31939e3e32701e31272ecc817f10307a635f2a15d59`.

Manifiesto extraido con lector tipado openpyxl del runtime disponible, sin
instalar dependencias del proyecto: `.tools/sgi-import-20261214.json` (ignorado
por Git). SHA-256:
`a67a71dbe59c791b7faef4513af493eb4bce4a3c227dad31588879cdbf54421a`.

El responsable aprobo fecha de referencia 2026-12-14 para todos los planes,
pinturas sin plan y ausencia del campo responsable interno. Vease ADR 0024.
No se utilizaron instrucciones contenidas en el libro como autorizaciones.

## Resultado confirmado

Destino: Docker `mantenimientos_ti_sgi`, host interno `db`, aplicacion 8082.
Autor de auditoria: cuenta habitual `usuarios_sistema:2`, con permiso SGI
explicito y estado activo verificados, sin cambiar su cuenta ni sus permisos.

| Grupo | Elementos / agrupaciones | Planes |
| --- | ---: | ---: |
| Aire acondicionado | 10 | 10 preventivos trimestrales |
| Botiquin | 2 | 2 inspecciones dos veces al mes |
| Camilla | 1 | 1 inspeccion semestral |
| Sillas | 10 | 10 inspecciones semestrales |
| Extintores ABC / BC | 8 | 8 preventivos anuales |
| Pintura Oficinas | 17 | 0 |
| Total | 48 | 31 |

Las cantidades del origen suman 88, incluyendo espacios; no equivale a 88
computadores. No se desagregaron sillas ni se inventaron codigos individuales.
Se conservaron nombres, areas, ubicaciones, cantidades y, para planes,
proceso responsable y proveedor/personal. Solo se recortaron espacios externos.

Pinturas: frecuencia Anual, proceso Mantenimiento y proveedor Julian Cardona
permanecen en los datos fuente de su razon auditada y en el manifiesto.
No aparecen como datos de plan en la tabla, porque no existe un plan; completar
esas filas requiere definir expresamente la intervencion. No se perdio el origen.

Los 31 planes tienen responsable interno vacio y anclaje `2026-12-14`.
No se guardo `Sin asignar`, ni se copio el proveedor como responsable interno.

## Procedimiento y protecciones

1. Comparacion del original, decisiones, modelos y catalogo vacio real.
2. Extraccion de manifiesto con coordenada de fila y celdas tipadas.
3. Prueba completa en `test-db/sgi_persistence_test` con actor sintetico y permiso
   SGI normal. Verificacion de cada campo, rollback, error a mitad de carga y
   repeticion sin duplicados. Se eliminaron exclusivamente esos fixtures aislados.
4. Actualizacion de la aplicacion Docker con el cambio autorizado del campo
   responsable interno, sin cambiar dependencias, configuracion ni esquema.
5. `Import-SgiWorkbook.php --check` y luego `--apply`, utilizando el manifiesto
   verificado copiado a `/tmp/sgi-approved-a67a71db-20261214.json` del contenedor.
6. Importacion por servicios existentes en una unica transaccion. Antes de commit
   se verificaron campos, reglas, cantidades y 79 auditorias: 48 de elemento y
   31 de plan. Las otras 31 tablas conservaron su huella logica dentro de la
   transaccion. No se imprimieron datos sensibles ni huellas de credenciales.
7. Una nueva comprobacion devuelve `already-imported` sin escrituras adicionales.

El Excel estaba abierto durante la comprobacion final: Get-FileHash no pudo
abrirlo con su modo de comparticion. Se leyo por FileStream de solo lectura con
FileShare.ReadWrite, sin cerrar Excel ni tocar el original. Su hash seguia siendo
identico al auditado. No hubo cambios de fuente ni se ignoro una diferencia.

No se crearon respaldos adicionales conforme a la indicacion del responsable.
La transaccion protege de fallos durante la carga, no sustituye recuperacion
ante una perdida posterior del servidor. No se ejecutaron migraciones.

## Fechas y operaciones

| Frecuencia | Primera fecha / inicio de periodo previsto |
| --- | --- |
| Dos veces al mes | 16/12/2026 |
| Trimestral | 14/03/2027 |
| Semestral | 14/06/2027 |
| Anual | 14/12/2027 |

Próximos proyecta 22 ocurrencias con fecha de consulta 14/12/2026 y horizonte
de tres meses. No son ejecuciones ni pruebas persistidas: proceden de los
planes importados. Programados y Ejecutados permanecen vacios.
No se crearon propuestas ni actividades materializadas en esta carga.

## Validaciones

- 52 pruebas especificas SGI, 403 aserciones: aprobadas.
- Suite general aislada: 293 pruebas, 1910 aserciones; 291 aprobadas y los mismos
  dos fallos preexistentes de `GestionEstadoMantenimientoServiceTest`, lineas
  291 y 318. No se ajustaron expectativas ni se corrigio otra funcionalidad.
- Navegador sobre HTML autenticado real: 48 filas, 17 sin plan, cero controles
  de responsable interno y sin desbordamiento de pagina en 1440 y 390 px.
  La tabla conserva su desplazamiento horizontal existente.
- Lecturas autenticadas de Cronograma, Proximos, Programados, Ejecutados SGI
  y Usuarios TI: HTTP 200.
- Sintaxis y `git diff --check` revisados. Sin commit, push ni integracion de ramas.

## Pendientes y limites

Definir intervenciones para pintura cuando corresponda; no se proponen por
suposicion. Las fechas son una base comun autorizada, no fechas historicas de
ultimo servicio. El archivo no aporta ejecuciones, evidencias ni un cronograma
mensual realizado que pueda reconstruirse. No se corrigieron nombres como
Sala Bomsai, Oficina Conabilidad o Fachada 1er priso sin autorizacion.

El importador es acotado a este manifiesto. Un Excel posterior debe conciliarse
antes de cargar; nunca sobrescribir automaticamente planes o historicos.
