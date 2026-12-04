<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StoreMessageRequest extends FormRequest
{
    private const SIGNATURES = [
        'png' => "\x89PNG\r\n\x1a\n",
        'jpg' => "\xFF\xD8\xFF",
        'jpeg' => "\xFF\xD8\xFF",
        'webp' => 'WEBP',
        'mp4' => 'ftyp',
        'webm' => "\x1A\x45\xDF\xA3",
        'mp3' => 'ID3',
        'wav' => 'WAVE',
        'ogg' => 'OggS',
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'body' => 'required_without:files|string|max:5000',
            'files' => 'nullable|array|max:10',
            'files.*' => [
                'file',
                'mimes:jpg,jpeg,png,webp,mp4,webm,mp3,wav,ogg',
                'max:20480',
                function (string $attribute, mixed $value, callable $fail): void {
                    if ($value instanceof UploadedFile && ! $this->hasValidSignature($value)) {
                        $fail(__('validation.mimes', ['attribute' => $attribute, 'values' => 'jpg,png,webp,mp4,webm,mp3,wav,ogg']));
                    }
                },
            ],
        ];
    }

    private function hasValidSignature(UploadedFile $file): bool
    {
        $handle = fopen($file->getRealPath(), 'rb');
        if ($handle === false) {
            return false;
        }
        $header = (string) fread($handle, 16);
        fclose($handle);

        $extension = strtolower($file->getClientOriginalExtension());
        $signature = self::SIGNATURES[$extension] ?? null;
        if ($signature === null) {
            return false;
        }

        if (in_array($extension, ['webp', 'wav', 'mp4'], true)) {
            return str_contains($header, $signature);
        }

        return str_starts_with($header, $signature)
            || ($extension === 'mp3' && (str_starts_with($header, "\xFF\xFB") || str_starts_with($header, "\xFF\xF3")));
    }
}
