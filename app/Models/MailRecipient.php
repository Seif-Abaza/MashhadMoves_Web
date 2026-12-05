<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MailRecipient extends Model
{
    protected $table = 'mail_recipients';
    protected $guarded = [];

    protected $casts = [
        'id' => 'integer',
        'mail_id' => 'integer',
        'recipient_id' => 'integer',
        'read_at' => 'datetime',
    ];

    public function mail(): BelongsTo
    {
        return $this->belongsTo(Mail::class, 'mail_id');
    }

    public function recipient(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'recipient_type', 'recipient_id');
    }
}
