<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Ssm\VideoPipeline\Exceptions\InvalidExternalManifestException;
use Ssm\VideoPipeline\Ingest\PlaylistValidator;
use Throwable;

/**
 * Validates a studio-built master m3u8 against the VideoPipeline ingest rules.
 *
 * The package validator is the single source of truth for gateway hosts, CIDs,
 * metadata agreement and encryption. The checks here run first as defence in
 * depth so a malformed playlist is never handed to another subsystem.
 */
final class IpfsM3u8Playlist implements DataAwareRule, ValidationRule
{
    public const MAX_BYTES = 1048576;

    private const CID = 'b[a-z2-7]{58,}';

    /** @var array<string, mixed> */
    protected array $data = [];

    /** @param array<string, mixed> $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $label = str_replace('_', ' ', $attribute);

        $playlist = self::textContents($value);
        if ($playlist === '') {
            $fail("The {$label} playlist is empty or could not be read.");

            return;
        }
        if (strlen($playlist) > self::MAX_BYTES) {
            $fail('The '.$label.' playlist must not exceed 1 MB.');

            return;
        }

        $lines = preg_split('/\r\n|\r|\n/', $playlist) ?: [];
        if (trim($lines[0] ?? '') !== '#EXTM3U') {
            $fail('The '.$label.' playlist must start with #EXTM3U.');

            return;
        }

        $hosts = self::allowedHosts();
        if ($hosts === []) {
            $fail('The IPFS gateway is not configured.');

            return;
        }

        $issues = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if (str_starts_with($line, '#EXT-X-KEY:') || str_starts_with($line, '#EXT-X-SESSION-KEY:')) {
                $issues[] = 'encrypted playlists are not accepted';
                continue;
            }
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (! self::isAllowedUri($line, $hosts)) {
                $issues[] = 'every URI must be an HTTPS URL on the configured IPFS gateway (/ipfs/{cid})';
                break;
            }
        }
        if ($issues !== []) {
            $fail('The '.$label.' playlist is invalid: '.implode('; ', array_unique($issues)).'.');

            return;
        }

        // The metadata travels with the playlist; the package validator checks
        // that the two agree (CIDs, renditions, duration, gateway origin).
        $metaJson = self::textContents($this->data['vp_meta'] ?? null);
        try {
            app(PlaylistValidator::class)->validate($playlist, $metaJson, [
                'max_playlist_bytes' => self::MAX_BYTES,
                'gateway_url' => (string) config('videopipeline.ingest_gateway_url'),
                'max_duration' => 3600.0,
            ]);
        } catch (InvalidExternalManifestException $e) {
            $fail('The '.$label.' playlist and vp meta are invalid: '.implode('; ', $e->errors).'.');
        }
    }

    /**
     * Read an uploaded file or a raw string. Shared by both IPFS rules so a
     * caller (including the create controller) can obtain the exact bytes that
     * were validated.
     */
    public static function textContents(mixed $value): string
    {
        if ($value instanceof UploadedFile) {
            try {
                return (string) file_get_contents($value->getRealPath() ?: $value->getPathname());
            } catch (Throwable) {
                return '';
            }
        }

        return is_string($value) ? $value : '';
    }

    /**
     * Both configured hosts must name the same gateway. When only one is set
     * (e.g. in a focused test) that one is authoritative.
     *
     * @return list<string>
     */
    public static function allowedHosts(): array
    {
        $hosts = [];

        $host = config('services.ipfs.gateway_host');
        if (is_string($host) && $host !== '') {
            $hosts[] = strtolower(str_contains($host, '://') ? (string) parse_url($host, PHP_URL_HOST) : $host);
        }

        $fromUrl = parse_url((string) config('videopipeline.ingest_gateway_url'), PHP_URL_HOST);
        if (is_string($fromUrl) && $fromUrl !== '') {
            $hosts[] = strtolower($fromUrl);
        }

        return array_values(array_unique(array_filter($hosts)));
    }

    /** https, exact gateway host, /ipfs/{cid}[/path], no port/userinfo/query/fragment. */
    public static function isAllowedUri(string $uri, array $hosts): bool
    {
        $parts = parse_url($uri);
        if (! is_array($parts)) {
            return false;
        }
        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }
        if (! in_array(strtolower((string) ($parts['host'] ?? '')), $hosts, true)) {
            return false;
        }
        foreach (['port', 'user', 'pass', 'query', 'fragment'] as $forbidden) {
            if (array_key_exists($forbidden, $parts)) {
                return false;
            }
        }

        $path = (string) ($parts['path'] ?? '');
        if (preg_match('#^/ipfs/'.self::CID.'(?:/[A-Za-z0-9._\-/]+)?$#', $path) !== 1) {
            return false;
        }

        return ! str_contains($path, '..');
    }

    public static function cidFromUrl(string $url): ?string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        return preg_match('#^/ipfs/('.self::CID.')$#', $path, $matches) === 1 ? $matches[1] : null;
    }

    public static function isCid(mixed $cid): bool
    {
        return is_string($cid) && preg_match('/^'.self::CID.'$/', $cid) === 1;
    }
}
