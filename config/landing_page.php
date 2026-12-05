<?php

/*
|--------------------------------------------------------------------------
| Landing page settings — defaults and media key map
|--------------------------------------------------------------------------
|
| Every key below is a setting stored in `landing_page_settings`. The
| `defaults` values are the verbatim content extracted from the original
| `resources/views/landing_page/index.html` so the page renders identically
| before an admin edits anything. `media` lists the upload-backed keys that
| the admin form validates as files.
|
*/

return [

    'defaults' => [
        // General & SEO
        'seo_title' => 'Mashhadd | مشهد',
        'seo_description' => "Mashhadd produces short films, children's films and theater, and develops screenwriters, playwrights and actors across the Arab world. Download the app.",
        'seo_keywords' => 'short films, Arab cinema, theater, screenwriting, actors, children\'s films, Mashhadd, مشهد',
        'og_title' => 'Mashhadd | مشهد',
        'og_description' => 'Cinema for short films, art and human-centric content.',
        'theme_color' => '#070708',

        // Brand & hero
        'nav_brand' => 'MASHHADD',
        'hero_title' => 'Mashhadd',
        'hero_subline' => 'Short films, theater and new voices from the Arab world — cinema made by people, for people.',
        'hero_subline_ar' => 'مَشهد',
        'hero_cta_ios' => 'iOS',
        'hero_cta_android' => 'Android',

        // App stores
        'store_ios_url' => 'https://apps.apple.com/',
        'store_android_url' => 'https://play.google.com/store',

        // News
        'news_heading' => 'News',
        'news_heading_ar' => 'آخر الأخبار',
        'news_1_title' => 'The Mashhadd app is live',
        'news_1_body' => 'Watch short films, children\'s stories and filmed theater on iOS and Android.',
        'news_2_title' => 'New genres to explore',
        'news_2_body' => 'Action, drama and family collections arrive alongside the original shorts.',
        'news_3_title' => 'Calling filmmakers',
        'news_3_body' => 'Directors, writers and actors can now submit work for the Mashhadd catalogue.',

        // What
        'what_heading' => 'What we want',
        'what_heading_ar' => 'ماذا نريد',
        'what_lead' => 'A home for short cinema, art and human-centric stories, strengthened by artificial intelligence — never replaced by it. We make, teach and stream work that reflects the Arab world in its own voice.',
        'what_1_title' => 'Short films',
        'what_1_body' => 'Original shorts, produced and curated.',
        'what_2_title' => 'Children\'s films',
        'what_2_body' => 'Safe, imaginative stories in Arabic.',
        'what_3_title' => 'Theater',
        'what_3_body' => 'Stage plays, filmed and live.',
        'what_4_title' => 'Writing',
        'what_4_body' => 'Screenwriting and playwriting support.',
        'what_5_title' => 'Actors',
        'what_5_body' => 'Training and development for performers.',

        // Plan
        'plan_heading' => 'Our plan',
        'plan_heading_ar' => 'خطتنا',
        'plan_1_title' => 'Discover',
        'plan_1_body' => 'Open calls for scripts, plays and short films from across the Arab world.',
        'plan_2_title' => 'Develop',
        'plan_2_body' => 'Workshops for writers, directors and actors, with AI tools for drafts, translation and storyboards.',
        'plan_3_title' => 'Produce',
        'plan_3_body' => 'Short films, children\'s films and theater produced with our workshop and partner crews.',
        'plan_4_title' => 'Stream',
        'plan_4_body' => 'Everything released in the Mashhadd app, with a share of revenue to creators.',

        // Targets
        'targets_heading' => 'Our targets',
        'targets_heading_ar' => 'أهدافنا',
        'targets_1_title' => 'Directors',
        'targets_1_body' => 'A stage and an audience for first and fifth shorts alike.',
        'targets_2_title' => 'Actors',
        'targets_2_body' => 'Roles, coaching and a showreel that travels.',
        'targets_3_title' => 'Screenwriters',
        'targets_3_body' => 'Playwrights and writers turned into produced credits.',
        'targets_4_title' => 'Content creators',
        'targets_4_body' => 'Human-centric storytelling with modern tools.',
        'targets_5_title' => 'Families',
        'targets_5_body' => 'Children\'s cinema parents can trust.',

        // Download
        'dl_heading' => 'Cinema in your pocket',
        'dl_subline' => 'Short films, art and human stories. Get Mashhadd now.',
        'dl_cta_ios' => 'Download Apps · iOS',
        'dl_cta_android' => 'Android',

        // Footer
        'footer_copyright' => '© 2026 Mashhadd Movies · مشهد',
    ],

    'media' => [
        'media_logo',
        'media_hero_image',
        'media_hero_video',
        'media_og_image',
    ],
];
