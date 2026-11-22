<?php

namespace App\Http\Controllers\Api\Producer;

use App\Exceptions\ProducerVideoNotificationFailed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Producer\StoreVideoRequest;
use App\Models\Video;
use App\Rules\IpfsM3u8Playlist;
use App\Services\ProducerVideoCreator;
use Illuminate\Contracts\Cache\LockTimeoutException;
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

        $header = $request->header('Idempotency-Key');
        $key = is_string($header) ? trim($header) : '';

        if ($key === '') {
            return $this->createAndRespond($request, $creator, null);
        }

        $cacheKey = 'producer-create:'.$producerId.':'.$key;
        $lockKey = 'producer-create-lock:'.$producerId.':'.$key;
        $wait = max(1, (int) config('producer_api.idempotency_lock_wait_seconds', 10));

        // Serialise check -> create -> cache-put for a key. Two concurrent
        // requests with the same key must never both reach the creator.
        try {
            $response = Cache::lock($lockKey, 10)->block(
                $wait,
                function () use ($request, $creator, $cacheKey): JsonResponse {
                    $cached = Cache::get($cacheKey);
                    if ($this->isCachedResponse($cached)) {
                        return response()->json($cached['body'], (int) $cached['status']);
                    }

                    return $this->createAndRespond($request, $creator, $cacheKey);
                },
            );
        } catch (LockTimeoutException $e) {
            // The winner still holds the claim; handled below without creating.
            $response = null;
        }

        if ($response instanceof JsonResponse) {
            return $response;
        }

        // The claim is still held and no response was cached for it. Re-read
        // once more, then refuse rather than risk a duplicate create.
        $cached = Cache::get($cacheKey);
        if ($this->isCachedResponse($cached)) {
            return response()->json($cached['body'], (int) $cached['status']);
        }

        return response()->json([
            'status' => 409,
            'errors' => [__('label.error_add_video')],
        ], 409);
    }

    /** @param mixed $cached */
    private function isCachedResponse($cached): bool
    {
        return is_array($cached)
            && isset($cached['status'], $cached['body'])
            && is_array($cached['body']);
    }

    private function createAndRespond(
        StoreVideoRequest $request,
        ProducerVideoCreator $creator,
        ?string $cacheKey,
    ): JsonResponse {
        try {
            $video = $creator->create($this->payload($request));
        } catch (ProducerVideoNotificationFailed $e) {
            // OneSignal failed after the transaction committed: keep the row
            // and answer with the exact Video the service handed us.
            $video = $e->video;
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'status' => 500,
                'errors' => [__('label.error_add_video')],
            ], 500);
        }

        $data = [
            'id' => (int) $video->id,
            'approval' => $this->approvalLabel($video),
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

    private function approvalLabel(Video $video): string
    {
        return match ((int) $video->approval) {
            Video::APPROVAL_APPROVED => 'approved',
            Video::APPROVAL_REJECTED => 'rejected',
            default => 'pending',
        };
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
