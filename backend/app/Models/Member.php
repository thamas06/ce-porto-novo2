<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Member extends Model
{
    public const STATUSES = ['active' => 'Actif', 'inactive' => 'Inactif', 'away' => 'En déplacement', 'transferred' => 'Transféré'];

    public const GENDERS = ['male' => 'Homme', 'female' => 'Femme'];

    public const MARITAL = ['single' => 'Célibataire', 'engaged' => 'Fiancé(e)', 'married' => 'Marié(e)', 'widowed' => 'Veuf/Veuve', 'divorced' => 'Divorcé(e)'];

    /** Ce que le membre peut masquer aux autres. */
    public const HIDEABLE = [
        'photo' => 'Photo', 'birth_date' => 'Âge et anniversaire', 'marital_status' => 'Situation matrimoniale', 'profession' => 'Profession',
        'phone' => 'Téléphone', 'email' => 'E-mail', 'address' => 'Adresse / quartier', 'joined_at' => "Date d'adhésion", 'baptized_at' => 'Date de baptême',
    ];

    /** Masqué par défaut : le membre choisit de le montrer, et non l'inverse. */
    public const HIDDEN_BY_DEFAULT = ['marital_status', 'email', 'address', 'baptized_at'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date:Y-m-d', 'joined_at' => 'date:Y-m-d', 'baptized_at' => 'date:Y-m-d',
            'hidden_fields' => 'array', 'birthday_message' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class);
    }

    public function fullName(): string
    {
        return trim("{$this->first_names} {$this->last_name}");
    }

    public function hides(string $field): bool
    {
        return in_array($field, $this->hidden_fields ?? self::HIDDEN_BY_DEFAULT, true);
    }
}
