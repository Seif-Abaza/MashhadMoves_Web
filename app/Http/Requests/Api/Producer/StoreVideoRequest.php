<?php

namespace App\Http\Requests\Api\Producer;

use App\Models\Type;
use App\Rules\IpfsM3u8Playlist;
use App\Rules\SubtitleFile;
use App\Rules\VpMeta;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Strict validation for the studio's multipart create request.
 *
 * Full-size errors are always returned as {"status":...,"errors":[...]};
 * oversize uploads use 413, every other validation failure uses 422.
 */
class StoreVideoRequest extends FormRequest
{
    public const MAX_IMAGE_BYTES = 5242880;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $active = fn (string $table) => Rule::exists($table, 'id')
            ->where(fn ($query) => $query->where('status', 1));

        $flags = ['required', 'integer', Rule::in([0, 1])];

        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],

            // Reference IDs must exist and be active; never trust client data.
            'type_id' => ['required', 'integer', $active('tbl_type')],
            'video_type' => ['required', 'integer', function ($attribute, $value, $fail): void {
                $typeId = $this->input('type_id');
                if ($typeId === null) {
                    return; // type_id reports its own problem.
                }
                $type = Type::where('id', $typeId)->where('status', 1)->first();
                if ($type !== null && (int) $type->type !== (int) $value) {
                    $fail('The video type must match the selected type.');
                }
            }],
            'channel_id' => [
                Rule::requiredIf($this->requiresChannel()),
                'nullable',
                'integer',
                $active('tbl_channel'),
            ],
            'category_id' => ['required', 'array', 'min:1'],
            'category_id.*' => ['integer', 'distinct', $active('tbl_category')],
            'language_id' => ['required', 'array', 'min:1'],
            'language_id.*' => ['integer', 'distinct', $active('tbl_language')],
            'cast_id' => ['nullable', 'array'],
            'cast_id.*' => ['integer', 'distinct', $active('tbl_cast')],

            // Only the server-upload path is exposed by the API.
            'video_upload_type' => ['required', 'string', Rule::in(['server_video'])],
            'trailer_type' => ['required', 'string', Rule::in(['server_video'])],
            'subtitle_type' => ['required', 'string', Rule::in(['server_video'])],

            'video_320' => ['required', 'file', new IpfsM3u8Playlist],
            'vp_meta' => ['required', new VpMeta],
            'video_duration' => ['required', 'string', 'regex:/^\d{2}:[0-5]\d:[0-5]\d$/'],

            'subtitle_lang_1' => ['nullable', 'string', 'max:50'],
            'subtitle_lang_2' => ['nullable', 'string', 'max:50'],
            'subtitle_lang_3' => ['nullable', 'string', 'max:50'],
            'subtitle_1' => ['nullable', 'file', new SubtitleFile],
            'subtitle_2' => ['nullable', 'file', new SubtitleFile],
            'subtitle_3' => ['nullable', 'file', new SubtitleFile],

            'thumbnail' => ['nullable', 'file', $this->imageMimeRule(), 'max:5120'],
            'landscape' => ['nullable', 'file', $this->imageMimeRule(), 'max:5120'],
            'description' => ['nullable', 'string', 'max:5000'],
            'release_date' => ['nullable', 'date_format:Y-m-d'],

            'is_premium' => $flags,
            'is_title' => $flags,
            'is_download' => $flags,
            'is_comment' => $flags,
            'is_like' => $flags,
            'is_rent' => $flags,
            // 0 means "not set" — accepted for both regular and rental content.
            'price' => [Rule::requiredIf($this->isRental()), 'nullable', 'numeric', 'min:0'],
            'rent_day' => [Rule::requiredIf($this->isRental()), 'nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * Free-text subtitle languages: unique case-insensitively, one file each.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $languages = [];
            foreach ([1, 2, 3] as $number) {
                $raw = $this->input("subtitle_lang_{$number}", '');
                // The 'string' rule reports non-string input as a 422; casting
                // an array here would throw "Array to string conversion" (500).
                $language = is_string($raw) ? trim($raw) : '';
                if ($language === '') {
                    continue;
                }
                $key = mb_strtolower($language);
                if (array_key_exists($key, $languages)) {
                    $validator->errors()->add(
                        "subtitle_lang_{$number}",
                        'The subtitle languages must be unique (case-insensitive).',
                    );
                }
                $languages[$key] = $number;
            }

            foreach ([1, 2, 3] as $number) {
                $hasLanguage = $this->filled("subtitle_lang_{$number}");
                $hasFile = $this->file("subtitle_{$number}") instanceof UploadedFile;
                if ($hasLanguage && ! $hasFile) {
                    $validator->errors()->add(
                        "subtitle_{$number}",
                        "The subtitle {$number} file is required for its language.",
                    );
                }
                if ($hasFile && ! $hasLanguage) {
                    $validator->errors()->add(
                        "subtitle_lang_{$number}",
                        "The subtitle language {$number} is required for its file.",
                    );
                }
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'type_id' => 'type',
            'video_type' => 'video type',
            'channel_id' => 'channel',
            'category_id' => 'category',
            'category_id.*' => 'category',
            'language_id' => 'language',
            'language_id.*' => 'language',
            'cast_id' => 'cast',
            'cast_id.*' => 'cast',
            'video_320' => 'playlist',
            'vp_meta' => 'vp meta',
            'video_duration' => 'video duration',
            'rent_day' => 'rent day',
            'release_date' => 'release date',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $status = $this->hasOversizeUpload() ? 413 : 422;

        throw new ValidationException($validator, response()->json([
            'status' => $status,
            'errors' => $validator->errors()->all(),
        ], $status));
    }

    /**
     * Inspect the bytes, not the client-supplied filename/MIME header: Laravel
     * fake uploads (and clients) can claim any MIME type for any content.
     */
    private function imageMimeRule(): \Closure
    {
        return function ($attribute, $value, $fail): void {
            if (! $value instanceof UploadedFile) {
                return;
            }
            $path = $value->getRealPath() ?: $value->getPathname();
            $mime = is_file($path) ? (new \finfo(FILEINFO_MIME_TYPE))->file($path) : false;
            if (! is_string($mime) || ! in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
                $fail('The '.$attribute.' must be a PNG, JPEG or WebP image.');
            }
        };
    }

    private function requiresChannel(): bool
    {
        if ((int) $this->input('video_type') === 6) {
            return true;
        }

        $typeId = $this->input('type_id');

        return $typeId !== null && (int) (Type::where('id', $typeId)->value('type') ?? 0) === 6;
    }

    private function isRental(): bool
    {
        return (int) $this->input('is_rent') === 1;
    }

    /** Byte-exact limits, independent of the individual rule messages. */
    private function hasOversizeUpload(): bool
    {
        $limits = [
            'video_320' => IpfsM3u8Playlist::MAX_BYTES,
            'vp_meta' => VpMeta::MAX_BYTES,
            'subtitle_1' => SubtitleFile::MAX_BYTES,
            'subtitle_2' => SubtitleFile::MAX_BYTES,
            'subtitle_3' => SubtitleFile::MAX_BYTES,
            'thumbnail' => self::MAX_IMAGE_BYTES,
            'landscape' => self::MAX_IMAGE_BYTES,
        ];

        foreach ($limits as $field => $limit) {
            $value = $this->file($field) ?? $this->input($field);
            if ($value instanceof UploadedFile && $value->getSize() > $limit) {
                return true;
            }
            if (is_string($value) && strlen($value) > $limit) {
                return true;
            }
        }

        return false;
    }
}
