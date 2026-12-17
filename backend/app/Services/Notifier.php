<?php

namespace App\Services;

use App\Jobs\SendPush;
use App\Models\Announcement;
use App\Models\AppNotification;
use App\Models\PushToken;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class Notifier
{
    /**
     * Centre de notifications + push, selon les préférences de chacun.
     *
     * @param  Builder<User>  $recipients
     * @param  bool  $store  faux pour les messages de groupe, qui ont déjà leur compteur de non-lus
     */
    public function send(Builder $recipients, string $type, string $title, ?string $body, ?string $link, bool $store = true): int
    {
        $count = 0;
        (clone $recipients)->select('users.id', 'users.notification_prefs')->chunkById(500, function ($users) use ($type, $title, $body, $link, $store, &$count) {
            $ids = $users->filter(fn (User $u) => $u->wants($type))->pluck('id');
            $count += $ids->count();
            if ($store) {
                AppNotification::insert($ids->map(fn ($id) => [
                    'user_id' => $id, 'type' => $type, 'title' => mb_substr($title, 0, 250), 'body' => $body, 'link' => $link, 'created_at' => now(), 'updated_at' => now(),
                ])->all());
            }
            foreach (PushToken::whereIn('user_id', $ids)->pluck('token')->chunk(100) as $tokens) {
                SendPush::dispatch($tokens->values()->all(), $title, (string) $body, array_filter(['link' => $link, 'type' => $type]))->afterCommit();
            }
        }, 'users.id', 'id');

        return $count;
    }

    /** Personnes visées par une annonce. */
    public function audience(Announcement $a): Builder
    {
        return match ($a->target) {
            'leaders' => User::query()->leaders(),
            'department' => User::query()->active()->where(fn ($q) => $q
                ->whereHas('member.departments', fn ($d) => $d->where('departments.id', $a->department_id))
                ->orWhereHas('member', fn ($m) => $m->whereIn('members.id', fn ($s) => $s->select('leader_id')->from('departments')->where('id', $a->department_id)->whereNotNull('leader_id')))),
            default => $a->is_public ? User::query()->whereIn('status', ['active', 'pending']) : User::query()->active(),
        };
    }
}
