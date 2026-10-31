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
