<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LandingPageSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [];

        foreach (array_keys(config('landing_page.defaults', [])) as $key) {
            $rules[$key] = ['sometimes', 'nullable', 'string'];
        }

        $videoKeys = ['media_hero_video'];

        foreach (config('landing_page.media', []) as $key) {
            if (in_array($key, $videoKeys, true)) {
                $rules[$key] = ['sometimes', 'nullable', 'file', 'mimes:mp4,webm,ogg', 'max:51200'];
            } else {
                $rules[$key] = ['sometimes', 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,svg', 'max:5120'];
            }

            $rules['remove_'.$key] = ['sometimes', 'boolean'];
        }

        return $rules;
    }
}
