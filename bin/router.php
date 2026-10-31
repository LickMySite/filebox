<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

$public = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public');
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = is_string($uri) ? realpath($public . DIRECTORY_SEPARATOR . ltrim(rawurldecode($uri), '/')) : false;
if ($path && str_starts_with($path, $public . DIRECTORY_SEPARATOR) && is_file($path)
    && strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'php'
    && !preg_match('~(^|[/\\\\])\.~', rawurldecode($uri))) {
    return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $public . DIRECTORY_SEPARATOR . 'index.php';
