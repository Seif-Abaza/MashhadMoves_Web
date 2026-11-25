<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    use HasFactory;

    protected $table = 'tbl_notification';
    protected $guarded = array();

    protected $casts = [
        'id'           => 'integer',
        'title'        => 'string',
        'message'      => 'string',
        'type'         => 'string',
        'storage_type' => 'integer',
        'image'        => 'string',
        'status'       => 'integer',
        'producer_id'  => 'integer',
        'is_read'      => 'integer',
    ];

    public function scopeForAppUsers($query)
    {
        return $query->where('producer_id', 0);
    }

    public function scopeForProducer($query, int $producerId)
    {
        return $query->where('producer_id', $producerId);
    }
}
