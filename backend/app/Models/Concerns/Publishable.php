<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait Publishable
{
    /** Contenu dont la date de publication est passée. */
    public function scopePublished(Builder $query): void
    {
        $query->where($query->qualifyColumn('published_at'), '<=', now());
    }
}
