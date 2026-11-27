# Prompt: plantilla de blog con shortcodes (formato 1, propuesta)

> **Estado:** el CMS todavía no permite subir este formato. Sirve para acordarlo y hacer pruebas. Para dar de alta un cliente hoy, se usa [prompt-plantilla-ia.md](prompt-plantilla-ia.md) (vistas Blade que se añaden al código y se despliegan).

## Qué preparar: la plantilla con estilos

Es una maqueta en HTML y CSS, hecha a mano o copiada de la web del cliente («Ver código fuente»). Cuanto más completa, mejor sale.

1. **Un artículo de ejemplo** (`articulo.html`), con: cabecera y pie, título largo, autor, fecha, tiempo de lectura, imagen de portada, índice, y un texto con `h2`, `h3`, párrafos, enlaces, lista, tabla, cita e imagen.
2. **Un listado de ejemplo** (`listado.html`), con: al menos tres tarjetas (una sin imagen), menú de categorías y paginación.
3. **Los CSS**, con su contenido (la IA no puede abrir enlaces), incluidos los estilos para móvil.
4. Las **imágenes y tipografías** propias del diseño (logo, iconos…), con sus nombres de archivo.
5. Nombre de la plantilla, dominio e idioma.

## Pasos

1. Abre una conversación nueva con la IA, pega el prompt y adjunta (o pega) los archivos de la maqueta.
2. Guarda cada archivo que devuelva con su nombre exacto, junto con las imágenes y tipografías en `assets/`.
3. Comprime el **contenido** de la carpeta en un ZIP (`articulo.html` tiene que quedar en la raíz del ZIP).
4. Súbelo al CMS (pendiente de desarrollo). Si la validación da errores, pégaselos a la misma conversación y vuelve a subir.

## El prompt

Copia desde aquí, sustituye lo que está entre `<MAYÚSCULAS>` y pega el código al final.

````text
Eres un desarrollador front-end. Te doy una maqueta en HTML y CSS (un artículo de ejemplo y un listado de ejemplo)
y tienes que convertirla en la plantilla de un blog: sustituye los textos, imágenes y enlaces de ejemplo por los
shortcodes que se indican más abajo y separa las partes reutilizables. Un CMS rellenará la plantilla con los
artículos y generará páginas HTML estáticas.

DATOS
- Nombre de la plantilla: <NOMBRE>   (minúsculas, sin espacios)
- Dominio: <DOMINIO>
- Idioma: <IDIOMA>

ARCHIVOS A ENTREGAR (con estos nombres exactos)
  articulo.html            la página de un artículo (documento completo)
  listado.html             la lista de artículos; sirve para el listado general y para el de cada categoría (documento completo)
  partes/cabecera.html     la cabecera de la web y su menú (fragmento)
  partes/pie.html          el pie de la web y sus scripts finales (fragmento)
  partes/<nombre>.html     opcionales: cualquier otro bloque reutilizable (sidebar, navbar, llamada a la acción…)
  assets/blog.css          los estilos propios del blog
  assets/...               solo si hacen falta: imágenes o tipografías del diseño del blog

