<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Playlist extends Model
{
    protected $guarded = ['id'];

    public function songs(): BelongsToMany
    {
        return $this->belongsToMany(Song::class)->withPivot('position')->orderBy('playlist_song.position');
    }
}
