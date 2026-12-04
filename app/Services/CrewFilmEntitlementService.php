<?php

namespace App\Services;

use App\Models\Cast;
use App\Models\Producer;
use App\Models\TVShow;
use App\Models\User;
use App\Models\UserCrewFilm;
use App\Models\Video;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the per-user download entitlement list in sync with production crew
 * records. A producer is also a cast member (see ProducerCastSyncService), so
 * films they uploaded or that list their cast id are films they worked on.
 *
 * The linked app user is found by the producer's email (or mobile number).
 * Without a matching registered user there is nothing to grant.
 */
final class CrewFilmEntitlementService
{
    public function syncForProducer(Producer $producer, Cast $cast): void
    {
        $user = User::where('email', $producer->email)->first();
        if ($user === null && ! empty($producer->mobile_number)) {
            $user = User::where('mobile_number', $producer->mobile_number)->first();
        }
        if ($user === null) {
            return;
        }

        DB::transaction(function () use ($user, $producer, $cast): void {
            UserCrewFilm::where('user_id', $user->id)->delete();

            $films = [];
            foreach ([Video::class, TVShow::class] as $modelClass) {
                $modelClass::query()
                    ->select('id', 'video_type')
                    ->where('producer_id', $producer->id)
                    ->orWhereRaw('FIND_IN_SET(?, cast_id)', [$cast->id])
                    ->get()
                    ->each(function ($film) use (&$films, $user): void {
                        $key = (int) $film->video_type . ':' . (int) $film->id;
                        $films[$key] = [
                            'user_id' => (int) $user->id,
                            'video_id' => (int) $film->id,
                            'video_type' => (int) $film->video_type,
                        ];
                    });
            }

            foreach ($films as $film) {
                UserCrewFilm::create($film);
            }
        });
    }
}
