<?php

namespace Database\Seeders;

use App\Models\LandingPageSetting;
use Illuminate\Database\Seeder;

class LandingPageSettingSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('landing_page.defaults', []) as $key => $value) {
            LandingPageSetting::updateOrCreate(
                ['key' => $key],
                ['value' => $value],
            );
        }

        landing_cache_forget();
    }
}
