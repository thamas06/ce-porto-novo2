<?php

namespace App\Models;

use App\Models\Concerns\Publishable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Announcement extends Model
{
    use Publishable;

    public const LEVELS = ['normal' => 'Normal', 'important' => 'Important', 'urgent' => 'Urgent'];

    public const TARGETS = ['all' => "Toute l'église", 'leaders' => 'Leaders seulement', 'department' => 'Un département'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_public' => 'boolean', 'published_at' => 'datetime', 'expires_at' => 'datetime', 'notified_at' => 'datetime'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeCurrent(Builder $query): void
    {
        $query->published()->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** Ciblage : un invité ne voit que les annonces publiques. */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        if (! $user?->isActive()) {
            $query->where('is_public', true)->where('target', 'all');

            return;
        }
        if ($user->isAdmin()) {
            return;
        }

        $departments = $user->member ? array_merge($user->member->departments()->pluck('departments.id')->all(), $user->ledDepartmentIds()) : [];
        $query->where(function ($q) use ($user, $departments) {
            $q->where('target', 'all')->orWhere(fn ($d) => $d->where('target', 'department')->whereIn('department_id', $departments));
            if ($user->isLeader()) {
                $q->orWhere('target', 'leaders');
            }
        });
    }
}
