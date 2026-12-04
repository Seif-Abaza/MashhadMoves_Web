<?php

namespace App\Http\Controllers\Producer;

use App\Http\Controllers\Controller;
use App\Models\Producer;
use App\Models\Review;
use App\Models\Type;
use App\Models\Video;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ReviewController extends Controller
{
    /** Reviews left by app users on one of the producer's videos. */
    public function index(Request $request, int $videoId, int $typeId): View
    {
        $producer = Producer_Data();
        abort_unless($producer instanceof Producer, 403);

        $video = Video::where('id', $videoId)
            ->where('producer_id', $producer->id)
            ->firstOrFail();
        $type = Type::findOrFail($typeId);

        $reviews = Review::with('user:id,full_name,image,storage_type')
            ->where('video_id', $video->id)
            ->where(function ($query): void {
                $query->where('video_type', 1)
                    ->orWhere(function ($nested): void {
                        $nested->whereIn('video_type', [6, 7])
                            ->where('sub_video_type', 1);
                    });
            })
            ->latest()
            ->get()
            ->map(function (Review $review): Review {
                // Keep the view free of queries: expose a resolved user label.
                $review->setAttribute('user_label', $review->user?->full_name ?: '-');
                $review->setAttribute(
                    'review_excerpt',
                    Str::limit((string) $review->review_text, 120),
                );
                $review->setAttribute(
                    'date_label',
                    $review->created_at?->format('d M Y') ?? '-',
                );
                return $review;
            });

        return view('producer.review.index', [
            'reviews' => $reviews,
            'video' => $video,
            'type' => $type,
            'type_id' => $typeId,
        ]);
    }
}
