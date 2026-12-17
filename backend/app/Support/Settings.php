<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Settings
{
    public const DEFAULTS = [
        'church_name' => 'CE Porto-Novo', 'welcome' => 'Bienvenue dans la famille', 'address' => '', 'phone' => '', 'email' => '',
        'verse_time' => '06:00', 'birthday_time' => '07:00', 'birthday_message' => "Joyeux anniversaire {prenom} ! Toute l'église prie pour vous et vous souhaite une année bénie.",
        'primary_color' => '#1e3a8a', 'logo' => '',
        'privacy_text' => "Vos informations (nom, contact, date de naissance, appartenance à l'église, photo) servent uniquement à la vie de l'église. Vous choisissez ce que les autres membres voient. Vous pouvez à tout moment les modifier ou demander leur suppression depuis votre profil.",
    ];

    public static function all(): array
    {
        return Cache::rememberForever('settings', fn () => array_merge(self::DEFAULTS, DB::table('settings')->pluck('value', 'key')->map(fn ($v) => (string) $v)->all()));
    }

    public static function get(string $key): string
    {
        return self::all()[$key] ?? '';
    }

    public static function set(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => (string) $value]);
        }
        Cache::forget('settings');
    }
}
