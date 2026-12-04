<?php

/*
|--------------------------------------------------------------------------
| Producer / Cast types
|--------------------------------------------------------------------------
| A producer is also a cast member. This single catalogue drives validation,
| the cast dropdown in admin, producer signup/profile forms and API responses.
*/

return [
    'list' => [
        'Director',
        'Producer',
        'Writer',
        'Actor',
        'Actress',
        'Singer',
        'Lyricist',
        'Choreographer',
        'Composer',
        'Editor',
    ],

    'default' => 'Producer',
];
