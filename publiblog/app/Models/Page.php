<?php

namespace App\Models;

use App\Services\ArticleLocator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una página del constructor visual de un blog (p. ej. «Quiénes somos»), en /blog/{slug}/.
 *
 * `draft` es lo que se edita ({ v, sections }); `published` es lo que está en la web, con sus propios datos
 * ({ title, slug, meta_title, meta_description, noindex, sections }): así se puede seguir editando sin tocar lo
 * publicado. Los datos sueltos (título, dirección, SEO) son los del borrador.
 */
class Page extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_ERROR = 'error';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'draft' => 'array',
            'published' => 'array',
            'noindex' => 'boolean',
            'published_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(PageVersion::class);
    }

    /** ¿Está en la web ahora? */
    public function isLive(): bool
    {
        return $this->published !== null;
    }

    /** Archivo en el servidor, relativo a /blog/: `quienes-somos.html` (la URL es /blog/quienes-somos/). */
    public static function fileFor(string $slug): string
    {
        return $slug.'.html';
    }

    /** Dirección pública de lo publicado (o, sin publicar, la que tendría). */
    public function url(?Blog $blog = null): string
    {
        $slug = $this->published['slug'] ?? $this->slug;

        return ArticleLocator::url($blog ?? $this->blog, $slug);
    }

    /** ¿El borrador difiere de lo publicado? */
    public function hasUnpublishedChanges(): bool
    {
        if ($this->published === null) {
            return false;
        }

        return ($this->published['sections'] ?? null) !== ($this->draft['sections'] ?? null)
            || ($this->published['title'] ?? null) !== $this->title
            || ($this->published['meta_title'] ?? null) !== $this->meta_title
            || ($this->published['meta_description'] ?? null) !== $this->meta_description
            || (bool) ($this->published['noindex'] ?? false) !== (bool) $this->noindex;
    }
}
