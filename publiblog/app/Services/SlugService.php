<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Blog;
use App\Models\Category;
use App\Models\Page;
use Illuminate\Support\Str;

class SlugService
{
    /**
     * Normaliza texto libre a slug: transliteración, minúsculas, a-z 0-9 y guiones.
     *
     * @param  int|null  $max  largo máximo; por defecto el de un artículo (las categorías usan uno menor)
     */
    public function normalize(?string $text, ?int $max = null): string
    {
        $slug = Str::slug((string) $text, '-', 'es');
        $max ??= (int) config('publiblog.slug_max_length');

        if (strlen($slug) > $max) {
            $slug = rtrim(substr($slug, 0, $max), '-');
        }

        return $slug;
    }

    public function isReserved(string $slug): bool
    {
        return in_array($slug, config('publiblog.reserved_slugs'), true);
    }

    /**
     * Sin la categoría en la URL, artículos, categorías y páginas del constructor comparten las direcciones
     * /blog/{x}: un artículo no puede llamarse como una categoría (ni «blog», la que es el propio blog) ni como una
     * página. Con la categoría en la URL no chocan.
     */
    public function isCategorySlug(Blog $blog, string $slug): bool
    {
        return $blog->usesFlatUrls()
            && ($slug === $blog->hiddenCategorySlug() || Category::where('blog_id', $blog->id)->where('slug', $slug)->exists() || $this->isPageSlug($blog, $slug));
    }

    /** ¿Hay una página del constructor en /blog/{slug}/? (Esté publicada o en borrador: la dirección es suya.) */
    public function isPageSlug(Blog $blog, string $slug): bool
    {
        return Page::where('blog_id', $blog->id)->where('slug', $slug)->exists();
    }

    /** Un slug válido para construir rutas y reglas: nunca texto sin validar. */
    public function isValid(string $slug, ?int $max = null): bool
    {
        return $slug !== ''
            && strlen($slug) <= ($max ?? (int) config('publiblog.slug_max_length'))
            && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1;
    }

    public function isTaken(Blog $blog, string $slug, ?Article $ignore = null): bool
    {
        return Article::withTrashed()
            ->where('blog_id', $blog->id)
            ->where('slug', $slug)
            ->when($ignore, fn ($q) => $q->where('id', '!=', $ignore->id))
            ->exists();
    }

    /** Genera un slug único a partir de un texto (para títulos sin slug explícito). */
    public function unique(Blog $blog, string $text, ?Article $ignore = null): string
    {
        $base = $this->normalize($text);

        if ($base === '') {
            $base = 'articulo';
        }

        $candidate = $base;
        $n = 2;

        while ($this->isReserved($candidate) || $this->isTaken($blog, $candidate, $ignore) || $this->isCategorySlug($blog, $candidate)) {
            $suffix = '-'.$n++;
            $candidate = rtrim(substr($base, 0, (int) config('publiblog.slug_max_length') - strlen($suffix)), '-').$suffix;
        }

        return $candidate;
    }
}
