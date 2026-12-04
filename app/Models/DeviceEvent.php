<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceEvent extends Model
{
    protected $table = 'tbl_device_event';

    protected $guarded = [];

    protected $casts = [
        'id' => 'integer',
        'user_id' => 'integer',
        'context' => 'array',
    ];

    public const LINKED = 'device_linked';
    public const REVOKED = 'device_revoked';
    public const PAIRED = 'tv_paired';
    public const PAIRING_APPROVED = 'pairing_approved';
    public const PAIRING_REJECTED = 'pairing_rejected';
    public const LOGIN = 'new_login';
    public const PASSWORD_CHANGED = 'password_changed';
    public const EMAIL_CHANGED = 'email_changed';
    public const PHONE_CHANGED = 'phone_changed';
    public const GLOBAL_LOGOUT = 'all_devices_logout';
    public const KEY_ROTATED = 'key_rotated';
}