SHORTCODES (sintaxis Mustache; no existe ninguna otra lógica)
  {{variable}}                      escribe un valor (el CMS lo escapa)
  {{#algo}} ... {{/algo}}           se muestra si "algo" existe; si es una lista, se repite por cada elemento
  {{^algo}} ... {{/algo}}           se muestra si "algo" no existe o la lista está vacía
  {{> cabecera}}                    inserta partes/cabecera.html (igual con {{> pie}}, {{> sidebar}}, etc.)
  {{! comentario }}                 no aparece en la página
Solo hay DOS shortcodes con tres llaves (HTML sin escapar): {{{metas_cms}}} y {{{cuerpo}}}. No uses tres llaves para nada más.

VARIABLES (no inventes ninguna; si te falta una, dilo al final)

En cualquier archivo:
  {{blog.nombre}}  {{blog.dominio}}  {{blog.idioma}}
  {{blog.web}}       dirección de la web, sin barra final (https://dominio.com)
  {{blog.inicio}}    dirección del listado del blog (/blog/)

En articulo.html:
  {{seo.titulo}}  {{seo.descripcion}}
  {{titulo}}  {{extracto}}
  {{fecha}}            texto, p. ej. "26 de noviembre de 2026"
  {{fecha_iso}}        para <time datetime="...">
  {{minutos_lectura}}  número
  {{#autor}} {{nombre}} {{/autor}}
  {{#portada}} <img src="{{src}}" alt="{{alt}}" width="{{ancho}}" height="{{alto}}"> {{/portada}}
  {{#categoria}} {{nombre}} {{enlace}} {{/categoria}}              la categoría principal (puede no haber)
  {{#categorias}} {{nombre}} {{enlace}} {{/categorias}}            todas las del artículo
  {{#indice}}                                                      solo existe si el artículo tiene 2 o más apartados
      {{#apartados}} <a href="#{{ancla}}">{{texto}}</a> {{/apartados}}
  {{/indice}}
  {{{cuerpo}}}         el texto del artículo

En listado.html:
  {{seo.titulo}}  {{seo.descripcion}}
  {{titulo_listado}}   "Blog" o el nombre de la categoría
  {{#categoria}} {{nombre}} {{descripcion}} {{/categoria}}         solo en el listado de una categoría
  {{#menu}}                                                        solo si hay categorías
      <a href="{{blog.inicio}}" {{^categoria}}aria-current="page"{{/categoria}}>Todas</a>
      {{#opciones}} <a href="{{enlace}}" {{#actual}}aria-current="page"{{/actual}}>{{nombre}}</a> {{/opciones}}
  {{/menu}}
  {{#articulos}}
      {{titulo}}  {{enlace}}  {{extracto}}  {{fecha}}  {{fecha_iso}}
      {{#minutos_lectura}} {{.}} min {{/minutos_lectura}}
      {{#portada}} {{src}} {{alt}} {{ancho}} {{alto}} {{/portada}}
      {{#categoria}} {{nombre}} {{enlace}} {{/categoria}}
  {{/articulos}}
  {{^articulos}} Todavía no hay artículos. {{/articulos}}
  {{#paginacion}}                                                  solo si hay más de una página
      {{#anterior}} <a href="{{enlace}}" rel="prev">Anterior</a> {{/anterior}}
      {{#paginas}}
          {{#hueco}} <span>…</span> {{/hueco}}
          {{#actual}} <span aria-current="page">{{numero}}</span> {{/actual}}
          {{#otra}} <a href="{{enlace}}">{{numero}}</a> {{/otra}}
      {{/paginas}}
      {{#siguiente}} <a href="{{enlace}}" rel="next">Siguiente</a> {{/siguiente}}
  {{/paginacion}}

REGLAS OBLIGATORIAS
Estructura
- articulo.html y listado.html empiezan por <!doctype html> y <html lang="{{blog.idioma}}">.
- Su <head> lleva exactamente: <meta charset="utf-8">, <meta name="viewport" content="width=device-width, initial-scale=1">,
  <title>{{seo.titulo}}</title> (puedes añadir la marca: {{seo.titulo}} | Marca), los estilos y {{{metas_cms}}}.
- {{{metas_cms}}} ya genera description, canonical, Open Graph, Twitter, prev/next y datos estructurados:
  NO los escribas a mano ni copies los que traiga la maqueta (incluido el JSON-LD).
- Usa {{> cabecera}} y {{> pie}} una sola vez en cada uno de los dos documentos.
- partes/cabecera.html y partes/pie.html son idénticas en todas las páginas: SOLO pueden usar variables {{blog.*}}.
  Los fragmentos no llevan <html>, <head> ni <body>.
- Exactamente un <h1> por documento: {{titulo}} en articulo.html y {{titulo_listado}} en listado.html.

Diseño
- Reproduce la maqueta tal cual: mismas clases, estructura, enlaces, colores y tipografías. No "mejores" el diseño.
- No dejes ningún texto, imagen o enlace de ejemplo donde corresponda un shortcode.
- Un CSS que ya esté publicado en la web del cliente se enlaza con su dirección (completa o desde la raíz, p. ej.
  /css/web.css). Todos los demás CSS que te doy van en assets/.
- Los archivos propios de la plantilla se enlazan SIEMPRE como assets/archivo (p. ej. <link rel="stylesheet" href="assets/blog.css">).
  El CMS convierte esa ruta al publicar. Dentro de blog.css, las imágenes y fuentes se referencian de forma relativa.
- No añadas scripts, estilos ni librerías que no estén en la maqueta. No escribas JavaScript nuevo.
- Dentro de un atributo, escribe & como &amp; (p. ej. en la URL de Google Fonts).
- Los enlaces del propio blog salen de las variables ({{blog.inicio}}, {{enlace}}); nunca escritos a mano.

El cuerpo del artículo
- Va dentro de un contenedor con la clase "post-body": <div class="post-body">{{{cuerpo}}}</div>.
- Solo puede contener p, h2, h3, h4, strong, em, ul, ol, li, a, img, table, thead, tbody, tr, th, td, blockquote,
  br, hr, figure y figcaption, sin clases ni ids propios.
- En assets/blog.css estiliza todo eso dentro de .post-body, además del listado, las tarjetas, la paginación,
  las migas de pan, el menú de categorías y el índice. Las imágenes: max-width:100%; height:auto.
- Si la maqueta usa bloques especiales dentro de los artículos, imítalos con CSS sobre esas etiquetas y dime cuáles no se pueden.

Calidad
- HTML válido y accesible: alt en las imágenes, <time datetime>, <nav aria-label="...">. Debe verse bien en móvil.
- El diseño tiene que aguantar: artículo sin portada, sin autor, sin índice y con título muy largo; listado vacío,
  con una sola página y con muchas.
- Prohibido PHP, Blade o cualquier otro lenguaje de plantillas.

SALIDA
Entrega cada archivo completo en su propio bloque de código, con su ruta como título. No abrevies nunca con "..." ni
"el resto igual". Si no te cabe en una respuesta, entrega archivo por archivo y espera a que escriba "sigue".
Si puedes crear archivos, entrégame además un ZIP con esa estructura en la raíz.
Al final, lista lo que no hayas podido reproducir y por qué, y las imágenes o tipografías que tengo que añadir a assets/.

MAQUETA DEL ARTÍCULO:
<PEGA O ADJUNTA articulo.html>

MAQUETA DEL LISTADO:
<PEGA O ADJUNTA listado.html>

CSS:
<PEGA O ADJUNTA LOS CSS>
````
