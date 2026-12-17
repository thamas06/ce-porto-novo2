<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatGroup extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['announcement_only' => 'boolean'];
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(ChatMembership::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** Le groupe est-il ouvert à ce rôle ? « Liberté financière » demande en plus une inscription acceptée. */
    public function allows(User $user): bool
    {
        return $user->isActive() && ($this->type !== 'leaders' || $user->isLeader());
    }

    /** Inscription automatique pour « Membres » et « Leaders ». Null = pas d'accès. */
    public function membershipOf(User $user): ?ChatMembership
    {
        if (! $this->allows($user)) {
            return null;
        }
        $membership = $this->memberships()->where('user_id', $user->id)->first();

        return $membership ?? ($this->type === 'finance' ? null : $this->memberships()->firstOrCreate(
            ['user_id' => $user->id],
            // Un nouveau venu ne commence pas avec des centaines de messages « non lus ».
            ['last_read_id' => (int) $this->messages()->max('id')],
        )->refresh());
    }

    public function isModerator(User $user, ?ChatMembership $membership = null): bool
    {
        return $user->isAdmin() || ($this->allows($user) && ($membership ?? $this->membershipOf($user))?->is_moderator && ($membership ?? $this->membershipOf($user))->status === 'active');
    }
}
