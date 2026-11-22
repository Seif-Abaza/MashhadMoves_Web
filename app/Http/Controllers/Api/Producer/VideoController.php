<?php

namespace App\Http\Controllers\Api\Producer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Producer\StoreVideoRequest;
use App\Models\Video;
use App\Rules\IpfsM3u8Playlist;
use App\Services\ProducerVideoCreator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Studio create endpoint.
 *
 * Validation lives in StoreVideoRequest (flat 422/413 errors); persistence
 * lives in the shared ProducerVideoCreator. This controller only normalizes
 * the payload, caches successful responses for idempotent retries, and renders
 * the API envelope.
 *
 * Playback: browser playback of IPFS-hosted segments requires the ADR-008
 * nginx CORS change on the gateway (docs/decisions/ADR-008-ipfs-gateway-cors.md).
 * That is a deployment prerequisite and is deliberately not changed here.
 */
class VideoController extends Controller
{
    public function store(StoreVideoRequest $request, ProducerVideoCreator $creator): JsonResponse
    {
        // Ownership always comes from the token; never from request input.
        $producerId = (int) $request->user()->id;

        $idempotencyHeader = $request->header('Idempotency-Key');
        $cacheKey = null;
        if (is_string($idempotencyHeader) && trim($idempotencyHeader) !== '') {
            $key = trim($idempotencyHeader);
            $cacheKey = 'producer-create:'.$producerId.':'.$key;
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && isset($cached['status'], $cached['body'])) {
                return response()->json($cached['body'], (int) $cached['status']);
            }
        }

        // Used to tell a post-commit notification failure apart from a create
        // that never committed (the service intentionally does not catch it).
        $highestIdBefore = (int) (Video::max('id') ?? 0);

        try {
            $video = $creator->create($this->payload($request));
        } catch (Throwable $e) {
            $created = Video::where('producer_id', $producerId)
                ->where('id', '>', $highestIdBefore)
                ->latest('id')
                ->first();

            if ($created === null) {
                report($e);

                return response()->json([
                    'status' => 500,
                    'errors' => [__('label.error_add_video')],
                ], 500);
            }

            // OneSignal failed after the transaction committed: keep the row
            // and answer exactly as we would have without the notification.
            $video = $created;
        }

        $data = [
            'id' => (int) $video->id,
            'approval' => 'pending',
        ];
        // tbl_video.approval is the authoritative visibility gate: a linked
        // VP asset is only exposed once the movie itself is Approved.
        if ((int) $video->approval === Video::APPROVAL_APPROVED && $video->vp_asset_id !== null) {
            $data['vp_asset_id'] = (int) $video->vp_asset_id;
        }

        $response = response()->json([
            'status' => 201,
            'success' => __('label.success_add_video'),
            'data' => $data,
        ], 201);

        if ($cacheKey !== null) {
            Cache::put($cacheKey, [
                'status' => 201,
                'body' => $response->getData(true),
            ], now()->addMinutes((int) config('producer_api.idempotency_ttl_minutes', 1440)));
        }

        return $response;
    }

    /**
     * FormRequest-validated fields mapped to the web store() field names the
     * shared creator expects. Uploaded files stay as UploadedFiles so the
     * service can save them on the configured storage disk.
     *
     * @return array<string, mixed>
     */
    private function payload(StoreVideoRequest $request): array
    {
        $data = $request->validated();

        return [
            'type_id' => $data['type_id'],
            'video_type' => $data['video_type'],
            'channel_id' => $data['channel_id'] ?? 0,
            'category_id' => $data['category_id'],
            'language_id' => $data['language_id'],
            'cast_id' => $data['cast_id'] ?? [],
            'name' => $data['name'],
            'thumbnail' => $request->file('thumbnail'),
            'landscape' => $request->file('landscape'),
            'description' => $data['description'] ?? '',
            'video_upload_type' => $data['video_upload_type'],
            'video_320' => $request->file('video_320') ?? $data['video_320'],
            // Capture the validated playlist bytes before the shared service
            // moves the upload into storage (the path is stale afterwards).
            'vp_playlist' => IpfsM3u8Playlist::textContents($request->file('video_320') ?? ($data['video_320'] ?? null)),
            'video_duration' => $data['video_duration'],
            'trailer_type' => $data['trailer_type'],
            'subtitle_type' => $data['subtitle_type'],
            'subtitle_lang_1' => $data['subtitle_lang_1'] ?? '',
            'subtitle_lang_2' => $data['subtitle_lang_2'] ?? '',
            'subtitle_lang_3' => $data['subtitle_lang_3'] ?? '',
            'subtitle_1' => $request->file('subtitle_1') ?? '',
            'subtitle_2' => $request->file('subtitle_2') ?? '',
            'subtitle_3' => $request->file('subtitle_3') ?? '',
            'release_date' => $data['release_date'] ?? '',
            'is_premium' => $data['is_premium'],
            'is_title' => $data['is_title'],
            'is_download' => $data['is_download'],
            'is_comment' => $data['is_comment'],
            'is_like' => $data['is_like'],
            'is_rent' => $data['is_rent'],
            'price' => $data['price'] ?? 0,
            'rent_day' => $data['rent_day'] ?? 0,
            // vp_meta may be an uploaded file or a raw JSON string; the
            // service (and the later ingest task) consumes bytes as a string.
            'vp_meta' => IpfsM3u8Playlist::textContents($request->file('vp_meta') ?? ($data['vp_meta'] ?? null)),
        ];
    }
}
