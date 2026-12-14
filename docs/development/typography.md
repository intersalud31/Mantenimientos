# Tipografia compartida

La interfaz usa una unica familia definida en resources/css/typography.css:
- Apple: -apple-system / BlinkMacSystemFont (San Francisco nativa).
- Otros sistemas: InterVariable 4.1, alojada localmente; Segoe UI/sans-serif
  quedan como respaldo si el navegador no puede cargar la fuente.

No se distribuyen archivos SF Pro. Se incluyen Inter normal e italica, pesos
100..900, con su licencia SIL OFL 1.1 en public/fonts/inter/LICENSE.txt.
Origen exacto: https://github.com/rsms/inter/tree/v4.1/docs/font-files
https://rsms.me/inter/ y https://developer.apple.com/fonts/

shared/typography.blade.php carga el CSS versionado por filemtime en login,
pantallas TI/SGI y welcome. --panel-font-base sigue disponible como alias del
token global --app-font-family. Controles, encabezados, menus, modales y tablas
heredan esa familia; no se cambian colores, tamanos ni reglas de negocio.
No hay llamadas a CDN de fuentes durante el uso de la aplicacion.

Laravel Mix compila typography.css desde webpack.mix.js. La compilacion
existente tambien mostro un desajuste previo de recursos publicados frente a
resources/css/app.css y resources/js/app.js: regeneraba estilos y scripts del
lateral con diferencias ajenas a tipografia. En esta intervencion se conservaron
los assets publicados previos con solo el ajuste del token tipografico; no se
incorporaron esas regresiones ni se amplio el alcance a reconciliarlos.
La reconciliacion fuente/assets queda pendiente antes de una compilacion general
para otro despliegue. npm ci, con el lockfile existente sin cambios, reporto
41 avisos (5 bajos, 15 moderados, 16 altos, 5 criticos); requieren su propia
revision, no se ejecuto npm audit fix ni se actualizaron dependencias.

El resultado nativo SF debe revisarse en un dispositivo Apple real; una
emulacion de iPhone sobre Windows no instala ni reproduce su fuente nativa.

Validacion realizada: compilacion Mix correcta y GET autenticados 200 en siete
pantallas (login, SGI, dashboard, usuarios, proximos, programados y ejecutados).
Edge/CDP confirma que Inter Variable es la fuente realmente dibujada en Windows,
que controles/tablas/encabezados/modales comparten la familia y que estas siete
pantallas no desbordan a 390 px. Capturas de login, SGI y dashboard revisadas.
No se ejecutaron migraciones ni pruebas destructivas sobre la BD actual.
