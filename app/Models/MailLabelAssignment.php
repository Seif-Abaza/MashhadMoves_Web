<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MailLabelAssignment extends Model
{
    protected $table = 'mail_label_assignments';
    protected $guarded = [];

    protected $casts = [
        'id' => 'integer',
        'label_id' => 'integer',
        'mail_id' => 'integer',
    ];

    public function label(): BelongsTo
    {
        return $this->belongsTo(MailLabel::class, 'label_id');
    }

    public function mail(): BelongsTo
    {
        return $this->belongsTo(Mail::class, 'mail_id');
    }
}
