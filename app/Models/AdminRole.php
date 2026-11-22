<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminRole extends Model
{
    protected $table = 'tbl_admin_role';
    protected $guarded = array();

    protected $casts = [
        'id'             => 'integer',
        'name'           => 'string',
        'description'    => 'string',
        'is_system_role' => 'integer',
        'status'         => 'integer',
    ];

    public function permissions()
    {
        return $this->hasMany(AdminRolePermission::class, 'role_id');
    }

    public function admins()
    {
        return $this->hasMany(Admin::class, 'role_id');
    }
}
