<?php

namespace App\Rules;

use Closure;
use finfo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Strict SRT/VTT upload check: content decides the format, the client's
 * extension must agree with it, and neither binary data nor oversized files
 * are accepted.
 */
final class SubtitleFile implements ValidationRule
{
    public const MAX_BYTES = 2097152;

    private const MIME_TYPES = [
        'text/plain', 'text/x-srt', 'text/x-vtt', 'text/vtt',
        'text/webvtt', 'application/x-subrip',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $label = str_replace('_', ' ', $attribute);

        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('The '.$label.' must be a valid uploaded file.');

            return;
        }
        if ($value->getSize() > self::MAX_BYTES) {
            $fail('The '.$label.' must not exceed 2 MB.');

            return;
        }

        $content = IpfsM3u8Playlist::textContents($value);
        if ($content === '') {
            $fail('The '.$label.' is empty or could not be read.');

            return;
        }
        if (! mb_check_encoding($content, 'UTF-8')) {
            $fail('The '.$label.' must be UTF-8 encoded text.');

            return;
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($content);
        if (! is_string($mime) || ! in_array($mime, self::MIME_TYPES, true)) {
            $fail('The '.$label.' must be a plain-text SRT or VTT file.');

            return;
        }

        $format = self::detectFormat($content);
        if ($format === null) {
            $fail('The '.$label.' is not a parseable SRT or VTT file.');

            return;
        }

        $extension = strtolower($value->getClientOriginalExtension());
        if ($extension !== $format) {
            $fail('The '.$label.' extension must match its content (detected '.$format.').');
        }
    }

    /** Detect SRT/VTT from bytes only; a non-empty cue with text is required. */
    private static function detectFormat(string $content): ?string
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $isVtt = preg_match('/^\s*WEBVTT\b/', $content) === 1;

        foreach ($lines as $index => $line) {
            if (! self::isTimingLine(trim($line), $isVtt)) {
                continue;
            }
            for ($next = $index + 1; $next < count($lines); $next++) {
                if (trim($lines[$next]) !== '') {
                    return $isVtt ? 'vtt' : 'srt';
                }
            }
        }

        return null;
    }

    private static function isTimingLine(string $line, bool $isVtt): bool
    {
        // VTT allows MM:SS.mmm and HH:MM:SS.mmm; SRT is HH:MM:SS,mmm only.
        $time = $isVtt ? '\d{1,2}:\d{2}(?::\d{2})?[.,]\d{3}' : '\d{2}:\d{2}:\d{2},\d{3}';

        return preg_match('/^'.$time.'\s*-->\s*'.$time.'(?:\s|$)/', $line) === 1;
    }
}
