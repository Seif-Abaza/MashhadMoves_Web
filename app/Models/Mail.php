<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Mail extends Model
{
    protected $table = 'mails';
    protected $guarded = [];

    protected $casts = [
        'id' => 'integer',
        'thread_id' => 'integer',
        'sender_id' => 'integer',
        'read_receipt_requested' => 'boolean',
    ];

    public function thread(): BelongsTo
    {
        return $this->belongsTo(MailThread::class, 'thread_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(MailRecipient::class, 'mail_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MailAttachment::class, 'mail_id');
    }

    public function states(): HasMany
    {
        return $this->hasMany(MailUserState::class, 'mail_id');
    }

    public function sender(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'sender_type', 'sender_id');
    }
}
