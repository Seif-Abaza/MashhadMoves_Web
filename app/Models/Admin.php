<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Admin extends Authenticatable
{
    use HasFactory;

    protected $table = 'tbl_admin';
    protected $guarded = array();

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'id'            => 'integer',
        'role_id'       => 'integer',
        'user_name'     => 'string',
        'email'         => 'string',
        'password'      => 'string',
        'status'        => 'integer',
        'last_login_at' => 'datetime',
    ];

    public function role()
    {
        return $this->belongsTo(AdminRole::class, 'role_id');
    }
}
