# Cambio de un blog de WordPress al CMS

Guía para sustituir un blog que hoy es un WordPress dentro de `/blog/` (caso de Dialogfy) por Publiblog **sin perder posicionamiento**. El CMS y WordPress no pueden convivir en la misma carpeta: hay un corte, que se prepara para que dure minutos.

## Primero: el formato de URL (antes de importar)

En el blog, campo **«Formato de URL de los artículos»**:

- **`/blog/articulo/` (sin la categoría)**: para un WordPress cuyas entradas son `/blog/mi-articulo/` (Dialogfy). Las direcciones quedan exactamente iguales, con su barra final. Una categoría llamada «blog» se considera el propio blog: no tiene página (`/blog/blog/`) ni sale en el menú ni en las migas.
- **`/blog/categoria/articulo/`**: la principal forma parte de la dirección y las antiguas se redirigen.

Hay que elegirlo **antes de importar**. Si se cambia después, se pulsa **«Regenerar blog»**: mueve todos los artículos y deja un 301 desde cada dirección anterior.

Las direcciones de los artículos terminan siempre en «/»; pedidas sin ella, redirigen con un 301. En un blog publicado antes del 30/11/2026 (direcciones sin barra) hay que pulsar **«Regenerar blog»** una vez: actualiza páginas, listados, sitemap y `.htaccess`.

Cada artículo se publica también en Markdown (`/blog/mi-articulo.md`) y el blog tiene un índice `/blog/llms.txt`; en un blog publicado antes del 10/12/2026 se crean al pulsar **«Regenerar blog»**.

Las direcciones largas se conservan (hasta 200 caracteres, el máximo de WordPress). En un blog importado antes del 30/11/2026, las de más de 80 quedaron recortadas y su URL antigua da 404; se recuperan, con un 301 desde la recortada, así:

```
php artisan blog:restore-wp-slugs {blog} --dry-run
php artisan blog:restore-wp-slugs {blog}
```

## Qué cubre el CMS y qué no

| URL antigua de WordPress | Sin categoría (`/blog/articulo/`) | Con categoría |
|---|---|---|
| Entrada `/blog/mi-articulo/` | La misma dirección | 301 a `/blog/{categoria}/mi-articulo/` |
| Entrada en otra ruta dentro de `/blog/` (p. ej. `/blog/2021/05/mi-articulo/`) | 301 a la nueva | 301 a la nueva |
| Entrada fuera de `/blog/` (`/mi-articulo/` en la raíz del dominio) | No: lo gestiona la web del cliente (el CSV de la importación es la tabla de equivalencias) | Igual |
| Categorías `/blog/category/{slug}/` | 301 a `/blog/{slug}/` (la categoría «blog», a `/blog/`) | **No** |
| Paginación `/blog/page/2/` | 301 a `/blog/pagina/2/` | **No** |
| Etiquetas `/blog/tag/…`, autores `/blog/author/…`, feeds `/blog/feed/` | No. Decidir a dónde van (normalmente al listado `/blog/`) | Igual |
| Imágenes `/blog/wp-content/uploads/…` | **No se tocan**: se conservan como archivos estáticos (ver «Imágenes») | Igual |
| Sitemap de Yoast (`/blog/sitemap_index.xml`, `/blog/post-sitemap.xml`…) | No: se sustituye por `/blog/sitemap.xml` y se avisa a Search Console | Igual |

## Fase 1 · Ensayo en `demoblog` (sin tocar la web real)

1. En el CMS, usar la plantilla `dialogfy` en el blog de pruebas (`demoblog.publiup.com`): sus estilos generales los carga desde `https://dialogfy.com/styles.css`, así que se ve igual que la web real.
2. Elegir el **formato de URL** (arriba). Crear las categorías del blog: conviene que el **slug** de cada una sea el de WordPress (`/blog/category/{slug}/` → `/blog/{slug}/`); el importador crea las que falten con el slug de WordPress.
3. Exportar de WordPress (Herramientas → Exportar → Entradas) e importar:
   ```
   php artisan blog:import-wordpress {blog} export.xml --dry-run
   php artisan blog:import-wordpress {blog} export.xml --images-dir=/ruta/wp-content/uploads
   ```
   Revisar el **informe CSV** (avisos, imágenes que no se pudieron traer, entradas sin categoría).
4. Revisar los borradores, publicar los que estaban publicados (`--publish`) y comparar con la web real: cabecera, pie, listado, un artículo con tabla/lista/imagen, móvil y escritorio.
5. Ejecutar `blog:verify` y abrir una muestra de URLs (artículo, categoría, `/blog/pagina/2/`, sitemap).

## Fase 2 · Inventario de la web real (antes del corte)

