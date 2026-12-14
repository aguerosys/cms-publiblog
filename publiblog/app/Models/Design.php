<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Diseño del constructor de un blog. `draft` es lo que se edita y `published` con lo que se generan las páginas. */
class Design extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['draft' => 'array', 'published' => 'array', 'published_at' => 'datetime', 'lock_version' => 'integer'];
    }

    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DesignVersion::class);
    }
}
