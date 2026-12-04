<?php

namespace App\Services;

use App\Models\General_Setting;
use Illuminate\Support\Arr;

/**
 * Resolves IPFS settings for the admin form and the public API.
 *
 * Precedence: admin value stored in tbl_general_setting → config/env default.
 * Two values are derived when left empty so existing deployments keep working
 * without any new env vars: the client gateway URL (host + public path) and
 * the gateway origin host used by the playlist validator / Studio.
 */
final class IpfsConfigService
{
    /** @return array<int, string> */
    public function keys(): array
    {
        return (array) config('ipfs.keys', []);
    }

    /** @return array<string, string> */
    public function all(): array
    {
        $overrides = General_Setting::whereIn('key', $this->keys())
            ->pluck('value', 'key')
            ->all();

        $resolved = [];
        foreach ($this->keys() as $key) {
            $resolved[$key] = (string) (
                Arr::get($overrides, $key, '')
                    ?: Arr::get((array) config('ipfs.defaults', []), $key, '')
            );
        }

        if ($resolved['ipfs_gateway_url'] === '') {
            $resolved['ipfs_gateway_url'] = (string) config('client_endpoints.ipfs_gateway_url', '');
        }

        if ($resolved['ipfs_gateway_host'] === '') {
            $resolved['ipfs_gateway_host'] = (string) (
                config('services.ipfs.gateway_host')
                    ?: parse_url($resolved['vp_ipfs_gateway_url'], PHP_URL_HOST)
                    ?: ''
            );
        }

        return $resolved;
    }

    /**
     * Persists only the keys that were actually submitted, mirroring
     * AppSettingController::saveMessaging().
     *
     * @param  array<string, mixed>  $values
     */
    public function save(array $values): void
    {
        foreach ($this->keys() as $key) {
            if (array_key_exists($key, $values)) {
                General_Setting::updateOrInsert(
                    ['key' => $key],
                    ['value' => (string) $values[$key]],
                );
            }
        }
    }
}