- Lista de todas las URL que dan tráfico o enlaces: sitemap de Yoast + Search Console (Rendimiento → Páginas) + Analytics.
- `grep` en el resto de la web de `wp-content/uploads` y `/blog/` (imágenes de portada, `og:image`, enlaces internos a entradas). Esas referencias hay que revisarlas.
- Copia de seguridad completa: archivos de `/blog/` y base de datos de WordPress. Se conserva 30 días.
- Decidir las filas «No» de la tabla de arriba (categorías, páginas, etiquetas, feed).

## Fase 3 · El corte (ventana corta)

Orden pensado para que la web no quede sin blog más que unos minutos:

1. Aviso interno y exportación final de WordPress (por si hubo entradas nuevas desde el ensayo).
2. En el servidor del cliente, **mover WordPress fuera de la carpeta del blog**: renombrar `/blog/` a `/blog-wp-copia/` y crear una `/blog/` nueva con solo `wp-content/uploads/` copiado dentro (las imágenes antiguas siguen sirviéndose como estáticas). No dejar el `.htaccess` de WordPress ni sus `.php` en `/blog/`.
3. Dar de alta el blog real en el CMS (SFTP, ruta `/blog`), importar y publicar (`--publish`). El CMS escribe sus páginas, el sitemap y las redirecciones 301 de las entradas.
4. Comprobar: `blog:verify`; 20 URLs antiguas responden 200 (misma dirección) o 301 a la nueva; el listado, una categoría, `/blog/sitemap.xml` y un artículo responden 200 con cabecera, pie y estilos.
5. Añadir las redirecciones de etiquetas y feed (si se decidió), y las de categorías y paginación si el blog lleva la categoría en la URL.
6. Search Console: enviar `/blog/sitemap.xml` y retirar el sitemap de Yoast. Actualizar `robots.txt` si apunta al antiguo.

**Plan B** (si algo grave falla): renombrar `/blog/` a `/blog-cms/` y `/blog-wp-copia/` de vuelta a `/blog/`. WordPress sigue intacto.

## Fase 4 · Después

- 2–4 semanas vigilando los 404 (Search Console → Páginas → «No encontrada» y los logs del servidor) y añadiendo la redirección que falte.
- Cuando todo está estable, borrar `/blog-wp-copia/` (no antes de 30 días).
- Regenerar el blog (`Regenerar blog`) cada vez que cambie la plantilla o su `blog.css`.

## Imágenes

El importador descarga o copia las imágenes de cada entrada a `/blog/img/{año}/{carpeta}/{nombre original}` y reescribe sus enlaces. Conserva el nombre del archivo (solo cambia espacios, acentos y símbolos que una URL no admite) y el texto alternativo (`alt`) de las imágenes del texto y de la destacada. Aun así **no se borra `wp-content/uploads`**: otras páginas de la web, correos o webs externas pueden enlazarlas. Al ser archivos existentes, Apache los sirve tal cual sin reglas extra.

## Decisiones abiertas y riesgos

- **Reglas de WordPress** que faltan: `feed/` y `tag/` en cualquier formato; `category/` y `page/` en los blogs con la categoría en la URL.
- **Título y descripción SEO del listado**: en la plantilla `dialogfy` ya van fijos, iguales a los de la web actual («Blog de atención al cliente, WhatsApp e IA | Dialogfy»; las categorías «{categoría} | Blog Dialogfy»; la página 2+ añade «· Página N»). Para otros clientes se generan solos («{blog}», «Artículos de {blog}») salvo que su plantilla los fije; hacerlos configurables desde el panel sigue siendo una mejora posible.
- **Bloques especiales de los posts** (cajas de «ventajas», listas con iconos): el editor solo produce títulos, párrafos, listas, tablas, imágenes y citas. Esos bloques pasan a verse como texto normal; las secciones fijas de la plantilla («Servicios relacionados», «Contacto») sí se conservan en todos los artículos.
- **Datos estructurados**: el CMS genera el `BlogPosting` y las migas (con autor, fechas, imagen con tamaño y tiempo de lectura). No genera el bloque `Organization` con logo ni `about`; si se quiere, se añade a la plantilla o al CMS.
- **Páginas ajenas al blog que dependen de WordPress** (formularios, widgets, `wp-json`, RSS en el pie, plugins de cookies/analítica del blog): inventariarlas en la fase 2.
- **Cloudflare**: si hay WAF delante, la comprobación HTTP del CMS puede recibir un 403; permitir la IP del CMS o desactivar «Verificar la URL pública» en ese blog.
- **Entradas con shortcodes o maquetadores** (Elementor, Divi): el importador limpia Gutenberg y shortcodes habituales y lo anota en el CSV, pero el diseño de esas entradas se reconstruye en el editor.
