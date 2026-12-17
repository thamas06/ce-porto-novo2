<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Compte de connexion. La fiche d'église (nom, photo, date de naissance…) est dans Member. */
#[Fillable(['name', 'email', 'phone', 'password'])]
#[Hidden(['password', 'remember_token', 'notification_prefs'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    public const ROLES = ['super_admin' => 'Super administrateur', 'admin' => 'Administrateur', 'leader' => 'Leader', 'member' => 'Membre'];

    public const NOTIFICATIONS = [
        'verse' => 'Verset du jour', 'announcement' => 'Annonces', 'program' => 'Programmes', 'birthday' => 'Anniversaires',
        'message' => 'Messages des groupes', 'resource' => 'Nouvelles ressources',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed', 'email_verified_at' => 'datetime', 'phone_verified_at' => 'datetime', 'consent_at' => 'datetime',
            'deletion_requested_at' => 'datetime', 'last_login_at' => 'datetime', 'notification_prefs' => 'array',
        ];
    }

    public function member(): HasOne
    {
        return $this->hasOne(Member::class);
    }

    public function tokens(): HasMany
    {
        return $this->hasMany(AccessToken::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isSuper(): bool
    {
        return $this->isActive() && $this->role === 'super_admin';
    }

    public function isAdmin(): bool
    {
        return $this->isActive() && in_array($this->role, ['super_admin', 'admin'], true);
    }

    public function isLeader(): bool
    {
        return $this->isAdmin() || ($this->isActive() && $this->role === 'leader');
    }

    /** Départements dont cette personne est responsable. */
    public function ledDepartmentIds(): array
    {
        return $this->member ? Department::where('leader_id', $this->member->id)->pluck('id')->all() : [];
    }

    public function wants(string $type): bool
    {
        return ($this->notification_prefs[$type] ?? true) !== false;
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', 'active');
    }

    public function scopeLeaders(Builder $query): void
    {
        $query->active()->whereIn('role', ['super_admin', 'admin', 'leader']);
    }
}
