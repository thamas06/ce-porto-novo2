<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),
    'token_days' => (int) env('TOKEN_DAYS', 90),

    // Premier super administrateur, créé à sa première connexion s'il n'en existe aucun.
    'super_admin' => ['email' => env('SUPER_ADMIN_EMAIL'), 'password' => env('SUPER_ADMIN_PASSWORD')],

    // Indicatif ajouté aux numéros saisis sans indicatif.
    'country_code' => env('PHONE_COUNTRY_CODE', '229'),

    'sms' => [
        // « log » : les codes sont écrits dans storage/logs/laravel.log (essais). « twilio » : envoi réel.
        'driver' => env('SMS_DRIVER', 'log'),
        'sid' => env('TWILIO_SID'), 'token' => env('TWILIO_TOKEN'), 'from' => env('TWILIO_FROM'),
    ],

    'push' => ['enabled' => (bool) env('PUSH_ENABLED', true), 'access_token' => env('EXPO_ACCESS_TOKEN')],

    'backup' => ['path' => env('BACKUP_PATH', storage_path('app/backups')), 'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14)],
];
