<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MailThread extends Model
{
    protected $table = 'mail_threads';
    protected $guarded = [];

    protected $casts = [
        'id' => 'integer',
        'created_by_id' => 'integer',
        'last_message_at' => 'datetime',
        'message_count' => 'integer',
    ];

    public function mails(): HasMany
    {
        return $this->hasMany(Mail::class, 'thread_id');
    }

    public function lastMail(): HasOne
    {
        return $this->hasOne(Mail::class, 'thread_id')->latestOfMany();
    }

    public function recipients(): HasManyThrough
    {
        return $this->hasManyThrough(
            MailRecipient::class,
            Mail::class,
            'thread_id',
            'mail_id',
            'id',
            'id'
        );
    }

    public function attachments(): HasManyThrough
    {
        return $this->hasManyThrough(
            MailAttachment::class,
            Mail::class,
            'thread_id',
            'mail_id',
            'id',
            'id'
        );
    }

    public function createdBy(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'created_by_type', 'created_by_id');
    }
}
