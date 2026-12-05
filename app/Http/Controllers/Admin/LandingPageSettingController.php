<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LandingPageSettingRequest;
use App\Models\LandingPageSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class LandingPageSettingController extends Controller
{
    public function update(LandingPageSettingRequest $request): JsonResponse
    {
        foreach (array_keys(config('landing_page.defaults', [])) as $key) {
            if ($request->has($key)) {
                LandingPageSetting::updateOrCreate(
                    ['key' => $key],
                    ['value' => $request->input($key)],
                );
            }
        }

        foreach (config('landing_page.media', []) as $key) {
            $current = LandingPageSetting::where('key', $key)->value('value');

            if ($request->boolean('remove_'.$key)) {
                $this->deleteStoredFile($current);
                LandingPageSetting::updateOrCreate(['key' => $key], ['value' => null]);
                continue;
            }

            if ($request->hasFile($key)) {
                $this->deleteStoredFile($current);
                $path = $request->file($key)->store('landing_page', 'public');
                LandingPageSetting::updateOrCreate(
                    ['key' => $key],
                    ['value' => basename($path)],
                );
            }
        }

        landing_cache_forget();

        return response()->json(['status' => 200, 'success' => __('label.setting_save')]);
    }

    private function deleteStoredFile(?string $value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        Storage::disk('public')->delete('landing_page/'.basename($value));
    }
}
