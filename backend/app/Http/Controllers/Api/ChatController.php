<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatGroup;
use App\Models\ChatMembership;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\User;
use App\Services\MediaService;
use App\Services\Notifier;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Les trois groupes de discussion et leur modération. */
class ChatController extends Controller
{
    public function __construct(private MediaService $media, private Notifier $notifier) {}

    private function group(ChatGroup $g, User $user): array
    {
        $m = $g->membershipOf($user);
        $inside = $m?->status === 'active';
        $last = $inside ? $g->messages()->with('user:id,name')->whereNull('removed_at')->latest('id')->first() : null;
        $moderator = $g->isModerator($user, $m);

        return $g->only('id', 'type', 'name', 'description', 'rules', 'disclaimer', 'announcement_only') + [
            'membership' => $m?->status, 'is_moderator' => $moderator, 'muted' => (bool) $m?->is_muted, 'rules_accepted' => $m?->rules_accepted_at !== null,
            'suspended_until' => $m?->suspended_until?->isFuture() ? $m->suspended_until : null, 'warnings' => (int) $m?->warnings,
            'unread' => $inside ? $g->messages()->where('id', '>', $m->last_read_id)->whereNull('removed_at')->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))->count() : 0,
            'last_message' => $last ? ['author' => $last->user?->name, 'text' => $this->summary($last), 'at' => $last->created_at] : null,
            'pending_requests' => $moderator ? $g->memberships()->where('status', 'requested')->count() : 0,
        ];
    }

    private function summary(Message $m): string
    {
        return $m->body ? Str::limit($m->body, 120) : ['image' => 'Photo', 'audio' => 'Note vocale', 'document' => "Document : {$m->file_name}"][$m->type] ?? '';
    }

    public function groups(Request $request)
    {
        $user = $request->user();

        return response()->json(ChatGroup::orderBy('id')->get()->filter(fn ($g) => $g->allows($user))->map(fn ($g) => $this->group($g, $user))->values());
    }

    private function access(Request $request, ChatGroup $group): ChatMembership
    {
        $membership = $group->membershipOf($request->user());
        // Un administrateur doit pouvoir modérer un groupe sans y être inscrit.
        if (! $membership && $request->user()->isAdmin()) {
            $membership = $group->memberships()->create(['user_id' => $request->user()->id, 'last_read_id' => (int) $group->messages()->max('id')])->refresh();
        }
        abort_unless($membership?->status === 'active', 403, 'Vous n\'avez pas accès à ce groupe.');

        return $membership;
    }

    private function moderate(Request $request, ChatGroup $group): void
    {
        abort_unless($group->isModerator($request->user()), 403, 'Action réservée aux modérateurs.');
    }

    /** Demande d'inscription, ou acceptation d'une invitation (« Liberté financière »). */
    public function join(Request $request, ChatGroup $group)
    {
        $user = $request->user();
        abort_unless($group->type === 'finance' && $group->allows($user), 403, 'Ce groupe ne se rejoint pas sur demande.');
        $membership = $group->memberships()->firstOrNew(['user_id' => $user->id]);
        abort_if($membership->status === 'banned', 403, 'Vous avez été exclu de ce groupe.');
        if ($membership->status === 'invited') {
            $membership->fill(['status' => 'active', 'last_read_id' => (int) $group->messages()->max('id')])->save();
        } elseif (! $membership->exists) {
            $membership->fill(['status' => 'requested'])->save();
            $this->notifier->send($this->moderators($group), 'message', "Demande d'accès : {$group->name}", $user->name, "group:{$group->id}");
        }

        return response()->json($this->group($group, $user));
    }

    private function moderators(ChatGroup $group)
    {
        return User::query()->active()->where(fn ($q) => $q->whereIn('users.id', $group->memberships()->where('is_moderator', true)->where('status', 'active')->select('user_id'))->orWhereIn('role', ['super_admin', 'admin']));
    }

    public function leave(Request $request, ChatGroup $group)
    {
        abort_unless($group->type === 'finance', 422, 'Vous pouvez mettre ce groupe en sourdine, mais pas le quitter.');
        $group->memberships()->where('user_id', $request->user()->id)->where('status', '!=', 'banned')->delete();

        return response()->json($this->group($group, $request->user()));
    }

    public function preferences(Request $request, ChatGroup $group)
    {
        $data = $request->validate(['muted' => 'sometimes|boolean', 'accept_rules' => 'sometimes|accepted']);
        $membership = $this->access($request, $group);
        $membership->update(array_filter(['is_muted' => $data['muted'] ?? null, 'rules_accepted_at' => isset($data['accept_rules']) ? now() : null], fn ($v) => $v !== null));

        return response()->json($this->group($group, $request->user()));
    }

    // ─── Messages ───────────────────────────────────────────────────────

    private function message(Message $m, User $user, ?Collection $reads = null): array
    {
        $removed = $m->removed_at !== null;
        $member = $m->user?->member;

        return $m->only('id', 'client_id', 'type', 'created_at') + [
            'author' => $m->user ? ['id' => $m->user->id, 'name' => $m->user->name, 'photo' => $member && ! $member->hides('photo') ? MediaService::url($member->photo) : null, 'role' => $m->user->role] : ['id' => null, 'name' => 'Ancien membre', 'photo' => null, 'role' => null],
            'mine' => $m->user_id === $user->id, 'removed' => $removed, 'pinned' => $m->pinned_at !== null,
            'body' => $removed ? null : $m->body, 'file' => $removed ? null : MediaService::url($m->file), 'file_name' => $removed ? null : $m->file_name, 'size' => $m->size,
            'mentions_me' => in_array($user->id, $m->mentions ?? [], true),
            'reply_to' => $m->replyTo ? ['id' => $m->replyTo->id, 'author' => $m->replyTo->user?->name, 'text' => $m->replyTo->removed_at ? 'Message supprimé' : $this->summary($m->replyTo)] : null,
            'read_by' => $m->user_id === $user->id && $reads ? $reads->filter(fn ($id) => $id >= $m->id)->count() : null,
        ];
    }

    /**
     * Historique (`before`), nouveautés (`after`) et changements (`since`) : suppressions, épingles.
     * L'application interroge cette adresse toutes les quelques secondes quand un groupe est ouvert.
     */
    public function messages(Request $request, ChatGroup $group)
    {
        $data = $request->validate(['before' => 'nullable|integer', 'after' => 'nullable|integer', 'since' => 'nullable|date', 'search' => 'nullable|string|max:100']);
        $user = $request->user();
        $membership = $this->access($request, $group);
        $now = now();
        $with = ['user.member', 'replyTo.user'];
        $query = $group->messages()->with($with);

        if (isset($data['after'])) {
            $messages = $query->where('id', '>', $data['after'])->orderBy('id')->limit(200)->get();
        } else {
            $this->search($query, ['body'], $data['search'] ?? null);
            $messages = $query->when($data['before'] ?? null, fn ($q, $id) => $q->where('id', '<', $id))->when(isset($data['search']), fn ($q) => $q->whereNull('removed_at'))
                ->latest('id')->limit(40)->get()->reverse()->values();
        }
        $changed = isset($data['since'])
            ? $group->messages()->with($with)->where('updated_at', '>=', date('Y-m-d H:i:s', strtotime($data['since'])))->whereColumn('updated_at', '>', 'created_at')->limit(100)->get() : collect();

        if (! isset($data['before']) && ! isset($data['search']) && $messages->isNotEmpty() && $messages->last()->id > $membership->last_read_id) {
            $membership->update(['last_read_id' => $messages->last()->id]);
        }
        $reads = $group->memberships()->where('status', 'active')->where('user_id', '!=', $user->id)->pluck('last_read_id');
        $mine = $group->messages()->where('user_id', $user->id)->latest('id')->limit(15)->pluck('id');

        return response()->json([
            'messages' => $messages->map(fn ($m) => $this->message($m, $user, $reads)), 'changed' => $changed->map(fn ($m) => $this->message($m, $user, $reads)),
            'pinned' => $group->messages()->with($with)->whereNotNull('pinned_at')->whereNull('removed_at')->latest('pinned_at')->limit(5)->get()->map(fn ($m) => $this->message($m, $user)),
            'read_counts' => (object) $mine->mapWithKeys(fn ($id) => [$id => $reads->filter(fn ($r) => $r >= $id)->count()])->all(),
            'announcement_only' => $group->announcement_only, 'suspended_until' => $membership->suspended_until?->isFuture() ? $membership->suspended_until : null,
            'has_more' => ! isset($data['after']) && $messages->count() === 40, 'now' => $now->toIso8601String(),
        ]);
    }

    public function send(Request $request, ChatGroup $group)
    {
        $user = $request->user();
        $membership = $this->access($request, $group);
        $moderator = $group->isModerator($user, $membership);
        abort_if($membership->rules_accepted_at === null, 422, 'Acceptez d\'abord les règles du groupe.');
        abort_if($group->announcement_only && ! $moderator, 403, 'Seuls les modérateurs peuvent écrire en ce moment.');
        abort_if((bool) $membership->suspended_until?->isFuture(), 403, 'Vous êtes suspendu jusqu\'au '.$membership->suspended_until?->format('d/m/Y à H:i').'.');

        $data = $request->validate([
            'body' => 'nullable|required_without:file|string|max:4000', 'file' => 'nullable|file|max:30720', 'kind' => ['nullable', 'required_with:file', Rule::in(['image', 'audio', 'document'])],
            'client_id' => 'nullable|string|max:64', 'reply_to_id' => ['nullable', 'integer', Rule::exists('messages', 'id')->where('chat_group_id', $group->id)], 'mentions' => 'nullable|array|max:30', 'mentions.*' => 'integer',
        ]);
        // Une connexion instable renvoie parfois le même message : il n'est publié qu'une fois.
        if (! empty($data['client_id']) && $existing = Message::where('user_id', $user->id)->where('client_id', $data['client_id'])->first()) {
            return response()->json($this->message($existing->load('user.member', 'replyTo.user'), $user));
        }

        $file = [];
        if ($request->hasFile('file')) {
            $file = $data['kind'] === 'image'
                ? ['file' => $this->media->image($request->file('file'), "chat/{$group->id}"), 'file_name' => 'photo.jpg', 'size' => null]
                : array_diff_key($this->media->store($request->file('file'), "chat/{$group->id}", $data['kind'] === 'audio' ? MediaService::AUDIO : MediaService::DOCUMENTS), ['mime' => 1]);
        }
        $mentions = $group->memberships()->where('status', 'active')->whereIn('user_id', $data['mentions'] ?? [])->where('user_id', '!=', $user->id)->pluck('user_id');
        $message = Message::create([
            'chat_group_id' => $group->id, 'user_id' => $user->id, 'client_id' => $data['client_id'] ?? null, 'type' => $file ? $data['kind'] : 'text',
            'body' => $data['body'] ?? null, 'reply_to_id' => $data['reply_to_id'] ?? null, 'mentions' => $mentions->all(),
        ] + $file);
        $membership->update(['last_read_id' => $message->id]);

        // Une mention prévient même en sourdine ; les autres reçoivent une simple alerte.
        $active = fn () => User::query()->active()->when($group->type === 'leaders', fn ($q) => $q->leaders());
        if ($mentions->isNotEmpty()) {
            $this->notifier->send($active()->whereIn('users.id', $mentions), 'message', "{$user->name} vous a mentionné ({$group->name})", $this->summary($message), "group:{$group->id}");
        }
        $this->notifier->send($active()->whereIn('users.id', $group->memberships()->where('status', 'active')->where('is_muted', false)->where('user_id', '!=', $user->id)->whereNotIn('user_id', $mentions)->select('user_id')),
            'message', $group->name, "{$user->name} : {$this->summary($message)}", "group:{$group->id}", store: false);

        return response()->json($this->message($message->refresh()->load('user.member', 'replyTo.user'), $user), 201);
    }

    private function guardMessage(Request $request, Message $message): ChatGroup
    {
        $this->access($request, $message->group);

        return $message->group;
    }

    public function remove(Request $request, Message $message)
    {
        $group = $this->guardMessage($request, $message);
        $own = $message->user_id === $request->user()->id;
        if (! $own) {
            $this->moderate($request, $group);
        }
        $file = $message->file;
        $message->update(['removed_at' => now(), 'removed_by' => $request->user()->id, 'pinned_at' => null, 'file' => null] + ($own ? ['body' => null] : []));
        $this->media->delete($file);
        MessageReport::where('message_id', $message->id)->where('status', 'open')->update(['status' => 'resolved', 'handled_by' => $request->user()->id]);
        if (! $own) {
            Audit::log('message.removed', $message->user?->name, ['groupe' => $group->name, 'texte' => Str::limit((string) $message->body, 200)]);
        }

        return response()->noContent();
    }

    public function pin(Request $request, Message $message)
    {
        $this->moderate($request, $this->guardMessage($request, $message));
        $message->update(['pinned_at' => $request->boolean('pinned', true) ? now() : null]);

        return response()->noContent();
    }

    public function report(Request $request, Message $message)
    {
        $group = $this->guardMessage($request, $message);
        $reason = $request->validate(['reason' => 'required|string|max:250'])['reason'];
        $report = MessageReport::firstOrCreate(['message_id' => $message->id, 'user_id' => $request->user()->id], ['reason' => $reason]);
        if ($report->wasRecentlyCreated) {
            $this->notifier->send($this->moderators($group), 'message', "Message signalé ({$group->name})", $reason, "group:{$group->id}");
        }

        return response()->json(['message' => 'Merci. Un modérateur va examiner ce message.']);
    }

    // ─── Modération ─────────────────────────────────────────────────────

    public function participants(Request $request, ChatGroup $group)
    {
        $this->access($request, $group);
        $moderator = $group->isModerator($request->user());

        return response()->json($group->memberships()->with('user.member')->when(! $moderator, fn ($q) => $q->where('status', 'active'))
            ->whereHas('user', fn ($q) => $q->active())->get()->sortBy('user.name')->values()
            ->map(fn ($m) => ['user_id' => $m->user_id, 'name' => $m->user->name, 'is_moderator' => $m->is_moderator || $m->user->isAdmin()]
                + ($moderator ? $m->only('status', 'warnings', 'suspended_until') : [])));
    }

    public function act(Request $request, ChatGroup $group, User $user)
    {
        $this->moderate($request, $group);
        $data = $request->validate(['action' => ['required', Rule::in(['approve', 'reject', 'invite', 'warn', 'suspend', 'restore', 'ban', 'set_moderator', 'unset_moderator'])], 'days' => 'nullable|integer|min:1|max:365', 'reason' => 'nullable|string|max:250']);
        $action = $data['action'];
        abort_if($user->is($request->user()) && ! str_contains($action, 'moderator'), 422, 'Vous ne pouvez pas vous appliquer cette action.');
        abort_if($user->isAdmin() && in_array($action, ['warn', 'suspend', 'ban'], true), 403, 'Un administrateur ne peut pas être sanctionné ici.');
        abort_if(str_contains($action, 'moderator') && ! $request->user()->isAdmin(), 403, 'Seul un administrateur nomme les modérateurs.');
        abort_unless($group->allows($user), 422, 'Cette personne ne peut pas faire partie de ce groupe.');

        $m = $group->memberships()->firstOrNew(['user_id' => $user->id]);
        abort_if(! $m->exists && ! in_array($action, ['invite', 'set_moderator'], true), 404);
        abort_if($action === 'approve' && $m->status !== 'requested', 422, 'Cette demande a déjà été traitée.');
        abort_if($action === 'invite' && ($group->type !== 'finance' || $m->status === 'active'), 422, 'Cette personne fait déjà partie du groupe.');
        $fresh = ['status' => 'active', 'last_read_id' => (int) $group->messages()->max('id')];
        if ($action === 'reject') {
            $m->delete();
        } else {
            $m->fill(match ($action) {
                'approve' => $fresh,
                'invite' => ['status' => $m->status === 'requested' ? 'active' : 'invited'],
                'warn' => ['warnings' => $m->warnings + 1],
                'suspend' => ['suspended_until' => now()->addDays($data['days'] ?? 7)],
                'restore' => ['status' => 'active', 'suspended_until' => null],
                'ban' => ['status' => 'banned', 'is_moderator' => false],
                'set_moderator' => ['is_moderator' => true] + ($m->exists && $m->status === 'active' ? [] : $fresh),
                'unset_moderator' => ['is_moderator' => false],
            })->save();
        }

        $text = [
            'approve' => 'Votre demande a été acceptée.', 'reject' => 'Votre demande n\'a pas été acceptée.', 'invite' => 'Vous êtes invité à rejoindre ce groupe.', 'warn' => 'Vous avez reçu un avertissement.',
            'suspend' => 'Vous ne pouvez plus écrire pendant '.($data['days'] ?? 7).' jour(s).', 'restore' => 'Votre accès est rétabli.', 'ban' => 'Vous avez été exclu de ce groupe.', 'set_moderator' => 'Vous êtes maintenant modérateur.', 'unset_moderator' => null,
        ][$action];
        if ($text) {
            $this->notifier->send(User::whereKey($user->id), 'message', $group->name, $text.(! empty($data['reason']) ? " Motif : {$data['reason']}" : ''), "group:{$group->id}");
        }
        Audit::log("group.{$action}", $user->name, array_filter(['groupe' => $group->name, 'motif' => $data['reason'] ?? null]));

        return $this->participants($request, $group);
    }

    public function updateGroup(Request $request, ChatGroup $group)
    {
        $this->moderate($request, $group);
        $data = $request->validate(['announcement_only' => 'sometimes|boolean', 'rules' => 'sometimes|required|string|max:5000', 'description' => 'sometimes|nullable|string|max:250']);
        $group->update($data);
        Audit::log('group.updated', $group->name, ['champs' => array_keys($data)]);

        return response()->json($this->group($group, $request->user()));
    }

    public function reports(Request $request)
    {
        $user = $request->user();
        $groups = ChatGroup::all()->filter(fn ($g) => $g->isModerator($user))->pluck('id');
        abort_if($groups->isEmpty(), 403);

        return response()->json(MessageReport::with('message.user', 'message.group', 'user')->whereHas('message', fn ($q) => $q->whereIn('chat_group_id', $groups))
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")->latest('id')->limit(100)->get()
            ->map(fn ($r) => $r->only('id', 'reason', 'status', 'created_at') + ['reporter' => $r->user?->name, 'group' => $r->message->group->only('id', 'name'),
                'message' => ['id' => $r->message_id, 'text' => $this->summary($r->message), 'removed' => $r->message->removed_at !== null, 'file' => MediaService::url($r->message->file), 'author' => $r->message->user?->only('id', 'name')]]));
    }

    public function closeReport(Request $request, MessageReport $report)
    {
        $this->moderate($request, $report->message->group);
        $report->update(['status' => 'dismissed', 'handled_by' => $request->user()->id]);

        return response()->noContent();
    }
}
