<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    protected function perPage(Request $request, int $default = 20): int
    {
        return min(100, max(1, $request->integer('per_page', $default)));
    }

    /** Recherche insensible à la casse ; % et _ saisis sont littéraux. Chaque mot doit être trouvé. */
    protected function search($query, array $columns, ?string $term): void
    {
        foreach (array_slice(preg_split('/\s+/', mb_strtolower(trim((string) $term)), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $word) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word).'%';
            $query->where(function ($q) use ($columns, $like) {
                foreach ($columns as $column) {
                    $q->orWhereRaw("LOWER(COALESCE({$column}, '')) LIKE ? ESCAPE '!'", [$like]);
                }
            });
        }
    }
}
