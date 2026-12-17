<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\ChatGroup;
use App\Models\Department;
use App\Models\Member;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\Resource;
use App\Models\Song;
use App\Models\User;
use App\Services\MediaService;
use App\Services\Notifier;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Tableau de bord, comptes, réglages, journal et notifications. */
class AdminController extends Controller
{
    public function dashboard()
    {
        $members = Member::where(fn ($q) => $q->whereNull('user_id')->orWhereHas('user', fn ($u) => $u->where('status', '!=', 'pending')));
        $ages = (clone $members)->whereNotNull('birth_date')->pluck('birth_date')->map(fn ($d) => $d->age);
        $bands = ['0–12 ans' => [0, 12], '13–17 ans' => [13, 17], '18–25 ans' => [18, 25], '26–35 ans' => [26, 35], '36–50 ans' => [36, 50], '51–65 ans' => [51, 65], '66 ans et +' => [66, 200]];
        $created = (clone $members)->where('created_at', '>=', now()->startOfMonth()->subMonths(11))->pluck('created_at')->countBy(fn ($d) => $d->format('Y-m'));
        $top = fn ($class) => $class::published()->where('plays', '>', 0)->orderByDesc('plays')->limit(5)->get(['id', 'title', 'plays']);

        return response()->json([
            'totals' => [
                'members' => (clone $members)->count(), 'active_members' => (clone $members)->where('status', 'active')->count(), 'accounts' => User::active()->count(), 'pending' => User::where('status', 'pending')->count(),
                'connected_7d' => DB::table('access_tokens')->where('last_used_at', '>=', now()->subWeek())->distinct()->count('user_id'), 'messages_7d' => Message::where('created_at', '>=', now()->subWeek())->count(),
                'open_reports' => MessageReport::where('status', 'open')->count(), 'resources' => Resource::count(), 'songs' => Song::count(), 'announcements' => Announcement::current()->count(),
                'group_requests' => DB::table('chat_memberships')->where('status', 'requested')->count(), 'deletion_requests' => User::whereNotNull('deletion_requested_at')->count(),
            ],
            'genders' => collect(Member::GENDERS)->map(fn ($label, $key) => ['label' => $label, 'count' => (clone $members)->where('gender', $key)->count()])->values(),
            'ages' => collect($bands)->map(fn ($b, $label) => ['label' => $label, 'count' => $ages->filter(fn ($a) => $a >= $b[0] && $a <= $b[1])->count()])->values(),
            'departments' => Department::withCount('members')->orderByDesc('members_count')->limit(12)->get()->map(fn ($d) => ['label' => $d->name, 'count' => $d->members_count]),
            'growth' => collect(range(11, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'))->map(fn ($m) => ['month' => $m, 'count' => $created[$m] ?? 0]),
            'top_resources' => $top(Resource::class), 'top_songs' => $top(Song::class),
        ]);
    }

    // ─── Comptes ────────────────────────────────────────────────────────

    public function users(Request $request)
    {
        $query = User::with('member.departments')->latest('id');
        $this->search($query, ['name', 'phone', 'email'], $request->input('search'));
        $query->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))->when($request->filled('role'), fn ($q) => $q->where('role', $request->input('role')))
            ->when($request->boolean('deletion'), fn ($q) => $q->whereNotNull('deletion_requested_at'));

        return response()->json($query->paginate($this->perPage($request))->through(fn ($u) => $u->only('id', 'name', 'email', 'phone', 'role', 'status', 'created_at', 'last_login_at', 'deletion_requested_at') + [
            'verified' => (bool) ($u->phone_verified_at || $u->email_verified_at), 'member' => $u->member ? MemberController::full($u->member) : null,
            // Fiche déjà saisie par le secrétariat avec le même téléphone ou le même nom.
            'matches' => $u->status !== 'pending' || ! $u->member ? [] : Member::whereNull('user_id')->where(fn ($q) => $q->where('phone', $u->member->phone)
                ->orWhere(fn ($n) => $n->whereRaw('LOWER(last_name) = ?', [mb_strtolower($u->member->last_name)])->whereRaw('LOWER(first_names) = ?', [mb_strtolower($u->member->first_names)])))->limit(3)->get()
                ->map(fn ($m) => ['id' => $m->id, 'name' => $m->fullName(), 'phone' => $m->phone, 'birth_date' => $m->birth_date?->toDateString()]),
        ])->toArray() + ['roles' => User::ROLES, 'counts' => User::toBase()->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status')]);
    }

    private function guard(Request $request, User $user): void
    {
        abort_if($user->is($request->user()), 422, 'Vous ne pouvez pas modifier votre propre compte ici.');
        abort_if(in_array($user->role, ['super_admin', 'admin'], true) && ! $request->user()->isSuper(), 403, 'Seul le super administrateur peut modifier un administrateur.');
    }

    public function approve(Request $request, User $user, Notifier $notifier, MediaService $media)
    {
        $this->guard($request, $user);
        abort_unless($user->status === 'pending', 422, 'Cette inscription a déjà été traitée.');
        $mergeId = $request->validate(['merge_member_id' => ['nullable', 'integer', Rule::exists('members', 'id')->whereNull('user_id')]])['merge_member_id'] ?? null;

        DB::transaction(function () use ($user, $mergeId) {
            if ($mergeId && $new = $user->member) {
                // La fiche du secrétariat garde départements, baptême et adhésion ; l'inscription complète le reste.
                $existing = Member::findOrFail($mergeId);
                $values = array_filter(array_intersect_key($new->getAttributes(), array_flip(['last_name', 'first_names', 'birth_date', 'gender', 'profession', 'phone', 'email', 'photo', 'bio', 'address', 'marital_status', 'hidden_fields', 'birthday_message'])), fn ($v) => $v !== null);
                $new->delete();
                $existing->forceFill($values)->setRawAttributes(array_merge($existing->getAttributes(), $values, ['user_id' => $user->id]))->save();
            }
            $user->forceFill(['status' => 'active'])->save();
        });
        Audit::log('user.approved', $user->name);
        $notifier->send(User::whereKey($user->id), 'announcement', 'Bienvenue dans la famille !', 'Votre inscription est validée. Vous avez maintenant accès à toute l\'application.', 'home');

        return response()->noContent();
    }

    public function reject(Request $request, User $user, MediaService $media)
    {
        $this->guard($request, $user);
        abort_unless($user->status === 'pending', 422, 'Cette inscription a déjà été traitée.');
        $photo = $user->member?->photo;
        // Ses données personnelles ne sont pas conservées.
        DB::transaction(function () use ($user) {
            $user->member?->delete();
            $user->delete();
        });
        $media->delete($photo);
        Audit::log('user.rejected', $user->name);

        return response()->noContent();
    }

    public function updateUser(Request $request, User $user)
    {
        $this->guard($request, $user);
        $data = $request->validate(['role' => ['sometimes', Rule::in(array_keys(User::ROLES))], 'status' => ['sometimes', Rule::in(['active', 'suspended'])]]);
        abort_if($user->status === 'pending', 422, 'Validez d\'abord cette inscription.');
        abort_if(isset($data['role']) && in_array($data['role'], ['super_admin', 'admin'], true) && ! $request->user()->isSuper(), 403, 'Seul le super administrateur peut nommer un administrateur.');
        $old = $user->only(array_keys($data));
        $user->forceFill($data)->save();
        if ($user->status === 'suspended') {
            $user->tokens()->delete();
        }
        Audit::log('user.updated', $user->name, ['avant' => $old, 'après' => $data]);

        return response()->noContent();
    }

    /** Déconnexion à distance de tous les appareils d'un membre. */
    public function disconnect(Request $request, User $user)
    {
        $this->guard($request, $user);
        $user->tokens()->delete();
        Audit::log('user.disconnected', $user->name);

        return response()->noContent();
    }

    /** Suppression définitive des données personnelles (réservée au super administrateur). */
    public function deleteUser(Request $request, User $user, MediaService $media)
    {
        $this->guard($request, $user);
        $files = array_merge([$user->member?->photo], Message::where('user_id', $user->id)->whereNotNull('file')->pluck('file')->all());
        DB::transaction(function () use ($user) {
            Message::where('user_id', $user->id)->update(['body' => null, 'file' => null, 'file_name' => null, 'removed_at' => now()]);
            $user->member?->delete();
            $user->delete();
        });
        $media->delete(...$files);
        Audit::log('user.deleted', "Compte n° {$user->id}");

        return response()->noContent();
    }

    // ─── Réglages, journal, envois manuels ──────────────────────────────

    public function settings()
    {
        return response()->json(Settings::all() + ['logo_url' => MediaService::url(Settings::get('logo') ?: null), 'sms_ready' => config('eglise.sms.driver') !== 'log']);
    }

    public function saveSettings(Request $request, MediaService $media)
    {
        $data = $request->validate([
            'church_name' => 'required|string|max:80', 'welcome' => 'nullable|string|max:150', 'address' => 'nullable|string|max:250', 'phone' => 'nullable|string|max:40', 'email' => 'nullable|email|max:190',
            'verse_time' => 'required|date_format:H:i', 'birthday_time' => 'required|date_format:H:i', 'birthday_message' => 'required|string|max:500', 'privacy_text' => 'required|string|max:5000',
            'primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'logo' => 'nullable|file|max:5120',
        ]);
        unset($data['logo']);
        if ($request->hasFile('logo')) {
            $old = Settings::get('logo');
            $data['logo'] = $media->image($request->file('logo'), 'church', 512);
            $media->delete($old);
        }
        Settings::set($data);
        Audit::log('settings.updated');

        return $this->settings();
    }

    public function audit(Request $request)
    {
        $query = AuditLog::latest('id');
        $this->search($query, ['user_name', 'action', 'subject'], $request->input('search'));

        return response()->json($query->paginate($this->perPage($request, 30)));
    }

    public function broadcast(Request $request, Notifier $notifier)
    {
        $data = $request->validate([
            'title' => 'required|string|max:100', 'body' => 'required|string|max:500', 'target' => ['required', Rule::in(['all', 'leaders', 'department', 'finance'])],
            'department_id' => 'nullable|required_if:target,department|integer|exists:departments,id',
        ]);
        $recipients = $data['target'] === 'finance'
            ? User::query()->active()->whereIn('users.id', ChatGroup::where('type', 'finance')->firstOrFail()->memberships()->where('status', 'active')->select('user_id'))
            : $notifier->audience(new Announcement(['target' => $data['target'], 'department_id' => $data['department_id'] ?? null]));
        $count = $notifier->send($recipients, 'announcement', $data['title'], $data['body'], null);
        Audit::log('notification.sent', $data['title'], ['cible' => $data['target'], 'destinataires' => $count]);

        return response()->json(['count' => $count]);
    }

    // ─── Centre de notifications (tous) ─────────────────────────────────

    public function notifications(Request $request)
    {
        $mine = AppNotification::where('user_id', $request->user()->id);

        return response()->json((clone $mine)->latest('id')->paginate($this->perPage($request, 30))->toArray() + ['unread' => (clone $mine)->whereNull('read_at')->count()]);
    }

    public function readNotifications(Request $request)
    {
        $id = $request->validate(['id' => 'nullable|integer'])['id'] ?? null;
        AppNotification::where('user_id', $request->user()->id)->whereNull('read_at')->when($id, fn ($q) => $q->whereKey($id))->update(['read_at' => now()]);

        return response()->noContent();
    }

    /** Fichier protégé, servi par morceaux pour l'écoute en continu. */
    public function file(string $path)
    {
        abort_unless(str_starts_with($path, 'media/') && ! str_contains($path, '..') && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Content-Type' => MediaService::mime($path), 'Cache-Control' => 'private, max-age=86400']);
    }
}
