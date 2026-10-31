<?php
declare(strict_types=1);

namespace Filebox\Services;

use Filebox\Http\HttpException;
use RuntimeException;

final class FileStorage
{
    public function __construct(private readonly string $directory)
    {
    }

    public function path(string $filename, bool $allowMissing = false): ?string
    {
        if ($filename === '' || basename($filename) !== $filename || str_contains($filename, '\\')) {
            throw new HttpException('Invalid stored filename.', 404);
        }
        $root = realpath($this->directory);
        if (!$root) {
            throw new RuntimeException('Storage directory is missing.');
        }
        $candidate = $root . DIRECTORY_SEPARATOR . $filename;
        $path = realpath($candidate);
        if ($path === false && $allowMissing && !is_link($candidate)) {
            return null;
        }
        if (!$path || !is_file($path) || dirname($path) !== $root) {
            throw new HttpException('The stored file is missing or unavailable.', 404);
        }
        return $path;
    }

    public function store(string $temporaryPath): string
    {
        if (!is_dir($this->directory) || !is_writable($this->directory)) {
            throw new RuntimeException('Storage directory is missing or not writable.');
        }
        $filename = bin2hex(random_bytes(20)) . '.bin';
        if (!move_uploaded_file($temporaryPath, $this->directory . DIRECTORY_SEPARATOR . $filename)) {
            throw new RuntimeException('Unable to store uploaded file.');
        }
        return $filename;
    }

    public static function mime(string $path): string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if ($mime === false) {
            throw new RuntimeException('Unable to determine file type.');
        }
        return $mime;
    }
}
