<?php
declare(strict_types=1);

return [
    'database' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'filebox_system',
        'user' => 'root',
        'password' => '',
    ],
    'upload_max_bytes' => 100 * 1024 * 1024,
    // Free key from https://www.themoviedb.org/settings/api (either the API Key or the API Read Access Token).
    'tmdb' => [
        'key' => '',
    ],
];
