<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MailLabel extends Model
{
    protected $table = 'mail_labels';
    protected $guarded = [];

    protected $casts = [
        'id' => 'integer',
        'user_id' => 'integer',
        'sort_order' => 'integer',
    ];

    public function user(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'user_type', 'user_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(MailLabelAssignment::class, 'label_id');
    }
}
