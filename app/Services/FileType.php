<?php
declare(strict_types=1);

namespace Filebox\Services;

final class FileType
{
    public static function preview(string $mime, string $name): string
    {
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/bmp'], true)) {
            return 'image';
        }
        if (in_array($mime, ['video/mp4', 'video/webm', 'video/ogg', 'video/quicktime'], true)) {
            return 'video';
        }
        if (in_array($mime, ['audio/mpeg', 'audio/mp4', 'audio/ogg', 'audio/wav', 'audio/x-wav', 'audio/flac', 'audio/webm'], true)) {
            return 'audio';
        }
        if ($mime === 'application/pdf') {
            return 'pdf';
        }
        if (str_starts_with($mime, 'text/') || in_array($mime, ['application/json', 'application/xml'], true)
            || in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['txt', 'md', 'csv', 'log', 'json'], true)) {
            return 'text';
        }
        return 'other';
    }
}
