<?php

namespace App\Models;

use App\Models\Concerns\Publishable;
use Illuminate\Database\Eloquent\Model;

class Resource extends Model
{
    use Publishable;

    public const TYPES = ['audio' => 'Message audio', 'written' => 'Message écrit', 'book' => 'Livre', 'teaching' => 'Enseignement', 'document' => 'Document'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'published_at' => 'datetime', 'notified_at' => 'datetime', 'plays' => 'integer', 'size' => 'integer'];
    }
}
