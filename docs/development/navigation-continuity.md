# Continuidad de navegacion

## Causa y alcance

Los formularios enviaban return_url absoluta, pero el controller acepta solo
rutas internas relativas; el fallback podia perder filtros y pagina. Cerrar
la edicion navegaba a una URL con contexto incompleto.

panel-navigation prepara return_url relativa con la URL actual para los POST
internos del panel. No modifica autorizacion, CSRF ni validaciones. Conserva
query y fragmento, excepto indicadores transitorios de crear/editar usuario.
La edicion conserva los parametros actuales y el cierre oculta el modal sin
recargar. Usuarios mantiene su guardado asincrono y actualizacion parcial.

Para los POST tradicionales conserva scroll en sessionStorage de la pestana,
por dos minutos y solo para una URL coincidente; consume el registro al cargar.
No almacena campos de formularios, credenciales ni respuestas. Sin storage
continua funcionando el envio normal, pero no se garantiza restaurar scroll.

## Validacion y limites

Pruebas Node cubren URL interna, filtros, paginacion, fragmento y scroll;
las pruebas existentes de guardado asincrono cubren exito, validacion, fallo de
red y envios duplicados. No equivale a validacion visual en navegador.

Otros modulos conservan recarga tras POST para no alterar transacciones ni
flujos de evidencias. Cambiar filtros o pagina deliberadamente no restaura
scroll antiguo. Si desaparecen filas y la pagina queda mas corta, el navegador
limita la posicion al espacio disponible. No restaura campos sensibles ni PDFs.
