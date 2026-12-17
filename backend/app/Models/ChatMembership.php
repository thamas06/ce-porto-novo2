<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatMembership extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_moderator' => 'boolean',
            'is_muted' => 'boolean',
            'suspended_until' => 'datetime',
            'rules_accepted_at' => 'datetime',
            'last_read_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ChatGroup::class, 'chat_group_id');
    }
}
