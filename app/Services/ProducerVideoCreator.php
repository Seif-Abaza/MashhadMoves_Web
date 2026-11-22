<?php

namespace App\Services;

use App\Exceptions\ProducerVideoNotificationFailed;
use App\Models\Common;
use App\Models\Video;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Ssm\VideoPipeline\Ingest\ExternalAssetIngestor;
use Throwable;

/**
 * The single creation path for producer videos, shared by the web form and
 * the token API.
 *
 * Payload keys are the normalized field names used by the web store() method.
 * Media values may be an UploadedFile (raw upload on any configured disk,
 * including local), a plain filename string already written by plupload, or
 * null. Strings are never re-saved or renamed. "vp_asset_id" is written only
 * when present in the payload. When the API supplies "vp_playlist" and
 * "vp_meta" bytes, an optional VideoPipeline asset is ingested after commit.
 */
class ProducerVideoCreator
{
    private const FOLDER_CONTENT = 'content';
    private const PREFIX = 'vid_';

    private Common $common;
    private string $folder;
    /** @var array<int, array{name: string, storage_type: int}> */
    private array $writtenFiles = [];

    public function __construct(?Common $common = null)
    {
        $this->common = $common ?? new Common;
        $this->folder = self::FOLDER_CONTENT;
    }

    public function create(array $payload): Video
    {
        $producer = Producer_Data();
        $storageType = Storage_Type();
        $this->writtenFiles = [];

        try {
            $video = DB::transaction(function () use ($payload, $producer, $storageType) {
                $insert = new Video();
                $insert['type_id'] = $payload['type_id'];
                $insert['video_type'] = $payload['video_type'];
                $insert['channel_id'] = $payload['channel_id'] ?? 0;
                $insert['producer_id'] = $producer['id'];
                $insert['category_id'] = implode(',', $payload['category_id']);
                $insert['language_id'] = implode(',', $payload['language_id']);
                $insert['cast_id'] = isset($payload['cast_id']) ? implode(',', $payload['cast_id']) : "";
                $insert['name'] = $payload['name'];
                $insert['storage_type'] = $storageType;

                // Image
                $insert['thumbnail'] = "";
                $thumbnail = $payload['thumbnail'] ?? null;
                if ($thumbnail instanceof UploadedFile || (is_string($thumbnail) && $thumbnail !== '')) {
                    $insert['thumbnail'] = $this->resolveMedia($thumbnail, $this->folder, self::PREFIX, $storageType);
                } elseif (!empty($payload['thumbnail_tmdb'])) {
                    $insert['thumbnail'] = $this->saveFromUrl($payload['thumbnail_tmdb'], $storageType);
                }
                $insert['landscape'] = "";
                $landscape = $payload['landscape'] ?? null;
                if ($landscape instanceof UploadedFile || (is_string($landscape) && $landscape !== '')) {
                    $insert['landscape'] = $this->resolveMedia($landscape, $this->folder, self::PREFIX, $storageType);
                } elseif (!empty($payload['landscape_tmdb'])) {
                    $insert['landscape'] = $this->saveFromUrl($payload['landscape_tmdb'], $storageType);
                }
                $insert['description'] = $payload['description'] ?? "";

                // Video (320, 480, 720, 1080)
                $insert['video_storage_type'] = $storageType;
                $insert['video_upload_type'] = $payload['video_upload_type'];
                if ($insert['video_upload_type'] == "server_video") {

                    $video_320 = $payload['video_320'] ?? '';
                    $video_480 = $payload['video_480'] ?? '';
                    $video_720 = $payload['video_720'] ?? '';
                    $video_1080 = $payload['video_1080'] ?? '';
                    // Raw uploads are saved on the configured disk, including
                    // local storage (the API's default). Already-saved filename
                    // strings from the web plupload flow still pass through
                    // untouched, byte-for-byte.
                    $insert['video_320'] = $this->resolveMedia($video_320, $this->folder, self::PREFIX, $insert['video_storage_type']);
                    $insert['video_480'] = $video_480 != null ? $this->resolveMedia($video_480, $this->folder, self::PREFIX, $insert['video_storage_type']) : "";
                    $insert['video_720'] = $video_720 != null ? $this->resolveMedia($video_720, $this->folder, self::PREFIX, $insert['video_storage_type']) : "";
                    $insert['video_1080'] = $video_1080 != null ? $this->resolveMedia($video_1080, $this->folder, self::PREFIX, $insert['video_storage_type']) : "";

                    $array = explode('.', $insert['video_320']);
                    $insert['video_extension'] = end($array);
                } else {

                    $insert['video_320'] = $payload['video_url_320'] ?? '';
                    $insert['video_480'] = $payload['video_url_480'] ?? '';
                    $insert['video_720'] = $payload['video_url_720'] ?? '';
                    $insert['video_1080'] = $payload['video_url_1080'] ?? '';

                    $array = explode('.', $payload['video_url_320'] ?? '');
                    $array1 = explode('?', end($array));
                    if (isset($array1) && $array1 != null) {
                        $insert['video_extension'] = isset($array1) ? reset($array1) : "";
                    } else {
                        $insert['video_extension'] = "";
                    }
                }
                $insert['video_duration'] = isset($payload['video_duration']) ? Time_To_Milliseconds($payload['video_duration']) : 0;

                // Trailer
                $insert['trailer_storage_type'] = $storageType;
                $insert['trailer_type'] = $payload['trailer_type'] ?? '';
                if ($insert['trailer_type'] == "server_video") {

                    $trailer = $payload['trailer'] ?? '';
                    $insert['trailer_url'] = $trailer != null ? $this->resolveMedia($trailer, $this->folder, self::PREFIX, $insert['trailer_storage_type']) : "";
                } else {
                    $insert['trailer_url'] = $payload['trailer_url'] ?? '';
                }

                // Subtitle
                $insert['subtitle_storage_type'] = $storageType;
                $insert['subtitle_type'] = $payload['subtitle_type'] ?? '';
                $insert['subtitle_lang_1'] = $payload['subtitle_lang_1'] ?? '';
                $insert['subtitle_lang_2'] = $payload['subtitle_lang_2'] ?? '';
                $insert['subtitle_lang_3'] = $payload['subtitle_lang_3'] ?? '';
                if ($insert['subtitle_type'] == "server_video") {

                    $subtitle_1 = $payload['subtitle_1'] ?? '';
                    $subtitle_2 = $payload['subtitle_2'] ?? '';
                    $subtitle_3 = $payload['subtitle_3'] ?? '';
                    $insert['subtitle_1'] = $subtitle_1 != null ? $this->resolveMedia($subtitle_1, $this->folder, self::PREFIX, $insert['subtitle_storage_type']) : "";
                    $insert['subtitle_2'] = $subtitle_2 != null ? $this->resolveMedia($subtitle_2, $this->folder, self::PREFIX, $insert['subtitle_storage_type']) : "";
                    $insert['subtitle_3'] = $subtitle_3 != null ? $this->resolveMedia($subtitle_3, $this->folder, self::PREFIX, $insert['subtitle_storage_type']) : "";
                } else {
                    $insert['subtitle_1'] = $payload['subtitle_url_1'] ?? '';
                    $insert['subtitle_2'] = $payload['subtitle_url_2'] ?? '';
                    $insert['subtitle_3'] = $payload['subtitle_url_3'] ?? '';
                }

                $insert['release_date'] = $payload['release_date'] ?? "";
                $insert['is_premium'] = $payload['is_premium'];
                $insert['is_title'] = $payload['is_title'];
                $insert['is_download'] = $payload['video_upload_type'] == "server_video" ? $payload['is_download'] : 0;
                $insert['is_comment'] = $payload['is_comment'];
                $insert['is_like'] = $payload['is_like'];
                $insert['is_rent'] = $payload['is_rent'];
                $insert['price'] = $payload['price'] ?? 0;
                $insert['rent_day'] = $payload['rent_day'] ?? 0;
                $insert['avg_rating'] = 0;
                $insert['total_review'] = 0;
                $insert['total_view'] = 0;
                $insert['total_like'] = 0;
                $insert['status'] = 0;
                $insert['approval'] = Video::APPROVAL_PENDING;

                if (array_key_exists('vp_asset_id', $payload)) {
                    $insert['vp_asset_id'] = $payload['vp_asset_id'];
                }

                if (! $insert->save()) {
                    throw new RuntimeException(__('label.error_add_video'));
                }

                return $insert;
            });
        } catch (Throwable $e) {
            $this->deleteWrittenFiles();
            throw $e;
        }

        // Optional VideoPipeline enhancement. Failure must never undo a
        // committed content row: the direct m3u8 playback path still works.
        if (array_key_exists('vp_playlist', $payload) && array_key_exists('vp_meta', $payload)) {
            $this->ingestExternalAsset($video, (string) $payload['vp_playlist'], (string) $payload['vp_meta']);
        }

        // Dispatch only after the transaction commits: a OneSignal failure
        // must never roll back the content row (web behaviour). Carry the exact
        // committed Video on the exception so callers need no id heuristic.
        try {
            $this->dispatchNotifications($video);
        } catch (Throwable $e) {
            throw new ProducerVideoNotificationFailed($video, $e);
        }

        return $video;
    }

