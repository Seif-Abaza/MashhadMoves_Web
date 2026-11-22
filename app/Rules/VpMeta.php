<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates the studio's vp_meta JSON against the VideoPipeline external
 * ingest metadata schema. Structural checks happen here; the playlist rule
 * additionally asks PlaylistValidator to confirm that the two agree.
 */
final class VpMeta implements ValidationRule
{
    public const MAX_BYTES = 524288;

    private const REQUIRED_KEYS = [
        'title', 'duration', 'has_audio', 'gateway', 'master_cid', 'renditions', 'cid_map',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $label = str_replace('_', ' ', $attribute);

        $json = IpfsM3u8Playlist::textContents($value);
        if ($json === '') {
            $fail('The '.$label.' is empty or could not be read.');

            return;
        }
        if (strlen($json) > self::MAX_BYTES) {
            $fail('The '.$label.' must not exceed 512 KB.');

            return;
        }

        $meta = json_decode($json, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($meta)) {
            $fail('The '.$label.' is not valid JSON.');

            return;
        }

        $issues = [];
        foreach (self::REQUIRED_KEYS as $key) {
            if (! array_key_exists($key, $meta)) {
                $issues[] = 'missing '.$key;
            }
        }
        if ($issues !== []) {
            $fail('The '.$label.' is invalid: '.implode('; ', $issues).'.');

            return;
        }

        if (! is_string($meta['title']) || trim($meta['title']) === '') {
            $issues[] = 'title must be a non-empty string';
        }
        if (! is_numeric($meta['duration']) || (float) $meta['duration'] < 0 || (float) $meta['duration'] > 3600) {
            $issues[] = 'duration must be a number of seconds between 0 and 3600';
        }
        if (! is_bool($meta['has_audio'])) {
            $issues[] = 'has_audio must be a boolean';
        }
        if (! self::isGatewayOrigin($meta['gateway'])) {
            $issues[] = 'gateway must be the configured HTTPS IPFS origin';
        }
        if (! IpfsM3u8Playlist::isCid($meta['master_cid'])) {
            $issues[] = 'master_cid must be a CIDv1';
        }

        $cidMap = is_array($meta['cid_map']) ? $meta['cid_map'] : [];
        if ($cidMap === []) {
            $issues[] = 'cid_map must map paths to CIDv1 values';
        }
        foreach ($cidMap as $path => $cid) {
            if (! is_string($path) || $path === '' || str_contains($path, '..') || ! IpfsM3u8Playlist::isCid($cid)) {
                $issues[] = 'cid_map contains an invalid path or CID';
                break;
            }
        }
        $knownCids = array_values(array_filter($cidMap, 'is_string'));
        if (IpfsM3u8Playlist::isCid($meta['master_cid']) && ! in_array($meta['master_cid'], $knownCids, true)) {
            $issues[] = 'master_cid is not in cid_map';
        }

        $renditions = is_array($meta['renditions']) ? $meta['renditions'] : [];
        if ($renditions === []) {
            $issues[] = 'renditions must contain at least one entry';
        }
        foreach ($renditions as $rendition) {
            if (! is_array($rendition)) {
                $issues[] = 'rendition entry is not an object';
                continue;
            }
            foreach (['name', 'width', 'res_h', 'kbps', 'bandwidth', 'url'] as $key) {
                if (! array_key_exists($key, $rendition)) {
                    $issues[] = 'rendition is missing '.$key;
                }
            }
            if (array_key_exists('name', $rendition) && (! is_string($rendition['name']) || trim($rendition['name']) === '')) {
                $issues[] = 'rendition name must be a non-empty string';
            }
            foreach (['width', 'res_h', 'kbps', 'bandwidth'] as $number) {
                if (array_key_exists($number, $rendition)
                    && (! is_numeric($rendition[$number]) || (float) $rendition[$number] < 0)) {
                    $issues[] = 'rendition '.$number.' must be a non-negative number';
                }
            }
            if (! array_key_exists('url', $rendition)) {
                continue;
            }
            $url = is_string($rendition['url']) ? $rendition['url'] : '';
            if (! IpfsM3u8Playlist::isAllowedUri($url, IpfsM3u8Playlist::allowedHosts())) {
                $issues[] = 'rendition URL is not an allowed HTTPS IPFS URL';
                continue;
            }
            $cid = IpfsM3u8Playlist::cidFromUrl($url);
            if ($cid !== null && ! in_array($cid, $knownCids, true)) {
                $issues[] = 'rendition CID is not in cid_map';
            }
        }

        if ($issues !== []) {
            $fail('The '.$label.' is invalid: '.implode('; ', array_unique($issues)).'.');
        }
    }

    private static function isGatewayOrigin(mixed $gateway): bool
    {
        if (! is_string($gateway) || $gateway === '') {
            return false;
        }
        $parts = parse_url($gateway);
        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }
        foreach (['port', 'user', 'pass', 'query', 'fragment'] as $forbidden) {
            if (array_key_exists($forbidden, $parts)) {
                return false;
            }
        }
        if (! in_array(strtolower((string) ($parts['host'] ?? '')), IpfsM3u8Playlist::allowedHosts(), true)) {
            return false;
        }

        return in_array((string) ($parts['path'] ?? ''), ['', '/'], true);
    }
}
