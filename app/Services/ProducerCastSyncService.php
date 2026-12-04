<?php

namespace App\Services;

use App\Models\Cast;
use App\Models\Producer;
use Illuminate\Support\Facades\DB;

/**
 * Keeps a Cast record for every Producer in sync.
 *
 * A producer is a cast member with a declared type. Syncing on create/update
 * means the existing API endpoints (producer/casts, cast_detail, content
 * cast lists) return producers with the correct cast type without extra
 * client-side logic.
 */
final class ProducerCastSyncService
{
    public function sync(Producer $producer): Cast
    {
        return DB::transaction(function () use ($producer) {
            $cast = Cast::whereRaw('LOWER(name) = ?', [mb_strtolower($producer->full_name)])
                ->lockForUpdate()
                ->first();

            $attributes = [
                'name'         => $producer->full_name,
                'type'         => $producer->type,
                'image'        => $producer->image ?? '',
                'storage_type' => (int) $producer->storage_type,
                'personal_info'=> '',
                'status'       => (int) $producer->status,
            ];

            if ($cast) {
                $cast->forceFill($attributes)->save();
                return $cast->refresh();
            }

            return Cast::create($attributes);
        });
    }
}
