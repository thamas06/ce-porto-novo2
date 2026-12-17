<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Favorite;
use App\Models\Playlist;
use App\Models\Resource;
use App\Models\Song;
use App\Models\Verse;
use App\Services\MediaService;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Bibliothèque, musique, favoris et playlists. */
class LibraryController extends Controller
{
    public function __construct(private MediaService $media) {}

    private function favoriteIds(Request $request, string $type): Collection
    {
        return Favorite::where('user_id', $request->user()->id)->where('type', $type)->pluck('item_id')->flip();
    }

    // ─── Bibliothèque ───────────────────────────────────────────────────

    private function resource(Resource $r, ?Collection $favorites = null, bool $detail = false): array
    {
        return $r->only('id', 'type', 'title', 'author', 'theme', 'description', 'file_name', 'mime', 'size', 'plays', 'published_at') + [
            'type_label' => Resource::TYPES[$r->type], 'date' => $r->date?->toDateString(),
            'cover' => MediaService::url($r->cover), 'file' => MediaService::url($r->file), 'has_text' => $r->body !== null,
            'is_audio' => str_starts_with((string) $r->mime, 'audio/'), 'favorite' => $favorites?->has($r->id) ?? false,
            'scheduled' => $r->published_at->isFuture(),
        ] + ($detail ? ['body' => $r->body] : []);
    }

    public function resources(Request $request)
    {
        $manage = $request->boolean('manage') && $request->user()->isAdmin();
        $query = Resource::query()->when(! $manage, fn ($q) => $q->published())->orderByDesc('published_at')->orderByDesc('id');
        $this->search($query, ['title', 'author', 'theme', 'description'], $request->input('search'));
        $favorites = $this->favoriteIds($request, 'resource');
        $query->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->boolean('favorites'), fn ($q) => $q->whereIn('id', $favorites->keys()))
            ->when($request->filled('year'), fn ($q) => $q->whereYear('date', $request->integer('year')));

