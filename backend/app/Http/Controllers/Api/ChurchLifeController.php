<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Department;
use App\Models\Favorite;
use App\Models\Member;
use App\Models\Program;
use App\Models\User;
use App\Models\Verse;
use App\Services\MediaService;
use App\Services\PublicationService;
use App\Support\Audit;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Accueil, verset du jour, programmes et annonces. Les lectures sont ouvertes aux invités. */
class ChurchLifeController extends Controller
{
    public function __construct(private MediaService $media) {}

    public function home(Request $request)
    {
        $user = $request->user();
        $now = CarbonImmutable::now();
        $verse = Verse::where('date', '<=', $now->toDateString())->latest('date')->first();

        return response()->json([
            'church' => self::church(),
            'verse' => $verse ? $this->verse($verse, $user) : null,
            'announcements' => Announcement::current()->visibleTo($user)->with('department', 'author')->orderByRaw("CASE level WHEN 'urgent' THEN 0 WHEN 'important' THEN 1 ELSE 2 END")->latest('published_at')->limit(5)->get()->map(fn ($a) => $this->announcement($a, $user)),
            'programs' => $this->occurrences($now, $now->addDays(30))->take(5)->values(),
            'birthdays' => $user?->isActive()
                ? Member::where('status', 'active')->whereHas('user', fn ($q) => $q->active())->whereMonth('birth_date', $now->month)->whereDay('birth_date', $now->day)->get()
                    ->filter(fn ($m) => ! $m->hides('birth_date'))->map(fn ($m) => MemberController::birthday($m, $user))->values()
                : [],
        ]);
    }

    public static function church(): array
    {
        $s = Settings::all();

        return ['name' => $s['church_name'], 'welcome' => $s['welcome'], 'address' => $s['address'], 'phone' => $s['phone'], 'email' => $s['email'], 'color' => $s['primary_color'], 'logo' => MediaService::url($s['logo'] ?: null), 'privacy' => $s['privacy_text']];
    }

    public function info()
    {
        return response()->json(self::church());
    }

    // ─── Verset du jour ─────────────────────────────────────────────────

    private function verse(Verse $v, ?User $user, bool $manage = false): array
    {
        $reactions = DB::table('verse_reactions')->where('verse_id', $v->id)->selectRaw('type, COUNT(*) n')->groupBy('type')->pluck('n', 'type');

        return $v->only('id', 'text', 'reference', 'version', 'commentary') + [
            'date' => $v->date->toDateString(), 'commentary_audio' => MediaService::url($v->commentary_audio),
            'reactions' => ['amen' => (int) ($reactions['amen'] ?? 0), 'like' => (int) ($reactions['like'] ?? 0)],
            'my_reaction' => $user ? DB::table('verse_reactions')->where('verse_id', $v->id)->where('user_id', $user->id)->value('type') : null,
            'favorite' => $user && Favorite::where(['user_id' => $user->id, 'type' => 'verse', 'item_id' => $v->id])->exists(),
        ] + ($manage ? ['scheduled' => $v->date->isFuture()] : []);
    }

    public function verses(Request $request)
    {
        $user = $request->user();
        $manage = $request->boolean('manage') && $user?->isAdmin();
        $query = Verse::orderByDesc('date')->when(! $manage, fn ($q) => $q->where('date', '<=', now()->toDateString()))
            ->when($request->boolean('favorites') && $user, fn ($q) => $q->whereIn('id', Favorite::where('user_id', $user->id)->where('type', 'verse')->select('item_id')));
        $this->search($query, ['text', 'reference', 'commentary'], $request->input('search'));

        return response()->json($query->paginate($this->perPage($request))->through(fn ($v) => $this->verse($v, $user, $manage)));
    }

    public function showVerse(Request $request, Verse $verse)
    {
        abort_if($verse->date->isFuture() && ! $request->user()?->isAdmin(), 404);

        return response()->json($this->verse($verse, $request->user()));
    }

