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
