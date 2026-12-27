<?php
declare(strict_types=1);
require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

use Filebox\Http\HttpException;
use Filebox\Http\Request;
use Filebox\Services\DriveScanner;
use Filebox\Services\FileType;
use Filebox\Services\MediaType;
use Filebox\Services\TitleParser;
use Filebox\Services\UploadPolicy;
use Filebox\Services\VolumeLocator;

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
foreach ([['Clip.MKV', 'video'], ['song.FLAC', 'audio'], ['IMG_1.heic', 'image'], ['doc.pdf', 'other'], ['icon.svg', 'other'], ['noext', 'other']] as [$name, $kind]) {
    if (MediaType::classify($name)[0] !== $kind) {
        throw new RuntimeException('Unexpected media type for ' . $name);
    }
}
if (MediaType::classify('page.html')[1] !== 'application/octet-stream') {
    throw new RuntimeException('Non-media files must be served as opaque downloads.');
}
$fixture = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'filebox-unit-' . bin2hex(random_bytes(4));
foreach (['Movies', '.hidden', '$RECYCLE.BIN'] as $folder) {
    mkdir($fixture . DIRECTORY_SEPARATOR . $folder, 0777, true);
}
foreach (['Movies/a.mp4', 'b.jpg', 'c.txt', 'Thumbs.db', '._b.jpg', '.hidden/d.mp3', '$RECYCLE.BIN/e.mp4'] as $file) {
    file_put_contents($fixture . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file), 'x');
}
try {
    $found = array_map(static fn (array $file) => $file[0] . ':' . $file[2], iterator_to_array((new DriveScanner())->walk($fixture), false));
    sort($found);
    if ($found !== ['Movies/a.mp4:video', 'b.jpg:image', 'c.txt:other']) {
        throw new RuntimeException('Unexpected scan result: ' . implode(', ', $found));
    }
    $volumes = new VolumeLocator();
    $location = $volumes->identify($fixture);
    // A drive that moved to another letter is still found by its volume serial.
    $moved = ['volume_serial' => $location['serial'], 'base_path' => $location['base'], 'last_root' => PHP_OS_FAMILY === 'Windows' ? 'Q:\\' : $location['root']];
    if ($volumes->locate($moved) !== $location['directory'] || $volumes->locate(['volume_serial' => '0'] + $moved) !== null) {
        throw new RuntimeException('Drive location lookup failed.');
    }
} finally {
    foreach (['Movies/a.mp4', 'b.jpg', 'c.txt', 'Thumbs.db', '._b.jpg', '.hidden/d.mp3', '$RECYCLE.BIN/e.mp4'] as $file) {
        @unlink($fixture . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file));
    }
    foreach (['Movies', '.hidden', '$RECYCLE.BIN', ''] as $folder) {
        @rmdir($fixture . DIRECTORY_SEPARATOR . $folder);
    }
}
$titles = [
    'Movies/The.Matrix.1999.1080p.BluRay.x264.mkv' => ['movie', 'The Matrix', 1999, null, null],
    '2001 A Space Odyssey (1968).mp4' => ['movie', '2001 A Space Odyssey', 1968, null, null],
    'Mr. Robot/Season 2/Mr. Robot S02E05 720p.mkv' => ['tv', 'Mr. Robot', null, 2, 5],
    'Breaking Bad/Season 01/S01E02.mkv' => ['tv', 'Breaking Bad', null, 1, 2],
    'The.Office.US.3x07.HDTV.avi' => ['tv', 'The Office US', null, 3, 7],
    'Alien (1979) [Director\'s Cut]/movie.mkv' => ['movie', 'Alien', 1979, null, null],
    'Movies/Heat (1995)/VIDEO_TS/VTS_01_1.vob' => ['movie', 'Heat', 1995, null, null],
    'Inception_2010_WEB-DL.mp4' => ['movie', 'Inception', 2010, null, null],
];
foreach ($titles as $path => [$type, $title, $year, $season, $episode]) {
    $parsed = TitleParser::parse($path);
    if ($parsed !== ['type' => $type, 'title' => $title, 'year' => $year, 'season' => $season, 'episode' => $episode]) {
        throw new RuntimeException('Unexpected title for ' . $path . ': ' . json_encode($parsed));
    }
}
foreach (['Movies/Inception-sample.mkv', 'Trailer.mp4', 'Videos/VTS_01_1.vob', '1080p.mkv'] as $path) {
    if (TitleParser::parse($path) !== null) {
        throw new RuntimeException('Expected no title for ' . $path);
    }
}
echo "Upload policy, preview classification, validation, request paths, drive scanning, and title parsing passed.\n";
