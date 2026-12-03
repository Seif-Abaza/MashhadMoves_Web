<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

class MessageAttachment extends Model
{
    use HasFactory;

    protected $table = 'tbl_message_attachment';
    protected $guarded = [];

    protected $casts = [
        'id' => 'integer',
        'message_id' => 'integer',
        'size' => 'integer',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }

    public function downloadUrl(string $portal = 'admin'): string
    {
        $route = in_array($portal, ['admin', 'producer'], true)
            ? "{$portal}.message.attachment.download"
            : 'admin.message.attachment.download';

        return URL::signedRoute($route, ['attachment' => $this->id]);
    }
}
