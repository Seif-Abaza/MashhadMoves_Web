<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Producer extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;

    public $type_producer = [
        1 => 'Director',
        2 => 'Producer',
        3 => 'Writer',
        4 => 'Actor',
        5 => 'Singer',
        6 => 'Lyricist',
        7 => 'Choreographer',
        8 => 'Composer',
        9 => 'Editor',
        10 => 'Cinematographer',
        11 => 'Art Director',
        12 => 'Costume Designer',
        13 => 'Makeup Artist',
        14 => 'Sound Designer',
        15 => 'Visual Effects Artist',
        16 => 'Stunt Coordinator',
        17 => 'Production Director',
        18 => 'Casting Director',
        19 => 'Lighting Director',
        20 => 'Decor and Accessories Designer',
    ];
    protected $table = 'tbl_producer';
    protected $guarded = array();

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'id'            => 'integer',
        'user_name'     => 'string',
        'full_name'     => 'string',
        'type'          => 'string',
        'email'         => 'string',
        'password'      => 'string',
        'mobile_number' => 'string',
        'storage_type'  => 'integer',
        'image'         => 'string',
        'wallet'        => 'integer',
        'status'        => 'integer',
    ];
}
