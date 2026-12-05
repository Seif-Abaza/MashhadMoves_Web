<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LandingPageSettingRequest;
use App\Models\LandingPageSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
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
                $filename = $this->storeMedia($request->file($key));
                LandingPageSetting::updateOrCreate(
                    ['key' => $key],
                    ['value' => $filename],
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

    private function storeMedia(UploadedFile $file): string
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $filename = $file->hashName();

        if ($extension === 'svg' || $file->getMimeType() === 'image/svg+xml') {
            $content = (string) file_get_contents($file->getRealPath());
            Storage::disk('public')->put('landing_page/'.$filename, $this->sanitizeSvg($content));
        } else {
            $file->storeAs('landing_page', $filename, 'public');
        }

        return $filename;
    }

    private function sanitizeSvg(string $content): string
    {
        // Strip script/foreignObject blocks and inline event handlers to
        // prevent stored XSS when the SVG is opened directly.
        $content = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $content);
        $content = preg_replace('#<foreignObject\b[^>]*>.*?</foreignObject>#is', '', $content);
        $content = preg_replace('#\s+on[a-z]+\s*=\s*"[^"]*"#i', '', $content);
        $content = preg_replace("#\\s+on[a-z]+\\s*=\\s*'[^']*'#i", '', $content);
        $content = preg_replace('#(href|xlink:href|src)\s*=\s*"(javascript:|data:)[^"]*"#i', '$1=""', $content);

        return $content;
    }
}
