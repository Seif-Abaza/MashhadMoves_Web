<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationDelivery extends Model
{
    public const STATUS_PENDING = 0;
    public const STATUS_SENT = 1;
    public const STATUS_FAILED = 2;

    protected $table = 'tbl_notification_delivery';

    protected $guarded = [];

    protected $casts = [
        'id' => 'integer',
        'notification_id' => 'integer',
        'user_id' => 'integer',
        'status' => 'integer',
    ];
}
