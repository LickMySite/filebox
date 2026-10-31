<?php
declare(strict_types=1);
require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

use Filebox\Http\HttpException;
use Filebox\Http\Request;
use Filebox\Services\FileType;
use Filebox\Services\UploadPolicy;

$policy = new UploadPolicy(100 * 1024 * 1024);
if (isset($argv[1]) && $policy->limit() !== (int) $argv[1]) {
    throw new RuntimeException('Unexpected upload limit: ' . $policy->limit());
}
$cases = [
    ['image/png', 'photo.png', 'image'],
    ['image/svg+xml', 'photo.svg', 'other'],
    ['video/mp4', 'movie.mp4', 'video'],
    ['audio/wav', 'sound.wav', 'audio'],
    ['application/pdf', 'document.pdf', 'pdf'],
    ['text/html', 'page.html', 'text'],
    ['application/json', 'data.json', 'text'],
    ['application/octet-stream', 'readme.txt', 'text'],
    ['application/zip', 'archive.zip', 'other'],
];
foreach ($cases as [$mime, $name, $kind]) {
    if (FileType::preview($mime, $name) !== $kind) {
        throw new RuntimeException('Unexpected preview kind for ' . $mime);
    }
}
foreach (['../bad.txt', "bad\0.txt", '', str_repeat('a', 256)] as $invalid) {
    try {
        UploadPolicy::name($invalid);
        throw new RuntimeException('Invalid filename accepted.');
    } catch (HttpException) {
    }
}
foreach ([
    ['/filebox/api/items', '/filebox/public/index.php', '/filebox', '/api/items'],
    ['/api/items', '/index.php', '', '/api/items'],
    ['/filebox/public/api/items', '/filebox/public/index.php', '/filebox/public', '/api/items'],
] as [$uri, $script, $base, $path]) {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $uri;
    $_SERVER['SCRIPT_NAME'] = $script;
    $request = new Request();
    if ($request->basePath !== $base || $request->path !== $path) {
        throw new RuntimeException('Incorrect request base path: ' . $uri);
    }
}
echo "Upload policy, preview classification, validation, and request paths passed.\n";
