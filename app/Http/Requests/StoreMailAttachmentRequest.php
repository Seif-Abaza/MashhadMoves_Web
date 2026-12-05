<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesFileSignatures;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StoreMailAttachmentRequest extends FormRequest
{
    use ValidatesFileSignatures;

    private const ALLOWED = 'jpg,jpeg,png,webp,mp4,webm,mp3,wav,ogg,pdf,docx,xlsx,zip';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => [
                'file',
                'mimes:'.self::ALLOWED,
                'max:20480',
                function (string $attribute, mixed $value, callable $fail): void {
                    if ($value instanceof UploadedFile && ! $this->hasValidMailSignature($value)) {
                        $fail(__('validation.mimes', [
                            'attribute' => $attribute,
                            'values' => self::ALLOWED,
                        ]));
                    }
                },
            ],
        ];
    }
}
