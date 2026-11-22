<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminRolePermission extends Model
{
    protected $table = 'tbl_admin_role_permission';
    protected $guarded = array();

    protected $casts = [
        'id'         => 'integer',
        'role_id'    => 'integer',
        'module_key' => 'string',
        'can_view'   => 'integer',
        'can_create' => 'integer',
        'can_edit'   => 'integer',
        'can_delete' => 'integer',
        'can_status' => 'integer',
        'can_sort'   => 'integer',
        'can_approve'=> 'integer',
        'can_export' => 'integer',
    ];

    public function role()
    {
        return $this->belongsTo(AdminRole::class, 'role_id');
    }
}
