<?php
declare(strict_types=1);

$config = [
    'database' => [
        'host' => getenv('FILEBOX_DB_HOST') ?: 'localhost',
        'port' => (int) (getenv('FILEBOX_DB_PORT') ?: 3306),
        'name' => getenv('FILEBOX_DB_NAME') ?: 'filebox_system',
        'user' => getenv('FILEBOX_DB_USER') ?: 'root',
        'password' => getenv('FILEBOX_DB_PASSWORD') !== false ? getenv('FILEBOX_DB_PASSWORD') : '',
    ],
    'upload_max_bytes' => 100 * 1024 * 1024,
    // Adding a new drive path is limited to requests from this computer unless enabled here.
    'drives_allow_remote_add' => false,
    // Movie/TV details from TMDB. Put your free API key (or API Read Access Token) in config/local.php.
    'tmdb' => [
        'key' => getenv('FILEBOX_TMDB_KEY') ?: '',
        'language' => 'en-US',
        'api_url' => getenv('FILEBOX_TMDB_API_URL') ?: 'https://api.themoviedb.org/3',
        'image_url' => getenv('FILEBOX_TMDB_IMAGE_URL') ?: 'https://image.tmdb.org/t/p',
        // Optional CA bundle path; on Windows the system certificate store is used by default.
        'ca_file' => '',
    ],
    'poster_path' => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'posters',
    'storage_path' => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads',
    'log_path' => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'app.log',
];
$local = __DIR__ . DIRECTORY_SEPARATOR . 'local.php';
if (is_file($local)) {
    $overrides = require $local;
    if (!is_array($overrides)) {
        throw new RuntimeException('config/local.php must return an array.');
    }
    $config = array_replace_recursive($config, $overrides);
}
return $config;
