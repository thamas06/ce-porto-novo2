<?php

namespace App\Support;

use App\Models\AuditLog;

class Audit
{
    public static function log(string $action, ?string $subject = null, ?array $details = null): void
    {
        $user = auth()->user();
        AuditLog::create([
            'user_id' => $user?->id, 'user_name' => $user?->name ?? 'Système', 'action' => $action,
            'subject' => $subject ? mb_substr($subject, 0, 250) : null, 'details' => $details, 'ip' => request()->ip(),
        ]);
    }
}
