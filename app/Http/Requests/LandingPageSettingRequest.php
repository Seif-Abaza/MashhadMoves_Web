<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LandingPageSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return \Illuminate\Support\Facades\Auth::guard('admin')->check();
    }

    protected function prepareForValidation(): void
    {
        // Convert cleared text fields to null so `nullable` rules pass and the
        // setting falls back to its default on the next render.
        foreach (array_keys(config('landing_page.defaults', [])) as $key) {
            if ($this->has($key) && $this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }
    }

    public function rules(): array
    {
        $rules = [];

        foreach (array_keys(config('landing_page.defaults', [])) as $key) {
            if (in_array($key, ['store_ios_url', 'store_android_url'], true)) {
                $rules[$key] = ['sometimes', 'nullable', 'url', 'max:500'];
            } else {
                $rules[$key] = ['sometimes', 'nullable', 'string', 'max:10000'];
            }
        }

        $videoKeys = ['media_hero_video'];

        foreach (config('landing_page.media', []) as $key) {
            if (in_array($key, $videoKeys, true)) {
                $rules[$key] = ['sometimes', 'nullable', 'file', 'mimes:mp4,webm,ogg', 'extensions:mp4,webm,ogg', 'max:51200'];
            } else {
                $rules[$key] = ['sometimes', 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,svg', 'extensions:jpg,jpeg,png,webp,svg', 'max:5120'];
            }

            $rules['remove_'.$key] = ['sometimes', 'boolean'];
        }

        return $rules;
    }
}
