<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PairingChallenge extends Model
{
    public const STATUS_PENDING = 0;
    public const STATUS_APPROVED = 1;
    public const STATUS_REJECTED = 2;
    public const STATUS_EXPIRED = 3;
    public const STATUS_CONSUMED = 4;

    protected $table = 'tbl_pairing_challenge';

    protected $guarded = [];

    protected $casts = [
        'id' => 'integer',
        'user_id' => 'integer',
        'status' => 'integer',
        'attempts' => 'integer',
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];

    /** Never expose the challenge or code hashes to clients. */
    protected $hidden = ['challenge_hash', 'code_hash', 'approved_by_ip'];

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
