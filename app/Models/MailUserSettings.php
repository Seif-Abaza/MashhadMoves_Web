<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MailUserSettings extends Model
{
    protected $table = 'mail_user_settings';
    protected $guarded = [];

    protected $casts = [
        'id' => 'integer',
        'user_id' => 'integer',
        'muted' => 'boolean',
    ];
}
