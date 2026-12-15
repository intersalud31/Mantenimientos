# Navegación lateral compartida TI/SGI

El panel utiliza topbar-saas, module-switch y el controlador de acordeón existente
de app.js, sin dependencias nuevas. Encabezado común Mantenimientos; módulos con
nombres breves e iconos SVG decorativos acompañados de texto. Se retira únicamente
el acceso independiente Planes; el catálogo y formularios SGI siguen disponibles
internamente. No cambia rutas, permisos ni datos.

La jerarquía utiliza indentación y espaciado. Los enlaces tienen fondo transparente
y la página actual usa azul y marca lateral, además de aria-current. El módulo
desplegado cambia color y texto Ver/Ocultar opciones, con aria-expanded/controls.
Los grupos TI conservan su mecanismo y muestran Ver/Ocultar. Foco visible dentro
del área desplazable; botones/enlaces de al menos 44px, iconos no interactivos.
Tab/Shift+Tab mantienen el recorrido nativo, Enter/Espacio activan botones y Escape
cierra el grupo enfocado y devuelve foco al disparador. No se usan roles menu.

Referencias aplicadas como criterios, sin copiar bibliotecas:
- NN/g recomienda alineación izquierda y navegación visible y fácil de recorrer:
  https://www.nngroup.com/articles/vertical-nav/
- USWDS recomienda nombres breves, jerarquía e identificación de página actual:
  https://designsystem.digital.gov/components/side-navigation/
- W3C orienta los botones disclosure, estados ARIA y teclado:
  https://www.w3.org/WAI/ARIA/apg/patterns/disclosure/examples/disclosure-navigation/

Validación local: render HTTP autorizado, TI sin SGI y cuenta con ambos módulos;
Edge a 1440/390px, exclusión de Planes, enlaces conservados, módulo inicial,
alternancia y cierre sin recarga, página activa, Enter/Espacio/Escape y foco.
No constituye una auditoría WCAG completa ni una prueba con lector de pantalla.

## Encabezados y tipografia (14/12/2026)

Se retiran de TI, SGI, acceso y modales las etiquetas decorativas superiores
azules en mayusculas. El contexto de la barra superior conserva un solo titulo.
Los titulos necesarios, como Periodo de consulta y Cumplimiento, permanecen
como encabezados normales con la tipografia compartida existente (SF del sistema
cuando este disponible e InterVariable de respaldo). No se cambia la fuente.

Los componentes de encabezado y filtros omiten subtitulos identicos al titulo,
comparando sin distinguir mayusculas ni entidades HTML. Se conservan descripciones
utiles, etiquetas de campos, leyendas accesibles, enlaces y colores funcionales
de acciones e indicadores; no se oculta texto globalmente mediante CSS.

Se sincroniza resources/css/app.css con la distribucion ya publicada en
public/css/app.css antes de recompilar: habia ajustes de sidebar y ancho solo
en el compilado. Esto evita perderlos en la generacion y deja los estilos fuente
como referencia para futuras compilaciones. No se modifican dependencias.

Validacion: 6 pruebas de encabezados y 7 de JavaScript aprobadas; suite general
aislada de 303 pruebas, 1976 aserciones, con los mismos dos fallos TI preexistentes
de GestionEstadoMantenimientoServiceTest. Compilacion Mix y diff revisados.
21 paginas autenticadas HTTP 200 sin etiquetas retiradas; ocho pantallas revisadas
en navegador a 1440/390 px, con fuente consistente y sin desbordamiento de pagina.
La comparacion de las 35 tablas tras las consultas no detecto cambios de datos.


## Corrección del control lateral (14/12/2026)

Se retiraron las reglas de module-switch que forzaban 210 px cuando el layout
reservaba 76 px y que mostraban opciones en el estado contraído. En escritorio,
el estado contraído oculta el panel y libera la columna completa; el control
permanece en la barra superior. El estado de escritorio se conserva en sessionStorage
entre páginas y tamaños de ventana; el estado móvil es independiente.
El panel oculto es inert y el botón sincroniza aria-expanded, etiqueta y tooltip.
Se reutilizan botón nativo, SVG, componentes y estilos compartidos. La barra
superior no repite títulos ni subtítulos de los contenidos.

Validación: Mix compiló correctamente con el lockfile existente. Comprobación
Chromium sobre render del componente habitual, sin escrituras de datos: seis
alternancias a 1440 y 390 px, ausencia de overflow, activación con Espacio,
conservación de un filtro y ausencia de títulos en topbar. No se ejecutó una
suite SQL ni se certificó cada pantalla autenticada de la aplicaci?n.

Referencias: https://www.nngroup.com/articles/vertical-nav/,
https://www.w3.org/WAI/ARIA/apg/patterns/disclosure/ y
https://www.w3.org/TR/WCAG22/ (teclado, foco y nombre/estado del control).


## Ritmo del contenido TI/SGI

`content-presentation.blade.php`, incluido por el shell compartido, define
separación de 20 px (16 en móvil), relleno de tarjetas, títulos principales,
subtítulos, títulos de secci?n, campos y celdas. Se respeta la tipografía y los
componentes existentes. Los contenedores flex de reportes y ficha de equipo
usan gap sin duplicarlo con márgenes. Las métricas conservan su escala propia.
Las reglas importantes de encabezados legacy exigieron una prioridad explícita
para que TI y SGI tengan la misma jerarquía. El estado vacío de SGI no ocupa espacio.

Validación de presentación sobre las vistas reales renderizadas en lectura:
ficha de asignaciones TI y cronograma SGI a 1440/390 px, assets habituales,
encabezados únicos, navegación y ausencia de overflow de página. Capturas revisadas.
No se realizaron envíos de formularios ni escrituras en la base habitual.
