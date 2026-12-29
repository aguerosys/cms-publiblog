# Constructor visual

Permite diseñar un blog desde el panel, sin escribir plantillas Blade: la página del artículo, la de categoría y
listado, la cabecera y el pie. Solo lo usan los administradores (superadmin).

El constructor guarda **datos** (secciones, columnas, bloques y estilos), no código. El CMS los convierte en el
HTML estático que sube a `/blog/`. Las plantillas Blade siguen funcionando: cada blog usa una cosa o la otra.

## Primer diseño de un blog

1. En la página del blog, **Diseño del blog → Abrir el constructor**. Se parte de un diseño sencillo ya completo.
2. En **Estilos globales → Importar desde una página de la web**, pega el HTML completo de una página interior de la
   web del cliente (en el navegador, Ctrl+U, seleccionar todo y copiar). El importador saca:
   - sus hojas de estilo y su favicon;
   - la cabecera (todo lo que hay antes de `<main>`) y el pie (todo lo que hay después), como bloques «HTML libre»;
   - los scripts del `<head>` (analítica, etc.). Los datos estructurados de esa página no se copian;
   - el espacio que ocupa la cabecera, si es fija.

   Si la página no tiene `<main>`, usa `<header>` y `<footer>`.
3. Ajusta las plantillas **Artículo** y **Categoría y listado**.
4. **Guardar borrador**. No cambia nada en la web.
5. **Publicar**. El blog pasa a usar el constructor y se regeneran sus páginas (hace falta que la cola se ejecute).

## El editor

- **Añadir:** haz clic en un bloque del panel o arrástralo sobre la vista previa. «Nueva sección» añade filas de una a
  tres columnas.
- **Editar:** haz clic en cualquier elemento. A la izquierda tienes **Contenido**, **Estilo** y **Avanzado**.
- **Mover:** arrastra el bloque o usa las flechas de la barra azul. También puedes duplicar y eliminar.
- **Móvil y tablet:** cambia la vista arriba. Los estilos que pongas allí solo valen para ese tamaño; lo vacío se hereda
  del escritorio. En móvil las columnas se apilan salvo que les pongas un ancho.
- **Clases CSS** (pestaña Avanzado): puedes aplicar las clases de la web del cliente (`contenedor`, `btn`…).
- **Atajos:** Ctrl+S guarda, Ctrl+Z deshace, Ctrl+Y rehace, Supr elimina lo seleccionado, Esc deselecciona.
- La paginación de la vista previa del listado es de muestra (tres páginas), para poder darle estilo.

Los scripts del cliente **no se ejecutan** en la vista previa (menús desplegables, avisos de cookies…). En la web
publicada sí.

## Publicar, historial y volver atrás

- Para publicar, el diseño debe tener **una vez** el título y el contenido del artículo, y el título, la rejilla y la
  paginación del listado. El «HTML libre» no puede llevar `<h1>` ni dejar etiquetas sin cerrar. El editor dice qué falta.
- Mientras no publiques de nuevo, los artículos nuevos salen con el diseño **publicado**, no con el borrador.
- **Historial** recupera una publicación anterior como borrador; para aplicarla hay que publicar.
- **Volver a la plantilla anterior** (página del blog) devuelve el blog a su plantilla Blade y lo regenera. El diseño del
  constructor se conserva.

El CMS genera siempre el `<head>` (título, descripción, canónica, Open Graph, datos estructurados, versión Markdown),
el sitemap y las reglas del `.htaccess`: el constructor no puede romperlos.

## Páginas (Quiénes somos, Contacto…)

Además del blog, el constructor crea **páginas sueltas** que viven dentro del blog: `/blog/{dirección}/`. Se gestionan en
**Blog → Páginas** (solo superadmin) y se editan con el mismo editor.

- **Crear**: título y, si quieres, dirección. Nace con migas de pan, el título de la página y un texto de ejemplo.
- **Editar**: pestaña «Contenido» (bloques: título, texto, imagen, botón, menú, HTML libre…; no hay listados de artículos
  ni el contenido del artículo) y pestaña «Ajustes de la página» (título, dirección, título y descripción para buscadores,
  `noindex`). Cabecera, pie y estilos son los del diseño del blog; los estilos propios de la página van dentro de su HTML.
- **Publicar**: sube solo `{dirección}.html` (más el sitemap) con el blog bloqueado y, si la verificación HTTP falla,
  deja la página como estaba. Requiere que el blog use el constructor (publicar antes el diseño). La web la sirve como
  `/blog/{dirección}/` con la regla genérica del `.htaccess`: no se toca.
- **Mantenimiento automático**: las páginas publicadas son parte de lo que genera el blog, así que publicar un diseño
  nuevo, regenerar o forzar las actualiza; el sitemap las incluye (salvo las `noindex`).
- **Retirar** quita el archivo de la web y del sitemap y conserva el borrador; **Borrar** además elimina la página.
  **Duplicar** crea una copia sin publicar.
- **Dirección**: no puede coincidir con una categoría, un artículo, una palabra reservada (`index`, `sitemap`,
  `category`, `page`…) ni otra página; y a la inversa, ni los artículos (con URLs sin categoría) ni las categorías
  pueden tomar la dirección de una página. **Mientras la página está en la web su dirección no cambia** (la antigua
  quedaría en 404): para otra dirección, retírala o duplícala.
- **Historial**: las últimas 30 publicaciones de cada página, recuperables como borrador.
- Si el blog **vuelve a su plantilla anterior**, las páginas dejan de estar en la web (se conservan en el CMS y vuelven al
  reactivar el constructor y regenerar). El panel lo avisa al pedir la confirmación.

## Lo que no hace

- Formularios: una web estática no puede procesarlos sin un servicio externo (se pueden pegar como «HTML libre»).
- Popups, animaciones y efectos.
- Páginas con listados de artículos, o con una dirección de varios niveles (`/blog/empresa/equipo/`): v1 son páginas de un solo nivel.
- Importar HTML como bloques editables: lo importado queda como «HTML libre».

## Despliegue (la primera vez)

1. Subir el código (`git pull` en Plesk).
2. Subir `public/build` compilado (`npm run build` en local; esa carpeta no va en git).
3. `php artisan migrate --force` (crea las tablas `designs` y `design_versions`; las páginas añaden `pages` y `page_versions`).
4. `php artisan optimize:clear`.
5. Comprobar que la cola se ejecuta (tarea programada `schedule:run` cada minuto). Sin ella, cada publicación del diseño
   se queda en cola hasta que alguien lance `queue:work` a mano.
