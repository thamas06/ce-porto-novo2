<?php

namespace App\Models;

use App\Models\Concerns\Publishable;
use Illuminate\Database\Eloquent\Model;

class Song extends Model
{
    use Publishable;

    public const CATEGORIES = ['louange' => 'Louange', 'adoration' => 'Adoration', 'chant_eglise' => "Chant d'église", 'cantique' => 'Cantique', 'autre' => 'Autre'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'notified_at' => 'datetime', 'plays' => 'integer', 'size' => 'integer'];
    }
}
