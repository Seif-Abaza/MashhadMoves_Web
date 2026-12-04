<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A single film a user is allowed to download because they worked on it.
 */
final class UserCrewFilm extends Model
{
    protected $table = 'tbl_user_crew_film';

    protected $guarded = ['id'];

    protected $casts = [
        'user_id' => 'integer',
        'video_id' => 'integer',
        'video_type' => 'integer',
    ];
}