    public function saveVerse(Request $request, ?Verse $verse = null)
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', Rule::unique('verses')->ignore($verse?->id)], 'text' => 'required|string|max:3000', 'reference' => 'required|string|max:80', 'version' => 'required|string|max:60',
            'commentary' => 'nullable|string|max:20000', 'audio' => 'nullable|file|max:51200', 'remove_audio' => 'boolean',
        ], ['date.unique' => 'Un verset est déjà prévu à cette date.']);
        $old = null;
        if ($request->hasFile('audio') || $request->boolean('remove_audio')) {
            $old = $verse?->commentary_audio;
            $data['commentary_audio'] = $request->hasFile('audio') ? $this->media->store($request->file('audio'), 'verses', MediaService::AUDIO)['file'] : null;
        }
        unset($data['audio'], $data['remove_audio']);
        $verse?->exists ? $verse->update($data) : $verse = Verse::create($data);
        $this->media->delete($old);
        Audit::log('verse.saved', $verse->reference, ['date' => $data['date']]);

        return response()->json($this->verse($verse->refresh(), $request->user(), true));
    }

    public function deleteVerse(Verse $verse)
    {
        $verse->delete();
        Favorite::where('type', 'verse')->where('item_id', $verse->id)->delete();
        $this->media->delete($verse->commentary_audio);
        Audit::log('verse.deleted', $verse->reference);

        return response()->noContent();
    }

    public function react(Request $request, Verse $verse)
    {
        $type = $request->validate(['type' => ['nullable', Rule::in(['amen', 'like'])]])['type'] ?? null;
        $key = ['verse_id' => $verse->id, 'user_id' => $request->user()->id];
        $type ? DB::table('verse_reactions')->updateOrInsert($key, ['type' => $type]) : DB::table('verse_reactions')->where($key)->delete();

        return response()->json($this->verse($verse, $request->user()));
    }

    // ─── Programmes ─────────────────────────────────────────────────────

    private function program(Program $p, ?CarbonInterface $start = null): array
    {
        $start ??= $p->starts_at;
        $duration = $p->ends_at ? $p->starts_at->diffInSeconds($p->ends_at) : null;

        return $p->only('id', 'title', 'type', 'location', 'description', 'department_id', 'recurrence', 'excluded_dates', 'reminder_minutes') + [
            'type_label' => Program::TYPES[$p->type] ?? $p->type, 'recurrence_label' => Program::RECURRENCES[$p->recurrence],
            'recurrence_until' => $p->recurrence_until?->toDateString(), 'department' => $p->department?->name, 'poster' => MediaService::url($p->poster),
            'starts_at' => $start->toIso8601String(), 'ends_at' => $duration !== null ? $start->copy()->addSeconds($duration)->toIso8601String() : null,
            'first_starts_at' => $p->starts_at->format('Y-m-d\TH:i'), 'first_ends_at' => $p->ends_at?->format('Y-m-d\TH:i'),
        ];
    }

    private function occurrences(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return Program::with('department')->where('starts_at', '<=', $to)
            ->where(fn ($q) => $q->where('recurrence', '!=', 'none')->orWhere('starts_at', '>=', $from))
            ->where(fn ($q) => $q->whereNull('recurrence_until')->orWhere('recurrence_until', '>=', $from->toDateString()))->get()
            ->flatMap(fn ($p) => array_map(fn ($d) => $this->program($p, $d), $p->occurrences($from, $to)))
            ->sortBy('starts_at')->values();
    }

    public function programs(Request $request)
    {
        $data = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'department_id' => 'nullable|integer']);
        $from = CarbonImmutable::parse($data['from'] ?? now()->startOfMonth())->startOfDay();
        $to = CarbonImmutable::parse($data['to'] ?? $from->endOfMonth())->endOfDay();
        abort_if($from->diffInDays($to) > 400, 422, 'Choisissez une période d\'un an au maximum.');

        return response()->json([
            'data' => $this->occurrences($from, $to)->when(isset($data['department_id']), fn ($c) => $c->where('department_id', $data['department_id']))->values(),
            'types' => Program::TYPES, 'recurrences' => Program::RECURRENCES,
        ]);
    }

    public function showProgram(Program $program)
    {
        $next = $program->occurrences(now(), now()->addYear())[0] ?? null;

        return response()->json($this->program($program->load('department'), $next));
    }

    /** Un leader n'agit que pour les départements dont il est responsable. */
    private function guardDepartment(Request $request, ?int $departmentId): void
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || ($departmentId && in_array($departmentId, $user->ledDepartmentIds(), true)), 403, 'Vous pouvez publier uniquement pour un département dont vous êtes responsable.');
    }

    public function saveProgram(Request $request, ?Program $program = null)
    {
        $data = $request->validate([
            'title' => 'required|string|max:200', 'type' => ['required', Rule::in(array_keys(Program::TYPES))], 'starts_at' => 'required|date', 'ends_at' => 'nullable|date|after:starts_at',
            'location' => 'nullable|string|max:200', 'description' => 'nullable|string|max:5000', 'department_id' => 'nullable|integer|exists:departments,id',
            'recurrence' => ['required', Rule::in(array_keys(Program::RECURRENCES))], 'recurrence_until' => 'nullable|date|after_or_equal:starts_at', 'reminder_minutes' => 'nullable|integer|min:0|max:20160',
            'poster' => 'nullable|file|max:10240',
        ]);
        if ($program?->exists) {
            $this->guardDepartment($request, $program->department_id);
        }
        $data['department_id'] = isset($data['department_id']) ? (int) $data['department_id'] : null;
        $this->guardDepartment($request, $data['department_id']);
        $data += ['ends_at' => null, 'location' => null, 'description' => null, 'recurrence_until' => null, 'reminder_minutes' => null];

        unset($data['poster']);
        $old = null;
        if ($request->hasFile('poster')) {
            $old = $program?->poster;
            $data['poster'] = $this->media->image($request->file('poster'), 'posters');
        }
        $program?->exists ? $program->update($data) : $program = Program::create($data + ['user_id' => $request->user()->id]);
        $this->media->delete($old);
        Audit::log('program.saved', $program->title);

        return response()->json($this->program($program->refresh()->load('department')));
    }

    /** Supprime tout le programme, ou une seule date d'un programme répété. */
    public function deleteProgram(Request $request, Program $program)
    {
        $this->guardDepartment($request, $program->department_id);
        $date = $request->validate(['date' => 'nullable|date_format:Y-m-d'])['date'] ?? null;
        if ($date && $program->recurrence !== 'none') {
            $program->update(['excluded_dates' => array_values(array_unique([...($program->excluded_dates ?? []), $date]))]);
            Audit::log('program.cancelled_date', $program->title, ['date' => $date]);
        } else {
            $program->delete();
            $this->media->delete($program->poster);
            Audit::log('program.deleted', $program->title);
        }

        return response()->noContent();
    }

    // ─── Annonces ───────────────────────────────────────────────────────

    private function announcement(Announcement $a, ?User $user, bool $manage = false): array
    {
        return $a->only('id', 'title', 'content', 'level', 'target', 'department_id', 'is_public', 'attachment_name', 'published_at', 'expires_at') + [
            'level_label' => Announcement::LEVELS[$a->level], 'target_label' => $a->target === 'department' ? $a->department?->name : Announcement::TARGETS[$a->target],
            'image' => MediaService::url($a->image), 'attachment' => MediaService::url($a->attachment), 'author' => $a->author?->name,
            'read' => $user ? DB::table('announcement_views')->where('announcement_id', $a->id)->where('user_id', $user->id)->exists() : false,
        ] + ($manage ? [
            'views' => DB::table('announcement_views')->where('announcement_id', $a->id)->count(),
            'state' => $a->published_at->isFuture() ? 'scheduled' : ($a->expires_at?->isPast() ? 'expired' : 'published'),
        ] : []);
    }

    public function announcements(Request $request)
    {
        $user = $request->user();
        $manage = $request->boolean('manage') && $user?->isLeader();
        $query = Announcement::with('department', 'author')->orderByDesc('published_at')->orderByDesc('id');
        if ($manage) {
            $query->when(! $user->isAdmin(), fn ($q) => $q->where('target', 'department')->whereIn('department_id', $user->ledDepartmentIds()));
        } else {
            $query->current()->visibleTo($user);
        }
        $this->search($query, ['title', 'content'], $request->input('search'));

        return response()->json($query->paginate($this->perPage($request))->through(fn ($a) => $this->announcement($a, $user, $manage))->toArray() + ['levels' => Announcement::LEVELS, 'targets' => Announcement::TARGETS]);
    }

    /** L'ouverture d'une annonce vaut accusé de lecture. */
    public function showAnnouncement(Request $request, int $id)
    {
        $user = $request->user();
        $announcement = Announcement::current()->visibleTo($user)->with('department', 'author')->findOrFail($id);
        if ($user) {
            DB::table('announcement_views')->insertOrIgnore(['announcement_id' => $id, 'user_id' => $user->id, 'created_at' => now()]);
        }

        return response()->json($this->announcement($announcement, $user));
    }

    public function saveAnnouncement(Request $request, PublicationService $publication, ?Announcement $announcement = null)
    {
        $data = $request->validate([
            'title' => 'required|string|max:200', 'content' => 'required|string|max:20000', 'level' => ['required', Rule::in(array_keys(Announcement::LEVELS))], 'target' => ['required', Rule::in(array_keys(Announcement::TARGETS))],
            'department_id' => 'nullable|required_if:target,department|integer|exists:departments,id', 'is_public' => 'boolean', 'published_at' => 'nullable|date', 'expires_at' => 'nullable|date|after:published_at',
            'image' => 'nullable|file|max:10240', 'attachment' => 'nullable|file|max:20480',
        ]);
        $data['department_id'] = $data['target'] === 'department' ? (int) $data['department_id'] : null;
        $data['is_public'] = $data['target'] === 'all' && $request->boolean('is_public');
        if ($announcement?->exists) {
            $this->guardDepartment($request, $announcement->target === 'department' ? $announcement->department_id : null);
        }
        $this->guardDepartment($request, $data['department_id']);

        $old = [];
        unset($data['image'], $data['attachment']);
        $data['published_at'] ??= $announcement?->published_at ?? now();
        $data += ['expires_at' => null];
        if ($request->hasFile('image')) {
            $old[] = $announcement?->image;
            $data['image'] = $this->media->image($request->file('image'), 'announcements');
        }
        if ($request->hasFile('attachment')) {
            $old[] = $announcement?->attachment;
            $file = $this->media->store($request->file('attachment'), 'announcements', MediaService::DOCUMENTS);
            $data = array_merge($data, ['attachment' => $file['file'], 'attachment_name' => $file['file_name']]);
        }
        $announcement?->exists ? $announcement->update($data) : $announcement = Announcement::create($data + ['user_id' => $request->user()->id]);
        $this->media->delete(...$old);
        Audit::log('announcement.saved', $announcement->title, ['niveau' => $data['level'], 'cible' => $data['target']]);
        $publication->announcements(); // notification immédiate si l'heure est arrivée

        return response()->json($this->announcement($announcement->refresh()->load('department', 'author'), $request->user(), true));
    }

    public function deleteAnnouncement(Request $request, Announcement $announcement)
    {
        $this->guardDepartment($request, $announcement->target === 'department' ? $announcement->department_id : null);
        $announcement->delete();
        $this->media->delete($announcement->image, $announcement->attachment);
        Audit::log('announcement.deleted', $announcement->title);

        return response()->noContent();
    }

    /** Départements proposés dans les formulaires de publication. */
    public function myDepartments(Request $request)
    {
        $user = $request->user();

        return response()->json(Department::orderBy('name')->when(! $user->isAdmin(), fn ($q) => $q->whereIn('id', $user->ledDepartmentIds()))->get(['id', 'name']));
    }
}
