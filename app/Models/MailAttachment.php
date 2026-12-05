<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MailAttachment extends Model
{
    protected $table = 'mail_attachments';
    protected $guarded = [];

    protected $casts = [
        'id' => 'integer',
        'mail_id' => 'integer',
        'size' => 'integer',
        'owner_id' => 'integer',
    ];

    public function mail(): BelongsTo
    {
        return $this->belongsTo(Mail::class, 'mail_id');
    }

    public function owner(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'owner_type', 'owner_id');
    }
}
