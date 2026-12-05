<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MailUserState extends Model
{
    protected $table = 'mail_user_states';
    protected $guarded = [];

    protected $casts = [
        'id' => 'integer',
        'user_id' => 'integer',
        'mail_id' => 'integer',
        'folder' => 'string',
        'unread' => 'boolean',
        'starred' => 'boolean',
        'important' => 'boolean',
        'snoozed_until' => 'datetime',
        'trashed_at' => 'datetime',
    ];

    public function mail(): BelongsTo
    {
        return $this->belongsTo(Mail::class, 'mail_id');
    }

    public function user(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'user_type', 'user_id');
    }
}
