<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Conversation extends Model
{
    use HasFactory;

    protected $table = 'tbl_conversation';
    protected $guarded = [];

    protected $casts = [
        'id' => 'integer',
        'admin_id' => 'integer',
        'producer_id' => 'integer',
        'last_message_at' => 'datetime',
        'status' => 'integer',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    public function producer(): BelongsTo
    {
        return $this->belongsTo(Producer::class, 'producer_id');
    }

    public function attachments(): HasManyThrough
    {
        return $this->hasManyThrough(MessageAttachment::class, Message::class, 'conversation_id', 'message_id');
    }

    public function scopeForProducer($query, int $producerId)
    {
        return $query->where('producer_id', $producerId);
    }

    public function scopeForAdmin($query, int $adminId)
    {
        return $query->where('admin_id', $adminId);
    }
}