        return response()->json($query->paginate($this->perPage($request))->through(fn ($r) => $this->resource($r, $favorites, $manage))->toArray() + ['types' => Resource::TYPES]);
    }

    public function showResource(Request $request, Resource $resource)
    {
        abort_if($resource->published_at->isFuture() && ! $request->user()->isAdmin(), 404);

        return response()->json($this->resource($resource, $this->favoriteIds($request, 'resource'), true));
    }

    public function saveResource(Request $request, ?Resource $resource = null)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Resource::TYPES))], 'title' => 'required|string|max:250', 'author' => 'nullable|string|max:150', 'theme' => 'nullable|string|max:150',
            'date' => 'nullable|date', 'description' => 'nullable|string|max:5000', 'body' => 'nullable|string|max:200000', 'published_at' => 'nullable|date',
            'file' => 'nullable|file|max:204800', 'cover' => 'nullable|file|max:10240',
        ]);
        $has = $request->hasFile('file') || $resource?->file || ! empty($data['body']);
        abort_unless($has, 422, 'Ajoutez un fichier, ou saisissez le texte du message.');

        $old = [];
        unset($data['file'], $data['cover']);
        $data['published_at'] ??= $resource?->published_at ?? now();
        if ($request->hasFile('file')) {
            $old[] = $resource?->file;
            $data = array_merge($data, $this->media->store($request->file('file'), 'library', $data['type'] === 'audio' ? MediaService::AUDIO : [...MediaService::DOCUMENTS, ...MediaService::AUDIO]));
        }
        if ($request->hasFile('cover')) {
            $old[] = $resource?->cover;
            $data['cover'] = $this->media->image($request->file('cover'), 'covers', 800);
        }
        $resource?->exists ? $resource->update($data) : $resource = Resource::create($data);
        $this->media->delete(...$old);
        Audit::log('resource.saved', $resource->title);

        return response()->json($this->resource($resource->refresh(), null, true));
    }

    public function deleteResource(Resource $resource)
    {
        $resource->delete();
        Favorite::where('type', 'resource')->where('item_id', $resource->id)->delete();
        $this->media->delete($resource->file, $resource->cover);
        Audit::log('resource.deleted', $resource->title);

        return response()->noContent();
    }

    // ─── Musique ────────────────────────────────────────────────────────

    private function song(Song $s, ?Collection $favorites = null): array
    {
        return $s->only('id', 'title', 'artist', 'album', 'category', 'lyrics', 'mime', 'size', 'plays', 'published_at') + [
            'category_label' => Song::CATEGORIES[$s->category] ?? $s->category, 'cover' => MediaService::url($s->cover), 'file' => MediaService::url($s->file),
            'favorite' => $favorites?->has($s->id) ?? false, 'scheduled' => $s->published_at->isFuture(),
        ];
    }

    public function songs(Request $request)
    {
        $manage = $request->boolean('manage') && $request->user()->isAdmin();
        $query = Song::query()->when(! $manage, fn ($q) => $q->published())->orderBy('title')->orderBy('id');
        $this->search($query, ['title', 'artist', 'album', 'lyrics'], $request->input('search'));
        $favorites = $this->favoriteIds($request, 'song');
        $query->when($request->filled('category'), fn ($q) => $q->where('category', $request->input('category')))
            ->when($request->boolean('favorites'), fn ($q) => $q->whereIn('id', $favorites->keys()));

        return response()->json($query->paginate($this->perPage($request))->through(fn ($s) => $this->song($s, $favorites))->toArray() + ['categories' => Song::CATEGORIES]);
    }

    public function showSong(Request $request, Song $song)
    {
        abort_if($song->published_at->isFuture() && ! $request->user()->isAdmin(), 404);

        return response()->json($this->song($song, $this->favoriteIds($request, 'song')));
    }

    public function saveSong(Request $request, ?Song $song = null)
    {
        $data = $request->validate([
            'title' => 'required|string|max:250', 'artist' => 'nullable|string|max:150', 'album' => 'nullable|string|max:150', 'category' => ['required', Rule::in(array_keys(Song::CATEGORIES))],
            'lyrics' => 'nullable|string|max:50000', 'published_at' => 'nullable|date', 'file' => 'nullable|file|max:102400', 'cover' => 'nullable|file|max:10240',
        ]);
        abort_unless($request->hasFile('file') || $song?->file || ! empty($data['lyrics']), 422, 'Ajoutez un fichier audio ou des paroles.');

        $old = [];
        unset($data['file'], $data['cover']);
        $data['published_at'] ??= $song?->published_at ?? now();
        if ($request->hasFile('file')) {
            $old[] = $song?->file;
            $data = array_merge($data, array_diff_key($this->media->store($request->file('file'), 'songs', MediaService::AUDIO), ['file_name' => 1]));
        }
        if ($request->hasFile('cover')) {
            $old[] = $song?->cover;
            $data['cover'] = $this->media->image($request->file('cover'), 'covers', 800);
        }
        $song?->exists ? $song->update($data) : $song = Song::create($data);
        $this->media->delete(...$old);
        Audit::log('song.saved', $song->title);

        return response()->json($this->song($song->refresh()));
    }

    public function deleteSong(Song $song)
    {
        $song->delete();
        Favorite::where('type', 'song')->where('item_id', $song->id)->delete();
        $this->media->delete($song->file, $song->cover);
        Audit::log('song.deleted', $song->title);

        return response()->noContent();
    }

    // ─── Écoutes, favoris, playlists ────────────────────────────────────

    public function play(string $type, int $id)
    {
        (['resource' => Resource::class, 'song' => Song::class][$type])::published()->whereKey($id)->toBase()->increment('plays');

        return response()->noContent();
    }

    public function favorite(Request $request, string $type, int $id)
    {
        (['resource' => Resource::class, 'song' => Song::class, 'verse' => Verse::class][$type])::findOrFail($id);
        $key = ['user_id' => $request->user()->id, 'type' => $type, 'item_id' => $id];
        $enabled = $request->boolean('enabled', true);
        $enabled ? Favorite::firstOrCreate($key) : Favorite::where($key)->delete();

        return response()->json(['favorite' => $enabled]);
    }

    private function playlist(Request $request, int $id): Playlist
    {
        return Playlist::where('user_id', $request->user()->id)->findOrFail($id);
    }

    public function playlists(Request $request)
    {
        $favorites = $this->favoriteIds($request, 'song');

        return response()->json(Playlist::with(['songs' => fn ($q) => $q->published()])->where('user_id', $request->user()->id)->orderBy('name')->get()
            ->map(fn ($p) => $p->only('id', 'name') + ['songs' => $p->songs->map(fn ($s) => $this->song($s, $favorites))]));
    }

    public function savePlaylist(Request $request, ?int $id = null)
    {
        $data = $request->validate(['name' => 'sometimes|required|string|max:100', 'song_ids' => 'sometimes|array|max:500', 'song_ids.*' => 'integer|distinct|exists:songs,id']);
        $playlist = $id ? $this->playlist($request, $id) : Playlist::create(['user_id' => $request->user()->id, 'name' => $data['name'] ?? 'Ma playlist']);
        DB::transaction(function () use ($playlist, $data) {
            if (isset($data['name'])) {
                $playlist->update(['name' => $data['name']]);
            }
            if (isset($data['song_ids'])) {
                $playlist->songs()->sync(collect($data['song_ids'])->mapWithKeys(fn ($song, $i) => [$song => ['position' => $i]]));
            }
        });

        return $this->playlists($request);
    }

    public function deletePlaylist(Request $request, int $id)
    {
        $this->playlist($request, $id)->delete();

        return response()->noContent();
    }
}