    /**
     * Best-effort link between the content row and a playable VP asset.
     *
     * approve() moves an external asset from needs_review to ready; the panel
     * still gates visibility on tbl_video.approval.
     */
    private function ingestExternalAsset(Video $video, string $playlist, string $metaJson): void
    {
        try {
            $result = app(ExternalAssetIngestor::class)->ingest($playlist, $metaJson);
            $asset = $result['asset'];
            $asset->approve();

            $video->vp_asset_id = $asset->id;
            $video->save();
        } catch (Throwable $e) {
            // Keep the in-memory model consistent with the committed row.
            $video->vp_asset_id = null;
            Log::warning('VP ingest failed; keeping the content row without a linked asset.', [
                'video_id' => $video->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * A filename string is already stored by plupload and is returned byte-for-byte;
     * only raw uploads are passed to Common::saveImage().
     */
    private function resolveMedia($value, string $folder, string $prefix, $storageType)
    {
        if ($value instanceof UploadedFile) {
            $filename = $this->common->saveImage($value, $folder, $prefix, $storageType);
            $this->trackFile($filename, $storageType);
            return $filename;
        }
        return $value;
    }

    private function saveFromUrl(string $url, $storageType)
    {
        $filename = $this->common->URLSaveInImage($url, $this->folder, self::PREFIX, $storageType);
        $this->trackFile($filename, $storageType);
        return $filename;
    }

    private function trackFile($filename, $storageType): void
    {
        if (is_string($filename) && $filename !== '') {
            $this->writtenFiles[] = ['name' => $filename, 'storage_type' => $storageType];
        }
    }

    private function deleteWrittenFiles(): void
    {
        foreach ($this->writtenFiles as $file) {
            $this->common->deleteImageToFolder($this->folder, $file['name'], $file['storage_type']);
        }
        $this->writtenFiles = [];
    }

    private function dispatchNotifications(Video $insert): void
    {
        // Send Notification
        $sub_video_type = 0;
        if ($insert->video_type == 1) {
            $check = $this->common->NotificationConfiguration('add_movies');
        } else if ($insert->video_type == 5) {
            $check = $this->common->NotificationConfiguration('add_upcoming_content');
            $sub_video_type = 1;
        } else if ($insert->video_type == 6) {
            $check = $this->common->NotificationConfiguration('add_channel_content');
            $sub_video_type = 1;
        } else if ($insert->video_type == 7) {
            $check = $this->common->NotificationConfiguration('add_kids_content');
            $sub_video_type = 1;
        }

        if (isset($check) && $check['status'] == 1 && $check['send_notification'] == 1) {

            $imageURL = $this->common->getImage($this->folder, $insert->thumbnail, 'normal', $insert->storage_type);
            $noti_array = array(
                'id' => $insert->id,
                'name' => $insert->name,
                'image' => $imageURL,
                'type_id' => $insert->type_id,
                'video_type' => $insert->video_type,
                'sub_video_type' => $sub_video_type,
                'description' => String_Cut($insert->description, 90),
            );
            $this->common->sendNotification($noti_array);
        }
    }
}
